// Request records (paramlog line, HAR entry) to observations { method, path, location, name, value }.
// Body flattening is in body.js, target splitting in target.js, template matching in template.js.
// Proven by: test/catalog.test.js (end to end), test/regress.test.js (B1..), test/request-observe.test.js.
import { bodyLocation, flattenForm, flattenJson, parseQueryString } from "./body.js";
import { pathOnly, splitTarget } from "./target.js";
import { compileTemplate, matchTemplate, splitSegments } from "./template.js";

export { splitTarget };

const LOCATIONS = new Set(["query", "form", "json", "header", "cookie", "path"]);

export function observation(method, path, location, name, value) {
  if (!LOCATIONS.has(location)) throw new Error(`lokasi ditolak: ${location}`);
  return {
    method: String(method || "").toUpperCase(),
    path: pathOnly(path),
    location,
    name: String(name),
    value: value == null ? "" : String(value),
  };
}

function queryRows(method, path, query) {
  return parseQueryString(query).map(([name, value]) => observation(method, path, "query", name, value));
}

export function observeParamlog(record) {
  const target = splitTarget(record.uri || "/");
  const path = target.path;
  const rows = queryRows(record.method, path, target.query);
  const body = record.body || "";
  const location = bodyLocation(record.ctype);
  if (!body || !location) return rows;
  const pairs = location === "json" ? flattenJson(body) : flattenForm(body);
  for (const [name, value] of pairs) rows.push(observation(record.method, path, location, name, value));
  return rows;
}

// "a=1; b=2" -> [["a","1"],["b","2"]]. Cookie values are NOT percent-decoded (a server sees them raw).
function parseCookieHeader(text) {
  const pairs = [];
  for (const part of String(text).split(";")) {
    const eq = part.indexOf("=");
    if (eq === -1) continue;
    const name = part.slice(0, eq).trim();
    if (name) pairs.push([name, part.slice(eq + 1).trim()]);
  }
  return pairs;
}

export function observeHar(entry) {
  const request = entry.request || entry;
  const url = request.url || "/";
  const target = splitTarget(url);
  const path = target.path;
  const rows = queryRows(request.method, path, target.query);
  // The URL and request.queryString describe the same pairs; a Set keeps the merge linear (it was a rows.some() scan
  // per item, quadratic on a capture with thousands of query parameters).
  const seen = new Set(rows.map((row) => `${row.name}\u0000${row.value}`));
  for (const item of request.queryString || []) {
    const key = `${item.name}\u0000${item.value == null ? "" : item.value}`;
    if (seen.has(key)) continue;
    seen.add(key);
    rows.push(observation(request.method, path, "query", item.name, item.value));
  }
  let cookieHeader = null;
  for (const item of request.headers || []) {
    if (String(item.name || "").toLowerCase() === "cookie") {
      cookieHeader = item.value;
      continue;
    }
    rows.push(observation(request.method, path, "header", item.name, item.value));
  }
  // request.cookies is optional in HAR; when a tool leaves it out the Cookie header is the only copy.
  if (request.cookies?.length) {
    for (const item of request.cookies) rows.push(observation(request.method, path, "cookie", item.name, item.value));
  } else if (cookieHeader != null) {
    for (const [name, value] of parseCookieHeader(cookieHeader)) rows.push(observation(request.method, path, "cookie", name, value));
  }
  const post = request.postData;
  if (post?.params) {
    for (const item of post.params) rows.push(observation(request.method, path, "form", item.name, item.value));
  } else if (post?.text) {
    const location = bodyLocation(post.mimeType);
    const pairs = location === "json" ? flattenJson(post.text) : location === "form" ? flattenForm(post.text) : [];
    for (const [name, value] of pairs) rows.push(observation(request.method, path, location, name, value));
  }
  return rows;
}

// Placeholder values of `template` in `concretePath`. A path that does not fit the template has no path parameters:
// the old version ignored literal segments, so pathParams("/users/{id}", "/other/12") returned [id=12].
export function pathParams(template, concretePath, method) {
  const hit = matchTemplate(compileTemplate(template), splitSegments(pathOnly(concretePath)));
  if (!hit) return [];
  return hit.captures.map(([name, value]) => observation(method, concretePath, "path", name, value));
}
