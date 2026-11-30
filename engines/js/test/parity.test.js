import assert from "node:assert/strict";
import { spawnSync } from "node:child_process";
import { existsSync } from "node:fs";
import { readFile } from "node:fs/promises";
import { dirname, join, resolve } from "node:path";
import test from "node:test";
import { fileURLToPath } from "node:url";

const root = join(dirname(fileURLToPath(import.meta.url)), "../../..");
// deteksi_luas_v3.py lives in the research folder above this package, which only exists inside the
// monorepo. Point WAFER_V3_DIR at the folder that holds it to run the check from anywhere.
const v3Dir = resolve(process.env.WAFER_V3_DIR || join(root, ".."));
const hasV3 = existsSync(join(v3Dir, "deteksi_luas_v3.py"));
const python = spawnSync("python3", ["-I", "-c", "import sys; sys.exit(0 if sys.version_info >= (3, 9) else 3)"]);
const skip = !hasV3
  ? `deteksi_luas_v3.py not found in ${v3Dir} (set WAFER_V3_DIR); parity with v3 was NOT checked`
  : python.error || python.status !== 0
    ? "python3 >= 3.9 is not available"
    : false;

// The same comparison against fixtures/v3-rules.json, the copy of v3's rules that was recorded from the real detector and is
// locked in integrity.json. It needs no v3, so it runs everywhere (CI included): a changed weight, view or pattern text is
// caught here even in a rule that no recorded oracle case happens to fire. When a rule really must change, change v3 first
// and re-record: python3 -I tools/check_parity.py <folder_v3> --record
const noPython = python.error || python.status !== 0 ? "python3 >= 3.9 is not available" : false;

test("pack matches the recorded copy of v3's rules (fixtures/v3-rules.json): no v3 needed", { skip: noPython }, () => {
  const run = spawnSync("python3", ["-I", join(root, "tools/check_parity.py"), "--manifest"], { encoding: "utf8" });
  assert.equal(run.status, 0, run.stdout + run.stderr);
});

test("pack matches detector v3: classes, order, ids, family, weight, view, threshold, redirectKey, pattern text", { skip }, () => {
  const run = spawnSync("python3", ["-I", join(root, "tools/check_parity.py"), v3Dir], { encoding: "utf8" });
  assert.equal(run.status, 0, run.stdout + run.stderr);
});

test("cmdi lookaround patterns compile in this node", async () => {
  const ids = ["cmdi.chain", "cmdi.chain2", "cmdi.path_bin", "cmdi.sleep", "cmdi.subst"];
  const pack = JSON.parse(await readFile(join(root, "pack.json"), "utf8"));
  const found = [];
  for (const entry of pack.classes) {
    const body = JSON.parse(await readFile(join(root, entry.file), "utf8"));
    for (const rule of body.rules) {
      if (!ids.includes(rule.id)) continue;
      found.push(rule.id);
      assert.doesNotThrow(() => new RegExp(rule.pattern, "u"), rule.id);
    }
  }
  assert.deepEqual(found.sort(), ids.sort());
});
