"""Bukti bahwa tabel dan penerjemah dialek mesin JS dan PHP sama dengan Python yang menjalankan v3.

Pemakaian: python3 -I tools/check_pytables.py [--quick]
(status keluar 0 sama, 1 ada selisih, 2 mesin tidak ada, 3 versi Unicode Python ini beda dari tabel: dilewati)

  lower     str.lower() untuk SEMUA titik kode, juga dalam konteks sigma ("a"+c+"S", "S"+c+"a", ...) dan
            string acak dari karakter bertipe cased / case-ignorable / sigma
  unescape  html.unescape untuk SEMUA nama di html.entities.html5 (dengan dan tanpa ';', dengan sisa
            huruf), semua referensi numerik 0..0x110010 (desimal, heks, nol di depan) dan string acak
  strip     str.strip() untuk SEMUA titik kode: sendirian, di kedua sisi "a", dan berderet (yang dibuang persis
            yang dibuang Python: \\x1c-\\x1f, \\x85, \\xa0, spasi Unicode; bukan BOM, ZWSP, \\u180e)
  unquote   urllib.parse.unquote_plus langsung (tanpa norm): semua %XX, semua %XX%YY, urutan 3 dan 4 byte, tetangga
            non-ASCII, "%" liar, "+" dan string acak
  norm      norm() lengkap (urutan \\xNN, unquote_plus hingga 3 putaran, komentar versi dengan \\d Unicode,
            komentar, spasi, lower) vs salinan norm() contoh.py asli (tools/engine_norm.py): semua %XX, semua
            %XX%YY, urutan 3 dan 4 byte, tetangga non-ASCII, double-encoding, `/*!` + SETIAP titik kode, string acak
  match     \\w \\d \\s . $ \\b dan `\\b` di kedua sisi huruf, untuk SEMUA titik kode (re.search Python
            vs mesin)

Python yang menjalankan skrip ini harus memakai versi Unicode yang sama dengan tabel (META di pydata.js);
bila tidak, skrip berhenti dengan status 3. Python 3.13 = Unicode 15.1, 3.12 = 15.0. Pakai Python yang
menjalankan v3, atau buat ulang tabel dengan tools/gen_pydata.py.
"""
from __future__ import annotations

import html
import html.entities
from urllib.parse import unquote_plus
import json
import random
import re
import subprocess
import sys
import unicodedata
from pathlib import Path

WAFFLE = Path(__file__).resolve().parents[1]
sys.path.append(str(WAFFLE / "tools"))
from engine_norm import norm as py_norm  # noqa: E402
from engine_norm import norm_sql as py_norm_sql  # noqa: E402
from engine_norm import norm_sql_moved as py_norm_sql_moved  # noqa: E402
from engine_norm import norm_shell as py_norm_shell  # noqa: E402
ENGINES = {
    "js": ["node", str(WAFFLE / "engines/js/probe/pyprobe.mjs")],
    "php": ["php", str(WAFFLE / "engines/php/probe/pyprobe.php")],
}
PATTERNS = [r"\w", r"\d", r"\s", r"\W", r"\D", r"\S", r".", r"x$", r"\bx", r"x\b", r"\Bx", r"x\B", r"a\bx", r"\b", r"\B", r"[\w]", r"[^\w]", r"[\s\d]", r"\w+", r"\w\w"]
BASES = ["", "a", "x", " ", "\n"]


def run(name: str, job: dict) -> dict | None:
    try:
        proc = subprocess.run(ENGINES[name], input=json.dumps(job), capture_output=True, text=True, encoding="utf-8", check=False)
    except FileNotFoundError:
        print(f"{name}: tidak terpasang")
        return None
    if proc.returncode != 0:
        print(f"{name} gagal (status {proc.returncode}): {proc.stderr.strip()[:600]}")
        return None
    return json.loads(proc.stdout)


CHUNK = 120_000


def run_list(name: str, key: str, items: list[str]) -> list[str] | None:
    out: list[str] = []
    for start in range(0, len(items), CHUNK):
        got = run(name, {key: items[start:start + CHUNK]})
        if got is None:
            return None
        out += got[key]
    return out


