<?php
declare(strict_types=1);

// A PCRE error (bad UTF-8, backtrack limit) is never "no match". Waffle\Py\Preg turns it into a RuntimeException,
// and Score uses Preg::matches for every rule. A version of Preg::matches that returns false on error
// would look exactly like "this rule did not fire": an attacker could blind a rule with input that makes PCRE give up.
require dirname(__DIR__) . "/src/Inspector.php";

use Waffle\Inspector;
use Waffle\Py\Preg;

$failed = 0;
$expectThrow = static function (string $name, callable $run) use (&$failed): void {
    try {
        $run();
    } catch (\RuntimeException $error) {
        if (!str_contains($error->getMessage(), "preg gagal")) {
            fwrite(STDERR, "{$name}: RuntimeException without the 'preg gagal' message: {$error->getMessage()}\n");
            $failed++;
        }
        return;
    } catch (\Throwable $error) {
        fwrite(STDERR, "{$name}: threw " . get_class($error) . " instead of RuntimeException\n");
        $failed++;
        return;
    }
    fwrite(STDERR, "{$name}: no exception (the PCRE error was swallowed)\n");
    $failed++;
};
$expectSame = static function (string $name, mixed $got, mixed $want) use (&$failed): void {
    if ($got !== $want) {
        fwrite(STDERR, "{$name}: got " . var_export($got, true) . ", expected " . var_export($want, true) . "\n");
        $failed++;
    }
};

// 1. Preg directly: bad UTF-8 under /u makes preg_match return false.
$expectThrow("matches: bad UTF-8", static fn () => Preg::matches("/a/u", "\xff", "unit"));
$expectThrow("req: null result", static fn () => Preg::req(null, "unit"));
$expectSame("matches: hit", Preg::matches("/a/u", "xax", "unit"), true);
$expectSame("matches: miss is false, not an error", Preg::matches("/a/u", "xyz", "unit"), false);
$expectSame("req: passes a string through", Preg::req("", "unit"), "");

// 2. PHP gives PCRE's JIT a stack of at most 192 KB. Two real rules run out of it on a value of ~64-100 KB made of repeated pieces,
// where Python and V8 answer without trouble (tools/check_perf.py --large found it). Preg::matches repeats such a match once by
// the interpreter, so the answer is the one Python gives, and it puts pcre.jit back. Expected values: Python re.search on the same text.
// (This runs before pcre.jit is turned off below: PHP caches a compiled pattern together with the JIT choice it was compiled under.)
$byId = [];
foreach (\Waffle\Pack\Loader::load(dirname(__DIR__, 3))["classes"] as $class) {
    foreach ($class["rules"] as $rule) {
        $byId[$rule["id"]] = $rule;
    }
}
$jitCases = [
    ["fuzz.fmtstr", str_repeat('%7x%$n%s', 12500), true],
    ["cmdi.ps_enc", substr(str_repeat("powershell\x1c-w", 8000), 0, 100000), false], // 104,000 characters cut to 100,000: Python says False
];
$exercised = 0;
$jitAtStart = ini_get("pcre.jit"); // "1" on most hosts, "0" where JIT is off (hardened or without JIT): the fallback must leave whatever the host had
foreach ($jitCases as [$id, $text, $want]) {
    $rule = $byId[$id] ?? null;
    if ($rule === null) {
        fwrite(STDERR, "{$id}: the engine does not expose its rules to this test\n");
        $failed++;
        continue;
    }
    $raw = preg_match($rule["rx"], $text);
    if ($raw === false && preg_last_error() === PREG_JIT_STACKLIMIT_ERROR) {
        $exercised++;
    }
    $expectSame("{$id}: " . strlen($text) . " characters (JIT stack on this PHP: " . ($raw === false ? "exhausted" : "enough") . ")", Preg::matches($rule["rx"], $text, $id), $want);
    $expectSame("{$id}: pcre.jit is back after the fallback", ini_get("pcre.jit"), $jitAtStart);
}
if ($exercised === 0) {
    echo "note: this PHP/PCRE did not run out of JIT stack on the two texts (pcre.jit={$jitAtStart}), so the fallback was not exercised here\n";
}

// 3. Backtrack limit. JIT does not use pcre.backtrack_limit, so turn it off before PCRE compiles anything.
// The engine loads first, under the normal limit: loading validates the pack with preg_match, and a pack that
// cannot be validated is refused (which is right, but it is not what this test is about).
ini_set("pcre.jit", "0");
$engine = Inspector::load(dirname(__DIR__, 3));
ini_set("pcre.backtrack_limit", "1000");
$trap = "/^(a+)+\$/";
$bait = str_repeat("a", 40) . "!";
$expectThrow("matches: backtrack limit", static fn () => Preg::matches($trap, $bait, "unit"));
$expectThrow("req: backtrack limit in preg_replace", static fn () => Preg::req(preg_replace($trap, "", $bait), "unit"));

// 4. Through Score, which calls Preg::matches for every rule. A pack with one rule that cannot finish within the limit:
// scoreClasses() and inspect() must throw, not report "the rule did not fire". (Norm runs first and must get through
// at this limit, so the failure comes from the rule match and from nowhere else.)
$pack = [
    "threshold" => 1,
    "redirectRx" => "/^(?:next)\\z/u",
    "classes" => [["id" => "trap", "rules" => [["id" => "trap.nested", "rx" => $trap, "view" => "n", "weight" => 3, "family" => "f"]]]],
];
$expectSame("sanity: the trap rule matches a value that does not backtrack", \Waffle\V3\Score::inspect($pack, "q", "aaaa")["class"] ?? null, "trap");
$expectThrow("Score::scoreClasses: rule hits the backtrack limit", static fn () => \Waffle\V3\Score::scoreClasses($pack, "q", $bait));
$expectThrow("Score::inspect: rule hits the backtrack limit", static fn () => \Waffle\V3\Score::inspect($pack, "q", $bait));
$expectThrow("Score::classify: rule hits the backtrack limit", static fn () => \Waffle\V3\Score::classify($pack, $bait));

// 5. The gate on the redirect key goes through Preg::matches too.
$expectThrow("Views::build: redirectKey regex hits the backtrack limit", static fn () => \Waffle\V3\Views::build($bait, "x", $trap));

// 6. With the limit back to normal the real engine answers again (the error left no state behind).
ini_set("pcre.backtrack_limit", "1000000");
$expectSame("inspect after the limit is restored", $engine->inspect("q", "1 union select null,2,3 from users")["class"] ?? null, "sqli");

if ($failed > 0) {
    exit(1);
}
echo "php pcre-error tests ok\n";
