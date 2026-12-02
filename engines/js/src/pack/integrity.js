// integrity.json: the lock on the pack. It holds the SHA-256 of pack.json and of every file listed under
// "files" (at least fixtures/inspect.json and the schema). pack.json in turn holds the SHA-256 of every
// class file (checked in pack/load.js). Nothing is read twice: the bytes that were hashed are the bytes
// that get parsed, so a file swapped between "check" and "use" cannot slip through.
// Proven by: test/pack-load.test.js (every rejection below), tools/integrity.mjs writes the file.
import { createHash } from "node:crypto";
import { readFile, realpath } from "node:fs/promises";
import { join, resolve, sep } from "node:path";

// integrity.json must lock at least these; an empty "files" object used to load without complaint.
export const REQUIRED_LOCKED = ["fixtures/inspect.json", "schema/rule-pack.schema.json"];

export const sha256 = (bytes) => createHash("sha256").update(bytes).digest("hex");

// A pack checked out with CRLF line endings (git core.autocrlf on Windows, an archive tool, an editor) fails every hash with
// the same plain message as a tampered file. That mismatch has one known cause worth naming: the bytes with CRLF turned
// back into LF hash to the locked value. The file is still refused; only the message says why.
export function crlfHint(bytes, expected) {
  const latin1 = Buffer.from(bytes).toString("latin1");
  if (!latin1.includes("\r\n")) return "";
  return sha256(Buffer.from(latin1.replaceAll("\r\n", "\n"), "latin1")) === expected
    ? " (akhir baris CRLF: hash cocok bila LF; checkout dengan LF, lihat .gitattributes dan core.autocrlf)"
    : "";
}

// A relative path inside the pack, lexically: no "..", no absolute path, no URL, no backslash.
export function safeFile(root, rel) {
  if (typeof rel !== "string" || rel.includes("\\") || rel.includes("..") || rel.startsWith("/") || rel.includes("://")) {
    throw new Error(`path ditolak: ${rel}`);
  }
  const full = resolve(root, rel);
  const base = resolve(root);
  const prefix = base.endsWith(sep) ? base : base + sep;
  if (full !== base && !full.startsWith(prefix)) throw new Error(`path keluar paket: ${rel}`);
  return full;
}

// Reads a file of the pack. Same lexical check as safeFile, plus symlinks are resolved so a link inside
// the pack cannot point outside it (the PHP engine resolves them too).
export async function readInside(root, rel) {
  const full = safeFile(root, rel);
  const [real, base] = await Promise.all([realpath(full), realpath(root)]);
  const prefix = base.endsWith(sep) ? base : base + sep;
  if (!real.startsWith(prefix)) throw new Error(`path keluar paket: ${rel}`);
  return readFile(real);
}

// Verifies integrity.json against the files and returns the bytes of pack.json that were hashed.
export async function verifyIntegrity(root) {
  const integrity = JSON.parse(await readFile(join(root, "integrity.json"), "utf8"));
  const keys = Object.keys(integrity).sort().join(",");
  if (keys !== "algorithm,files,pack") throw new Error("integrity.json bentuknya salah");
  if (integrity.algorithm !== "sha256") throw new Error("algoritma integrity ditolak");
  const packBytes = await readFile(join(root, "pack.json"));
  if (sha256(packBytes) !== integrity.pack) throw new Error(`pack.json tidak cocok dengan integrity.json${crlfHint(packBytes, integrity.pack)}`);
  if (!integrity.files || typeof integrity.files !== "object" || Array.isArray(integrity.files)) {
    throw new Error("integrity.json: files ditolak");
  }
  for (const rel of REQUIRED_LOCKED) {
    if (!Object.hasOwn(integrity.files, rel)) throw new Error(`integrity.json tidak mengunci ${rel}`);
  }
  for (const [rel, expected] of Object.entries(integrity.files)) {
    const bytes = await readInside(root, rel);
    if (sha256(bytes) !== expected) throw new Error(`berkas tidak cocok dengan integrity: ${rel}${crlfHint(bytes, expected)}`);
  }
  return packBytes;
}

export async function assertIntegrity(root) {
  await verifyIntegrity(root);
}
