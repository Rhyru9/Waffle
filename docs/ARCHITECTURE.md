<sub>[Waffle](../README.en.md) › [Documentation](README.md) › Architecture</sub>

# Architecture: where to fix what

This document is a map. Each module has one job, one or more tests that prove it, and, for the regex dialect layer, one
optional developer tool (Python) that compares it with Python `re`. `python3 -I tools/check_layout.py` checks that this
map is complete and does not point at files that do not exist; CI runs it.

Terms: **source of truth for the rules** = `pack.json` + `classes/*.json`. **Engine** = the JS or PHP engine; both must
give identical answers. **Dialect** = the pattern text is written in the Python `re` dialect and translated by each
engine at load time. `v3/` is just a folder name.
The `request/` part (OpenAPI catalog, HAR/paramlog observation) exists only in JS and has **no Python reference**;
its tests are the specification.

## 1. One end-to-end inspection

```
inspect(param, value)
  v3/views.js     buildViews: split "param\x1fvalue" at the first \x1f; build views r n h j k g s x
    v3/norm.js      norm()            <- \xNN, unquote_plus x3, version-comment body, whitespace, lower (faithful:
                                         never deletes attacker text)
                    normSql()         <- norm core + plain /*...*/ -> " "; only sqli/codei rules use view s
                    normSqlMoved()    <- s2: null, or s with line comments ("--"/"#" closed by a newline) moved to
                                         the end ("UNION-- x\nSELECT" -> "union select"); a view-s rule also matches s2
                    normShell(n)      <- x2: null, or n without what a POSIX shell drops from a word ('' "" \ $@ $1
                                         ${x:0:0} $'\NNN' {a,} $() ``; ${ifs} ${ifs%..} $ifs -> " ", before $9 so
                                         "$ifs$9id" reads " id"); only cmdi rules use view x (n OR x2)
      py/urlquote.js   unquote_plus   <- urllib.parse
      py/lower.js      str.lower()    <- tables from tools/gen_pydata.py (py/data.js)
    py/html.js      html.unescape     <- html (WHATWG)
    py/strip.js     str.strip()       <- for the redirect gate
    v3/unwrap.js    _unwrap           <- ${lower:x}, ${a:b-x} (not faithful: any length, ${date:'x'}, the first
                                         ":-" as Log4j reads it, and ${jndi:...} itself is never opened)
  v3/score.js     scoreClasses: every rule in the pack tests its view (rule.rx.test; view s: s OR s2; view x: n OR x2); inspect/classify pick the
                  highest score, ties -> earliest class, and only if the score >= threshold
pack (loaded once):
  pack/load.js    integrity.json -> pack.json -> each class file (hash from pack.json) -> compiled rules
    pack/integrity.js  hash locks, safe paths (realpath), hashed bytes = parsed bytes
    pack/validate.js   shape of pack.json and class files (contract schema/*.schema.json)
    py/dialect.js      Python re pattern text -> JS RegExp that matches exactly the same (\w \d \s \b . $)
```

PHP is identical, with PHP module names (`engines/php/src/...`); `Inspector.php` is only a facade.

## 2. Reference function -> module -> evidence

