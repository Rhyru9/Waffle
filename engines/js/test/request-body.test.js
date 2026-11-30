import assert from "node:assert/strict";
import test from "node:test";
import { bodyLocation, flattenForm, flattenJson, normName, parseQueryString } from "../src/request/body.js";

test("flattenJson: names join keys with '.', array indexes become [*], a scalar root is $", () => {
  assert.deepEqual(flattenJson('{"a":{"b":1},"items":[{"sku":"x"},{"sku":"y"}],"n":null}'), [
    ["a.b", "1"], ["items[*].sku", "x"], ["items[*].sku", "y"], ["n", ""],
  ]);
  assert.deepEqual(flattenJson('[[1,2],[3]]'), [["[*][*]", "1"], ["[*][*]", "2"], ["[*][*]", "3"]]);
  assert.deepEqual(flattenJson('"abc"'), [["$", "abc"]]);
  assert.deepEqual(flattenJson("{}"), []);
});

test("flattenJson: a body that is not valid JSON is one row named $, not zero rows", () => {
  for (const text of ['{"a": "<script>",}', "{'a':1}", "﻿{\"a\":1}", "NaN", "{\"a\": 1} trailing"]) {
    assert.deepEqual(flattenJson(text), [["$", text]], text);
  }
});

test("flattenJson: 20000 levels of nesting do not overflow the stack", () => {
  const depth = 20000;
  const text = `${'{"k":'.repeat(depth)}1${"}".repeat(depth)}`;
  let rows;
  try {
    rows = flattenJson(text);
  } catch (error) {
    assert.fail(`threw ${error.name}`);
  }
  // JSON.parse itself may refuse this depth; either way the answer is rows, never an exception
  assert.equal(rows.length, 1);
});

test("flattenJson: 5000 levels are walked completely", () => {
  const depth = 5000;
  const rows = flattenJson(`${'{"k":'.repeat(depth)}7${"}".repeat(depth)}`);
  assert.equal(rows.length, 1);
  assert.equal(rows[0][1], "7");
  assert.equal(rows[0][0].split(".").length, depth);
});

test("parseQueryString and flattenForm decode like v3 (unquote_plus): one bad escape does not undo the rest", () => {
  assert.deepEqual(parseQueryString("a=%41%&b=1+1&c"), [["a", "A%"], ["b", "1 1"], ["c", ""]]);
  assert.deepEqual(parseQueryString("q=%ff"), [["q", "�"]]);
  assert.deepEqual(parseQueryString("q=%c2%a0"), [["q", " "]]);
  assert.deepEqual(parseQueryString("&&a=1&"), [["a", "1"]]);
  assert.deepEqual(parseQueryString("a=b=c"), [["a", "b=c"]]);
  assert.deepEqual(flattenForm("items%5B0%5D.sku=1&items[3].sku=2"), [["items[*].sku", "1"], ["items[*].sku", "2"]]);
});

test("bodyLocation and normName", () => {
  assert.equal(bodyLocation("application/json; charset=utf-8"), "json");
  assert.equal(bodyLocation("Application/X-WWW-Form-Urlencoded"), "form");
  assert.equal(bodyLocation("multipart/form-data; boundary=x"), "");
  assert.equal(bodyLocation(undefined), "");
  assert.equal(normName("a[0].b[12][3]"), "a[*].b[*][*]");
});
