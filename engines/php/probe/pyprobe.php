<?php
declare(strict_types=1);

// Reads {"lower": [...], "unescape": [...], "strip": [...], "unquote": [...], "norm": [...], "match": {"patterns": [...], "strings": [...]}} from stdin and
// prints {"lower": [...], "unescape": [...], "strip": [...], "unquote": [...], "norm": [...], "match": ["0101..." per pattern]}.
// Used by tools/check_pytables.py to compare the PHP tables and dialect translation with Python.
require dirname(__DIR__) . "/src/Inspector.php";

use Waffle\Inspector;
use Waffle\Py\Lower;
use Waffle\Py\Strip;
use Waffle\Py\UrlQuote;

$job = json_decode((string) stream_get_contents(STDIN), true, 8, JSON_THROW_ON_ERROR);
$out = [];
if (isset($job["lower"])) {
    $out["lower"] = array_map(static fn (string $s): string => Lower::lower($s), $job["lower"]);
}
if (isset($job["unescape"])) {
    $out["unescape"] = array_map(static fn (string $s): string => Inspector::unescapeHtml($s), $job["unescape"]);
}
if (isset($job["strip"])) {
    $out["strip"] = array_map(static fn (string $s): string => Strip::strip($s), $job["strip"]);
}
if (isset($job["unquote"])) {
    $out["unquote"] = array_map(static fn (string $s): string => UrlQuote::unquotePlus($s), $job["unquote"]);
}
if (isset($job["norm"])) {
    $out["norm"] = array_map(static fn (string $s): string => Inspector::norm($s), $job["norm"]);
}
if (isset($job["norm_sql"])) {
    $out["norm_sql"] = array_map(static fn (string $s): string => Inspector::normSql($s), $job["norm_sql"]);
}
if (isset($job["norm_sql_moved"])) {
    $out["norm_sql_moved"] = array_map(static fn (string $s): ?string => Inspector::normSqlMoved($s), $job["norm_sql_moved"]);
}
if (isset($job["norm_shell"])) {
    $out["norm_shell"] = array_map(static fn (string $s): ?string => Inspector::normShell($s), $job["norm_shell"]);
}
if (isset($job["match"])) {
    $out["match"] = [];
    foreach ($job["match"]["patterns"] as $pattern) {
        $rx = Inspector::regexFor($pattern);
        $bits = "";
        foreach ($job["match"]["strings"] as $text) {
            $bits .= preg_match($rx, $text) === 1 ? "1" : "0";
        }
        $out["match"][] = $bits;
    }
}
echo json_encode($out, JSON_THROW_ON_ERROR);
