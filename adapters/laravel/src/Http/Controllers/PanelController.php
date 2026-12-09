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
use Waffle\Laravel\Support\Settings;
use Waffle\Laravel\Support\Stats;

final class PanelController extends Controller
{
    public function __construct(private Settings $settings, private BanList $bans)
    {
    }

    public function dashboard(Stats $stats, Engine $engine): View
    {
        $since = now()->subDay();
        $hourly = $stats->hourly(24);
        $events = $this->db()->table('waffle_events')->where('created_at', '>=', $since);

        return view('waffle::panel.dashboard', [
            'mode' => $this->settings->get('mode'),
            'version' => $engine->version(),
            'hourly' => $hourly,
            'totals' => [
                'requests' => array_sum(array_column($hourly, 'requests')),
                'flagged' => array_sum(array_column($hourly, 'flagged')),
                'blocked' => array_sum(array_column($hourly, 'blocked')),
                'bans' => $this->bans->activeQuery()->count(),
            ],
            'classes' => (clone $events)->whereNotNull('class')
                ->select('class', DB::raw('count(*) as n'))->groupBy('class')->orderByDesc('n')->limit(8)->get(),
            'ips' => (clone $events)
                ->select('ip', DB::raw('count(*) as n'), DB::raw('max(score) as top'), DB::raw('max(created_at) as last'))
                ->groupBy('ip')->orderByDesc('n')->limit(10)->get(),
            'recent' => (clone $events)->orderByDesc('id')->limit(10)->get(),
            'activeIps' => $this->bans->activeQuery()->pluck('ip')->flip(),
            'wouldBlock' => (clone $events)->whereIn('would', ['block', 'ban'])->count(),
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

    public function events(Request $request): View
    {
        $q = $this->db()->table('waffle_events')->orderByDesc('id');
        foreach (['ip', 'class', 'action', 'would'] as $filter) {
            if ($request->filled($filter)) {
                $q->where($filter, (string) $request->query($filter));
            }
        }

        return view('waffle::panel.events', [
            'events' => $q->paginate(50)->withQueryString(),
            'filters' => $request->only(['ip', 'class', 'action', 'would']),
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
                    $fail('Bukan IP atau CIDR yang sah.');
                }
            }],
            'minutes' => ['nullable', 'integer', 'min:1', 'max:5256000'],
            'reason' => ['nullable', 'string', 'max:200'],
        ]);
        $seconds = isset($data['minutes']) ? (int) $data['minutes'] * 60 : null;
        $this->bans->ban($data['ip'], ($data['reason'] ?? null) ?: 'manual dari panel', 'manual', $seconds);

        return back()->with('waffle.status', "{$data['ip']} di-ban.");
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

        return back()->with('waffle.status', "Ban {$ip} dicabut.");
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
            $values[$key] = $value;
        }
        // Divalidasi semua lalu disimpan atomik; nilai yang sama dengan config/.env tidak dibekukan sebagai timpaan.
        $errors = $this->settings->setMany($values);
        if ($errors !== []) {
            $fields = [];
            foreach ($errors as $key => $message) {
                $fields[str_replace('.', '__', $key)] = $message;
            }

            return back()->withErrors($fields)->withInput();
        }

        return back()->with('waffle.status', 'Pengaturan disimpan.');
    }

    public function resetSettings(): RedirectResponse
    {
        foreach (array_keys(Settings::EDITABLE) as $key) {
            $this->settings->reset($key);
        }

        return back()->with('waffle.status', 'Semua pengaturan kembali ke config/waffle.php.');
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
