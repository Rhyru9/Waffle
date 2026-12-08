// contoh.norm() (the normaliser v3 imports as `base.norm`), split into two layers:
//   core  (norm):    1. \xNN (nginx escape) -> chr(NN)
//                    2. up to 3 rounds of urllib.parse.unquote_plus  (py/urlquote.js)
//                    3. /*!<digits>BODY*/ -> " BODY "  (content preserved; re.S; \d is Unicode)
//                    4. runs of [ \t\r\f\v] -> " "         5. str.lower()
//   sql   (normSql): core + plain /*...*/ -> " "  (re.S). ONLY rules that target a language where
//                    /*...*/ is a real comment (SQL, C-like code) may use it. The shared `n` view must never
//                    delete attacker-controlled text: a payload hidden in /*...*/ is invisible to every rule
//                    that reads a comment-stripped view, while the sink behind the app may still execute it.
// Proven by: tools/check_pytables.py (norm/norm_sql jobs vs tools/engine_norm.py) and test/regression.test.js
// (recorded answers; the PHP twin must give the same).
import { pyDigitRunEnd } from "../py/dialect.js";
import { pyLower } from "../py/lower.js";
import { unquotePlus } from "../py/urlquote.js";

export function norm(value) {
  return finish(stripVersionComments(decode(value)));
}

// SQL/C-like normalisation: core + plain comment strip. Identical to the old single norm().
export function normSql(value) {
  return finish(stripComments(stripVersionComments(decode(value))));
}

function decode(value) {
  let v = String(value).replace(/\\x([0-9a-fA-F]{2})/g, (_, hex) => String.fromCharCode(parseInt(hex, 16)));
  for (let i = 0; i < 3; i += 1) {
    const next = unquotePlus(v);
    if (next === v) break;
    v = next;
  }
  return v;
}

function finish(v) {
  return pyLower(v.replace(/[ \t\r\f\v]+/g, " "));
}

// Same result as Python re.sub(r"/\*!\d*(.*?)\*/", r" \1 ", v, flags=re.S) (\d = Unicode Nd) but linear: the regex
// rescans to the end of the input for every unterminated "/*!" (quadratic).
export function stripVersionComments(s) {
  let out = "";
  let i = 0;
  for (;;) {
    const open = s.indexOf("/*!", i);
    if (open === -1) break;
    const body = pyDigitRunEnd(s, open + 3);
    const close = s.indexOf("*/", body);
    if (close === -1) break;
    out += `${s.slice(i, open)} ${s.slice(body, close)} `;
    i = close + 2;
  }
  return out + s.slice(i);
}

// Same result as Python re.sub(r"/\*.*?\*/", " ", v, flags=re.S).
export function stripComments(s) {
  let out = "";
  let i = 0;
  for (;;) {
    const open = s.indexOf("/*", i);
    if (open === -1) break;
    const close = s.indexOf("*/", open + 2);
    if (close === -1) break;
    out += `${s.slice(i, open)} `;
    i = close + 2;
  }
  return out + s.slice(i);
}
