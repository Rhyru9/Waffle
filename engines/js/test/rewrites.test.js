// tools/rewrites.py: the packed patterns must be exactly the registered linear replacements, and
// every replacement must be equivalent to the v3 pattern it replaces (tools/check_rewrites.py).
// Skipped when python3 is not installed.
import assert from "node:assert/strict";
import { spawnSync } from "node:child_process";
import { readFile } from "node:fs/promises";
import { dirname, join } from "node:path";
import test from "node:test";
import { fileURLToPath } from "node:url";

const root = join(dirname(fileURLToPath(import.meta.url)), "../../..");
const python = spawnSync("python3", ["-I", "-c", "import sys; sys.exit(0 if sys.version_info >= (3, 9) else 3)"]);
const skip = python.error || python.status !== 0 ? "python3 >= 3.9 is not available" : false;

test("every registered rewrite is what the pack contains", { skip }, async () => {
  const dump = spawnSync("python3", ["-I", join(root, "tools/rewrites.py")], { encoding: "utf8" });
  assert.equal(dump.status, 0, dump.stderr);
  const table = JSON.parse(dump.stdout);
  const pack = JSON.parse(await readFile(join(root, "pack.json"), "utf8"));
  const patterns = new Map();
  for (const entry of pack.classes) {
    const body = JSON.parse(await readFile(join(root, entry.file), "utf8"));
    for (const rule of body.rules) patterns.set(rule.id, rule.pattern);
  }
  assert.ok(Object.keys(table).length >= 9);
  for (const [id, [source, replacement]] of Object.entries(table)) {
    assert.equal(patterns.get(id), replacement, `${id}: the pack does not contain the registered replacement`);
    assert.notEqual(source, replacement, id);
    assert.doesNotThrow(() => new RegExp(source, "u"), `${id}: source`);
    assert.doesNotThrow(() => new RegExp(replacement, "u"), `${id}: replacement`);
  }
});

test("each replacement is equivalent to its v3 pattern (check_rewrites.py --quick)", { skip, timeout: 120000 }, () => {
  const run = spawnSync("python3", ["-I", join(root, "tools/check_rewrites.py"), "--quick"], { encoding: "utf8" });
  assert.equal(run.status, 0, run.stdout + run.stderr);
  assert.match(run.stdout, /fuzz\.overflow: .* ok/);
  assert.doesNotMatch(run.stdout, /GAGAL|BEDA/);
});
