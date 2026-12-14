<?php

namespace Waffle\Laravel\Console;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Waffle\Laravel\Engine;
use Waffle\Laravel\Support\BanList;
use Waffle\Laravel\Support\IpRanges;
use Waffle\Laravel\Support\Settings;

final class DoctorCommand extends Command
{
    protected $signature = 'waffle:doctor';

    protected $description = 'Periksa PHP/PCRE, kompilasi semua aturan, dan sumber IP klien (untuk laporan dukungan)';

    public function handle(Engine $engine, Settings $settings): int
    {
        $this->line('PHP: '.PHP_VERSION.' ('.(PHP_INT_SIZE === 8 ? '64-bit' : '32-bit').')');
        $this->line('PCRE: '.PCRE_VERSION);
        $this->line('pcre.jit: '.var_export(ini_get('pcre.jit'), true));
        $this->line('pcre.backtrack_limit: '.ini_get('pcre.backtrack_limit'));
        $this->line('pcre.recursion_limit: '.ini_get('pcre.recursion_limit'));
        $this->line('mbstring: '.(extension_loaded('mbstring') ? 'yes' : 'no'));
        $this->line('rules: '.$engine->rulesPath());
        $this->line('cache: '.$engine->compiledPath());
        $this->clientIp($settings);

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

    /**
     * Sumber IP klien. Header penerusan dari proxy tepercaya hanya aman bila proxy itu MENULIS X-Forwarded-For: proxy
     * yang tidak menulisnya (mis. nginx yang hanya mengirim X-Real-IP) meneruskan X-Forwarded-For dan Forwarded kiriman
     * klien apa adanya, sehingga penyerang memilih IP sendiri. Konfigurasi proxy tidak terlihat dari sini, jadi buktinya
     * dicari di event 7 hari terakhir: event dari proxy tepercaya tanpa header penerusan (ip_source remote_addr) atau
     * yang IP-nya diambil dari Forwarded (artinya X-Forwarded-For tidak ada).
     */
    private function clientIp(Settings $settings): void
    {
        $entries = array_values(array_filter(array_map('trim', (array) $settings->get('client_ip.trusted_proxies', [])), 'strlen'));
        if ($entries === []) {
            $this->line('ip klien: REMOTE_ADDR (tidak ada proxy tepercaya; header penerusan diabaikan)');

            return;
        }
        $headers = (array) $settings->get('client_ip.headers', ['cf-connecting-ip', 'true-client-ip', 'x-forwarded-for', 'forwarded']);
        $this->line('ip klien: header '.implode(', ', $headers).' dipercaya dari '.implode(', ', $entries));
        $invalid = array_filter($entries, fn ($e) => ! isset(IpRanges::PRESETS[strtolower($e)]) && BanList::canonical($e) === null);
        if ($invalid !== []) {
            $this->warn('  bukan IP, CIDR, atau preset (diabaikan): '.implode(', ', $invalid));
        }
        $this->line('  proxy tersebut harus menulis X-Forwarded-For (nginx: proxy_set_header X-Forwarded-For $proxy_add_x_forwarded_for).');

        try {
            $rows = DB::connection(config('waffle.storage.connection'))->table('waffle_events')
                ->where('created_at', '>=', now()->subDays(7))
                ->whereIn('ip_source', ['remote_addr', 'forwarded'])
                ->whereNotNull('remote_ip')
                ->selectRaw('remote_ip, ip_source, count(*) as n')
                ->groupBy('remote_ip', 'ip_source')
                ->get();
        } catch (\Throwable $e) {
            $this->line('  event tidak terbaca, bukti konfigurasi proxy tidak diperiksa: '.$e->getMessage());

            return;
        }
        $trusted = IpRanges::expand($entries);
        $count = ['remote_addr' => 0, 'forwarded' => 0];
        $proxies = [];
        foreach ($rows as $row) {
            if (IpRanges::contains((string) $row->remote_ip, $trusted)) {
                $count[$row->ip_source] += (int) $row->n;
                $proxies[$row->remote_ip] = true;
            }
        }
        if ($count['remote_addr'] > 0) {
            $this->warn(sprintf('  %d event (7 hari) datang dari proxy tepercaya tanpa X-Forwarded-For (%s): semua pengunjung tercatat '
                .'sebagai IP proxy (ban mengenai semua orang), dan X-Forwarded-For/Forwarded kiriman klien diteruskan apa adanya '
                .'(penyerang memilih IP: lolos ban, mem-ban IP lain, atau memakai IP di except.ips). Abaikan bila event itu '
                .'dari pengujian lokal tanpa proxy (browser di mesin yang sama).',
                $count['remote_addr'], implode(', ', array_keys($proxies))));
        }
        if ($count['forwarded'] > 0) {
            $this->warn(sprintf('  %d event (7 hari) memakai IP dari header Forwarded karena X-Forwarded-For tidak ada: kecuali proxy Anda '
                .'memang menulis Forwarded, nilai itu dikirim klien dan bisa dipalsukan.', $count['forwarded']));
        }
        if ($count['remote_addr'] === 0 && $count['forwarded'] === 0) {
            $this->line('  event 7 hari terakhir: tidak ada tanda proxy yang tidak menulis X-Forwarded-For.');
        }
    }
}
