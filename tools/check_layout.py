"""Periksa bahwa struktur kode, peta di docs/ARCHITECTURE.md, dan rujukan "Proven by" saling cocok.

Gagal bila:
  1. modul di engines/js/src atau engines/php/src tidak punya baris "Proven by:",
  2. sebuah rujukan "Proven by:" (atau berkas docs/ARCHITECTURE.md) menunjuk berkas yang tidak ada,
  3. modul sumber, berkas tes mesin, atau alat di tools/ tidak disebut di docs/ARCHITECTURE.md,
  4. berkas tes (*.test.js, test/*.php) tidak disebut di mana pun sebagai pembukti (bukan yatim).

Pemakaian: python3 -I tools/check_layout.py        Status keluar: 0 cocok, 1 ada ketidakcocokan.
"""
from __future__ import annotations

import re
import sys
from pathlib import Path

WAFFLE = Path(__file__).resolve().parents[1]
REF_RX = re.compile(r"(?<![\w/.-])((?:engines/(?:js|php)/(?:src|test|probe)/|tools/|fixtures/|schema/|docs/|test/)[\w./-]*[\w]\.(?:json|js|mjs|php|py|md))")


def exists(ref: str) -> bool:
    if (WAFFLE / ref).exists():
        return True
    if ref.startswith("test/"):  # shorthand used inside one engine's own source tree
        return (WAFFLE / "engines/js" / ref).exists() or (WAFFLE / "engines/php" / ref).exists()
    return False


def sources() -> list[Path]:
    out = []
    for base, pattern in (("engines/js/src", "*.js"), ("engines/php/src", "*.php")):
        out += sorted((WAFFLE / base).rglob(pattern))
    return out


def tests() -> list[Path]:
    return sorted((WAFFLE / "engines/js/test").glob("*.test.js")) + sorted((WAFFLE / "engines/php/test").glob("*.php"))


def proven_by(text: str) -> str | None:
    """The text of the 'Proven by:' paragraph of a source header (up to the first blank or code line)."""
    start = text.find("Proven by:")
    if start == -1:
        return None
    lines = []
    for line in text[start:].splitlines():
        stripped = line.strip()
        if lines and not re.match(r"^(//|\*|/\*\*|#)", stripped):
            break
        if lines and re.match(r"^(//|\*)\s*$", stripped):
            break
        lines.append(stripped)
    return " ".join(lines)


def main() -> int:
    problems: list[str] = []
    docs = (WAFFLE / "docs/ARCHITECTURE.md").read_text(encoding="utf-8")
    doc_refs = set(REF_RX.findall(docs))
    referenced: set[str] = set(doc_refs)

    for ref in sorted(doc_refs):
        if not exists(ref):
            problems.append(f"docs/ARCHITECTURE.md menunjuk berkas yang tidak ada: {ref}")

    for path in sources():
        rel = path.relative_to(WAFFLE).as_posix()
        text = path.read_text(encoding="utf-8")
        block = proven_by(text)
        if block is None:
            problems.append(f"{rel}: tidak ada baris 'Proven by:'")
        else:
            for ref in REF_RX.findall(block):
                referenced.add(ref)
                if not exists(ref):
                    problems.append(f"{rel}: 'Proven by' menunjuk berkas yang tidak ada: {ref}")
        if rel not in docs:
            problems.append(f"{rel}: tidak disebut di docs/ARCHITECTURE.md")

    for path in tests():
        rel = path.relative_to(WAFFLE).as_posix()
        if rel not in docs:
            problems.append(f"{rel}: tidak disebut di docs/ARCHITECTURE.md")

    for path in sorted((WAFFLE / "tools").glob("*.py")):
        rel = path.relative_to(WAFFLE).as_posix()
        if rel not in docs:
            problems.append(f"{rel}: tidak disebut di docs/ARCHITECTURE.md")

    # a test that no module, no document and no other test points at proves nothing anyone can find
    pointed_at = {r if r.startswith(("engines/", "tools/")) else r for r in referenced}
    for path in tests():
        rel = path.relative_to(WAFFLE).as_posix()
        short = "test/" + path.name
        if rel not in pointed_at and short not in pointed_at:
            problems.append(f"{rel}: tidak ada modul atau dokumen yang menunjuknya")

    if problems:
        print("\n".join(problems))
        print(f"{len(problems)} masalah")
        return 1
    print(f"tata letak cocok: {len(sources())} modul, {len(tests())} berkas tes, {len(doc_refs)} rujukan di docs/ARCHITECTURE.md")
    return 0


if __name__ == "__main__":
    sys.exit(main())
