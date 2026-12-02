// loadPack(root): integrity.json -> pack.json -> every class file (hash from pack.json) -> compiled rules.
// The result is what the engine needs: { version, threshold, redirectKey, classes: [{ id, rules: [{ ..., rx }] }] }
// where rx.test(text) has Python `re` semantics (py/dialect.js).
// Proven by: test/pack-load.test.js, test/pack-bad.test.js, test/rule-vectors.test.js (every rule fires on its samples).
import { compilePy } from "../py/dialect.js";
import { crlfHint, readInside, sha256, verifyIntegrity } from "./integrity.js";
import { assertPack, validateClass } from "./validate.js";

export { assertIntegrity, REQUIRED_LOCKED, safeFile } from "./integrity.js";
export { assertPack } from "./validate.js";

export async function loadPack(root) {
  if (!root) throw new Error("root paket wajib");
  const pack = JSON.parse((await verifyIntegrity(root)).toString("utf8"));
  assertPack(pack);
  const classes = [];
  const seen = new Set();
  for (const entry of pack.classes) {
    if (seen.has(entry.id)) throw new Error(`kelas ganda: ${entry.id}`);
    seen.add(entry.id);
    const bytes = await readInside(root, entry.file);
    if (sha256(bytes) !== entry.sha256) throw new Error(`hash tidak cocok: ${entry.file}${crlfHint(bytes, entry.sha256)}`);
    const rules = validateClass(entry.id, JSON.parse(bytes.toString("utf8")), pack.maxPatternLength);
    classes.push({
      id: entry.id,
      rules: rules.map((rule) => ({ ...rule, rx: compilePy(rule.pattern), keyRx: "key" in rule ? compilePy(rule.key) : null })),
    });
  }
  return {
    version: pack.version,
    threshold: pack.threshold,
    redirectKey: compilePy(pack.redirectKey),
    classes,
  };
}
