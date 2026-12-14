<?php

namespace Waffle\Laravel\Http\Controllers;

use Illuminate\Database\ConnectionInterface;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Waffle\Laravel\Engine;
use Waffle\Laravel\Support\BanList;
use Waffle\Laravel\State\StateStore;
use Waffle\Laravel\Support\IpRanges;
use Waffle\Laravel\Support\PanelLang;
use Waffle\Laravel\Support\PanelTime;
use Waffle\Laravel\Support\Settings;
use Waffle\Laravel\Support\Stats;

final class PanelController extends Controller
{
    public function __construct(private Settings $settings, private BanList $bans)
    {
    }

    /** Rentang yang dapat dipilih di panel: kunci query => [jam, label]. Penghitung per jam disimpan 8 hari (Stats). */
    private const RANGES = ['24h' => 24, '7d' => 168];

    public function dashboard(Request $request, Stats $stats, Engine $engine): View
    {
        $range = array_key_exists((string) $request->query('range'), self::RANGES) ? (string) $request->query('range') : '24h';
        $hours = self::RANGES[$range];
        $since = now()->subHours($hours);
        // 24 jam: periode sebelumnya (24 jam sebelumnya) ikut diambil untuk perbandingan; 7 hari: tidak ada data 14 hari.
        $withPrev = $hours * 2 <= 192;
        $series = $stats->hourly($withPrev ? $hours * 2 : $hours);
        $hourly = array_slice($series, -$hours);
        $prev = $withPrev ? array_slice($series, 0, $hours) : null;
        $sum = fn (?array $rows, string $k) => $rows === null ? null : array_sum(array_column($rows, $k));
        // Periode berjalan = jam-jam penuh + jam ini yang baru berjalan sebagian. Pembanding dibuat sama panjang:
        // jam penuh sebelumnya + bagian setara dari jam sebelum itu (dianggap merata). Tanpa ini delta selalu bias turun
        // di awal tiap jam (hingga -4% pada rentang 24 jam).
        $frac = (time() % 3600) / 3600;
        $prevSum = fn (string $k) => (int) round(array_sum(array_column(array_slice($prev, 1), $k)) + $frac * $prev[0][$k]);
        $events = $this->db()->table('waffle_events')->where('created_at', '>=', $since);
        $prevEvents = $this->db()->table('waffle_events')->where('created_at', '>=', now()->subHours($hours * 2))->where('created_at', '<', $since);

        return view('waffle::panel.dashboard', [
            'mode' => $this->settings->get('mode'),
            'version' => $engine->version(),
            'range' => $range,
            'ranges' => array_map(fn ($h) => $this->span($h * 3600), self::RANGES),
            'hourly' => $hourly,
            'totals' => [
                'requests' => $sum($hourly, 'requests'),
                'flagged' => $sum($hourly, 'flagged'),
                'blocked' => $sum($hourly, 'blocked'),
                'bans' => $this->bans->activeQuery()->count(),
            ],
            'previous' => $withPrev ? [
                'requests' => $prevSum('requests'),
                'flagged' => $prevSum('flagged'),
                'blocked' => $prevSum('blocked'),
                'would' => (clone $prevEvents)->whereIn('would', ['block', 'ban'])->count(),
            ] : null,
            'classes' => (clone $events)->whereNotNull('class')
                ->select('class', DB::raw('count(*) as n'))->groupBy('class')->orderByDesc('n')->limit(8)->get(),
            // Total event berkelas (bukan hanya 8 teratas), agar persentase donut dan sisa "lainnya" benar.
            'classTotal' => (clone $events)->whereNotNull('class')->count(),
            'ips' => $ips = (clone $events)
                ->select('ip', DB::raw('count(*) as n'), DB::raw('max(score) as top'), DB::raw('max(created_at) as last'))
                ->groupBy('ip')->orderByDesc('n')->limit(6)->get(),
            'recent' => (clone $events)->orderByDesc('id')->limit(8)->get(),
            // Status ban seperti di firewall: termasuk ban CIDR dan jaringan IPv6 /64, bukan hanya alamat yang sama persis.
            'banned' => $ips->mapWithKeys(fn ($row) => [$row->ip => $this->bans->active($row->ip, $this->subject($row->ip)) !== null]),
            'wouldBlock' => (clone $events)->whereIn('would', ['block', 'ban'])->count(),
            // Contoh untuk kartu status: yang akan diblokir (shadow) atau yang sudah diblokir (enforce).
            'examples' => (clone $events)->whereIn($this->settings->get('mode') === 'enforce' ? 'action' : 'would', ['block', 'ban'])
                ->orderByDesc('score')->orderByDesc('id')->limit(5)->get(),
        ]);
    }

