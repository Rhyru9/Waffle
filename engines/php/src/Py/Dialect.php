<?php
declare(strict_types=1);

namespace Waffle\Py;

/**
 * Translates a Python `re` pattern (str, no flags) into a PCRE pattern body for /u that matches the
 * same strings. The pack keeps the v3 pattern text unchanged; this is where the dialects are
 * reconciled, so the PHP engine agrees with the Python detector (deteksi_luas_v3.py).
 *
 *   \w \d \s \W \D \S   explicit ranges taken from Python (tools/gen_pydata.py). PCRE's own Unicode
 *                       tables differ by version and \s differs at U+001C..U+001F and U+180E.
 *   \b                   built from that \w (\B is refused)
 *   .                   [^\n]
 *   $                   end of input, or just before a final \n
 *
 * Everything else is copied verbatim, EXCEPT what PCRE accepts but reads differently from Python: those are refused,
 * so a v3 pattern that uses them fails at load ("pola ... tidak didukung") instead of matching something else:
 *   (?i) (?s) (?m) (?x) (?a) (?u) (?L) (?-i:..) ...   inline flags: other case folding (Unicode), other . and ^ $
 *   \Z                  Python: end of input. PCRE: end of input or before a final newline
 *   {,n}                 Python: {0,n}. PCRE2 before 10.43: the literal text "{,n}" (the answer depends on the PCRE version)
 *   \B, a literal ] first in a class (already refused)
 * Mirrors engines/js/src/py/dialect.js (which refuses the same constructs, so it does not depend on what the JS runtime
 * happens to reject: recent V8 accepts (?i:..) with other folding rules).
 * Proven by: engines/php/test/dialect.php (what is refused and what is not), tools/check_dialect.py (83 constructs against Python re:
 * none may be silently different), tools/check_pytables.py (match job), tools/check_rules.py (every rule of the pack against Python re).
 *
 * Size: PCRE2 is usually built with a 64 KB limit on a compiled pattern, and Python's \w is ~750
 * ranges (~5 KB compiled). Copying it into every \b and \w of a pattern with a dozen of them does not
 * fit, so a \w that is not repeated, and the \w inside \b, call one copy defined at the end of
 * the pattern: (?(DEFINE)(?<PYW>[...])) and (?&PYW). A repeated \w+ keeps its own inline class: a
 * repeated subroutine call costs stack on every iteration. Needs PCRE2 >= 10.23 (subroutine calls in
 * lookbehind); Inspector compiles every rule at load, so an older PCRE fails there, not at match time.
 */
final class Dialect
{
    private const MAX = 0x10FFFF;

    /** @var array<string,string>|null */
    private static ?array $inline = null;

    /** @param list<array{int,int}> $ranges */
    private static function body(array $ranges): string
    {
        $parts = [];
        foreach ($ranges as [$a, $b]) {
            $parts[] = $a === $b ? sprintf('\x{%x}', $a) : sprintf('\x{%x}-\x{%x}', $a, $b);
        }
        return implode("", $parts);
    }

    /**
     * Complement within the code points that can occur in UTF-8 text (surrogates cannot).
     *
     * @param list<array{int,int}> $ranges
     * @return list<array{int,int}>
     */
    private static function complement(array $ranges): array
    {
        $ranges[] = [0xD800, 0xDFFF];
        usort($ranges, static fn (array $x, array $y): int => $x[0] <=> $y[0]);
        $out = [];
        $next = 0;
        foreach ($ranges as [$a, $b]) {
            if ($a > $next) {
                $out[] = [$next, $a - 1];
            }
            $next = max($next, $b + 1);
        }
        if ($next <= self::MAX) {
            $out[] = [$next, self::MAX];
        }
        return $out;
    }

    /** @return array<string,string> */
    private static function inline(): array
    {
        if (self::$inline === null) {
            $r = Data::RANGES;
            self::$inline = [
                "w" => self::body($r["w"]), "W" => self::body(self::complement($r["w"])),
                "d" => self::body($r["d"]), "D" => self::body(self::complement($r["d"])),
                "s" => self::body($r["s"]), "S" => self::body(self::complement($r["s"])),
            ];
        }
        return self::$inline;
    }

    /** Length in bytes of Python's `\d*` (Unicode category Nd) at byte offset $from; for code outside a pattern (norm). */
    public static function digitRunLength(string $text, int $from): int
    {
        $ascii = strspn($text, "0123456789", $from);
        $next = $from + $ascii;
        if ($next >= strlen($text) || ord($text[$next]) < 0x80) {
            return $ascii;
        }
        $matched = preg_match('/\G[' . self::inline()["d"] . ']*/u', $text, $m, 0, $from);
        if ($matched !== 1) {
            throw new \RuntimeException("digit run: " . preg_last_error_msg());
        }
        return strlen($m[0]);
    }