def run_match(name: str, patterns: list[str], strings: list[str]) -> list[str] | None:
    parts = [""] * len(patterns)
    for start in range(0, len(strings), CHUNK):
        got = run(name, {"match": {"patterns": patterns, "strings": strings[start:start + CHUNK]}})
        if got is None:
            return None
        parts = [a + b for a, b in zip(parts, got["match"])]
    return parts


def code_points() -> list[str]:
    return [chr(cp) for cp in range(0x110000) if not 0xD800 <= cp <= 0xDFFF]


def lower_cases(quick: bool) -> list[str]:
    rnd = random.Random(7)
    points = code_points()
    sigma = "Σ"
    cases = []
    for ch in points:
        cases.append(ch + sigma + "a")
        cases.append("a" + ch + sigma)
        cases.append(sigma + ch + "a")
    rich = [ch for ch in points if ch.lower() != ch or ch.upper() != ch or unicodedata.category(ch) in ("Mn", "Me", "Cf", "Lm", "Sk", "Po")][:60000]
    pool = rich[::7] + [sigma] * 40 + list("aA bB.'·́ʰ’")
    for _ in range(4000 if quick else 20000):
        cases.append("".join(rnd.choice(pool) for _ in range(rnd.randrange(1, 12))))
    return cases


def unescape_cases(quick: bool) -> list[str]:
    rnd = random.Random(11)
    cases = []
    for name in html.entities.html5:
        cases += [f"&{name}", f"&{name}x", f"[&{name}]x", f"&{name}&{name}"]
    for num in range(0x110011):
        if quick and num > 0x3000 and num % 11:
            continue
        cases.append(f"&#{num};")
        if num < 0x400 or num % 97 == 0:
            cases += [f"&#x{num:x};", f"&#X{num:X}", f"&#{num}", f"&#{num:012d};", f"&#x{num:010x}"]
    cases += ["&#99999999999;", "&#x99999999999999;", "&#;", "&#x;", "&#xg;", "&;", "&", "&&amp;", "&amp&amp", "&#38;amp;", "&amp;#38;", "&notit;", "&notin;", "&ltx;", "&amp", "&AMP", "&LT", "&ampx;"]
    names = list(html.entities.html5) + ["lt", "gt", "amp", "quot", "nbsp", "copy", "notit"]
    pieces = ["&", "#", "x", ";", " ", "\t", "a", "9", "f", "&#", "&#x", "<", "é"]
    for _ in range(3000 if quick else 20000):
        parts = []
        for _ in range(rnd.randrange(1, 10)):
            parts.append(rnd.choice(names) if rnd.random() < 0.3 else rnd.choice(pieces))
        cases.append("".join(parts))
    return cases


PCT_SAMPLE = [0x00, 0x25, 0x2B, 0x2F, 0x2A, 0x41, 0x61, 0x7F, 0x80, 0x8F, 0x90, 0x9F, 0xA0, 0xBF, 0xC0, 0xC1, 0xC2, 0xDF, 0xE0, 0xE1, 0xED, 0xEE, 0xF0, 0xF4, 0xF5, 0xFF]


def pct(byte: int, rnd: random.Random | None = None) -> str:
    text = f"%{byte:02x}"
    return text.upper() if rnd and rnd.random() < 0.5 else text


def shell_cases() -> list[str]:
    """Strings built from the pieces normShell() rewrites, with non-ASCII and escape neighbours around them."""
    rnd = random.Random(29)
    pieces = ["$'", "'", '"', "\\", "\\1", "\\151", "\\x69", "\\x", "\\777", "\\xff", "$", "${", "}", "{", ",", "@", "*", "1",
              "9", "0", ":0:0", "ifs", "IFS", "$@", "$*", "${@}", "${IFS}", "$IFS", "$IFS$9", "{id,}", "{cat,/etc/passwd}", "i", "d",
              "$(", ")", "$()", "`", "``", "%", "#", "?", "${IFS%??}", "${IFS#?}", "${ifs%%x}",
              "a", "_", "/", "-", ".", " ", ";", "\u00e9", "\u20ac", "\U0001f600", "%27", "%5c", "\\'", "''", '""', "\n"]
    pieces = [p.encode().decode("unicode_escape") if "\\u" in p or "\\U" in p or p == "\\n" else p for p in pieces]
    cases = ["x;i''d", 'x;i""d', "x;\\i\\d", "x;i$@d", "x;{id,}", "x;$'\\x69\\x64'", "x;$'\\151\\144'", "x;i${IFS:0:0}d",
             "x;cat${IFS}/etc/passwd", "w'h'o'am'i", "don't stop",
             "x;$IFS$9id", "x;who$()ami", "x;who$( )ami", "x;who``ami", "x;\\``id", "x;cat${IFS%??}/etc/passwd", "${ifs}}", "c:\\windows\\system32", "$'unterminated", "{a,{b,c}}"]
    for _ in range(40000):
        cases.append("".join(rnd.choice(pieces) for _ in range(rnd.randint(1, 12))))
    return cases