    /** Logo panel disajikan dari paket, tanpa langkah vendor:publish. */
    public function logo(): BinaryFileResponse
    {
        return $this->image('logo.png');
    }

    /** Varian terang untuk mode gelap (prefers-color-scheme: dark). */
    public function logoLight(): BinaryFileResponse
    {
        return $this->image('logo-light.png');
    }

    /** Ikon tab panel. */
    public function favicon(): BinaryFileResponse
    {
        return $this->image('favicon.png');
    }

    private function image(string $file): BinaryFileResponse
    {
        return response()->file(dirname(__DIR__, 5).'/assets/'.$file, [
            'Content-Type' => 'image/png',
            'Cache-Control' => 'public, max-age=86400',
        ]);
    }

    /** Rentang waktu filter event: kunci => [detik atau null, label]. */
    private const EVENT_RANGES = ['1h' => 3600, '24h' => 86400, '7d' => 604800, 'all' => null];

    public function events(Request $request): View
    {
        $filters = $request->only(['q', 'ip', 'class', 'action', 'would', 'range']);
        $filters = array_map(fn ($v) => is_string($v) ? trim($v) : '', $filters);
        if (($filters['range'] ?? '') !== '' && ! array_key_exists($filters['range'], self::EVENT_RANGES)) {
            unset($filters['range']);
        }
        $range = ($filters['range'] ?? '') !== '' ? $filters['range'] : 'all';
        $seconds = self::EVENT_RANGES[$range];

        // Filter dasar (tanpa tindakan): dipakai untuk jumlah per tindakan di tombol segmen.
        $base = $this->db()->table('waffle_events');
        if ($seconds !== null) {
            $base->where('created_at', '>=', now()->subSeconds($seconds));
        }
        foreach (['ip', 'class'] as $f) {
            if (($filters[$f] ?? '') !== '') {
                $base->where($f, $filters[$f]);
            }
        }
        $q = $filters['q'] ?? '';
        if ($q !== '') {
            $like = '%'.$q.'%'; // % dan _ dari pengguna sengaja tidak di-escape: hanya melebarkan pencarian
            $text = fn ($w) => $w->where('path', 'like', $like)->orWhere('ip', 'like', $like)->orWhere('user_agent', 'like', $like);
            if (preg_match('/^#(\d{1,18})$/', $q, $m) === 1) {
                $base->where('id', (int) $m[1]);
            } elseif (preg_match('/^\d{1,18}$/', $q) === 1) {
                // Angka polos bisa ID event atau bagian path (mis. 404, 8080): cocokkan keduanya.
                $base->where(fn ($w) => $w->where('id', (int) $q)->orWhere($text));
            } elseif (($ip = IpRanges::normalize($q)) !== null) {
                $base->where('ip', $ip); // bentuk kanonik: 2001:DB8::1F dan 2001:db8:0::1f sama
            } else {
                $base->where($text);
            }
        }
        $counts = [
            'all' => (clone $base)->count(),
            'would' => (clone $base)->whereIn('would', ['block', 'ban'])->count(),
            'block' => (clone $base)->whereIn('action', ['block', 'ban'])->count(),
            'flag' => (clone $base)->where('action', 'flag')->count(),
        ];
        $list = clone $base;
        if (($filters['action'] ?? '') !== '') {
            $list->where('action', $filters['action']);
        }
        if (($filters['would'] ?? '') !== '') {
            $list->where('would', $filters['would']);
        }

        // Linimasa untuk filter aktif: per jam (<= 24 jam) atau per hari, dari waktu event (maks. 20.000 baris).
        // Kolom ditulis dalam app.timezone; dibaca eksplisit dalam zona itu, lalu batas jam/hari diselaraskan ke zona panel.
        $storage = new \DateTimeZone(PanelTime::storage());
        $epoch = fn ($t): int => (new \DateTimeImmutable((string) $t, $storage))->getTimestamp();
        $from = $seconds !== null ? time() - $seconds : null;
        $times = (clone $list)->orderByDesc('id')->limit(20000)->pluck('created_at');
        if ($from === null) {
            $oldest = $times->min();
            $from = $oldest !== null ? $epoch($oldest) : time() - 7 * 86400;
            $from = max($from, time() - 60 * 86400);
        }
        $span = time() - $from;
        $bucket = $span <= 3600 ? 300 : ($span <= 2 * 86400 ? 3600 : 86400);
        $offset = PanelTime::offset();
        $start = intdiv($from + $offset, $bucket) * $bucket - $offset;
        $nBuckets = max(1, min(120, intdiv(time() - $start, $bucket) + 1));
        $timeline = array_fill(0, $nBuckets, 0);
        foreach ($times as $t) {
            $i = intdiv($epoch($t) - $start, $bucket);
            if ($i >= 0 && $i < $nBuckets) {
                $timeline[$i]++;
            }
        }

        return view('waffle::panel.events', [
            'events' => $list->orderByDesc('id')->paginate(50)->withQueryString(),
            'filters' => array_filter($filters, fn ($v) => $v !== ''),
            'counts' => $counts,
            'range' => $range,
            'ranges' => array_map(fn ($s) => $s === null ? PanelLang::t('events.all_time') : $this->span($s), self::EVENT_RANGES),
            'timeline' => ['start' => $start, 'bucket' => $bucket, 'values' => $timeline],
            'classes' => $this->db()->table('waffle_events')->whereNotNull('class')
                ->distinct()->orderBy('class')->pluck('class'),
        ]);
    }

