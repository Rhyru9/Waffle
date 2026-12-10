// contoh.norm() (the normaliser v3 imports as `base.norm`), split into two layers:
//   core  (norm):    1. \xNN (nginx escape) -> chr(NN)
//                    2. up to 3 rounds of urllib.parse.unquote_plus  (py/urlquote.js)
//                    3. /*!<digits>BODY*/ -> " BODY "  (content preserved; re.S; \d is Unicode)
//                    4. runs of [ \t\r\f\v] -> " "         5. str.lower()
//   sql   (normSql): core + plain /*...*/ -> " "  (re.S). ONLY rules that target a language where
//                    /*...*/ is a real comment (SQL, C-like code) may use it. The shared `n` view must never
//                    delete attacker-controlled text: a payload hidden in /*...*/ is invisible to every rule
//                    that reads a comment-stripped view, while the sink behind the app may still execute it.
//   sql2  (normSqlMoved): null unless the text has a line comment ("--" or "#" closed by a newline); otherwise the
//                    same text with each such comment replaced by " " and its text appended at the
//                    end. "1 UNION-- x\nSELECT" reads "1 union select" here. A rule of view s matches if it matches s
//                    OR this second text (views.js, score.js): purely additive, so no rule loses a match and anchors
//                    (^, $) keep their meaning in both. "#" is not a comment in OGNL, Ruby or PostgreSQL (XOR), "--"
//                    is decrement in PHP; the first text keeps all of that.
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
  return sqlViews(value).s;
}

// The second SQL text (see the header), or null when the value has no line comment closed by a newline.
export function normSqlMoved(value) {
  return sqlViews(value).s2;
}

// Both SQL texts from one decode: views.js builds s and s2 together.
export function sqlViews(value) {
  const base = stripComments(stripVersionComments(decode(value)));
  const moved = moveLineComments(base);
  return { s: finish(base), s2: moved === null ? null : finish(moved) };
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

// null when s has no line comment closed by a newline; otherwise s with each line comment ("--" or "#" up to and
// including the next "\n") replaced by " ", followed by the comment texts (without the opener: s keeps
// "--" and "#" for the rules that look for them), each after "\n". A comment
// without a closing newline stays as it is. Linear: the next position of each opener is remembered, never searched
// again from the start. Same as move_line_comments() in tools/engine_norm.py and Norm::moveLineComments() in PHP (all
// three cut only at ASCII "-", "#", "\n").
export function moveLineComments(s) {
  let out = "";
  const moved = [];
  let i = 0;
  let dash = s.indexOf("--");
  let hash = s.indexOf("#");
  for (;;) {
    if (dash !== -1 && dash < i) dash = s.indexOf("--", i);
    if (hash !== -1 && hash < i) hash = s.indexOf("#", i);
    const open = dash === -1 ? hash : hash === -1 ? dash : Math.min(dash, hash);
    if (open === -1) break;
    const body = open + (open === dash ? 2 : 1);
    const end = s.indexOf("\n", body);
    if (end === -1) break;
    out += `${s.slice(i, open)} `;
    moved.push(s.slice(body, end));
    i = end + 1;
  }
  out += s.slice(i);
  return moved.length === 0 ? null : `${out}\n${moved.join("\n")}`;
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

// The second shell text of view x: null, or n with the characters a POSIX shell drops when it builds a word.
// Input is n (decoded, lower-cased); every class is ASCII, so JS (UTF-16), PHP (bytes) and Python (code points) agree:
//   1. $'...' (ANSI-C quoting) -> its body, octal \NNN and hex \xHH below 128 decoded
//   2. ${name:0:0} -> ""      3. ${ifs} ${ifs%..} ${ifs#..} $ifs -> " " (before 4, so "$ifs$9id" reads " id")
//   4. $@ $* $1..$9 ${@} ${*} and the empty substitutions $() `` -> ""
//   5. '' and "" not after a backslash -> ""      6. a quote between two [a-z0-9_] -> ""
//   7. a backslash before [a-z0-9/] -> ""         8. {word,rest} -> "word rest" with the commas as spaces
// "x;i''d", "x;\i\d", "x;{id,}" and "x;$'\x69\x64'" all read "x;id" here. A rule of view x matches if it matches n OR
// this text (views.js, score.js): additive, so no rule loses a match. Same as norm_shell() in tools/engine_norm.py and
// Norm::normShell() in PHP.
export function normShell(n) {
  if (!/['"\\${`]/.test(n)) return null;
  const s = n
    .replace(/\$'((?:[^'\\]|\\[\s\S])*)'/g, (_, body) =>
      body.replace(/\\(?:([0-7]{1,3})|x([0-9a-f]{1,2}))/g, (m, oct, hex) => {
        const c = oct !== undefined ? parseInt(oct, 8) : parseInt(hex, 16);
        return c < 128 ? String.fromCharCode(c) : m;
      }))
    .replace(/\$\{[a-z_][a-z0-9_]*:0:0\}/g, "")
    .replace(/\$\{ifs(?:[%#]{1,2}[^}]{0,10})?\}|\$ifs(?![a-z0-9_])/g, " ")
    .replace(/\$[@*1-9]|\$\{[@*]\}|\$\(\s*\)|(?<!\\)``/g, "")
    .replace(/(?<!\\)(?:''|"")/g, "")
    .replace(/(?<=[a-z0-9_])['"](?=[a-z0-9_])/g, "")
    .replace(/\\(?=[a-z0-9/])/g, "")
    .replace(/\{([a-z][a-z0-9_/.-]*),([^{}]*)\}/g, (_, word, rest) => word + (rest ? ` ${rest.replace(/,/g, " ")}` : ""));
  return s === n ? null : s;
}
