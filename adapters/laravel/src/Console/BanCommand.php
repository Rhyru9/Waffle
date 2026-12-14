<?php

namespace Waffle\Laravel\Console;

use Illuminate\Console\Command;
use Waffle\Laravel\Support\BanList;
use Waffle\Laravel\Support\IpRanges;
use Waffle\Laravel\Support\Settings;

final class BanCommand extends Command
{
    protected $signature = 'waffle:ban {ip : IP atau CIDR, mis. 198.51.100.0/24} {--minutes= : durasi; kosong = permanen} {--reason=manual}';

    protected $description = 'Ban sebuah IP secara manual';

    /** Batas durasi sama dengan form ban di panel (PanelController::ban): 1 menit sampai 10 tahun. */
    private const MAX_MINUTES = 5256000;

    public function handle(BanList $bans, Settings $settings): int
    {
        $ip = BanList::canonical((string) $this->argument('ip'));
        if ($ip === null) {
            $this->error('Bukan IP atau CIDR yang sah: '.$this->argument('ip'));

            return self::FAILURE;
        }
        $minutes = $this->option('minutes');
        $minutes = $minutes === '' ? null : $minutes; // --minutes= kosong = permanen, sama dengan tanpa opsi
        if ($minutes !== null && (! ctype_digit((string) $minutes) || (int) $minutes < 1 || (int) $minutes > self::MAX_MINUTES)) {
            // Dulu "abc" atau "0" diam-diam menjadi ban 1 menit, sementara pesannya menulis "selama abc menit".
            $this->error('--minutes harus bilangan bulat 1-'.self::MAX_MINUTES.' (kosongkan untuk ban permanen): '.$minutes);

            return self::FAILURE;
        }
        // except.ips efektif: config ditimpa pengaturan panel, seperti yang dipakai Firewall.
        $except = IpRanges::expand((array) $settings->get('except.ips', []));
        if (! str_contains($ip, '/') && IpRanges::contains($ip, $except)) {
            $this->warn("{$ip} ada di except.ips: ban dicatat, tetapi firewall tidak memeriksa IP ini.");
        }
        $seconds = $minutes === null ? null : (int) $minutes * 60;
        $id = $bans->ban($ip, (string) $this->option('reason'), 'manual', $seconds);
        $this->info("{$ip} di-ban (#{$id}) ".($seconds === null ? 'permanen' : "selama {$minutes} menit").'.');

        return self::SUCCESS;
    }
}
