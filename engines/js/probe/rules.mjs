// Runs single rules of the pack on given texts. Reads {"mode": "match"|"time", "items": [{"id": "sqli.union", "texts": [...]}]} from stdin.
//   match -> one string of "0"/"1" per item (rule.rx.test(text) for each text)
//   time  -> per item, milliseconds per text (one run each), to look for super-linear growth; -1 for a text on which the
//            engine raised (a RangeError, say), so one text cannot hide the rest of the batch
// Counterpart of engines/php/probe/rules.php, used by tools/check_rules.py and tools/check_perf.py.
import { dirname, join } from "node:path";
import { fileURLToPath } from "node:url";
import { loadPack } from "../src/pack/load.js";

const root = join(dirname(fileURLToPath(import.meta.url)), "../../..");
const chunks = [];
for await (const chunk of process.stdin) chunks.push(chunk);
const job = JSON.parse(Buffer.concat(chunks).toString("utf8"));
const pack = await loadPack(root);
const rules = new Map(pack.classes.flatMap((cls) => cls.rules.map((rule) => [rule.id, rule])));
const out = job.items.map((item) => {
  const rule = rules.get(item.id);
  if (!rule) throw new Error(`aturan tidak ada: ${item.id}`);
  if (job.mode === "time") {
    return item.texts.map((text) => {
      const start = process.hrtime.bigint();
      try {
        rule.rx.test(text);
      } catch {
        return -1;
      }
      return Number(process.hrtime.bigint() - start) / 1e6;
    });
  }
  return item.texts.map((text) => (rule.rx.test(text) ? "1" : "0")).join("");
});
process.stdout.write(JSON.stringify(out));
