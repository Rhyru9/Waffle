<?php
declare(strict_types=1);

// The PHP engine must label exactly like the Python detector (deteksi_luas_v3.py): every answer recorded
// in fixtures/v3-oracle.json (tools/check_v3.py --record) must be reproduced.
require dirname(__DIR__) . "/src/Inspector.php";

use Wafer\Inspector;

$root = dirname(__DIR__, 3);
$engine = Inspector::load($root);
$oracle = json_decode((string) file_get_contents($root . "/fixtures/v3-oracle.json"), true, 16, JSON_THROW_ON_ERROR);
if (count($oracle["cases"]) < 4000) {
    fwrite(STDERR, "v3-oracle.json terlalu pendek\n");
    exit(1);
}
$failed = 0;

// Every rule of the pack must fire at least minFires times in the fixture (unless the fixture lists it as unreachable):
// a rule the fixture never fires is a rule whose weight, view or pattern could drift without any test noticing.
$pack = json_decode((string) file_get_contents($root . "/pack.json"), true, 16, JSON_THROW_ON_ERROR);
$ids = [];
foreach ($pack["classes"] as $entry) {
    $body = json_decode((string) file_get_contents($root . "/" . $entry["file"]), true, 16, JSON_THROW_ON_ERROR);
    foreach ($body["rules"] as $rule) {
        $ids[] = $rule["id"];
    }
}
$minFires = $oracle["meta"]["coverage"]["minFires"] ?? 0;
$unreachable = $oracle["meta"]["coverage"]["unreachable"] ?? [];
$fired = [];
foreach ($oracle["cases"] as $case) {
    foreach ($case["scores"] as [, $names]) {
        foreach ($names as $name) {
            $fired[$name] = ($fired[$name] ?? 0) + 1;
        }
    }
}
if ($minFires < 3) {
    fwrite(STDERR, "meta.coverage.minFires must be at least 3\n");
    $failed++;
}
$thin = array_values(array_filter($ids, static fn (string $id): bool => ($fired[$id] ?? 0) < $minFires && !in_array($id, $unreachable, true)));
if ($thin !== [] || count($unreachable) > 5 || array_diff($unreachable, $ids) !== []) {
    fwrite(STDERR, "rules the fixture does not fire enough: " . implode(", ", $thin) . " (unreachable: " . implode(", ", $unreachable) . "); re-record with tools/check_v3.py --record\n");
    $failed++;
}
foreach ($oracle["cases"] as $case) {
    $got = $case["param"] === null ? $engine->classify($case["value"]) : $engine->inspect($case["param"], $case["value"]);
    $normalised = $got === null ? null : ["class" => $got["class"], "score" => $got["score"], "families" => array_values($got["families"])];
    $scored = [];
    foreach ($engine->scoreClasses($case["param"], $case["value"]) as $entry) {
        if ($entry["score"] > 0) {
            $scored[$entry["class"]] = [$entry["score"], $entry["rules"]];
        }
    }
    if ($normalised !== $case["expect"] || $scored !== $case["scores"]) {
        fwrite(STDERR, "param=" . json_encode($case["param"]) . " value=" . json_encode(mb_substr($case["value"], 0, 80)) . "\n  v3=" . json_encode($case["expect"]) . "\n  php=" . json_encode($normalised) . "\n  v3scores=" . json_encode($case["scores"]) . "\n  phpscores=" . json_encode($scored) . "\n");
        if (++$failed >= 5) {
            break;
        }
    }
}
if ($failed > 0) {
    exit(1);
}
echo "php v3-oracle ok (" . count($oracle["cases"]) . " cases)\n";
