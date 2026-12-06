// OpenAPI 3.x / Swagger 2.0 document -> the catalog object matchCatalog() reads:
//   { paths, components, prefixes, security }
// JS only, no Python reference.
// Proven by: test/request-openapi.test.js (the specification), test/catalog.test.js (the fixtures).
//
// What the old loader did wrong (each is a test):
//  * Swagger 2 "$ref" parameters ({"$ref": "#/parameters/Id"}) were dropped without a trace, so a documented parameter
//    looked "undocumented"; they are resolved against the document's top-level "parameters".
//  * Swagger 2 "definitions" were copied without their references being understood (#/definitions/X was never resolved).
//  * basePath (Swagger 2) and servers[].url paths (OpenAPI 3) were ignored: the template "/users/{id}" never matched
//    the request path "/v1/users/12". They become catalog.prefixes (see catalog.js).
//  * securitySchemes of type apiKey (header, query, cookie) were not parameters, so the API-key header was "undocumented".
//  * a malformed document (parameters that is not an array, paths that is not an object) crashed later, inside
//    matchCatalog. It is rejected here, with the path of the offending key.
import { followRefs } from "./refs.js";

const METHODS = ["get", "post", "put", "patch", "delete", "head", "options"];
// Path-item keys that are operations. Anything else ("parameters", "summary", "constructor", "__proto__", ...)
// must never be read as an operation just because the request used that method.
export const OPERATION_METHODS = new Set([...METHODS, "trace"]);

function isObject(value) {
  return value !== null && typeof value === "object" && !Array.isArray(value);
}

// Keys come from the untrusted document. A plain `target[key] = value` invokes the `__proto__` setter
// and changes the object's prototype (the path/scheme/property then disappears from Object.keys).
// defineProperty always creates an own, enumerable data property.
function setOwn(target, key, value) {
  Object.defineProperty(target, key, { value, enumerable: true, writable: true, configurable: true });
  return value;
}

export function loadCatalog(doc) {
  if (!isObject(doc)) throw new Error("spesifikasi harus berupa objek");
  if (doc.swagger === "2.0") return loadCatalog(swagger2ToOpenapi(doc));
  if (!String(doc.openapi || "").startsWith("3.")) throw new Error("hanya OpenAPI 3 atau Swagger 2.0");
  const paths = doc.paths === undefined ? {} : doc.paths;
  if (!isObject(paths)) throw new Error("paths harus berupa objek");
  for (const [template, item] of Object.entries(paths)) {
    if (!isObject(item)) throw new Error(`paths.${template} harus berupa objek`);
    if (item.parameters !== undefined && !Array.isArray(item.parameters)) throw new Error(`paths.${template}.parameters harus berupa array`);
    for (const verb of OPERATION_METHODS) {
      if (!Object.hasOwn(item, verb) || item[verb] === null || item[verb] === undefined) continue;
      if (!isObject(item[verb])) throw new Error(`paths.${template}.${verb} harus berupa objek`);
      const parameters = item[verb].parameters;
      if (parameters !== undefined && !Array.isArray(parameters)) throw new Error(`paths.${template}.${verb}.parameters harus berupa array`);
    }
  }
  const components = doc.components === undefined ? {} : doc.components;
  if (!isObject(components)) throw new Error("components harus berupa objek");
  return {
    paths,
    components,
    prefixes: serverPrefixes(doc.servers),
    security: securityNames(components.securitySchemes),
  };
}

// "https://api.example.com/v1", "/v1/", "{scheme}://{host}/v1" (variables replaced by their default) -> "/v1".
// A server without a path contributes nothing. Longest prefix first, so "/api/v1" is tried before "/api".
export function serverPrefixes(servers) {
  if (!Array.isArray(servers)) return [];
  const found = new Set();
  for (const server of servers) {
    if (!isObject(server) || typeof server.url !== "string") continue;
    let url = server.url;
    if (isObject(server.variables)) {
      url = url.replace(/\{([^}]+)\}/g, (whole, name) => {
        const variable = server.variables[name];
        return isObject(variable) && variable.default !== undefined ? String(variable.default) : whole;
      });
    }
    const absolute = /^[^/?#]*:\/\/[^/?#]*(.*)$/.exec(url);
    let path = absolute ? absolute[1] : url;
    path = path.replace(/[?#].*$/, "");
    if (path !== "" && !path.startsWith("/")) path = `/${path}`;
    path = path.replace(/\/+$/, "");
    if (path !== "") found.add(path);
  }
  return [...found].sort((a, b) => b.length - a.length);
}

// apiKey schemes name a header, query parameter or cookie that every protected operation accepts although no
// operation lists it as a parameter; http/oauth2/openIdConnect schemes use the Authorization header.
export function securityNames(schemes) {
  const names = { header: new Set(), query: new Set(), cookie: new Set() };
  if (!isObject(schemes)) return names;
  for (const scheme of Object.values(schemes)) {
    if (!isObject(scheme)) continue;
    if (scheme.type === "apiKey" && typeof scheme.name === "string" && Object.hasOwn(names, scheme.in)) {
      names[scheme.in].add(scheme.in === "header" ? scheme.name.toLowerCase() : scheme.name);
    } else if (["http", "oauth2", "openIdConnect"].includes(scheme.type)) {
      names.header.add("authorization");
    }
  }
  return names;
}

export function swagger2ToOpenapi(doc) {
  const parameterTable = isObject(doc.parameters) ? doc.parameters : {};
  const lookup = { parameters: parameterTable };
  const paths = {};
  for (const [path, item] of Object.entries(isObject(doc.paths) ? doc.paths : {})) {
    if (!isObject(item)) continue;
    const entry = setOwn(paths, path, {});
    for (const method of METHODS) {
      const op = item[method];
      if (!isObject(op)) continue;
      const parameters = [];
      const content = {};
      for (const parameter of [...(Array.isArray(item.parameters) ? item.parameters : []), ...(Array.isArray(op.parameters) ? op.parameters : [])]) {
        const param = followRefs(lookup, parameter, "parameters");
        if (param === null) {
          parameters.push({ $ref: parameter.$ref }); // dangling: matchNamed answers "unknown", not "undocumented"
          continue;
        }
        if (!isObject(param)) continue;
        if (param.in === "body") {
          content["application/json"] = { schema: param.schema || {} };
        } else if (param.in === "formData") {
          content["application/x-www-form-urlencoded"] ??= { schema: { type: "object", properties: {}, additionalProperties: false } };
          setOwn(content["application/x-www-form-urlencoded"].schema.properties, param.name, param);
        } else if (["query", "path", "header"].includes(param.in)) {
          parameters.push({ name: param.name, in: param.in, style: param.style });
        }
      }
      entry[method] = {
        operationId: op.operationId,
        parameters,
        requestBody: Object.keys(content).length ? { content } : undefined,
      };
    }
  }
  const securitySchemes = {};
  for (const [key, scheme] of Object.entries(isObject(doc.securityDefinitions) ? doc.securityDefinitions : {})) {
    // Swagger 2 spells basic authentication type "basic"; OpenAPI 3 spells it http
    setOwn(securitySchemes, key, isObject(scheme) && scheme.type === "basic" ? { type: "http" } : scheme);
  }
  const basePath = typeof doc.basePath === "string" ? doc.basePath : "";
  return {
    openapi: "3.0.3",
    servers: basePath && basePath !== "/" ? [{ url: basePath }] : undefined,
    paths,
    components: { schemas: isObject(doc.definitions) ? doc.definitions : {}, parameters: parameterTable, securitySchemes },
  };
}
