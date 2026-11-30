"""Diferensial TIAP ATURAN: pola v3 di Python vs aturan yang dikirim paket di mesin JS dan PHP.

check_v3.py membandingkan label akhir; label bisa menutupi selisih (ambang skor, aturan lain yang sama-sama
menyala). Di sini setiap aturan dijalankan SENDIRIAN: untuk tiap dari 159 aturan, tools/rulegen.py membangun string
dari struktur pola itu (kasus cocok) dan mengubahnya sedikit (kasus hampir cocok, tetangga kiri/kanan untuk \\b,
spasi dan huruf Unicode); Python (`rx.search` dari v3 asli, BUKAN teks yang ada di paket) menentukan jawabannya, dan
aturan di paket (setelah ditulis ulang bila perlu) di JS dan PHP harus menjawab sama untuk setiap string.

Pemakaian: python3 -I tools/check_rules.py [folder_v3] [--per-rule 700] [--seed N] [--engine js|php]
           python3 -I tools/check_rules.py --manifest [--per-rule N] ...        (CI: tanpa v3)
Status keluar: 0 semua sama dan tiap aturan punya cukup kasus cocok, 1 ada selisih, 2 v3 tidak ditemukan,
3 ada aturan yang pembangkitnya gagal menghasilkan kasus cocok (cakupan kurang, bukan selisih).

--manifest: pola Python yang menjadi jawaban diambil dari salinan terkunci fixtures/v3-rules.json (tools/v3rules.py),
bukan dari v3. Salinan itu direkam dari v3 asli dan `check_parity.py <folder_v3>` memastikan salinan tidak basi, jadi hasilnya
sama dengan menjalankan v3 (string yang dibangkitkan dan jawabannya identik untuk seed yang sama); itu yang membuat gerbang ini
bisa jalan di CI. Bahwa teks aturan di paket = salinan itu dijaga `check_parity.py --manifest`.
"""
from __future__ import annotations

import argparse
import json
import random
import subprocess
import sys
from pathlib import Path

TOOLS = Path(__file__).resolve().parent
WAFER = TOOLS.parent
sys.path.insert(0, str(TOOLS))
import rulegen  # noqa: E402
import v3rules  # noqa: E402

MIN_POSITIVE = 8
# Karakter teks per panggilan probe. Satu JSON berisi semua string (±1,1 juta pada --per-rule 6500) membuat PHP dengan
# memory_limit 64M fatal dan hanya lolos di 128M dengan sisa tipis; per panggilan sekecil ini cukup di 32M.
BATCH_CHARS = 2_000_000


def rules_from_v3(folder: Path):
    """(id, rx) menurut urutan v3, dari v3 yang hidup."""
    v3 = v3rules.load_v3(folder)
    return [(f"{cls}.{name}", rx) for cls in v3.ORDER for name, (rx, _weight, _view) in v3.FEATURES[cls].items()]


