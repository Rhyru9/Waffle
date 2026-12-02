// fixtures/vectors/<class>.json (+ common.json, merged by tools/vectors.mjs) is the contract of every rule: `fires` (each rule fires on each of its samples; every rule
// of the pack has at least one), `detect` (realistic attacks reach the threshold with the expected class) and `benign`
// (realistic harmless values stay below the threshold). The PHP twin is engines/php/test/vectors.php.
import assert from "node:assert/strict";
import { dirname, join } from "node:path";
import test from "node:test";
import { fileURLToPath } from "node:url";
import { loadPack } from "../src/pack/load.js";
import { inspect, scoreClasses } from "../src/v3/score.js";
import { readVectors } from "../../../tools/vectors.mjs";

const root = join(dirname(fileURLToPath(import.meta.url)), "../../..");
const vectors = await readVectors(root);
const pack = await loadPack(root);
const ids = pack.classes.flatMap((cls) => cls.rules.map((rule) => rule.id));

test("every rule of the pack has at least one fires sample, and no sample names an unknown rule", () => {
  assert.deepEqual(ids.filter((id) => !(vectors.fires[id]?.length > 0)), [], "rules without a sample in fixtures/vectors/<class>.json");
  assert.deepEqual(Object.keys(vectors.fires).filter((id) => !ids.includes(id)), [], "samples for rules that are not in the pack");
});

test("each rule fires on each of its samples", () => {
  const missed = [];
  for (const [id, samples] of Object.entries(vectors.fires)) {
    for (const [param, value] of samples) {
      if (!scoreClasses(param, value, pack).some((entry) => entry.rules.includes(id))) missed.push(`${id}: ${JSON.stringify(value)}`);
    }
  }
  assert.deepEqual(missed, []);
});

test("realistic attacks are detected with the expected class", () => {
  assert.ok(vectors.detect.length >= 30);
  const wrong = vectors.detect
    .map(([param, value, cls]) => ({ param, value, cls, got: inspect(param, value, pack)?.class ?? null }))
    .filter((item) => item.got !== item.cls);
  assert.deepEqual(wrong, []);
});

test("realistic benign values stay below the threshold", () => {
  assert.ok(vectors.benign.length >= 60);
  const flagged = vectors.benign
    .map(([param, value]) => ({ param, value, got: inspect(param, value, pack) }))
    .filter((item) => item.got !== null);
  assert.deepEqual(flagged, []);
});