def norm_cases(quick: bool) -> list[str]:
    rnd = random.Random(13)
    around = [("", ""), ("a", "b"), ("\u00e9", ""), ("", "\u00e9"), ("+", "+"), ("%", ""), ("", "%"), ("%4", ""), ("a", "%a"), ("\u20ac", "\u20ac")]
    cases: list[str] = []
    for byte in range(256):
        cases.append(pct(byte))
        cases.append(pct(byte, rnd) + "x")
    for a in range(256):
        for b in range(256):
            cases.append(pct(a) + pct(b))
    for pre, post in around:
        for a in range(0x80, 0x100):
            for b in PCT_SAMPLE:
                cases.append(pre + pct(a) + pct(b, rnd) + post)
    for a in (0x41, *range(0xC0, 0x100)):
        for b in PCT_SAMPLE:
            for c in PCT_SAMPLE:
                cases.append(pct(a) + pct(b) + pct(c, rnd))
                cases.append(pct(a) + pct(b) + "a" + pct(c))
                cases.append(pct(a) + pct(b) + "\u00e9" + pct(c))
    for a in (0xE0, 0xED, 0xF0, 0xF4, 0xF5, 0xC2):
        for b in PCT_SAMPLE:
            for c in PCT_SAMPLE:
                for d in PCT_SAMPLE:
                    cases.append(pct(a) + pct(b) + pct(c) + pct(d, rnd))
    # every code point, percent-encoded as UTF-8, with and without a neighbour that splits the run
    for cp in range(0x110000):
        if 0xD800 <= cp <= 0xDFFF or (quick and cp > 0x3000 and cp % 7):
            continue
        enc = "".join(pct(b, rnd) for b in chr(cp).encode("utf-8"))
        cases.append("a" + enc + "b")
        cases.append(enc[:-3] + chr(cp) if len(enc) > 3 else enc)
    # \d is Unicode: "/*!" + every code point, and digit runs with other digits around the body
    for cp in range(0x110000):
        if 0xD800 <= cp <= 0xDFFF or (quick and cp > 0x3000 and cp % 7):
            continue
        ch = chr(cp)
        cases.append("/*!" + ch + "x*/")
        cases.append("/*!1" + ch + "2 UNION*/ a /*!" + ch + "*/")
    # decoded characters that open or close comments, double encoding, "+", \xNN
    pieces = ["%", "%25", "25", "2", "5", "4", "1", "a", "c", "e", "2b", "%2b", "%2B", "+", " ", "\t", "\\x", "\\x41", "\\xe9", "\\xC2\\xA0", "/*", "*/", "/*!", "%2f%2a", "%2a%2f",
              "%c2", "%a0", "%c2%a0", "%e2%82%ac", "%f0%9f%98%80", "%ed%a0%80", "%e0%80", "\u00e9", "\u0663", "\U0001d7d8", "x", "-", "\n", "\u2028", "S", "\u03a3", "\u0130", "\u212a"]
    for _ in range(4000 if quick else 60000):
        cases.append("".join(rnd.choice(pieces) for _ in range(rnd.randrange(1, 14))))
    return cases


