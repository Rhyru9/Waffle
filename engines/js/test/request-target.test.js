import assert from "node:assert/strict";
import test from "node:test";
import { pathOnly, splitTarget } from "../src/request/target.js";

test("splitTarget: path and query", () => {
  assert.deepEqual(splitTarget("/a?x=1"), { path: "/a", query: "x=1" });
  assert.deepEqual(splitTarget("/a"), { path: "/a", query: "" });
  assert.deepEqual(splitTarget(""), { path: "/", query: "" });
  assert.deepEqual(splitTarget(undefined), { path: "/", query: "" });
  assert.deepEqual(splitTarget("?x=1"), { path: "/", query: "x=1" });
});

test("splitTarget: only a leading scheme:// makes a target absolute", () => {
  assert.deepEqual(splitTarget("/a?u=http://h/?z"), { path: "/a", query: "u=http://h/?z" });
  assert.deepEqual(splitTarget("/fetch?url=http://169.254.169.254/latest/"), { path: "/fetch", query: "url=http://169.254.169.254/latest/" });
  assert.deepEqual(splitTarget("http://h.test/p?q=1#f"), { path: "/p", query: "q=1" });
  assert.deepEqual(splitTarget("http://h.test"), { path: "/", query: "" });
  assert.deepEqual(splitTarget("http://[bad/p?q=1"), { path: "/p", query: "q=1" });
});

test("splitTarget: a relative target keeps '#', pathOnly drops the query", () => {
  assert.deepEqual(splitTarget("/a?q=1#x"), { path: "/a", query: "q=1#x" });
  assert.equal(pathOnly("/a/b?c=d"), "/a/b");
});
