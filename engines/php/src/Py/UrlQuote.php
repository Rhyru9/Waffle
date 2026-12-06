<?php
declare(strict_types=1);

namespace Waffle\Py;

require_once __DIR__ . "/Preg.php";

/**
 * Python urllib.parse.unquote_plus with its defaults, as contoh.norm() calls it. Mirrors engines/js/src/py/urlquote.js.
 * Proven by: tools/check_pytables.py (norm job) and engines/php/test/inspect.php.
 */
final class UrlQuote
{
    /**
     * Python urllib.parse.unquote_plus (utf-8, errors "replace"): "+" becomes " "; in every maximal run
     * of ASCII characters %XX becomes a byte and the bytes are decoded as UTF-8, ill-formed input giving
     * U+FFFD per maximal subpart ("%a0" alone is U+FFFD, "%c2%a0" is U+00A0). Characters >= U+0080 stand
     * alone and split the runs; "%" not followed by two hex digits stays.
     */
    public static function unquotePlus(string $value): string
    {
        $value = str_replace("+", " ", $value);
        if (!str_contains($value, "%")) {
            return $value;
        }
        return Preg::req(preg_replace_callback(
            "/[\\x00-\\x7f]+/",
            static fn (array $m): string => str_contains($m[0], "%") ? self::decodeRun($m[0]) : $m[0],
            $value
        ), "norm:percent");
    }

    private static function decodeRun(string $run): string
    {
        $parts = explode("%", $run);
        $bytes = $parts[0];
        $high = false;
        for ($i = 1, $n = count($parts); $i < $n; $i++) {
            $item = $parts[$i];
            if (strlen($item) >= 2 && ctype_xdigit($item[0]) && ctype_xdigit($item[1])) {
                $byte = (int) hexdec(substr($item, 0, 2));
                $high = $high || $byte >= 0x80;
                $bytes .= chr($byte) . substr($item, 2);
            } else {
                $bytes .= "%" . $item;
            }
        }
        return $high ? self::decodeUtf8($bytes) : $bytes;
    }

    /** bytes.decode("utf-8", "replace") as CPython does it: one U+FFFD per maximal subpart of ill-formed input. */
    private static function decodeUtf8(string $bytes): string
    {
        $out = "";
        $n = strlen($bytes);
        $i = 0;
        while ($i < $n) {
            $start = $i;
            $b = ord($bytes[$i]);
            $i++;
            if ($b < 0x80) {
                $out .= $bytes[$start];
                continue;
            }
            $lo = 0x80;
            $hi = 0xBF;
            if ($b >= 0xC2 && $b <= 0xDF) {
                $need = 1;
            } elseif ($b >= 0xE0 && $b <= 0xEF) {
                $need = 2;
                if ($b === 0xE0) {
                    $lo = 0xA0;
                } elseif ($b === 0xED) {
                    $hi = 0x9F;
                }
            } elseif ($b >= 0xF0 && $b <= 0xF4) {
                $need = 3;
                if ($b === 0xF0) {
                    $lo = 0x90;
                } elseif ($b === 0xF4) {
                    $hi = 0x8F;
                }
            } else {
                $out .= "\u{FFFD}";
                continue;
            }
            $got = 0;
            while ($got < $need && $i < $n) {
                $c = ord($bytes[$i]);
                if ($c < $lo || $c > $hi) {
                    break;
                }
                $lo = 0x80;
                $hi = 0xBF;
                $i++;
                $got++;
            }
            $out .= $got === $need ? substr($bytes, $start, $need + 1) : "\u{FFFD}";
        }
        return $out;
    }
}
