// Is the body field "items[*].sku" described by the request-body schema? JS only: v3 has no notion of a catalog, so
// there is no Python reference.
// Proven by: test/request-schema.test.js (the specification, including the cost and depth cases).
//
// Result of walkSchema: { status, reason }
//   documented   the field is a property of the schema (reason "property")
//   allowed      not listed, but the schema does not forbid extra fields (reason "additional")
//   undocumented not listed and the schema forbids it ("property"), or the shape differs ("shape")
//   unknown      the schema cannot be followed: dangling/cyclic $ref ("unresolved"), patternProperties ("pattern"),
//                too deeply nested ("depth")
//
// What the old walker did wrong (each is a test):
//  * cost: every dotted name was tried as every possible split into property names, recursively and without memory:
//    O(2^n) for a 40-part name. The walk is now over states (schema, part index, pending array levels), each visited once.
//  * stack: depth 1000 overflowed the JS stack; names deeper than MAX_DEPTH are "unknown/depth" without walking.
//  * splitStars was a regex with a lazy prefix: O(n^2) on "[*][*]...[*]x".
//  * allOf was ignored, so every field of an allOf schema was "allowed" and none could ever be "documented".
//  * a documented property whose own schema is oneOf/anyOf (or has a dangling $ref) was reported unknown.
//  * #/definitions/ (Swagger 2) was never resolved.
import { followRefs } from "./refs.js";

export const MAX_DEPTH = 64;

const DOCUMENTED = Object.freeze({ status: "documented", reason: "property" });
const ALLOWED = Object.freeze({ status: "allowed", reason: "additional" });
const UNDOCUMENTED = Object.freeze({ status: "undocumented", reason: "property" });
const SHAPE = Object.freeze({ status: "undocumented", reason: "shape" });
const UNRESOLVED = Object.freeze({ status: "unknown", reason: "unresolved" });
const PATTERN = Object.freeze({ status: "unknown", reason: "pattern" });
const TOO_DEEP = Object.freeze({ status: "unknown", reason: "depth" });

// Several branches (oneOf alternatives, allOf members declaring the same property): the branch that knows the most wins.
const RANK = { documented: 4, unknown: 3, allowed: 2, undocumented: 1 };

function best(results) {
  let top = results[0];
  for (const result of results) if (RANK[result.status] > RANK[top.status]) top = result;
  return top;
}

// "items[*][*]" -> { text, base: "items", stars: 2 }; "[*]" -> base ""; linear (no regex).
export function splitStars(text) {
  let end = text.length;
  let stars = 0;
  while (end >= 3 && text.startsWith("[*]", end - 3)) {
    end -= 3;
    stars += 1;
  }
  return { text, base: text.slice(0, end), stars };
}

// ---- schema view: $ref and allOf flattened into one description ------------------------------------------------

const MAX_ALLOF_DEPTH = 32;

function isObject(value) {
  return value !== null && typeof value === "object" && !Array.isArray(value);
}

function emptyView() {
  return {
    props: new Map(), // property name -> [schema, ...]  (one per allOf member that declares it)
    items: [], // item schemas
    types: null, // declared type(s) or null
    additional: undefined, // false | true | schema | undefined
    pattern: false, // has patternProperties
    alts: [], // oneOf / anyOf branches
    unresolved: false, // an allOf member could not be followed
    forbid: false, // the schema is literally "false"
  };
}

function buildView(components, schema, depth, visiting) {
  if (schema === true || schema === undefined || schema === null) return emptyView();
  if (schema === false) return { ...emptyView(), forbid: true };
  const target = followRefs(components, schema, "schemas");
  if (target === null) return null;
  if (target === true || target === undefined) return emptyView();
  if (target === false) return { ...emptyView(), forbid: true };
  if (!isObject(target)) return null;
  if (visiting.has(target) || depth > MAX_ALLOF_DEPTH) return null;
  visiting.add(target);
  const view = emptyView();
  view.types = target.type === undefined ? null : [].concat(target.type);
  if (isObject(target.properties)) {
    for (const [name, child] of Object.entries(target.properties)) view.props.set(name, [child]);
  }
  if (target.items !== undefined) view.items.push(target.items);
  if (isObject(target.patternProperties) && Object.keys(target.patternProperties).length > 0) view.pattern = true;
  for (const key of ["oneOf", "anyOf"]) if (Array.isArray(target[key])) view.alts.push(...target[key]);
  if (target.additionalProperties !== undefined) view.additional = target.additionalProperties;
  else if (target.unevaluatedProperties === false) view.additional = false;

  if (Array.isArray(target.allOf)) {
    let everyMemberClosed = target.allOf.length > 0;
    for (const member of target.allOf) {
      const part = buildView(components, member, depth + 1, visiting);
      if (part === null) {
        view.unresolved = true;
        everyMemberClosed = false;
        continue;
      }
      for (const [name, list] of part.props) view.props.set(name, [...(view.props.get(name) || []), ...list]);
      view.items.push(...part.items);
      view.alts.push(...part.alts);
      view.pattern ||= part.pattern;
      view.unresolved ||= part.unresolved;
      view.forbid ||= part.forbid;
      if (view.types === null) view.types = part.types;
      if (part.additional !== false) everyMemberClosed = false;
    }
    // additionalProperties:false inside one allOf member forbids the OTHER members' properties too (a well-known
    // JSON Schema trap). Readers of such a spec mean "the union is closed", so that is what is reported: closed only
    // when the schema says so itself or when every member does.
    if (view.additional === undefined && everyMemberClosed) view.additional = false;
  }
  visiting.delete(target);
  return view;
}

