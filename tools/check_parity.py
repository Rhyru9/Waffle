"""Cek paket aturan terhadap detektor v3 (deteksi_luas_v3.py), tanpa menjalankan detektor.

Pemakaian:
  python3 -I tools/check_parity.py [folder_v3]            lokal: paket == v3 sekarang, dan salinan terkunci == v3 sekarang
  python3 -I tools/check_parity.py --manifest             CI: paket == salinan terkunci fixtures/v3-rules.json (tanpa v3)
  python3 -I tools/check_parity.py [folder_v3] --record   rekam ulang salinan dari v3, kunci ulang, lalu cek paket
Bawaan folder = induk dari wafer/. Status keluar: 0 selaras, 1 ada selisih, 2 v3 tidak ditemukan.

Yang dicek (struktur v3 sama dengan yang dipakai export_rules.py: FEATURES[kelas][nama] =
(rx, bobot, view), _family, ORDER, TAU, REDIRECT_KEY):
  - urutan kelas di pack.json = ORDER (kelas tanpa aturan terekspor dilewati)
  - tiap aturan v3 ada di paket atau di `deferred`, dan tidak ada aturan lain di paket
  - id, family, bobot, view sama
  - teks pola = pola v3, atau pola v3 setelah escape kutip di dalam [] diubah (export_rules._portable),
    atau padanan yang terdaftar di tools/rewrites.py (hanya bila sumbernya sama dengan pola v3)
  - ambang = v3.TAU, redirectKey = v3.REDIRECT_KEY.pattern
  - flag tiap pola v3 = re.UNICODE saja (pack.json tidak membawa flag; re.I dkk. akan membuat paket diam-diam salah)
Yang TIDAK dicek: perilaku. Kesetaraan padanan dibuktikan oleh tools/check_rewrites.py; mesin vs pola oleh check_rules.py.
Tanpa v3 (CI) "v3" di atas adalah salinan terkunci (lihat tools/v3rules.py); mode lokal memastikan salinan itu tidak basi.
"""
from __future__ import annotations

import argparse
import json
import re
import subprocess
import sys
from pathlib import Path

WAFER = Path(__file__).resolve().parents[1]
sys.path.insert(0, str(Path(__file__).resolve().parent))
import rewrites  # noqa: E402
import v3rules  # noqa: E402


def unbrace(pattern: str) -> str:
    return re.sub(
        r"\[([^\[\]]*)\]",
        lambda m: "[" + m.group(1).replace('\\"', '"').replace("\\'", "'") + "]",
        pattern,
    )


def compare(snap: dict) -> tuple[list[str], int, int]:
    """Paket di WAFER vs satu snapshot aturan v3 (dari v3 hidup atau dari salinan terkunci). -> (masalah, #aturan, #deferred)"""
    pack = json.loads((WAFER / "pack.json").read_text(encoding="utf-8"))
    problems: list[str] = []

    if pack["threshold"] != snap["threshold"]:
        problems.append(f"threshold {pack['threshold']} != TAU {snap['threshold']}")
    if pack["redirectKey"] != snap["redirectKey"]:
        problems.append("redirectKey != REDIRECT_KEY.pattern")
    if snap["redirectFlags"] != v3rules.SUPPORTED_FLAGS:
        problems.append(f"REDIRECT_KEY memakai flag {snap['redirectFlags']}; paket hanya mendukung {v3rules.SUPPORTED_FLAGS} (re.UNICODE)")

    deferred = {item["id"] for item in pack["deferred"]}
    packed: dict[str, dict] = {}
    pack_order = [entry["id"] for entry in pack["classes"]]
    for entry in pack["classes"]:
        body = json.loads((WAFER / entry["file"]).read_text(encoding="utf-8"))
        for rule in body["rules"]:
            packed[rule["id"]] = rule

    by_class: dict[str, list[dict]] = {cls: [] for cls in snap["order"]}
    for rule in snap["rules"]:
        by_class[rule["id"].split(".", 1)[0]].append(rule)

    expected_order = []
    seen_v3: set[str] = set()
    for cls in snap["order"]:
        exported_any = False
        for want in by_class[cls]:
            rule_id = want["id"]
            seen_v3.add(rule_id)
            if want["flags"] != v3rules.SUPPORTED_FLAGS:
                problems.append(f"{rule_id}: pola v3 memakai flag {want['flags']}; paket hanya mendukung {v3rules.SUPPORTED_FLAGS} (re.UNICODE)")
            rule = packed.get(rule_id)
            if rule is None:
                if rule_id not in deferred:
                    problems.append(f"{rule_id}: tidak ada di paket maupun deferred")
                continue
            if rule_id in deferred:
                problems.append(f"{rule_id}: ada di paket dan di deferred")
            exported_any = True
            if rule["family"] != want["family"]:
                problems.append(f"{rule_id}: family {rule['family']} != {want['family']}")
            if rule["weight"] != want["weight"]:
                problems.append(f"{rule_id}: bobot {rule['weight']} != {want['weight']}")
            if rule["view"] != want["view"]:
                problems.append(f"{rule_id}: view {rule['view']} != {want['view']}")
            source = want["pattern"]
            forms = {source, unbrace(source)}
            got = rule["pattern"]
            if got in forms:
                continue
            entry = rewrites.REWRITES.get(rule_id)
            if entry and entry[0] in forms and got == entry[1]:
                continue
            problems.append(f"{rule_id}: teks pola tidak sama dengan v3 dan bukan padanan terdaftar")
        if exported_any:
            expected_order.append(cls)

    for rule_id in sorted(set(packed) - seen_v3):
        problems.append(f"{rule_id}: ada di paket tetapi tidak di v3")
    for rule_id in sorted(deferred - seen_v3):
        problems.append(f"{rule_id}: deferred tetapi tidak di v3")
    if pack_order != expected_order:
        problems.append(f"urutan kelas {pack_order} != {expected_order}")
    for rule_id in rewrites.REWRITES:
        if rule_id not in packed:
            problems.append(f"{rule_id}: ada di rewrites.py tetapi tidak di paket")
    return problems, len(packed), len(deferred)


