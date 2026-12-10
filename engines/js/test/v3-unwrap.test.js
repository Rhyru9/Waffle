import assert from "node:assert/strict";
import test from "node:test";
import { unwrap } from "../src/v3/unwrap.js";

// Expected values come from deteksi_luas_v3._unwrap on the real v3 file (except "${lower:ab}", now in LOG4J below).
const PYTHON = [
  ["${lower:J}ndi", "Jndi"], ["${${lower:J}ndi:x}", "${Jndi:x}"], ["${${::-j}ndi:ldap://x/a}", "${jndi:ldap://x/a}"],
  ["${upper:a}${lower:B}", "aB"], ["${${${::-j}${::-n}di:x}}", "${${jndi:x}}"], ["${a:b-c}", "c"], ["${a:b-}", "${a:b-}"],
  ["plain", "plain"], ["${${${${${lower:a}}}}}", "${${${${a}}}}"], ["${x:y-é}", "é"],
  ["${lower:😀}", "😀"],
  // Nesting depth: each round opens exactly one layer, and v3 stops after four rounds (values from the real _unwrap).
  ["${a:b-x}", "x"], ["${a:b-${a:b-${a:b-${a:b-x}}}}", "x"], ["${a:b-${a:b-${a:b-${a:b-${a:b-x}}}}}", "${a:b-x}"],
  ["${a:b-${a:b-${a:b-${a:b-${a:b-${a:b-x}}}}}}", "${a:b-${a:b-x}}"],
  ["${a:b-${a:b-${a:b-${lower:x}}}}", "x"], ["${a:b-${a:b-${a:b-${a:b-${a:b-${lower:x}}}}}}", "${a:b-x}"],
  ["${::-${::-${::-${::-j}}}}", "j"], ["${::-${::-${::-${::-${::-j}}}}}", "${::-j}"],
];

// Where unwrap deliberately differs from v3 (see src/v3/unwrap.js). v3 opened one character only, so it left the
// first five closed and the jndi rules never saw "ldap"; it also opened ${jndi:...} itself ("...a-b}" -> "b").
const LOG4J = [
  ["${lower:ab}", "ab"], ["${jndi:${lower:ldap}://x/a}", "${jndi:ldap://x/a}"], ["${jndi:${upper:rmi}://x/a}", "${jndi:rmi://x/a}"],
  ["${jndi:${::-ldap}://x/a}", "${jndi:ldap://x/a}"], ["${jndi:${date:'ldap'}://x/a}", "${jndi:ldap://x/a}"],
  ["${jndi:ld${lower:ap}://x/a}", "${jndi:ldap://x/a}"], ["${jndi:ld${::-}ap://x/a}", "${jndi:ldap://x/a}"],
  ["${env:a-b:-ldap}", "ldap"], ["${::-}", ""], ["${lower:}", ""], ["${home:-/tmp}", "/tmp"], ["${a:b-cd-e}", "e"],
  ["${jndi:ldap://x/a-b}", "${jndi:ldap://x/a-b}"], ["${jndi:ldap://x/a:-b}", "${jndi:ldap://x/a:-b}"],
  ["${ jndi :ldap://x/a-b}", "${ jndi :ldap://x/a-b}"], ["${${::-j}ndi:ldap://x/a-b}", "${jndi:ldap://x/a-b}"],
  ["${date:'l'd}", "${date:'l'd}"], ["${\u0085jndi:ldap://x/a-b}", "b"], ["${\ufeffjndi:ldap://x/a-b}", "b"],
];

test("unwrap equals v3 _unwrap", () => {
  for (const [input, expected] of PYTHON) assert.equal(unwrap(input), expected, input);
});

test("unwrap opens lookups of any length like Log4j, and never opens ${jndi:...}", () => {
  for (const [input, expected] of LOG4J) assert.equal(unwrap(input), expected, input);
});

// The check that pins the round count. One round opens one layer of "${a:b-@}" nesting, so a loop of three rounds
// leaves a depth-4 value half open and a loop of five opens a depth-5 value that v3 leaves closed.
// (The older vector "${${${${${lower:a}}}}}" stops changing after round 1 and says nothing about the count.)
function nest(layer, depth, core) {
  let s = core;
  for (let i = 0; i < depth; i += 1) s = layer.replace("@", () => s);
  return s;
}

test("unwrap opens one layer per round and stops after four rounds, like v3", () => {
  for (const layer of ["${a:b-@}", "${::-@}", "${x:y-@}"]) {
    for (let depth = 1; depth <= 9; depth += 1) {
      const want = depth <= 4 ? "j" : nest(layer, depth - 4, "j");
      assert.equal(unwrap(nest(layer, depth, "j")), want, `${layer} depth ${depth}`);
    }
  }
});

test("unwrap: ${lower:x} opens in the same round as the default layer around it", () => {
  for (let depth = 1; depth <= 8; depth += 1) {
    const want = depth <= 4 ? "x" : nest("${a:b-@}", depth - 4, "x");
    assert.equal(unwrap(nest("${a:b-@}", depth, "${lower:x}")), want, `depth ${depth}`);
  }
});

test("unwrap is linear on repeated openers", () => {
  const started = Date.now();
  unwrap("${lower:".repeat(50000));
  unwrap("${a:b-".repeat(50000));
  unwrap(`${"${x:".repeat(30000)}y-z${"}".repeat(30000)}`);
  // Shapes that make a lazy "[^{}]*?-([^{}]*)" quadratic (5 s at this size): no closing brace after many dashes.
  unwrap(`\${a:${"-".repeat(100000)}`);
  unwrap(`\${a${":-".repeat(50000)}`);
  unwrap(`\${lower:${"a".repeat(100000)}`);
  unwrap(`\${date:'${"a".repeat(100000)}`);
  unwrap(`\${jndi:${"-".repeat(100000)}`);
  assert.ok(Date.now() - started < 1500, `took ${Date.now() - started} ms`);
});
