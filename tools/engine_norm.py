"""Salinan norm() dari contoh.py asli (yang dipakai v3), tanpa pustaka luar.

Dipakai oleh tools/check_pytables.py (pembanding norm JS/PHP) dan oleh tools/stub/contoh.py, supaya
tes diferensial (tools/check_v3.py) tetap bisa jalan bila contoh.py tidak ada di samping v3.
Bila contoh.py ada, check_v3.py memakai yang asli; salinan ini harus identik dengan norm() di sana
(check_v3.py memeriksanya ketika keduanya ada).
"""
from __future__ import annotations

import re
from urllib.parse import unquote_plus


def norm(v) -> str:
    v = str(v)
    v = re.sub(r"\\x([0-9a-fA-F]{2})", lambda m: chr(int(m.group(1), 16)), v)
    for _ in range(3):
        d = unquote_plus(v)
        if d == v:
            break
        v = d
    v = re.sub(r"/\*!\d*(.*?)\*/", r" \1 ", v, flags=re.S)
    v = re.sub(r"/\*.*?\*/", " ", v, flags=re.S)
    v = re.sub(r"[ \t\r\f\v]+", " ", v)
    return v.lower()
