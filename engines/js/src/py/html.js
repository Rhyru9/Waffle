// Python html.unescape (CPython html/__init__.py): one pass; names with or without the trailing
// semicolon, longest legacy prefix ("&ltx;" -> "<x;"); numeric references go through the WHATWG
// replacement table, then surrogates and > 0x10FFFF become U+FFFD and forbidden code points become "".
// Tables come from tools/gen_pydata.py (py/data.js), so they are the ones of the Python that runs v3.
// Proven by: tools/check_pytables.py (every name, every numeric reference 0..0x110010, random mixes).
import { HTML5, INVALID_CHARREFS, INVALID_CODEPOINTS } from "./data.js";

const CHARREF = /&(#[0-9]+;?|#[xX][0-9a-fA-F]+;?|[^\t\n\f <&#;]{1,32};?)/gu;

function numericReference(ref) {
  const hexForm = ref[1] === "x" || ref[1] === "X";
  const digits = ref.slice(hexForm ? 2 : 1).replace(/;$/, "").replace(/^0+(?=.)/, "");
  const num = digits.length > 8 ? Infinity : parseInt(digits, hexForm ? 16 : 10);
  if (INVALID_CHARREFS.has(num)) return INVALID_CHARREFS.get(num);
  if ((num >= 0xd800 && num <= 0xdfff) || num > 0x10ffff) return "�";
  if (INVALID_CODEPOINTS.has(num)) return "";
  return String.fromCodePoint(num);
}

function namedReference(ref) {
  if (HTML5.has(ref)) return HTML5.get(ref);
  for (let x = ref.length - 1; x > 1; x -= 1) {
    const head = ref.slice(0, x);
    if (HTML5.has(head)) return HTML5.get(head) + ref.slice(x);
  }
  return `&${ref}`;
}

export function unescapeHtml(value) {
  if (!value.includes("&")) return value;
  return value.replace(CHARREF, (_all, ref) => (ref[0] === "#" ? numericReference(ref) : namedReference(ref)));
}
