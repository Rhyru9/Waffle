<?php
declare(strict_types=1);

namespace Waffle\V3;

use Waffle\Py\Dialect;
use Waffle\Py\Lower;
use Waffle\Py\Preg;
use Waffle\Py\UrlQuote;
use Waffle\Py\Utf8;

/**
 * contoh.norm() (the normaliser v3 imports as `base.norm`):
 *   1. \xNN (nginx escape) -> chr(NN)
 *   2. up to 3 rounds of urllib.parse.unquote_plus  (Py\UrlQuote)
 *   3. slash-star-bang digits BODY star-slash -> " BODY " (re.S; \d is Unicode)   4. comments -> " " (re.S)
 *   5. runs of [ \t\r\f\v] -> " "                                           6. str.lower()  (Py\Lower)
 * Mirrors engines/js/src/v3/norm.js.
 * Proven by: tools/check_pytables.py (norm job vs tools/engine_norm.py, the Python reference norm) and
 * engines/php/test/regression.php (the answers recorded from the JS engine).
 */
final class Norm
{
    public static function norm(string $value): string
    {
        $value = Utf8::scrub($value);
        $value = Preg::req(
            preg_replace_callback("/\\\\x([0-9a-fA-F]{2})/", static fn ($m) => Utf8::latin1Char((int) hexdec($m[1])), $value),
            "norm:hex"
        );
        for ($i = 0; $i < 3; $i++) {
            $next = UrlQuote::unquotePlus($value);
            if ($next === $value) {
                break;
            }
            $value = $next;
        }
        $value = self::stripVersionComments($value);
        $value = Preg::req(preg_replace("/\/\*.*?\*\//s", " ", $value), "norm:comment");
        return Lower::lower(Preg::req(preg_replace("/[ \t\r\f\v]+/", " ", $value), "norm:space"));
    }

    /**
     * The Python version-comment strip of v3 (a slash-star-bang comment: digits, body, star-slash),
     * i.e. re.sub with \d = Unicode Nd and re.S, written linear: the regex form rescans to the end
     * of the input for every unterminated opener.
     */
    private static function stripVersionComments(string $s): string
    {
        $out = "";
        $i = 0;
        while (($open = strpos($s, "/*!", $i)) !== false) {
            $body = $open + 3 + Dialect::digitRunLength($s, $open + 3);
            $close = strpos($s, "*/", $body);
            if ($close === false) {
                break;
            }
            $out .= substr($s, $i, $open - $i) . " " . substr($s, $body, $close - $body) . " ";
            $i = $close + 2;
        }
        return $out . substr($s, $i);
    }
}
