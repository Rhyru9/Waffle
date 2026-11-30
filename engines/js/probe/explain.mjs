// Reads a JSON array of {"param": ..., "value": ...} ("param": null = classify(value)) from stdin and prints, per item,
// {"<class>": [score, [rule ids that fired]]} for every class that scored. Counterpart of engines/php/probe/explain.php,
// used by tools/check_v3.py to compare with deteksi_luas_v3.score_classes() for ALL classes, not only the winner.
import { dirname, join } from "node:path";
import { fileURLToPath } from "node:url";
import { loadPack } from "../src/pack/load.js";
import { scoreClasses } from "../src/v3/score.js";

const root = join(dirname(fileURLToPath(import.meta.url)), "../../..");
const chunks = [];
for await (const chunk of process.stdin) chunks.push(chunk);
const cases = JSON.parse(Buffer.concat(chunks).toString("utf8"));
const pack = await loadPack(root);
const out = cases.map((item) => {
  const scored = scoreClasses(item.param === null ? null : String(item.param), String(item.value), pack);
  return Object.fromEntries(scored.filter((entry) => entry.score > 0).map((entry) => [entry.class, [entry.score, entry.rules]]));
});
process.stdout.write(JSON.stringify(out));
