<sub>[Waffle](../README.en.md) › [Documentation](README.md) › Rule workflow</sub>

# Rule change workflow

One change = one atomic commit. Hashes in `pack.json`, `integrity.json` (runtime), and `integrity.test.json`
(test corpus) lock the classes, vectors, and regression record together, so a half-finished commit will not pass
`integrity --check`. This workflow was used throughout Phase 2 and caught three defects that ordinary tests missed
(see "Lessons" below).

## Work order

1. **Write the evidence first.** In `fixtures/vectors/<class>.json`:
   - `fires`: samples that must fire the rule (two is enough; `record-regression` adds mutations),
   - `benign`: benign text that must not be detected at all (not "below threshold"; if another rule already flags it,
     move it to `fixtures/inspect.json` with the actual expected class).
   Examples come from the **dev** split (`corpus/harvest.mjs`), never from test.
2. **Change the rule** in `classes/<class>.json`. Do not edit `pack.json`, `integrity.json`, `integrity.test.json`, or
   `regression.json` by hand.
3. **Generate derived files**, in order:
   `node tools/integrity.mjs` -> `node tools/record-regression.mjs` -> `node tools/integrity.mjs`
4. **Read the regression diff before accepting it.** `record-regression` prints old and new answers. Group them:
   score up, winner shifted, newly detected, **score down or detection lost**, other. Lost detections must be explained
   one by one in the commit message or the change is reverted.
5. **Measure FP and recall on the corpus** (from the project root):
   ```
   node corpus/eval.mjs --split dev --per-rule --baseline corpus/results/perrule-dev.json
   ```
   Exit 1 if total FP, FP@4, or per-rule FP increases. After accepting the change, save the new baseline with
   `--out corpus/results/perrule-dev.json`. The **test** split is only for final numbers.
6. **Run all checks** with Python >= 3.9 whose Unicode tables match (the project default: 3.13), so `pytables` is not
   skipped:
   ```
   node tools/integrity.mjs --check && node tools/record-regression.mjs --check
   npm test && composer test
   python3 -I tools/check_dialect.py && python3 -I tools/check_rules.py
   python3 -I tools/check_layout.py && python3 -I tools/check_schema.py
   python3 -I tools/check_perf.py       # run alone: timing must not share the CPU
   ```
   New or changed rules also go through `(cd shadow && node eval-rules.mjs --split dev)`.
7. **Commit.** Format `type(scope): summary`, type = `feat` (new rule or class), `fix` (reduce FP or wrong label),
   `test`, `docs`, `chore`. The body contains: the reason, the evidence (dev eval numbers before -> after, FP per rule),
   the `inspect.json` expectations changed and why, regression answers lost or lowered, and known gaps. Do not commit
   numbers that were not measured in the final state.

## Requirements for every rule

- Same result in Python, JS, and PHP (`check_rules`, `check_dialect`).
- Linear on malicious input up to 1 MB (`check_perf`). Bounded ranges (`{0,300}`) can still be slow if each start
  position rescans the same region: forbid ranges that cross the next start position.
- There is a sample that must fire and a benign sample that must not be detected.
- Weight >= 3 alone already detects; only weight 4 blocks alone at the default threshold. Give weight 4 only to specific
  patterns already tested against the near-miss corpus.
- Does not add FPs on the benign, near-miss, or CSIC corpora.

## Lessons from Phase 2 (do not repeat)

- **One sigil is not a signal.** `%{` + `[#(@]` made i18n placeholders (`%{#total}`, `Hello %{@name}!`) rise to the
  blocking score; `(&` without a parenthesis made `fn(&buf=1)` read as LDAP. Require a complete structure (operator
  **and** operand), like `libinjection`, which rejects `or 1=1` without quotes because it is too common.
- **A corpus that does not contain the trigger token proves nothing.** The dev benign corpus has no `%{` at all, so
  `codei.ognl` looked clean. Add near-misses (`corpus/nearmiss.mjs`) before accepting a rule with weight >= 3.
- **A null value in `inspect.json` can hide the test's intent.** If a change makes a `null` case detected, check its
  original intent and add a pair that distinguishes them (e.g., closed vs unclosed version comment).
- **A flagged finding must not add full reputation** (`reputation.flag_points`): a few benign requests that happen to
  score 3 are enough to ban a real user.

## Corpus (outside this repo, `corpus/`)

| File | Contents |
|---|---|
| `attacks.jsonl`, `benign.jsonl` | `build.mjs`: PayloadsAllTheThings, SecLists, CSIC 2010 |
| `fuzzdata.jsonl` | fuzzing lists that are not benign traffic (null byte, numbers with 256+ digits); not counted |
| `nearmiss.jsonl` | `nearmiss.mjs`: benign values containing trigger tokens; `nearmiss/ambiguous` = values that honestly look like attacks |
| `results/perrule-dev.json` | per-rule FP baseline for `--baseline` |
