<?php

namespace Waffle\Laravel;

use Illuminate\Database\ConnectionInterface;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Waffle\Laravel\State\StateStore;
use Waffle\Laravel\Support\BanList;
use Waffle\Laravel\Support\ClientIp;
use Waffle\Laravel\Support\Extractor;
use Waffle\Laravel\Support\IpRanges;
use Waffle\Laravel\Support\Settings;
use Waffle\Laravel\Support\Stats;

/**
 * Satu keputusan per request:
 *   0. tentukan IP asli (ClientIp) dan subjeknya (IPv4, atau jaringan /64 untuk IPv6)
 *   1. subjek di-ban?                       -> 403 (enforce)
 *   2. melewati rate limit?                 -> 429 (enforce) + poin reputasi
 *   3. periksa tiap parameter dengan mesin  -> temuan (skor >= detect_threshold)
 *   4. skor tertinggi >= block_threshold    -> 403 (enforce)
 *   5. poin ke reputasi subjek (skor bila >= block_threshold, selain itu flag_points) -> ban bertingkat bila >= ban_threshold (enforce)
 * Pada shadow, langkah 1, 2, 4 dan 5 hanya dicatat sebagai "would".
 */
final class Firewall
{
    public function __construct(
        private Engine $engine,
        private Settings $settings,
        private BanList $bans,
        private StateStore $state,
        private Stats $stats,
        private ConnectionInterface $db,
    ) {
    }

    public function evaluate(Request $request): Verdict
    {
        $s = $this->settings->all();
        $mode = $s['mode'] ?? 'shadow';
        if ($mode === 'off') {
            return Verdict::allow();
        }
        $client = ClientIp::resolve($request, $s['client_ip'] ?? []);
        $request->attributes->set('waffle.client_ip', $client);
        if ($this->excluded($request, $client->ip, $s)) {
            return Verdict::allow();
        }
        $enforce = $mode === 'enforce';
        $subject = IpRanges::subject($client->ip, (int) ($s['client_ip']['ipv6_prefix'] ?? 64));
        $this->stats->hit('requests');

        $ban = $this->bans->active($client->ip, $subject);
        if ($ban !== null && $enforce) {
            // Tidak ditulis ke waffle_events: subjek yang sedang membanjiri tidak boleh ikut membanjiri database.
            $this->stats->hit('blocked');

            return Verdict::banned($ban);
        }

        $findings = [];
        $snippet = (int) ($s['storage']['store_value_bytes'] ?? 512);

        // Rate limit: jendela tetap per subjek. Dicatat sekali per jendela (request pertama yang melewati batas).
        $rate = $s['rate_limit'] ?? [];
        $limited = false;
        if ($rate['enabled'] ?? false) {
            $n = $this->state->hit($subject, max(1, (int) ($rate['per'] ?? 60)));
            $max = max(1, (int) ($rate['max'] ?? 300));
            if ($n > $max) {
                $limited = true;
                if ($n === $max + 1) {
                    $findings[] = ['location' => 'request', 'param' => '', 'class' => 'rate', 'score' => 0,
                        'rules' => ["{$max}/{$rate['per']}s"], 'bytes' => 0, 'value' => ''];
                }
            }
        }

        $detect = (int) ($s['detect_threshold'] ?? 0) ?: $this->engine->threshold();
        $block = (int) ($s['block_threshold'] ?? 4);
        $maxBytes = (int) ($s['limits']['max_value_bytes'] ?? 8192);
        $maxInspect = (int) ($s['limits']['max_inspect_bytes'] ?? 262144);
        $oversizeAction = $s['limits']['oversize_action'] ?? 'flag';

        $extractor = new Extractor($s);
        $top = null;
        $error = $oversize = false;

        foreach ($extractor->extract($request) as $item) {
            $len = strlen($item['value']);
            $big = $len > $maxBytes;
            if ($big && $oversizeAction !== 'skip') {
                $oversize = true;
                $findings[] = $this->finding($item, 'oversize', 0, [], $snippet);
            }
            if ($big && $oversizeAction === 'skip') {
                continue;
            }
            // Nilai besar tetap diperiksa: membuang seluruh nilai membuka bypass dengan padding (payload di
            // antara awalan/akhiran). Di atas max_inspect_bytes hanya awal+akhir yang diperiksa agar biaya terbatas.
            $value = $item['value'];
            if ($len > $maxInspect) {
                $value = substr($value, 0, $maxBytes)."\n".substr($value, -$maxBytes);
            }
            try {
                $hits = $this->engine->score($item['name'], $value);
            } catch (\RuntimeException $e) {
                // Galat PCRE pada nilai jahat: tidak boleh dianggap "tidak cocok".
                $error = true;
                $findings[] = $this->finding($item, 'error', 0, [Str::limit($e->getMessage(), 120)], $snippet);

                continue;
            }
            $best = $hits[0] ?? null;
            if ($best !== null && $best['score'] >= $detect) {
                $f = $this->finding($item, $best['class'], $best['score'], $best['rules'], $snippet);
                $findings[] = $f;
                if ($top === null || $f['score'] > $top['score']) {
                    $top = $f;
                }
            }
        }
        if ($extractor->truncated) {
            $findings[] = ['location' => 'request', 'param' => '', 'class' => 'limit', 'score' => 0, 'rules' => ['max_params/max_depth'], 'bytes' => 0, 'value' => ''];
        }

        if ($findings === [] && $ban === null && ! $limited) {
            return Verdict::allow();
        }

        $score = $top['score'] ?? 0;
        $wouldBlock = $score >= $block
            || ($error && ($s['on_error'] ?? 'block') === 'block')
            || ($oversize && $oversizeAction === 'block')
            || $limited
            || $ban !== null;
        $reason = match (true) {
            $ban !== null => 'ip di-ban: '.$ban['reason'],
            $score >= $block => "{$top['class']} skor {$score} pada {$top['location']}:{$top['param']}",
            $error => 'mesin gagal memeriksa nilai (fail-closed)',
            $oversize && $oversizeAction === 'block' => 'nilai melebihi batas ukuran',
            $limited => 'melewati rate limit',
            default => $top ? "{$top['class']} skor {$score}" : 'batas inspeksi',
        };

        // Reputasi: skor tertinggi request ini; 1 untuk temuan non-tanda-tangan (oversize, galat, batas, rate).
        $rep = 0.0;
        $wouldBan = false;
        $repCfg = $s['reputation'] ?? [];
        if (($repCfg['enabled'] ?? true) && $ban === null) {
            // Temuan di bawah ambang blokir hanya tanda: menambah flag_points (bawaan 1), bukan skornya. Kalau tidak,
            // beberapa request wajar yang kebetulan terbaca skor 3 (mis. "%{name}") cukup untuk mem-ban pengguna asli.
            $points = match (true) {
                $score >= $block => (float) $score,
                $score > 0 => (float) ($repCfg['flag_points'] ?? 1),
                $limited => (float) ($rate['points'] ?? 1),
                default => 1.0,
            };
            $rep = $this->state->reputationAdd($subject, $points, (int) ($repCfg['half_life'] ?? 600));
            $wouldBan = $rep >= (float) ($repCfg['ban_threshold'] ?? 15);
        }

        $action = 'flag';
        $would = null;
        $banId = null;
        if ($enforce) {
            if ($wouldBan) {
                try {
                    $offense = $this->bans->offenses($subject, (int) ($repCfg['offense_memory'] ?? 2592000)) + 1;
                    $durations = $repCfg['ban_durations'] ?? [600, 3600, 86400, 604800];
                    $seconds = $durations[min($offense, count($durations)) - 1] ?? null;
                    $banId = $this->bans->ban($subject, 'reputasi '.round($rep, 2).": {$reason}", 'auto', $seconds, $offense);
                    $this->state->reputationReset($subject);
                    $action = 'ban';
                } catch (\Throwable $e) {
                    report($e); // ban gagal disimpan: request ini tetap diblokir, reputasi tetap tinggi
                    $action = 'block';
                }
            } elseif ($wouldBlock) {
                $action = 'block';
            }
        } else {
            $would = $wouldBan ? 'ban' : ($wouldBlock ? 'block' : null);
        }

        $this->stats->hit($action === 'flag' ? 'flagged' : 'blocked');
        // Request yang hanya melewati rate limit (tanpa temuan baru) tidak ditulis: banjir tidak boleh membanjiri DB.
        $eventId = $findings === [] ? null : $this->record($request, $client, $action, $mode, $would, $top, $score, $findings, $rep);
        $status = $action !== 'ban' && $limited && $score < $block && ! $error ? 429 : null;

        return new Verdict($action, $reason, $score, $top['class'] ?? null, $findings, $eventId, $would, $banId, $status);
    }

