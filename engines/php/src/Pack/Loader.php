<?php
declare(strict_types=1);

namespace Waffle\Pack;

use Waffle\Py\Dialect;

/**
 * Loader::load($root): integrity.json -> pack.json -> every class file (hash from pack.json) -> compiled rules.
 * Returns what the engine needs: version, threshold, redirectKey, redirectRx, classes: [{id, rules: [{..., rx}]}]
 * where rx is a PCRE /.../u that matches like the Python pattern (Py\Dialect).
 * Mirrors engines/js/src/pack/load.js.
 * Proven by: engines/php/test/badpacks.php, engines/php/test/vectors.php (every rule fires on its samples).
 */
final class Loader
{
    /** @return array<string,mixed> */
    public static function load(string $root): array
    {
        $bytes = Integrity::verify($root);
        $pack = json_decode($bytes, true, 16, JSON_THROW_ON_ERROR);
        Validator::assertPack($pack, json_decode($bytes, false, 16, JSON_THROW_ON_ERROR));
        $maxPatternLength = (int) $pack["maxPatternLength"];
        $seen = [];
        $classes = [];
        foreach ($pack["classes"] as $entry) {
            if (isset($seen[$entry["id"]])) {
                throw new \RuntimeException("kelas ganda: {$entry["id"]}");
            }
            $seen[$entry["id"]] = true;
            $bytes = Integrity::read($root, $entry["file"]);
            if (!hash_equals($entry["sha256"], hash("sha256", $bytes))) {
                throw new \RuntimeException("hash tidak cocok: {$entry["file"]}" . Integrity::crlfHint($bytes, $entry["sha256"]));
            }
            $rules = Validator::validateClass($entry["id"], json_decode($bytes, true, 16, JSON_THROW_ON_ERROR), $maxPatternLength);
            foreach ($rules as &$rule) {
                $rule["rx"] = Dialect::compile($rule["pattern"], $rule["id"]);
                $rule["keyRx"] = array_key_exists("key", $rule) ? Dialect::compile($rule["key"], $rule["id"] . ".key") : null;
            }
            unset($rule);
            $classes[] = ["id" => $entry["id"], "rules" => $rules];
        }
        return [
            "version" => $pack["version"],
            "threshold" => (int) $pack["threshold"],
            "redirectKey" => $pack["redirectKey"],
            "redirectRx" => Dialect::compile($pack["redirectKey"], "redirectKey"),
            "classes" => $classes,
        ];
    }
}
