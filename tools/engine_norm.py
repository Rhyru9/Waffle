"""Referensi Python untuk norm(): salinan norm() dari contoh.py (detektor v3 tempat aturan berasal), tanpa pustaka luar.

Dipakai oleh tools/check_pytables.py sebagai pembanding norm JS/PHP pada semua titik kode. Kunci ke v3 sudah dilepas;
berkas ini sekarang adalah definisi acuan norm() untuk lapisan dialek, bukan salinan yang harus mengikuti berkas lain.
"""
from __future__ import annotations

import re
from urllib.parse import unquote_plus


def _decode(v) -> str:
    v = str(v)
    v = re.sub(r"\\x([0-9a-fA-F]{2})", lambda m: chr(int(m.group(1), 16)), v)
    for _ in range(3):
        d = unquote_plus(v)
        if d == v:
            break
        v = d
    v = re.sub(r"/\*!\d*(.*?)\*/", r" \1 ", v, flags=re.S)
    return v


def _finish(v) -> str:
    v = re.sub(r"[ \t\r\f\v]+", " ", v)
    return v.lower()


def norm(v) -> str:
    """Faithful core: no plain comment strip, so no attacker-controlled text is deleted."""
    return _finish(_decode(v))


def move_line_comments(s: str):
    """None when s has no line comment closed by a newline; otherwise s with each line comment ("--" or "#" up to and
    including the next newline) replaced by " ", followed by the comment texts (without the opener: s keeps them), each after a newline.
    A comment without a closing newline stays. Reference for moveLineComments() in the JS and PHP engines."""
    out, moved, i = [], [], 0
    while True:
        dash, hsh = s.find("--", i), s.find("#", i)
        opens = [p for p in (dash, hsh) if p != -1]
        if not opens:
            break
        start = min(opens)
        body = start + (2 if start == dash else 1)
        end = s.find("\n", body)
        if end == -1:
            break
        out.append(s[i:start] + " ")
        moved.append(s[body:end])
        i = end + 1
    if not moved:
        return None
    out.append(s[i:])
    return "".join(out) + "\n" + "\n".join(moved)


def norm_sql(v) -> str:
    """SQL/C-like: core + plain comment strip (only for rules where /*...*/ is a real comment)."""
    v = re.sub(r"/\*.*?\*/", " ", _decode(v), flags=re.S)
    return _finish(v)


def norm_sql_moved(v):
    """The second SQL text: None, or norm_sql's text with line comments moved to the end (a rule of view s also
    matches it)."""
    moved = move_line_comments(re.sub(r"/\*.*?\*/", " ", _decode(v), flags=re.S))
    return None if moved is None else _finish(moved)
