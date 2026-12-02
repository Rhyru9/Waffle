#!/usr/bin/env node
// Re-record fixtures/regression.json: the answers of the JS engine on a frozen input corpus.
//
//   node tools/record-regression.mjs            rewrite the fixture, print what changed
//   node tools/record-regression.mjs --check    exit 1 if the pack no longer gives the recorded answers
//
// The corpus: the 4,275 inputs of the former v3 oracle (payloads x mutations: entities, \xNN, Unicode spaces and
// letters, trailing newlines, CRLF, odd parameter names; recorded from deteksi_luas_v3.py until the v3 lock was
// released), plus every `fires` sample of fixtures/vectors/<class>.json and light mutations of them, until each rule of
// the pack fires at least MIN_FIRES times. Inputs are never removed, so an old input that changes answer shows up as a
// diff to review. After a deliberate rule change: run this, read the printed diff, run node tools/integrity.mjs.
// Both engines must then reproduce the file: engines/js/test/regression.test.js, engines/php/test/regression.php.
import { realpathSync } from "node:fs";
import { readFile, writeFile } from "node:fs/promises";
import { dirname, join } from "node:path";
import { fileURLToPath } from "node:url";
import { loadPack } from "../engines/js/src/pack/load.js";
import { classify, inspect, scoreClasses } from "../engines/js/src/v3/score.js";
import { readVectors } from "./vectors.mjs";

const MIN_FIRES = 3;
const root = join(dirname(fileURLToPath(import.meta.url)), "..");
const file = join(root, "fixtures/regression.json");

export function answer(pack, param, value) {
  const got = param === null ? classify(value, pack) : inspect(param, value, pack);
  const expect = got && { class: got.class, score: got.score, families: got.families };
  const scores = Object.fromEntries(
    scoreClasses(param, value, pack)
      .filter((entry) => entry.score > 0)
      .map((entry) => [entry.class, [entry.score, entry.rules]]),
  );
  return { expect, scores };
}

const MUTATIONS = [
  (v) => v.toUpperCase(),
  (v) => `x ${v}`,
  (v) => `${v} `,
  (v) => encodeURIComponent(v),
  (v) => `/*a*/${v}`,
  (v) => v.replaceAll(" ", "+"),
];

async function record() {
  const pack = await loadPack(root);
  const old = JSON.parse(await readFile(file, "utf8"));
  const vectors = await readVectors(root);
  const seen = new Set();
  const inputs = [];
  const add = (param, value, origin) => {
    const key = JSON.stringify([param, value]);
    if (seen.has(key)) return false;
    seen.add(key);
    inputs.push({ param, value, origin });
    return true;
  };
  for (const item of old.cases) if (item.origin !== "vector") add(item.param, item.value, item.origin ?? "corpus");

  const ids = pack.classes.flatMap((cls) => cls.rules.map((rule) => rule.id));
  const fires = new Map(ids.map((id) => [id, 0]));
  const count = (param, value) => {
    for (const entry of scoreClasses(param, value, pack)) for (const id of entry.rules) fires.set(id, (fires.get(id) ?? 0) + 1);
  };
  for (const item of inputs) count(item.param, item.value);
  for (const [id, samples] of Object.entries(vectors.fires)) {
    for (const [param, value] of samples) if (add(param, value, "vector")) count(param, value);
    for (const mutate of MUTATIONS) {
      if ((fires.get(id) ?? 0) >= MIN_FIRES) break;
      for (const [param, value] of samples) {
        const next = mutate(value);
        if (scoreClasses(param, next, pack).some((entry) => entry.rules.includes(id)) && add(param, next, "vector")) count(param, next);
      }
    }
  }
  const thin = ids.filter((id) => (fires.get(id) ?? 0) < MIN_FIRES);

  const before = new Map(old.cases.map((item) => [JSON.stringify([item.param, item.value]), item]));
  const cases = [];
  let changed = 0;
  for (const item of inputs) {
    const { expect, scores } = answer(pack, item.param, item.value);
    const next = { param: item.param, value: item.value, origin: item.origin, expect, scores };
    const prev = before.get(JSON.stringify([item.param, item.value]));
    if (prev && (JSON.stringify(prev.expect) !== JSON.stringify(expect) || JSON.stringify(prev.scores) !== JSON.stringify(scores))) {
      changed += 1;
      if (changed <= 40) {
        console.log(`berubah: ${JSON.stringify(item.param)}=${JSON.stringify(item.value.slice(0, 70))}`);
        console.log(`   lama ${JSON.stringify(prev.expect)} ${JSON.stringify(prev.scores)}`);
        console.log(`   baru ${JSON.stringify(expect)} ${JSON.stringify(scores)}`);
      }
    }
    cases.push(next);
  }
  return { pack, cases, thin, changed, added: cases.filter((c) => !before.has(JSON.stringify([c.param, c.value]))).length };
}

function serialise(pack, cases) {
  const meta = {
    note: "Jawaban mesin JS (inspect/classify dan scoreClasses per kelas) pada korpus beku. Direkam oleh `node tools/record-regression.mjs`; jangan diubah dengan tangan. Kedua mesin wajib menghasilkan jawaban yang sama persis.",
    pack: pack.version,
    coverage: { minFires: MIN_FIRES, unreachable: [] },
    origins: Object.fromEntries(["corpus", "vector"].map((o) => [o, cases.filter((c) => (c.origin ?? "corpus") === o).length])),
  };
  return `{"meta":${JSON.stringify(meta)},"cases":[\n${cases.map((c) => JSON.stringify(c)).join(",\n")}\n]}\n`;
}

if (process.argv[1] && realpathSync(fileURLToPath(import.meta.url)) === realpathSync(process.argv[1])) {
  const { pack, cases, thin, changed, added } = await record();
  if (thin.length) {
    console.error(`aturan yang menyala < ${MIN_FIRES} kali: ${thin.join(", ")}; tambahkan sampel di fixtures/vectors/<kelas>.json`);
    process.exit(1);
  }
  const text = serialise(pack, cases);
  if (process.argv.includes("--check")) {
    const current = await readFile(file, "utf8");
    if (current !== text) {
      console.error(`fixtures/regression.json basi (${changed} jawaban berubah, ${added} masukan baru); jalankan: node tools/record-regression.mjs`);
      process.exit(1);
    }
    console.log(`fixtures/regression.json mutakhir (${cases.length} kasus)`);
  } else {
    await writeFile(file, text);
    console.log(`${cases.length} kasus direkam: ${changed} jawaban berubah, ${added} masukan baru. Lalu: node tools/integrity.mjs`);
  }
}