// ---- the walk --------------------------------------------------------------------------------------------------

export function walkSchema(components, schema, name) {
  const tokens = String(name).split(".").filter(Boolean).map(splitStars);
  let depth = tokens.length;
  for (const token of tokens) depth += token.stars;
  if (depth > MAX_DEPTH) return TOO_DEEP;
  const count = tokens.length;

  const ids = new Map();
  const memo = new Map();
  const views = new Map();
  const idOf = (node) => {
    if (typeof node !== "object" || node === null) return String(node);
    let id = ids.get(node);
    if (id === undefined) {
      id = ids.size;
      ids.set(node, id);
    }
    return `#${id}`;
  };
  const viewOf = (node) => {
    let view = views.get(node);
    if (view === undefined) {
      view = buildView(components, node, 0, new Set());
      views.set(node, view);
    }
    return view;
  };

  const walk = (node, index, stars) => {
    if (index === count && stars === 0) return DOCUMENTED;
    const key = `${idOf(node)}|${index}|${stars}`;
    const cached = memo.get(key);
    if (cached) return cached;
    const result = step(node, index, stars);
    memo.set(key, result);
    return result;
  };

  const step = (node, index, stars) => {
    const view = viewOf(node);
    if (view === null) return UNRESOLVED;
    if (view.forbid) return UNDOCUMENTED;
    const results = [];

    if (stars > 0) {
      // one array level: the field sits inside the items of this schema
      const arrayish = view.items.length > 0 || (view.types ? view.types.includes("array") : view.props.size === 0 && view.additional === undefined);
      for (const item of view.items) results.push(walk(item, index, stars - 1));
      for (const alt of view.alts) results.push(walk(alt, index, stars));
      if (results.length === 0) {
        if (!arrayish) return SHAPE;
        return index === count && stars === 1 ? DOCUMENTED : ALLOWED; // array with no "items": anything goes
      }
      return best(results);
    }

    // a bare "[*]" part: it only adds array levels
    if (tokens[index].base === "") return walk(node, index + 1, tokens[index].stars);

    // Property names may contain "." themselves (flattened names use "." as the separator), so every way of
    // joining the next parts into one property name is tried, shortest first; the longest property name bounds the loop.
    let longest = 0;
    for (const name of view.props.keys()) if (name.length > longest) longest = name.length;
    let prefix = "";
    for (let k = index; k < count; k += 1) {
      const token = tokens[k];
      const candidate = k === index ? token.base : `${prefix}.${token.base}`;
      if (token.base !== "" && view.props.has(candidate)) {
        for (const child of view.props.get(candidate)) {
          const result = walk(child, k + 1, token.stars);
          if (result.status === "documented") return result;
          results.push(result);
        }
      }
      prefix = k === index ? token.text : `${prefix}.${token.text}`;
      if (prefix.length >= longest) break;
    }
    // A property prefix matched: the child schema decides. The schema's own openness must not turn the child's
    // "undocumented" into "allowed" just because the same text could also be one dotted key at this level.
    const matched = results.length > 0;
    for (const alt of view.alts) {
      const result = walk(alt, index, 0);
      if (result.status === "documented") return result;
      results.push(result);
    }
    // what this schema itself says about a field it does not list. A pure oneOf/anyOf container with no
    // properties of its own says nothing: only its branches count.
    const declaresOwn = view.props.size > 0 || view.additional !== undefined || view.alts.length === 0;
    if (declaresOwn && !matched) {
      if (view.unresolved) results.push(UNRESOLVED);
      else if (view.pattern) results.push(PATTERN);
      else if (view.types && view.types.includes("array") && !view.types.includes("object")) results.push(UNRESOLVED);
      else if (view.additional === false) results.push(UNDOCUMENTED);
      else results.push(ALLOWED);
    }
    return best(results);
  };

  return walk(schema, 0, 0);
}
