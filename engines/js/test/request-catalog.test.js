import assert from "node:assert/strict";
import test from "node:test";
import { loadCatalog, matchCatalog, matchPath } from "../src/request/catalog.js";

const spec = (paths, extra = {}) => loadCatalog({ openapi: "3.0.3", paths, ...extra });
const word = (catalog, method, path, location, name) => {
  const { status, reason } = matchCatalog(catalog, { method, path, location, name, value: "1" });
  return `${status}/${reason}`;
};

test("matchCatalog: unknown path, unknown method, unknown location", () => {
  const catalog = spec({ "/a": { get: { parameters: [{ name: "q", in: "query" }] } } });
  assert.equal(word(catalog, "GET", "/zzz", "query", "q"), "undocumented/path");
  assert.equal(word(catalog, "DELETE", "/a", "query", "q"), "undocumented/method");
  assert.equal(word(catalog, "GET", "/a", "trailer", "q"), "unknown/location");
});

test("matchCatalog: path-item keys that are not operations are never operations", () => {
  const catalog = spec({ "/a": { parameters: [{ name: "shared", in: "query" }], summary: "x", get: {} } });
  for (const verb of ["parameters", "summary", "constructor", "__proto__", "toString", "hasOwnProperty"]) {
    assert.equal(word(catalog, verb, "/a", "query", "shared"), "undocumented/method", verb);
  }
  assert.equal(word(catalog, "GET", "/a", "query", "shared"), "documented/parameter", "path-level parameters are inherited");
});

test("matchCatalog: the most specific template wins; equal templates are ambiguous", () => {
  const catalog = spec({
    "/users/me": { get: { parameters: [{ name: "me", in: "query" }] } },
    "/users/{id}": { get: { parameters: [{ name: "any", in: "query" }] } },
    "/f/{name}.json": { get: { parameters: [{ name: "json", in: "query" }] } },
    "/f/{id}": { get: { parameters: [{ name: "plain", in: "query" }] } },
    "/t/{a}": { get: {} },
    "/t/{b}": { get: {} },
  });
  assert.equal(word(catalog, "GET", "/users/me", "query", "me"), "documented/parameter");
  assert.equal(word(catalog, "GET", "/users/7", "query", "any"), "documented/parameter");
  assert.equal(word(catalog, "GET", "/f/x.json", "query", "json"), "documented/parameter", "the segment with literal text beats a bare placeholder");
  assert.equal(word(catalog, "GET", "/f/x", "query", "plain"), "documented/parameter");
  assert.equal(word(catalog, "GET", "/t/1", "query", "q"), "unknown/ambiguous");
});

test("matchCatalog: header names are case-insensitive, query and cookie names are not, deepObject takes name[key]", () => {
  const catalog = spec({ "/a": { get: { parameters: [{ name: "X-Id", in: "header" }, { name: "Sid", in: "cookie" }, { name: "filter", in: "query", style: "deepObject" }, { name: "plain", in: "query" }] } } });
  assert.equal(word(catalog, "GET", "/a", "header", "x-id"), "documented/parameter");
  assert.equal(word(catalog, "GET", "/a", "cookie", "sid"), "undocumented/parameter");
  assert.equal(word(catalog, "GET", "/a", "query", "filter[sku]"), "documented/parameter");
  assert.equal(word(catalog, "GET", "/a", "query", "filter"), "documented/parameter");
  assert.equal(word(catalog, "GET", "/a", "query", "plain[x]"), "undocumented/parameter");
  assert.equal(word(catalog, "GET", "/a", "query", "filterx"), "undocumented/parameter");
});

test("matchCatalog: a catalog of 3000 templates answers 3000 requests quickly (templates are grouped by length)", () => {
  const paths = {};
  for (let i = 0; i < 3000; i += 1) paths[`/svc${i}/{id}/items/{item}`] = { get: { parameters: [{ name: "q", in: "query" }] } };
  const catalog = spec(paths);
  const started = Date.now();
  for (let i = 0; i < 3000; i += 1) assert.equal(word(catalog, "GET", `/svc${i}/9/items/4`, "query", "q"), "documented/parameter");
  assert.ok(Date.now() - started < 3000, `took ${Date.now() - started} ms`);
});

test("matchCatalog: a hostile path or JSON name cannot stall the matcher", () => {
  const catalog = spec({ "/f/{a}-{b}-{c}-{d}.json": { post: { requestBody: { content: { "application/json": { schema: { type: "object", additionalProperties: false, properties: { k: {} } } } } } } } });
  const started = Date.now();
  assert.equal(word(catalog, "POST", `/f/${"-".repeat(800)}x`, "json", "k"), "undocumented/path");
  assert.equal(word(catalog, "POST", "/f/a-b-c-d.json", "json", `${"k.".repeat(100000)}k`), "unknown/depth");
  assert.equal(word(catalog, "POST", "/f/a-b-c-d.json", "json", "[*]".repeat(100000)), "unknown/depth");
  assert.ok(Date.now() - started < 1500, `took ${Date.now() - started} ms`);
});

test("matchPath keeps its public shape", () => {
  assert.deepEqual(matchPath(["/a/{id}", "/a/me"], "/a/me"), { status: "unique", template: "/a/me" });
  assert.deepEqual(matchPath([], "/a"), { status: "none" });
});
