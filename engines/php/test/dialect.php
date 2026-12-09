<?php
declare(strict_types=1);

// Waffle\Py\Dialect must refuse what PCRE accepts but reads differently from Python's `re`, and must keep accepting
// the rest. Same REFUSED list as engines/js/test/pydialect.test.js. tools/check_dialect.py is the broader net: 83 constructs
// compared with Python on ~12,000 strings each; a construct either gives the same answers or is refused.
require dirname(__DIR__) . "/src/Inspector.php";

use Waffle\Py\Dialect;

$refused = [
    "inline flag i" => "(?i)ab", "inline flag s" => "(?s)a.b", "inline flag m" => "(?m)^b\$", "inline flag x" => "(?x) a b",
    "inline flag a" => "(?a)\\w", "inline flag u" => "(?u)\\w", "inline flag L" => "(?L)a", "two inline flags" => "(?is)a.B",
    "scoped flag" => "(?i:a)b", "scoped flag off" => "x(?-i:a)b", "flag group after text" => "ab(?i)",
    "\\Z" => "ab\\Z", "\\Z in a class" => "[\\Z]", "{,n}" => "a{,3}b", "{,}" => "a{,}b", "{,n} after a group" => "(?:ab){,2}",
    "\\B" => "a\\Bb", "literal ] first in a class" => "[]a]b",
];
$accepted = [
    "(?:ab)+", "(?=a)a", "(?!a)\\w", "(?<=a)b", "(?<!a)b", "(?P<n>a)(?P=n)", "(?>a+)b", "(?#c)ab",
    "a{2}", "a{2,}", "a{2,3}?", "\\{,3\\}", "[{,]", "a\\{,b", "a|b", "ab\$", "\\Aab",
];
$failed = 0;
foreach ($refused as $name => $pattern) {
    foreach (["toPcre" => static fn () => Dialect::toPcre($pattern), "compile" => static fn () => Dialect::compile($pattern, "test"), "compiles" => static fn () => Dialect::compiles($pattern)] as $how => $run) {
        try {
            $result = $run();
        } catch (\RuntimeException) {
            if ($how === "compiles") {
                fwrite(STDERR, "{$name}: compiles() threw instead of returning false\n");
                $failed++;
            }
            continue;
        }
        // compiles() answers with a bool and must say false; the others must throw
        if (!($how === "compiles" && $result === false)) {
            fwrite(STDERR, "{$name}: {$how}(" . json_encode($pattern) . ") accepted a construct that reads differently in Python\n");
            $failed++;
        }
    }
}
foreach ($accepted as $pattern) {
    try {
        Dialect::compile($pattern, "test");
    } catch (\Throwable $error) {
        fwrite(STDERR, "accepted pattern " . json_encode($pattern) . " was refused: {$error->getMessage()}\n");
        $failed++;
    }
}
// A pattern PCRE cannot compile must name the compiler's reason, not only preg_last_error_msg()'s "Internal error":
// that was all a Windows CI log showed when a rule outgrew the bundled PCRE2 there.
try {
    Dialect::compile("a{2,1}", "test.order");
    fwrite(STDERR, "compile() accepted a{2,1}\n");
    $failed++;
} catch (\RuntimeException $error) {
    if (!str_contains($error->getMessage(), "Compilation failed") || !str_contains($error->getMessage(), "test.order")) {
        fwrite(STDERR, "compile() error does not carry the PCRE reason: {$error->getMessage()}\n");
        $failed++;
    }
}
if ($failed > 0) {
    exit(1);
}
echo "php dialect refusal tests ok\n";