def describe_drift(live: dict, kept: dict) -> list[str]:
    """Selisih antara snapshot v3 hidup dan salinan terkunci, per aturan."""
    out = []
    for key in ("threshold", "redirectKey", "redirectFlags", "order"):
        if live[key] != kept[key]:
            out.append(f"salinan: {key} {kept[key]!r} != v3 {live[key]!r}")
    live_rules = {r["id"]: r for r in live["rules"]}
    kept_rules = {r["id"]: r for r in kept["rules"]}
    for rule_id in sorted(set(live_rules) | set(kept_rules)):
        if rule_id not in kept_rules:
            out.append(f"salinan: {rule_id} ada di v3 tetapi tidak di salinan")
        elif rule_id not in live_rules:
            out.append(f"salinan: {rule_id} ada di salinan tetapi tidak di v3")
        elif live_rules[rule_id] != kept_rules[rule_id]:
            fields = [k for k in live_rules[rule_id] if live_rules[rule_id][k] != kept_rules[rule_id].get(k)]
            out.append(f"salinan: {rule_id} beda dari v3 di {', '.join(fields)}")
    if not out and [r["id"] for r in live["rules"]] != [r["id"] for r in kept["rules"]]:
        out.append("salinan: urutan aturan beda dari v3")
    return out


def main(argv: list[str]) -> int:
    parser = argparse.ArgumentParser(description="paket aturan vs v3 (atau vs salinan terkunci)")
    parser.add_argument("folder", nargs="?", default=str(WAFER.parent))
    parser.add_argument("--manifest", action="store_true", help="bandingkan dengan fixtures/v3-rules.json; v3 tidak diperlukan")
    parser.add_argument("--record", action="store_true", help="tulis ulang fixtures/v3-rules.json dari v3, kunci ulang, lalu cek")
    args = parser.parse_args(argv[1:])
    if args.manifest and args.record:
        parser.error("--manifest dan --record tidak bisa dipakai bersama")

    problems: list[str] = []
    if args.manifest:
        if not v3rules.MANIFEST.is_file():
            print("fixtures/v3-rules.json tidak ada; rekam dengan `python3 -I tools/check_parity.py <folder_v3> --record`")
            return 1
        snap = v3rules.read()
        source = "salinan terkunci fixtures/v3-rules.json"
    else:
        folder = Path(args.folder).resolve()
        if not (folder / "deteksi_luas_v3.py").is_file():
            print(f"deteksi_luas_v3.py tidak ada di {folder}")
            return 2
        snap = v3rules.snapshot(v3rules.load_v3(folder), v3rules.v3_digest(folder))
        source = "v3 (deteksi_luas_v3.py)"
        if args.record:
            v3rules.write(snap)
            # the engines refuse to load a pack whose locked fixtures changed, so lock the new file straight away
            subprocess.run([sys.executable, "-I", str(Path(__file__).resolve().parent / "integrity.py")], check=True, capture_output=True)
            print(f"ditulis fixtures/v3-rules.json: {len(snap['rules'])} aturan, v3 sha256 {snap['meta']['v3_sha256'][:12]}")
        elif v3rules.MANIFEST.is_file():
            kept = v3rules.read()
            problems += describe_drift(snap, kept)
            if not problems and kept["meta"].get("v3_sha256") != snap["meta"]["v3_sha256"]:
                print("catatan: isi aturan sama, tetapi sha256 deteksi_luas_v3.py di salinan berbeda dari berkas ini (bagian lain v3 berubah?)")
        else:
            problems.append("fixtures/v3-rules.json tidak ada (rekam dengan --record)")

    found, packed, deferred = compare(snap)
    problems += found
    for line in problems:
        print(line)
    print(f"dibanding {source}: {packed} aturan, {deferred} deferred, {len(problems)} masalah")
    return 1 if problems else 0


if __name__ == "__main__":
    raise SystemExit(main(sys.argv))
