<?php
declare(strict_types=1);

// Inputs that cannot be written in the JSON fixture: raw bytes that are not valid UTF-8.
// Before the fix, any such byte made every preg_match return false, which the engine treated as
// "no match", so an attacker could blind the PHP engine by appending one stray byte.
require dirname(__DIR__) . "/src/Inspector.php";

use Waffle\Inspector;

$engine = Inspector::load(dirname(__DIR__, 3));
$cases = [
    ["lone continuation byte", "q", "\x80<script>alert(1)</script>", "xss"],
    ["0xff before the payload", "q", "\xff<script>alert(1)</script>", "xss"],
    ["0xff after the payload", "q", "<script>alert(1)</script>\xff", "xss"],
    ["truncated 2-byte sequence", "q", "1 union select 2\xc3", "sqli"],
    ["overlong sequence", "q", "\xc0\xaf<script>alert(1)</script>", "xss"],
    ["encoded surrogate", "q", "\xed\xa0\x80<script>alert(1)</script>", "xss"],
    ["invalid bytes in the key", "\xffnext", "//x", null],
    ["invalid bytes around a gated key", "\xff next \xff", "//x", null],
    ["benign invalid bytes", "q", "caf\xe9", null],
    ["latin-1 escape text", "q", "\\x80<script>alert(1)</script>", "xss"],
    ["kelvin sign lowercases like JS", "q", "1 and benchmar\u{212a}(1000000,md5(1))", "sqli"],
    ["nbsp trimmed from the key", "\u{a0}next\u{a0}", "//x", "redirect"],
    ["file separator trimmed from the key", "\x1cnext", "//x", "redirect"],
    ["bom is not trimmed from the key", "\u{feff}next", "//x", null],
];
$failed = 0;
foreach ($cases as [$name, $param, $value, $expect]) {
    try {
        $got = $engine->inspect($param, $value)["class"] ?? null;
    } catch (Throwable $error) {
        $got = get_class($error) . ": " . $error->getMessage();
    }
    if ($got !== $expect) {
        fwrite(STDERR, "{$name}: got " . var_export($got, true) . ", expected " . var_export($expect, true) . "\n");
        $failed++;
    }
}

// Large values must neither throw nor silently turn into "no match". fuzz.overflow used to be
// (.)\1{255,}: PCRE's JIT ran out of stack at ~65,000 identical characters, preg_match returned
// false, and the engine read that as "no match" (JS says fuzz for the same value).
$big = [
    ["300 identical characters", str_repeat("A", 300), "fuzz"],
    ["100,000 identical characters", str_repeat("A", 100_000), "fuzz"],
    ["1,000,000 identical characters", str_repeat("A", 1_000_000), "fuzz"],
    ["1 MB padding before a payload", str_repeat("a", 1_000_000) . " union select 2", "sqli"],
];
foreach ($big as [$name, $value, $expect]) {
    try {
        $got = $engine->inspect("q", $value)["class"] ?? null;
    } catch (Throwable $error) {
        $got = get_class($error) . ": " . $error->getMessage();
    }
    if ($got !== $expect) {
        fwrite(STDERR, "{$name}: got " . var_export($got, true) . ", expected {$expect}\n");
        $failed++;
    }
}
if ($failed > 0) {
    exit(1);
}
echo "php raw-byte tests ok\n";
