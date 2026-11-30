"""Cari aturan yang melambat lebih dari linear (ReDoS) di mesin JS dan PHP, per aturan.

Untuk tiap dari 159 aturan: bentuk masukan jahat dari pola itu sendiri (rulegen.py: contoh yang cocok diulang,
tiap karakter yang muncul di contoh diulang, awalan cocok + sampah) pada panjang 4.000, 8.000, 16.000, 32.000.
Satu bentuk masuk daftar temuan bila waktunya naik tidak linear (waktu(2N)/waktu(N) >= 3 dengan waktu(2N) >= 25 ms)
atau melewati 400 ms pada panjang <= 32.000. Bentuk yang sudah lambat tidak dicoba pada ukuran lebih besar, jadi
satu aturan buruk tidak menahan seluruh pemeriksaan. Tiap temuan dicoba juga di Python (`rx.search` dari v3): bila
Python sama-sama tidak linear pada teks itu, temuan itu DIWARISI dari v3 (dicatat, tidak menggagalkan); hanya temuan
yang tidak ada di Python yang menggagalkan.

Keluarga bentuk "potongan*n + penutup" (revisi 4.3). Bentuk di atas tidak memicu pola yang kuadratik karena tiap titik awal
memindai ke depan dan baru gagal di ujung teks (`[^\\s'"]+\\.php` dari tiap `ftp://`, rantai `-opsi ` dari tiap `powershell`):
pola seperti itu hanya kuadratik bila teksnya berakhir dengan satu karakter yang hampir melengkapi cocokan (".", NUL, spasi,
...). Karena itu tiap aturan juga dicoba dengan potongan contoh diulang lalu satu penutup dari TAILS; namanya `sampleN/2*+'.'`.
Tanpa keluarga ini tiga aturan kuadratik v3 (sqli.union, cmdi.ps_enc, traversal.rfi_script_url) lolos dari alat ini.
Batasnya: pengukuran ini pada ATURAN, bukan pipeline. norm() memadatkan spasi dan mengubah teks sebelum aturan melihatnya,
jadi aturan yang kuadratik pada spasi mentah (cmdi.chain2) tidak terjangkau lewat pipeline; sebaliknya teks non-ASCII membuat
mesin JS memakai terjemahan penuh yang lebih lambat (lihat engines/js/src/py/dialect.js). Angka biaya terburuk pada pipeline
penuh ada di docs/COVERAGE.md.

Tiga hal yang dijaga alat ini (semuanya pernah salah di revisi 4):
  * Deterministik. Bentuk masukan hanya bergantung pada --seed dan pola v3, tidak pada PYTHONHASHSEED (yang tidak
    bisa diatur di bawah `python3 -I`, karena -I berarti -E). Jumlah bentuk dan "sidik jari" bentuk dicetak di baris
    pertama; dua mesin dengan Python sama harus mencetak yang sama. Waktu tentu tetap bergantung pada mesin.
  * Ringan memori. Masukan dikirim ke probe dalam batch berisi paling banyak BATCH_CHARS karakter, bukan satu
    JSON ratusan MB, sehingga PHP dengan memory_limit bawaan 128M cukup.
  * Tahan derau. Tiap putaran mengukur ulang semua bentuk dan nilai yang dipakai adalah MEDIAN dari --repeat putaran
    (bawaan 3), putaran dipisah waktunya, sehingga satu lonjakan sesaat tidak menjadi temuan.

Mode besar (--large). Panjang 4.000-32.000 tidak melihat apa yang baru muncul pada teks besar: di PHP, PCRE JIT kehabisan
tumpukan pada beberapa ratus ribu karakter dan preg_match mengembalikan galat (Preg melemparnya), dan di JS regex yang
tampak linear bisa berubah di atas ~0,5 MB. --large menjalankan 4 bentuk per aturan (contoh*, contoh+' ', 'a '*, '(1'*) pada
131.072, 262.144, 524.288, 1.048.576 karakter, dengan batas keras 2.000 ms dan satu putaran (--repeat). Teks yang membuat
mesin MELEMPAR dicatat sebagai temuan (probe melaporkan -1), dan temuan yang juga tidak linear di Python v3 tetap
dicatat sebagai warisan. Beberapa menit per mesin; bukan bagian CI.

Batas yang perlu diketahui (diukur, bukan dijanjikan): satu nilai masukan ke pipeline PENUH di PHP dengan memory_limit 128M
(bawaan CLI) praktis sampai ~6-8 MB, karena `%XX` berulang memakai memori ~26x ukuran teks; JS tidak punya batas sekeras itu.
Karena itu penyaring di depan (batas ukuran badan permintaan, bukan di paket ini) tetap perlu. Lihat docs/COVERAGE.md.

Pemakaian:
  python3 -I tools/check_perf.py [folder_v3] [--engine js|php] [--repeat N] [--seed N] [--large]
  python3 -I tools/check_perf.py --manifest [...]            pola dari fixtures/v3-rules.json (tanpa v3)
  python3 -I tools/check_perf.py [folder_v3] --plan-only     cetak jumlah dan sidik jari bentuk masukan, tanpa mesin
  python3 -I tools/check_perf.py --self-test                 uji determinisme dan batching; tidak perlu v3
Status keluar: 0 bersih (mungkin ada temuan warisan v3), 1 ada aturan lambat yang bukan warisan v3 (atau self-test
gagal), 2 v3 tidak ditemukan / probe gagal.
"""
from __future__ import annotations

