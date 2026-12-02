// fixtures/regression.json: the answers (winner, and per class the score and the rules that fired) for a frozen corpus
// of 4,000+ inputs (payloads x mutations: entities with and without ";", \xNN, Unicode spaces and letters, trailing
// newlines, CRLF, comments, odd parameter names) plus the samples of fixtures/vectors/<class>.json, recorded from the JS
// engine by tools/record-regression.mjs. The JS engine reproducing it means no rule changed by accident; the PHP twin
// (engines/php/test/regression.php) reproducing it means both engines give identical answers. Every rule must fire at
// least meta.coverage.minFires times, so no rule's weight, view or pattern can drift unnoticed.
import assert from "node:assert/strict";
import { readFile } from "node:fs/promises";
import { dirname, join } from "node:path";
import test from "node:test";
import { fileURLToPath } from "node:url";
import { loadPack } from "../src/pack/load.js";
import { classify, inspect, scoreClasses } from "../src/v3/score.js";

const root = join(dirname(fileURLToPath(import.meta.url)), "../../..");
const fixture = JSON.parse(await readFile(join(root, "fixtures/regression.json"), "utf8"));

test("the fixture fires every rule of the pack at least minFires times", async () => {
  const pack = JSON.parse(await readFile(join(root, "pack.json"), "utf8"));
  const ids = [];
  for (const entry of pack.classes) {
    const body = JSON.parse(await readFile(join(root, entry.file), "utf8"));
    for (const rule of body.rules) ids.push(rule.id);
  }
  const { minFires, unreachable } = fixture.meta.coverage;
  assert.ok(minFires >= 3, "minFires must be at least 3");
  const fired = new Map();
  for (const item of fixture.cases) {
    for (const [, names] of Object.values(item.scores)) for (const id of names) fired.set(id, (fired.get(id) ?? 0) + 1);
  }
  const thin = ids.filter((id) => (fired.get(id) ?? 0) < minFires && !unreachable.includes(id));
  assert.deepEqual(thin, [], "add samples to fixtures/vectors/<class>.json, then: node tools/record-regression.mjs");
  assert.deepEqual(unreachable.filter((id) => !ids.includes(id)), [], "unreachable lists a rule that is not in the pack");
  assert.ok(unreachable.length <= 5, `${unreachable.length} rules are listed as unreachable: look at them before accepting that`);
});

test("JS engine reproduces every recorded answer", async () => {
  const pack = await loadPack(root);
  assert.ok(fixture.cases.length >= 4000);
  assert.ok(fixture.cases.some((item) => item.param === null), "the fixture must hold classify(value) cases (no parameter)");
  const different = [];
  for (const item of fixture.cases) {
    const got = item.param === null ? classify(item.value, pack) : inspect(item.param, item.value, pack);
    const normalised = got && { class: got.class, score: got.score, families: got.families };
    const scored = Object.fromEntries(
      scoreClasses(item.param, item.value, pack)
        .filter((entry) => entry.score > 0)
        .map((entry) => [entry.class, [entry.score, entry.rules]]),
    );
    if (JSON.stringify(normalised) !== JSON.stringify(item.expect) || JSON.stringify(scored) !== JSON.stringify(item.scores)) {
      different.push({ param: item.param, value: item.value.slice(0, 80), recorded: item.expect, js: normalised, recordedScores: item.scores, jsScores: scored });
      if (different.length >= 5) break;
    }
  }
  assert.deepEqual(different, [], "a rule changed: if on purpose, run node tools/record-regression.mjs, review its diff, then node tools/integrity.mjs");
});
