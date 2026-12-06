<?php
declare(strict_types=1);

namespace Waffle\Py;

/**
 * UTF-8 helpers. Strings in the engine are UTF-8 byte strings; a JS string or a Python str is a sequence of code points.
 * Proven by: engines/php/test/raw.php (every kind of invalid sequence), tools/check_pytables.py (norm job).
 */
final class Utf8
{
    /** Replaces invalid UTF-8 with U+FFFD (not "?") and leaves valid input untouched. */
    public static function scrub(string $value): string
    {
        if (mb_check_encoding($value, "UTF-8")) {
            return $value;
        }
        $previous = mb_substitute_character();
        mb_substitute_character(0xFFFD);
        try {
            return mb_scrub($value, "UTF-8");
        } finally {
            mb_substitute_character($previous);
        }
    }

    /** U+0000..U+00FF as UTF-8, like Python chr(n) / JS String.fromCharCode(n) for "\xNN" escapes. */
    public static function latin1Char(int $code): string
    {
        return $code < 0x80 ? chr($code) : chr(0xC0 | ($code >> 6)) . chr(0x80 | ($code & 0x3F));
    }
}
