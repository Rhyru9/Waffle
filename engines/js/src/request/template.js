// A path template ("/users/{id}", "/files/{name}.json") compiled once and matched against the segments of a concrete
// path. Used by the catalog (which template does this request belong to) and by pathParams (what do the placeholders
// capture). Segments are split on "/" with empty ones dropped, so "/a//b/" and "/a/b" are the same path.
// Proven by: test/request-template.test.js.
import { compileSegment, matchSegment } from "./segment.js";

const FULL_PLACEHOLDER = /^\{([^}]+)\}$/;
const cache = new Map();
const CACHE_LIMIT = 10000;

export function splitSegments(path) {
  return path.split("/").filter(Boolean);
}

export function compileTemplate(template) {
  let entry = cache.get(template);
  if (entry) return entry;
  const names = [];
  const tokens = splitSegments(template).map((text) => {
    const full = FULL_PLACEHOLDER.exec(text);
    if (full) {
      names.push(full[1]);
      return { kind: "param", name: full[1] };
    }
    if (!text.includes("{")) return { kind: "literal", text };
    const segment = compileSegment(text);
    names.push(...segment.names);
    return { kind: "mixed", segment };
  });
  entry = { template, tokens, names };
  if (cache.size >= CACHE_LIMIT) cache.clear();
  cache.set(template, entry);
  return entry;
}

// Score: a literal segment 3, a segment with literal text and placeholders 2, a bare placeholder 1. The most specific
// template wins; two templates with the same score are ambiguous (rankTemplates).
// Returns null, or { score, captures: [[name, value], ...] } in template order.
export function matchTemplate(compiled, parts) {
  const { tokens } = compiled;
  if (tokens.length !== parts.length) return null;
  let score = 0;
  const captures = [];
  for (let i = 0; i < tokens.length; i += 1) {
    const token = tokens[i];
    if (token.kind === "param") {
      score += 1;
      captures.push([token.name, parts[i]]);
    } else if (token.kind === "literal") {
      if (token.text !== parts[i]) return null;
      score += 3;
    } else {
      const values = matchSegment(token.segment, parts[i]);
      if (!values) return null;
      score += 2;
      token.segment.names.forEach((name, index) => captures.push([name, values[index]]));
    }
  }
  return { score, captures };
}

// compiled: array of compileTemplate() results. { status: "none" | "unique" | "ambiguous", template? }
export function rankTemplates(compiled, parts) {
  let top = -1;
  let best = [];
  for (const entry of compiled) {
    const hit = matchTemplate(entry, parts);
    if (!hit) continue;
    if (hit.score > top) {
      top = hit.score;
      best = [entry.template];
    } else if (hit.score === top) {
      best.push(entry.template);
    }
  }
  if (best.length === 0) return { status: "none" };
  if (best.length > 1) return { status: "ambiguous" };
  return { status: "unique", template: best[0] };
}
