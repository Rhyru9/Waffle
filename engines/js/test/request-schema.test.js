import assert from "node:assert/strict";
import test from "node:test";
import { MAX_DEPTH, splitStars, walkSchema } from "../src/request/schema.js";

const walk = (schema, name, components = {}) => walkSchema(components, schema, name);
const status = (schema, name, components) => {
  const { status: s, reason } = walk(schema, name, components);
  return `${s}/${reason}`;
};

const closed = (properties, extra = {}) => ({ type: "object", additionalProperties: false, properties, ...extra });

test("walk: documented, allowed and undocumented", () => {
  const schema = closed({ name: { type: "string" }, tags: { type: "array", items: { type: "string" } }, user: closed({ id: { type: "integer" } }) });
  assert.equal(status(schema, "name"), "documented/property");
  assert.equal(status(schema, "user.id"), "documented/property");
  assert.equal(status(schema, "tags[*]"), "documented/property");
  assert.equal(status(schema, "extra"), "undocumented/property");
  assert.equal(status(schema, "user.nope"), "undocumented/property");
  assert.equal(status({ type: "object", properties: { a: {} } }, "b"), "allowed/additional");
  assert.equal(status({ type: "object", additionalProperties: { type: "string" } }, "anything"), "allowed/additional");
  assert.equal(status(schema, ""), "documented/property");
});

test("walk: array levels, matrix, and shape mismatch", () => {
  const schema = closed({
    rows: { type: "array", items: closed({ cells: { type: "array", items: { type: "array", items: { type: "string" } } } }) },
    name: { type: "string" },
  });
  assert.equal(status(schema, "rows[*].cells[*][*]"), "documented/property");
  assert.equal(status(schema, "rows[*].nope"), "undocumented/property");
  assert.equal(status(schema, "name[*]"), "undocumented/shape");
  // an open parent does not override a closed child: "user.nope" is not rescued by "user.nope" being a possible dotted key
  assert.equal(status({ type: "object", properties: { user: closed({ id: {} }) } }, "user.nope"), "undocumented/property");
  assert.equal(status({ type: "array", items: closed({ a: {} }) }, "[*].a"), "documented/property");
  assert.equal(status({ type: "array", items: closed({ a: {} }) }, "[*][*].a"), "undocumented/shape", "the items are objects, not arrays");
  assert.equal(status({ type: "array" }, "[*].a"), "allowed/additional", "an array without items describes nothing about its elements");
});

test("walk: property names that contain a dot", () => {
  const schema = closed({ "a.b": { type: "string" }, a: closed({ c: {} }) });
  assert.equal(status(schema, "a.b"), "documented/property");
  assert.equal(status(schema, "a.c"), "documented/property");
  assert.equal(status(schema, "a.z"), "undocumented/property");
});

test("walk: $ref, Swagger 2 #/definitions/, recursion, dangling and cyclic references", () => {
  const components = {
    schemas: {
      Node: closed({ value: { type: "string" }, child: { $ref: "#/components/schemas/Node" } }),
      Old: closed({ x: {} }),
      Dangling: closed({ ghost: { $ref: "#/components/schemas/Missing" } }),
      A: { $ref: "#/components/schemas/B" },
      B: { $ref: "#/components/schemas/A" },
    },
  };
  const node = { $ref: "#/components/schemas/Node" };
  assert.equal(status(node, "child.child.child.value", components), "documented/property");
  assert.equal(status(node, "child.child.nope", components), "undocumented/property");
  assert.equal(status({ $ref: "#/definitions/Old" }, "x", components), "documented/property");
  assert.equal(status({ $ref: "#/components/schemas/Missing" }, "x", components), "unknown/unresolved");
  assert.equal(status({ $ref: "#/components/schemas/A" }, "x", components), "unknown/unresolved");
  // the property itself exists even though its own schema is a dangling reference
  assert.equal(status({ $ref: "#/components/schemas/Dangling" }, "ghost", components), "documented/property");
  assert.equal(status({ $ref: "#/components/schemas/Dangling" }, "ghost.deeper", components), "unknown/unresolved");
});

test("walk: allOf is merged (the old walker ignored it, so nothing was ever documented)", () => {
  const components = { schemas: { Base: closed({ id: { type: "integer" } }), Open: { type: "object", properties: { id: {} } } } };
  const merged = { allOf: [{ $ref: "#/components/schemas/Base" }, { type: "object", properties: { name: { type: "string" } } }] };
  assert.equal(status(merged, "id", components), "documented/property");
  assert.equal(status(merged, "name", components), "documented/property");
  assert.equal(status(merged, "other", components), "allowed/additional", "one open member keeps the union open");
  const everyClosed = { allOf: [{ $ref: "#/components/schemas/Base" }, closed({ name: {} })] };
  assert.equal(status(everyClosed, "id", components), "documented/property");
  assert.equal(status(everyClosed, "other", components), "undocumented/property");
  const ownClosed = { allOf: [{ $ref: "#/components/schemas/Open" }], additionalProperties: false };
  assert.equal(status(ownClosed, "other", components), "undocumented/property");
  assert.equal(status({ allOf: [{ $ref: "#/components/schemas/Missing" }] }, "x", components), "unknown/unresolved");
  const loop = { schemas: { L: { allOf: [{ $ref: "#/components/schemas/L" }] } } };
  assert.equal(status({ $ref: "#/components/schemas/L" }, "x", loop), "unknown/unresolved");
});

