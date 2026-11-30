// One path segment of an OpenAPI template that mixes literal text and {placeholders}: "{name}.json",
// "v{major}.{minor}", "{org}-{repo}". Each placeholder matches one or more characters; the literals must appear in
// order, the first at the start and the last at the end.
//
// The old version compiled this to a regular expression ^([^/]+)\.([^/]+)-([^/]+)$ . On a path that does not fit, the
// engine tries every way of splitting the text between the groups: O(n^q) for q placeholders (an 800-byte path against
// "{a}-{b}-{c}-{d}.json" took 56 seconds, 3.9 s at 400 bytes, 0.26 s at 200). This version finds the same split with a table over (placeholder,
// position): O(q * n) time and memory, and the same captures (each placeholder takes as much as it can while the rest
// still fits, left to right, exactly what the greedy regex returned).
// Proven by: test/request-segment.test.js (against the regex it replaces on every string up to length 7 over a
// small alphabet, and the timing case above).
const cache = new Map();
const CACHE_LIMIT = 10000;

export function compileSegment(token) {
  let segment = cache.get(token);
  if (segment) return segment;
  const pieces = token.split(/\{([^}]+)\}/);
  const literals = [];
  const names = [];
  pieces.forEach((piece, index) => (index % 2 === 1 ? names : literals).push(piece));
  segment = { token, literals, names };
  if (cache.size >= CACHE_LIMIT) cache.clear();
  cache.set(token, segment);
  return segment;
}

// Returns the captured values, one per placeholder, or null when the text does not fit the segment.
export function matchSegment(segment, text) {
  const { literals, names } = segment;
  const count = names.length;
  const head = literals[0];
  if (count === 0) return text === head ? [] : null;
  const tail = literals[count];
  if (text.length < head.length + tail.length + count) return null;
  if (!text.startsWith(head) || !text.endsWith(tail)) return null;
  const start = head.length;
  const end = text.length - tail.length;
  // fits[i][pos]: placeholders i..count-1 (0-based) can cover text[pos, end), each at least one character.
  const fits = new Array(count);
  fits[count - 1] = new Uint8Array(end + 2);
  for (let pos = start; pos < end; pos += 1) fits[count - 1][pos] = 1;
  for (let i = count - 2; i >= 0; i -= 1) {
    const literal = literals[i + 1];
    const next = fits[i + 1];
    const row = new Uint8Array(end + 2);
    let reachable = 0; // is there an e > pos with literal at e and fits[i+1] after it?
    for (let pos = end - 1; pos >= start; pos -= 1) {
      const e = pos + 1;
      if (e + literal.length <= end && next[e + literal.length] && text.startsWith(literal, e)) reachable = 1;
      row[pos] = reachable;
    }
    fits[i] = row;
  }
  if (!fits[0][start]) return null;
  const values = [];
  let pos = start;
  for (let i = 0; i < count - 1; i += 1) {
    const literal = literals[i + 1];
    let cut = end - literal.length;
    // the longest first placeholder whose remainder still fits
    while (cut > pos && !(fits[i + 1][cut + literal.length] && text.startsWith(literal, cut))) cut -= 1;
    values.push(text.slice(pos, cut));
    pos = cut + literal.length;
  }
  values.push(text.slice(pos, end));
  return values;
}
