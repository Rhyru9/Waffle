import assert from "node:assert/strict";
import { readFile } from "node:fs/promises";
import { join } from "node:path";
import test from "node:test";
import { REQUIRED_LOCKED, safeFile, sha256, verifyIntegrity } from "../src/pack/integrity.js";
import { loadPack } from "../src/pack/load.js";
import { root } from "./helpers/badpack.js";

test("the real pack loads: 21 classes, every rule compiled, the redirect gate compiled", async () => {
  const manifest = JSON.parse(await readFile(join(root, "pack.json"), "utf8"));
  const pack = await loadPack(root);
  assert.equal(pack.version, manifest.version);
  assert.equal(pack.threshold, 3);
  assert.equal(pack.classes.length, 21);
  let rules = 0;
  for (const cls of pack.classes) {
    assert.ok(cls.rules.length > 0, cls.id);
    for (const rule of cls.rules) {
      assert.equal(typeof rule.rx.test, "function", rule.id);
      assert.ok(rule.id.startsWith(`${cls.id}.`), rule.id);
      rules += 1;
    }
  }
  let listed = 0;
  for (const entry of manifest.classes) {
    listed += JSON.parse(await readFile(join(root, entry.file), "utf8")).rules.length;
  }
  assert.equal(rules, listed);
  assert.ok(rules >= 159, "rules were removed: the pack never shrinks without a decision");
  assert.ok(pack.redirectKey.test("next"));
  assert.ok(!pack.redirectKey.test("q"));
});

test("verifyIntegrity returns the very bytes it hashed", async () => {
  const bytes = await verifyIntegrity(root);
  const integrity = JSON.parse(await readFile(join(root, "integrity.json"), "utf8"));
  assert.equal(sha256(bytes), integrity.pack);
  assert.deepEqual(JSON.parse(bytes.toString("utf8")), JSON.parse(await readFile(join(root, "pack.json"), "utf8")));
});

test("integrity.json of the repository locks the runtime files the engines require", async () => {
  const integrity = JSON.parse(await readFile(join(root, "integrity.json"), "utf8"));
  for (const rel of REQUIRED_LOCKED) assert.ok(Object.hasOwn(integrity.files, rel), rel);
  assert.ok(Object.hasOwn(integrity.files, "schema/class-file.schema.json"));
  assert.ok(!Object.hasOwn(integrity.files, "fixtures/regression.json"), "the test corpus must not be in the runtime manifest");
});

test("integrity.test.json locks the test corpus and the same pack.json", async () => {
  const runtime = JSON.parse(await readFile(join(root, "integrity.json"), "utf8"));
  const test = JSON.parse(await readFile(join(root, "integrity.test.json"), "utf8"));
  assert.equal(test.pack, runtime.pack, "both manifests must lock the same pack.json");
  for (const rel of ["fixtures/regression.json", "fixtures/vectors/common.json", "fixtures/vectors/sqli.json", "fixtures/catalog/openapi3.json"]) {
    assert.ok(Object.hasOwn(test.files, rel), rel);
  }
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

test("safeFile: inside the pack is fine, anything that leaves it or names a URL is refused", () => {
  assert.equal(safeFile(root, "classes/sqli.json"), join(root, "classes/sqli.json"));
  assert.equal(safeFile(root, "a/./b.json"), join(root, "a/b.json"));
  for (const bad of ["../contoh.py", "classes/../../x", "/etc/passwd", "a\\b", "https://example.test/sqli.json", "file://x", undefined, 5, null]) {
    assert.throws(() => safeFile(root, bad), /path ditolak/, String(bad));
  }
});

test("loadPack needs a root", async () => {
  await assert.rejects(loadPack(""), /root paket wajib/);
  await assert.rejects(loadPack(undefined), /root paket wajib/);
});
