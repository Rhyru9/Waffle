import assert from "node:assert/strict";
import { spawnSync } from "node:child_process";
import { cp, mkdtemp, readFile, rm, writeFile } from "node:fs/promises";
import { tmpdir } from "node:os";
import { dirname, join } from "node:path";
import test from "node:test";
import { fileURLToPath } from "node:url";

// tools/integrity.py writes the locks that both engines check. It must (1) write pack.json and integrity.json with LF
// whatever the OS is (Path.write_text turns "\n" into "\r\n" on Windows), and (2) refuse to lock a file that holds CRLF,
// so a bad checkout can never become the locked value that a good (LF) checkout then fails.
const root = join(dirname(fileURLToPath(import.meta.url)), "../../..");
const probe = spawnSync("python3", ["-I", "-c", "import sys; sys.exit(0 if sys.version_info >= (3, 9) else 3)"]);
const skip = probe.error || probe.status !== 0 ? "python3 >= 3.9 is not available" : false;

async function copyOfTheTools() {
  const dir = await mkdtemp(join(tmpdir(), "wafer-integrity-"));
  const copy = join(dir, "wafer");
  for (const item of ["pack.json", "integrity.json", "classes", "fixtures", "schema", "tools"]) {
    await cp(join(root, item), join(copy, item), { recursive: true });
  }
  return { dir, copy };
}

const run = (copy) => spawnSync("python3", ["-I", join(copy, "tools/integrity.py")], { encoding: "utf8" });

test("tools/integrity.py refuses to lock a class file that holds CRLF", { skip }, async () => {
  const { dir, copy } = await copyOfTheTools();
  try {
    const path = join(copy, "classes/sqli.json");
    await writeFile(path, (await readFile(path, "utf8")).replaceAll("\n", "\r\n"));
    const done = run(copy);
    assert.notEqual(done.status, 0, "a CRLF class file was locked");
    assert.match(done.stderr, /CRLF/);
  } finally {
    await rm(dir, { recursive: true, force: true });
  }
});

test("tools/integrity.py refuses to lock a CRLF fixture, and leaves integrity.json as it was", { skip }, async () => {
  const { dir, copy } = await copyOfTheTools();
  try {
    const before = [await readFile(join(copy, "pack.json")), await readFile(join(copy, "integrity.json"))];
    const path = join(copy, "fixtures/inspect.json");
    await writeFile(path, (await readFile(path, "utf8")).replaceAll("\n", "\r\n"));
    const done = run(copy);
    assert.notEqual(done.status, 0);
    assert.match(done.stderr, /CRLF/);
    assert.deepEqual(await readFile(join(copy, "integrity.json")), before[1], "integrity.json was rewritten before the CRLF file was found");
  } finally {
    await rm(dir, { recursive: true, force: true });
  }
});

test("tools/integrity.py on a clean copy reproduces the committed pack.json and integrity.json byte for byte, with LF only", { skip }, async () => {
  const { dir, copy } = await copyOfTheTools();
  try {
    const done = run(copy);
    assert.equal(done.status, 0, done.stderr);
    for (const file of ["pack.json", "integrity.json"]) {
      const written = await readFile(join(copy, file));
      assert.deepEqual(written, await readFile(join(root, file)), `${file} differs from the committed one`);
      assert.ok(!written.includes(Buffer.from("\r\n")), `${file} has CRLF`);
    }
  } finally {
    await rm(dir, { recursive: true, force: true });
  }
});
