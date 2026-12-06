<?php
declare(strict_types=1);

// fixtures/vectors/<class>.json + common.json on the PHP engine (same merge as tools/vectors.mjs); the JS twin is
// engines/js/test/rule-vectors.test.js.
require_once dirname(__DIR__) . "/src/Inspector.php";

use Waffle\Inspector;

$root = dirname(__DIR__, 3);
$engine = Inspector::load($root);
$pack = json_decode((string) file_get_contents($root . "/pack.json"), true, 16, JSON_THROW_ON_ERROR);
$read = fn (string $rel) => json_decode((string) file_get_contents($root . "/" . $rel), true, 16, JSON_THROW_ON_ERROR);
$vectors = ["fires" => [], "detect" => [], "benign" => $read("fixtures/vectors/common.json")["benign"] ?? []];
foreach ($pack["classes"] as $entry) {
    $body = $read("fixtures/vectors/{$entry["id"]}.json");
    if (($body["class"] ?? null) !== $entry["id"]) {
        fwrite(STDERR, "fixtures/vectors/{$entry["id"]}.json: class harus {$entry["id"]}\n");
        exit(1);
    }
    foreach ($body["fires"] ?? [] as $id => $samples) {
        $vectors["fires"][$id] = $samples;
    }
    array_push($vectors["detect"], ...($body["detect"] ?? []));
    array_push($vectors["benign"], ...($body["benign"] ?? []));
}
$ids = [];
foreach ($pack["classes"] as $entry) {
    $body = json_decode((string) file_get_contents($root . "/" . $entry["file"]), true, 16, JSON_THROW_ON_ERROR);
    foreach ($body["rules"] as $rule) {
        $ids[] = $rule["id"];
    }
}
$errors = [];
foreach ($ids as $id) {
    if (empty($vectors["fires"][$id])) {
        $errors[] = "no fires sample: {$id}";
    }
}
foreach ($vectors["fires"] as $id => $samples) {
    if (!in_array($id, $ids, true)) {
        $errors[] = "sample for unknown rule: {$id}";
        continue;
    }
    foreach ($samples as [$param, $value]) {
        $fired = [];
        foreach ($engine->scoreClasses($param, $value) as $entry) {
            array_push($fired, ...$entry["rules"]);
        }
        if (!in_array($id, $fired, true)) {
            $errors[] = "does not fire: {$id} " . json_encode($value);
        }
    }
}
foreach ($vectors["detect"] as [$param, $value, $class]) {
    $got = $engine->inspect($param, $value)["class"] ?? null;
    if ($got !== $class) {
        $errors[] = "detect: want {$class} got " . json_encode($got) . " for " . json_encode($value);
    }
}
foreach ($vectors["benign"] as [$param, $value]) {
    $got = $engine->inspect($param, $value);
    if ($got !== null) {
        $errors[] = "benign flagged as {$got["class"]} ({$got["score"]}): " . json_encode($value);
    }
}
if ($errors !== []) {
    fwrite(STDERR, implode("\n", array_slice($errors, 0, 20)) . "\n");
    exit(1);
}
echo "php rule vectors ok (" . count($vectors["fires"]) . " rules, " . count($vectors["detect"]) . " detect, " . count($vectors["benign"]) . " benign)\n";
