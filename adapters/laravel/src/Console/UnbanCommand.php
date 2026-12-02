<?php

namespace Wafer\Laravel\Console;

use Illuminate\Console\Command;
use Wafer\Laravel\Support\BanList;
use Wafer\Laravel\State\StateStore;
use Wafer\Laravel\Support\IpRanges;

final class UnbanCommand extends Command
{
    protected $signature = 'wafer:unban {ip : IP, jaringan IPv6 /64, atau CIDR}';

    protected $description = 'Cabut ban sebuah IP dan nolkan reputasinya';

    public function handle(BanList $bans, StateStore $state): int
    {
        $ip = (string) $this->argument('ip');
        $n = $bans->lift($ip);
        if (($norm = IpRanges::normalize($ip)) !== null) {
            $subject = IpRanges::subject($norm, (int) config('wafer.client_ip.ipv6_prefix', 64));
            $n += $subject !== $norm ? $bans->lift($subject) : 0;
            $state->reputationReset($subject);
        }
        $this->info($n > 0 ? "{$n} ban untuk {$ip} dicabut." : "{$ip} tidak sedang di-ban (reputasi tetap dinolkan).");

        return self::SUCCESS;
    }
}
