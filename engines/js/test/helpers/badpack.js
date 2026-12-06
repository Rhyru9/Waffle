// Builds the packs described by fixtures/bad-packs.json: a copy of the real pack, a list of mutations, then the
// locks (hashes) recomputed the way `relock` says. The PHP twin is engines/php/test/badpacks.php; both read the
// same list, so a pack one engine rejects and the other accepts shows up as a failing case in one of them.
import { createHash } from "node:crypto";
import { copyFile, cp, mkdir, mkdtemp, readFile, rm, symlink, writeFile } from "node:fs/promises";
import { tmpdir } from "node:os";
import { dirname, join } from "node:path";
import { fileURLToPath } from "node:url";

export const root = join(dirname(fileURLToPath(import.meta.url)), "../../../..");
const PACK_ITEMS = ["pack.json", "integrity.json", "classes", "fixtures", "schema"];

export async function loadCases() {
  return JSON.parse(await readFile(join(root, "fixtures/bad-packs.json"), "utf8"));
}

// A fresh copy of the pack in a new temporary directory; `outside` is a sibling directory (for symlink targets).
export async function freshPack() {
  const base = await mkdtemp(join(tmpdir(), "waffle-bad-"));
  const dir = join(base, "pack");
  const outside = join(base, "outside");
  await mkdir(dir);
  await mkdir(outside);
  for (const item of PACK_ITEMS) await cp(join(root, item), join(dir, item), { recursive: true });
  return { base, dir, outside };
}

export const discard = (pack) => rm(pack.base, { recursive: true, force: true });

const sha = (bytes) => createHash("sha256").update(bytes).digest("hex");
const writeJson = (path, value) => writeFile(path, `${JSON.stringify(value, null, 2)}\n`);

function walk(node, path) {
  let current = node;
  for (const key of path) current = current[key];
  return current;
}

function mutate(node, path, value, remove) {
  const parent = walk(node, path.slice(0, -1));
  const key = path[path.length - 1];
  if (remove) delete parent[key];
  else parent[key] = value;
}

async function editJson(dir, file, edit) {
  const full = join(dir, file);
  const data = JSON.parse(await readFile(full, "utf8"));
  edit(data);
  await writeJson(full, data);
}

async function applyStep(pack, step) {
  const full = join(pack.dir, step.file);
  switch (step.op) {
    case "set":
      return editJson(pack.dir, step.file, (data) => mutate(data, step.path, step.value, false));
    case "delete":
      return editJson(pack.dir, step.file, (data) => mutate(data, step.path, undefined, true));
    case "append":
      return editJson(pack.dir, step.file, (data) => walk(data, step.path).push(structuredClone(walk(data, step.from))));
    case "swap":
      return editJson(pack.dir, step.file, (data) => {
        const list = walk(data, step.path);
        [list[step.a], list[step.b]] = [list[step.b], list[step.a]];
      });
    case "write":
      return writeFile(full, step.text);
    case "prefix":
      return writeFile(full, step.text + (await readFile(full, "utf8")));
    case "crlf": // what a Windows checkout with core.autocrlf=true does to a text file
      return writeFile(full, (await readFile(full, "utf8")).replaceAll("\r\n", "\n").replaceAll("\n", "\r\n"));
    case "remove":
      return rm(full);
    case "symlink": {
      const target = join(pack.outside, step.file.replaceAll("/", "_"));
      await copyFile(full, target);
      await rm(full);
      return symlink(target, full);
    }
    default:
      throw new Error(`unknown step ${step.op}`);
  }
}

// none: leave every hash as it is. integrity: integrity.json only (pack hash and locked files).
// all: first the class hashes in pack.json, then integrity.json. Same result as tools/integrity.mjs.
export async function relock(dir, mode) {
  if (mode === "none") return;
  if (mode === "all") {
    const pack = JSON.parse(await readFile(join(dir, "pack.json"), "utf8"));
    for (const entry of pack.classes) {
      if (entry && typeof entry.file === "string") {
        try {
          entry.sha256 = sha(await readFile(join(dir, entry.file)));
        } catch {
          // a missing class file keeps its old hash; the loader reports the file
        }
      }
    }
    await writeJson(join(dir, "pack.json"), pack);
  }
  const integrity = JSON.parse(await readFile(join(dir, "integrity.json"), "utf8"));
  integrity.pack = sha(await readFile(join(dir, "pack.json")));
  for (const rel of Object.keys(integrity.files)) {
    try {
      integrity.files[rel] = sha(await readFile(join(dir, rel)));
    } catch {
      // missing locked file: leave the old hash, the loader reports it
    }
  }
  await writeJson(join(dir, "integrity.json"), integrity);
}

export async function buildCase(item) {
  const pack = await freshPack();
  for (const step of item.steps) await applyStep(pack, step);
  await relock(pack.dir, item.relock);
  return pack;
}
