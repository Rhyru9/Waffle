<?php
declare(strict_types=1);

require dirname(__DIR__) . "/src/Inspector.php";

use Waffle\Inspector;

$root = dirname(__DIR__, 3);
$engine = Inspector::load($root);
$fixture = json_decode((string) file_get_contents($root . "/fixtures/inspect.json"), true, 16, JSON_THROW_ON_ERROR);
$failed = 0;
foreach ($fixture["cases"] as $case) {
    $got = $engine->inspect($case["param"], $case["value"]);
    $class = $got["class"] ?? null;
    if ($class !== $case["expect"]) {
        fwrite(STDERR, "{$case["name"]}: dapat {$class}, harap {$case["expect"]}\n");
        $failed++;
    }
}
if ($failed > 0) {
    exit(1);
}
echo "php fixture ok\n";
