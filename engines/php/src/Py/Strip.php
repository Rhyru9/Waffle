<?php
declare(strict_types=1);

namespace Waffle\Py;

/**
 * Python str.strip() (no arguments): removes the characters for which str.isspace() is true
 * (29 code points: U+0009..U+000D, U+001C..U+0020, U+0085, U+00A0, U+1680, U+2000..U+200A, U+2028,
 * U+2029, U+202F, U+205F, U+3000; not U+FEFF, not U+180E). Mirrors engines/js/src/py/strip.js.
 * Proven by: tools/check_pytables.py (strip job: every code point alone and next to "a").
 */
final class Strip
{
    private const SPACE = '\t-\r\x{1c}-\x{20}\x{85}\x{a0}\x{1680}\x{2000}-\x{200a}\x{2028}\x{2029}\x{202f}\x{205f}\x{3000}';

    public static function strip(string $value): string
    {
        $class = self::SPACE;
        return Preg::req(preg_replace("/^[{$class}]+|[{$class}]+\\z/u", "", $value), "strip");
    }
}