| Reference function | JS | PHP | Tests | Comparison tool |
|---|---|---|---|---|
| `str.lower()` | `engines/js/src/py/lower.js` | `engines/php/src/Py/Lower.php` | `engines/js/test/internals.test.js` | `tools/check_pytables.py` (lower) |
| `str.strip()` | `engines/js/src/py/strip.js` | `engines/php/src/Py/Strip.php` | `engines/js/test/py-strip.test.js` | `tools/check_pytables.py` (strip) |
| `urllib.parse.unquote_plus` | `engines/js/src/py/urlquote.js` | `engines/php/src/Py/UrlQuote.php` | `engines/js/test/py-urlquote.test.js` | `tools/check_pytables.py` (unquote) |
| `html.unescape` | `engines/js/src/py/html.js` | `engines/php/src/Py/Html.php` | `engines/js/test/internals.test.js` | `tools/check_pytables.py` (unescape) |
| tables `\w \d \s`, lower, entities | `engines/js/src/py/data.js` (generated) | `engines/php/src/Py/Data.php` (generated) | `engines/js/test/pytables.test.js` | `tools/gen_pydata.py` (CI: diff), `tools/check_pytables.py` |
| `re` dialect | `engines/js/src/py/dialect.js` | `engines/php/src/Py/Dialect.php`, `engines/php/src/Py/Preg.php` | `engines/js/test/pydialect.test.js`, `engines/php/test/dialect.php`, `engines/php/test/compact.php` (fallback to a single `\w` definition for strict PCRE) | `tools/check_pytables.py` (match), `tools/check_rules.py`, `tools/check_dialect.py` |
| bytes that are not UTF-8 | (JS string) | `engines/php/src/Py/Utf8.php` | `engines/php/test/raw.php` | |
| PCRE error is not "no match"; JIT stack exhausted -> retry with the interpreter | (JS regex has no such error) | `engines/php/src/Py/Preg.php` | `engines/php/test/pcre.php` | `tools/check_perf.py --large` |
| `norm()` | `engines/js/src/v3/norm.js` | `engines/php/src/V3/Norm.php` | `engines/js/test/internals.test.js`, `engines/js/test/regress.test.js` | `tools/check_pytables.py` (norm), `tools/engine_norm.py` |
| `_unwrap()` | `engines/js/src/v3/unwrap.js` | `engines/php/src/V3/Unwrap.php` | `engines/js/test/v3-unwrap.test.js`, `engines/php/test/unwrap.php` | |
| views in `score_classes()` | `engines/js/src/v3/views.js` | `engines/php/src/V3/Views.php` | `engines/js/test/internals.test.js`, `engines/js/test/regression.test.js` | |
| `score_classes/classify/classify_kv` | `engines/js/src/v3/score.js` | `engines/php/src/V3/Score.php` | `engines/js/test/v3-score.test.js`, `engines/js/test/regression.test.js`, `engines/php/test/regression.php` | `tools/check_rules.py` |
| rules (`classes/*.json`, `pack.json`; the optional `key` field restricts a rule to specific parameter names) | same for both engines | same | `engines/js/test/rule-vectors.test.js`, `engines/php/test/vectors.php` (contract of every rule), `engines/js/test/regression.test.js`, `engines/php/test/regression.php` (recorded answers) | `tools/check_rules.py` (dialect per rule), `tools/packrules.py` |
| public API (`classify`, `inspect`, `scoreClasses`, `loadPack`, catalog) | `engines/js/src/index.js` | `engines/php/src/Inspector.php` | `engines/js/test/inspect.test.js`, `engines/php/test/inspect.php` | |
| JS and PHP agree | | | `engines/js/test/crossengine.test.js`, `engines/php/test/regression.php` (answers recorded from JS) | |
| JS and PHP stay linear on malicious input | | | `engines/js/test/engine-linear.test.js`, `engines/php/test/linear.php` | `tools/check_perf.py` |
| Unicode look-alikes of a loopback host (`fixtures/idn-hosts.json`) are SSRF; every one that curl on the CI platform really connects through is detected | | | `engines/js/test/ssrf-idn.test.js`, `engines/php/test/idn.php` | `tools/gen_idn_hosts.py` |

## 3. Pack loader (no Python reference; the contract is the schema and the bad-pack list)

| Task | JS | PHP |
|---|---|---|
| hash locks, safe paths, symlinks | `engines/js/src/pack/integrity.js` | `engines/php/src/Pack/Integrity.php` |
| shape of `pack.json` and class files | `engines/js/src/pack/validate.js` | `engines/php/src/Pack/Validator.php` |
| load and compile | `engines/js/src/pack/load.js` | `engines/php/src/Pack/Loader.php` |

