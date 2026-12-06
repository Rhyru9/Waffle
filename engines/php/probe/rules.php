<?php
declare(strict_types=1);

// Runs single rules of the pack on given texts. Reads {"mode": "match"|"time", "items": [{"id": "sqli.union", "texts": [...]}]} from stdin.
//   match -> one string of "0"/"1" per item (preg_match of the compiled rule for each text)
//   time  -> per item, milliseconds per text (one run each), to look for super-linear growth; -1 for a text on which the
//            engine raised (PCRE gave up: JIT stack or backtrack limit), so one text cannot hide the rest of the batch
// Counterpart of engines/js/probe/rules.mjs, used by tools/check_rules.py and tools/check_perf.py.
require dirname(__DIR__) . "/src/Inspector.php";

use Waffle\Pack\Loader;
use Waffle\Py\Preg;
use Waffle\Py\Utf8;

$pack = Loader::load(dirname(__DIR__, 3));
$rules = [];
foreach ($pack["classes"] as $class) {
    foreach ($class["rules"] as $rule) {
        $rules[$rule["id"]] = $rule;
    }
}
$job = json_decode((string) stream_get_contents(STDIN), true, 8, JSON_THROW_ON_ERROR);
$out = [];
foreach ($job["items"] as $item) {
    $rule = $rules[$item["id"]] ?? throw new RuntimeException("aturan tidak ada: " . $item["id"]);
    if ($job["mode"] === "time") {
        $times = [];
        foreach ($item["texts"] as $text) {
            $start = hrtime(true);
            try {
                Preg::matches($rule["rx"], Utf8::scrub($text), $rule["id"]);
                $times[] = (hrtime(true) - $start) / 1e6;
            } catch (\RuntimeException) {
                $times[] = -1.0;
            }
        }
        $out[] = $times;
        continue;
    }
    $bits = "";
    foreach ($item["texts"] as $text) {
        $bits .= Preg::matches($rule["rx"], Utf8::scrub($text), $rule["id"]) ? "1" : "0";
    }
    $out[] = $bits;
}
echo json_encode($out, JSON_THROW_ON_ERROR);
