// Request bodies to (name, value) pairs. Names follow the catalog convention: nested keys joined with ".", every
// array index replaced by "[*]" ("items[*].sku"), a scalar root is "$".
// Proven by: test/request-body.test.js.
import { unquotePlus } from "../py/urlquote.js";

export function bodyLocation(contentType) {
  const value = String(contentType || "").split(";")[0].trim().toLowerCase();
  if (value === "application/json") return "json";
  if (value === "application/x-www-form-urlencoded") return "form";
  return "";
}

export function normName(name) {
  return name.replace(/\[\d+\]/g, "[*]");
}

export function parseQueryString(text) {
  const pairs = [];
  for (const part of text.split("&")) {
    if (!part) continue;
    const eq = part.indexOf("=");
    const name = eq === -1 ? part : part.slice(0, eq);
    const value = eq === -1 ? "" : part.slice(eq + 1);
    // unquotePlus is the decoder v3 itself uses (Python unquote_plus): a stray "%" or an invalid byte sequence no
    // longer leaves the WHOLE value undecoded, which is what decodeURIComponent-with-fallback did.
    pairs.push([unquotePlus(name), unquotePlus(value)]);
  }
  return pairs;
}

export function flattenForm(text) {
  return parseQueryString(String(text)).map(([name, value]) => [normName(name), value]);
}

// A body that is not valid JSON used to produce NO rows at all, so whatever a lenient server-side parser accepted
// (trailing commas, comments, NaN, a BOM) was invisible to the labeler. It is now one row named "$" holding the raw
// text, which the catalog reports as unknown/"root" rather than guessing a schema position.
export function flattenJson(text) {
  const raw = String(text);
  let data;
  try {
    data = JSON.parse(raw);
  } catch {
    return [["$", raw]];
  }
  const rows = [];
  walk(data, rows);
  return rows;
}

// Iterative: a recursive walk overflowed the stack on ~5000 levels of nesting (a ~10 KB body).
// Visit order is depth-first, document order.
function walk(root, rows) {
  const stack = [[root, ""]];
  while (stack.length > 0) {
    const [node, prefix] = stack.pop();
    if (Array.isArray(node)) {
      for (let i = node.length - 1; i >= 0; i -= 1) {
        stack.push([node[i], prefix ? `${prefix}[${i}]` : `[${i}]`]);
      }
    } else if (node && typeof node === "object") {
      const entries = Object.entries(node);
      for (let i = entries.length - 1; i >= 0; i -= 1) {
        const [key, value] = entries[i];
        stack.push([value, prefix ? `${prefix}.${key}` : key]);
      }
    } else {
      rows.push([normName(prefix || "$"), node == null ? "" : String(node)]);
    }
  }
}
