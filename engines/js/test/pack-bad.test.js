import assert from "node:assert/strict";
import { readFile } from "node:fs/promises";
import { join } from "node:path";
import { writeFile } from "node:fs/promises";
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

test("relock() writes the same bytes as tools/integrity.mjs, for the clean pack and after a class edit", async () => {
  const { compute } = await import("../../../tools/integrity.mjs");
  for (const edit of [false, true]) {
    const mine = await freshPack();
    try {
      if (edit) {
        const file = join(mine.dir, "classes/sqli.json");
        const data = JSON.parse(await readFile(file, "utf8"));
        data.rules[0].weight = data.rules[0].weight === 1 ? 2 : 1;
        await writeFile(file, `${JSON.stringify(data, null, 2)}\n`);
      }
      const theirs = await compute(mine.dir);
      await relock(mine.dir, "all");
      assert.equal(await readFile(join(mine.dir, "pack.json"), "utf8"), theirs.pack, `pack.json (edit=${edit})`);
      assert.equal(await readFile(join(mine.dir, "integrity.json"), "utf8"), theirs.integrity, `integrity.json (edit=${edit})`);
      if (!edit) {
        for (const file of ["pack.json", "integrity.json"]) {
          assert.equal(await readFile(join(mine.dir, file), "utf8"), await readFile(join(root, file), "utf8"), `${file} is what the repository holds`);
        }
      }
    } finally {
      await discard(mine);
    }
  }
});
