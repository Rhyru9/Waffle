import assert from "node:assert/strict";
import test from "node:test";
import { loadCatalog, securityNames, serverPrefixes, swagger2ToOpenapi } from "../src/request/openapi.js";
import { matchCatalog } from "../src/request/catalog.js";

const ask = (catalog, method, path, location, name) => matchCatalog(catalog, { method, path, location, name, value: "1" });
const word = (catalog, ...args) => {
  const { status, reason } = ask(catalog, ...args);
  return `${status}/${reason}`;
};

test("loadCatalog rejects what would crash later, naming the key", () => {
  assert.throws(() => loadCatalog(null), /objek/);
  assert.throws(() => loadCatalog([]), /objek/);
  assert.throws(() => loadCatalog({ openapi: "2.5" }), /OpenAPI 3/);
  assert.throws(() => loadCatalog({ openapi: "3.0.3", paths: [] }), /paths harus berupa objek/);
  assert.throws(() => loadCatalog({ openapi: "3.0.3", paths: { "/a": [] } }), /paths\.\/a harus berupa objek/);
  assert.throws(() => loadCatalog({ openapi: "3.0.3", paths: { "/a": { parameters: {} } } }), /paths\.\/a\.parameters harus berupa array/);
  assert.throws(() => loadCatalog({ openapi: "3.0.3", paths: { "/a": { get: { parameters: "x" } } } }), /paths\.\/a\.get\.parameters harus berupa array/);
  assert.throws(() => loadCatalog({ openapi: "3.0.3", paths: { "/a": { get: 5 } } }), /paths\.\/a\.get harus berupa objek/);
  assert.throws(() => loadCatalog({ openapi: "3.0.3", components: [] }), /components harus berupa objek/);
  const empty = loadCatalog({ openapi: "3.1.0" });
  assert.deepEqual([empty.paths, empty.components, empty.prefixes], [{}, {}, []]);
  assert.doesNotThrow(() => loadCatalog({ openapi: "3.0.3", paths: { "/a": { get: null } } }));
});

test("servers[].url paths become prefixes; the request is matched with and without the prefix", () => {
  assert.deepEqual(serverPrefixes([{ url: "https://api.example.com/v1/" }, { url: "/v1" }, { url: "{scheme}://{host}/api/{ver}", variables: { scheme: { default: "https" }, host: { default: "h.test" }, ver: { default: "v2" } } }, { url: "https://api.example.com" }, { url: "/" }, { url: "v3?x=1#f" }, { url: 5 }, null]), ["/api/v2", "/v1", "/v3"]);
  assert.deepEqual(serverPrefixes(undefined), []);
  const catalog = loadCatalog({ openapi: "3.0.3", servers: [{ url: "https://x.test/v1" }], paths: { "/users/{id}": { get: { parameters: [{ name: "q", in: "query" }] } } } });
  assert.equal(word(catalog, "GET", "/v1/users/12", "query", "q"), "documented/parameter");
  assert.equal(word(catalog, "GET", "/users/12", "query", "q"), "documented/parameter", "a gateway may have stripped the prefix");
  assert.equal(word(catalog, "GET", "/v1/users/12", "query", "z"), "undocumented/parameter");
  assert.equal(word(catalog, "GET", "/v2/users/12", "query", "q"), "undocumented/path");
  assert.equal(word(catalog, "GET", "/v1", "query", "q"), "undocumented/path");
});

