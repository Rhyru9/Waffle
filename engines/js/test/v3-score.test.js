import assert from "node:assert/strict";
import test from "node:test";
import { loadPack } from "../src/pack/load.js";
import { classify, inspect, scoreClasses } from "../src/v3/score.js";
import { root } from "./helpers/badpack.js";

const pack = await loadPack(root);

// A pack of two hand-made classes: only the scoring rules are under test, not the patterns of the real pack.
const rule = (id, family, weight, view, source) => ({ id, family, weight, view, rx: new RegExp(source, "u") });
const mini = (threshold = 3) => ({
  threshold,
  redirectKey: /^next$/u,
  classes: [
    { id: "first", rules: [rule("first.a", "fa", 2, "n", "alpha"), rule("first.b", "fb", 1, "n", "beta"), rule("first.c", "fa", 1, "n", "gamma")] },
    { id: "second", rules: [rule("second.a", "sa", 3, "n", "alpha"), rule("second.k", "sk", 2, "k", "^id$"), rule("second.g", "sg", 1, "g", "//")] },
  ],
});

// Expected values come from deteksi_luas_v3.classify_kv on the real v3 file (class, sorted families).
const PYTHON = [
  ["q", "1 union select 2", ["sqli", ["subquery", "union"]]],
  ["q", "<script>alert(1)</script>", ["xss", ["call", "tag"]]],
  ["next", "//evil.test", ["redirect", ["redir_proto_rel"]]],
  ["q", "plain text", [null, []]],
  ["q", "../../etc/passwd", ["traversal", ["dotdot", "file"]]],
  ["q", "${jndi:ldap://x/a}", ["jndi", ["jndi_bare", "jndi_scheme"]]],
  ["q", "1' or '1'='1", ["sqli", ["boolean", "quote"]]],
];

test("inspect equals classify_kv of v3 on the real pack", () => {
  for (const [param, value, [cls, families]] of PYTHON) {
    const got = inspect(param, value, pack);
    assert.equal(got?.class ?? null, cls, `${param}=${value}`);
    assert.deepEqual(got?.families ?? [], families, `${param}=${value}`);
  }
});

test("scoreClasses returns one entry per class, in pack order, with the rules that fired and sorted unique families", () => {
  const scored = scoreClasses("q", "alpha beta gamma", mini());
  assert.deepEqual(scored.map((entry) => entry.class), ["first", "second"]);
  assert.deepEqual(scored[0], { class: "first", score: 4, rules: ["first.a", "first.b", "first.c"], families: ["fa", "fb"] });
  assert.deepEqual(scored[1], { class: "second", score: 3, rules: ["second.a"], families: ["sa"] });
  assert.equal(scoreClasses("q", "zzz", pack).length, pack.classes.length);
});

test("the highest score wins, the earliest class wins a tie, nothing below the threshold wins", () => {
  assert.equal(inspect("q", "alpha beta gamma", mini())?.class, "first", "4 against 3");
  assert.equal(inspect("q", "alpha", mini(2))?.class, "second", "2 against 3");
  assert.equal(inspect("q", "alpha", mini(3))?.class, "second", "only the second reaches 3");
  const tied = mini();
  tied.classes[0].rules[0].weight = 3;
  assert.equal(inspect("q", "alpha", tied)?.class, "first", "3 against 3: the earlier class");
  assert.equal(inspect("q", "alpha", mini(4)), null, "threshold above every score");
  assert.equal(inspect("q", "nothing", mini()), null);
});

test("view k reads the parameter name, view g only fires for a redirect key", () => {
  assert.deepEqual(scoreClasses("id", "x", mini())[1].rules, ["second.k"]);
  assert.deepEqual(scoreClasses("ID", "x", mini())[1].rules, ["second.k"], "the key is normalised (lower-cased)");
  assert.deepEqual(scoreClasses("q", "//x", mini())[1].rules, []);
  assert.deepEqual(scoreClasses("next", "//x", mini())[1].rules, ["second.g"]);
  assert.deepEqual(scoreClasses(" next ", "//x", mini())[1].rules, ["second.g"], "the gate strips the key, view k does not");
});

test("classify (no parameter name) has no key: views k and g are skipped, a \\x1f in the value still splits", () => {
  assert.deepEqual(scoreClasses(null, "//x", mini())[1].rules, []);
  assert.deepEqual(scoreClasses(null, "id\x1fx", mini())[1].rules, ["second.k"]);
  assert.equal(classify("alpha beta gamma", mini())?.class, "first");
  assert.equal(classify("plain text", pack), null);
});
