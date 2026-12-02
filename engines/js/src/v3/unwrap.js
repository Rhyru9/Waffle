// deteksi_luas_v3._unwrap(): opens Log4Shell-style lookups. Up to 4 rounds of
//   ${lower:x} / ${upper:x} -> x      then      ${anything:...-x} -> x
// (the first character class excludes braces, so nesting is peeled from the inside out over the rounds).
// Proven by: test/v3-unwrap.test.js (the round count: one layer per round, four rounds), test/regression.test.js (view "j" feeds the jndi rules).
const LOOKUP_CASE = /\$\{(?:lower|upper):([^{}])\}/gu;
const LOOKUP_DEFAULT = /\$\{[^{}:]*:[^{}]*?-([^{}])\}/gu;

export function unwrap(value) {
  let s = value;
  for (let i = 0; i < 4; i += 1) {
    const next = s.replace(LOOKUP_CASE, "$1").replace(LOOKUP_DEFAULT, "$1");
    if (next === s) break;
    s = next;
  }
  return s;
}
