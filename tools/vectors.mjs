// Rule vectors, one file per class: fixtures/vectors/<class>.json = { class, fires: {ruleId: [[param, value], ...]},
// detect: [[param, value, class], ...], benign: [[param, value], ...] }, plus fixtures/vectors/common.json = { benign }.
// The file list comes from the class order in pack.json (never a glob), so a class without a vector file fails loudly.
// Merged view (what the tests use): { fires, detect, benign, files }.
// Proven by: engines/js/test/rule-vectors.test.js (its PHP twin engines/php/test/vectors.php reads the same files).
import { readFile } from "node:fs/promises";
import { join } from "node:path";

export const COMMON = "fixtures/vectors/common.json";
export const vectorFile = (classId) => `fixtures/vectors/${classId}.json`;

export async function vectorFiles(root) {
  const pack = JSON.parse(await readFile(join(root, "pack.json"), "utf8"));
  return [COMMON, ...pack.classes.map((entry) => vectorFile(entry.id))];
}

export async function readVectors(root) {
  const files = await vectorFiles(root);
  const merged = { fires: {}, detect: [], benign: [], files };
  for (const rel of files) {
    const body = JSON.parse(await readFile(join(root, rel), "utf8"));
    if (rel !== COMMON) {
      const id = rel.slice("fixtures/vectors/".length, -".json".length);
      if (body.class !== id) throw new Error(`${rel}: class harus ${id}`);
      for (const [ruleId, samples] of Object.entries(body.fires ?? {})) {
        if (!ruleId.startsWith(`${id}.`)) throw new Error(`${rel}: sampel untuk aturan kelas lain: ${ruleId}`);
        merged.fires[ruleId] = samples;
      }
      for (const item of body.detect ?? []) {
        if (item[2] !== id) throw new Error(`${rel}: detect untuk kelas lain: ${JSON.stringify(item)}`);
        merged.detect.push(item);
      }
    }
    merged.benign.push(...(body.benign ?? []));
  }
  return merged;
}