import argparse
import hashlib
import json
import os
import random
import re
import statistics
import subprocess
import sys
import time
from pathlib import Path

TOOLS = Path(__file__).resolve().parent
WAFER = TOOLS.parent
sys.path.insert(0, str(TOOLS))
import rulegen  # noqa: E402
import v3rules  # noqa: E402

SIZES = [4000, 8000, 16000, 32000]
LARGE_SIZES = [131072, 262144, 524288, 1048576]
LARGE_SHAPES = ("sample0*", "sample0+' '", "'a '*", "'(1'*")
LARGE_HARD_MS = 2000.0
ERROR_MS = -1.0  # what the probes report for a text on which the engine raised
# Limits that are KNOWN and documented (README, "Batas yang diketahui"; docs/COVERAGE.md): engine -> rule -> the smallest size at
# which the engine is known to throw on the --large shape. PHP gives PCRE's JIT a stack of 192 KB; Preg::matches repeats a match
# that exhausted it by the interpreter, which gets as far as 262,144 characters on these two rules before the interpreter's own
# recursion limit (pcre.recursion_limit, 100,000) ends it. Python and V8 have no such limit. A finding at a SMALLER size, or on
# any other rule, still fails this tool; a known one is listed but does not.
KNOWN_LIMITS = {"php": {"cmdi.ps_enc": 524288, "fuzz.fmtstr": 524288}}
HARD_MS = 400.0
RATIO = 3.0
RATIO_MIN_MS = 25.0
REPEATS = 3
PY_REPEATS = 5
# Batas karakter teks per panggilan probe. JSON-nya paling banyak ~6x ini bila semua karakter non-ASCII (\uXXXX), dan
# PHP menyimpan beberapa salinan; 4 juta karakter muat jauh di bawah 128M.
BATCH_CHARS = 4_000_000
# Penutup untuk bentuk (potongan*n + penutup): karakter yang biasanya hampir, tapi tidak, melengkapi sebuah cocokan.
TAILS = ("\x00", ".", " ", "/", ";")
DANGER = [" ", "a", "1", "(", ")", "'", '"', "\n", "\t", "-", "/", "*", ";", "%", "\\", "=", "<", ">", "{", "}", "[", "]", ".", ",", ":", "$", "é", "٣", "\xa0"]
# Pola contoh untuk --self-test: cabang, kelas, pengulangan, kelompok; sengaja banyak contoh dengan panjang sama.
SELF_PATTERNS = [
    r"(?:select|union|insert)\s+(?:all\s+)?\w+",
    r"\b(?:alert|prompt|confirm)\s*\(",
    r"[a-z]{2,4}\d{1,3}(?:ab|cd|ef)",
    r"<(?:script|img|svg)[^>]{0,10}>",
    r"(?:%[0-9a-f]{2}){2,3}",
    r"(?i)\bfoo(?:bar|baz|qux)?\b",
    r"(?:a|b|c|d)(?:x|y|z)\d",
]


