// Python `re` (str, no flags) -> JS RegExp translation. The exhaustive comparison with Python over every
// code point is tools/check_pytables.py (pytables.test.js runs it); these are the readable cases.
import assert from "node:assert/strict";
import test from "node:test";
import { compilePy, pyToJs } from "../src/py/dialect.js";

const matches = (pattern, text) => compilePy(pattern).test(text);

test("\\w \\d \\s are Unicode like Python's, not ASCII like JS's", () => {
  assert.ok(matches("^\\w+$", "café"));
  assert.ok(matches("^\\d$", "٣"), "ARABIC-INDIC DIGIT THREE");
  assert.ok(matches("^\\s$", "\u0085"));
  assert.ok(matches("^\\s$", "\u001c"), "Python \\s includes U+001C..U+001F");
  assert.ok(!matches("\\s", "᠎"), "...and not U+180E");
  assert.ok(!matches("\\s", "﻿"));
  assert.ok(!matches("\\w", " "));
});

test("\\b is a Unicode word boundary", () => {
  assert.ok(!matches("\\bselect", "éselect"), "e-acute is a word character: no boundary");
  assert.ok(matches("\\bselect", "-select"));
  assert.ok(matches("select\\b", "select "));
  assert.ok(!matches("select\\b", "selecté"));
  assert.ok(matches("\\bx\\w", "!xa"));
});

test(". excludes only \\n, and $ matches before a final \\n", () => {
  assert.ok(matches("^a.b$", "a\rb"));
  assert.ok(matches("^a.b$", "a b"));
  assert.ok(!matches("^a.b$", "a\nb"));
  assert.ok(matches("a$", "a\n"));
  assert.ok(!matches("a$", "a\n\n"));
  assert.ok(!matches("a$", "a\r\n"));
  assert.ok(matches("a$", "a"));
});

test("shorthands inside a class, negated forms, and the rest is copied unchanged", () => {
  assert.ok(matches("^[\\w.]+$", "é.٣"));
  assert.ok(matches("^[^\\w]$", "-"));
  assert.ok(!matches("^[^\\w]$", "é"));
  assert.ok(matches("^\\W$", " "));
  assert.ok(matches("(['\"])\\w*\\1", "'abc'"));
  assert.equal(pyToJs("a|b(?:c)+\\d{2,3}"), `a|b(?:c)+${pyToJs("\\d")}{2,3}`);
});

test("constructs whose meaning differs between Pythons or that cannot be translated are refused", () => {
  assert.throws(() => pyToJs("a\\Bb"), /\\B/);
  assert.throws(() => pyToJs("[]a]"));
  assert.throws(() => pyToJs("[abc"));
  assert.throws(() => pyToJs("abc\\"));
});

// What Python reads one way and another engine another way must be refused, not translated: a pattern that needs it
// has to fail at load. (Today's V8 rejects most of these on its own; a newer V8 accepts (?i:..) with other folding
// rules. This list is the same one engines/php/test/dialect.php holds for PHP.)
const REFUSED = [
  ["inline flag i", "(?i)ab"], ["inline flag s", "(?s)a.b"], ["inline flag m", "(?m)^b$"], ["inline flag x", "(?x) a b"],
  ["inline flag a", "(?a)\\w"], ["inline flag u", "(?u)\\w"], ["inline flag L", "(?L)a"], ["two inline flags", "(?is)a.B"],
  ["scoped flag", "(?i:a)b"], ["scoped flag off", "x(?-i:a)b"], ["flag group after text", "ab(?i)"],
  ["\\Z", "ab\\Z"], ["\\Z in a class", "[\\Z]"], ["{,n}", "a{,3}b"], ["{,}", "a{,}b"], ["{,n} after a group", "(?:ab){,2}"],
  ["\\B", "a\\Bb"], ["literal ] first in a class", "[]a]b"],
];
// Not in this list on purpose: (?P<n>..) and (?P=n). Python spells named groups that way, JS does not accept it and says so
// (fail-closed); v3 has no named groups. Same for \\A (JS has no such anchor); v3 does not use it.
const ACCEPTED = [
  "(?:ab)+", "(?=a)a", "(?!a)\\w", "(?<=a)b", "(?<!a)b", "(?:a+)b",
  "a{2}", "a{2,}", "a{2,3}?", "\\{,3\\}", "[{,]", "a\\{,b", "a|b", "ab$",
];

test("constructs that PCRE or a newer V8 would read differently from Python are refused", () => {
  for (const [name, pattern] of REFUSED) {
    assert.throws(() => pyToJs(pattern), Error, `${name}: ${pattern}`);
    assert.throws(() => pyToJs(pattern, { ascii: true }), Error, `${name} (ascii): ${pattern}`);
    assert.throws(() => compilePy(pattern), Error, `${name} (compilePy): ${pattern}`);
  }
});

test("the escaped and in-class forms of the refused punctuation are still fine", () => {
  for (const pattern of ACCEPTED) {
    assert.doesNotThrow(() => compilePy(pattern), pattern);
  }
});

test("a mandatory word character next to \\b uses the cheap form and still agrees", () => {
  // \bselect -> (?<!W)select ; both forms must give the same answer on every neighbour.
  for (const left of ["", " ", "a", "_", "é", "٣", " ", "​"]) {
    const expected = left === "" || !/[\p{L}\p{N}_]/u.test(left) ? true : false;
    assert.equal(matches("\\bselect", `${left}select`), expected, JSON.stringify(left));
  }
});
