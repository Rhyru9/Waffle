import assert from "node:assert/strict";
import { readFile } from "node:fs/promises";
import { join } from "node:path";
import test from "node:test";
import { PACK_KEYS, RULE_KEYS, RULE_KEYS_KEYED, VIEWS, assertPack, validateClass } from "../src/pack/validate.js";
import { root } from "./helpers/badpack.js";

const schema = async (name) => JSON.parse(await readFile(join(root, "schema", name), "utf8"));
const good = () => JSON.parse(JSON.stringify({ rules: [{ id: "x.a", family: "f", weight: 2, view: "n", pattern: "a" }] }));

test("the constants of validate.js are the ones the schemas state (drift guard)", async () => {
  const pack = await schema("rule-pack.schema.json");
  const file = await schema("class-file.schema.json");
  const rule = file.properties.rules.items;
  assert.deepEqual([...PACK_KEYS], Object.keys(pack.properties).sort());
  assert.deepEqual([...PACK_KEYS], [...pack.required].sort(), "every pack key is required");
  assert.deepEqual([...RULE_KEYS_KEYED], Object.keys(rule.properties).sort()); // every allowed key, incl. optional "key"
  assert.deepEqual([...RULE_KEYS], [...rule.required].sort()); // the required ones
  assert.deepEqual([...VIEWS].sort(), [...rule.properties.view.enum].sort());
  assert.equal(pack.additionalProperties, false);
  assert.equal(file.additionalProperties, false);
  assert.equal(rule.additionalProperties, false);
});

test("assertPack accepts the repository's pack.json", async () => {
  assertPack(JSON.parse(await readFile(join(root, "pack.json"), "utf8")));
});

test("validateClass returns the rules and checks the cross-field rules a schema cannot state", () => {
  const body = { class: "x", ...good() };
  assert.deepEqual(validateClass("x", body, 500).map((rule) => rule.id), ["x.a"]);
  assert.throws(() => validateClass("y", body, 500), /kelas di berkas bukan y/);
  assert.throws(() => validateClass("x", { ...body, rules: [{ ...body.rules[0], id: "y.a" }] }, 500), /id aturan ditolak: y\.a/);
  assert.throws(() => validateClass("x", { ...body, rules: [body.rules[0], body.rules[0]] }, 500), /id ganda: x\.a/);
  assert.throws(() => validateClass("x", { ...body, rules: [{ ...body.rules[0], pattern: "a".repeat(21) }] }, 20), /pola ditolak: x\.a/);
});
