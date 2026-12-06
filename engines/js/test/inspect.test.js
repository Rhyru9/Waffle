import assert from "node:assert/strict";
import { readFile } from "node:fs/promises";
import { dirname, join } from "node:path";
import test from "node:test";
import { fileURLToPath } from "node:url";
import { inspect } from "../src/v3/score.js";
import { cp, mkdtemp, readFile as read, writeFile } from "node:fs/promises";
import { tmpdir } from "node:os";
import { loadPack, safeFile } from "../src/pack/load.js";

const root = join(dirname(fileURLToPath(import.meta.url)), "../../..");

test("pack loads and matches the fixture", async () => {
  const pack = await loadPack(root);
  const fixture = JSON.parse(await readFile(join(root, "fixtures/inspect.json"), "utf8"));
  for (const item of fixture.cases) {
    const got = inspect(item.param, item.value, pack);
    assert.equal(got?.class ?? null, item.expect, item.name);
  }
});

test("pack.json cannot change under a valid class hash", async () => {
  const dir = await mkdtemp(join(tmpdir(), "waffle-"));
  await cp(root, dir, { recursive: true, filter: (src) => !src.includes("node_modules") });
  const pack = JSON.parse(await read(join(dir, "pack.json"), "utf8"));
  pack.threshold = 1;
  await writeFile(join(dir, "pack.json"), JSON.stringify(pack));
  await assert.rejects(loadPack(dir), /tidak cocok dengan integrity/);
});

test("a path outside the pack is rejected", () => {
  assert.throws(() => safeFile(root, "../contoh.py"), /path ditolak/);
  assert.throws(() => safeFile(root, "https://example.test/sqli.json"), /path ditolak/);
});
