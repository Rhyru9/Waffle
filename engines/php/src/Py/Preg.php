<?php
declare(strict_types=1);

namespace Waffle\Py;

/**
 * preg_* returns null/false on PCRE errors (backtrack limit, JIT stack, bad UTF-8). That is never "no match".
 *
 * One error is not a property of the text but of the JIT: PREG_JIT_STACKLIMIT_ERROR. PHP gives PCRE's JIT a stack of at most
 * 192 KB, and a rule that repeats a group (`(?:-\w+\s+)*`, `(?:%\d*\$?[snxp]){3,}`) over a value of ~64-100 KB of repeated pieces
 * runs out of it, although Python and V8 answer the same text without trouble (found by tools/check_perf.py --large). For that
 * one error the match is repeated once by PCRE's interpreter, which keeps its state on the heap. The answer is the same
 * (JIT is an implementation detail of the same matcher), so nothing that worked before changes; a text that worked only
 * thanks to this fallback is still bounded by pcre.backtrack_limit, and when that is exceeded too the error is thrown as before.
 *
 * What it costs: the answer is the same, the price is not. Before the fallback a text that exhausted the JIT stack was refused in
 * milliseconds; now it is matched, and the rules that are quadratic in v3 itself (cmdi.ps_enc, sqli.union, traversal.rfi_script_url)
 * take as long as Python does (cmdi.ps_enc: 4 s at 64 KB, 15 s at 128 KB, 60 s at 256 KB; above ~512 KB pcre.recursion_limit ends
 * it quickly again). The limits are deliberately NOT raised for the retry: they are not CPU limits, and raising them turned a 26 ms
 * refusal of a 512 KB text into more than 200 seconds (measured). A deployment must cap the size of a value before it gets here
 * (docs/COVERAGE.md, part 5: <= 8 KB keeps the worst case under ~0.4 s); on texts of that size the fallback never runs.
 * The interpreter needs its own compiled entry: PHP caches a compiled pattern together with the choice of JIT it was compiled
 * under, so the retry compiles a copy of the pattern that differs only by an empty comment.
 *
 * Proven by: engines/php/test/pcre.php (bad UTF-8 and the backtrack limit must throw, also through Score; the JIT stack fallback),
 * engines/php/test/raw.php (stray bytes, 100,000 identical characters), engines/php/test/linear.php, tools/check_perf.py --large.
 */
final class Preg
{
    public static function req(?string $result, string $what): string
    {
        if ($result === null) {
            throw new \RuntimeException("preg gagal ({$what}): " . preg_last_error_msg());
        }
        return $result;
    }

    public static function matches(string $rx, string $text, string $what): bool
    {
        $result = preg_match($rx, $text);
        if ($result === false && preg_last_error() === PREG_JIT_STACKLIMIT_ERROR) {
            $result = self::withoutJit($rx, $text);
        }
        if ($result === false) {
            throw new \RuntimeException("preg gagal ({$what}): " . preg_last_error_msg());
        }
        return $result === 1;
    }

    /** One match by the interpreter. false (with preg_last_error() set) when it fails too or when pcre.jit cannot be changed. */
    private static function withoutJit(string $rx, string $text): int|false
    {
        $before = ini_get("pcre.jit");
        if ($before === false || @ini_set("pcre.jit", "0") === false) {
            return false;
        }
        try {
            return preg_match(substr($rx, 0, 1) . "(?#interpreter)" . substr($rx, 1), $text);
        } finally {
            @ini_set("pcre.jit", $before);
        }
    }
}
