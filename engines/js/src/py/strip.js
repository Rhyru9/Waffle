// Python str.strip() (no arguments): removes the characters for which str.isspace() is true.
// The set was verified against all 0x110000 code points (29 characters: U+0009..U+000D, U+001C..U+0020,
// U+0085, U+00A0, U+1680, U+2000..U+200A, U+2028, U+2029, U+202F, U+205F, U+3000; not U+FEFF, not U+180E).
// Proven by: tools/check_pytables.py (strip job: every code point on its own and next to "a"), test/py-strip.test.js.
const PY_SPACE = "\\t-\\r\\x1c-\\x20\\x85\\xa0\\u1680\\u2000-\\u200a\\u2028\\u2029\\u202f\\u205f\\u3000";
const PY_TRIM = new RegExp(`^[${PY_SPACE}]+|[${PY_SPACE}]+$`, "gu");

export function pyStrip(s) {
  return s.replace(PY_TRIM, "");
}
