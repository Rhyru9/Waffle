# What is proven, where, and what is not

This document answers one question: if something in the package shifts, which gate fires, and where does that gate run.
The module map is in [`ARCHITECTURE.md`](ARCHITECTURE.md); here we only cover the evidence chain and its limits.

## 1. Evidence chain

```
pack.json + classes/*.json                  source of truth for the rules (the lock to the v3 detector was removed 2 Dec 2026)
        │  integrity.json / hashes in pack.json     runtime files match each other (tools/integrity.mjs, --check in CI)
        │  integrity.test.json                    test corpus is locked in the repo, verified by CI (not at runtime)
        ▼
fixtures/vectors/<class>.json                  contract of every rule: fires (every rule fires on its samples; every rule
        │                                   has >= 1), detect (real attacks -> class), benign (benign values < threshold)
        │  rule-vectors.test.js, vectors.php  (CI, JS and PHP)
        ▼
JS and PHP engines                            Python re dialect translated at load time
        │  fixtures/regression.json     (CI)      4,597 cases; answers recorded from JS (tools/record-regression.mjs),
        │                                         PHP must match exactly; every rule fires >= 3 times
        │  crossengine.test.js          (CI)      JS == PHP on another corpus
        │  check_rules.py               (CI, Py)  each rule on its own == Python re on its own pattern text
        │  check_dialect.py, check_pytables.py (CI, Py)  regex constructs and Unicode tables == Python, or rejected
        ▼
real data                                  shadow/eval-rules.mjs: CSIC 2010, dev split for analysis, test split for reported numbers
```

What changed from revision 4.x: the pack used to be locked exactly to `deteksi_luas_v3.py` (a copy of
`fixtures/v3-rules.json`, oracle `fixtures/v3-oracle.json`, `check_parity.py`, `check_v3.py`), so fixing a single rule
failed CI. Rules may now change; what is guaranteed is (1) JS and PHP give identical answers, (2) every answer change
shows up as a diff in `fixtures/regression.json` that must be re-recorded deliberately, and (3) every rule meets its
contract in `fixtures/vectors/<class>.json`. The old oracle inputs are kept as a frozen corpus (odd inputs: entities,
`\xNN`, Unicode spaces and letters, CRLF, strange parameter names) because their value as a cross-engine corpus remains;
the answers are now the package's answers, not v3's.

## 2. Where each gate runs

| Gate | CI | Needs Python |
|---|---|---|
| `npm test` (Node 20 and 22), `composer test` (PHP 8.2) | yes | no (Python table tests are skipped when Python is absent) |
| `node tools/integrity.mjs --check` | yes | no |
| `node tools/record-regression.mjs --check` | yes | no |
| `check_rules.py --per-rule 1000` | yes | yes |
| `check_dialect.py`, `check_pytables.py`, `gen_pydata.py` (diff) | yes | yes |
| `check_layout.py`, `check_schema.py`, `check_perf.py --self-test` | yes | yes |
| `check_perf.py`, `check_perf.py --large` | no (takes time) | yes |
| `shadow/eval-rules.mjs` (CSIC recall/FPR) | no (data is not in the package repo) | no |

## 3. What is guarded and how it is caught

| Damage | Gate that fails |
|---|---|
| weight, view, or pattern text of one rule shifts without re-recording | `regression.test.js`, `regression.php`, `record-regression.mjs --check` (answer diff); the rule stops firing on its samples: `rule-vectors.test.js`, `vectors.php` |
| runtime hash not updated after changing a file | both engines refuse to load; `integrity.mjs --check` |
| test-corpus hash not updated | `integrity.mjs --check` (test manifest), not the runtime loader |
| rule added without samples | `rule-vectors.test.js`, `vectors.php` (every rule must have `fires`), `record-regression.mjs` (fires < 3 times) |
| rule removed | `pack-load.test.js` (the rule count must not drop without a decision), regression diff |
| a new rule flags benign values | `benign` in `fixtures/vectors/<class>.json`; FPR in `shadow/eval-rules.mjs` |
| threshold changed | regression diff, `pack-load.test.js` |
| JS and PHP answer differently | `regression.php` (answers recorded from JS), `crossengine.test.js`, `check_rules.py` |
| `_unwrap` stops at 3 or 5 rounds instead of 4 | `v3-unwrap.test.js`, `engines/php/test/unwrap.php` |
| a PCRE error in PHP is treated as "no match" | `engines/php/test/pcre.php` (Preg and Score) |
| JIT fallback removed, or `pcre.jit` not restored | `engines/php/test/pcre.php` |
| PHP accepts `(?i)`, `\Z`, `{,n}` | `engines/php/test/dialect.php`, `check_dialect.py` |
| pack checked out with CRLF | both engines refuse with a "CRLF" message; `tools/integrity.mjs` refuses to lock it |

