<?php
declare(strict_types=1);

namespace Waffle\V3;

use Waffle\Py\Preg;

/**
 * Opens Log4Shell-style lookups the way Log4j resolves them, for view "j". Up to 4 rounds of
 * ${lower:x} / ${upper:x} / ${date:'x'} -> x, then ${anything:-x} -> x (and v3's ${a:b-c} -> c).
 * Any length, the first ":-" as the default, and ${jndi:...} is never opened; why each differs from
 * deteksi_luas_v3._unwrap is written in engines/js/src/v3/unwrap.js, which this mirrors.
 * Proven by: engines/php/test/unwrap.php (vectors, the round count, linear time), engines/php/test/regression.php (view "j" feeds the jndi rules) and engines/php/test/inspect.php.
 */
final class Unwrap
{
    private const CASE = '/\$\{(?:(?:lower|upper):([^{}]*)|date:\'([^\'{}]*)\')\}/u';
    private const DEFAULT = '/\$\{(?! *jndi *:)(?:(?:[^{}:]|:(?!-))*:-([^{}]*)|[^{}:]*:[^{}]*?-([^{}]))\}/u';

    /** Same order as v3 _unwrap(): case and date lookups first, then defaults, in each round. */
    public static function unwrap(string $value): string
    {
        for ($i = 0; $i < 4; $i++) {
            $next = Preg::req(preg_replace(self::CASE, '$1$2', $value), "unwrap");
            $next = Preg::req(preg_replace(self::DEFAULT, '$1$2', $next), "unwrap");
            if ($next === $value) {
                break;
            }
            $value = $next;
        }
        return $value;
    }
}
