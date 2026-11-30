// Translates a Python `re` pattern (str, no flags) into a JavaScript RegExp source (flag `u`) that
// matches the same strings. The pack stores the v3 pattern text unchanged; this file is where the
// dialects are reconciled, so the JS engine agrees with the Python detector (deteksi_luas_v3.py).
//
//   \w \d \s \W \D \S   Unicode ranges taken from Python (tools/gen_pydata.py); JS has ASCII \w \d
//   \b                   built from that \w (JS \b is ASCII); \B is refused (see below)
//   .                   [^\n]   (JS "." also excludes \r, U+2028, U+2029; Python excludes only \n)
//   $                   end of input, or just before a final \n (JS "$" is the end only)
//
// Two translations of every pattern (see PyRegExp): the full one above, and an ASCII one that is exactly
// equivalent on text without characters >= U+0080 and lets V8 keep its fast paths.
// Proven by: test/pydialect.test.js (what is refused and what is not), tools/check_dialect.py (83 constructs against Python re:
// none may be silently different), tools/check_pytables.py (match job: \w \d \s . $ \b for every code point),
// tools/check_rules.py (every rule of the pack against Python re on ~1M generated strings).
//
// Everything else is copied verbatim. Unsupported syntax throws instead of guessing: `[]` with a literal first "]",
// \B, \Z, {,n}, and inline flags ((?i) (?s) (?m) (?x) (?a) (?u) (?L) (?-i:..)). V8 rejects most of these today, but a
// newer V8 accepts (?i:..) with other case-folding rules, and PHP's PCRE accepts all of them with other meanings; both
// engines refuse the same list on purpose, so a v3.1 pattern that needs one fails at load in every runtime.
import { PY_RANGES } from "./data.js";

const MAX = 0x10ffff;
const hex = (cp) => `\\u{${cp.toString(16)}}`;
const body = (ranges) => ranges.map(([a, b]) => (a === b ? hex(a) : `${hex(a)}-${hex(b)}`)).join("");

function complement(ranges) {
  const out = [];
  let next = 0;
  for (const [a, b] of ranges) {
    if (a > next) out.push([next, a - 1]);
    next = b + 1;
  }
  if (next <= MAX) out.push([next, MAX]);
  return out;
}

const nonAscii = (ranges) => ranges.filter(([, b]) => b >= 0x80).map(([a, b]) => [Math.max(a, 0x80), b]);

// Speed: V8 compiles a character class with many ranges into something ~15x slower per character than a
// small one (a `[\w...]+?` loop over 20,000 characters took 2.6 s with the full 749-range class and 0.17 s
// with the built-in \w). Python's \w and \d agree with JS's built-in \w and \d on ASCII, so the ASCII part
// stays built in and only the non-ASCII ranges are a separate alternative, tried when the built-in one fails.
const S_BODY = body(PY_RANGES.s); // 10 ranges: small enough to inline
const WX = body(nonAscii(PY_RANGES.w));
const DX = body(nonAscii(PY_RANGES.d));
const COMPLEMENT = {
  W: body(complement(PY_RANGES.w)),
  D: body(complement(PY_RANGES.d)),
  S: body(complement(PY_RANGES.s)),
};
// Python's \s on ASCII is [\t-\r\x1c-\x20]; JS's built-in \s lacks U+001C..U+001F.
const S_ASCII = "\\t-\\r\\x1c-\\x20";
const NOT_S_ASCII = "\\x00-\\x08\\x0e-\\x1b\\x21-\\u{10ffff}";
const WORD = `(?:\\w|[${WX}])`;

// Python's \d* (Unicode category Nd) from `from`, for code that needs it outside a pattern (norm()).
const DIGIT_RUN = new RegExp(`(?:\\d|[${DX}])*`, "uy");
export function pyDigitRunEnd(text, from) {
  DIGIT_RUN.lastIndex = from;
  return from + DIGIT_RUN.exec(text)[0].length;
}
const BOUNDARY = `(?:(?<=${WORD})(?!${WORD})|(?<!${WORD})(?=${WORD}))`;
const AFTER_NON_WORD = `(?<!${WORD})`; // \b directly before a mandatory word character
const BEFORE_NON_WORD = `(?!${WORD})`; // \b directly after a mandatory word character
const END_ANCHOR = "(?=\\n?(?![\\s\\S]))";