test("Swagger 2: $ref parameters, definitions, basePath and security definitions", () => {
  const catalog = loadCatalog({
    swagger: "2.0",
    basePath: "/api",
    parameters: { Limit: { name: "limit", in: "query", type: "integer" }, Body: { name: "body", in: "body", schema: { $ref: "#/definitions/Pet" } } },
    definitions: { Pet: { type: "object", additionalProperties: false, properties: { name: { type: "string" }, owner: { $ref: "#/definitions/Owner" } } }, Owner: { type: "object", additionalProperties: false, properties: { id: { type: "integer" } } } },
    securityDefinitions: { key: { type: "apiKey", in: "header", name: "X-Api-Key" }, basic: { type: "basic" } },
    paths: {
      "/pets": {
        parameters: [{ $ref: "#/parameters/Limit" }],
        post: { parameters: [{ $ref: "#/parameters/Body" }, { $ref: "#/parameters/Missing" }] },
        get: { parameters: [{ name: "tag", in: "query" }] },
      },
    },
  });
  assert.equal(word(catalog, "GET", "/api/pets", "query", "limit"), "documented/parameter", "the $ref parameter is no longer dropped");
  assert.equal(word(catalog, "GET", "/api/pets", "query", "tag"), "documented/parameter");
  assert.equal(word(catalog, "GET", "/api/pets", "query", "nope"), "undocumented/parameter");
  assert.equal(word(catalog, "POST", "/api/pets", "query", "nope"), "unknown/unresolved", "a dangling $ref parameter may have been the one");
  assert.equal(word(catalog, "POST", "/api/pets", "json", "name"), "documented/property");
  assert.equal(word(catalog, "POST", "/api/pets", "json", "owner.id"), "documented/property", "#/definitions/Owner is followed");
  assert.equal(word(catalog, "POST", "/api/pets", "json", "owner.zip"), "undocumented/property");
  assert.equal(word(catalog, "GET", "/pets", "query", "limit"), "documented/parameter", "basePath-less request");
  assert.equal(word(catalog, "GET", "/api/pets", "header", "x-api-key"), "documented/security");
  assert.equal(word(catalog, "GET", "/api/pets", "header", "Authorization"), "documented/implicit");
});

test("swagger2ToOpenapi: shape of the converted document", () => {
  const doc = swagger2ToOpenapi({ swagger: "2.0", basePath: "/", paths: { "/a": { get: { parameters: [{ name: "x", in: "query", style: "form" }, { name: "f", in: "formData", type: "string" }] }, junk: 5 }, "/b": 7 } });
  assert.equal(doc.openapi, "3.0.3");
  assert.equal(doc.servers, undefined, "basePath '/' adds nothing");
  assert.deepEqual(Object.keys(doc.paths), ["/a"], "a path item that is not an object is dropped");
  assert.deepEqual(doc.paths["/a"].get.parameters, [{ name: "x", in: "query", style: "form" }]);
  assert.equal(doc.paths["/a"].get.requestBody.content["application/x-www-form-urlencoded"].schema.additionalProperties, false);
});

test("swagger2ToOpenapi: __proto__ keys stay own properties and do not change prototypes", () => {
  // JSON.parse creates an own "__proto__" data property; an object literal would set the prototype instead.
  const paths = JSON.parse('{"/a":{"post":{"parameters":[{"name":"__proto__","in":"formData","type":"string"}]}},"__proto__":{"get":{"operationId":"proto"}}}');
  const securityDefinitions = JSON.parse('{"__proto__":{"type":"apiKey","in":"header","name":"X-Key"}}');
  const doc = swagger2ToOpenapi({ swagger: "2.0", securityDefinitions, paths });

  assert.equal(Object.getPrototypeOf(doc.paths), Object.prototype, "paths prototype must not be replaced");
  assert.ok(Object.hasOwn(doc.paths, "__proto__"), "a path named __proto__ must be an own property");
  assert.equal(doc.paths["__proto__"].get.operationId, "proto");

  const schemes = doc.components.securitySchemes;
  assert.equal(Object.getPrototypeOf(schemes), Object.prototype);
  assert.ok(Object.hasOwn(schemes, "__proto__"));

  const properties = doc.paths["/a"].post.requestBody.content["application/x-www-form-urlencoded"].schema.properties;
  assert.equal(Object.getPrototypeOf(properties), Object.prototype);
  assert.ok(Object.hasOwn(properties, "__proto__"));
});

