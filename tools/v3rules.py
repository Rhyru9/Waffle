"""Salinan terkunci dari aturan v3 (fixtures/v3-rules.json) dan cara membacanya tanpa v3.

Mengapa ada: pack.json dan integrity.json hanya menjamin berkas-berkas paket cocok satu sama lain; siapa pun yang
mengubah bobot, view, atau pola sebuah aturan lalu menjalankan tools/integrity.py mendapat paket yang "utuh" lagi.
Yang membandingkan paket dengan v3 hanyalah tools/check_parity.py dan tools/check_rules.py, dan keduanya perlu
deteksi_luas_v3.py, yang tidak ada di CI. Salinan ini (id, family, bobot, view, flag, teks pola tiap aturan, urutan
kelas, TAU, REDIRECT_KEY) direkam SEKALI dari v3 asli (`python3 -I tools/check_parity.py <folder_v3> --record`),
dikunci di integrity.json, dan dipakai CI sebagai pengganti v3:

  check_parity.py --manifest     paket == salinan (id, family, bobot, view, urutan, teks pola atau padanan terdaftar)
  check_rules.py --manifest      mesin JS dan PHP == Python `re` pada pola salinan, aturan demi aturan
  check_parity.py <folder_v3>    (lokal) salinan == v3 sekarang, jadi salinan tidak bisa basi diam-diam

Yang TIDAK ada di salinan: norm(), _unwrap(), cara view dibentuk, cara skor dijumlah. Itu dijaga oleh
fixtures/v3-oracle.json dan tools/check_pytables.py.
Proven by: tools/check_parity.py, tools/check_rules.py, engines/js/test/parity.test.js.
"""
from __future__ import annotations

import hashlib
import json
import re
import sys
import types
from pathlib import Path

WAFER = Path(__file__).resolve().parents[1]
MANIFEST = WAFER / "fixtures" / "v3-rules.json"
# Python 3 menandai pola str dengan re.UNICODE (32); pola lain (re.I, re.S, re.M, ...) tidak punya tempat di paket,
# karena pack.json tidak membawa flag. Aturan v3 yang memakainya harus menolak dengan jelas, bukan jadi peka-huruf diam-diam.
SUPPORTED_FLAGS = int(re.UNICODE)


def load_v3(folder: Path):
    """Impor deteksi_luas_v3 dari folder (numpy/pandas dipalsukan: yang dipakai hanya bagian aturannya)."""
    for name in ("numpy", "pandas"):
        sys.modules.setdefault(name, types.ModuleType(name))
    sys.path.insert(0, str(folder))
    import deteksi_luas_v3 as v3  # noqa: PLC0415

    return v3


def snapshot(v3, v3_sha256: str | None = None) -> dict:
    rules = []
    for cls in v3.ORDER:
        for name, (rx, weight, view) in v3.FEATURES[cls].items():
            rules.append({
                "id": f"{cls}.{name}",
                "family": v3._family(cls, name),
                "weight": weight,
                "view": view,
                "flags": int(rx.flags),
                "pattern": rx.pattern,
            })
    return {
        "meta": {
            "v3_sha256": v3_sha256,
            "note": "Salinan aturan v3 untuk CI tanpa v3. Dibuat oleh `python3 -I tools/check_parity.py <folder_v3> --record`; "
                    "jangan diubah dengan tangan. Lihat tools/v3rules.py.",
        },
        "threshold": v3.TAU,
        "redirectKey": v3.REDIRECT_KEY.pattern,
        "redirectFlags": int(v3.REDIRECT_KEY.flags),
        "order": list(v3.ORDER),
        "rules": rules,
    }


def same_rules(a: dict, b: dict) -> bool:
    """Isi aturan sama, abaikan meta (hash v3 dll.)."""
    return {k: v for k, v in a.items() if k != "meta"} == {k: v for k, v in b.items() if k != "meta"}


def write(snap: dict) -> None:
    with MANIFEST.open("w", encoding="utf-8", newline="\n") as handle:  # LF on every OS: the file is hash-locked
        handle.write(json.dumps(snap, ensure_ascii=True, indent=1) + "\n")


def read() -> dict:
    return json.loads(MANIFEST.read_text(encoding="utf-8"))


def v3_digest(folder: Path) -> str:
    return hashlib.sha256((folder / "deteksi_luas_v3.py").read_bytes()).hexdigest()


def compiled(snap: dict) -> list[tuple[str, "re.Pattern[str]"]]:
    """(id aturan, pola Python terkompilasi) sesuai urutan v3, dari salinan; sama dengan rx milik v3 asli."""
    return [(rule["id"], re.compile(rule["pattern"], rule["flags"])) for rule in snap["rules"]]
