<?php
declare(strict_types=1);

// Waffle\V3\Unwrap against deteksi_luas_v3._unwrap: the recorded vectors, and the round count.
// One round opens one layer of "${a:b-@}" nesting and v3 stops after four rounds, so a loop of three rounds leaves a
// depth-4 value half open and a loop of five opens a depth-5 value that v3 leaves closed. (The vector
// "${${${${${lower:a}}}}}" stops changing after round 1 and says nothing about the count.)
require dirname(__DIR__) . "/src/Inspector.php";

use Waffle\V3\Unwrap;

function nest(string $layer, int $depth, string $core): string
{
    $s = $core;
    for ($i = 0; $i < $depth; $i++) {
        $s = str_replace("@", $s, $layer);
    }
    return $s;
}

// Expected values come from deteksi_luas_v3._unwrap on the real v3 file.
$vectors = [
    ['${lower:J}ndi', "Jndi"], ['${${lower:J}ndi:x}', '${Jndi:x}'], ['${${::-j}ndi:ldap://x/a}', '${jndi:ldap://x/a}'],
    ['${upper:a}${lower:B}', "aB"], ['${${${::-j}${::-n}di:x}}', '${${jndi:x}}'], ['${a:b-c}', "c"], ['${a:b-}', '${a:b-}'],
    ["plain", "plain"], ['${lower:ab}', '${lower:ab}'], ['${${${${${lower:a}}}}}', '${${${${a}}}}'], ['${x:y-é}', "é"], ['${lower:😀}', "😀"],
    ['${a:b-x}', "x"], ['${a:b-${a:b-${a:b-${a:b-x}}}}', "x"], ['${a:b-${a:b-${a:b-${a:b-${a:b-x}}}}}', '${a:b-x}'],
    ['${a:b-${a:b-${a:b-${a:b-${a:b-${a:b-x}}}}}}', '${a:b-${a:b-x}}'],
    ['${a:b-${a:b-${a:b-${lower:x}}}}', "x"], ['${a:b-${a:b-${a:b-${a:b-${a:b-${lower:x}}}}}}', '${a:b-x}'],
    ['${::-${::-${::-${::-j}}}}', "j"], ['${::-${::-${::-${::-${::-j}}}}}', '${::-j}'],
];
$failed = 0;
$check = static function (string $name, string $got, string $want) use (&$failed): void {
    if ($got !== $want) {
        fwrite(STDERR, "{$name}: got " . json_encode($got) . ", expected " . json_encode($want) . "\n");
        $failed++;
    }
};

foreach ($vectors as [$input, $want]) {
    $check("v3 vector " . json_encode($input), Unwrap::unwrap($input), $want);
}
foreach (['${a:b-@}', '${::-@}', '${x:y-@}'] as $layer) {
    for ($depth = 1; $depth <= 9; $depth++) {
        $want = $depth <= 4 ? "j" : nest($layer, $depth - 4, "j");
        $check("{$layer} depth {$depth}", Unwrap::unwrap(nest($layer, $depth, "j")), $want);
    }
}
for ($depth = 1; $depth <= 8; $depth++) {
    $want = $depth <= 4 ? "x" : nest('${a:b-@}', $depth - 4, "x");
    $check("lower inside default, depth {$depth}", Unwrap::unwrap(nest('${a:b-@}', $depth, '${lower:x}')), $want);
}
if ($failed > 0) {
    exit(1);
}
echo "php unwrap tests ok\n";
