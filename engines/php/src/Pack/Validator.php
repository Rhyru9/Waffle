<?php
declare(strict_types=1);

namespace Waffle\Pack;

/**
 * Shape rules for pack.json and for a class file: the contract schema/rule-pack.schema.json and
 * schema/class-file.schema.json describe, enforced in code (the loader never trusts a pack, even a hashed one).
 * Compiling the patterns is Loader. Same rules and same messages as engines/js/src/pack/validate.js.
 * Proven by: engines/php/test/badpacks.php (the shared list fixtures/bad-packs.json) and tools/check_schema.py.
 */
final class Validator
{
    public const VIEWS = ["r", "n", "h", "j", "k", "g", "s", "x"];
    public const PACK_KEYS = ["classes", "deferred", "engineApi", "maxPatternLength", "name", "redirectKey", "status", "threshold", "version"];
    public const RULE_KEYS = ["family", "id", "pattern", "view", "weight"];
    /** Optional "key": pattern the stripped norm(parameter name) must match for the rule to run. */
    public const RULE_KEYS_KEYED = ["family", "id", "key", "pattern", "view", "weight"];

    /** JSON 3 and 3.0 are the same number for JS; accept an integral float here too. */
    private static function integer(mixed $value): ?int
    {
        if (is_int($value)) {
            return $value;
        }
        if (is_float($value) && is_finite($value) && floor($value) === $value && abs($value) < 9.0e15) {
            return (int) $value;
        }
        return null;
    }

    private static function inRange(mixed $value, int $low, int $high): bool
    {
        $int = self::integer($value);
        return $int !== null && $int >= $low && $int <= $high;
    }

    /** @param array<mixed> $value */
    private static function sameKeys(array $value, array $expected): bool
    {
        $keys = array_map("strval", array_keys($value));
        sort($keys);
        return $keys === $expected;
    }

    /** JS counts UTF-16 code units, so a pattern is measured the same way. */
    public static function length(string $text): int
    {
        return intdiv(strlen((string) mb_convert_encoding($text, "UTF-16LE", "UTF-8")), 2);
    }

    private static function isMap(mixed $value): bool
    {
        return is_array($value) && ($value === [] || !array_is_list($value));
    }

    /**
     * @param mixed $pack  pack.json decoded as arrays
     * @param mixed $shape the same text decoded as objects: json_decode(..., true) turns {} into [], so only this
     *                     copy can tell an empty object from an empty list (deferred: {} is not a list)
     */
    public static function assertPack(mixed $pack, mixed $shape = null): void
    {
        if (!self::isMap($pack) || !self::sameKeys($pack, self::PACK_KEYS)) {
            throw new \RuntimeException("kunci pack.json ditolak");
        }
        if (!is_string($pack["version"]) || preg_match('/^\d+\.\d+\.\d+\z/', $pack["version"]) !== 1) {
            throw new \RuntimeException("versi ditolak");
        }
        if ($pack["name"] !== "waffle-rules") {
            throw new \RuntimeException("nama paket ditolak");
        }
        if (self::integer($pack["engineApi"]) !== 1) {
            throw new \RuntimeException("engineApi tidak didukung");
        }
        if (!in_array($pack["status"], ["example", "research", "stable"], true)) {
            throw new \RuntimeException("status ditolak");
        }
        if (!self::inRange($pack["threshold"], 1, 4)) {
            throw new \RuntimeException("ambang ditolak");
        }
        if (!self::inRange($pack["maxPatternLength"], 20, 2000)) {
            throw new \RuntimeException("maxPatternLength ditolak");
        }
        if (!is_string($pack["redirectKey"]) || $pack["redirectKey"] === "" || self::length($pack["redirectKey"]) > self::integer($pack["maxPatternLength"])) {
            throw new \RuntimeException("redirectKey ditolak");
        }
        if (!is_array($pack["classes"]) || $pack["classes"] === [] || !array_is_list($pack["classes"])) {
            throw new \RuntimeException("daftar kelas kosong");
        }
        if (!is_array($pack["deferred"]) || !array_is_list($pack["deferred"]) || (is_object($shape) && is_object($shape->deferred ?? null))) {
            throw new \RuntimeException("deferred ditolak");
        }
        foreach ($pack["deferred"] as $item) {
            if (!self::isMap($item) || !self::sameKeys($item, ["id", "reason"]) || !is_string($item["id"]) || $item["id"] === "") {
                throw new \RuntimeException("deferred ditolak");
            }
            if (!is_string($item["reason"]) || $item["reason"] === "") {
                throw new \RuntimeException("alasan deferred kosong");
            }
        }
        foreach ($pack["classes"] as $entry) {
            if (
                !self::isMap($entry)
                || !self::sameKeys($entry, ["file", "id", "sha256"])
                || !is_string($entry["id"]) || preg_match('/^[a-z][a-z0-9]*\z/', $entry["id"]) !== 1
                || !is_string($entry["file"]) || preg_match('/^classes\/[a-z][a-z0-9]*\.json\z/', $entry["file"]) !== 1
                || !is_string($entry["sha256"]) || preg_match('/^[0-9a-f]{64}\z/', $entry["sha256"]) !== 1
            ) {
                throw new \RuntimeException("entri kelas ditolak");
            }
        }
    }

