"""Konstruksi regex Python di luar pola v3 vs penerjemah dialek JS dan PHP: tidak boleh ada yang SELISIH DIAM-DIAM.

Pemakaian: python3 -I tools/check_dialect.py [--engine js|php] [-v]
Status keluar: 0 aman, 1 ada konstruksi yang menjawab lain dari Python tanpa menolak, atau konstruksi yang harus ditolak malah diterima,
2 probe tidak bisa dijalankan.

Pola v3 sekarang hanya memakai bagian kecil dari sintaks `re`; v3.1 bisa menambah pola, dan PCRE (PHP) serta V8 (JS) membaca
beberapa konstruksi Python dengan arti lain: `(?i)` (pelipatan huruf Unicode), `(?s)`, `(?m)`, `\\Z`, `{,n}` (PCRE2 < 10.43: teks
apa adanya). Penerjemah dialek (engines/js/src/py/dialect.js, engines/php/src/Py/Dialect.php) menolak yang berbeda; alat ini
menjalankan 83 konstruksi pada ~12.000 string tiap konstruksi dan menuntut, untuk tiap (konstruksi, mesin):
  SAMA    jawaban setiap string = Python `re.search`           -> boleh
  ERROR   mesin menolak pola (gagal keras)                      -> boleh (aman: aturan itu tidak akan termuat)
  BEDA    mesin menerima tetapi menjawab lain dari Python       -> GAGAL (diam-diam salah)
dan, untuk MUST_REFUSE, bahwa kedua mesin menolaknya (kesamaan kebetulan pada string uji bukan jaminan).
Yang tidak dicek: konstruksi di luar daftar. Menambah konstruksi ke PATTERNS adalah cara menutup celah itu.
"""
from __future__ import annotations

import argparse
import itertools
import json
import random
import re
import subprocess
import sys
import warnings
from pathlib import Path

WAFFLE = Path(__file__).resolve().parents[1]

PATTERNS = [
    r"a{,3}b", r"a{2,}b", r"a{b", r"a{1", r"a{1,2", r"{}", r"x{1,2}{", r"a{,}b", r"\{\{", r"\${", r"${", r"{{x",
    r"\Aab", r"ab\Z", r"ab$", r"^ab", r"(?m)^b$", r"(?s)a.b", r"(?i)ab", r"(?i:a)b", r"(?is)a.B", r"(?x) a b # c", r"(?a)\w+\b", r"(?u)\w",
    r"a.b", r"[^a]b", r"\d\d", r"\w\W", r"\s\S", r"\bab\b", r"\Bb", r"\b\w+\b",
    r"[]a]b", r"[^]a]b", r"[a\-c]", r"[+--]", r"[\w-]x", r"[\s\d]x", r"[^\W\d_]x", r"[a-z&&b]", r"[[a]", r"[Ā-ſ]", r"[^\x00-\x7f]", r"[\x00-\x1f]",
    r"(a)\1", r"(?P<n>a)(?P=n)", r"(a)(?(1)b|c)", r"(?#comment)ab",
    r"(?<=a)b", r"(?<!a)b", r"(?=a)a", r"(?!a)\w", r"(?>a+)b", r"a++b", r"a*+b", r"a{2}+b",
    r"\x41é\U000000e9", r"\N{LATIN SMALL LETTER A}b", r"\0a", r"\012", r"\a\f\v", r"\.\*\?\+", r"\/\@\_",
    r"a|", r"(?:)b", r"(a|b)*c", r"a??b", r"a*?b", r"a{1,2}?b",
    r"(?i)k", r"(?i)s", r"(?i)i", r"(?i)[a-z]", r"(?i)\xe9", r"(?i)ǅ",
    r"^\s*$", r"\s*$", r"x\Z", r"\x1f", r"\x00", r"(?:^|[\[.])__proto__(?:$|[\[\].])", r"[\d\-]+", r"\d+(?:\.\d+)?",
]

# Konstruksi yang kedua mesin HARUS tolak (ERROR), karena PCRE atau V8 terbaru membacanya lain dari Python.
MUST_REFUSE = [
    r"a{,3}b", r"a{,}b", r"ab\Z", r"x\Z", r"(?m)^b$", r"(?s)a.b", r"(?i)ab", r"(?i:a)b", r"(?is)a.B", r"(?x) a b # c", r"(?a)\w+\b", r"(?u)\w",
    r"(?i)k", r"(?i)s", r"(?i)i", r"(?i)[a-z]", r"(?i)\xe9", r"(?i)ǅ", r"\Bb", r"[]a]b", r"[^]a]b",
]

