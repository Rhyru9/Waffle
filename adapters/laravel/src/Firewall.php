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
use Waffle\Laravel\Support\RedirectGuard;
use Waffle\Laravel\Support\Stats;
use Waffle\Laravel\Support\UploadGuard;

/**
 * Satu keputusan per request:
 *   0. tentukan IP asli (ClientIp) dan subjeknya (IPv4, atau jaringan /64 untuk IPv6)
 *   1. subjek di-ban?                       -> 403 (enforce)
 *   2. melewati rate limit?                 -> 429 (enforce) + poin reputasi
 *   3. periksa tiap parameter dengan mesin  -> temuan (skor >= detect_threshold)
 *      dan setiap file upload (UploadGuard)   -> temuan upload, selalu memblokir pada enforce
 *      dan parameter redirect ke host lain (RedirectGuard) -> temuan redirect (redirect.action)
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

        $block = (int) ($s['block_threshold'] ?? 4);
        // Nilai yang memblokir selalu menjadi temuan: detect_threshold di atas block_threshold dulu membuang skor di antara
        // keduanya sebelum keputusan blokir, sehingga detect=8, block=4 meloloskan serangan berskor 4-7.
        $detect = min((int) ($s['detect_threshold'] ?? 0) ?: $this->engine->threshold(), $block);
        $whole = (int) ($s['limits']['max_value_bytes'] ?? 131072);
        $budget = max(0, (int) ($s['limits']['max_scan_bytes'] ?? 524288));
        $oversizeAction = $s['limits']['oversize_action'] ?? 'block';

        $extractor = new Extractor($s);
        $top = null;
        $error = $oversize = false;
        $own = array_map(fn ($h) => RedirectGuard::normalizeHost((string) $h), $this->ownHosts($request));

        foreach ($extractor->extract($request) as $item) {
            // Dulu nilai > 8 KB dilewati: padding 8 KB cukup untuk meloloskan payload apa pun. Sekarang dipindai utuh
            // sampai max_value_bytes (dalam anggaran max_scan_bytes); yang lebih besar dipindai per potongan dan
            // ditandai oversize, karena potongan tidak melihat payload yang dipisah padding panjang.
            // Referer ke host sendiri dipindai tanpa skema dan host-nya (ownRefererRest); temuan tetap mencatat nilai utuh.
            $rest = $this->ownRefererRest($item, $own);
            [$best, $complete, $failure] = $this->scan($rest === null ? $item : ['value' => $rest] + $item, $whole, $budget);
            if ($failure === null && ($leaf = $this->redirectLeaf($item['name'])) !== null) {
                // Gerbang redirect mesin mencocokkan nama UTUH (^next$, ^redirect_uri$, ...), jadi data.next atau
                // user[return_url] tidak pernah diperiksa sebagai redirect. Nilai seperti itu dinilai ulang dengan
                // nama daunnya; skor tertinggi yang dipakai.
                [$again, , $failure] = $this->scan(['name' => $leaf] + $item, $whole, $budget);
                if ($again !== null && ($best === null || $again['score'] > $best['score'])) {
                    $best = $again;
                }
            }
            if ($failure !== null) {
                // Galat PCRE pada nilai jahat: tidak boleh dianggap "tidak cocok".
                $error = true;
                $findings[] = $this->finding($item, 'error', 0, [Str::limit($failure, 120)], $snippet);

                continue;
            }
            if (! $complete && $oversizeAction !== 'skip') {
                $oversize = true;
                $findings[] = $this->finding($item, 'oversize', 0, ['tidak terpindai utuh'], $snippet);
            }
            if ($best !== null && $best['score'] >= $detect) {
                $f = $this->finding($item, $best['class'], $best['score'], $best['rules'], $snippet);
                $findings[] = $f;
                if ($top === null || $f['score'] > $top['score']) {
                    $top = $f;
                }
            }
        }
        // Upload berbahaya (UploadGuard): file yang bisa dijalankan server. Selalu memblokir pada enforce, berapa pun
        // block_threshold, seperti oversize: nama file adalah konteks yang pasti, bukan tebakan dari teks.
        $uploadHit = null;
        $upload = $s['upload'] ?? [];
        if ($upload['enabled'] ?? true) {
            $guard = new UploadGuard($upload);
            if (! $guard->excludes($request->path())) {
                foreach ($guard->inspect($request) as $hit) {
                    $f = $this->finding($hit, 'upload', self::UPLOAD_SCORE, [$hit['rule']], $snippet);
                    $findings[] = $f;
                    $uploadHit ??= $f;
                    if ($top === null || $f['score'] > $top['score']) {
                        $top = $f;
                    }
                }
            }
        }
        // Redirect ke host lain (RedirectGuard): action block memblokir pada enforce berapa pun block_threshold,
        // action flag hanya mencatat (skor 3).
        $redirectHit = null;
        $redirect = $s['redirect'] ?? [];
        $redirectAction = $redirect['action'] ?? 'block';
        if ($redirectAction === 'block' || $redirectAction === 'flag') {
            $guard = new RedirectGuard($redirect, $this->ownHosts($request));
            if (! $guard->excludes($request->path())) {
                foreach ($guard->inspect($request) as $hit) {
                    $f = $this->finding($hit, 'redirect', $redirectAction === 'block' ? self::UPLOAD_SCORE : 3, ['redirect.offsite_host'], $snippet);
                    $findings[] = $f;
                    if ($redirectAction === 'block') {
                        $redirectHit ??= $f;
                    }
                    if ($top === null || $f['score'] > $top['score']) {
                        $top = $f;
                    }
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
            || $uploadHit !== null
            || $redirectHit !== null
            || ($error && ($s['on_error'] ?? 'block') === 'block')
            || ($oversize && $oversizeAction === 'block')
            || $limited
            || $ban !== null;
        $reason = match (true) {
            $ban !== null => 'ip di-ban: '.$ban['reason'],
            $score >= $block => "{$top['class']} skor {$score} pada {$top['location']}:{$top['param']}",
            $uploadHit !== null => "upload {$uploadHit['rules'][0]} pada {$uploadHit['location']}:{$uploadHit['param']}",
            $redirectHit !== null => "redirect ke host lain pada {$redirectHit['location']}:{$redirectHit['param']}",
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

    /** Segmen terakhir nama bersarang bila cocok dengan kunci redirect paket aturan, selain itu null. */
    private function redirectLeaf(string $name): ?string
    {
        if (! preg_match('/[.\[]([^.\[\]]+)\]?$/', $name, $m)) {
            return null;
        }
        $leaf = strtolower(trim($m[1]));

        return preg_match($this->engine->pack()['redirectRx'], $leaf) === 1 ? $leaf : null;
    }

    /**
     * Bagian Referer setelah skema dan host bila Referer menunjuk ke host aplikasi sendiri, selain itu null.
     * Peramban mengirim URL halaman asal: aplikasi di http://127.0.0.1:8000 atau http://localhost membuat setiap request
     * aset membawa URL loopback, yang aturan ssrf_loopback nilai 3, sehingga satu halaman bergambar mem-ban developer.
     * Server tidak mengambil URL Referer, jadi host sendiri bukan target SSRF; path, query dan fragmen tetap diperiksa
     * (payload dan URL lain di dalamnya). Port diabaikan (Vite di :5173, aplikasi di :8000). Bentuk yang tidak terurai
     * pasti (userinfo, backslash, byte kontrol) diperiksa utuh seperti nilai lain.
     *
     * @param array<string,mixed> $item
     * @param list<string> $own host aplikasi yang sudah dinormalisasi
     */
    private function ownRefererRest(array $item, array $own): ?string
    {
        if ($item['location'] !== 'header' || $item['name'] !== 'referer') {
            return null;
        }
        // Host harus diakhiri /, ?, # atau akhir nilai: tanpa itu "http://localhost@127.0.0.1/" terbaca host "localhost".
        if (preg_match('~^https?://([^/?#\\\\@\x00-\x20]+)(?=[/?#]|$)~iD', $item['value'], $m) !== 1) {
            return null;
        }

        return in_array(RedirectGuard::normalizeHost($m[1]), $own, true) ? substr($item['value'], strlen($m[0])) : null;
    }

    /** Host aplikasi untuk RedirectGuard dan Referer: host request ini dan host APP_URL. */
    private function ownHosts(Request $request): array
    {
        $hosts = [$request->getHost()];
        $app = (string) config('app.url', '');
        if ($app !== '' && ($host = parse_url($app, PHP_URL_HOST))) {
            $hosts[] = $host;
        }

        return $hosts;
    }

    /** Skor temuan upload dan redirect yang memblokir: setara aturan berbobot 4 (dicatat dan menambah reputasi seperti serangan yang memblokir). */
    private const UPLOAD_SCORE = 4;

    /** Ukuran yang selalu dipindai utuh tanpa memakan anggaran (batas lama per nilai). */
    private const FREE_BYTES = 8192;

    /**
     * Skor terbaik satu nilai.
     *   <= FREE_BYTES                       dipindai utuh, gratis (sama seperti sebelum ada anggaran)
     *   <= $whole dan anggaran cukup        dipindai utuh; sisa di atas FREE_BYTES memakan anggaran
     *   selain itu                          dipindai per potongan FREE_BYTES (deteksi tetap jalan), tetapi TIDAK
     *                                       lengkap: payload yang bagian-bagiannya dipisah padding lebih panjang dari
     *                                       tumpang tindih tidak utuh di potongan mana pun. Pemanggil menandainya oversize.
     * Mesin linear (±20 ms per 128 KB, docs/COVERAGE.md), jadi pindai utuh lebih aman daripada memotong.
     *
     * @param array<string,mixed> $item
     * @return array{0:?array,1:bool,2:?string} [hit terbaik, terpindai utuh, galat]
     */
    private function scan(array $item, int $whole, int &$budget): array
    {
        $value = $item['value'];
        $length = strlen($value);
        try {
            if ($length <= self::FREE_BYTES || ($length <= $whole && $length - self::FREE_BYTES <= $budget)) {
                $budget -= max(0, $length - self::FREE_BYTES);

                return [$this->engine->score($item['name'], $value)[0] ?? null, true, null];
            }
            $best = null;
            $overlap = 1024;
            $start = 0;
            while ($start < $length) {
                $take = min(self::FREE_BYTES, $length - $start);
                if ($start > 0) {
                    $take = min($take, $budget);
                    if ($take <= $overlap) {
                        break; // anggaran habis
                    }
                    $budget -= $take;
                }
                $hit = $this->engine->score($item['name'], substr($value, $start, $take))[0] ?? null;
                if ($hit !== null && ($best === null || $hit['score'] > $best['score'])) {
                    $best = $hit;
                }
                if ($start + $take >= $length) {
                    break;
                }
                $start += $take - $overlap;
            }
        } catch (\RuntimeException $e) {
            return [null, false, $e->getMessage()];
        }

        return [$best, false, null];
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
        // Nilai yang mungkin kata sandi atau rahasia tetap dipindai, tetapi tidak disimpan di waffle_events.
        $stored = self::secret($item['name']) ? self::REDACTED : mb_scrub(mb_strcut($value, 0, $snippet, 'UTF-8'), 'UTF-8');

        return [
            'location' => $item['location'],
            'param' => mb_strcut($item['name'], 0, 128, 'UTF-8'),
            'class' => $class,
            'score' => $score,
            'rules' => $rules,
            'bytes' => strlen($value),
            'value' => $stored,
        ];
    }

    public const REDACTED = '[redacted]';

    /**
     * Nama parameter yang biasanya berisi kata sandi, token, atau data kartu: new_password, user[pass], api_key, otp, cvv.
     * Hanya bagian terakhir nama yang dilihat (user.profile.password), tanpa akhiran #key / #utf16 dari Extractor.
     */
    public static function secret(string $name): bool
    {
        $leaf = (string) preg_replace('/#.*$/', '', $name);
        $leaf = (string) preg_replace('/^.*[.\[]/', '', rtrim($leaf, ']'));
        $leaf = str_replace(['_', '-'], '', strtolower($leaf));

        return preg_match('/pass(?:word|wd|phrase|code)|secret|token|apikey|privatekey|cvv|cvc|cardnumber|ccnumber/', $leaf) === 1
            || preg_match('/^(?:pass|pwd|pw|pin|otp|mfa|totp|2fa)(?:code)?$/', $leaf) === 1;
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
