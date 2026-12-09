<?php

namespace Waffle\Laravel\Console;

use Illuminate\Console\Command;
use Waffle\Laravel\Engine;

final class DoctorCommand extends Command
{
    protected $signature = 'waffle:doctor';

    protected $description = 'Periksa PHP/PCRE dan kompilasi semua aturan (untuk laporan dukungan)';

    public function handle(Engine $engine): int
    {
        $this->line('PHP: '.PHP_VERSION.' ('.(PHP_INT_SIZE === 8 ? '64-bit' : '32-bit').')');
        $this->line('PCRE: '.PCRE_VERSION);
        $this->line('pcre.jit: '.var_export(ini_get('pcre.jit'), true));
        $this->line('pcre.backtrack_limit: '.ini_get('pcre.backtrack_limit'));
        $this->line('pcre.recursion_limit: '.ini_get('pcre.recursion_limit'));
        $this->line('mbstring: '.(extension_loaded('mbstring') ? 'yes' : 'no'));
        $this->line('rules: '.$engine->rulesPath());
        $this->line('cache: '.$engine->compiledPath());

        try {
            $start = microtime(true);
            $pack = $engine->compile();
            $rules = array_sum(array_map(static fn (array $class): int => count($class['rules']), $pack['classes']));
            $this->info(sprintf('OK: %s, %d kelas, %d aturan, %.0f ms',
                $pack['version'], count($pack['classes']), $rules, (microtime(true) - $start) * 1000));
            if ($engine->cachedPath() === null) {
                $this->warn('cache tertulis: TIDAK (folder tidak bisa ditulis; setiap request mengompilasi ulang, ±160 ms)');
            } else {
                $this->line('cache tertulis: '.$engine->cachedPath());
            }
        } catch (\Throwable $e) {
            $this->error('GAGAL: '.$e->getMessage());
            $this->line('Saran: pakai PHP 64-bit terbaru; bila error berasal dari JIT, coba pcre.jit=0.');

            return self::FAILURE;
        }

        return self::SUCCESS;
    }
}
