// Shape rules for pack.json and for a class file: the contract schema/rule-pack.schema.json and
// schema/class-file.schema.json describe, enforced in code (the loader never trusts a pack, even a hashed one).
// Compiling the patterns is pack/load.js. The PHP engine (Pack/Validator.php) enforces the same rules with the
// same messages.
// Proven by: test/pack-validate.test.js, the shared list fixtures/bad-packs.json (run by both engines:
// test/pack-bad.test.js and engines/php/test/badpacks.php) and tools/check_schema.py (schema vs engines).
export const VIEWS = new Set(["r", "n", "h", "j", "k", "g", "s", "x"]);
export const RULE_KEYS = ["family", "id", "pattern", "view", "weight"];
// Optional: "key", a pattern the stripped norm(parameter name) must match for the rule to run (null key = rule skipped).
export const RULE_KEYS_KEYED = ["family", "id", "key", "pattern", "view", "weight"];
export const PACK_KEYS = ["classes", "deferred", "engineApi", "maxPatternLength", "name", "redirectKey", "status", "threshold", "version"];

const VERSION = /^\d+\.\d+\.\d+$/;
const CLASS_ID = /^[a-z][a-z0-9]*$/;
const CLASS_FILE = /^classes\/[a-z][a-z0-9]*\.json$/;
const SHA256 = /^[0-9a-f]{64}$/;
const RULE_ID = /^[a-z][a-z0-9]*\.[a-z0-9_]+$/;
const FAMILY = /^[a-z][a-z0-9_]*$/;

const isObject = (value) => value !== null && typeof value === "object" && !Array.isArray(value);
const sameKeys = (value, expected) => Object.keys(value).sort().join(",") === expected.join(",");
const inRange = (value, low, high) => Number.isInteger(value) && value >= low && value <= high;

export function assertPack(pack) {
  if (!isObject(pack) || !sameKeys(pack, PACK_KEYS)) throw new Error("kunci pack.json ditolak");
  if (typeof pack.version !== "string" || !VERSION.test(pack.version)) throw new Error("versi ditolak");
  if (pack.name !== "waffle-rules") throw new Error("nama paket ditolak");
  if (pack.engineApi !== 1) throw new Error("engineApi tidak didukung");
  if (!["example", "research", "stable"].includes(pack.status)) throw new Error("status ditolak");
  if (!inRange(pack.threshold, 1, 4)) throw new Error("ambang ditolak");
  if (!inRange(pack.maxPatternLength, 20, 2000)) throw new Error("maxPatternLength ditolak");
  if (typeof pack.redirectKey !== "string" || pack.redirectKey === "" || pack.redirectKey.length > pack.maxPatternLength) {
    throw new Error("redirectKey ditolak");
  }
  if (!Array.isArray(pack.classes) || pack.classes.length === 0) throw new Error("daftar kelas kosong");
  if (!Array.isArray(pack.deferred)) throw new Error("deferred ditolak");
  for (const item of pack.deferred) {
    if (!isObject(item) || !sameKeys(item, ["id", "reason"]) || typeof item.id !== "string" || item.id === "") {
      throw new Error("deferred ditolak");
    }
    if (typeof item.reason !== "string" || item.reason === "") throw new Error("alasan deferred kosong");
  }
  for (const entry of pack.classes) {
    if (
      !isObject(entry) ||
      !sameKeys(entry, ["file", "id", "sha256"]) ||
      !CLASS_ID.test(entry.id ?? "") ||
      !CLASS_FILE.test(entry.file ?? "") ||
      !SHA256.test(entry.sha256 ?? "")
    ) {
      throw new Error("entri kelas ditolak");
    }
  }
}

// Returns the rules of a class file after checking their shape (patterns are not compiled here).
export function validateClass(id, body, maxPatternLength) {
  if (!isObject(body) || body.class !== id) throw new Error(`kelas di berkas bukan ${id}`);
  if (!sameKeys(body, ["class", "rules"])) throw new Error(`kunci kelas ditolak: ${id}`);
  if (!Array.isArray(body.rules) || body.rules.length === 0) throw new Error(`kelas kosong: ${id}`);
  const ids = new Set();
  return body.rules.map((rule) => {
    if (!isObject(rule) || !(sameKeys(rule, RULE_KEYS) || sameKeys(rule, RULE_KEYS_KEYED))) throw new Error(`kunci aturan ditolak: ${id}`);
    if (typeof rule.id !== "string" || !RULE_ID.test(rule.id) || !rule.id.startsWith(`${id}.`)) {
      throw new Error(`id aturan ditolak: ${String(rule.id)}`);
    }
    if (ids.has(rule.id)) throw new Error(`id ganda: ${rule.id}`);
    ids.add(rule.id);
    if (typeof rule.family !== "string" || !FAMILY.test(rule.family)) throw new Error(`family ditolak: ${rule.id}`);
    if (!inRange(rule.weight, 1, 4)) throw new Error(`bobot ditolak: ${rule.id}`);
    if (!VIEWS.has(rule.view)) throw new Error(`view ditolak: ${rule.id}`);
    if (typeof rule.pattern !== "string" || rule.pattern.length === 0 || rule.pattern.length > maxPatternLength) {
      throw new Error(`pola ditolak: ${rule.id}`);
    }
    if ("key" in rule && (typeof rule.key !== "string" || rule.key.length === 0 || rule.key.length > maxPatternLength)) {
      throw new Error(`key ditolak: ${rule.id}`);
    }
    return rule;
  });
}
