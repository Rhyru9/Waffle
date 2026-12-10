<?php
declare(strict_types=1);

namespace Waffle\V3;

use Waffle\Py\Dialect;
use Waffle\Py\Lower;
use Waffle\Py\Preg;
use Waffle\Py\UrlQuote;
use Waffle\Py\Utf8;

/**
 * contoh.norm(), split into two layers:
 *   core (norm):    1. \xNN -> chr(NN)   2. up to 3 rounds of unquote_plus
 *                   3. slash-star-bang-digits BODY star-slash -> " BODY " (content preserved; re.S; \d is Unicode)
 *                   4. runs of [ \t\r\f\v] -> " "   5. str.lower()
 *   sql  (normSql): core + plain slash-star ... star-slash -> " " (re.S). ONLY rules that target a language
 *                   where slash-star is a real comment (SQL, C-like code) may use it. The shared `n` view must
 *                   never delete attacker-controlled text: a payload hidden in a comment is invisible to every
 *                   rule that reads a comment-stripped view, while the sink behind the app may still run it.
 *   sql2 (normSqlMoved): null unless the text has a line comment ("--" or "#" closed by a newline); otherwise the
 *                   sql text with those comments moved to the end (moveLineComments). A rule of view s matches if it
 *                   matches s OR this text (Views, Score): additive, so no rule loses a match and ^/$ keep their
 *                   meaning. "#" is not a comment in OGNL, Ruby or PostgreSQL (XOR), "--" is decrement in PHP.
 * Mirrors engines/js/src/v3/norm.js.
 * Proven by: tools/check_pytables.py (norm/norm_sql jobs vs tools/engine_norm.py) and
 * engines/php/test/regression.php (the answers recorded from the JS engine).
 */
final class Norm
{
    public static function norm(string $value): string
    {
        return self::finish(self::stripVersionComments(self::decode($value)));
    }

    /** SQL/C-like normalisation: core + plain comment strip. Identical to the old single norm(). */
    public static function normSql(string $value): string
    {
        return self::sqlViews($value)["s"];
    }

    /** The second SQL text (see the header), or null when the value has no line comment closed by a newline. */
    public static function normSqlMoved(string $value): ?string
    {
        return self::sqlViews($value)["s2"];
    }

    /** @return array{s:string,s2:?string} both SQL texts from one decode (Views builds them together) */
    public static function sqlViews(string $value): array
    {
        $value = self::stripVersionComments(self::decode($value));
        $base = Preg::req(preg_replace("/\/\*.*?\*\//s", " ", $value), "norm:comment");
        $moved = self::moveLineComments($base);
        return ["s" => self::finish($base), "s2" => $moved === null ? null : self::finish($moved)];
    }

    /**
     * The second shell text of view x: null, or $n with the characters a POSIX shell drops when it builds a word.
     * Input is n (decoded, lower-cased); every class is ASCII, so the bytes here, the UTF-16 units in JS and the
     * code points in Python give the same text. Steps and order: see normShell() in engines/js/src/v3/norm.js and
     * norm_shell() in tools/engine_norm.py. A rule of view x matches if it matches n OR this text (Views, Score).
     */
    public static function normShell(string $n): ?string
    {
        if (preg_match('/[\'"\\\\${`]/', $n) !== 1) {
            return null;
        }
        $s = Preg::req(preg_replace_callback(
            '/\$\'((?:[^\'\\\\]|\\\\[\s\S])*)\'/',
            static fn (array $m): string => Preg::req(preg_replace_callback(
                '/\\\\(?:([0-7]{1,3})|x([0-9a-f]{1,2}))/',
                static function (array $e): string {
                    $c = ($e[1] ?? '') !== '' ? (int) octdec($e[1]) : (int) hexdec($e[2]);
                    return $c < 128 ? chr($c) : $e[0];
                },
                $m[1]
            ), "shell:ansi-body"),
            $n
        ), "shell:ansi");
        $s = Preg::req(preg_replace('/\$\{[a-z_][a-z0-9_]*:0:0\}/', '', $s), "shell:slice");
        $s = Preg::req(preg_replace('/\$\{ifs(?:[%#]{1,2}[^}]{0,10})?\}|\$ifs(?![a-z0-9_])/', ' ', $s), "shell:ifs");
        $s = Preg::req(preg_replace('/\$[@*1-9]|\$\{[@*]\}|\$\(\s*\)|(?<!\\\\)``/', '', $s), "shell:positional");
        $s = Preg::req(preg_replace('/(?<!\\\\)(?:\'\'|"")/', '', $s), "shell:empty-quotes");
        $s = Preg::req(preg_replace('/(?<=[a-z0-9_])[\'"](?=[a-z0-9_])/', '', $s), "shell:inner-quote");
        $s = Preg::req(preg_replace('/\\\\(?=[a-z0-9\/])/', '', $s), "shell:backslash");
        $s = Preg::req(preg_replace_callback(
            '/\{([a-z][a-z0-9_\/.\-]*),([^{}]*)\}/',
            static fn (array $m): string => $m[1] . ($m[2] !== '' ? ' ' . str_replace(',', ' ', $m[2]) : ''),
            $s
        ), "shell:brace");
        return $s === $n ? null : $s;
    }

    private static function decode(string $value): string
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
        return $value;
    }

    private static function finish(string $value): string
    {
        return Lower::lower(Preg::req(preg_replace("/[ \t\r\f\v]+/", " ", $value), "norm:space"));
    }

    /**
     * null when $s has no line comment closed by a newline; otherwise $s with each line comment ("--" or "#" up to and
     * including the next "\n") replaced by " ", followed by the comment texts (without the opener: s keeps "--" and "#" for
     * the rules that look for them), each after "\n".
     * A comment without a closing newline stays. Linear (each opener position is remembered). Cuts only at the ASCII
     * bytes "-", "#", "\n", so byte offsets are safe in UTF-8. Mirrors moveLineComments() in engines/js/src/v3/norm.js
     * and move_line_comments() in tools/engine_norm.py.
     */
    public static function moveLineComments(string $s): ?string
    {
        $out = "";
        $moved = [];
        $i = 0;
        $dash = strpos($s, "--");
        $hash = strpos($s, "#");
        for (;;) {
            if ($dash !== false && $dash < $i) {
                $dash = strpos($s, "--", $i);
            }
            if ($hash !== false && $hash < $i) {
                $hash = strpos($s, "#", $i);
            }
            $open = $dash === false ? $hash : ($hash === false ? $dash : min($dash, $hash));
            if ($open === false) {
                break;
            }
            $body = $open + ($open === $dash ? 2 : 1);
            $end = strpos($s, "\n", $body);
            if ($end === false) {
                break;
            }
            $out .= substr($s, $i, $open - $i) . " ";
            $moved[] = substr($s, $body, $end - $body);
            $i = $end + 1;
        }
        $out .= substr($s, $i);
        return $moved === [] ? null : $out . "\n" . implode("\n", $moved);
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