def strip_cases(quick: bool) -> list[str]:
    rnd = random.Random(17)
    cases: list[str] = []
    for cp in range(0x110000):
        if 0xD800 <= cp <= 0xDFFF or (quick and cp > 0x3000 and cp % 5):
            continue
        ch = chr(cp)
        cases += [ch, f"a{ch}", f"{ch}a", f"{ch}a{ch}", f"{ch}{ch}a b{ch}{ch}"]
    spaces = [chr(cp) for cp in range(0x110000) if chr(cp).isspace()]
    pool = spaces + list("ab \ufeff\u200b\u180e\x00\xad")
    for _ in range(3000 if quick else 20000):
        cases.append("".join(rnd.choice(pool) for _ in range(rnd.randrange(0, 10))))
    return cases


def unquote_cases(quick: bool) -> list[str]:
    rnd = random.Random(19)
    cases = [pct(b) for b in range(256)] + ["%", "%4", "%g1", "+", "++", "%2b", "a+b%20c", "%%41", "%4%41", "%41%"]
    for a in range(256):
        for b in range(256):
            cases.append(pct(a) + pct(b))
    for a in (0xC2, 0xDF, 0xE0, 0xE2, 0xED, 0xEF, 0xF0, 0xF4, 0xF8):
        for b in PCT_SAMPLE:
            for c in PCT_SAMPLE:
                cases += [pct(a) + pct(b) + pct(c), pct(a) + pct(b) + pct(c) + pct(0x80), pct(a) + "\u00e9" + pct(b), pct(a) + "a" + pct(b)]
    for cp in range(0x110000):
        if 0xD800 <= cp <= 0xDFFF or (quick and cp > 0x3000 and cp % 7):
            continue
        enc = "".join(pct(b, rnd) for b in chr(cp).encode("utf-8"))
        cases += [enc, "x" + enc + "y", enc[:-3] + chr(cp) if len(enc) > 3 else enc]
    pieces = ["%", "%4", "%41", "%c3", "%a9", "%e2%82", "%ac", "+", "a", "\u00e9", "\u20ac", "\U0001f600", "%f0%9f", "%98%80", " ", "%00", "%zz"]
    for _ in range(4000 if quick else 40000):
        cases.append("".join(rnd.choice(pieces) for _ in range(rnd.randrange(1, 12))))
    return cases


SIMPLE = [r"\w", r"\d", r"\s", r"\W", r"\D", r"\S", r".", r"[\w]", r"[^\w]", r"[\s\d]", r"x.", r"^.$", r"[^\S\n]", r"[\W\d]", r"[\D]"]
CONTEXT = [r"x$", r"\bx", r"x\b", r"a\bx", r"\b", r"\w+", r"\w\w", r"\b\w+\b", r"\bx\w", r"\w\bx"]


def edge_points() -> list[str]:
    """Code points next to every boundary of Python's \\w, \\d and \\s, plus ASCII and line separators."""
    points = set(range(0x80)) | {0x85, 0xA0, 0x2028, 0x2029, 0x1C, 0x1F, 0x180E, 0xFEFF, 0x10FFFF}
    for rx in (r"\w", r"\d", r"\s"):
        pattern = re.compile(rx)
        prev = False
        for cp in range(0x110000):
            now = bool(pattern.match(chr(cp)))
            if now != prev:
                points.update(c for c in (cp - 1, cp) if 0 <= c < 0x110000)
            prev = now
    return [chr(cp) for cp in sorted(points) if not 0xD800 <= cp <= 0xDFFF]


def context_strings() -> list[str]:
    strings = []
    for ch in edge_points():
        for base in BASES:
            strings.append(base + ch)
            strings.append(ch + base)
            strings.append(base + ch + base)
    strings += [f"x{ch}" for ch in ("\n", "\r", "\u2028", "\u0085")] + ["x\n", "x\n\n", "\nx", "x\r\n", "", "x"]
    # JS picks a separate translation for text without characters >= U+0080: every ASCII pair and triple.
    ascii_chars = [chr(i) for i in range(128)]
    strings += [a + b for a in ascii_chars for b in ascii_chars]
    strings += [a + b + c for a in "ax _\n\t\x1c" for b in ascii_chars for c in "bx _\n\x1f"]
    return strings


def expected_match(patterns: list[str], strings: list[str]) -> list[str]:
    out = []
    for pattern in patterns:
        rx = re.compile(pattern)
        out.append("".join("1" if rx.search(text) else "0" for text in strings))
    return out