Evidence: `fixtures/bad-packs.json` (118 broken or deliberately valid pack cases, one list for both engines) is run by
`engines/js/test/pack-bad.test.js` and `engines/php/test/badpacks.php`; `engines/js/test/pack-load.test.js`,
`engines/js/test/pack-validate.test.js` and `engines/php/test/schema.php` keep the code constants from drifting from
`schema/rule-pack.schema.json` and `schema/class-file.schema.json`; `tools/check_schema.py` compares the schemas
with that list (the schemas reject what the engines reject, for what they can express).

## 4. `request/` (JS only): catalog and observation

| Module | Task | Tests |
|---|---|---|
| `engines/js/src/request/target.js` | `"/a?x=1"` or an absolute URL -> path and query | `engines/js/test/request-target.test.js` |
| `engines/js/src/request/body.js` | query/form/JSON -> (name, value) pairs; `[*]`, `$`, `unquote_plus` decoding | `engines/js/test/request-body.test.js` |
| `engines/js/src/request/observe.js` | paramlog records / HAR entries -> observations | `engines/js/test/request-observe.test.js`, `engines/js/test/catalog.test.js` |
| `engines/js/src/request/segment.js` | one `{a}.{b}` segment -> linear matcher | `engines/js/test/request-segment.test.js` |
| `engines/js/src/request/template.js` | path template -> score and captures; unique/ambiguous ranking | `engines/js/test/request-template.test.js` |
| `engines/js/src/request/refs.js` | local `$ref` (OpenAPI 3 and Swagger 2) | `engines/js/test/request-refs.test.js` |
| `engines/js/src/request/openapi.js` | document -> catalog; `servers`/`basePath`, `securitySchemes`, shape validation | `engines/js/test/request-openapi.test.js` |
| `engines/js/src/request/schema.js` | whether `items[*].sku` exists in the body schema (allOf, oneOf, recursion, depth) | `engines/js/test/request-schema.test.js` |
| `engines/js/src/request/catalog.js` | observation -> documented / undocumented / allowed / unknown | `engines/js/test/request-catalog.test.js`, `engines/js/test/catalog.test.js` |

Fixtures: `fixtures/catalog/openapi3.json`, `fixtures/catalog/swagger2.json`, `fixtures/catalog/sample.har.json`,
`fixtures/catalog/paramlog.json`.

`matchCatalog` results: `documented` (present in the specification), `allowed` (not listed but the schema does not
forbid it), `undocumented` (absent and forbidden, or the path/method/content type is absent), `unknown` (cannot be
determined: broken `$ref`, pattern, too deep, ambiguous path, name "$").

## 5. If X is wrong, change it here