    private static function isWordLiteral(string $ch): bool
    {
        return $ch !== "" && preg_match('/^[A-Za-z0-9_]$/', $ch) === 1;
    }

    private static function escapedAt(string $p, int $i): bool
    {
        $n = 0;
        for ($j = $i - 1; $j >= 0 && $p[$j] === "\\"; $j--) {
            $n++;
        }
        return $n % 2 === 1;
    }

    private static function closeOf(string $p, int $open): int
    {
        $depth = 0;
        $inClass = false;
        $length = strlen($p);
        for ($i = $open; $i < $length; $i++) {
            $c = $p[$i];
            if ($c === "\\") {
                $i++;
            } elseif ($inClass) {
                if ($c === "]") {
                    $inClass = false;
                }
            } elseif ($c === "[") {
                $inClass = true;
            } elseif ($c === "(") {
                $depth++;
            } elseif ($c === ")") {
                $depth--;
                if ($depth === 0) {
                    return $i;
                }
            }
        }
        return -1;
    }

    /** @return list<int> */
    private static function alternativeStarts(string $p, int $from, int $to): array
    {
        $starts = [$from];
        $depth = 0;
        $inClass = false;
        for ($i = $from; $i < $to; $i++) {
            $c = $p[$i];
            if ($c === "\\") {
                $i++;
            } elseif ($inClass) {
                $inClass = $c !== "]";
            } elseif ($c === "[") {
                $inClass = true;
            } elseif ($c === "(") {
                $depth++;
            } elseif ($c === ")") {
                $depth--;
            } elseif ($c === "|" && $depth === 0) {
                $starts[] = $i + 1;
            }
        }
        return $starts;
    }

    private static function noZeroQuantifier(string $ch): bool
    {
        return $ch !== "?" && $ch !== "*" && $ch !== "{";
    }

    private static function mandatoryWordStart(string $p, int $i, ?int $limit = null): bool
    {
        $limit ??= strlen($p);
        if ($i >= $limit) {
            return false;
        }
        $c = $p[$i];
        if (self::isWordLiteral($c)) {
            return self::noZeroQuantifier($p[$i + 1] ?? "");
        }
        if ($c === "\\" && (($p[$i + 1] ?? "") === "w" || ($p[$i + 1] ?? "") === "d")) {
            return self::noZeroQuantifier($p[$i + 2] ?? "");
        }
        if ($c === "(" && str_starts_with(substr($p, $i, 3), "(?:")) {
            $close = self::closeOf($p, $i);
            if ($close === -1 || !self::noZeroQuantifier($p[$close + 1] ?? "")) {
                return false;
            }
            foreach (self::alternativeStarts($p, $i + 3, $close) as $start) {
                if (!self::mandatoryWordStart($p, $start, $close)) {
                    return false;
                }
            }
            return true;
        }
        return false;
    }

    private static function mandatoryWordEnd(string $p, int $i): bool
    {
        if ($i < 1) {
            return false;
        }
        $c = $p[$i - 1];
        if (self::isWordLiteral($c) && !self::escapedAt($p, $i - 1)) {
            return true;
        }
        return ($c === "w" || $c === "d") && $i >= 2 && $p[$i - 2] === "\\" && !self::escapedAt($p, $i - 2);
    }

