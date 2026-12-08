// Regression tests for the bugs found in the review (B1..B11). Each test names its bug id.
// Public API only, so the same assertions can be pointed at an older tree to see them fail.
import assert from "node:assert/strict";
import { dirname, join } from "node:path";
import test from "node:test";
import { fileURLToPath } from "node:url";
import { loadCatalog, matchCatalog } from "../src/request/catalog.js";
import { norm, normSql } from "../src/v3/norm.js";
import { inspect } from "../src/v3/score.js";
import { loadPack } from "../src/pack/load.js";
import { observeParamlog, pathParams } from "../src/request/observe.js";

const root = join(dirname(fileURLToPath(import.meta.url)), "../../..");
const pack = await loadPack(root);
const query = (rows) => rows.filter((row) => row.location === "query").map((row) => [row.name, row.value]);

test("B1: a relative target containing :// keeps its query", () => {
  assert.deepEqual(
    query(observeParamlog({ method: "GET", uri: "/fetch?url=http://169.254.169.254/latest/meta-data/" })),
    [["url", "http://169.254.169.254/latest/meta-data/"]],
  );
  assert.deepEqual(query(observeParamlog({ method: "GET", uri: "/l?u=gopher://h:6379/_x&n=1" })), [
    ["u", "gopher://h:6379/_x"],
    ["n", "1"],
  ]);
});

test("B1: the query is everything after the FIRST question mark", () => {
  assert.deepEqual(query(observeParamlog({ method: "GET", uri: "/l?next=/a?b=1&x=2" })), [
    ["next", "/a?b=1"],
    ["x", "2"],
  ]);
  assert.deepEqual(query(observeParamlog({ method: "GET", uri: "/l?u=http://h/p?q=1" })), [["u", "http://h/p?q=1"]]);
});

test("B1: absolute targets still work, relative ones keep their fragment text", () => {
  assert.deepEqual(query(observeParamlog({ method: "GET", uri: "https://example.test/a?q=1#frag" })), [["q", "1"]]);
  assert.equal(observeParamlog({ method: "GET", uri: "https://example.test/a?q=1" })[0].path, "/a");
  assert.deepEqual(query(observeParamlog({ method: "GET", uri: "/a?q=1#x" })), [["q", "1#x"]]);
});

test("B10: deeply nested JSON does not overflow the stack", () => {
  for (const depth of [1000, 20000, 100000]) {
    const body = "[".repeat(depth) + "1" + "]".repeat(depth);
    const rows = observeParamlog({ method: "POST", uri: "/a", ctype: "application/json", body });
    assert.equal(rows.length, 1, `depth ${depth}`);
    assert.equal(rows[0].value, "1");
  }
});

test("B10: the iterative walk visits in document order", () => {
  const body = JSON.stringify({ a: { b: [1, { c: 2 }, [3]], d: 4 }, e: [5], f: { g: null } });
  const rows = observeParamlog({ method: "POST", uri: "/a", ctype: "application/json", body });
  assert.deepEqual(
    rows.map((row) => [row.name, row.value]),
    [["a.b[*]", "1"], ["a.b[*].c", "2"], ["a.b[*][*]", "3"], ["a.d", "4"], ["e[*]", "5"], ["f.g", ""]],
  );
});