| Symptom | Change | Run |
|---|---|---|
| A real attack passes, or a benign value is flagged | `classes/<class>.json` (add/change a rule); inspect the rules that fired with `node engines/js/probe/explain.mjs` | the workflow in section 7 |
| The final label differs between JS and PHP | find the module with `node engines/js/probe/explain.mjs` (or `php engines/php/probe/explain.php`) that shows the views and the rules that fired | `npm test`, `composer test` |
| One rule fires or does not fire differently from Python `re` | `engines/js/src/py/dialect.js` + `engines/php/src/Py/Dialect.php` (translation) | `python3 -I tools/check_rules.py` |
| Case mapping, `\w`, or HTML entities differ on a specific character | rebuild the tables: `python3 -I tools/gen_pydata.py` (Python 3.13 / Unicode 15.1) | `python3 -I tools/check_pytables.py` |
| `%XX`, `\xNN`, or `/*! */` comments are wrong | `engines/js/src/v3/norm.js` and `engines/php/src/V3/Norm.php` (both) | `python3 -I tools/check_pytables.py` (norm), `engines/js/test/internals.test.js` |
| Parameter name/value swapped, redirect gate wrong | `engines/js/src/v3/views.js`, `engines/php/src/V3/Views.php` | `engines/js/test/internals.test.js`, `engines/js/test/regression.test.js` |
| Wrong class winner or threshold | `engines/js/src/v3/score.js`, `engines/php/src/V3/Score.php` | `engines/js/test/v3-score.test.js` |
| Pack rejected/accepted when it should not be | `engines/js/src/pack/validate.js` + `engines/php/src/Pack/Validator.php`; add a case in `fixtures/bad-packs.json` first | `npm test`, `composer test`, `python3 -I tools/check_schema.py` |
| Hash mismatch after changing a fixture/class/schema | `node tools/integrity.mjs` (writes `pack.json`, the runtime manifest `integrity.json`, and the test manifest `integrity.test.json`; rejects CRLF, writes LF on every OS) | `engines/js/test/pack-load.test.js`, `engines/js/test/tools-integrity.test.js` |
| Hash mismatch on a Windows checkout (`core.autocrlf`) | `.gitattributes` (`eol=lf`); both engines mention CRLF in the error when that is the cause | `fixtures/bad-packs.json` ("CRLF" case), `engines/js/test/pack-bad.test.js` |
| `regression.test.js` fails after a rule change | deliberate change: `node tools/record-regression.mjs`, read the printed diff, then `node tools/integrity.mjs` | `npm test`, `composer test` |
| Engine slows down on malicious input | find the rule with `python3 -I tools/check_perf.py`; if it is in norm/views, see `engines/js/test/engine-linear.test.js` and `engines/php/test/linear.php` | same |
| The catalog reports a documented parameter as `undocumented` | `engines/js/src/request/openapi.js` (parameters, `servers`, security) or `engines/js/src/request/catalog.js` (matching) | `engines/js/test/request-openapi.test.js` |
| Body field misclassified (documented/allowed/undocumented) | `engines/js/src/request/schema.js` | `engines/js/test/request-schema.test.js` |
| Path does not match the correct template | `engines/js/src/request/template.js` or `engines/js/src/request/segment.js` | `engines/js/test/request-template.test.js`, `engines/js/test/request-segment.test.js` |
| Query/form/JSON produces the wrong name or value | `engines/js/src/request/body.js` or `engines/js/src/request/target.js` | `engines/js/test/request-body.test.js`, `engines/js/test/request-target.test.js` |
| This map itself is incomplete | `docs/ARCHITECTURE.md` | `python3 -I tools/check_layout.py` |

## 6. Tools

Required (Node, no Python):

| Tool | Purpose |
|---|---|
| `tools/js-test.mjs` | run all `engines/js/test/*.test.js`; called by `npm test` |
| `tools/integrity.mjs` | recompute class hashes in `pack.json`, the runtime manifest `integrity.json`, and the test manifest `integrity.test.json`; `--check` for CI; rejects CRLF, writes LF |
| `tools/vectors.mjs` | read and merge per-class rule vectors (`fixtures/vectors/common.json` + `fixtures/vectors/<class>.json` in `pack.json` order); used by the JS tests, `record-regression.mjs`, and `integrity.mjs` (vector files are locked in `integrity.test.json`) |
| `tools/record-regression.mjs` | record JS engine answers into `fixtures/regression.json` (frozen corpus + samples from `fixtures/vectors/<class>.json`, until every rule fires >= 3 times) and print changed answers; `--check` for CI |

Optional (Python, developers; checks the dialect layer, not the rule contents):

| Tool | Proves | Time |
|---|---|---|
| `tools/check_rules.py` | each pack rule on its own = Python `rx.search` on its own pattern text (strings from `tools/rulegen.py`), JS and PHP; patterns are read through `tools/packrules.py` | minutes |
| `tools/check_dialect.py` | 83 `re` constructs x ~12,000 strings: each construct answers like Python or is rejected at load, never silently different | seconds |
| `tools/check_pytables.py` | tables and dialect, `lower`, `strip`, `unquote`, `unescape`, `norm` (vs `tools/engine_norm.py`), `\w \d \s . $ \b` for every code point (`--quick` for speed) | minutes |
| `tools/check_perf.py` | no rule is slower than linear on the shapes tried; `--self-test` keeps determinism and batching; `--large` 131 KB to 1 MB | minutes |
| `tools/check_schema.py` | JSON schemas agree with the engines and with `fixtures/bad-packs.json` | seconds |
| `tools/check_layout.py` | the map in this document is complete; every "Proven by" reference points at a file that exists | seconds |

