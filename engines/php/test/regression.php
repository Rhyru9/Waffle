<?php
declare(strict_types=1);

// The PHP engine must give exactly the answers recorded in fixtures/regression.json (recorded from the JS engine by
// tools/record-regression.mjs): this is the cross-engine guarantee on 4,000+ inputs, every rule firing >= minFires times.
require_once dirname(__DIR__) . "/src/Inspector.php";

use Waffle\Inspector;

$root = dirname(__DIR__, 3);
$engine = Inspector::load($root);
$fixture = json_decode((string) file_get_contents($root . "/fixtures/regression.json"), true, 16, JSON_THROW_ON_ERROR);
if (count($fixture["cases"]) < 4000) {
    fwrite(STDERR, "regression.json terlalu pendek\n");
    exit(1);
}
$failed = 0;

$pack = json_decode((string) file_get_contents($root . "/pack.json"), true, 16, JSON_THROW_ON_ERROR);
$ids = [];
foreach ($pack["classes"] as $entry) {
    $body = json_decode((string) file_get_contents($root . "/" . $entry["file"]), true, 16, JSON_THROW_ON_ERROR);
    foreach ($body["rules"] as $rule) {
        $ids[] = $rule["id"];
    }
}
$minFires = $fixture["meta"]["coverage"]["minFires"] ?? 0;
$unreachable = $fixture["meta"]["coverage"]["unreachable"] ?? [];
$fired = [];
foreach ($fixture["cases"] as $case) {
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
    fwrite(STDERR, "rules the fixture does not fire enough: " . implode(", ", $thin) . "; add samples to fixtures/vectors/<class>.json and run node tools/record-regression.mjs\n");
    $failed++;
}
foreach ($fixture["cases"] as $case) {
    $got = $case["param"] === null ? $engine->classify($case["value"]) : $engine->inspect($case["param"], $case["value"]);
    $normalised = $got === null ? null : ["class" => $got["class"], "score" => $got["score"], "families" => array_values($got["families"])];
    $scored = [];
    foreach ($engine->scoreClasses($case["param"], $case["value"]) as $entry) {
        if ($entry["score"] > 0) {
            $scored[$entry["class"]] = [$entry["score"], $entry["rules"]];
        }
    }
    if ($normalised !== $case["expect"] || $scored !== $case["scores"]) {
        fwrite(STDERR, "param=" . json_encode($case["param"]) . " value=" . json_encode(mb_substr($case["value"], 0, 80)) . "\n  recorded=" . json_encode($case["expect"]) . "\n  php=" . json_encode($normalised) . "\n  recordedScores=" . json_encode($case["scores"]) . "\n  phpScores=" . json_encode($scored) . "\n");
        if (++$failed >= 5) {
            break;
        }
    }
}
if ($failed > 0) {
    exit(1);
}
echo "php regression ok (" . count($fixture["cases"]) . " cases)\n";
