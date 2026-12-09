<?php
declare(strict_types=1);

// The compact translation defines \w once and calls it from \b and \w+. It is the fallback for PCRE builds
// (notably Windows) that reject the larger normal form. Every rule must compile in this form too.
require __DIR__.'/../src/Inspector.php';

use Waffle\Py\Dialect;

$root = dirname(__DIR__, 3);
$pack = json_decode(file_get_contents($root.'/pack.json'), true, 16, JSON_THROW_ON_ERROR);
$failures = 0;
$rules = 0;

foreach ($pack['classes'] as $class) {
    $data = json_decode(file_get_contents($root.'/'.$class['file']), true, 16, JSON_THROW_ON_ERROR);
    foreach ($data['rules'] as $rule) {
        $rules++;
        foreach (['pattern' => $rule['pattern'], 'key' => $rule['key'] ?? null] as $kind => $pattern) {
            if ($pattern === null) {
                continue;
            }
            try {
                $compact = Dialect::delimit($pattern, true);
            } catch (RuntimeException $e) {
                fwrite(STDERR, "compact ditolak: {$rule['id']} ({$kind}): {$e->getMessage()}".PHP_EOL);
                $failures++;
                continue;
            }
            error_clear_last();
            if (@preg_match($compact, '') === false) {
                $warning = error_get_last()['message'] ?? '';
                fwrite(STDERR, "compact gagal: {$rule['id']} ({$kind}): ".preg_last_error_msg()
                    .($warning !== '' ? " [{$warning}]" : '').PHP_EOL);
                $failures++;
            }
        }
    }
}

if ($failures > 0) {
    exit(1);
}

echo "compact compile ok ({$rules} rules)".PHP_EOL;