    /**
     * Returns the rules of a class file after checking their shape (patterns are not compiled here).
     *
     * @return list<array{id:string,family:string,weight:int,view:string,pattern:string}>
     */
    public static function validateClass(string $id, mixed $body, int $maxPatternLength): array
    {
        if (!self::isMap($body) || ($body["class"] ?? null) !== $id) {
            throw new \RuntimeException("kelas di berkas bukan {$id}");
        }
        if (!self::sameKeys($body, ["class", "rules"])) {
            throw new \RuntimeException("kunci kelas ditolak: {$id}");
        }
        if (!is_array($body["rules"]) || $body["rules"] === [] || !array_is_list($body["rules"])) {
            throw new \RuntimeException("kelas kosong: {$id}");
        }
        $ids = [];
        $rules = [];
        foreach ($body["rules"] as $rule) {
            if (!self::isMap($rule) || !(self::sameKeys($rule, self::RULE_KEYS) || self::sameKeys($rule, self::RULE_KEYS_KEYED))) {
                throw new \RuntimeException("kunci aturan ditolak: {$id}");
            }
            if (!is_string($rule["id"]) || preg_match('/^[a-z][a-z0-9]*\.[a-z0-9_]+\z/', $rule["id"]) !== 1 || !str_starts_with($rule["id"], $id . ".")) {
                throw new \RuntimeException("id aturan ditolak: " . (is_string($rule["id"]) ? $rule["id"] : json_encode($rule["id"])));
            }
            if (isset($ids[$rule["id"]])) {
                throw new \RuntimeException("id ganda: {$rule["id"]}");
            }
            $ids[$rule["id"]] = true;
            if (!is_string($rule["family"]) || preg_match('/^[a-z][a-z0-9_]*\z/', $rule["family"]) !== 1) {
                throw new \RuntimeException("family ditolak: {$rule["id"]}");
            }
            if (!self::inRange($rule["weight"], 1, 4)) {
                throw new \RuntimeException("bobot ditolak: {$rule["id"]}");
            }
            if (!is_string($rule["view"]) || !in_array($rule["view"], self::VIEWS, true)) {
                throw new \RuntimeException("view ditolak: {$rule["id"]}");
            }
            if (!is_string($rule["pattern"]) || $rule["pattern"] === "" || self::length($rule["pattern"]) > $maxPatternLength) {
                throw new \RuntimeException("pola ditolak: {$rule["id"]}");
            }
            if (array_key_exists("key", $rule) && (!is_string($rule["key"]) || $rule["key"] === "" || self::length($rule["key"]) > $maxPatternLength)) {
                throw new \RuntimeException("key ditolak: {$rule["id"]}");
            }
            $rule["weight"] = (int) self::integer($rule["weight"]);
            $rules[] = $rule;
        }
        return $rules;
    }
}