test("walk: oneOf / anyOf — a documented property stays documented, alternatives are searched", () => {
  const leaf = closed({ value: { oneOf: [{ type: "string" }, { type: "integer" }] } });
  assert.equal(status(leaf, "value"), "documented/property", "the old walker answered unknown here");
  const union = { oneOf: [closed({ cat: {} }), closed({ dog: {} })] };
  assert.equal(status(union, "cat"), "documented/property");
  assert.equal(status(union, "dog"), "documented/property");
  assert.equal(status(union, "fish"), "undocumented/property");
  const openUnion = { anyOf: [closed({ cat: {} }), { type: "object", properties: { dog: {} } }] };
  assert.equal(status(openUnion, "fish"), "allowed/additional");
  const unresolved = { oneOf: [closed({ cat: {} }), { $ref: "#/components/schemas/Missing" }] };
  assert.equal(status(unresolved, "fish"), "unknown/unresolved");
  const mixed = closed({ id: {} }, { oneOf: [closed({ cat: {} })] });
  assert.equal(status(mixed, "id"), "documented/property");
  assert.equal(status(mixed, "cat"), "documented/property");
});

test("walk: patternProperties and boolean schemas", () => {
  assert.equal(status({ type: "object", patternProperties: { "^x-": {} } }, "x-a"), "unknown/pattern");
  assert.equal(status({ type: "object", properties: { a: true, b: false } }, "a"), "documented/property");
  assert.equal(status({ type: "object", properties: { b: false } }, "b.c"), "undocumented/property");
  assert.equal(status(true, "anything"), "allowed/additional");
  assert.equal(status(false, "anything"), "undocumented/property");
});

test("walk: a field under an array-typed property that skipped [*] is unknown, as before", () => {
  assert.equal(status(closed({ tags: { type: "array", items: {} } }), "tags.x"), "unknown/unresolved");
});

test("walk cost: dotted property names that fit every way of splitting a 36-part name are linear (old: exponential)", () => {
  const components = {
    schemas: { N: closed({}) },
  };
  const target = { $ref: "#/components/schemas/N" };
  components.schemas.N.properties = { a: target, "a.a": target, "a.a.a": target };
  const name = `${"a.".repeat(36)}zzz`;
  const started = Date.now();
  assert.equal(status(target, name, components), "undocumented/property");
  assert.equal(status(target, `${"a.".repeat(36)}a`, components), "documented/property");
  assert.ok(Date.now() - started < 500, `took ${Date.now() - started} ms`);
});

test("walk depth: names deeper than MAX_DEPTH are unknown/depth without walking (old: stack overflow around 1000)", () => {
  const components = { schemas: { T: closed({}) } };
  components.schemas.T.properties = { child: { $ref: "#/components/schemas/T" } };
  const tree = { $ref: "#/components/schemas/T" };
  const within = Array(MAX_DEPTH - 1).fill("child").join(".");
  assert.equal(status(tree, within, components), "documented/property");
  for (const depth of [MAX_DEPTH + 1, 1000, 100000]) {
    assert.equal(status(tree, Array(depth).fill("child").join("."), components), "unknown/depth");
  }
  assert.equal(status(tree, "child".concat("[*]".repeat(MAX_DEPTH + 1)), components), "unknown/depth");
});

test("splitStars is linear (old: a lazy regex, quadratic on a long run of [*])", () => {
  assert.deepEqual(splitStars("items[*][*]"), { text: "items[*][*]", base: "items", stars: 2 });
  assert.deepEqual(splitStars("name"), { text: "name", base: "name", stars: 0 });
  assert.deepEqual(splitStars("[*]"), { text: "[*]", base: "", stars: 1 });
  assert.deepEqual(splitStars("a[*]b[*]"), { text: "a[*]b[*]", base: "a[*]b", stars: 1 });
  const started = Date.now();
  const hostile = `${"[*]".repeat(200000)}x`;
  assert.equal(splitStars(hostile).stars, 0);
  assert.equal(splitStars(`x${"[*]".repeat(200000)}`).stars, 200000);
  assert.ok(Date.now() - started < 200);
});
