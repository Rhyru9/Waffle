// Reads {"lower": [...], "unescape": [...], "strip": [...], "unquote": [...], "norm": [...], "match": {"patterns": [...], "strings": [...]}} from stdin and
// prints {"lower": [...], "unescape": [...], "strip": [...], "unquote": [...], "norm": [...], "match": [[0|1 per string] per pattern]}.
// Used by tools/check_pytables.py to compare the JS tables and dialect translation with Python.
import { compilePy } from "../src/py/dialect.js";
import { unescapeHtml } from "../src/py/html.js";
import { pyLower } from "../src/py/lower.js";
import { pyStrip } from "../src/py/strip.js";
import { unquotePlus } from "../src/py/urlquote.js";
import { norm, normShell, normSql, normSqlMoved } from "../src/v3/norm.js";

const chunks = [];
for await (const chunk of process.stdin) chunks.push(chunk);
const job = JSON.parse(Buffer.concat(chunks).toString("utf8"));
const out = {};
if (job.lower) out.lower = job.lower.map(pyLower);
if (job.unescape) out.unescape = job.unescape.map(unescapeHtml);
if (job.strip) out.strip = job.strip.map(pyStrip);
if (job.unquote) out.unquote = job.unquote.map(unquotePlus);
if (job.norm) out.norm = job.norm.map(norm);
if (job.norm_sql) out.norm_sql = job.norm_sql.map(normSql);
if (job.norm_sql_moved) out.norm_sql_moved = job.norm_sql_moved.map(normSqlMoved);
if (job.norm_shell) out.norm_shell = job.norm_shell.map((s) => normShell(norm(s)));
if (job.match) {
  out.match = job.match.patterns.map((pattern) => {
    const rx = compilePy(pattern);
    return job.match.strings.map((text) => (rx.test(text) ? 1 : 0)).join("");
  });
}
process.stdout.write(JSON.stringify(out));
