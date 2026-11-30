// The JS engine must label exactly like the Python detector (deteksi_luas_v3.py). fixtures/v3-oracle.json
// holds 4,000 inputs with the answers v3 gave (the winner AND, per class, the score and the rules that fired) (tools/check_v3.py --record): payloads x mutations (percent,
// entities with and without ";", \xNN, Unicode spaces and letters, trailing newlines, CRLF, comments),
// odd parameter names (\x1f, NBSP, BOM, U+180E) and random strings built from the edges of \w \d \s \b,
// plus directed cases so that EVERY rule fires at least meta.coverage.minFires times (a rule the fixture never
// fires is a rule whose weight, view or pattern could drift without any test noticing) and _unwrap nesting depths 1..6.
import assert from "node:assert/strict";
import { readFile } from "node:fs/promises";
import { dirname, join } from "node:path";
import test from "node:test";
import { fileURLToPath } from "node:url";
import { loadPack } from "../src/pack/load.js";
import { classify, inspect, scoreClasses } from "../src/v3/score.js";

const root = join(dirname(fileURLToPath(import.meta.url)), "../../..");

test("the fixture fires every rule of the pack at least minFires times (except the ones it lists as unreachable)", async () => {
  const oracle = JSON.parse(await readFile(join(root, "fixtures/v3-oracle.json"), "utf8"));
  const pack = JSON.parse(await readFile(join(root, "pack.json"), "utf8"));
  const ids = [];
  for (const entry of pack.classes) {
    const body = JSON.parse(await readFile(join(root, entry.file), "utf8"));
    for (const rule of body.rules) ids.push(rule.id);
  }
  const { minFires, unreachable } = oracle.meta.coverage;
  assert.ok(minFires >= 3, "minFires must be at least 3");
  const fired = new Map();
  for (const item of oracle.cases) {
    for (const [, names] of Object.values(item.scores)) for (const id of names) fired.set(id, (fired.get(id) ?? 0) + 1);
  }
  const thin = ids.filter((id) => (fired.get(id) ?? 0) < minFires && !unreachable.includes(id));
  assert.deepEqual(thin, [], "re-record with: python3 -I tools/check_v3.py <folder_v3> --record");
  assert.deepEqual(unreachable.filter((id) => !ids.includes(id)), [], "unreachable lists a rule that is not in the pack");
  assert.ok(unreachable.length <= 5, `${unreachable.length} rules are listed as unreachable: look at them before accepting that`);
});

test("JS engine reproduces every recorded v3 answer", async () => {
  const pack = await loadPack(root);
  const oracle = JSON.parse(await readFile(join(root, "fixtures/v3-oracle.json"), "utf8"));
  assert.ok(oracle.cases.length >= 4000);
  assert.ok(oracle.cases.some((item) => item.param === null), "the fixture must hold classify(value) cases (no parameter)");
  const different = [];
  for (const item of oracle.cases) {
    const got = item.param === null ? classify(item.value, pack) : inspect(item.param, item.value, pack);
    const normalised = got && { class: got.class, score: got.score, families: got.families };
    const scored = Object.fromEntries(
      scoreClasses(item.param, item.value, pack)
        .filter((entry) => entry.score > 0)
        .map((entry) => [entry.class, [entry.score, entry.rules]]),
    );
    if (JSON.stringify(normalised) !== JSON.stringify(item.expect) || JSON.stringify(scored) !== JSON.stringify(item.scores)) {
      different.push({ param: item.param, value: item.value.slice(0, 80), v3: item.expect, js: normalised, v3scores: item.scores, jsscores: scored });
      if (different.length >= 5) break;
    }
  }
  assert.deepEqual(different, []);
});