    /** @param array<string,mixed> $s */
    private function excluded(Request $request, string $ip, array $s): bool
    {
        $path = ltrim($request->path(), '/');
        $panel = trim((string) ($s['panel']['path'] ?? 'waf'), '/');
        if (($s['panel']['enabled'] ?? true) && ($path === $panel || str_starts_with($path, $panel.'/'))) {
            return true; // panel dilindungi Gate; isinya (pola, payload contoh) tidak boleh memicu ban admin sendiri
        }
        $paths = $s['except']['paths'] ?? [];
        if ($paths !== [] && Str::is($paths, $path)) {
            return true;
        }

        return IpRanges::contains($ip, IpRanges::expand($s['except']['ips'] ?? []));
    }

    /**
     * @param array<string,mixed> $item
     * @param array<int,string> $rules
     * @return array<string,mixed>
     */
    private function finding(array $item, string $class, int $score, array $rules, int $snippet): array
    {
        $value = $item['value'];

        return [
            'location' => $item['location'],
            'param' => mb_strcut($item['name'], 0, 128, 'UTF-8'),
            'class' => $class,
            'score' => $score,
            'rules' => $rules,
            'bytes' => strlen($value),
            'value' => mb_scrub(mb_strcut($value, 0, $snippet, 'UTF-8'), 'UTF-8'),
        ];
    }

    /**
     * @param array<string,mixed>|null $top
     * @param array<int,array<string,mixed>> $findings
     */
    private function record(Request $request, ClientIp $client, string $action, string $mode, ?string $would, ?array $top, int $score, array $findings, float $rep): ?int
    {
        try {
            return (int) $this->db->table('waffle_events')->insertGetId([
                'created_at' => now(),
                'ip' => $client->ip,
                'remote_ip' => $client->remote,
                'ip_source' => $client->spoofed ? 'spoofed' : $client->source,
                'method' => substr($request->getMethod(), 0, 10),
                'path' => mb_strcut('/'.ltrim($request->path(), '/'), 0, 2048, 'UTF-8'),
                'action' => $action,
                'mode' => $mode,
                'would' => $would,
                'class' => $top['class'] ?? ($findings[0]['class'] ?? null),
                'score' => min($score, 65535),
                'findings' => json_encode(array_slice($findings, 0, 50), JSON_INVALID_UTF8_SUBSTITUTE | JSON_UNESCAPED_UNICODE),
                'user_agent' => mb_strcut((string) $request->userAgent(), 0, 512, 'UTF-8'),
                'reputation' => round($rep, 2),
            ]);
        } catch (\Throwable $e) {
            report($e); // pencatatan gagal tidak boleh menjatuhkan aplikasi; keputusan tetap berlaku

            return null;
        }
    }
}
