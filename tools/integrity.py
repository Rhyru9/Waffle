"""Hitung ulang hash di pack.json dan integrity.json dari berkas yang ada di disk.

Dipakai export_rules.py dan bisa dijalankan sendiri setelah mengubah fixture, skema atau
berkas kelas:  python3 tools/integrity.py
"""
from __future__ import annotations

import hashlib
import json
from pathlib import Path

LOCKED = (
    "fixtures/inspect.json",
    "fixtures/v3-oracle.json",
    "fixtures/v3-rules.json",
    "schema/rule-pack.schema.json",
    "schema/class-file.schema.json",
    "fixtures/catalog/openapi3.json",
    "fixtures/catalog/swagger2.json",
    "fixtures/catalog/sample.har.json",
    "fixtures/catalog/paramlog.json",
)


def sha(path: Path) -> str:
    data = path.read_bytes()
    if b"\r\n" in data:
        # A CRLF checkout (Windows, core.autocrlf=true) must never become the locked value: the same files with LF, which is
        # what .gitattributes asks for, would then be refused by both engines.
        raise SystemExit(f"{path.name}: akhir baris CRLF; kunci hanya berkas dengan LF (lihat .gitattributes, core.autocrlf)")
    return hashlib.sha256(data).hexdigest()


def write_lf(path: Path, text: str) -> None:
    """Path.write_text turns "\n" into "\r\n" on Windows; these files are hash-locked, so they are written byte for byte."""
    with path.open("w", encoding="utf-8", newline="\n") as handle:
        handle.write(text)


def refresh(wafer: Path) -> None:
    pack_path = wafer / "pack.json"
    pack = json.loads(pack_path.read_text(encoding="utf-8"))
    for entry in pack["classes"]:
        entry["sha256"] = sha(wafer / entry["file"])
    write_lf(pack_path, json.dumps(pack, indent=2) + "\n")
    integrity = {"algorithm": "sha256", "pack": sha(pack_path), "files": {rel: sha(wafer / rel) for rel in LOCKED}}
    write_lf(wafer / "integrity.json", json.dumps(integrity, indent=2) + "\n")


if __name__ == "__main__":
    refresh(Path(__file__).resolve().parents[1])
    print("integrity.json dan hash kelas dihitung ulang")
