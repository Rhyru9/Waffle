import assert from "node:assert/strict";
import test from "node:test";
import { followRefs, lookupRef } from "../src/request/refs.js";

const components = {
  schemas: { Pet: { type: "object" }, Alias: { $ref: "#/components/schemas/Pet" }, "a/b": { type: "string" }, Loop1: { $ref: "#/components/schemas/Loop2" }, Loop2: { $ref: "#/components/schemas/Loop1" } },
  parameters: { Id: { name: "id", in: "query" } },
  requestBodies: { Body: { content: {} } },
};

test("lookupRef: OpenAPI 3 and Swagger 2 spellings, pointer escapes, own properties only", () => {
  assert.equal(lookupRef(components, "#/components/schemas/Pet", "schemas"), components.schemas.Pet);
  assert.equal(lookupRef(components, "#/definitions/Pet", "schemas"), components.schemas.Pet);
  assert.equal(lookupRef(components, "#/parameters/Id", "parameters"), components.parameters.Id);
  assert.equal(lookupRef(components, "#/components/requestBodies/Body", "requestBodies"), components.requestBodies.Body);
  assert.equal(lookupRef(components, "#/components/schemas/a~1b", "schemas"), components.schemas["a/b"]);
  assert.equal(lookupRef(components, "#/components/schemas/%50et", "schemas"), components.schemas.Pet);
});

test("lookupRef: unresolved is null, never a guess", () => {
  for (const ref of ["#/components/schemas/Nope", "#/components/schemas/", "#/components/schemas/Pet/properties/x", "other.json#/Pet", "#/components/schemas/constructor", "#/components/schemas/__proto__", 5, undefined]) {
    assert.equal(lookupRef(components, ref, "schemas"), null, String(ref));
  }
  assert.equal(lookupRef({}, "#/components/schemas/Pet", "schemas"), null);
  assert.equal(lookupRef(undefined, "#/components/schemas/Pet", "schemas"), null);
  assert.equal(lookupRef(components, "#/components/schemas/Pet", "requestBodies"), null);
});

test("followRefs: follows chains, returns non-refs unchanged, null on a dangling or cyclic chain", () => {
  assert.equal(followRefs(components, { $ref: "#/components/schemas/Alias" }, "schemas"), components.schemas.Pet);
  const inline = { type: "string" };
  assert.equal(followRefs(components, inline, "schemas"), inline);
  assert.equal(followRefs(components, true, "schemas"), true);
  assert.equal(followRefs(components, { $ref: "#/components/schemas/Loop1" }, "schemas"), null);
  assert.equal(followRefs(components, { $ref: "#/components/schemas/Missing" }, "schemas"), null);
});
