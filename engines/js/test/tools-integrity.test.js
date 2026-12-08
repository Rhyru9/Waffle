import assert from "node:assert/strict";
import { spawnSync } from "node:child_process";
import { cp, mkdtemp, readFile, rm, writeFile } from "node:fs/promises";
import { tmpdir } from "node:os";
import { dirname, join } from "node:path";
import test from "node:test";
import { fileURLToPath } from "node:url";

// tools/integrity.mjs writes the locks that both engines check. It must (1) write pack.json and the two manifests with LF
// whatever the OS is, (2) refuse to lock a file that holds CRLF, so a bad checkout can never become the locked value that
// a good (LF) checkout then fails, and (3) leave all three files untouched when it refuses.
const root = join(dirname(fileURLToPath(import.meta.url)), "../../..");
const OUTPUTS = ["pack.json", "integrity.json", "integrity.test.json"];

async function copyOfTheTools() {
  const dir = await mkdtemp(join(tmpdir(), "waffle-integrity-"));
  const copy = join(dir, "waffle");
  for (const item of ["pack.json", "integrity.json", "integrity.test.json", "classes", "fixtures", "schema", "tools"]) {
    await cp(join(root, item), join(copy, item), { recursive: true });
  }
  return { dir, copy };
}

const run = (copy, ...args) => spawnSync(process.execPath, [join(copy, "tools/integrity.mjs"), ...args], { encoding: "utf8" });

test("tools/integrity.mjs refuses to lock a class file that holds CRLF", async () => {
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

test("tools/integrity.mjs refuses to lock a CRLF runtime fixture, and leaves all three files as they were", async () => {
  const { dir, copy } = await copyOfTheTools();
  try {
    const before = await Promise.all(OUTPUTS.map((file) => readFile(join(copy, file))));
    const path = join(copy, "fixtures/inspect.json");
    await writeFile(path, (await readFile(path, "utf8")).replaceAll("\n", "\r\n"));
    const done = run(copy);
    assert.notEqual(done.status, 0);
    assert.match(done.stderr, /CRLF/);
    for (const [index, file] of OUTPUTS.entries()) {
      assert.deepEqual(await readFile(join(copy, file)), before[index], `${file} was rewritten before the CRLF file was found`);
    }
  } finally {
    await rm(dir, { recursive: true, force: true });
  }
});

test("tools/integrity.mjs refuses to lock a CRLF test fixture, and leaves all three files as they were", async () => {
  const { dir, copy } = await copyOfTheTools();
  try {
    const before = await Promise.all(OUTPUTS.map((file) => readFile(join(copy, file))));
    const path = join(copy, "fixtures/vectors/sqli.json");
    await writeFile(path, (await readFile(path, "utf8")).replaceAll("\n", "\r\n"));
    const done = run(copy);
    assert.notEqual(done.status, 0);
    assert.match(done.stderr, /CRLF/);
    for (const [index, file] of OUTPUTS.entries()) {
      assert.deepEqual(await readFile(join(copy, file)), before[index], `${file} was rewritten before the CRLF file was found`);
    }
  } finally {
    await rm(dir, { recursive: true, force: true });
  }
});

test("tools/integrity.mjs on a clean copy reproduces the committed pack.json and both manifests byte for byte, with LF only", async () => {
  const { dir, copy } = await copyOfTheTools();
  try {
    assert.equal(run(copy, "--check").status, 0, "the committed locks are stale: run node tools/integrity.mjs");
    const done = run(copy);
    assert.equal(done.status, 0, done.stderr);
    for (const file of OUTPUTS) {
      const written = await readFile(join(copy, file));
      assert.deepEqual(written, await readFile(join(root, file)), `${file} differs from the committed one`);
      assert.ok(!written.includes(Buffer.from("\r\n")), `${file} has CRLF`);
    }
  } finally {
    await rm(dir, { recursive: true, force: true });
  }
});

test("tools/integrity.mjs --check fails on a class edit that was not relocked", async () => {
  const { dir, copy } = await copyOfTheTools();
  try {
    const path = join(copy, "classes/xss.json");
    const data = JSON.parse(await readFile(path, "utf8"));
    data.rules[0].weight = data.rules[0].weight === 1 ? 2 : 1;
    await writeFile(path, `${JSON.stringify(data, null, 2)}\n`);
    const done = run(copy, "--check");
    assert.equal(done.status, 1);
    assert.match(done.stderr, /pack\.json/);
  } finally {
    await rm(dir, { recursive: true, force: true });
  }
});
