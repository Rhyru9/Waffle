"""Aturan paket sebagai pola Python `re`: (id, pola terkompilasi) dalam urutan pack.json.

Teks pola di classes/*.json ditulis dalam dialek Python `re` (tanpa flag); mesin JS dan PHP menerjemahkannya saat memuat
(engines/*/src/py/dialect). Alat pengembang (check_rules.py, check_perf.py) memakai modul ini untuk membandingkan
terjemahan itu dengan `re.search` aturan demi aturan. Sumber kebenaran adalah pack.json; tidak ada salinan lain.
Proven by: tools/check_rules.py.
"""
from __future__ import annotations

import json
import re
from pathlib import Path

WAFFLE = Path(__file__).resolve().parents[1]


def compiled(root: Path = WAFFLE) -> list[tuple[str, "re.Pattern[str]"]]:
    pack = json.loads((root / "pack.json").read_text(encoding="utf-8"))
    out = []
    for entry in pack["classes"]:
        body = json.loads((root / entry["file"]).read_text(encoding="utf-8"))
        for rule in body["rules"]:
            out.append((rule["id"], re.compile(rule["pattern"])))
    return out
