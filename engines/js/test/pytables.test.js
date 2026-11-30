// Runs tools/check_pytables.py --quick: JS and PHP tables and dialect translation against Python, over every
// code point (\w \d \s . $ \b, str.lower() with sigma contexts, html.unescape). Skipped without python3, node
// or php, and when python's Unicode version differs from the one pydata was generated from (exit status 3).
import assert from "node:assert/strict";
import { spawnSync } from "node:child_process";
import { dirname, join } from "node:path";
import test from "node:test";
import { fileURLToPath } from "node:url";

const root = join(dirname(fileURLToPath(import.meta.url)), "../../..");
const python = spawnSync("python3", ["-I", "-c", "import sys; sys.exit(0 if sys.version_info >= (3, 9) else 3)"]);
const php = spawnSync("php", ["-r", "exit(extension_loaded('mbstring') ? 0 : 3);"]);
const skip = python.error || python.status !== 0 ? "python3 >= 3.9 is not available" : php.error || php.status !== 0 ? "php with mbstring is not available" : false;

test("JS and PHP tables and dialect agree with Python on every code point", { skip, timeout: 600000 }, (t) => {
  const run = spawnSync("python3", ["-I", join(root, "tools/check_pytables.py"), "--quick"], { encoding: "utf8", maxBuffer: 64 * 1024 * 1024 });
  if (run.status === 3) {
    t.skip(run.stdout.trim()); // this python has another Unicode version than the generated tables
    return;
  }
  assert.equal(run.status, 0, run.stdout + run.stderr);
  assert.match(run.stdout, /match\/semua titik kode: \d+ pola .* 0 selisih/);
  assert.doesNotMatch(run.stdout, /[1-9]\d* selisih/);
});
