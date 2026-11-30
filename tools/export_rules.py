"""Ekspor aturan v3 ke JSON paket.

Pola disalin dari objek regex. Escape kutip di dalam [] diubah hanya jika
Python, JS, dan PHP sama-sama bisa mengompilasi hasilnya dan probe pendek
tetap cocok. Pola lookahead, lookbehind, atau yang gagal kompilasi masuk
pack.json sebagai deferred. Tidak ditulis ulang diam-diam.
"""

from __future__ import annotations

import hashlib
import json
import os
import re
import subprocess
import sys
import types
from pathlib import Path

ROOT = Path(__file__).resolve().parents[2]
sys.path.insert(0, str(ROOT))
sys.path.insert(1, str(Path(__file__).resolve().parent))
for _name in ("numpy", "pandas"):
    if _name in sys.modules:
        continue
    _stub = types.ModuleType(_name)

    def _missing(name, _module=_name):
        raise ImportError(f"ekspor aturan tidak boleh memakai {_module}.{name}")

    _stub.__getattr__ = _missing
    sys.modules[_name] = _stub

import deteksi_luas_v3 as v3  # noqa: E402
import integrity  # noqa: E402
import rewrites  # noqa: E402

WAFER = Path(__file__).resolve().parents[1]
PROBES = ["'", '"', "\\", "a", "1", " ", "[", "]", "union", "<script", "$ne", "__proto__"]


def main() -> None:
    deferred = []
    classes = []
    kept = 0
    for cls in v3.ORDER:
        rules = []
        for name, (rx, weight, view) in v3.FEATURES[cls].items():
            rule_id = f"{cls}.{name}"
            pattern, reason = _portable(rx.pattern)
            if pattern is not None:
                pattern = rewrites.apply(rule_id, pattern)
            if pattern is None or len(pattern) > 500:
                deferred.append({"id": rule_id, "reason": reason or "pola terlalu panjang"})
                continue
            rules.append(
                {
                    "id": rule_id,
                    "family": v3._family(cls, name),
                    "weight": weight,
                    "view": view,
                    "pattern": pattern,
                }
            )
            kept += 1
        if not rules:
            continue
        path = WAFER / "classes" / f"{cls}.json"
        with path.open("w", encoding="utf-8", newline="\n") as handle:
            handle.write(json.dumps({"class": cls, "rules": rules}, indent=2, ensure_ascii=False) + "\n")
        classes.append(
            {
                "id": cls,
                "file": f"classes/{cls}.json",
                "sha256": hashlib.sha256(path.read_bytes()).hexdigest(),
            }
        )
    pack = {
        "name": "wafer-rules",
        "version": "0.1.0",
        "engineApi": 1,
        "status": "research",
        "threshold": v3.TAU,
        "maxPatternLength": 500,
        "redirectKey": v3.REDIRECT_KEY.pattern,
        "classes": classes,
        "deferred": deferred,
    }
    pack_path = WAFER / "pack.json"
    with pack_path.open("w", encoding="utf-8", newline="\n") as handle:
        handle.write(json.dumps(pack, indent=2) + "\n")
    integrity.refresh(WAFER)
    print(f"kelas {len(classes)} aturan {kept} ditunda {len(deferred)}")


def _portable(pattern: str) -> tuple[str | None, str]:
    ok, reason = _compiles(pattern)
    if ok:
        return pattern, ""
    candidate = re.sub(r"\[([^\[\]]*)\]", _unbrace, pattern)
    ok2, reason2 = _compiles(candidate)
    if candidate == pattern or not ok2:
        return None, reason2 or reason
    try:
        old, new = re.compile(pattern), re.compile(candidate)
    except re.error as exc:
        return None, str(exc)
    if any(bool(old.search(p)) != bool(new.search(p)) for p in PROBES):
        return None, "probe tidak setara setelah escape diubah"
    return candidate, ""


def _unbrace(match: re.Match[str]) -> str:
    return "[" + match.group(1).replace('\\"', '"').replace("\\'", "'") + "]"


def _compiles(pattern: str) -> tuple[bool, str]:
    try:
        re.compile(pattern)
    except re.error as exc:
        return False, f"python: {exc}"
    js = subprocess.run(
        ["node", "--input-type=module", "-e", "try{new RegExp(process.argv[1],'u')}catch(e){console.error(e.message);process.exit(1)}", pattern],
        capture_output=True,
        text=True,
    )
    if js.returncode != 0:
        return False, "js: " + (js.stderr.strip() or js.stdout.strip() or "gagal")
    env = os.environ.copy()
    env["P"] = pattern
    engine = str(WAFER / "engines" / "php" / "src" / "Inspector.php")
    php = subprocess.run(
        ["php", "-r", f"require '{engine}'; exit(Wafer\\Inspector::compiles((string) getenv('P')) ? 0 : 1);"],
        capture_output=True,
        env=env,
    )
    if php.returncode != 0:
        return False, "php: gagal dikompilasi"
    return True, ""


if __name__ == "__main__":
    main()
