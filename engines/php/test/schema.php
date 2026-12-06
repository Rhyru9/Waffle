<?php
declare(strict_types=1);

// The constants of Pack\Validator are the ones the schemas state (the JS twin is engines/js/test/pack-validate.test.js).
require dirname(__DIR__) . "/src/Inspector.php";

use Waffle\Pack\Integrity;
use Waffle\Pack\Validator;

$root = dirname(__DIR__, 3);
$pack = json_decode((string) file_get_contents($root . "/schema/rule-pack.schema.json"), true, 64, JSON_THROW_ON_ERROR);
$file = json_decode((string) file_get_contents($root . "/schema/class-file.schema.json"), true, 64, JSON_THROW_ON_ERROR);
$rule = $file["properties"]["rules"]["items"];
$sorted = static function (array $list): array {
    sort($list);
    return $list;
};
$checks = [
    "pack keys" => [Validator::PACK_KEYS, $sorted(array_keys($pack["properties"]))],
    "pack keys are all required" => [Validator::PACK_KEYS, $sorted($pack["required"])],
    "rule keys (incl. optional key)" => [Validator::RULE_KEYS_KEYED, $sorted(array_keys($rule["properties"]))],
    "required rule keys" => [Validator::RULE_KEYS, $sorted($rule["required"])],
    "views" => [$sorted(Validator::VIEWS), $sorted($rule["properties"]["view"]["enum"])],
];
$integrity = json_decode((string) file_get_contents($root . "/integrity.json"), true, 8, JSON_THROW_ON_ERROR);
$failed = 0;
foreach ($checks as $name => [$code, $schema]) {
    if ($code !== $schema) {
        fwrite(STDERR, "{$name}: code " . json_encode($code) . " but schema " . json_encode($schema) . "\n");
        $failed++;
    }
}
foreach (Integrity::REQUIRED_LOCKED as $rel) {
    if (!array_key_exists($rel, $integrity["files"])) {
        fwrite(STDERR, "integrity.json does not lock {$rel}\n");
        $failed++;
    }
}
if ($failed > 0) {
    exit(1);
}
echo "php schema drift tests ok\n";