## 4. What is NOT proven (honest)

- **Detection correctness.** Recorded answers prove consistency, not that the rules are correct. Correctness only goes as far as `fixtures/vectors/<class>.json` (hand-written samples) and the CSIC 2010 measurements (2010 data, one e-commerce application; 0% FPR there is not a guarantee for other traffic).
- **"Does not fire" cases.** The `benign` list (238 values) and normal CSIC traffic are the only negative evidence; benign values nobody imagined can still be flagged (a known example: documentation text containing `../` is flagged as `traversal`).
- **Regex constructs outside the list.** `check_dialect.py` tests 83 constructs. Other Python `re` constructs are not checked; adding them to `PATTERNS` is how to close that. Constructs the translator rejects (flags inside the pattern, `\Z`, `{,n}`, `\B`, `[]...` with a leading `]`) fail at load, not silently wrong.
- **Authenticity.** Hashes in `pack.json` and `integrity.json` prove the runtime files match each other, not that the pack is the released one: anyone who can change the repo can run `tools/integrity.mjs`. For authenticity, record the sha256 of `integrity.json` (the runtime manifest) outside the repo (release pipeline, deployment configuration) and compare it before loading. `integrity.test.json` exists only in the repo.
- **Test corpus.** Since v0.2.0, `integrity.json` locks only the runtime files that ship in the dist. The test corpus (`fixtures/regression.json`, `fixtures/vectors/*`, `fixtures/catalog/*`) is locked by `integrity.test.json` and verified by `integrity.mjs --check` in CI, not at runtime. The "oracle does not change silently" guarantee remains, but it moved from the loader to CI.
- **Versions and platforms.** CI covers Linux, macOS, and Windows (the `platform` job); PHP 8.2 and 8.3; Node 20 and 22. PHP 8.4 is not tested. Windows and `core.autocrlf` are handled (`.gitattributes`, error messages, `integrity.mjs`), and the platform job runs on Windows and macOS.
- **Unicode.** The tables are generated from Python 3.13 / Unicode 15.1. A Python with a different Unicode version makes `check_pytables.py` exit with status 3 and the table tests are skipped; that means not proven, not passed.
- **Lone surrogates** (unpaired `\ud800`) are not covered by `check_pytables.py`. JS passes them through exactly like Python (tested, 0 differences); PHP accepts only valid UTF-8 and replaces broken bytes with U+FFFD, so its behavior is not proven identical.
- **Pipeline time cost.** `check_perf.py` measures rules one by one on generated shapes, not the whole pipeline and not every text. New rules (since 4.4) are checked by `check_rules.py` but have not been run through `check_perf.py --large`.

## 5. Measured size limits

Measured with `check_perf.py` and scale scripts outside the package (Node 22, PHP 8.3 with PCRE 10.42; numbers vary by machine):