def shapes(rule_id: str, rx, seed: int) -> dict[str, "str | tuple[str, str]"]:
    """Bentuk masukan jahat untuk satu aturan. Urutan hasil hanya bergantung pada (seed, rule_id, pola)."""
    rnd = random.Random(f"{seed}:{rule_id}")  # seed str -> sha512, tidak bergantung PYTHONHASHSEED
    gen = rulegen.Generator(rx.pattern, rnd)
    pool = list(dict.fromkeys(gen.sample() for _ in range(60)))  # buang kembar, urutan = urutan pembangkitan (bukan set)
    # (panjang, teks): contoh dengan panjang sama punya urutan tetap, bukan urutan hash
    positives = sorted((t for t in pool if rx.search(t) and 0 < len(t) < 200), key=lambda t: (len(t), t))[:6]
    out: dict[str, str] = {}
    for i, text in enumerate(positives):
        out[f"sample{i}*"] = text
        out[f"sample{i}+' '"] = text + " "
        out[f"sample{i}/2*"] = text[: max(1, len(text) // 2)]
    chars = {ch for text in positives for ch in text}
    for ch in sorted(chars | set(DANGER), key=ord):  # himpunan karakter tunggal: urutan ord = urutan total
        out[f"{ch!r}*"] = ch
    out["'a '*"] = "a "
    out["'1,'*"] = "1,"
    out["'(1'*"] = "(1"
    seen: set[tuple[str, str]] = set()
    for i, text in enumerate(positives[:3]):
        for cut_name, cut in (("/2", text[: max(1, len(text) // 2)]), ("-1", text[:-1]), ("", text)):
            for tail in TAILS:
                if cut and (cut, tail) not in seen:
                    seen.add((cut, tail))
                    out[f"sample{i}{cut_name}*+{tail!r}"] = (cut, tail)
    return out


def make_text(shape, size: int) -> str:
    """The text of `size` characters for a shape: a unit repeated, or (unit, tail): the unit repeated and then the tail."""
    unit, tail = (shape, "") if isinstance(shape, str) else shape
    return (unit * (size // len(unit) + 1))[: max(0, size - len(tail))] + tail


def fingerprint(plan: dict[str, dict]) -> str:
    """Sidik jari seluruh rencana (id aturan, nama dan isi tiap bentuk, urutan dihitung)."""
    digest = hashlib.sha256()
    for rid, shp in plan.items():
        digest.update(b"\x00R" + rid.encode("utf-8"))
        for name, shape in shp.items():
            unit, tail = (shape, None) if isinstance(shape, str) else shape
            digest.update(b"\x00N" + name.encode("utf-8", "surrogatepass") + b"\x00T" + unit.encode("utf-8", "surrogatepass"))
            if tail is not None:
                digest.update(b"\x00L" + tail.encode("utf-8", "surrogatepass"))
    return digest.hexdigest()[:12]


def python_superlinear(rx, shape, repeats: int = REPEATS) -> bool:
    """Does the v3 pattern itself grow faster than linearly on this text (8,000 -> 16,000 characters)? Median of `repeats`, at
    least PY_REPEATS: a verdict "yes" files an engine finding under "inherited" and a wrong "yes" hides it (a single cold run
    once called three linear rules quadratic)."""
    repeats = max(repeats, PY_REPEATS)
    spent = []
    for size in (8000, 16000):
        text = make_text(shape, size)
        runs = []
        for _ in range(repeats):
            start = time.perf_counter()
            rx.search(text)
            runs.append((time.perf_counter() - start) * 1000)
        spent.append(statistics.median(runs))
    return spent[1] >= 10.0 and spent[1] / max(spent[0], 0.01) >= 2.5


def probe(engine: str, items):
    """Satu panggilan probe (satu proses) untuk satu batch kecil; None bila probe gagal."""
    command = {"js": ["node", str(WAFER / "engines/js/probe/rules.mjs")], "php": ["php", str(WAFER / "engines/php/probe/rules.php")]}[engine]
    payload = {"mode": "time", "items": items}
    done = subprocess.run(command, input=json.dumps(payload), capture_output=True, text=True, encoding="utf-8", check=False)
    if done.returncode != 0:
        detail = (done.stderr.strip() or done.stdout.strip() or "(tidak ada keluaran)")[:600]
        print(f"{engine} gagal (kode {done.returncode}): {detail}")
        return None
    return json.loads(done.stdout)


def timings(engine: str, size: int, entries: list[tuple[str, "str | tuple[str, str]"]], repeats: int = REPEATS) -> list[float] | None:
    """Waktu (ms) tiap (id aturan, bentuk) pada panjang `size`, dalam urutan `entries`.

    Teks disusun per batch (paling banyak BATCH_CHARS karakter) supaya tidak ada JSON raksasa; seluruh batch diukur
    `repeats` kali sebagai putaran penuh yang terpisah, lalu diambil median per teks.
    """
    step = max(1, BATCH_CHARS // size)
    runs: list[list[float]] = []
    for _ in range(repeats):
        ms: list[float] = []
        for start in range(0, len(entries), step):
            part = entries[start : start + step]
            items: list[dict] = []
            for rid, base in part:
                text = make_text(base, size)
                if items and items[-1]["id"] == rid:
                    items[-1]["texts"].append(text)
                else:
                    items.append({"id": rid, "texts": [text]})
            got = probe(engine, items)
            if got is None:
                return None
            flat = [value for per_item in got for value in per_item]
            if len(flat) != len(part):
                print(f"{engine}: probe mengembalikan {len(flat)} waktu untuk {len(part)} teks")
                return None
            ms.extend(flat)
        runs.append(ms)
    # one failed run is a failure: a median of (-1, 5, 5) must not hide that the engine raised on this text
    return [ERROR_MS if min(column) < 0 else statistics.median(column) for column in zip(*runs)]


def synthetic_plan(seed: int) -> dict[str, dict]:
    return {f"self.p{i}": shapes(f"self.p{i}", re.compile(pattern), seed) for i, pattern in enumerate(SELF_PATTERNS)}


def self_test() -> int:
    """Uji tanpa v3 dan tanpa mesin: (1) bentuk sama di semua PYTHONHASHSEED, (2) batching menjaga urutan dan batas."""
    me = str(Path(__file__).resolve())
    digests: dict[str, str] = {}
    for hash_seed in ("0", "1", "2", "3", "4", "random"):
        # -s, bukan -I: -I menyiratkan -E sehingga PYTHONHASHSEED akan diabaikan dan ujinya sia-sia
        done = subprocess.run([sys.executable, "-s", me, "--synthetic-digest"], env={**os.environ, "PYTHONHASHSEED": hash_seed},
                              capture_output=True, text=True, encoding="utf-8", check=False)
        if done.returncode != 0:
            print(f"self-test: anak proses PYTHONHASHSEED={hash_seed} gagal: {done.stderr.strip()[:300]}")
            return 1
        digests[hash_seed] = done.stdout.strip()
    if len(set(digests.values())) != 1:
        print("self-test GAGAL: bentuk masukan berubah menurut PYTHONHASHSEED:")
        for hash_seed, digest in digests.items():
            print(f"  PYTHONHASHSEED={hash_seed}: {digest}")
        return 1
    print(f"self-test: bentuk sama di {len(digests)} nilai PYTHONHASHSEED ({next(iter(digests.values()))})")

    # batching: probe palsu mengembalikan kode huruf pertama tiap teks, jadi salah urut atau salah potong ketahuan
    calls: list[tuple[int, int]] = []
    real = globals()["probe"]

    def fake(engine, items):
        texts = [t for item in items for t in item["texts"]]
        calls.append((len(texts), sum(len(t) for t in texts)))
        return [[float(ord(t[0])) for t in item["texts"]] for item in items]

    globals()["probe"] = fake
    try:
        size = 32000
        entries = [(f"r{i // 7}", chr(65 + i % 26) + "x" * (i % 5)) for i in range(1000)]
        got = timings("js", size, entries, repeats=3)
    finally:
        globals()["probe"] = real
    expected = [float(ord(base[0])) for _, base in entries]
    per_round = -(-len(entries) // max(1, BATCH_CHARS // size))
    if got != expected:
        print("self-test GAGAL: urutan hasil batching tidak sama dengan urutan masukan")
        return 1
    if len(calls) != 3 * per_round or max(chars for _, chars in calls) > BATCH_CHARS:
        print(f"self-test GAGAL: {len(calls)} panggilan (harus {3 * per_round}), terbesar {max(c for _, c in calls)} karakter (batas {BATCH_CHARS})")
        return 1
    print(f"self-test: {len(entries)} teks x {size} karakter x 3 putaran = {len(calls)} panggilan, terbesar {max(c for _, c in calls)} karakter (batas {BATCH_CHARS})")

    # a text on which the engine raised (probe says -1) in ONE of the runs is an error, not the median of the runs
    rounds = iter([[5.0, 7.0, 9.0], [5.0, ERROR_MS, 9.0], [5.0, 7.0, 9.0]])

    def flaky(engine, items):
        return [[v] for v in next(rounds)]

    globals()["probe"] = flaky
    try:
        got = timings("js", 1000, [("a.x", "x"), ("b.x", "x"), ("c.x", "x")], repeats=3)
    finally:
        globals()["probe"] = real
    if got != [5.0, ERROR_MS, 9.0]:
        print(f"self-test GAGAL: satu putaran galat harus menghasilkan galat, bukan median: {got}")
        return 1
    print("self-test: satu putaran dengan galat mesin tetap galat (bukan median)")

    # make_text: a plain shape is the unit repeated to `size` characters, a (unit, tail) shape is the same ending in the tail, and the
    # tail is part of the fingerprint (two plans that differ only in a tail are different plans)
    if make_text("ab", 5) != "ababa" or make_text(("ab", "."), 7) != "ababab." or make_text(("abc", "\x00"), 10) != "abcabcabc\x00":
        print("self-test GAGAL: make_text menyusun teks yang salah")
        return 1
    if fingerprint({"r": {"s": ("x", ".")}}) == fingerprint({"r": {"s": ("x", ";")}}):
        print("self-test GAGAL: sidik jari tidak membedakan penutup")
        return 1
    print("self-test: make_text dan sidik jari memperlakukan penutup dengan benar")

    # the "cut*n + tail" family must find what it was added for: a pattern that is quadratic only when the text ends in a character
    # that almost completes a match (the shape of traversal.rfi_script_url). Timing, so a wrong "no" is retried; a quadratic is x4
    # per doubling against a threshold of x2.5, so a slow or busy machine does not change the verdict.
    quad = re.compile(r"\b(?:https?|ftp)://[^\s'\"]+\.(?:php|asp|jsp)\s*\??\s*(?:$|\x00)")
    plan = shapes("self.quadratic", quad, 20261124)
    tails = {name: shape for name, shape in plan.items() if isinstance(shape, tuple)}
    if not tails:
        print("self-test GAGAL: tidak ada bentuk 'potongan*n + penutup' untuk pola kuadratik")
        return 1
    found = any(python_superlinear(quad, shape) for _ in range(3) for shape in tails.values())
    if not found:
        print("self-test GAGAL: tidak ada bentuk yang menemukan pola kuadratik (rantai dengan penutup)")
        return 1
    print(f"self-test: pola kuadratik ditemukan oleh keluarga 'potongan*n + penutup' ({len(tails)} bentuk)")
    return 0


def main() -> int:
    parser = argparse.ArgumentParser()
    parser.add_argument("folder", nargs="?", default=str(WAFER.parent))
    parser.add_argument("--manifest", action="store_true", help="pola dari fixtures/v3-rules.json; v3 tidak diperlukan")
    parser.add_argument("--large", action="store_true", help=f"mode besar: {LARGE_SIZES[0]}..{LARGE_SIZES[-1]} karakter, 4 bentuk per aturan")
    parser.add_argument("--seed", type=int, default=20261124)
    parser.add_argument("--engine", choices=["js", "php"], action="append")
    parser.add_argument("--repeat", type=int, default=None, help=f"jumlah putaran pengukuran; median dipakai (bawaan {REPEATS}, 1 bila --large)")
    parser.add_argument("--plan-only", action="store_true", help="cetak jumlah dan sidik jari bentuk masukan lalu selesai")
    parser.add_argument("--self-test", action="store_true", help="uji determinisme dan batching tanpa v3 dan tanpa mesin")
    parser.add_argument("--synthetic-digest", action="store_true", help=argparse.SUPPRESS)
    args = parser.parse_args()
    if args.synthetic_digest:
        print(fingerprint(synthetic_plan(args.seed)))
        return 0
    if args.self_test:
        return self_test()
    repeat = args.repeat if args.repeat is not None else (1 if args.large else REPEATS)
    if repeat < 1:
        parser.error("--repeat harus >= 1")
    sizes = LARGE_SIZES if args.large else SIZES
    hard_ms = LARGE_HARD_MS if args.large else HARD_MS
    if args.manifest:
        if not v3rules.MANIFEST.is_file():
            print("fixtures/v3-rules.json tidak ada")
            return 2
        rules = v3rules.compiled(v3rules.read())
    else:
        folder = Path(args.folder).resolve()
        if not (folder / "deteksi_luas_v3.py").is_file():
            print(f"deteksi_luas_v3.py tidak ada di {folder}")
            return 2
        v3 = v3rules.load_v3(folder)
        rules = [(f"{cls}.{name}", rx) for cls in v3.ORDER for name, (rx, _w, _v) in v3.FEATURES[cls].items()]
    plan: dict[str, dict] = {}
    patterns: dict[str, object] = {}
    for rule_id, rx in rules:
        every = shapes(rule_id, rx, args.seed)
        plan[rule_id] = {name: every[name] for name in LARGE_SHAPES if name in every} if args.large else every
        patterns[rule_id] = rx
    total = sum(len(v) for v in plan.values())
    print(f"{len(plan)} aturan, {total} bentuk masukan (sidik jari {fingerprint(plan)}, seed {args.seed}), ukuran {sizes}, "
          f"median {repeat} putaran")
    if args.plan_only:
        return 0
    failed = False
    for engine in args.engine or ["js", "php"]:
        alive = {(rid, shape) for rid, shp in plan.items() for shape in shp}
        history: dict[tuple[str, str], list[float]] = {}
        worst = (0.0, "", "")
        for size in sizes:
            keys = [(rid, shape) for rid, shp in plan.items() for shape in shp if (rid, shape) in alive]
            if not keys:
                break
            got = timings(engine, size, [(rid, plan[rid][shape]) for rid, shape in keys], repeat)
            if got is None:
                return 2
            for (rid, shape), ms in zip(keys, got):
                history.setdefault((rid, shape), []).append(ms)
                if ms > worst[0]:
                    worst = (ms, rid, shape)
                if ms >= hard_ms or ms < 0:
                    alive.discard((rid, shape))
        findings = []
        for (rid, shape), series in history.items():
            reason = None
            if series[-1] < 0:
                reason = f"mesin melempar galat pada {sizes[len(series) - 1]} karakter"
            elif series[-1] >= hard_ms:
                reason = f"{series[-1]:.0f} ms pada {sizes[len(series) - 1]}"
            else:
                for i in range(1, len(series)):
                    if series[i] >= RATIO_MIN_MS and series[i - 1] > 0 and series[i] / series[i - 1] >= RATIO:
                        reason = f"{series[i - 1]:.1f} -> {series[i]:.1f} ms saat {sizes[i - 1]} -> {sizes[i]}"
                        break
            if reason:
                findings.append((rid, shape, reason))
        own = [f for f in findings if not python_superlinear(patterns[f[0]], plan[f[0]][f[1]], repeat)]
        inherited = sorted({f[0] for f in findings if f not in own})
        known = []
        if args.large:
            for f in list(own):
                limit = KNOWN_LIMITS.get(engine, {}).get(f[0])
                match = re.fullmatch(r"mesin melempar galat pada (\d+) karakter", f[2])
                if limit is not None and match and int(match.group(1)) >= limit:
                    own.remove(f)
                    known.append(f)
        print(f"{engine}: terlama {worst[0]:.1f} ms ({worst[1]} {worst[2]} pada panjang <= {sizes[-1]}); {len(own)} temuan baru di mesin, "
              f"{len(known)} batas yang sudah diketahui, {len(inherited)} aturan yang tidak linear juga di Python v3 (warisan)")
        for rid in inherited:
            print(f"  warisan v3: {rid} (Python juga tidak linear pada teks yang sama)")
        for rid, shape, reason in sorted(known):
            print(f"  batas diketahui {engine} {rid} [{shape}] {reason} (README: Batas yang diketahui)")
        for rid, shape, reason in sorted(own)[:25]:
            print(f"  {engine} {rid} [{shape}] {reason}")
        failed = failed or bool(own)
    return 1 if failed else 0


if __name__ == "__main__":
    raise SystemExit(main())
