import assert from "node:assert/strict";
import test from "node:test";
import { observation, observeHar, observeParamlog } from "../src/request/observe.js";

const pick = (rows, location) => rows.filter((row) => row.location === location).map((row) => [row.name, row.value]);

test("observation: normalises method and path, rejects an unknown location", () => {
  assert.deepEqual(observation("get", "/a?x=1", "query", "x", null), { method: "GET", path: "/a", location: "query", name: "x", value: "" });
  assert.throws(() => observation("GET", "/", "body", "x", "1"), /lokasi ditolak/);
});

test("paramlog: query decoding keeps what a stray escape does not break", () => {
  const rows = observeParamlog({ method: "GET", uri: "/s?q=%27%20OR%201%3D1%20--%20%&lang=%e4%b8%ad" });
  assert.deepEqual(pick(rows, "query"), [["q", "' OR 1=1 -- %"], ["lang", "中"]]);
});

test("paramlog: JSON and form bodies are flattened, other content types are not read", () => {
  assert.deepEqual(pick(observeParamlog({ method: "POST", uri: "/a", ctype: "application/json", body: '{"u":{"n":"x"}}' }), "json"), [["u.n", "x"]]);
  assert.deepEqual(pick(observeParamlog({ method: "POST", uri: "/a", ctype: "application/x-www-form-urlencoded", body: "a=1&b=%32" }), "form"), [["a", "1"], ["b", "2"]]);
  assert.deepEqual(observeParamlog({ method: "POST", uri: "/a", ctype: "text/plain", body: "a=1" }), []);
  assert.deepEqual(pick(observeParamlog({ method: "POST", uri: "/a", ctype: "application/json", body: "{not json" }), "json"), [["$", "{not json"]]);
});

test("HAR: queryString entries already in the URL are not repeated, the rest are added", () => {
  const rows = observeHar({ request: { method: "GET", url: "http://h.test/a?x=1", queryString: [{ name: "x", value: "1" }, { name: "y", value: "2" }] } });
  assert.deepEqual(pick(rows, "query"), [["x", "1"], ["y", "2"]]);
});

test("HAR: a Cookie header becomes cookie rows when request.cookies is absent, and is not a header row", () => {
  const rows = observeHar({ request: { method: "GET", url: "/a", headers: [{ name: "Cookie", value: "sid=abc; theme=dark;broken; =x" }, { name: "X-Id", value: "7" }] } });
  assert.deepEqual(pick(rows, "cookie"), [["sid", "abc"], ["theme", "dark"]]);
  assert.deepEqual(pick(rows, "header"), [["X-Id", "7"]]);
  const both = observeHar({ request: { method: "GET", url: "/a", headers: [{ name: "Cookie", value: "sid=header" }], cookies: [{ name: "sid", value: "list" }] } });
  assert.deepEqual(pick(both, "cookie"), [["sid", "list"]]);
});

test("HAR: 30000 queryString entries are merged in linear time", () => {
  const queryString = Array.from({ length: 30000 }, (_, i) => ({ name: `p${i}`, value: String(i) }));
  const url = `/a?${queryString.slice(0, 15000).map((item) => `${item.name}=${item.value}`).join("&")}`;
  const started = Date.now();
  const rows = observeHar({ request: { method: "GET", url, queryString } });
  assert.equal(pick(rows, "query").length, 30000);
  assert.ok(Date.now() - started < 1500, `took ${Date.now() - started} ms`);
});

test("HAR: postData params and text are both understood", () => {
  const params = observeHar({ request: { method: "POST", url: "/a", postData: { params: [{ name: "a", value: "1" }] } } });
  assert.deepEqual(pick(params, "form"), [["a", "1"]]);
  const text = observeHar({ request: { method: "POST", url: "/a", postData: { mimeType: "application/json", text: '{"a":[1]}' } } });
  assert.deepEqual(pick(text, "json"), [["a[*]", "1"]]);
  assert.deepEqual(observeHar({ request: { method: "POST", url: "/a", postData: { mimeType: "text/plain", text: "a=1" } } }), []);
});
