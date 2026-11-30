import assert from "node:assert/strict";
import test from "node:test";
import { compileSegment, matchSegment } from "../src/request/segment.js";

// The matcher this module replaced: the template compiled to one regular expression.
function regexOf(token) {
  const names = [];
  let source = "";
  token.split(/\{([^}]+)\}/).forEach((piece, index) => {
    if (index % 2 === 1) {
      names.push(piece);
      source += "([^/]+)";
    } else {
      source += piece.replace(/[.*+?^${}()|[\]\\]/g, "\\$&");
    }
  });
  return { regex: new RegExp(`^${source}$`), names };
}

function* strings(alphabet, maxLength) {
  yield "";
  let level = [""];
  for (let length = 1; length <= maxLength; length += 1) {
    const next = [];
    for (const prefix of level) for (const ch of alphabet) next.push(prefix + ch);
    yield* next;
    level = next;
  }
}

test("segment matcher gives the same captures as the regex it replaced, on every short string", () => {
  const tokens = [
    "{a}", "{a}.json", "v{a}.{b}", "{a}-{b}", "{a}{b}", "x{a}", "{a}x", "{a}.{b}.{c}", "{a}..{b}", "p{a}q{b}r", "{a}-{b}-{c}-{d}", "lit", "{",
    "a{x}a", "{x}a{y}a",
  ];
  let compared = 0;
  for (const token of tokens) {
    const segment = compileSegment(token);
    const old = regexOf(token);
    assert.deepEqual(segment.names, old.names, token);
    for (const text of strings(["a", ".", "-"], 8)) {
      const hit = old.regex.exec(text);
      const got = matchSegment(segment, text);
      assert.deepEqual(got, hit ? hit.slice(1) : null, `${token} vs ${JSON.stringify(text)}`);
      compared += 1;
    }
  }
  assert.ok(compared > 100000);
});

test("segment matcher: an 800-byte path against four placeholders is linear (the regex took 56 s)", () => {
  const segment = compileSegment("{a}-{b}-{c}-{d}.json");
  const started = Date.now();
  assert.equal(matchSegment(segment, `${"-".repeat(800)}x`), null);
  assert.equal(matchSegment(segment, "-".repeat(800)), null);
  assert.deepEqual(matchSegment(segment, `a-b-c-${"d".repeat(700)}.json`), ["a", "b", "c", "d".repeat(700)]);
  assert.ok(Date.now() - started < 500, `took ${Date.now() - started} ms`);
});

test("segment matcher: compiled tokens are cached and a literal-only token compares exactly", () => {
  assert.equal(compileSegment("{n}.json"), compileSegment("{n}.json"));
  assert.deepEqual(matchSegment(compileSegment("a+b{x}"), "a+bQ"), ["Q"]);
  assert.equal(matchSegment(compileSegment("a+b{x}"), "aab"), null, "the plus sign is literal");
  assert.deepEqual(matchSegment(compileSegment("{broken"), "{broken"), []);
});