test("OpenAPI 3: components.parameters and requestBodies are followed, media types are matched loosely", () => {
  const catalog = loadCatalog({
    openapi: "3.0.3",
    components: {
      parameters: { Page: { name: "page", in: "query" } },
      requestBodies: { Pet: { content: { "application/json; charset=utf-8": { schema: { type: "object", additionalProperties: false, properties: { name: {} } } } } } },
    },
    paths: {
      "/pets": { post: { parameters: [{ $ref: "#/components/parameters/Page" }], requestBody: { $ref: "#/components/requestBodies/Pet" } } },
      "/jsonapi": { post: { requestBody: { content: { "application/vnd.api+json": { schema: { type: "object", additionalProperties: false, properties: { data: {} } } } } } } },
      "/any": { post: { requestBody: { content: { "*/*": { schema: { type: "object", additionalProperties: false, properties: { a: {} } } } } } } },
      "/nobody": { post: {} },
      "/noschema": { post: { requestBody: { content: { "application/json": {} } } } },
      "/dangling": { post: { requestBody: { $ref: "#/components/requestBodies/Missing" } } },
      "/formonly": { post: { requestBody: { content: { "application/x-www-form-urlencoded": { schema: { type: "object", additionalProperties: false, properties: { f: {} } } } } } } },
    },
  });
  assert.equal(word(catalog, "POST", "/pets", "query", "page"), "documented/parameter");
  assert.equal(word(catalog, "POST", "/pets", "json", "name"), "documented/property");
  assert.equal(word(catalog, "POST", "/pets", "json", "zzz"), "undocumented/property");
  assert.equal(word(catalog, "POST", "/jsonapi", "json", "data"), "documented/property");
  assert.equal(word(catalog, "POST", "/any", "json", "a"), "documented/property");
  assert.equal(word(catalog, "POST", "/any", "form", "zzz"), "undocumented/property");
  assert.equal(word(catalog, "POST", "/nobody", "json", "a"), "undocumented/content");
  assert.equal(word(catalog, "POST", "/noschema", "json", "a"), "allowed/schema");
  assert.equal(word(catalog, "POST", "/dangling", "json", "a"), "unknown/unresolved");
  assert.equal(word(catalog, "POST", "/formonly", "json", "f"), "undocumented/content");
  assert.equal(word(catalog, "POST", "/formonly", "form", "f"), "documented/property");
  assert.equal(word(catalog, "POST", "/pets", "json", "$"), "unknown/root");
});

test("apiKey and http security schemes document their header, query and cookie names", () => {
  const names = securityNames({ k: { type: "apiKey", in: "header", name: "X-Key" }, q: { type: "apiKey", in: "query", name: "token" }, c: { type: "apiKey", in: "cookie", name: "SID" }, b: { type: "http", scheme: "bearer" }, odd: { type: "apiKey", in: "body", name: "x" }, bad: 5 });
  assert.deepEqual([...names.header].sort(), ["authorization", "x-key"]);
  assert.deepEqual([...names.query], ["token"]);
  assert.deepEqual([...names.cookie], ["SID"]);
  const catalog = loadCatalog({ openapi: "3.0.3", components: { securitySchemes: { q: { type: "apiKey", in: "query", name: "token" }, c: { type: "apiKey", in: "cookie", name: "SID" } } }, paths: { "/a": { get: {} } } });
  assert.equal(word(catalog, "GET", "/a", "query", "token"), "documented/security");
  assert.equal(word(catalog, "GET", "/a", "query", "Token"), "undocumented/parameter", "query names are case sensitive");
  assert.equal(word(catalog, "GET", "/a", "cookie", "SID"), "documented/security");
  assert.equal(word(catalog, "GET", "/a", "header", "Content-Type"), "documented/implicit");
  assert.equal(word(catalog, "GET", "/a", "header", "User-Agent"), "undocumented/parameter", "User-Agent is not masked: it is an attack surface");
});

test("path parameters: a placeholder is documented even when the operation does not list it", () => {
  const catalog = loadCatalog({ openapi: "3.0.3", paths: { "/u/{id}/f/{name}.json": { get: {} } } });
  assert.equal(word(catalog, "GET", "/u/1/f/a.json", "path", "id"), "documented/parameter");
  assert.equal(word(catalog, "GET", "/u/1/f/a.json", "path", "name"), "documented/parameter");
  assert.equal(word(catalog, "GET", "/u/1/f/a.json", "path", "other"), "undocumented/parameter");
});
