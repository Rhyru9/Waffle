<?php
declare(strict_types=1);

namespace Waffle\V3;

use Waffle\Py\Preg;
use Waffle\Py\Strip;

/**
 * score_classes() / classify() / classify_kv() of deteksi_luas_v3.py on top of a loaded pack.
 *   scoreClasses($pack, $param, $value)  one entry per class: class, score, rules (ids that fired), families
 *   inspect($pack, $param, $value)       classify_kv(param, value): the winning class or null
 *   classify($pack, $value)              classify(value): no parameter name (see Views)
 * The winner is the highest score, the earliest class in pack order on a tie, and only if score >= threshold
 * (v3: max(ORDER, key=(score, -index)) and score >= TAU). Families are sorted and unique, as in v3.
 * Mirrors engines/js/src/v3/score.js.
 * Proven by: engines/php/test/regression.php (the full scoreClasses() output vs the answers recorded from the JS engine),
 * tools/check_rules.py (each rule alone) and engines/php/test/inspect.php.
 */
final class Score
{
    /**
     * @param array<string,mixed> $pack
     * @return list<array{class:string,score:int,rules:list<string>,families:list<string>}>
     */
    public static function scoreClasses(array $pack, ?string $param, string $value): array
    {
        $views = Views::build($param, $value, $pack["redirectRx"]);
        // Rules with a "key" run only when the stripped norm(parameter name) matches it (same stripping as the redirect gate).
        $strippedKey = false;
        $out = [];
        foreach ($pack["classes"] as $class) {
            $score = 0;
            $rules = [];
            $families = [];
            foreach ($class["rules"] as $rule) {
                $text = $views[$rule["view"]];
                if ($text === null) {
                    continue;
                }
                if (($rule["keyRx"] ?? null) !== null) {
                    if ($strippedKey === false) {
                        $strippedKey = $views["k"] === null ? null : Strip::strip($views["k"]);
                    }
                    if ($strippedKey === null || !Preg::matches($rule["keyRx"], $strippedKey, $rule["id"] . ".key")) {
                        continue;
                    }
                }
                // Views s and x have a second text (Views): either one may match.
                if (!Preg::matches($rule["rx"], $text, $rule["id"])
                    && !($rule["view"] === "s" && $views["s2"] !== null && Preg::matches($rule["rx"], $views["s2"], $rule["id"]))
                    && !($rule["view"] === "x" && $views["x2"] !== null && Preg::matches($rule["rx"], $views["x2"], $rule["id"]))) {
                    continue;
                }
                $score += $rule["weight"];
                $rules[] = $rule["id"];
                $families[$rule["family"]] = true;
            }
            $names = array_keys($families);
            sort($names, SORT_STRING);
            $out[] = ["class" => $class["id"], "score" => $score, "rules" => $rules, "families" => $names];
        }
        return $out;
    }

    /**
     * @param list<array{class:string,score:int,rules:list<string>,families:list<string>}> $scored
     * @return array{class:string,score:int,families:list<string>}|null
     */
    public static function best(array $scored, int $threshold): ?array
    {
        $winner = null;
        foreach ($scored as $entry) {
            if ($entry["score"] < $threshold) {
                continue;
            }
            if ($winner === null || $entry["score"] > $winner["score"]) {
                $winner = $entry;
            }
        }
        return $winner === null ? null : ["class" => $winner["class"], "score" => $winner["score"], "families" => $winner["families"]];
    }

    /** @param array<string,mixed> $pack */
    public static function inspect(array $pack, string $param, string $value): ?array
    {
        return self::best(self::scoreClasses($pack, $param, $value), $pack["threshold"]);
    }

    /** @param array<string,mixed> $pack */
    public static function classify(array $pack, string $value): ?array
    {
        return self::best(self::scoreClasses($pack, null, $value), $pack["threshold"]);
    }
}
