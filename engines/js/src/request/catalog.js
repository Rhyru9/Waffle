// Which documented operation does an observation belong to, and is the observed parameter documented there?
// JS only, no Python reference. Loading is in openapi.js, body schemas in schema.js, path templates in template.js.
// Proven by: test/catalog.test.js, test/request-catalog.test.js.
import { followRefs } from "./refs.js";
import { OPERATION_METHODS, loadCatalog, swagger2ToOpenapi } from "./openapi.js";
import { walkSchema } from "./schema.js";
import { compileTemplate, rankTemplates, splitSegments } from "./template.js";

export { loadCatalog, swagger2ToOpenapi };

// Headers OpenAPI itself says a parameter definition must not describe: they belong to requestBody, responses and security.
const IMPLICIT_HEADERS = new Set(["accept", "content-type", "authorization"]);

export function matchCatalog(catalog, obs) {
  const found = findOperation(catalog, obs.method, obs.path);
  if (found?.ambiguous) return { status: "unknown", reason: "ambiguous" };
  if (!found) return { status: "undocumented", reason: "path" };
  if (!found.operation) return { status: "undocumented", reason: "method" };
  if (["path", "query", "header", "cookie"].includes(obs.location)) return matchNamed(catalog, found, obs, obs.location);
  if (["json", "form"].includes(obs.location)) return matchBody(catalog, found.operation, obs);
  return { status: "unknown", reason: "location" };
}

export function matchPath(templates, concrete) {
  return rankTemplates(templates.map(compileTemplate), splitSegments(concrete));
}

const routeCache = new WeakMap();
function routesOf(catalog) {
  let routes = routeCache.get(catalog.paths);
  if (!routes) {
    routes = new Map();
    for (const template of Object.keys(catalog.paths)) {
      const compiled = compileTemplate(template);
      const list = routes.get(compiled.tokens.length) || [];
      list.push(compiled);
      routes.set(compiled.tokens.length, list);
    }
    routeCache.set(catalog.paths, routes);
  }
  return routes;
}

function rank(catalog, path) {
  const parts = splitSegments(path);
  return rankTemplates(routesOf(catalog).get(parts.length) || [], parts);
}

// servers[].url / basePath paths are tried first (longest first), then the path as it was observed: a gateway may
// or may not have stripped the prefix before the request was logged.
function stripPrefix(path, prefix) {
  if (path === prefix) return "/";
  return path.startsWith(`${prefix}/`) ? path.slice(prefix.length) : null;
}

function locate(catalog, path) {
  for (const prefix of catalog.prefixes || []) {
    const rest = stripPrefix(path, prefix);
    if (rest === null) continue;
    const ranked = rank(catalog, rest);
    if (ranked.status !== "none") return ranked;
  }
  return rank(catalog, path);
}

function resolveParameter(components, parameter) {
  const resolved = followRefs(components, parameter, "parameters");
  return resolved !== null && typeof resolved === "object" ? resolved : { $ref: parameter?.$ref };
}

function findOperation(catalog, method, concrete) {
  const ranked = locate(catalog, concrete);
  if (ranked.status === "none") return null;
  if (ranked.status === "ambiguous") return { ambiguous: true };
  const template = ranked.template;
  const item = catalog.paths[template];
  const verb = String(method).toLowerCase();
  const operation = OPERATION_METHODS.has(verb) && Object.hasOwn(item, verb) ? item[verb] : undefined;
  if (!operation) return { template, operation };
  const parameters = [...(item.parameters || []), ...(operation.parameters || [])].map((parameter) => resolveParameter(catalog.components, parameter));
  return { template, operation: { ...operation, parameters } };
}

function matchNamed(catalog, found, obs, location) {
  const params = found.operation.parameters;
  const hit = params.find((param) => param.name && param.in === location && sameName(location, param.name, obs.name, param.style));
  if (hit) return { status: "documented", reason: "parameter" };
  // a placeholder of the template is a path parameter even when the operation forgot to list it
  if (location === "path" && compileTemplate(found.template).names.includes(obs.name)) return { status: "documented", reason: "parameter" };
  if (location === "header" && IMPLICIT_HEADERS.has(obs.name.toLowerCase())) return { status: "documented", reason: "implicit" };
  const secured = catalog.security?.[location];
  if (secured?.has(location === "header" ? obs.name.toLowerCase() : obs.name)) return { status: "documented", reason: "security" };
  if (params.some((param) => param.$ref && !param.name)) return { status: "unknown", reason: "unresolved" };
  return { status: "undocumented", reason: "parameter" };
}

function sameName(location, specName, observed, style) {
  if (location === "header") return specName.toLowerCase() === observed.toLowerCase();
  if (location === "query" && style === "deepObject") return observed === specName || observed.startsWith(`${specName}[`);
  return specName === observed;
}

// "application/json", "application/json; charset=utf-8", "application/vnd.api+json" and the wildcards are all JSON
// request bodies; the old lookup required the exact key "application/json".
function pickMedia(content, location) {
  if (content === null || typeof content !== "object") return undefined;
  let best;
  let bestRank = 0;
  for (const [key, media] of Object.entries(content)) {
    const type = key.split(";")[0].trim().toLowerCase();
    let score = 0;
    if (location === "json") score = type === "application/json" ? 4 : type.endsWith("+json") ? 3 : type === "application/*" ? 2 : type === "*/*" ? 1 : 0;
    else score = type === "application/x-www-form-urlencoded" ? 4 : type === "application/*" ? 2 : type === "*/*" ? 1 : 0;
    if (score > bestRank) {
      best = media;
      bestRank = score;
    }
  }
  return best;
}

function matchBody(catalog, operation, obs) {
  // "$" is a scalar root or a body that was not valid JSON; no schema position can be claimed for it
  if (obs.name === "$") return { status: "unknown", reason: "root" };
  if (operation.requestBody === undefined || operation.requestBody === null) return { status: "undocumented", reason: "content" };
  const body = followRefs(catalog.components, operation.requestBody, "requestBodies");
  if (body === null || typeof body !== "object") return { status: "unknown", reason: "unresolved" };
  const media = pickMedia(body.content, obs.location);
  if (media === undefined) return { status: "undocumented", reason: "content" };
  if (media === null || typeof media !== "object" || media.schema === undefined) return { status: "allowed", reason: "schema" };
  return { ...walkSchema(catalog.components, media.schema, obs.name) };
}