const isWordLiteral = (ch) => /^[A-Za-z0-9_]$/.test(ch);

function escapedAt(p, i) {
  let n = 0;
  for (let j = i - 1; j >= 0 && p[j] === "\\"; j -= 1) n += 1;
  return n % 2 === 1;
}

// Index of the ")" closing the group whose "(" is at `open`, or -1.
function closeOf(p, open) {
  let depth = 0;
  let inClass = false;
  for (let i = open; i < p.length; i += 1) {
    const c = p[i];
    if (c === "\\") {
      i += 1;
    } else if (inClass) {
      if (c === "]") inClass = false;
    } else if (c === "[") {
      inClass = true;
    } else if (c === "(") {
      depth += 1;
    } else if (c === ")") {
      depth -= 1;
      if (depth === 0) return i;
    }
  }
  return -1;
}

// Starts of the top-level alternatives of the group body p[from, to).
function alternativeStarts(p, from, to) {
  const starts = [from];
  let depth = 0;
  let inClass = false;
  for (let i = from; i < to; i += 1) {
    const c = p[i];
    if (c === "\\") i += 1;
    else if (inClass) inClass = c !== "]";
    else if (c === "[") inClass = true;
    else if (c === "(") depth += 1;
    else if (c === ")") depth -= 1;
    else if (c === "|" && depth === 0) starts.push(i + 1);
  }
  return starts;
}

const noZeroQuantifier = (ch) => ch !== "?" && ch !== "*" && ch !== "{";

// True when the element starting at p[i] must begin with a word character.
function mandatoryWordStart(p, i, limit = p.length) {
  if (i >= limit) return false;
  const c = p[i];
  if (isWordLiteral(c)) return noZeroQuantifier(p[i + 1] ?? "");
  if (c === "\\" && (p[i + 1] === "w" || p[i + 1] === "d")) return noZeroQuantifier(p[i + 2] ?? "");
  if (c === "(" && p.startsWith("(?:", i)) {
    const close = closeOf(p, i);
    if (close === -1 || !noZeroQuantifier(p[close + 1] ?? "")) return false;
    return alternativeStarts(p, i + 3, close).every((start) => mandatoryWordStart(p, start, close));
  }
  return false;
}

// True when the element ending just before p[i] must end with a word character.
function mandatoryWordEnd(p, i) {
  if (i < 1) return false;
  const c = p[i - 1];
  if (isWordLiteral(c) && !escapedAt(p, i - 1)) return true;
  return (c === "w" || c === "d") && p[i - 2] === "\\" && !escapedAt(p, i - 2);
}

const UNSUPPORTED_Z = "\\Z is not supported (Python: end of input; other engines: also before a final newline)";

// One character class [...] starting at p[start]; returns its JS translation and the index of the closing "]".
function translateClass(p, start, ascii) {
  let i = start + 1;
  const negated = p[i] === "^";
  if (negated) i += 1;
  if (p[i] === "]") throw new Error("a literal ] first in a class is not supported");
  let members = "";
  let extra = ""; // non-ASCII \w / \d ranges the built-in escapes do not cover
  for (; i < p.length; i += 1) {
    const c = p[i];
    if (c === "]") {
      if (negated) return { text: extra ? `(?![${extra}])[^${members}]` : `[^${members}]`, end: i };
      return { text: extra ? `(?:[${members}]|[${extra}])` : `[${members}]`, end: i };
    }
    if (c !== "\\") {
      members += c;
      continue;
    }
    const e = p[i + 1];
    if (e === undefined) throw new Error("pattern ends with a backslash");
    if (e === "Z") throw new Error(UNSUPPORTED_Z);
    if (e === "w") {
      members += "\\w";
      if (!ascii) extra += WX;
    } else if (e === "d") {
      members += "\\d";
      if (!ascii) extra += DX;
    } else if (e === "s") {
      members += ascii ? S_ASCII : S_BODY;
    } else if (ascii && (e === "W" || e === "D")) {
      members += `\\${e}`;
    } else if (ascii && e === "S") {
      members += NOT_S_ASCII;
    } else if ("WDS".includes(e)) {
      members += COMPLEMENT[e]; // correct but slow; v3 has no such class
    } else {
      members += `\\${e}`;
    }
    i += 1;
  }
  throw new Error("unterminated character class");
}

