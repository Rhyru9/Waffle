import assert from "node:assert/strict";
import test from "node:test";
import { root } from "./helpers/badpack.js";
import { loadPack } from "../src/pack/load.js";
import { inspect } from "../src/v3/score.js";

// Hostile repetitions must not make the engine slower than linear. Same shapes as engines/php/test/linear.php.
// The bound is generous; what it catches is a quadratic step in norm, the views or the lookup resolver, which would
// take many seconds at this size.
const n = 40000;
const shapes = {
  "/* repeated": "/*".repeat(n),
  "/*! repeated": "/*!".repeat(n),
  "/*!12345 repeated": "/*!12345".repeat(n),
  "a/*b repeated, never closed": "a/*b ".repeat(n),
  "*/ repeated": "*/".repeat(n),
  "% repeated": "%".repeat(n),
  "%41 repeated": "%41".repeat(n),
  "&# repeated": "&#".repeat(n),
  "${ repeated": "${".repeat(n),
  "${lower: repeated": "${lower:".repeat(n),
  newlines: "\n".repeat(n),
  "spaces then a payload": `${" ".repeat(n)}union select 1`,
};

const pack = await loadPack(root);
for (const [name, value] of Object.entries(shapes)) {
  test(`engine stays linear on: ${name}`, () => {
    const started = Date.now();
    inspect("q", value, pack);
    assert.ok(Date.now() - started < 1500, `took ${Date.now() - started} ms for ${n} repetitions`);
  });
}