| Item | Result |
|---|---|
| Time per rule up to 32,000 characters (standard, 16,258 shapes) | no engine-specific finding. Three v3 rules that were quadratic on text ending with a character that almost completes the match (`sqli.union`, `cmdi.ps_enc`, `traversal.rfi_script_url`) were rewritten linearly in 0.1.0 (see "Worst cost"); the `chunk*n + closer` family of shapes keeps them from coming back |
| Time per rule up to 1,048,576 characters (`--large`) | only 4 shapes per rule (not the family above): JS takes tens of milliseconds at worst with no error; for PHP see the next row. Quadratic shapes are not tried here because they would exceed the hard 2-second limit |
| PHP, JIT stack (max 192 KB) | `fuzz.fmtstr` exhausts it (`cmdi.ps_enc` used to as well; after the rewrite, a repeated 1 MB chunk is answered in ~280 ms without error) at ~64-100 KB of repeated chunk; `Preg::matches` retries once with the interpreter so it is answered up to ~262 KB; above that `pcre.recursion_limit` (100,000) throws `RuntimeException` (a known limit). Python and V8 answer the same shapes up to 1 MB without error (`--large`) |
| PHP, memory for one value into the full pipeline | with `memory_limit` 128M (CLI default) practically ~6-8 MB; repeated `%XX` uses ~26x the text size. Limit the request body size upstream |
| PHP, `pcre.backtrack_limit` | text around 1,000,000 characters or more, whatever the content (`1`, newlines, spaces), hits the limit on `sqli.order_by`, which is linear in Python (36 ms at 1 MB); 500,000 is safe (PCRE 10.42); the error is `RuntimeException`, not "no match". Deliberately not raised (see below) |
| Worst cost, full pipeline, text that used to trigger the quadratic rules | see the table below |

Worst cost after the rewrite (milliseconds, full `inspect` pipeline, worst text per rule; Node 22, PHP 8.3, Apple M1).
Texts: repeated `union select ` + `'é`, repeated `-powershell ` + `?é`, repeated `http://` + `.é`:

| Text | Engine | 8 KB | 32 KB | 128 KB |
|---|---|---|---|---|
| `sqli.union` | JS / PHP | 29* / 2 | 24 / 9 | 96 / 35 |
| `cmdi.ps_enc` | JS / PHP | 5 / 2 | 20 / 8 | 81 / 33 |
| `traversal.rfi_script_url` | JS / PHP | 7 / 3 | 27 / 10 | 108 / 40 |

\* first measurement, including V8 JIT warm-up. Linear: each doubling of size roughly doubles the time. The rewrite: a token must not pass the next start position (`(?:(?!start)class)+`), plus one branch for the case where the next start position itself fails (`http://x/http://.php`, `union select a union select from t`), so the answer is exactly the same as the old pattern (0 differences on 1 million strings per rule; 0 differences against Python `re` in `check_rules.py`; the regression corpus is unchanged).

Before the rewrite (v3 patterns, recorded for comparison):

| Text | Engine | 4 KB | 8 KB | 16 KB | 32 KB | 128 KB |
|---|---|---|---|---|---|---|
| `sqli.union`, non-ASCII | JS | 142 | 378 | 1,446 | 5,495 | ~95,000 |
| `sqli.union`, non-ASCII | PHP | 11 | 43 | 166 | 707 | ~11,000 |
| `sqli.union`, ASCII | JS / PHP | 6 / 1 | 3 / 6 | 10 / 24 | 37 / 95 | 594 / 1,641 |
| `cmdi.ps_enc` | JS / PHP | 2 / 2 | 6 / 9 | 24 / 36 | 93 / 143 | ~1,500 / ~15,000 |
| `traversal.rfi_script_url` (suffix `.`) | JS / PHP | 1 / 2 | 6 / 8 | 20 / 33 | 75 / 129 | ~1,200 / ~2,000 |

Python v3 on the same text: `sqli.union` 0.49 s (ASCII) and 0.83 s (non-ASCII) at 32 KB. Quadratic: each doubling of
size roughly quadruples the time. The upstream per-value size limit (≤ 8 KB) used to be mandatory because of this; it is
still recommended because linear cost still scales with size. JS uses the slower full translation when the text contains
non-ASCII characters (comment in `engines/js/src/py/dialect.js`).

PHP's PCRE limits are deliberately not raised: `pcre.backtrack_limit` and `pcre.recursion_limit` are not CPU limits. In a
prototype that raised both, answers were correct up to 8 MB (19 MB memory), but quadratic `cmdi.ps_enc` text of 512 KB,
which in 4.2 was rejected in 26 ms, ran for more than 200 seconds. The JIT fallback in `Preg::matches` (4.2) is kept at
the same small price: `cmdi.ps_enc` at 64, 128, and 256 KB in 4.1 was rejected in 1-5 ms; in 4.2 it is answered in 4.1,
14.9, and 60 seconds.

All PCRE errors in PHP end as `RuntimeException`, never as "no match". A caller that catches them and continues as if
there were no finding opens a hole: reject or quarantine that request.
