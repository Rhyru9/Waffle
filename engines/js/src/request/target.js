// Splitting a request target ("/a/b?x=1", "https://h/a?x=1") into path and query.
// Proven by: test/request-target.test.js.
const ABSOLUTE_URL = /^[a-z][a-z0-9+.-]*:\/\//i;

// Only a target that STARTS with scheme:// is an absolute URL. The old code treated any target containing "://"
// anywhere as absolute, so "/fetch?url=http://169.254.169.254/" failed new URL() and lost the whole query, and it
// cut everything after a second "?" (split("?")[1]). The query is everything after the FIRST "?".
// For relative targets nothing is stripped at "#": that is what the server actually received.
export function splitTarget(value) {
  const raw = String(value || "/");
  let rest = raw;
  if (ABSOLUTE_URL.test(raw)) {
    try {
      const url = new URL(raw);
      return { path: url.pathname || "/", query: url.search.slice(1) };
    } catch {
      rest = raw.replace(ABSOLUTE_URL, "").replace(/^[^/?#]*/, "");
    }
  }
  const mark = rest.indexOf("?");
  const path = (mark === -1 ? rest : rest.slice(0, mark)) || "/";
  return { path, query: mark === -1 ? "" : rest.slice(mark + 1) };
}

export function pathOnly(value) {
  return splitTarget(value).path;
}