// ascii: the translation to use when the text has no character >= U+0080. On such text Python's \w \d \W \D
// and \b equal JS's built-in ones, and \s is [\t-\r\x1c-\x20], so the large Unicode tables are not needed.
export function pyToJs(pattern, { ascii = false } = {}) {
  const p = String(pattern);
  let out = "";
  for (let i = 0; i < p.length; i += 1) {
    const c = p[i];
    if (c === "\\") {
      const e = p[i + 1];
      if (e === undefined) throw new Error("pattern ends with a backslash");
      if (e === "Z") throw new Error(UNSUPPORTED_Z);
      if (ascii && (e === "w" || e === "d" || e === "W" || e === "D")) out += `\\${e}`;
      else if (ascii && e === "s") out += `[${S_ASCII}]`;
      else if (ascii && e === "S") out += `[^${S_ASCII}]`;
      else if (ascii && e === "b") out += "\\b";
      else if (e === "w") out += WORD;
      else if (e === "d") out += `(?:\\d|[${DX}])`;
      else if (e === "s") out += `[${S_BODY}]`;
      else if (e === "W") out += `(?![${WX}])\\W`;
      else if (e === "D") out += `(?![${DX}])\\D`;
      else if (e === "S") out += `[^${S_BODY}]`;
      else if (e === "b") {
        if (mandatoryWordStart(p, i + 2)) out += AFTER_NON_WORD;
        else if (mandatoryWordEnd(p, i)) out += BEFORE_NON_WORD;
        else out += BOUNDARY;
      } else if (e === "B") {
        // Python re <= 3.13 does not match \B on an empty string, 3.14 does; V8 also tries the middle of a
        // surrogate pair. v3 has no \B. Refuse instead of guessing which Python the rules run on.
        throw new Error("\\B is not supported");
      } else {
        out += `\\${e}`;
      }
      i += 1;
    } else if (c === "[") {
      const cls = translateClass(p, i, ascii);
      out += cls.text;
      i = cls.end;
    } else if (c === "(" && /^\(\?[aiLmsux-]/.test(p.slice(i, i + 3))) {
      throw new Error("inline flags ((?i), (?s), (?m), ...) are not supported");
    } else if (c === "{" && p[i + 1] === ",") {
      throw new Error("{,n} is not supported (Python reads it as {0,n}; other engines as literal text)");
    } else if (c === ".") {
      out += "[^\\n]";
    } else if (c === "$") {
      out += END_ANCHOR;
    } else {
      out += c;
    }
  }
  return out;
}

const NON_ASCII = /[^\x00-\x7f]/;

// A compiled Python pattern. test() picks the ASCII translation for text without characters >= U+0080 (the
// normal case: payloads are mostly percent-encoded) and the full Unicode one otherwise. They give the same
// answer on ASCII text, so the choice is only about speed: with the full translation V8 cannot skip ahead to
// the first literal after a \b and compiles big classes into slow loops (typical input 13x slower, a
// quadratic v3 pattern on 20,000 whitespace characters 8x slower).
export class PyRegExp {
  constructor(pattern) {
    this.source = String(pattern);
    this.ascii = new RegExp(pyToJs(this.source, { ascii: true }), "u");
    this.full = new RegExp(pyToJs(this.source), "u");
  }

  test(text) {
    return (NON_ASCII.test(text) ? this.full : this.ascii).test(text);
  }
}

export function compilePy(pattern) {
  return new PyRegExp(pattern);
}
