import assert from "node:assert/strict";
import { readFile } from "node:fs/promises";
import { join } from "node:path";
import { spawnSync } from "node:child_process";
import { copyFile, mkdir } from "node:fs/promises";
import test from "node:test";
import { loadPack } from "../src/pack/load.js";
import { buildCase, discard, freshPack, loadCases, relock, root } from "./helpers/badpack.js";

const { cases } = await loadCases();

test("the shared list is not trivially small and every case says what it expects", () => {
  assert.ok(cases.length >= 100);
  const names = new Set();
  for (const item of cases) {
    assert.ok(!names.has(item.name), `duplicate case name: ${item.name}`);
    names.add(item.name);
    assert.ok(["none", "integrity", "all"].includes(item.relock), item.name);
    assert.ok(["reject", "allow", "n/a"].includes(item.schema), item.name);
    assert.ok(item.error === false || item.error === null || typeof item.error === "string", item.name);
  }
});

for (const item of cases) {
  test(`pack: ${item.name}`, async () => {
    const pack = await buildCase(item);
    try {
      if (item.error === false) {
        const loaded = await loadPack(pack.dir);
        assert.ok(loaded.classes.length > 0);
      } else {
        await assert.rejects(loadPack(pack.dir), (error) => {
          assert.ok(error instanceof Error);
          if (typeof item.error === "string") assert.ok(error.message.includes(item.error), `message was: ${error.message}`);
          return true;
        });
      }
    } finally {
      await discard(pack);
    }
  });
}

test("relock() writes the same bytes as tools/integrity.py, for the clean pack and after a class edit", async () => {
  const python = spawnSync("python3", ["-I", "--version"]);
  assert.equal(python.status, 0, "python3 is needed for this check");
  for (const edit of [false, true]) {
    const mine = await freshPack();
    const theirs = await freshPack();
    try {
      if (edit) {
        for (const pack of [mine, theirs]) {
          const file = join(pack.dir, "classes/sqli.json");
          const data = JSON.parse(await readFile(file, "utf8"));
          data.rules[0].weight = data.rules[0].weight === 1 ? 2 : 1;
          const { writeFile } = await import("node:fs/promises");
          await writeFile(file, `${JSON.stringify(data, null, 2)}\n`);
        }
      }
      await relock(mine.dir, "all");
      await mkdir(join(theirs.dir, "tools"));
      await copyFile(join(root, "tools/integrity.py"), join(theirs.dir, "tools/integrity.py"));
      const run = spawnSync("python3", ["-I", join(theirs.dir, "tools/integrity.py")], { encoding: "utf8" });
      assert.equal(run.status, 0, run.stderr);
      for (const file of ["pack.json", "integrity.json"]) {
        assert.equal(await readFile(join(mine.dir, file), "utf8"), await readFile(join(theirs.dir, file), "utf8"), `${file} (edit=${edit})`);
      }
      if (!edit) {
        for (const file of ["pack.json", "integrity.json"]) {
          assert.equal(await readFile(join(mine.dir, file), "utf8"), await readFile(join(root, file), "utf8"), `${file} is what the repository holds`);
        }
      }
    } finally {
      await discard(mine);
      await discard(theirs);
    }
  }
});
