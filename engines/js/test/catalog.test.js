import assert from "node:assert/strict";
import { readFile } from "node:fs/promises";
import { dirname, join } from "node:path";
import test from "node:test";
import { fileURLToPath } from "node:url";
import { loadCatalog, matchCatalog, matchPath } from "../src/request/catalog.js";
import { observeHar, observeParamlog, pathParams } from "../src/request/observe.js";

const root = join(dirname(fileURLToPath(import.meta.url)), "../../..");

async function read(name) {
  return JSON.parse(await readFile(join(root, "fixtures/catalog", name), "utf8"));
}

test("openapi catalog distinguishes documented, undocumented, allowed, and unknown", async () => {
  const catalog = loadCatalog(await read("openapi3.json"));
  const check = (obs, status) => assert.equal(matchCatalog(catalog, obs).status, status, JSON.stringify(obs));
  check({ method: "GET", path: "/users/12", location: "query", name: "q", value: "kaos" }, "documented");
  check({ method: "GET", path: "/users/12", location: "query", name: "sort", value: "name" }, "undocumented");
  check({ method: "GET", path: "/users/12", location: "query", name: "filter[sku]", value: "1" }, "documented");
  check({ method: "GET", path: "/users/12", location: "header", name: "x-request-id", value: "abc" }, "documented");
  check({ method: "GET", path: "/users/12", location: "cookie", name: "Sid", value: "s" }, "undocumented");
  check({ method: "POST", path: "/users/12", location: "json", name: "items[*].sku", value: "KAOS-01" }, "documented");
  check({ method: "POST", path: "/users/12", location: "json", name: "extra", value: "1" }, "undocumented");
  check({ method: "POST", path: "/loose", location: "json", name: "extra", value: "1" }, "allowed");
  check({ method: "GET", path: "/refs", location: "query", name: "q", value: "1" }, "unknown");
  check({ method: "GET", path: "/missing", location: "query", name: "q", value: "1" }, "undocumented");
  assert.deepEqual(matchPath(Object.keys(catalog.paths), "/users/me"), { status: "unique", template: "/users/me" });
});

test("swagger 2 form and body become openapi locations", async () => {
  const catalog = loadCatalog(await read("swagger2.json"));
  assert.equal(matchCatalog(catalog, { method: "POST", path: "/login", location: "form", name: "email", value: "a@b.c" }).status, "documented");
  assert.equal(matchCatalog(catalog, { method: "POST", path: "/login", location: "json", name: "otp", value: "123456" }).status, "documented");
});

test("har and paramlog become observations", async () => {
  const har = await read("sample.har.json");
  const rows = observeHar(har.log.entries[0]);
  assert.ok(rows.some((row) => row.location === "query" && row.name === "q"));
  assert.ok(rows.some((row) => row.location === "json" && row.name === "items[*].sku"));
  assert.ok(rows.some((row) => row.location === "cookie" && row.name === "sid"));
  const log = observeParamlog(await read("paramlog.json"));
  assert.equal(log.find((row) => row.location === "query").value, "1 UNION SELECT 2");
  assert.equal(observeParamlog({ method: "GET", uri: "/a?q=1%3D2", ctype: "", body: "" })[0].value, "1=2");
  assert.equal(matchCatalog(loadCatalog({ openapi: "3.0.3", paths: { "/a/{id}": { get: {} }, "/a/{x}": { get: {} } } }), { method: "GET", path: "/a/1", location: "query", name: "q", value: "1" }).status, "unknown");
  assert.deepEqual(matchPath(["/a/{id}", "/a/{x}"], "/a/1"), { status: "ambiguous" });
  assert.deepEqual(matchPath(["/a/{id}"], "/missing"), { status: "none" });
  const inherited = loadCatalog({ openapi: "3.0.3", paths: { "/v1/orders": { parameters: [{ name: "shared", in: "query" }], get: { parameters: [] } } } });
  assert.equal(matchCatalog(inherited, { method: "GET", path: "/v1/orders", location: "query", name: "shared", value: "1" }).status, "documented");
  const mixed = loadCatalog({ openapi: "3.0.3", paths: { "/p": { get: { parameters: [{ name: "id", in: "query" }, { $ref: "#/components/parameters/Missing" }] } } } });
  assert.equal(matchCatalog(mixed, { method: "GET", path: "/p", location: "query", name: "id", value: "1" }).status, "documented");
  assert.equal(matchCatalog(mixed, { method: "GET", path: "/p", location: "query", name: "sort", value: "1" }).status, "unknown");
  assert.deepEqual(pathParams("/users/{id}", "/users/12", "GET"), [
    { method: "GET", path: "/users/12", location: "path", name: "id", value: "12" },
  ]);
});