`tools/gen_pydata.py` is not a checker: it generates the `\w \d \s`, lower, and entity tables.

Probes (`engines/js/probe/`, `engines/php/probe/`; JSON input via stdin): `explain` shows the rules that fired for all
classes, `batch` compares the answers of the two engines, `rules` and `pyprobe` are used by `tools/check_*.py`.
`php engines/php/probe/evasion.php` (no stdin) is a report, not a test: common evasions per class, scored with the
adapter's default thresholds, listing what is only flagged (score 3 < `block_threshold` 4) or passes.

The Laravel adapter is tested end to end by `adapters/laravel/test/firewall.php` (part of `composer test`; needs
`laravel/framework` from require-dev): real requests through a minimal Laravel app in enforce mode, covering the
bypasses that once passed (size, parameter count and depth, raw bodies, key names, `password[$ne]`, spoofed
`CF-Connecting-IP`, look-alike session cookies), benign requests that must stay allowed, and the panel settings.

## 7. Change workflow

1. **Add or change a rule** (no Python):
   1. Edit `classes/<class>.json`. New rules go at the end of their class list. Patterns are in the Python `re` dialect,
      without flags, linear (avoid two `\s*` that can split the same whitespace; use `[\s)]*` and the like).
   2. Add samples in `fixtures/vectors/<class>.json`: `fires[<id>]` (at least 1, ideally 3: the rule must fire), and when
      relevant `detect` (a real attack must reach the threshold with that class) and `benign` (benign values that must not
      be flagged).
   3. `node tools/integrity.mjs`, then `node tools/record-regression.mjs` (read the diff: every changed old answer must be
      intended), then `node tools/integrity.mjs` again.
   4. `npm test` and `composer test` (both without Python). Measure the impact on real data with
      `node ../shadow/eval-rules.mjs --split dev` (analysis) or `--split test` (reported numbers; FPR must stay ~0);
      that script lives in the research repo, not in this package.
2. **Change a `v3/` or `py/` module**: change JS and PHP together; `npm test`, `composer test`, and if Python is available
   `tools/check_pytables.py --quick` and `tools/check_rules.py`.
3. **Change the pack loader**: add cases in `fixtures/bad-packs.json` first (with the `schema` annotation), then change the
   two engines; `npm test`, `composer test`, `tools/check_schema.py`.
4. **Change `request/`**: write the failing test in that module's test file first; there is no Python reference to correct
   you.

## 8. What is not guaranteed

- `request/` is not compared with anything except its tests. Schema coverage: local `$ref`, `allOf`, `oneOf`/`anyOf`,
  `items`, `properties`, `additionalProperties`, `patternProperties` (`unknown` result); no `not`, `if/then/else`,
  `discriminator`, `$ref` to another file, `multipart/form-data`, `form`/`explode` query style for objects, PHP-style
  `name[]`.
- Field-name depth above 64 (`schema.js`: `MAX_DEPTH`) is answered `unknown/depth`.
- The Python tables are generated from 3.13 / Unicode 15.1; another Python with a different Unicode version makes
  `check_pytables.py` exit with status 3.
- Recorded answers (`fixtures/regression.json`) guarantee JS = PHP and no accidental change; they do not guarantee the
  rules are correct. Each rule's correctness is guarded by `fixtures/vectors/<class>.json`. Cost and size limits per value:
  `docs/COVERAGE.md` ("Measured size limits" and "Known limitations").