ALPHA_SMALL = list("abx1 \n{}-_.$^\\()[]") + ["é"]
# written as escapes on purpose: U+2028 and U+212A (Kelvin) look like " " and "K" and were lost once by retyping
ALPHA_BIG = ALPHA_SMALL + ["\r", "\x85", "\u2028", "\x1c", "\xa0", "\u212a", "\u017f", "\u0130", "\u0131", "\u01c5", "\u0663", "\x00", "\x1f", "\u0100"]


def strings() -> list[str]:
    rnd = random.Random(5)
    out = ["".join(p) for n in range(0, 4) for p in itertools.product(ALPHA_SMALL, repeat=n)]
    out += ["".join(rnd.choice(ALPHA_BIG) for _ in range(rnd.randrange(1, 9))) for _ in range(6000)]
    return list(dict.fromkeys(out))


def probe(kind: str, pattern: str, texts: list[str]):
    command = {"js": ["node", str(WAFFLE / "engines/js/probe/pyprobe.mjs")], "php": ["php", str(WAFFLE / "engines/php/probe/pyprobe.php")]}[kind]
    job = {"match": {"patterns": [pattern], "strings": texts}}
    try:
        done = subprocess.run(command, input=json.dumps(job), capture_output=True, text=True, encoding="utf-8", check=False)
    except FileNotFoundError:
        return "MISSING", f"{command[0]} tidak ada"
    if done.returncode != 0:
        lines = (done.stderr.strip() or done.stdout.strip()).splitlines()
        msg = next((line for line in lines if "rror" in line), lines[0] if lines else "?")
        return "ERR", msg[:100]
    return "OK", json.loads(done.stdout)["match"][0]


def main() -> int:
    parser = argparse.ArgumentParser()
    parser.add_argument("--engine", choices=["js", "php"], action="append")
    parser.add_argument("-v", "--verbose", action="store_true", help="cetak juga konstruksi yang ditolak")
    args = parser.parse_args()
    warnings.simplefilter("ignore")
    texts = strings()
    engines = args.engine or ["js", "php"]
    totals = {kind: {"SAMA": 0, "ERROR": 0, "BEDA": 0} for kind in engines}
    problems: list[str] = []
    skipped = 0
    for pattern in PATTERNS:
        try:
            rx = re.compile(pattern)
        except re.error:
            skipped += 1
            if pattern in MUST_REFUSE:
                problems.append(f"{pattern!r} ada di MUST_REFUSE tetapi Python sendiri menolaknya; hapus dari daftar")
            continue
        want = "".join("1" if rx.search(s) else "0" for s in texts)
        for kind in engines:
            status, got = probe(kind, pattern, texts)
            if status == "MISSING":
                print(got)
                return 2
            if status == "ERR":
                totals[kind]["ERROR"] += 1
                if args.verbose:
                    print(f"  ditolak {kind:3} {pattern!r}: {got}")
                continue
            if got == want:
                totals[kind]["SAMA"] += 1
                verdict = "SAMA"
            else:
                bad = [i for i in range(len(texts)) if got[i] != want[i]]
                totals[kind]["BEDA"] += 1
                verdict = "BEDA"
                problems.append(f"{kind} {pattern!r}: menjawab lain dari Python pada {len(bad)} string, mis. {texts[bad[0]]!r} Python={want[bad[0]]} {kind}={got[bad[0]]} dan tidak menolak")
            if pattern in MUST_REFUSE:
                problems.append(f"{kind} {pattern!r}: harus ditolak tetapi diterima ({verdict} pada string uji)")
    for kind in engines:
        print(f"{kind}: {totals[kind]['SAMA']} sama, {totals[kind]['ERROR']} ditolak (aman), {totals[kind]['BEDA']} beda diam-diam")
    print(f"{len(PATTERNS)} konstruksi x {len(texts)} string; {skipped} ditolak Python sendiri (dilewati)")
    for line in problems:
        print("MASALAH:", line)
    return 1 if problems else 0


if __name__ == "__main__":
    sys.exit(main())
