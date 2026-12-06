<?php

namespace Waffle\Laravel\Console;

use Illuminate\Console\Command;
use Waffle\Laravel\Engine;
use Waffle\Laravel\State\StateStore;
use Waffle\Laravel\Support\BanList;
use Waffle\Laravel\Support\Settings;

final class StatusCommand extends Command
{
    protected $signature = 'waffle:status';

    protected $description = 'Tampilkan mode, ambang, dan jumlah ban aktif';

    public function handle(Engine $engine, Settings $settings, BanList $bans, StateStore $state): int
    {
        $s = $settings->all();
        $this->table(['Pengaturan', 'Nilai'], [
            ['mode', $s['mode']],
            ['paket aturan', $engine->version()],
            ['detect_threshold', $s['detect_threshold'] ?? $engine->threshold().' (paket)'],
            ['block_threshold', $s['block_threshold']],
            ['reputasi', ($s['reputation']['enabled'] ?? true) ? "ban di {$s['reputation']['ban_threshold']} poin, half-life {$s['reputation']['half_life']} s" : 'mati'],
            ['ban aktif', $bans->activeQuery()->count()],
            ['state', $state->driver()],
            ['proxy tepercaya', implode(', ', $s['client_ip']['trusted_proxies'] ?? []) ?: '(tidak ada: REMOTE_ADDR)'],
            ['rate limit', ($s['rate_limit']['enabled'] ?? false) ? "{$s['rate_limit']['max']} / {$s['rate_limit']['per']} s" : 'mati'],
        ]);

        return self::SUCCESS;
    }
}
