"""Samakan skema JSON (schema/*.schema.json) dengan apa yang dilakukan mesin.

Tiga pemeriksaan, semuanya tanpa menjalankan mesin:
  1. pack.json dan semua berkas kelas di repositori lolos skemanya.
  2. Untuk tiap kasus di fixtures/bad-packs.json yang cacatnya berupa perubahan JSON: skema menolak (reject) atau
     menerima (allow) persis seperti anotasi `schema` di kasus itu. "allow" berarti aturan itu hanya ditegakkan kode
     (lintas-bidang: awalan id aturan = kelas, id unik, panjang pola <= maxPatternLength, hash).
  3. Kasus yang HARUS dimuat mesin (`error: false`) harus lolos skema, dan kasus yang skemanya menolak harus ditolak
     mesin. Jadi skema tidak pernah lebih longgar dari mesin pada hal yang bisa ia nyatakan, dan tidak lebih ketat
     dari mesin pada pack yang mesin terima.

`pattern` di JSON Schema berarti ECMA-262, bukan Python: `$` tidak cocok sebelum newline akhir dan `\\d` hanya ASCII.
Pustaka jsonschema memakai `re` Python, jadi `pattern` diperiksa di sini dengan fullmatch + re.ASCII; itu hanya benar
untuk pola yang diawali ^ dan diakhiri $, yang dipaksakan di bawah.

Pemakaian: python3 -I tools/check_schema.py        Status keluar: 0 cocok, 1 ada ketidakcocokan.
"""
from __future__ import annotations

import copy
import json
import re
import sys
from pathlib import Path

from jsonschema import Draft202012Validator, ValidationError, validators

WAFFLE = Path(__file__).resolve().parents[1]


def _ecma_pattern(validator, pattern, instance, schema):
    if not validator.is_type(instance, "string"):
        return
    if not (pattern.startswith("^") and pattern.endswith("$")):
        raise AssertionError(f"pattern must be anchored with ^ and $: {pattern}")
    if re.fullmatch(pattern[1:-1], instance, re.ASCII) is None:
        yield ValidationError(f"{instance!r} does not match {pattern!r}")


Validator = validators.extend(Draft202012Validator, {"pattern": _ecma_pattern})


def load(rel: str):
    return json.loads((WAFFLE / rel).read_text(encoding="utf-8"))


def errors(schema, instance) -> list[str]:
    return [f"{'/'.join(map(str, e.path)) or '(root)'}: {e.message}" for e in Validator(schema).iter_errors(instance)]


def mutate(node, path, value, remove):
    for key in path[:-1]:
        node = node[key]
    if remove:
        del node[path[-1]]
    else:
        node[path[-1]] = value


def materialise(case, files):
    """Apply the JSON-level steps of a case. None when a step cannot be expressed as JSON (files, links, bytes)."""
    for step in case["steps"]:
        name = step["file"] if "file" in step else None
        if step["op"] in ("remove", "symlink", "prefix", "crlf"):
            return None
        if name not in files:
            return None  # integrity.json and locked fixtures are not schema-described
        if step["op"] == "set":
            mutate(files[name], step["path"], copy.deepcopy(step["value"]), False)
        elif step["op"] == "delete":
            mutate(files[name], step["path"], None, True)
        elif step["op"] == "append":
            node = files[name]
            for key in step["from"]:
                node = node[key]
            target = files[name]
            for key in step["path"]:
                target = target[key]
            target.append(copy.deepcopy(node))
        elif step["op"] == "swap":
            target = files[name]
            for key in step["path"]:
                target = target[key]
            target[step["a"]], target[step["b"]] = target[step["b"]], target[step["a"]]
        elif step["op"] == "write":
            try:
                files[name] = json.loads(step["text"])
            except json.JSONDecodeError:
                return None
        else:
            raise AssertionError(step["op"])
    return files


def main() -> int:
    pack_schema = load("schema/rule-pack.schema.json")
    class_schema = load("schema/class-file.schema.json")
    Validator.check_schema(pack_schema)
    Validator.check_schema(class_schema)
    pack = load("pack.json")
    class_files = {entry["file"]: load(entry["file"]) for entry in pack["classes"]}
    problems: list[str] = []

    # 1. the repository itself
    for message in errors(pack_schema, pack):
        problems.append(f"pack.json: {message}")
    for name, body in class_files.items():
        for message in errors(class_schema, body):
            problems.append(f"{name}: {message}")
        ids = [rule["id"] for rule in body["rules"]]
        if len(ids) != len(set(ids)):
            problems.append(f"{name}: duplicate rule id (the engines reject it, the schema cannot say so)")
        if any(not rule["id"].startswith(body["class"] + ".") for rule in body["rules"]):
            problems.append(f"{name}: a rule id does not start with the class")
        if any(len(rule["pattern"].encode("utf-16-le")) // 2 > pack["maxPatternLength"] for rule in body["rules"]):
            problems.append(f"{name}: a pattern is longer than maxPatternLength")

    # 2 and 3. the shared list
    cases = json.loads((WAFFLE / "fixtures/bad-packs.json").read_text(encoding="utf-8"))["cases"]
    checked = 0
    for case in cases:
        files = materialise(case, {"pack.json": copy.deepcopy(pack), **{n: copy.deepcopy(b) for n, b in class_files.items()}})
        verdict = case["schema"]
        if files is None:
            if verdict != "n/a":
                problems.append(f"{case['name']}: annotated {verdict} but the case is not JSON-level")
            continue
        if verdict == "n/a":
            problems.append(f"{case['name']}: annotated n/a but the case is a JSON change; say reject or allow")
            continue
        found = errors(pack_schema, files["pack.json"])
        for name, body in files.items():
            if name != "pack.json":
                found += [f"{name}: {m}" for m in errors(class_schema, body)]
        actual = "reject" if found else "allow"
        checked += 1
        if actual != verdict:
            problems.append(f"{case['name']}: schema says {actual}, annotated {verdict} ({found[:2]})")
        if case["error"] is False and actual == "reject":
            problems.append(f"{case['name']}: the engines must load this pack but the schema rejects it ({found[:2]})")
        if verdict == "reject" and case["error"] is False:
            problems.append(f"{case['name']}: annotated reject but expected to load")

    if problems:
        print("\n".join(problems))
        print(f"{len(problems)} ketidakcocokan")
        return 1
    print(f"skema cocok: pack.json, {len(class_files)} berkas kelas, {checked} kasus pack rusak dibandingkan")
    return 0


if __name__ == "__main__":
    sys.exit(main())
