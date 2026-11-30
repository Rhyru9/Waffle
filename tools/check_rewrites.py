"""Bukti kesetaraan untuk tools/rewrites.py (hanya stdlib).

Untuk tiap entri: semua string sampai panjang 5 dari 8 token pertama dan 150.000 string acak
(<= 40 token dari seluruh alfabet) harus memberi hasil search() yang sama pada pola sumber dan
padanannya. Padanan juga harus selesai < 1 detik pada masukan patologis 20.000 unit, dan
perbandingan harus punya cukup kasus positif (agar tidak lulus hanya karena keduanya selalu False).
Pakai --quick untuk jalan cepat (panjang <= 4, 8.000 acak). Keluar dengan status 1 bila ada selisih, kasus positif kurang, ada entri tanpa alfabet, atau ada
alfabet tanpa entri.
"""
from __future__ import annotations

import itertools
import random
import re
import sys
import time
from pathlib import Path

sys.path.insert(0, str(Path(__file__).resolve().parent))
from rewrites import REWRITES  # noqa: E402

WS = ["\n", " ", "\t", "\r", "\u2028", "\x85", "\x1c", "\u00a0"]
CHAIN_HEAD = [";", "&", "&&", "|", "||", "`", "$(", "'", ")"]
CMD = ["ls", "id", "cat", "sh", "php", "echo", "python3", "rm", "ps", "dir", "hostname"]
CMD_TAIL = ["-a", "-l", "/x", "~", "a", "1", ".", "1.2.", "http://", "c:\\", "$", '"']

# Tujuh/delapan token pertama dipakai untuk pencacahan lengkap, seluruhnya untuk uji acak.
TOKENS = {
    "cmdi.chain": ["\n", " ", ";", "&", "ls", "-a", "|", "\t", "id", "cat", "/x", "&&", "||", "`", ")", "'", "\r", "1.2.", "http://", "x", "$"],
    "cmdi.chain2": ["\n", " ", ";", "&", "ls", "-a", "|", "\t", "id", "rm", "/x", "&&", "||", "`", ")", "'", "\r", "c:\\", "dir", "x", "$"],
    "cmdi.sleep": ["\n", " ", ";", "&", "sleep", "1", "\t", "|", "&&", "||", "\r", "x", "\u2028"],
    "cmdi.sleep_cmd": ["\n", " ", ";", "`", "sh -c '", "sleep", "timeout", "1", "/bin/", "\t", "&", "|", "\r", "x", "sh", "-c", "'", '"'],
    "cmdi.bare_win": ["\n", " ", "net ", "user", "ipconfig /", "all", "tasklist", "$(", ";", "\t", "`", "&", "|", "\r", "reg add", ' "hk', "systeminfo", "x"],
    "cmdi.bare_unix": ["\n", " ", "cat /", "etc", "which ", "nc", "uname -", "a", "ifconfig", "$(", ";", "\t", "`", "&", "|", "\r", "netstat -", "x"],
    "cmdi.bare_ls": ["\n", " ", "ls -", "a", "$(", ";", "\t", "`", "&", "|", "\r", "x", "ls"],
    "sqli.union": ["union", " ", "select", "all", "distinct", "null", "1", "@@", "a", "(", "from", ",", "\n", "\t", "\u00a0", "'", "*", ".", "x", "\x1c", "union select ", " union all select ", "select ", " from ", "a, ", "x(", "@@version", "union  select\n", "null,", "union\n"],
    "sqli.cmp_generic": ["and", "or", " ", "(", "1", "=", "<>", "<", "like", "select", "'", '"', "a", "\n", "rlike", "regexp", "!=", ">=", "x", "\u00a0", "and 1=", "or (1", " select ", "and\n(", "1 like ", "= (", "x("],
    "sqli.cmp_str": ["and", "or", " ", "(", "'", '"', "a", "=", "like", "rlike", "\n", "1", "regexp", "x", "\u00a0", "and 'a'='", "or \"", "'a'", "='", " like ", "and (", "''", "''='", "or\n('"],
    "sqli.rlike_select": ["rlike", "regexp", " ", "(", "select", "\n", "x", "\t", "\u00a0", "a", "1"],
    "xss.css_expr": ["url", "expression", "behavior", "(", " ", "'", '"', "javascript", "\n", "x", "a", ":", "\u00a0"],
    # batas 40 diuji dengan potongan 20/21/40/41 spasi dan baris baru
    "crlf.crlf_split": ["\n", " ", "\r", "<", "http/1", "\t", "x", "\u00a0", ".1", "1", "200", "\x1c", " " * 20, " " * 21, "\n" * 20, "\n" * 21, " " * 40, " " * 41, "\r\n" * 20, "\n" * 40, "\n" * 41, "http/1.1 ", "a"],
    # pengulangan 255 menuntut potongan panjang: 100+155, 54+201 dan 254+1 jatuh tepat di batas
    "fuzz.overflow": ["a" * 100, "a" * 155, "a" * 54, "a" * 201, "a" * 254, "a", "b", "\n", "\u00e9", " ", "bb", "a" * 256],
    "graphql.gql_op": ["{", " ", "a", "b", "(", ")", "\n", "query", "$", "}", "\t", ",", ":", '"', "!", "mutation", "x", "é", "-"],
}

