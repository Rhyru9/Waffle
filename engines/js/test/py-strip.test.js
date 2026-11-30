import assert from "node:assert/strict";
import test from "node:test";
import { pyStrip } from "../src/py/strip.js";

test("pyStrip removes exactly what Python str.strip() removes", () => {
  const stripped = [..."\t\n\v\f\r\x1c\x1d\x1e\x1f \x85\xa0\u1680\u2000\u2001\u200a\u2028\u2029\u202f\u205f\u3000"];
  for (const ch of stripped) assert.equal(pyStrip(`${ch}k${ch}`), "k", `U+${ch.codePointAt(0).toString(16)}`);
  for (const ch of ["\ufeff", "\u200b", "\u180e", "\u0000", "\u00ad"]) {
    assert.equal(pyStrip(`${ch}k${ch}`), `${ch}k${ch}`, `U+${ch.codePointAt(0).toString(16)} is not whitespace in Python`);
  }
  assert.equal(pyStrip(" a b "), "a b");
});
