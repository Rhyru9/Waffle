"""Pembangkit string dari teks pola Python `re` (dipakai tools/check_rules.py).

Untuk satu pola, `Generator.sample()` berjalan di pohon hasil `re._parser` dan membangun satu string yang
(biasanya) cocok: literal, kelas karakter (termasuk kategori Unicode \\w \\d \\s dan negasinya), cabang,
pengulangan, referensi grup. Assertion (lookahead/lookbehind) dan jangkar diabaikan saat membangun; penyaringnya
adalah Python sendiri (`rx.search`), jadi string yang tidak cocok tetap berguna sebagai kasus negatif dekat.
`mutants()` mengubah satu string sedikit (ganti/sisip/hapus karakter, huruf besar, spasi dan huruf Unicode,
tetangga di kiri/kanan untuk menguji \\b) untuk menghasilkan kasus hampir-cocok di sekitar batas pola.
"""
from __future__ import annotations

import random
import re

try:  # Python >= 3.11
    from re import _constants as C
    from re import _parser as P
except ImportError:  # pragma: no cover
    import sre_constants as C  # type: ignore[no-redef]
    import sre_parse as P  # type: ignore[no-redef]

POOL = (
    [chr(c) for c in range(0x20, 0x7F)]
    + ["\t", "\n", "\r", "\x0b", "\x0c", "\x1c", "\x1f", "\x00", "\x7f"]
    + ["é", "ß", "İ", "ı", "K", "ſ", "Σ", "ς", "٣", "Ⅷ", "²", "½", "\xa0", "\x85", " ", " ", " ", " ", "　",
       "᠎", "﻿", "​", "́", "漢", "\U0001f600", "\U0001d7d8", "ǅ", "ᾈ"]
)
ASCII_POOL = POOL[: 0x7F - 0x20 + 9]  # printable ASCII + \t \n \r \v \f \x1c \x1f \x00 \x7f
SPACES = [" ", "\t", "\n", "\r", "\x0b", "\x0c", "\x1c", "\x1d", "\x1e", "\x1f", "\x85", "\xa0", " ", " ", " ", " ", " ", " ", " ", "　"]
WORDISH = ["é", "ß", "٣", "Ⅷ", "ª", "²", "漢", "_", "K", "İ"]

_CATEGORY = {
    C.CATEGORY_DIGIT: re.compile(r"\d"),
    C.CATEGORY_NOT_DIGIT: re.compile(r"\D"),
    C.CATEGORY_WORD: re.compile(r"\w"),
    C.CATEGORY_NOT_WORD: re.compile(r"\W"),
    C.CATEGORY_SPACE: re.compile(r"\s"),
    C.CATEGORY_NOT_SPACE: re.compile(r"\S"),
}


def _in_matches(items, ch: str) -> bool:
    negate = False
    hit = False
    for op, arg in items:
        if op is C.NEGATE:
            negate = True
        elif op is C.LITERAL:
            hit = hit or ord(ch) == arg
        elif op is C.RANGE:
            hit = hit or arg[0] <= ord(ch) <= arg[1]
        elif op is C.CATEGORY:
            hit = hit or _CATEGORY[arg].fullmatch(ch) is not None
        else:  # pragma: no cover
            raise ValueError(f"kelas karakter: op {op} belum didukung")
    return hit != negate


