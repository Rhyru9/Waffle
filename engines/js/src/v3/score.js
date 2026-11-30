// score_classes() / classify() / classify_kv() of deteksi_luas_v3.py on top of a loaded pack.
//   scoreClasses(param, value, pack)  -> one entry per class: { class, score, rules: [rule ids that fired], families }
//   inspect(param, value, pack)       -> classify_kv(param, value): the winning class or null
//   classify(value, pack)             -> classify(value): no parameter name (see v3/views.js)
// The winner is the highest score, the earliest class in pack order on a tie, and only if score >= pack.threshold
// (v3: max(ORDER, key=(score, -index)) and score >= TAU). Families are sorted and unique, as in v3.
// Proven by: tools/check_v3.py (compares the full scoreClasses() output with score_classes()),
// tools/check_rules.py (each rule alone) and test/v3-score.test.js.
import { buildViews } from "./views.js";

export function scoreClasses(param, value, pack) {
  const views = buildViews(param, value, pack.redirectKey);
  return pack.classes.map((cls) => {
    let score = 0;
    const rules = [];
    const families = new Set();
    for (const rule of cls.rules) {
      const text = views[rule.view];
      if (text == null) continue;
      if (!rule.rx.test(text)) continue;
      score += rule.weight;
      rules.push(rule.id);
      families.add(rule.family);
    }
    return { class: cls.id, score, rules, families: [...families].sort() };
  });
}

function best(scored, threshold) {
  let winner = null;
  for (const entry of scored) {
    if (entry.score < threshold) continue;
    if (winner === null || entry.score > winner.score) winner = entry;
  }
  return winner === null ? null : { class: winner.class, score: winner.score, families: winner.families };
}

export function inspect(param, value, pack) {
  return best(scoreClasses(param, value, pack), pack.threshold);
}

export function classify(value, pack) {
  return best(scoreClasses(null, value, pack), pack.threshold);
}
