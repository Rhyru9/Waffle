<?php

namespace Waffle\Laravel\Console;

use Illuminate\Console\Command;
use Waffle\Laravel\Engine;

final class CacheCommand extends Command
{
    protected $signature = 'waffle:cache {--clear}';

    protected $description = 'Verifikasi dan kompilasi paket aturan ke cache (jalankan saat deploy)';

    public function handle(Engine $engine): int
    {
        if ($this->option('clear')) {
            $engine->clear();
            $this->info('Cache paket aturan dihapus.');

            return self::SUCCESS;
        }
        $start = microtime(true);
        $pack = $engine->compile();
        $rules = array_sum(array_map(fn ($c) => count($c['rules']), $pack['classes']));
        $this->info(sprintf('Paket %s: %d kelas, %d aturan, terverifikasi dan dikompilasi dalam %.0f ms.',
            $pack['version'], count($pack['classes']), $rules, (microtime(true) - $start) * 1000));
        if ($engine->cachedPath() === null) {
            $this->error('GAGAL menulis cache: '.$engine->compiledPath().' dan storage/framework tidak bisa ditulis. '
                .'Tanpa cache setiap request mengompilasi ulang paket (±160 ms).');

            return self::FAILURE;
        }
        $this->line('Cache: '.$engine->cachedPath());

        return self::SUCCESS;
    }
}
