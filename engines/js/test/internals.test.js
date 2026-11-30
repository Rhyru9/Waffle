// Unit tests for the helpers behind the Python-faithful views (html.unescape, str.lower, str.strip, v3 view
// construction) and for the review fixes (B1, B8, B11).
import assert from "node:assert/strict";
import test from "node:test";
import { HTML5, PY_META } from "../src/py/data.js";
import { unescapeHtml } from "../src/py/html.js";
import { pyLower } from "../src/py/lower.js";
import { pyStrip } from "../src/py/strip.js";
import { norm } from "../src/v3/norm.js";
import { unwrap } from "../src/v3/unwrap.js";
import { buildViews } from "../src/v3/views.js";

// Expected values below were produced by Python's html.unescape / str.lower() (see tools/check_pytables.py
// for the exhaustive comparison).
test("html.unescape: numeric references follow Python (WHATWG table, U+FFFD, forbidden code points)", () => {
  const cases = [
    ["&#x110000;", "\ufffd"], ["&#1114112;", "\ufffd"], ["&#9999999;", "\ufffd"], ["&#x0000000000110000;", "\ufffd"],
    ["&#0;", "\ufffd"], ["&#xd800;", "\ufffd"], ["&#x80;", "\u20ac"], ["&#128;", "\u20ac"], ["&#x9f;", "\u0178"],
    ["&#xfffe;", ""], ["&#xfdd0;", ""], ["&#x1fffe;", ""], ["&#8;", ""], ["&#127;", ""],
    ["&#x3c;", "<"], ["&#0000060;", "<"], ["&#13;", "\r"], ["&#xa0;", "\u00a0"], ["&#x10fffd;", "\u{10fffd}"], ["&#xe000;", "\ue000"],
  ];
  for (const [input, expected] of cases) assert.equal(unescapeHtml(input), expected, input);
});

test("html.unescape: ONE pass, names with or without the semicolon, longest legacy prefix", () => {
  assert.equal(unescapeHtml("&amp;lt;"), "&lt;");
  assert.equal(unescapeHtml("&amp;#60;"), "&#60;");
  assert.equal(unescapeHtml("&#38;lt;"), "&lt;");
  assert.equal(unescapeHtml("&lt"), "<");
  assert.equal(unescapeHtml("&LT"), "<");
  assert.equal(unescapeHtml("&ltx;"), "<x;");
  assert.equal(unescapeHtml("&amp"), "&");
  assert.equal(unescapeHtml("&ampx;"), "&x;");
  assert.equal(unescapeHtml("&copyx;"), "\u00a9x;");
  assert.equal(unescapeHtml("&notit;"), "\u00acit;");
  assert.equal(unescapeHtml("&notin;"), "\u2209");
});

test("html.unescape: only real HTML5 names, never Object.prototype members", () => {
  for (const name of ["constructor", "__proto__", "tostring", "hasownproperty", "valueof"]) {
    assert.equal(unescapeHtml(`&${name};`), `&${name};`, name);
  }
  assert.equal(HTML5.size, 2231);
  assert.equal(unescapeHtml("&colon;&lpar;&rpar;&lt;&gt;&quot;&apos;&semi;&equals;"), ":()<>\"';=");
  // The table is case-sensitive: &Tab; and &NewLine; are names, &tab; and &newline; are not.
  assert.equal(unescapeHtml("&Tab;&NewLine;"), "\t\n");
  assert.equal(unescapeHtml("&tab;&newline;"), "&tab;&newline;");
});

test("str.lower(): full case mapping and the final-sigma rule, independent of the runtime's Unicode version", () => {
  assert.equal(pyLower("ABC"), "abc");
  assert.equal(pyLower("\u0130"), "i\u0307");
  assert.equal(pyLower("\u212a"), "k");
  assert.equal(pyLower("A\u03a3"), "a\u03c2");
  assert.equal(pyLower("A\u03a3B"), "a\u03c3b");
  assert.equal(pyLower("\u03a3"), "\u03c3");
  assert.equal(pyLower("A.\u03a3"), "a.\u03c2");
  assert.equal(pyLower("\ua7cb"), "\ua7cb", "U+A7CB is a Unicode 16 letter: Python 3.13 does not lowercase it, Node's ICU does");
  assert.match(PY_META.python, /^3\./);
});