test("B11: nested arrays, dotted keys, partial path segments, prototype-ish methods, recursive $ref", () => {
  const object = (properties) => ({ type: "object", additionalProperties: false, properties });
  const body = (schema) => ({ requestBody: { content: { "application/json": { schema } } } });
  const spec = (paths, schemas) => loadCatalog({ openapi: "3.0.3", paths, components: { schemas: schemas || {} } });
  const ask = (catalog, method, path, location, name) => matchCatalog(catalog, { method, path, location, name, value: "1" }).status;

  const nested = spec({ "/m": { post: body(object({ m: { type: "array", items: { type: "array", items: object({ x: { type: "string" } }) } } })) } });
  const rows = observeParamlog({ method: "POST", uri: "/m", ctype: "application/json", body: JSON.stringify({ m: [[{ x: "1" }]] }) });
  assert.deepEqual(rows.map((row) => row.name), ["m[*][*].x"]);
  assert.equal(ask(nested, "POST", "/m", "json", "m[*][*].x"), "documented");
  assert.equal(ask(nested, "POST", "/m", "json", "m[*][*].y"), "undocumented");

  const dotted = spec({ "/d": { post: body(object({ "user.name": { type: "string" } })) } });
  assert.equal(ask(dotted, "POST", "/d", "json", "user.name"), "documented");
  assert.equal(ask(dotted, "POST", "/d", "json", "user.mail"), "undocumented");

  const partial = spec({ "/files/{name}.json": { get: { parameters: [{ name: "v", in: "query" }] } } });
  assert.equal(ask(partial, "GET", "/files/x.json", "query", "v"), "documented");
  assert.deepEqual(pathParams("/files/{name}.json", "/files/x.json", "GET"), [
    { method: "GET", path: "/files/x.json", location: "path", name: "name", value: "x" },
  ]);
  assert.deepEqual(pathParams("/v{major}.{minor}/a", "/v2.7/a", "GET").map((row) => [row.name, row.value]), [["major", "2"], ["minor", "7"]]);

  const plain = spec({ "/users/{id}": { get: { parameters: [{ name: "q", in: "query" }] } } });
  for (const method of ["CONSTRUCTOR", "__PROTO__", "PARAMETERS", "SUMMARY", "FOO"]) {
    assert.equal(ask(plain, method, "/users/1", "query", "q"), "undocumented", method);
  }

  const node = { type: "object", additionalProperties: false, properties: { id: { type: "string" }, child: { $ref: "#/components/schemas/Node" } } };
  const tree = spec({ "/t": { post: body({ type: "object", additionalProperties: false, properties: { left: { $ref: "#/components/schemas/Node" }, right: { $ref: "#/components/schemas/Node" } } }) } }, { Node: node });
  assert.equal(ask(tree, "POST", "/t", "json", "left.id"), "documented");
  assert.equal(ask(tree, "POST", "/t", "json", "right.id"), "documented");
  assert.equal(ask(tree, "POST", "/t", "json", "right.child.child.id"), "documented");
  assert.equal(ask(tree, "POST", "/t", "json", "right.child.nope"), "undocumented");
});

// Reference implementation: the original regex-based comment stripping.
function normReference(value) {
  let v = String(value).replace(/\\x([0-9a-fA-F]{2})/g, (_, hex) => String.fromCharCode(parseInt(hex, 16)));
  for (let i = 0; i < 3; i += 1) {
    const next = v.replace(/\+/g, " ").replace(/%([0-9a-fA-F]{2})/g, (all, hex) => (parseInt(hex, 16) < 128 ? String.fromCharCode(parseInt(hex, 16)) : all));
    if (next === v) break;
    v = next;
  }
  v = v.replace(/\/\*!\d*([\s\S]*?)\*\//g, " $1 ");
  v = v.replace(/\/\*[\s\S]*?\*\//g, " ");
  return v.replace(/[ \t\r\f\v]+/g, " ").toLowerCase();
}

test("norm: linear comment stripping equals the regex version", () => {
  let seed = 20261121;
  const next = () => (seed = (seed * 1103515245 + 12345) & 0x7fffffff) / 0x7fffffff;
  const tokens = ["/*!", "/*", "*/", "/*!50000", "1", "9", "a", "union", " ", "\n", "%2f", "%2a", "*", "/", "!", "\\x2f", "+", "SELECT", "\t"];
  for (let i = 0; i < 30000; i += 1) {
    let text = "";
    for (let j = 0, n = Math.floor(next() * 14); j < n; j += 1) text += tokens[Math.floor(next() * tokens.length)];
    assert.equal(normSql(text), normReference(text), JSON.stringify(text));
  }
});

// The faithful view must never delete attacker-controlled text: a payload hidden in /*...*/ is invisible to
// every rule that reads a comment-stripped view, while the sink behind the app may still run it.
test("norm (faithful) keeps comment content; normSql strips it", () => {
  assert.equal(norm("/*<script>alert(1)</script>*/"), "/*<script>alert(1)</script>*/");
  assert.equal(norm("/*; cat /etc/passwd*/"), "/*; cat /etc/passwd*/");
  assert.equal(normSql("/*<script>alert(1)</script>*/"), " ");
  assert.equal(norm("1/*!50000 select*/2"), "1 select 2", "version-comment body is preserved");
});

test("norm: unterminated comment openers are linear", () => {
  for (const opener of ["/*!", "/*", "/*!50000"]) {
    const start = performance.now();
    norm(opener.repeat(100000));
    assert.ok(performance.now() - start < 1500, `${opener} x100000`);
  }
});

test("B4: repeated newlines no longer blow up inspect()", () => {
  // 4000 newlines took 20 s before the rewrite; 20000 now finish in a few milliseconds.
  for (const text of ["\n".repeat(20000), "\n ".repeat(10000), "\r\n".repeat(10000), ";ls ".repeat(5000), "%0a".repeat(20000)]) {
    const start = performance.now();
    inspect("q", text, pack);
    assert.ok(performance.now() - start < 1500, JSON.stringify(text.slice(0, 8)));
  }
});