# Masukan patologis: (nama, fungsi n -> teks)
STRESS = [
    ("newline", lambda n: "\n" * n + "x"),
    ("spasi+newline", lambda n: " \n" * n + "x"),
    ("newline+spasi", lambda n: "\n " * n + "x"),
    ("newline lalu spasi panjang", lambda n: "\n" + " " * n + "x"),
    ("; lalu spasi panjang", lambda n: ";" + " " * n + "x"),
    ("; ls spasi", lambda n: ";ls" + " " * n + "x"),
    ("(;ls )*", lambda n: ";ls " * n + "x"),
    ("\\nls* ", lambda n: "\nls " * n + "x"),
    ("{a+", lambda n: "{a" + "a" * n),
    ("aaa...a", lambda n: "a" * n),
    ("(a*254 b)*", lambda n: ("a" * 254 + "b") * (n // 255 + 1)),
    ("(a*255 b)*", lambda n: ("a" * 255 + "b") * (n // 256 + 1)),
    ("{ a b c", lambda n: "{a" + " b" * n),
    ("& spasi", lambda n: "& " * n + "x"),
    ("and spasi", lambda n: "and" + " " * n + "x"),
    ("or ( spasi", lambda n: "or(" + " " * n + "x"),
    ("and 1= ( spasi", lambda n: "and 1=(" + " " * n + "x"),
    ("and 1 = spasi", lambda n: "and 1=" + " " * n + "x"),
    ("and ' ' = spasi", lambda n: "and 'a'=" + " " * n + "x"),
    ("and ((((", lambda n: "and " + "(" * n + "x"),
    ("rlike spasi", lambda n: "rlike" + " " * n + "x"),
    ("url( spasi", lambda n: "url(" + " " * n + "x"),
    ("url(' spasi", lambda n: "url('" + " " * n + "x"),
    ("union select spasi", lambda n: "union select" + " " * n + "x"),
    ("union select \\n", lambda n: "union select " + "\n " * (n // 2) + "x"),
    ("union select a,a,", lambda n: "union select " + "a," * (n // 2) + "x"),
    ("union spasi select", lambda n: "union" + " " * n + "select x"),
]


def main(argv: list[str]) -> int:
    quick = "--quick" in argv
    max_len = 4 if quick else 5
    random_count = 8_000 if quick else 150_000
    rng = random.Random(20261121)
    failures = 0
    missing = set(REWRITES) ^ set(TOKENS)
    if missing:
        print("alfabet dan REWRITES tidak sama:", sorted(missing))
        return 1
    for rule_id, (source, replacement) in REWRITES.items():
        tokens = TOKENS[rule_id]
        old, new = re.compile(source), re.compile(replacement)
        small = tokens[:8]
        checked = positives = 0
        bad = 0

        def compare(text: str) -> None:
            nonlocal checked, positives, bad
            checked += 1
            a, b = bool(old.search(text)), bool(new.search(text))
            positives += a
            if a != b:
                bad += 1
                if bad <= 3:
                    print(f"{rule_id}: BEDA pada {text!r} (v3={a}, baru={b})")

        for length in range(0, max_len + 1):
            for combo in itertools.product(small, repeat=length):
                compare("".join(combo))
        for _ in range(random_count):
            compare("".join(rng.choice(tokens) for _ in range(rng.randint(0, 40))))
        worst = 0.0
        worst_name = ""
        for name, build in STRESS:
            text = build(20_000)
            start = time.perf_counter()
            new.search(text)
            elapsed = time.perf_counter() - start
            if elapsed > worst:
                worst, worst_name = elapsed, name
        ok = bad == 0 and worst < 1.0 and positives >= (40 if quick else 200)
        failures += 0 if ok else 1
        print(
            f"{rule_id}: {checked} string, {positives} positif, {bad} beda, "
            f"terburuk {worst * 1000:.0f} ms ({worst_name}) -> {'ok' if ok else 'GAGAL'}"
        )
    return 1 if failures else 0


if __name__ == "__main__":
    raise SystemExit(main(sys.argv))