test("norm: lowercases like Python and keeps \\n", () => {
  assert.equal(norm("A%0AB+C"), "a\nb c");
  assert.equal(norm("%2527"), "'");
  assert.equal(norm("\\x41\\xe9"), "a\u00e9", "\\xNN becomes U+00NN");
});

test("norm: unquote_plus decodes UTF-8 like Python (urllib.parse, errors=replace)", () => {
  assert.equal(norm("a%c2%a0b"), "a\u00a0b");
  assert.equal(norm("%e2%82%ac"), "\u20ac");
  assert.equal(norm("%f0%9f%98%80"), "\u{1f600}");
  assert.equal(norm("%a0"), "\ufffd", "a lone continuation byte is U+FFFD");
  assert.equal(norm("%e2%82"), "\ufffd", "a truncated sequence is ONE U+FFFD");
  assert.equal(norm("%e0%80"), "\ufffd\ufffd", "E0 80 is overlong: E0 and 80 are replaced separately");
  assert.equal(norm("%ed%a0%80"), "\ufffd\ufffd\ufffd", "an encoded surrogate is ill-formed");
  assert.equal(norm("%c2\u00e9%a0"), "\ufffd\u00e9\ufffd", "a character >= U+0080 splits the ASCII runs");
  assert.equal(norm("%41%zz%4"), "a%zz%4", "% without two hex digits stays");
  assert.equal(norm("%25c2%25a0"), "\u00a0", "second round decodes what the first produced");
});

test("norm: /*!<digits> uses Unicode \\d like Python", () => {
  assert.equal(norm("1/*!50000 select*/2"), "1 select 2");
  assert.equal(norm("1/*!\u0665\u0660 select*/2"), "1 select 2", "Arabic-Indic digits are \\d");
  assert.equal(norm("1/*!\u{1d7d8}9 select*/2"), "1 select 2", "astral digits are \\d");
  assert.equal(norm("1/*!\u00b2 select*/2"), "1 \u00b2 select 2", "superscript two is not \\d: it stays in the body");
  assert.equal(norm("a/*! x"), "a/*! x", "unterminated stays");
});

test("unwrap: ${lower|upper:x} before ${..:-x}, up to 4 rounds", () => {
  assert.equal(unwrap("${${lower:j}ndi:x}"), "${jndi:x}");
  assert.equal(unwrap("${${::-j}${::-n}di}"), "${jndi}");
  assert.equal(unwrap("${a}"), "${a}");
});

test("views follow score_classes() of v3: redirect gate on the stripped key, key itself unstripped", () => {
  const gate = /^(?:next|url)$/u;
  assert.equal(buildViews("\u00a0next\u00a0", "//x", gate).g, "//x");
  assert.equal(buildViews("\u001cnext", "//x", gate).g, "//x");
  assert.equal(buildViews("\ufeffnext", "//x", gate).g, null);
  assert.equal(buildViews("\u180enext", "//x", gate).g, null);
  assert.equal(buildViews("q", "//x", gate).g, null);
  assert.equal(buildViews(" Next ", "//x", gate).k, " next ");
});

test("views: a parameter name containing \\x1f moves the key/value boundary, as in v3", () => {
  const gate = /^(?:next|url)$/u;
  const views = buildViews("ne\x1fxt", "//x", gate);
  assert.equal(views.k, "ne");
  assert.equal(views.n, "xt\x1f//x");
  assert.equal(views.g, null);
  assert.equal(buildViews("\x1fnext", "//x", gate).k, "");
});

test("views: h decodes entities (also without \";\") and j resolves lookups", () => {
  const gate = /^$/u;
  assert.equal(buildViews("q", "&LTscript&GT", gate).h, "<script>");
  assert.equal(buildViews("q", "${${lower:J}ndi:x}", gate).j, "${jndi:x}");
  assert.equal(buildViews("q", "A\u03a3", gate).r, "a\u03c2");
});
