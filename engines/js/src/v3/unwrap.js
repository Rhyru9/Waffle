// Opens Log4Shell-style lookups the way Log4j resolves them, for view "j" (the jndi rules). Up to 4 rounds of
//   ${lower:x} / ${upper:x} / ${date:'x'} -> x      then      ${anything:-x} -> x  (and v3's ${a:b-c} -> c)
// The character classes exclude braces, so each round opens only innermost lookups and nesting is peeled from the
// inside out, one layer per round.
//
// Differs from deteksi_luas_v3._unwrap, which opened only a single character (${lower:l}dap, ${::-l}):
//   * Any length: ${jndi:${lower:ldap}://...} and ${jndi:${::-ldap}://...} reach Log4j as ${jndi:ldap://...}, but
//     v3 left them closed and every jndi rule missed them. An empty value opens too (${::-} -> ""), since Log4j
//     resolves it to nothing and "ld${::-}ap" is "ldap".
//   * The default is the text after the first ":-", as in Log4j ("${env:a-b:-ldap}" -> "ldap"). Widening v3's lazy
//     pattern to any length instead would be quadratic: "${a:" followed by 60,000 "-" takes 5 s in V8. The
//     ":(?!-)" form is deterministic, so each lookup is scanned once. v3's single-character form stays as a second
//     branch, so every value v3 opened still opens the same way.
//   * A ${jndi:...} lookup is never opened. Log4j runs the JNDI lookup whatever its default says, but v3 turned
//     "${jndi:ldap://evil/a-b}" into "b", so a payload ending in "-x}" scored 0. The guard allows plain spaces only
//     (norm already turned tabs into spaces): "\s" differs between JS and PCRE (U+0085, U+FEFF, U+180E), and Log4j
//     trims nothing, so "${<U+0085>jndi:" never runs a JNDI lookup anyway.
// Proven by: test/v3-unwrap.test.js (vectors, one layer per round, four rounds, linear time), test/regression.test.js
// (view "j" feeds the jndi rules).
const LOOKUP_CASE = /\$\{(?:(?:lower|upper):([^{}]*)|date:'([^'{}]*)')\}/gu;
const LOOKUP_DEFAULT = /\$\{(?! *jndi *:)(?:(?:[^{}:]|:(?!-))*:-([^{}]*)|[^{}:]*:[^{}]*?-([^{}]))\}/gu;

export function unwrap(value) {
  let s = value;
  for (let i = 0; i < 4; i += 1) {
    const next = s.replace(LOOKUP_CASE, "$1$2").replace(LOOKUP_DEFAULT, "$1$2");
    if (next === s) break;
    s = next;
  }
  return s;
}
