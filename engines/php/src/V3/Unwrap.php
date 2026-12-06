<?php
declare(strict_types=1);

namespace Waffle\V3;

use Waffle\Py\Preg;

/**
 * deteksi_luas_v3._unwrap(): opens Log4Shell-style lookups. Up to 4 rounds of ${lower:x} / ${upper:x} -> x,
 * then ${anything:...-x} -> x. Mirrors engines/js/src/v3/unwrap.js.
 * Proven by: engines/php/test/unwrap.php (the round count), engines/php/test/regression.php (view "j" feeds the jndi rules) and engines/php/test/inspect.php.
 */
final class Unwrap
{
    /** Same order as v3 _unwrap(): ${lower:x}/${upper:x} first, then ${...:-x} defaults. */
    public static function unwrap(string $value): string
    {
        for ($i = 0; $i < 4; $i++) {
            $next = Preg::req(preg_replace('/\$\{(?:lower|upper):([^{}])\}/u', '$1', $value), "unwrap");
            $next = Preg::req(preg_replace('/\$\{[^{}:]*:[^{}]*?-([^{}])\}/u', '$1', $next), "unwrap");
            if ($next === $value) {
                break;
            }
            $value = $next;
        }
        return $value;
    }
}
