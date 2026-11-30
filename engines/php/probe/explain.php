<?php
declare(strict_types=1);

// Reads a JSON array of {"param": ..., "value": ...} ("param": null = classify(value)) from stdin and prints, per item,
// {"<class>": [score, [rule ids that fired]]} for every class that scored. Counterpart of engines/js/probe/explain.mjs,
// used by tools/check_v3.py to compare with deteksi_luas_v3.score_classes() for ALL classes, not only the winner.
require dirname(__DIR__) . "/src/Inspector.php";

use Wafer\Inspector;

$engine = Inspector::load(dirname(__DIR__, 3));
$cases = json_decode((string) stream_get_contents(STDIN), true, 8, JSON_THROW_ON_ERROR);
$out = [];
foreach ($cases as $case) {
    $row = [];
    foreach ($engine->scoreClasses($case["param"] === null ? null : (string) $case["param"], (string) $case["value"]) as $entry) {
        if ($entry["score"] > 0) {
            $row[$entry["class"]] = [$entry["score"], $entry["rules"]];
        }
    }
    $out[] = $row === [] ? new stdClass() : $row;
}
echo json_encode($out, JSON_THROW_ON_ERROR);
