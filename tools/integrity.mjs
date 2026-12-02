#!/usr/bin/env node
// Recompute the locks both engines check: the sha256 of every class file inside pack.json, then integrity.json over
// pack.json and the locked fixtures and schemas.
//
//   node tools/integrity.mjs          rewrite pack.json and integrity.json
//   node tools/integrity.mjs --check  exit 1 if either file is not current (CI)
//
// Rules: (1) a file holding CRLF is refused, never locked — a Windows checkout with core.autocrlf=true must not become
// the locked value that an LF checkout then fails (.gitattributes asks for LF); (2) the two files are always written
// with LF; (3) nothing is written until every file has been read and hashed, so a refusal leaves both files as they were.
// Output format is JSON with 2-space indent and non-ASCII escaped as \uXXXX (byte-identical to the former integrity.py).
// Proven by: engines/js/test/tools-integrity.test.js.
import { createHash } from "node:crypto";
import { realpathSync } from "node:fs";
import { readFile, writeFile } from "node:fs/promises";
import { dirname, join } from "node:path";
import { fileURLToPath } from "node:url";
import { vectorFiles } from "./vectors.mjs";

export const LOCKED = [
  "fixtures/inspect.json",
  "fixtures/regression.json",
  "schema/rule-pack.schema.json",
  "schema/class-file.schema.json",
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

/** @returns {Promise<{pack: string, integrity: string}>} the text both files must hold */
export async function compute(root) {
  const pack = JSON.parse(await readFile(join(root, "pack.json"), "utf8"));
  for (const entry of pack.classes) entry.sha256 = sha(entry.file, await readFile(join(root, entry.file)));
  const packText = asciiJson(pack);
  const files = {};
  // Vector files (fixtures/vectors/common.json + one per class, in pack order) are locked too; the list follows pack.json.
  for (const rel of [...LOCKED, ...(await vectorFiles(root))]) files[rel] = sha(rel, await readFile(join(root, rel)));
  const integrity = { algorithm: "sha256", pack: sha("pack.json", Buffer.from(packText)), files };
  return { pack: packText, integrity: asciiJson(integrity) };
}

export async function refresh(root) {
  const next = await compute(root);
  await writeFile(join(root, "pack.json"), next.pack);
  await writeFile(join(root, "integrity.json"), next.integrity);
}

if (process.argv[1] && realpathSync(fileURLToPath(import.meta.url)) === realpathSync(process.argv[1])) {
  const root = join(dirname(fileURLToPath(import.meta.url)), "..");
  try {
    if (process.argv.includes("--check")) {
      const next = await compute(root);
      const stale = [];
      if ((await readFile(join(root, "pack.json"), "utf8")) !== next.pack) stale.push("pack.json");
      if ((await readFile(join(root, "integrity.json"), "utf8")) !== next.integrity) stale.push("integrity.json");
      if (stale.length) {
        console.error(`basi: ${stale.join(", ")}; jalankan: node tools/integrity.mjs`);
        process.exit(1);
      }
      console.log("pack.json dan integrity.json mutakhir");
    } else {
      await refresh(root);
      console.log("integrity.json dan hash kelas dihitung ulang");
    }
  } catch (error) {
    console.error(error.message);
    process.exit(1);
  }
}