    public function event(int $id, StateStore $state): View
    {
        $event = $this->db()->table('waffle_events')->find($id) ?? abort(404);
        $decoded = json_decode($event->findings, true);
        // findings ditulis Waffle sebagai array; data lama/rusak tidak boleh membuat halaman 500.
        $findings = is_array($decoded) ? array_values(array_filter($decoded, 'is_array')) : [];

        return view('waffle::panel.event', [
            'event' => $event,
            'findings' => $findings,
            'subject' => $subject = $this->subject($event->ip),
            'ban' => $this->bans->active($event->ip, $subject),
            'reputation' => $state->reputation($subject, (int) $this->settings->get('reputation.half_life', 600)),
        ]);
    }

    public function bans(): View
    {
        return view('waffle::panel.bans', [
            'active' => $this->bans->activeQuery()->orderByDesc('id')->get(),
            'history' => $this->db()->table('waffle_bans')
                ->where(fn ($q) => $q->whereNotNull('lifted_at')->orWhere('expires_at', '<=', now()))
                ->orderByDesc('id')->limit(50)->get(),
        ]);
    }

    public function ban(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'ip' => ['required', 'string', 'max:64', function ($attr, $value, $fail) {
                if (BanList::canonical((string) $value) === null) {
                    $fail(PanelLang::t('bans.invalid_ip'));
                }
            }],
            'minutes' => ['nullable', 'integer', 'min:1', 'max:5256000'],
            'reason' => ['nullable', 'string', 'max:200'],
        ]);
        $seconds = isset($data['minutes']) ? (int) $data['minutes'] * 60 : null;
        $this->bans->ban($data['ip'], ($data['reason'] ?? null) ?: PanelLang::t('bans.reason_panel'), 'manual', $seconds);

        return back()->with('waffle.status', PanelLang::t('bans.flash_banned', ['ip' => $data['ip']]));
    }

    public function unban(Request $request, StateStore $state): RedirectResponse
    {
        $ip = (string) $request->validate(['ip' => ['required', 'string', 'max:64']])['ip'];
        $this->bans->lift($ip);
        if (IpRanges::normalize($ip) !== null) {
            $subject = $this->subject($ip);
            $this->bans->lift($subject);
            $state->reputationReset($subject);
        }

        return back()->with('waffle.status', PanelLang::t('bans.flash_lifted', ['ip' => $ip]));
    }

    public function settings(Engine $engine): View
    {
        $wouldBlock = $this->db()->table('waffle_events')
            ->where('created_at', '>=', now()->subDay())
            ->whereIn('would', ['block', 'ban'])->count();

        $s = $this->settings->all();
        // Jangan pernah mengirim kredensial panel ke view, meskipun view tidak mencetaknya.
        // Guard tipe: config yang salah bentuk tidak boleh membuat halaman Pengaturan fatal.
        if (is_array($s['panel'] ?? null)) {
            unset($s['panel']['auth']);
        }

        return view('waffle::panel.settings', [
            's' => $s,
            'overrides' => $this->settings->overrides(),
            'packThreshold' => $engine->threshold(),
            // Pratinjau dampak enforce dari 24 jam terakhir; hanya ditampilkan bila ada.
            'wouldBlock' => $wouldBlock > 0 ? $wouldBlock : null,
        ]);
    }

    public function saveSettings(Request $request): RedirectResponse
    {
        $values = [];
        foreach (Settings::EDITABLE as $key => $spec) {
            $field = str_replace('.', '__', $key);
            if ($spec['type'] === 'bool') {
                $value = $request->boolean($field);
            } elseif ($request->has($field)) {
                $value = $request->input($field);
            } else {
                continue;
            }
            if ($key === 'detect_threshold' && ($value === null || $value === '')) {
                $value = null; // kosong = ambang paket aturan
            }
            if ($spec['type'] === 'list' && ($value === null || $value === '')) {
                // Textarea kosong (ConvertEmptyStringsToNull menjadikannya null) berarti daftar kosong, bukan "kembali ke
                // config": dulu mengosongkan except.ips atau trusted_proxies diam-diam mengembalikan nilai config/.env.
                $value = [];
            }
            $values[$key] = $value;
        }
        // Divalidasi semua lalu disimpan atomik; nilai yang sama dengan config/.env tidak dibekukan sebagai timpaan.
        $errors = $this->settings->setMany($values);
        if ($errors !== []) {
            $fields = [];
            foreach (array_keys($errors) as $key) {
                $fields[str_replace('.', '__', $key)] = $this->settingError($key);
            }

            return back()->withErrors($fields)->withInput();
        }

        return back()->with('waffle.status', PanelLang::t('set.flash_saved'));
    }

    public function resetSettings(): RedirectResponse
    {
        foreach (array_keys(Settings::EDITABLE) as $key) {
            $this->settings->reset($key);
        }

        return back()->with('waffle.status', PanelLang::t('set.flash_reset'));
    }

    /** Simpan pilihan bahasa panel di cookie (1 tahun, hanya untuk path panel); "auto" menghapusnya. */
    public function locale(Request $request): RedirectResponse
    {
        $locale = PanelLang::pick((string) $request->input('locale'));
        $path = '/'.trim((string) config('waffle.panel.path', 'waf'), '/');
        $cookie = $locale === null
            ? cookie()->forget(PanelLang::COOKIE, $path)
            : cookie(PanelLang::COOKIE, $locale, 525600, $path, null, $request->isSecure(), true, false, 'lax');

        return back()->withCookie($cookie);
    }

    /** "24 jam", "7 days", "1 час" dari jumlah detik. */
    private function span(int $seconds): string
    {
        [$key, $n] = $seconds % 86400 === 0 ? ['day', $seconds / 86400] : ($seconds % 3600 === 0 ? ['hour', $seconds / 3600] : ['min', $seconds / 60]);
        // 24 jam lebih alami daripada 1 hari untuk rentang dasbor.
        if ($key === 'day' && $n === 1) {
            [$key, $n] = ['hour', 24];
        }
        $locale = PanelLang::locale();

        return trans_choice('waffle::panel.unit.'.$key, (int) $n, ['n' => PanelLang::num($n, 0, $locale)], $locale);
    }

    /** Pesan galat pengaturan dalam bahasa panel, dengan label field dan batas dari Settings::EDITABLE. */
    private function settingError(string $key): string
    {
        $labels = [
            'mode' => 'set.mode', 'detect_threshold' => 'set.detect', 'block_threshold' => 'set.block',
            'reputation.enabled' => 'set.rep_enabled', 'reputation.ban_threshold' => 'set.ban_threshold', 'reputation.half_life' => 'set.half_life',
            'limits.oversize_action' => 'set.oversize', 'on_error' => 'set.on_error', 'except.ips' => 'set.except_ips',
            'except.paths' => 'set.except_paths', 'client_ip.trusted_proxies' => 'set.proxies', 'rate_limit.enabled' => 'set.rate',
            'rate_limit.max' => 'set.rate_max', 'rate_limit.per' => 'set.rate_secs',
        ];
        $spec = Settings::EDITABLE[$key] ?? ['type' => 'list'];
        $field = isset($labels[$key]) ? PanelLang::t($labels[$key]) : $key;

        return match ($spec['type']) {
            'enum' => PanelLang::t('set.v_enum', ['field' => $field, 'values' => implode(', ', $spec['values'])]),
            'int' => PanelLang::t('set.v_int', ['field' => $field, 'min' => $spec['min'], 'max' => $spec['max']]),
            default => PanelLang::t('set.v_list', ['field' => $field]),
        };
    }

    private function subject(string $ip): string
    {
        $norm = IpRanges::normalize($ip) ?? $ip;

        return str_contains($norm, '/') ? $norm : IpRanges::subject($norm, (int) $this->settings->get('client_ip.ipv6_prefix', 64));
    }

    private function db(): ConnectionInterface
    {
        return DB::connection(config('waffle.storage.connection'));
    }
}
