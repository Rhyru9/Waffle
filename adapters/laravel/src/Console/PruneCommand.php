<?php

namespace Wafer\Laravel\Console;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

final class PruneCommand extends Command
{
    protected $signature = 'wafer:prune {--days= : bawaan wafer.storage.retention_days}';

    protected $description = 'Hapus event lama dan ban yang sudah kedaluwarsa';

    public function handle(): int
    {
        $days = (int) ($this->option('days') ?? config('wafer.storage.retention_days', 30));
        $cutoff = now()->subDays(max(1, $days));
        $db = DB::connection(config('wafer.storage.connection'));
        $events = $db->table('wafer_events')->where('created_at', '<', $cutoff)->delete();
        $bans = $db->table('wafer_bans')
            ->where(fn ($q) => $q->whereNotNull('lifted_at')->orWhere('expires_at', '<', now()))
            ->where('updated_at', '<', $cutoff)
            ->delete();
        $this->info("{$events} event dan {$bans} ban lama dihapus (lebih tua dari {$days} hari).");

        return self::SUCCESS;
    }
}