def collect(rules, per_rule: int, seed: int):
    items = []
    stats = {}
    for rule_id, rx in rules:
        rnd = random.Random(f"{seed}:{rule_id}")
        gen = rulegen.Generator(rx.pattern, rnd)
        seen: dict[str, bool] = {}

        def consider(text: str) -> None:
            if text not in seen and len(text) <= 3000:
                seen[text] = rx.search(text) is not None

        for _ in range(per_rule // 3):
            text = gen.sample()
            consider(text)
            for mutant in gen.mutants(text, 3):
                consider(mutant)
        # a second pass around what matched: neighbours of positives are where dialect differences hide
        positives = [t for t, hit in seen.items() if hit]
        rnd.shuffle(positives)
        for text in positives[: per_rule // 6]:
            for mutant in gen.mutants(text, 4):
                consider(mutant)
        pos = [t for t, hit in seen.items() if hit]
        neg = [t for t, hit in seen.items() if not hit]
        rnd.shuffle(pos)
        rnd.shuffle(neg)
        texts = pos[: per_rule // 2 + per_rule // 4] + neg[: per_rule // 2]
        items.append({"id": rule_id, "texts": texts, "expect": "".join("1" if rx.search(t) else "0" for t in texts)})
        stats[rule_id] = (len(pos), len(neg))
    return items, stats


def batches(items) -> list[list[tuple[int, list[str]]]]:
    """Bagi seluruh string menjadi panggilan probe berisi paling banyak BATCH_CHARS karakter.

    Satu aturan bisa tersebar di beberapa panggilan; urutan string per aturan dijaga. Satu panggilan = daftar
    (indeks aturan, teks)."""
    calls: list[list[tuple[int, list[str]]]] = []
    current: list[tuple[int, list[str]]] = []
    used = 0
    for index, item in enumerate(items):
        piece: list[str] = []
        for text in item["texts"]:
            if used + len(text) > BATCH_CHARS and (piece or current):
                if piece:
                    current.append((index, piece))
                    piece = []
                calls.append(current)
                current, used = [], 0
            piece.append(text)
            used += len(text)
        if piece:
            current.append((index, piece))
    if current:
        calls.append(current)
    return calls


def run(engine: str, items) -> list[str] | None:
    """Jawaban probe per aturan (satu string "0"/"1" per teks), disambung dari beberapa panggilan kecil."""
    command = {"js": ["node", str(WAFER / "engines/js/probe/rules.mjs")], "php": ["php", str(WAFER / "engines/php/probe/rules.php")]}[engine]
    bits = [""] * len(items)
    for call in batches(items):
        payload = {"mode": "match", "items": [{"id": items[index]["id"], "texts": texts} for index, texts in call]}
        done = subprocess.run(command, input=json.dumps(payload), capture_output=True, text=True, encoding="utf-8", check=False)
        if done.returncode != 0:
            print(f"{engine} gagal (kode {done.returncode}): {(done.stderr.strip() or done.stdout.strip() or '(tidak ada keluaran)')[:600]}")
            return None
        got = json.loads(done.stdout)
        if len(got) != len(call) or any(len(answer) != len(texts) for answer, (_, texts) in zip(got, call)):
            print(f"{engine}: jawaban probe tidak sesuai dengan masukan ({len(got)} jawaban untuk {len(call)} aturan)")
            return None
        for (index, _), answer in zip(call, got):
            bits[index] += answer
    return bits


def main() -> int:
    parser = argparse.ArgumentParser()
    parser.add_argument("folder", nargs="?", default=str(WAFER.parent))
    parser.add_argument("--manifest", action="store_true", help="pola Python dari fixtures/v3-rules.json; v3 tidak diperlukan")
    parser.add_argument("--per-rule", type=int, default=700)
    parser.add_argument("--seed", type=int, default=20261124)
    parser.add_argument("--engine", choices=["js", "php"], action="append")
    args = parser.parse_args()
    if args.manifest:
        if not v3rules.MANIFEST.is_file():
            print("fixtures/v3-rules.json tidak ada")
            return 2
        rules = v3rules.compiled(v3rules.read())
        print("pola Python: salinan terkunci fixtures/v3-rules.json")
    else:
        folder = Path(args.folder).resolve()
        if not (folder / "deteksi_luas_v3.py").is_file():
            print(f"deteksi_luas_v3.py tidak ada di {folder}")
            return 2
        rules = rules_from_v3(folder)
    items, stats = collect(rules, args.per_rule, args.seed)
    total = sum(len(i["texts"]) for i in items)
    print(f"{len(items)} aturan, {total} string ({sum(p for p, _ in stats.values())} cocok / {sum(n for _, n in stats.values())} tidak cocok yang ditemukan)")
    thin = sorted((rid, p) for rid, (p, _) in stats.items() if p < MIN_POSITIVE)
    failed = False
    for engine in args.engine or ["js", "php"]:
        got = run(engine, items)
        if got is None:
            return 2
        bad = 0
        for item, bits in zip(items, got):
            if bits == item["expect"]:
                continue
            bad += 1
            index = next(i for i, (a, b) in enumerate(zip(bits, item["expect"])) if a != b)
            print(f"  {engine} {item['id']}: Python={item['expect'][index]} {engine}={bits[index]} teks={item['texts'][index]!r}")
            if bad >= 10:
                break
        diffs = sum(1 for item, bits in zip(items, got) if bits != item["expect"])
        print(f"{engine}: {diffs} aturan dengan selisih dari {len(items)}")
        failed = failed or bool(diffs)
    if thin:
        print(f"PERINGATAN: {len(thin)} aturan dengan kurang dari {MIN_POSITIVE} kasus cocok: " + ", ".join(f"{r}({p})" for r, p in thin))
    if failed:
        return 1
    return 3 if thin else 0


if __name__ == "__main__":
    raise SystemExit(main())
