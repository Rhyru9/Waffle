import assert from "node:assert/strict";
import test from "node:test";
import { compileTemplate, matchTemplate, rankTemplates, splitSegments } from "../src/request/template.js";
import { matchPath } from "../src/request/catalog.js";
import { pathParams } from "../src/request/observe.js";

const hit = (template, path) => matchTemplate(compileTemplate(template), splitSegments(path));

test("template: literal 3, mixed 2, placeholder 1; empty segments are ignored", () => {
  assert.equal(hit("/users/{id}", "/users/12").score, 4);
  assert.equal(hit("/files/{name}.json", "/files/a.json").score, 5);
  assert.equal(hit("/users/me", "/users/me").score, 6);
  assert.deepEqual(hit("/a/b", "//a///b/").captures, []);
  assert.equal(hit("/users/{id}", "/users"), null);
  assert.equal(hit("/users/me", "/users/you"), null);
});

test("template: captures come back in template order, mixed segments included", () => {
  assert.deepEqual(hit("/v{major}.{minor}/{id}", "/v2.7/x").captures, [["major", "2"], ["minor", "7"], ["id", "x"]]);
  assert.deepEqual(compileTemplate("/v{major}.{minor}/{id}").names, ["major", "minor", "id"]);
});

test("rankTemplates: most specific wins, equal scores are ambiguous, nothing fits is none", () => {
  assert.deepEqual(matchPath(["/users/{id}", "/users/me"], "/users/me"), { status: "unique", template: "/users/me" });
  assert.deepEqual(matchPath(["/a/{id}", "/a/{x}"], "/a/1"), { status: "ambiguous" });
  assert.deepEqual(matchPath(["/a/{id}"], "/b/1"), { status: "none" });
  assert.deepEqual(rankTemplates([], []), { status: "none" });
});

test("pathParams: a path that does not fit the template has no path parameters", () => {
  // the old version skipped literal segments and returned [id=12] here
  assert.deepEqual(pathParams("/users/{id}", "/other/12", "GET"), []);
  assert.deepEqual(pathParams("/users/{id}", "/users/12/extra", "GET"), []);
  assert.deepEqual(pathParams("/users/{id}", "/users/12?x=1", "get").map((row) => [row.method, row.path, row.name, row.value]), [["GET", "/users/12", "id", "12"]]);
});

test("a hostile 800-byte path against a four-placeholder template is answered at once", () => {
  const started = Date.now();
  assert.deepEqual(matchPath(["/f/{a}-{b}-{c}-{d}.json"], `/f/${"-".repeat(800)}x`), { status: "none" });
  assert.deepEqual(pathParams("/f/{a}-{b}-{c}-{d}.json", `/f/${"-".repeat(800)}x`, "GET"), []);
  assert.ok(Date.now() - started < 500);
});