    /** Pattern body (no delimiters) for use with the /u modifier. */
    public static function toPcre(string $pattern, bool $compact = false): string
    {
        $in = self::inline();
        $word = "(?&PYW)";
        $boundary = "(?:(?<={$word})(?!{$word})|(?<!{$word})(?={$word}))";
        $afterNonWord = "(?<!{$word})";
        $beforeNonWord = "(?!{$word})";
        $usesWord = false;
        $out = "";
        $inClass = false;
        $length = strlen($pattern);
        for ($i = 0; $i < $length; $i++) {
            $c = $pattern[$i];
            if ($c === "\\") {
                if ($i + 1 >= $length) {
                    throw new \RuntimeException("pola berakhir dengan backslash");
                }
                $e = $pattern[$i + 1];
                if ($e === "Z") {
                    throw new \RuntimeException("\\Z tidak didukung (Python: akhir teks; PCRE: juga sebelum newline akhir)");
                }
                if ($inClass) {
                    $out .= str_contains("wWdDsS", $e) ? $in[$e] : "\\" . $e;
                } elseif ($e === "w") {
                    // $compact defines \w once (subroutine) even for \w+, so a pattern that also needs \b does not
                    // carry the ~12 KB class twice. The normal form is faster for repeated \w; the loader falls
                    // back to this one when a PCRE build rejects the larger compiled pattern (seen on Windows).
                    if (! $compact && (! self::noZeroQuantifier($pattern[$i + 2] ?? "") || ($pattern[$i + 2] ?? "") === "+")) {
                        $out .= "[" . $in["w"] . "]";
                    } else {
                        $out .= $word;
                        $usesWord = true;
                    }
                } elseif (str_contains("dsWDS", $e)) {
                    $out .= $e === strtolower($e) ? "[" . $in[$e] . "]" : "[^" . $in[strtolower($e)] . "]";
                } elseif ($e === "b") {
                    $usesWord = true;
                    if (self::mandatoryWordStart($pattern, $i + 2)) {
                        $out .= $afterNonWord;
                    } elseif (self::mandatoryWordEnd($pattern, $i)) {
                        $out .= $beforeNonWord;
                    } else {
                        $out .= $boundary;
                    }
                } elseif ($e === "B") {
                    // Python re <= 3.13 does not match \B on an empty string, 3.14 does. v3 has no \B.
                    // Refuse instead of guessing which Python the rules run on.
                    throw new \RuntimeException("\\B tidak didukung");
                } else {
                    $out .= "\\" . $e;
                }
                $i++;
            } elseif ($inClass) {
                if ($c === "]") {
                    $inClass = false;
                }
                $out .= $c;
            } elseif ($c === "[") {
                $inClass = true;
                $out .= $c;
                if (($pattern[$i + 1] ?? "") === "^") {
                    $out .= "^";
                    $i++;
                }
                if (($pattern[$i + 1] ?? "") === "]") {
                    throw new \RuntimeException("] pertama di dalam kelas tidak didukung");
                }
            } elseif ($c === "(" && preg_match('/\G\(\?[aiLmsux-]/', $pattern, $unused, 0, $i) === 1) {
                throw new \RuntimeException("flag di dalam pola ((?i), (?s), (?m), ...) tidak didukung");
            } elseif ($c === "{" && ($pattern[$i + 1] ?? "") === ",") {
                throw new \RuntimeException("{,n} tidak didukung (Python: {0,n}; PCRE2 sebelum 10.43: teks apa adanya)");
            } elseif ($c === ".") {
                $out .= "[^\\n]";
            } elseif ($c === "$") {
                $out .= '(?=\n?(?![\s\S]))';
            } else {
                $out .= $c;
            }
        }
        if ($inClass) {
            throw new \RuntimeException("kelas karakter tidak ditutup");
        }
        // The definition goes LAST so its named group never shifts the numbers of \1, \2 in the pattern.
        return $usesWord ? "(?:" . $out . ")(?(DEFINE)(?<PYW>[" . $in["w"] . "]))" : $out;
    }

    /**
     * Wraps a v3 (Python re) pattern in /.../u after translating it to PCRE, escaping only slashes that are
     * not already escaped.
     */
    public static function delimit(string $pattern, bool $compact = false): string
    {
        $pattern = self::toPcre($pattern, $compact);
        $out = "";
        $length = strlen($pattern);
        for ($i = 0; $i < $length; $i++) {
            $char = $pattern[$i];
            if ($char === "\\" && $i + 1 < $length) {
                $out .= $char . $pattern[++$i];
                continue;
            }
            $out .= $char === "/" ? "\\/" : $char;
        }
        return "/" . $out . "/u";
    }

    /** True if the pattern compiles exactly as the loader will compile it (normal or compact fallback). */
    public static function compiles(string $pattern): bool
    {
        try {
            foreach ([false, true] as $compact) {
                if (@preg_match(self::delimit($pattern, $compact), "") !== false) {
                    return true;
                }
            }

            return false;
        } catch (\RuntimeException) {
            return false; // a construct the translator refuses does not compile either
        }
    }

    /** Compiled /.../u for a v3 (Python re) pattern; throws if it does not compile. */
    public static function compile(string $pattern, string $what): string
    {
        $errors = [];
        foreach ([false, true] as $compact) {
            $rx = self::delimit($pattern, $compact);
            // preg_last_error_msg() only says "Internal error" when compilation fails; the PCRE compiler's own
            // message (e.g. "regular expression is too large at offset N") is in the warning. Catch it with a
            // handler of our own: it leaves error_get_last() and the host application's error handler untouched.
            $warning = '';
            set_error_handler(static function (int $level, string $message) use (&$warning): bool {
                $warning = $message;

                return true;
            });
            try {
                $ok = preg_match($rx, "") !== false;
            } finally {
                restore_error_handler();
            }
            if ($ok) {
                return $rx;
            }
            $errors[] = ($compact ? "compact" : "normal") . ": " . preg_last_error_msg()
                . ($warning !== '' ? " [" . preg_replace('/^preg_match\(\): /', '', $warning) . "]" : '');
        }

        throw new \RuntimeException("pola gagal dikompilasi: {$what} (" . implode("; ", $errors) . ")");
    }
}
