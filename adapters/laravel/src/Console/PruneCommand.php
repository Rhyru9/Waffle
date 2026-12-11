<?php

namespace Waffle\Laravel\Console;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Waffle\Laravel\State\CacheState;
use Waffle\Laravel\State\FailSafeState;
use Waffle\Laravel\State\StateStore;

final class PruneCommand extends Command
{
    protected $signature = 'waffle:prune {--days= : bawaan waffle.storage.retention_days}';

    protected $description = 'Hapus event lama, ban yang sudah kedaluwarsa, dan state kedaluwarsa di cache database';

    public function handle(): int
    {
        $days = (int) ($this->option('days') ?? config('waffle.storage.retention_days', 30));
        $cutoff = now()->subDays(max(1, $days));
        $db = DB::connection(config('waffle.storage.connection'));
        $events = $db->table('waffle_events')->where('created_at', '<', $cutoff)->delete();
        $bans = $db->table('waffle_bans')
            ->where(fn ($q) => $q->whereNotNull('lifted_at')->orWhere('expires_at', '<', now()))
            ->where('updated_at', '<', $cutoff)
            ->delete();
        $this->info("{$events} event dan {$bans} ban lama dihapus (lebih tua dari {$days} hari).");
        $state = app(StateStore::class);
        $state = $state instanceof FailSafeState ? $state->inner() : $state;
        if ($state instanceof CacheState) {
            $this->info($state->purgeExpired().' kunci state kedaluwarsa dihapus dari cache database.');
        }

        return self::SUCCESS;
    }
}
