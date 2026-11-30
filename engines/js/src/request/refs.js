// "$ref" lookup inside one OpenAPI document. Only local references to the named sections are followed:
//   schemas        #/components/schemas/X     and (Swagger 2) #/definitions/X
//   parameters     #/components/parameters/X  and (Swagger 2) #/parameters/X
//   requestBodies  #/components/requestBodies/X
// Anything else (remote files, pointers deeper than one name) is "unresolved", never guessed.
// Proven by: test/request-refs.test.js.
const PREFIXES = {
  schemas: ["#/components/schemas/", "#/definitions/"],
  parameters: ["#/components/parameters/", "#/parameters/"],
  requestBodies: ["#/components/requestBodies/"],
};
const MAX_CHAIN = 32;

function unescapePointer(text) {
  let decoded = text;
  try {
    decoded = decodeURIComponent(text);
  } catch {
    // keep the raw text
  }
  return decoded.replace(/~1/g, "/").replace(/~0/g, "~");
}

// Returns the object a "$ref" string points at, or null.
export function lookupRef(components, ref, section) {
  if (typeof ref !== "string") return null;
  const table = components?.[section];
  if (!table || typeof table !== "object") return null;
  for (const prefix of PREFIXES[section] || []) {
    if (!ref.startsWith(prefix)) continue;
    const rest = ref.slice(prefix.length);
    if (rest === "" || rest.includes("/")) return null;
    const name = unescapePointer(rest);
    return Object.hasOwn(table, name) ? table[name] : null;
  }
  return null;
}

// Follows a chain of {"$ref": ...} objects and returns the first object that is not a reference.
// null when a link is missing, the chain loops, or it is longer than MAX_CHAIN.
export function followRefs(components, value, section) {
  let current = value;
  const seen = new Set();
  for (let step = 0; step < MAX_CHAIN; step += 1) {
    if (current === null || typeof current !== "object" || typeof current.$ref !== "string") return current;
    if (seen.has(current.$ref)) return null;
    seen.add(current.$ref);
    current = lookupRef(components, current.$ref, section);
    if (current === null) return null;
  }
  return null;
}
