<?php
declare(strict_types=1);

namespace Waffle\V3;

use Waffle\Py\Lower;
use Waffle\Py\Preg;
use Waffle\Py\Html;
use Waffle\Py\Strip;
use Waffle\Py\Utf8;

/**
 * The views of deteksi_luas_v3.score_classes(), built exactly as v3 builds them, plus one scoped addition:
 *   r  raw value, str.lower()            n  norm(value)               h  html.unescape(n)
 *   j  _unwrap(n) when n has "${"        k  norm(parameter name)      g  n, but only when the (stripped)
 *                                                                        name matches REDIRECT_KEY
 *   s  normSql(value)  SQL/C-like normalisation (core + plain comment strip). Only rules that target a
 *                      language where a slash-star comment is real (sqli, codei) may use it. Every other
 *                      class reads n/h/j, which never delete attacker-controlled text (see Norm.php).
 * Two v3 behaviours are reproduced on purpose (see README "Sama dengan v3"):
 *   - classify_kv(param, value) is classify(param . "\x1f" . value) and score_classes splits that string at the
 *     FIRST "\x1f", so a parameter name containing "\x1f" moves the key/value boundary;
 *   - classify(value) without a parameter ($param === null) splits the VALUE at its first "\x1f" if it has one;
 *     without one there is no key at all: view k and g are null and their rules are skipped.
 *   s2 normSqlMoved(value) or null: s with line comments moved to the end; a rule of view s also matches when it
 *      matches s2 (Score). Built only when the value has a line comment.
 *   x  n, for rules that target a POSIX shell (cmdi). x2 = normShell(n) or null: n without the quotes, backslashes,
 *      empty expansions and brace lists a shell drops (Norm). A rule of view x also matches when it matches x2 (Score).
 * k = norm(key) is NOT stripped; only the redirect gate uses strip(k).
 * Mirrors engines/js/src/v3/views.js.
 * Proven by: engines/php/test/regression.php (class, score, family AND the list of rules that fired, for every class).
 *
 * @phpstan-type Views array{r:string,n:string,h:string,j:string,k:?string,g:?string,s:string,s2:?string,x:string,x2:?string}
 */
final class Views
{
    public const SEP = "\x1f";

    /** @return array{r:string,n:string,h:string,j:string,k:?string,g:?string,s:string,s2:?string,x:string,x2:?string} */
    public static function build(?string $param, string $value, string $redirectRx): array
    {
        $value = Utf8::scrub($value);
        $key = null;
        if ($param === null) {
            $cut = strpos($value, self::SEP);
            if ($cut !== false) {
                $key = substr($value, 0, $cut);
                $value = substr($value, $cut + 1);
            }
        } else {
            $joined = Utf8::scrub($param) . self::SEP . $value;
            $cut = (int) strpos($joined, self::SEP);
            $key = substr($joined, 0, $cut);
            $value = substr($joined, $cut + 1);
        }
        $k = $key === null ? null : Norm::norm($key);
        $n = Norm::norm($value);
        $sql = Norm::sqlViews($value);
        return [
            "r" => Lower::lower($value),
            "n" => $n,
            "h" => Html::unescape($n),
            "j" => str_contains($n, '${') ? Unwrap::unwrap($n) : $n,
            "k" => $k,
            "g" => $k !== null && Preg::matches($redirectRx, Strip::strip($k), "redirectKey") ? $n : null,
            "s" => $sql["s"],
            "s2" => $sql["s2"],
            "x" => $n,
            "x2" => Norm::normShell($n),
        ];
    }
}
