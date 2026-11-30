// Python urllib.parse.unquote_plus(string) with its defaults (encoding "utf-8", errors "replace"), as
// contoh.norm() calls it. Port of CPython Lib/urllib/parse.py unquote + unquote_to_bytes.
// Proven by: tools/check_pytables.py (norm job: every %XX, every %XX%YY, 3- and 4-byte sequences at the
// UTF-8 boundaries, every code point percent-encoded) and test/py-urlquote.test.js.
//
// "+" becomes " "; in every maximal run of ASCII characters %XX is turned into a byte and the bytes are
// decoded as UTF-8, an ill-formed sequence giving U+FFFD per maximal subpart (so a lone "%a0" is U+FFFD,
// "%c2%a0" is U+00A0, "%e2%82" is ONE U+FFFD); characters >= U+0080 stand alone and split the runs; "%"
// not followed by two hex digits stays as it is.
const ASCII_RUN = /[\x00-\x7f]+/g;
const PERCENT_BYTE = /^[0-9a-fA-F]{2}/;

export function unquotePlus(value) {
  const text = value.replace(/\+/g, " ");
  if (!text.includes("%")) return text;
  return text.replace(ASCII_RUN, (run) => (run.includes("%") ? decodeRun(run) : run));
}

function decodeRun(run) {
  const parts = run.split("%");
  const bytes = [];
  const literal = (text) => {
    for (let i = 0; i < text.length; i += 1) bytes.push(text.charCodeAt(i));
  };
  literal(parts[0]);
  let high = false;
  for (let i = 1; i < parts.length; i += 1) {
    const item = parts[i];
    if (PERCENT_BYTE.test(item)) {
      const byte = parseInt(item.slice(0, 2), 16);
      if (byte >= 0x80) high = true;
      bytes.push(byte);
      literal(item.slice(2));
    } else {
      bytes.push(0x25);
      literal(item);
    }
  }
  return high ? decodeUtf8(bytes) : asciiString(bytes);
}

function asciiString(bytes) {
  let out = "";
  for (let i = 0; i < bytes.length; i += 8192) out += String.fromCharCode(...bytes.slice(i, i + 8192));
  return out;
}

// bytes.decode("utf-8", "replace"): one U+FFFD per maximal subpart of an ill-formed sequence (what
// CPython does: a truncated or out-of-range sequence is replaced by one U+FFFD and decoding goes on
// at the byte that broke it; overlongs, surrogates and > U+10FFFF are ill-formed).
function decodeUtf8(bytes) {
  let out = "";
  const n = bytes.length;
  let i = 0;
  while (i < n) {
    const b = bytes[i];
    i += 1;
    if (b < 0x80) {
      out += String.fromCharCode(b);
      continue;
    }
    let need;
    let cp;
    let lo = 0x80;
    let hi = 0xbf;
    if (b >= 0xc2 && b <= 0xdf) {
      need = 1;
      cp = b & 0x1f;
    } else if (b >= 0xe0 && b <= 0xef) {
      need = 2;
      cp = b & 0x0f;
      if (b === 0xe0) lo = 0xa0;
      else if (b === 0xed) hi = 0x9f;
    } else if (b >= 0xf0 && b <= 0xf4) {
      need = 3;
      cp = b & 0x07;
      if (b === 0xf0) lo = 0x90;
      else if (b === 0xf4) hi = 0x8f;
    } else {
      out += "\ufffd";
      continue;
    }
    let got = 0;
    for (; got < need; got += 1) {
      const c = bytes[i];
      if (c === undefined || c < lo || c > hi) break;
      cp = (cp << 6) | (c & 0x3f);
      lo = 0x80;
      hi = 0xbf;
      i += 1;
    }
    out += got === need ? String.fromCodePoint(cp) : "\ufffd";
  }
  return out;
}
