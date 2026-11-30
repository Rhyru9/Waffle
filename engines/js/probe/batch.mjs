// Reads a JSON array of {"param": ..., "value": ...} from stdin and prints one result per item:
// null or {"class", "score", "families"}. A case with "param": null is classify(value) (no parameter name).
// Counterpart of engines/php/probe/batch.php, used by tools/check_v3.py (differential test against v3).
import { dirname, join } from "node:path";
import { fileURLToPath } from "node:url";
import { loadPack } from "../src/pack/load.js";
import { classify, inspect } from "../src/v3/score.js";

const root = join(dirname(fileURLToPath(import.meta.url)), "../../..");
const chunks = [];
for await (const chunk of process.stdin) chunks.push(chunk);
const cases = JSON.parse(Buffer.concat(chunks).toString("utf8"));
const pack = await loadPack(root);
const out = cases.map((item) => {
  const got = item.param === null ? classify(String(item.value), pack) : inspect(String(item.param), String(item.value), pack);
  return got === null ? null : { class: got.class, score: got.score, families: got.families };
});
process.stdout.write(JSON.stringify(out));
