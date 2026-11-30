<?php
declare(strict_types=1);

// Hostile repetitions must not make the engine slower than linear. Same shapes as engines/js/test/engine-linear.test.js.
// The bound is generous (a slow CI runner is not a reason to fail); what it catches is a quadratic step in norm,
// the views or the lookup resolver, which would take many seconds at this size.
require dirname(__DIR__) . "/src/Inspector.php";

use Wafer\Inspector;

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