class Generator:
    def __init__(self, pattern: str, rnd: random.Random):
        self.pattern = pattern
        self.rnd = rnd
        parsed = P.parse(pattern)
        self.tree = parsed
        self.ignore_case = bool(parsed.state.flags & re.IGNORECASE)

    # ---- one string
    def sample(self) -> str:
        groups: dict[int, str] = {}
        return self._seq(self.tree, groups)

    def _seq(self, nodes, groups) -> str:
        return "".join(self._node(op, arg, groups) for op, arg in nodes)

    def _pick_class(self, items) -> str:
        rnd = self.rnd
        base = ASCII_POOL if rnd.random() < 0.6 else POOL  # mostly ASCII: that is what real payloads are made of
        candidates = [ch for ch in base if _in_matches(items, ch)]
        extras: list[str] = []
        for op, arg in items:
            if op is C.LITERAL:
                extras.append(chr(arg))
            elif op is C.RANGE:
                lo, hi = arg
                extras += [chr(lo), chr(hi), chr(rnd.randint(lo, min(hi, 0x10FFFF)))]
        extras = [ch for ch in extras if _in_matches(items, ch) and not (0xD800 <= ord(ch) <= 0xDFFF)]
        pool = candidates + extras * 3
        if not candidates:
            pool = [ch for ch in POOL if _in_matches(items, ch)] + extras * 3
        if not pool:
            for cp in range(0x110000):
                ch = chr(cp)
                if not (0xD800 <= cp <= 0xDFFF) and _in_matches(items, ch):
                    return ch
            return "x"
        return rnd.choice(pool)

    def _node(self, op, arg, groups) -> str:
        rnd = self.rnd
        if op is C.LITERAL:
            ch = chr(arg)
            return ch.swapcase() if self.ignore_case and rnd.random() < 0.3 else ch
        if op is C.NOT_LITERAL:
            return rnd.choice([ch for ch in (ASCII_POOL if rnd.random() < 0.6 else POOL) if ord(ch) != arg])
        if op is C.IN:
            return self._pick_class(arg)
        if op is C.ANY:
            return rnd.choice([ch for ch in (ASCII_POOL if rnd.random() < 0.6 else POOL) if ch != "\n"])
        if op is C.CATEGORY:
            return rnd.choice([ch for ch in (ASCII_POOL if rnd.random() < 0.6 else POOL) if _CATEGORY[arg].fullmatch(ch)] or ["x"])
        if op is C.BRANCH:
            return self._seq(rnd.choice(arg[1]), groups)
        if op is C.SUBPATTERN:
            group, _add, _del, sub = arg
            text = self._seq(sub, groups)
            if group is not None:
                groups[group] = text
            return text
        if op in (C.MAX_REPEAT, C.MIN_REPEAT, C.POSSESSIVE_REPEAT):
            lo, hi, sub = arg
            count = rnd.randint(lo, min(hi, lo + 3))
            return "".join(self._seq(sub, groups) for _ in range(count))
        if op is C.ATOMIC_GROUP:
            return self._seq(arg, groups)
        if op is C.GROUPREF:
            return groups.get(arg, "")
        if op in (C.AT, C.ASSERT, C.ASSERT_NOT):
            return ""
        raise ValueError(f"op {op} belum didukung")  # pragma: no cover

    # ---- neighbours
    def mutants(self, text: str, count: int) -> list[str]:
        rnd = self.rnd
        out: list[str] = []
        for _ in range(count):
            kind = rnd.randrange(11)
            n = len(text)
            pos = rnd.randrange(n + 1) if n else 0
            if kind == 0 and n:
                out.append(text[:pos % n] + rnd.choice(POOL) + text[pos % n + 1:])
            elif kind == 1:
                out.append(text[:pos] + rnd.choice(POOL) + text[pos:])
            elif kind == 2 and n:
                out.append(text[:pos % n] + text[pos % n + 1:])
            elif kind == 3 and n > 1:
                i = pos % (n - 1)
                out.append(text[:i] + text[i + 1] + text[i] + text[i + 2:])
            elif kind == 4:
                out.append(text.swapcase())
            elif kind == 5:
                out.append(rnd.choice(WORDISH + ["a", "1", " ", "-"]) + text)
            elif kind == 6:
                out.append(text + rnd.choice(WORDISH + ["a", "1", " ", "-", "\n"]))
            elif kind == 7:
                out.append("".join(rnd.choice(SPACES) if ch == " " and rnd.random() < 0.7 else ch for ch in text))
            elif kind == 8:
                out.append("".join(rnd.choice(WORDISH) if ch.isalpha() and rnd.random() < 0.2 else ch for ch in text))
            elif kind == 9:
                out.append(text + "\n" * rnd.randrange(1, 3))
            else:
                out.append(rnd.choice(["", "x ", "%", "'"]) + text + rnd.choice(["", " x", ")", "--"]))
        return out
