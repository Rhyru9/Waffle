import assert from "node:assert/strict";
import test from "node:test";
import { unquotePlus } from "../src/py/urlquote.js";

// Expected values come from Python 3.13 urllib.parse.unquote_plus (the call contoh.norm() makes).
const PYTHON = [
  ["a+b", "a b"], ["%41%", "A%"], ["%a0", "�"], ["%c2%a0", " "], ["%e2%82", "�"], ["%e2%82%ac", "€"],
  ["%f0%9f%98%80", "😀"], ["%f0%9f%98", "�"], ["%", "%"], ["%4", "%4"], ["%zz", "%zz"],
  ["x%c3é%a9", "x�é�"], ["é%41", "éA"], ["%00", "\u0000"], ["%ff%fe", "��"],
  ["+%2b+", " + "], ["%c0%af", "��"], ["%ed%a0%80", "���"],
];

test("unquotePlus equals Python unquote_plus on the cases that tell the semantics apart", () => {
  for (const [input, expected] of PYTHON) assert.equal(unquotePlus(input), expected, JSON.stringify(input));
});

test("unquotePlus: a character above U+007F ends the run of escaped bytes (the old decodeURIComponent threw instead)", () => {
  assert.equal(unquotePlus("%c3é%a9"), "�é�");
  assert.equal(unquotePlus("%c3%a9é%c3%a9"), "ééé");
});

test("unquotePlus: linear on a long value", () => {
  const started = Date.now();
  assert.equal(unquotePlus("%41".repeat(200000)), "A".repeat(200000));
  assert.equal(unquotePlus("%".repeat(200000)), "%".repeat(200000));
  assert.equal(unquotePlus("+".repeat(200000)), " ".repeat(200000));
  assert.ok(Date.now() - started < 1000);
});
