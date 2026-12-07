#!/usr/bin/env node
// Recompute the locks both engines check: the sha256 of every class file inside pack.json, then two manifests:
//   integrity.json       runtime files only; shipped to users and verified by both engines.
//   integrity.test.json  test corpus only; kept in the repository and verified by CI.
//
//   node tools/integrity.mjs          rewrite pack.json, integrity.json, integrity.test.json
//   node tools/integrity.mjs --check  exit 1 if any of the three is not current (CI)
//
// Rules: (1) a file holding CRLF is refused, never locked — a Windows checkout with core.autocrlf=true must not become
// the locked value that an LF checkout then fails (.gitattributes asks for LF); (2) the files are always written
// with LF; (3) nothing is written until every file has been read and hashed, so a refusal leaves all files as they were.
// Output format is JSON with 2-space indent and non-ASCII escaped as \uXXXX (byte-identical to the former integrity.py).
// Proven by: engines/js/test/tools-integrity.test.js.
import { createHash } from "node:crypto";
import { realpathSync } from "node:fs";
import { readFile, writeFile } from "node:fs/promises";
import { dirname, join } from "node:path";
import { fileURLToPath } from "node:url";
import { vectorFiles } from "./vectors.mjs";

// Shipped in the Composer dist and verified by both engines at runtime.
export const RUNTIME_LOCKED = [
  "fixtures/inspect.json",
  "schema/rule-pack.schema.json",
  "schema/class-file.schema.json",
];

// Kept in the repository, excluded from the dist, verified by `--check` in CI.
export const TEST_LOCKED = [
  "fixtures/regression.json",
  "fixtures/catalog/openapi3.json",
  "fixtures/catalog/swagger2.json",
  "fixtures/catalog/sample.har.json",
  "fixtures/catalog/paramlog.json",
];

function sha(rel, bytes) {
  if (bytes.includes(Buffer.from("\r\n"))) {
    throw new Error(`${rel}: akhir baris CRLF; kunci hanya berkas dengan LF (lihat .gitattributes, core.autocrlf)`);
  }
  return createHash("sha256").update(bytes).digest("hex");
}

const asciiJson = (value) =>
  `${JSON.stringify(value, null, 2).replace(/[\u0080-￿]/g, (ch) => `\\u${ch.charCodeAt(0).toString(16).padStart(4, "0")}`)}\n`;

async function hashAll(root, rels) {
  const files = {};
  for (const rel of rels) files[rel] = sha(rel, await readFile(join(root, rel)));
  return files;
}

/** @returns {Promise<{pack: string, integrity: string, test: string}>} the text all three files must hold */
export async function compute(root) {
  const pack = JSON.parse(await readFile(join(root, "pack.json"), "utf8"));
  for (const entry of pack.classes) entry.sha256 = sha(entry.file, await readFile(join(root, entry.file)));
  const packText = asciiJson(pack);
  const packSha = sha("pack.json", Buffer.from(packText));
  const runtime = { algorithm: "sha256", pack: packSha, files: await hashAll(root, RUNTIME_LOCKED) };
  // Vector files (fixtures/vectors/common.json + one per class, in pack order) are locked too; the list follows pack.json.
  const tests = {
    algorithm: "sha256",
    pack: packSha,
    files: await hashAll(root, [...TEST_LOCKED, ...(await vectorFiles(root))]),
  };
  return { pack: packText, integrity: asciiJson(runtime), test: asciiJson(tests) };
}

export async function refresh(root) {
  const next = await compute(root);
  await writeFile(join(root, "pack.json"), next.pack);
  await writeFile(join(root, "integrity.json"), next.integrity);
  await writeFile(join(root, "integrity.test.json"), next.test);
}

if (process.argv[1] && realpathSync(fileURLToPath(import.meta.url)) === realpathSync(process.argv[1])) {
  const root = join(dirname(fileURLToPath(import.meta.url)), "..");
  try {
    if (process.argv.includes("--check")) {
      const next = await compute(root);
      const stale = [];
      if ((await readFile(join(root, "pack.json"), "utf8")) !== next.pack) stale.push("pack.json");
      if ((await readFile(join(root, "integrity.json"), "utf8")) !== next.integrity) stale.push("integrity.json");
      if ((await readFile(join(root, "integrity.test.json"), "utf8")) !== next.test) stale.push("integrity.test.json");
      if (stale.length) {
        console.error(`basi: ${stale.join(", ")}; jalankan: node tools/integrity.mjs`);
        process.exit(1);
      }
      console.log("pack.json, integrity.json, dan integrity.test.json mutakhir");
    } else {
      await refresh(root);
      console.log("pack.json, integrity.json, dan integrity.test.json dihitung ulang");
    }
  } catch (error) {
    console.error(error.message);
    process.exit(1);
  }
}
