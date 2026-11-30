<?php
declare(strict_types=1);

// Reads a JSON array of {"param": ..., "value": ...} from stdin and prints one result per item:
// null or {"class", "score", "families"}. A case with "param": null is classify(value) (no parameter name).
// Used by engines/js/test/crossengine.test.js and tools/check_v3.py.
require dirname(__DIR__) . "/src/Inspector.php";

use Wafer\Inspector;

$engine = Inspector::load(dirname(__DIR__, 3));
$cases = json_decode((string) stream_get_contents(STDIN), true, 8, JSON_THROW_ON_ERROR);
$out = [];
foreach ($cases as $case) {
    $got = $case["param"] === null ? $engine->classify((string) $case["value"]) : $engine->inspect((string) $case["param"], (string) $case["value"]);
    $out[] = $got === null ? null : ["class" => $got["class"], "score" => $got["score"], "families" => array_values($got["families"])];
}
echo json_encode($out, JSON_THROW_ON_ERROR);
