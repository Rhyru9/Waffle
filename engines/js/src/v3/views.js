// The views of deteksi_luas_v3.score_classes(), built exactly as v3 builds them, plus one scoped addition:
//   r  raw value, str.lower()            n  norm(value)               h  html.unescape(n)
//   j  _unwrap(n) when n has "${"        k  norm(parameter name)      g  n, but only when the (stripped)
//                                                                        name matches REDIRECT_KEY
//   s  normSql(value)  SQL/C-like normalisation (core + plain comment strip). Only rules that target a
//                      language where /*...*/ is a real comment (sqli, codei) may use it. Every other class
//                      reads n/h/j, which never delete attacker-controlled text (see norm.js).
//   s2 normSqlMoved(value), or null: s with line comments moved to the end. Not a view of its own: a rule of view s
//                      also matches when it matches s2 (score.js). Built only when the value has a line comment.
//   x  n, for rules that target a POSIX shell (cmdi). x2 = normShell(n) or null: n without the quotes, backslashes,
//                      empty expansions and brace lists a shell drops (norm.js). Not a view of its own: a rule of view x
//                      also matches when it matches x2 (score.js).
// Two v3 behaviours are reproduced on purpose (see README "Sama dengan v3"):
//   * classify_kv(param, value) is classify(param + "\x1f" + value) and score_classes splits that string at the
//     FIRST "\x1f", so a parameter name containing "\x1f" moves the key/value boundary;
//   * classify(value) without a parameter (param == null) splits the VALUE at its first "\x1f" if it has one;
//     without one there is no key at all: view k and g are null and their rules are skipped.
// k = norm(key) is NOT stripped; only the redirect gate uses k.strip().
// Proven by: test/regression.test.js (class, score, family AND the list of rules that fired, for every class).
import { pyLower } from "../py/lower.js";
import { pyStrip } from "../py/strip.js";
import { unescapeHtml } from "../py/html.js";
import { norm, normShell, sqlViews } from "./norm.js";
import { unwrap } from "./unwrap.js";

export const SEP = "\x1f";

export function buildViews(param, value, redirectKey) {
  let key = null;
  let raw;
  if (param == null) {
    raw = String(value);
    const cut = raw.indexOf(SEP);
    if (cut !== -1) {
      key = raw.slice(0, cut);
      raw = raw.slice(cut + 1);
    }
  } else {
    const joined = `${String(param)}${SEP}${String(value)}`;
    const cut = joined.indexOf(SEP);
    key = joined.slice(0, cut);
    raw = joined.slice(cut + 1);
  }
  const k = key === null ? null : norm(key);
  const n = norm(raw);
  const sql = sqlViews(raw);
  return {
    r: pyLower(raw),
    n,
    h: unescapeHtml(n),
    j: n.includes("${") ? unwrap(n) : n,
    k,
    g: k !== null && redirectKey.test(pyStrip(k)) ? n : null,
    s: sql.s,
    s2: sql.s2,
    x: n,
    x2: normShell(n),
  };
}