def compare(label: str, name: str, cases: list[str], want: list, got: list) -> int:
    bad = [(case, w, g) for case, w, g in zip(cases, want, got) if w != g]
    print(f"  {label}: {len(cases)} kasus, {len(bad)} selisih")
    for case, w, g in bad[:6]:
        print(f"    {case!r}: Python={w!r} {name}={g!r}")
    return len(bad)


def main() -> int:
    quick = "--quick" in sys.argv
    meta = re.search(r'python: "([^"]+)", unicode: "([^"]+)"', (WAFFLE / "engines/js/src/py/data.js").read_text(encoding="utf-8"))
    if not meta:
        print("META tidak ditemukan di pydata.js")
        return 2
    if meta.group(2) != unicodedata.unidata_version:
        # Tables from another Unicode version cannot be compared with this Python: not a failure of the engines.
        print(f"dilewati: tabel dibuat dari Python {meta.group(1)} / Unicode {meta.group(2)}, Python ini memakai Unicode {unicodedata.unidata_version}.")
        print("Jalankan dengan Python yang menjalankan v3, atau buat ulang tabel: python3 -I tools/gen_pydata.py")
        return 3
    lower = lower_cases(quick)
    unesc = unescape_cases(quick)
    strips = strip_cases(quick)
    unquotes = unquote_cases(quick)
    norms = norm_cases(quick)
    want_norm = [py_norm(x) for x in norms]
    want_norm_sql = [py_norm_sql(x) for x in norms]
    want_norm_sql_moved = [py_norm_sql_moved(x) for x in norms]
    shells = norms + shell_cases()
    want_norm_shell = [py_norm_shell(py_norm(x)) for x in shells]
    every = code_points()
    context = context_strings()
    want_lower = [x.lower() for x in lower]
    want_unesc = [html.unescape(x) for x in unesc]
    want_strip = [x.strip() for x in strips]
    want_unquote = [unquote_plus(x) for x in unquotes]
    want_simple = expected_match(SIMPLE, every)
    want_context = expected_match(CONTEXT, context)
    failures = 0
    for name in ("js", "php"):
        print(name)
        got = run_list(name, "lower", lower)
        if got is None:
            return 2
        failures += compare("lower", name, lower, want_lower, got)
        got = run_list(name, "unescape", unesc)
        if got is None:
            return 2
        failures += compare("unescape", name, unesc, want_unesc, got)
        got = run_list(name, "strip", strips)
        if got is None:
            return 2
        failures += compare("strip", name, strips, want_strip, got)
        got = run_list(name, "unquote", unquotes)
        if got is None:
            return 2
        failures += compare("unquote", name, unquotes, want_unquote, got)
        got = run_list(name, "norm", norms)
        if got is None:
            return 2
        failures += compare("norm", name, norms, want_norm, got)
        got = run_list(name, "norm_sql", norms)
        if got is None:
            return 2
        failures += compare("norm_sql", name, norms, want_norm_sql, got)
        got = run_list(name, "norm_sql_moved", norms)
        if got is None:
            return 2
        failures += compare("norm_sql_moved", name, norms, want_norm_sql_moved, got)
        got = run_list(name, "norm_shell", shells)
        if got is None:
            return 2
        failures += compare("norm_shell", name, shells, want_norm_shell, got)
        for label, patterns, strings, want in (("match/semua titik kode", SIMPLE, every, want_simple), ("match/konteks batas", CONTEXT, context, want_context)):
            have = run_match(name, patterns, strings)
            if have is None:
                return 2
            bad = 0
            for pattern, w, h in zip(patterns, want, have):
                diff = [i for i, (a, b) in enumerate(zip(w, h)) if a != b]
                bad += len(diff)
                if diff:
                    print(f"    {label} {pattern!r}: {len(diff)} selisih, mis. {[strings[i] for i in diff[:4]]!r}")
            print(f"  {label}: {len(patterns)} pola x {len(strings)} string, {bad} selisih")
            failures += bad
    return 1 if failures else 0


if __name__ == "__main__":
    raise SystemExit(main())
