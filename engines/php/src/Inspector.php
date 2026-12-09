<?php
declare(strict_types=1);

namespace Waffle;

use Waffle\Pack\Loader;
use Waffle\Py\Dialect;
use Waffle\Py\Html;
use Waffle\V3\Norm;
use Waffle\V3\Score;

// Loaded explicitly so the engine also works without Composer's autoloader (the tests require this file alone).
foreach (["Py/Data", "Py/Preg", "Py/Utf8", "Py/Lower", "Py/Strip", "Py/Html", "Py/UrlQuote", "Py/Dialect", "V3/Norm", "V3/Unwrap", "V3/Views", "V3/Score", "Pack/Integrity", "Pack/Validator", "Pack/Loader"] as $module) {
    require_once __DIR__ . "/{$module}.php";
}

/**
 * Entry point of the PHP engine: a loaded pack plus the same operations as the JS engine (engines/js/src/index.js).
 * Everything with logic lives in the modules (see docs/ARCHITECTURE.md); this class only holds the pack and keeps
 * the old static helpers the tools and tests call.
 * Proven by: engines/php/test/inspect.php, engines/php/test/raw.php, engines/php/test/regression.php, engines/php/test/vectors.php.
 */
final class Inspector
{
    /** @param array<string,mixed> $pack a pack as returned by Pack\Loader::load() */
    public function __construct(private array $pack)
    {
        foreach (["mb_scrub", "mb_str_split", "mb_ord", "mb_chr", "mb_check_encoding", "mb_convert_encoding"] as $needed) {
            if (!function_exists($needed)) {
                throw new \RuntimeException("ekstensi mbstring wajib");
            }
        }
    }

    public static function load(string $root): self
    {
        return new self(Loader::load($root));
    }

    /**
     * classify_kv(param, value) of v3: the winning class, or null. Input may be arbitrary bytes (web logs are not
     * always UTF-8): invalid sequences become U+FFFD. A PCRE error is raised, never treated as "no match".
     *
     * @return array{class:string,score:int,families:list<string>}|null
     */
    public function inspect(string $param, string $value): ?array
    {
        return Score::inspect($this->pack, $param, $value);
    }

    /**
     * classify(value) of v3 without a parameter name (a "\x1f" in the value still splits key and value, as in v3).
     *
     * @return array{class:string,score:int,families:list<string>}|null
     */
    public function classify(string $value): ?array
    {
        return Score::classify($this->pack, $value);
    }

    /**
     * score_classes() of v3: one entry per class with its score, the rule ids that fired and their families.
     * $param null means no parameter name (see classify()).
     *
     * @return list<array{class:string,score:int,rules:list<string>,families:list<string>}>
     */
    public function scoreClasses(?string $param, string $value): array
    {
        return Score::scoreClasses($this->pack, $param, $value);
    }

    public static function norm(string $value): string
    {
        return Norm::norm($value);
    }

    public static function normSql(string $value): string
    {
        return Norm::normSql($value);
    }

    /** The second SQL text (line comments moved to the end), or null when the value has none. */
    public static function normSqlMoved(string $value): ?string
    {
        return Norm::normSqlMoved($value);
    }

    /** The second shell text of view x for a raw value (normShell(norm(value))), or null when it equals n. */
    public static function normShell(string $value): ?string
    {
        return Norm::normShell(Norm::norm($value));
    }

    public static function unescapeHtml(string $value): string
    {
        return Html::unescape($value);
    }

    /** True if the pattern compiles exactly as the loader will compile it (used by tools that check a pattern before adding it). */
    public static function compiles(string $pattern): bool
    {
        return Dialect::compiles($pattern);
    }

    /** Compiled /.../u for a v3 (Python re) pattern; throws if it does not compile. Used by the tests. */
    public static function regexFor(string $pattern): string
    {
        return Dialect::compile($pattern, "regexFor");
    }
}
