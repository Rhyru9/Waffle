<?php

namespace Waffle\Laravel\Console;

use Illuminate\Console\Command;
use Symfony\Component\HttpFoundation\IpUtils;
use Waffle\Laravel\Support\BanList;
use Waffle\Laravel\Support\IpRanges;

final class BanCommand extends Command
{
    protected $signature = 'waffle:ban {ip : IP atau CIDR, mis. 198.51.100.0/24} {--minutes= : durasi; kosong = permanen} {--reason=manual}';

    protected $description = 'Ban sebuah IP secara manual';

    public function handle(BanList $bans): int
    {
        $ip = BanList::canonical((string) $this->argument('ip'));
        if ($ip === null) {
            $this->error('Bukan IP atau CIDR yang sah: '.$this->argument('ip'));

            return self::FAILURE;
        }
        if (! str_contains($ip, '/') && IpUtils::checkIp($ip, IpRanges::expand((array) config('waffle.except.ips', [])))) {
            $this->warn("{$ip} ada di except.ips: ban dicatat, tetapi firewall tidak memeriksa IP ini.");
        }
        $minutes = $this->option('minutes');
        $seconds = $minutes === null ? null : max(1, (int) $minutes) * 60;
        $id = $bans->ban($ip, (string) $this->option('reason'), 'manual', $seconds);
        $this->info("{$ip} di-ban (#{$id}) ".($seconds === null ? 'permanen' : "selama {$minutes} menit").'.');

        return self::SUCCESS;
    }
}
