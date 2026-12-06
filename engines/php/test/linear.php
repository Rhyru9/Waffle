<?php
declare(strict_types=1);

// Hostile repetitions must not make the engine slower than linear. Same shapes as engines/js/test/engine-linear.test.js.
// The bound is generous (a slow CI runner is not a reason to fail); what it catches is a quadratic step in norm,
// the views or the lookup resolver, which would take many seconds at this size.
require dirname(__DIR__) . "/src/Inspector.php";

use Waffle\Inspector;

// With pcre.jit=0 the interpreter is much slower than JIT. The CI job that checks correctness without JIT
// skips this wall-clock bound; the normal PHP job still runs it with JIT on.
if (getenv('WAFFLE_SKIP_TIMING') === '1') {
    echo "php linear-time tests skipped (WAFFLE_SKIP_TIMING=1)\n";
    exit(0);
}

$engine = Inspector::load(dirname(__DIR__, 3));
$n = 40000;
$shapes = [
    "/* repeated" => str_repeat("/*", $n),
    "/*! repeated" => str_repeat("/*!", $n),
    "/*!12345 repeated" => str_repeat("/*!12345", $n),
    "a/*b repeated, never closed" => str_repeat("a/*b ", $n),
    "*/ repeated" => str_repeat("*/", $n),
    "% repeated" => str_repeat("%", $n),
    "%41 repeated" => str_repeat("%41", $n),
    "&# repeated" => str_repeat("&#", $n),
    "\${ repeated" => str_repeat("\${", $n),
    "\${lower: repeated" => str_repeat("\${lower:", $n),
    "newlines" => str_repeat("\n", $n),
    "spaces then a payload" => str_repeat(" ", $n) . "union select 1",
    // Bentuk yang dulu kuadratik pada aturan (banyak titik awal, tiap titik memindai sisa teks). PCRE JIT menjalankan pola
    // lama sqli.union dan rfi cukup cepat di ±130 KB, jadi keduanya dipakai pada ukuran penuh (±280-520 KB; pola linear
    // ±150 ms, pola lama puluhan detik).
    "union select repeated (sqli.union)" => str_repeat("union select ", $n) . "'\u{e9}",
    "-powershell repeated (cmdi.ps_enc)" => str_repeat("-powershell ", intdiv($n, 4)) . "?\u{e9}",
    "http:// repeated (traversal.rfi_script_url)" => str_repeat("http://", $n) . ".\u{e9}",
];
$failed = 0;
foreach ($shapes as $name => $value) {
    $started = microtime(true);
    try {
        $engine->inspect("q", $value);
    } catch (Throwable $error) {
        fwrite(STDERR, "{$name}: " . get_class($error) . ": " . $error->getMessage() . "\n");
        $failed++;
        continue;
    }
    $ms = (microtime(true) - $started) * 1000;
    if ($ms > 1500) {
        fwrite(STDERR, sprintf("%s: %.0f ms for %d repetitions\n", $name, $ms, $n));
        $failed++;
    }
}
if ($failed > 0) {
    exit(1);
}
echo "php linear-time tests ok\n";
