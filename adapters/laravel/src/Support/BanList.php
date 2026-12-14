<?php

namespace Waffle\Laravel\Support;

use Illuminate\Database\ConnectionInterface;
use Illuminate\Support\Carbon;
use Waffle\Laravel\Firewall;
use Waffle\Laravel\State\ClaimStore;
use Waffle\Laravel\State\StateStore;

/**
 * Daftar ban. Sumber kebenaran: tabel waffle_bans. Kolom ip berisi salah satu dari:
 *   - IPv4 tunggal                 203.0.113.7
 *   - jaringan IPv6 (subjek)       2001:db8:1:2::/64   (ban otomatis IPv6 selalu per /64)
 *   - rentang CIDR manual          198.51.100.0/24
 * Pengecekan per request: subjek persis (cache per subjek, termasuk "tidak di-ban" 60 detik), lalu daftar rentang
 * (cache 60 detik, satu kunci untuk semua subjek).
 *
 * Cache per subjek hanya dipakai bila store membuang kunci kedaluwarsa sendiri (Redis, memcached). Di store cache
 * database, file atau array, entri "tidak di-ban" setiap pengunjung tetap tersimpan setelah kedaluwarsa: satu baris
 * atau berkas per alamat unik, selamanya. Di sana subjek dibaca langsung dari waffle_bans (kolom ip berindeks), yang
 * dengan store database sama mahalnya dengan membaca cache, tanpa tulisan per pengunjung baru.
 */
final class BanList
{
    private const NEGATIVE_TTL = 60;

    private const RANGES_TTL = 60;

    /** @param bool $cachePerSubject false bila store cache menyimpan entri kedaluwarsa (lihat WaffleServiceProvider) */
    public function __construct(private StateStore $state, private ConnectionInterface $db, private bool $cachePerSubject = true)
    {
    }

    /** @return array{id:int,expires_at:?int,reason:string,target:string}|null */
    public function active(string $ip, ?string $subject = null): ?array
    {
        $subject ??= $ip;
        if (($hit = $this->exact($subject)) !== null) {
            return $hit;
        }
        // IPv6: subjeknya /64, tetapi ban manual bisa menyebut satu alamat saja.
        if ($subject !== $ip && ($hit = $this->exact($ip)) !== null) {
            return $hit;
        }
        foreach ($this->ranges() as $range) {
            if (($range['expires_at'] === null || $range['expires_at'] > time()) && IpRanges::contains($ip, [$range['cidr']])) {
                return ['id' => $range['id'], 'expires_at' => $range['expires_at'], 'reason' => $range['reason'], 'target' => $range['cidr']];
            }
        }

        return null;
    }

    /** @param int|null $seconds null = permanen */
    public function ban(string $target, string $reason, string $source, ?int $seconds, int $offense = 1): int
    {
        $target = self::canonical($target) ?? throw new \InvalidArgumentException("bukan IP atau CIDR: {$target}");
        $now = now();
        $expires = $seconds === null ? null : $now->copy()->addSeconds($seconds);
        $id = (int) $this->db->table('waffle_bans')->insertGetId([
            'ip' => $target,
            'reason' => mb_substr($reason, 0, 255),
            'source' => $source,
            'offense' => $offense,
            'expires_at' => $expires,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        $this->state->banForget($target);
        if ($this->isRange($target)) {
            $this->state->rangesForget();
        }

        return $id;
    }

    /** @return int jumlah ban aktif yang dicabut */
    public function lift(string $target): int
    {
        $target = self::canonical($target) ?? $target;
        $n = $this->activeQuery()->where('ip', $target)->update(['lifted_at' => now(), 'updated_at' => now()]);
        $this->state->banForget($target);
        $this->state->rangesForget();
        // Kunci "sedang mem-ban" (Firewall::BAN_CLAIM_TTL) dan ban simulasi shadow ikut dilepas: subjek yang dibebaskan
        // admin dinilai dari awal, bukan tertahan sisa kunci lama.
        if ($this->state instanceof ClaimStore) {
            $this->state->release(Firewall::BAN_CLAIM.$target);
            $this->state->release(Firewall::SHADOW_BAN.$target);
        }

        return $n;
    }

    /**
     * Jumlah ban otomatis subjek ini dalam $withinSeconds terakhir, untuk eskalasi durasi. Ban yang dicabut (lifted_at)
     * tidak dihitung: pencabutan berarti admin menilai ban itu keliru (biasanya false positive), jadi tidak boleh membuat
     * ban berikutnya lebih lama. Ban yang berakhir sendiri (expires_at) tetap dihitung.
     */
    public function offenses(string $subject, int $withinSeconds): int
    {
        return $this->db->table('waffle_bans')
            ->where('ip', $subject)
            ->where('source', 'auto')
            ->whereNull('lifted_at')
            ->where('created_at', '>=', now()->subSeconds($withinSeconds))
            ->count();
    }

    public function activeQuery()
    {
        return $this->db->table('waffle_bans')
            ->whereNull('lifted_at')
            ->where(fn ($q) => $q->whereNull('expires_at')->orWhere('expires_at', '>', now()));
    }

    /** IP atau CIDR dalam bentuk yang disimpan; null bila tidak sah. "2001:db8::5/64" menjadi "2001:db8::/64". */
    public static function canonical(string $target): ?string
    {
        $target = trim($target);
        if (! str_contains($target, '/')) {
            return IpRanges::normalize($target);
        }
        [$addr, $bits] = explode('/', $target, 2);
        $ip = IpRanges::normalize($addr);
        if ($ip === null || ! ctype_digit($bits)) {
            return null;
        }
        $bits = (int) $bits;
        $max = str_contains($ip, ':') ? 128 : 32;
        if ($bits > $max) {
            return null;
        }
        if ($bits === $max) {
            return $ip;
        }
        if ($max === 128) {
            return IpRanges::subject($ip, $bits);
        }
        $mask = $bits === 0 ? 0 : (~0 << (32 - $bits)) & 0xFFFFFFFF;

        return long2ip(ip2long($ip) & $mask).'/'.$bits;
    }

    private function exact(string $subject): ?array
    {
        $cache = $this->cachePerSubject;
        $cached = $cache ? $this->state->banGet($subject) : null;
        if ($cached === false) {
            return null;
        }
        if (is_array($cached) && ($cached['expires_at'] === null || $cached['expires_at'] > time())) {
            return $cached;
        }
        try {
            $row = $this->activeQuery()->where('ip', $subject)->orderByDesc('id')->first();
        } catch (\Throwable $e) {
            $this->unavailable($e);

            return null;
        }
        if ($row === null) {
            if ($cache) {
                $this->state->banPut($subject, false, self::NEGATIVE_TTL);
            }

            return null;
        }
        $expires = $row->expires_at ? Carbon::parse($row->expires_at)->getTimestamp() : null;
        $entry = ['id' => (int) $row->id, 'expires_at' => $expires, 'reason' => (string) $row->reason, 'target' => $subject];
        if ($cache) {
            $this->state->banPut($subject, $entry, min($expires === null ? 86400 : $expires - time(), 86400));
        }

        return $entry;
    }

    private function ranges(): array
    {
        $ranges = $this->state->rangesGet();
        if ($ranges !== null) {
            return $ranges;
        }
        $ranges = [];
        try {
            $rows = $this->activeQuery()->get(['id', 'ip', 'expires_at', 'reason']);
        } catch (\Throwable $e) {
            $this->unavailable($e);

            return [];
        }
        foreach ($rows as $row) {
            if ($this->isRange($row->ip) && ! $this->isIpv6Subject($row->ip)) {
                $ranges[] = ['cidr' => $row->ip, 'id' => (int) $row->id, 'reason' => (string) $row->reason,
                    'expires_at' => $row->expires_at ? Carbon::parse($row->expires_at)->getTimestamp() : null];
            }
        }
        $this->state->rangesPut($ranges, self::RANGES_TTL);

        return $ranges;
    }

    /**
     * Database tidak bisa dibaca (tabel belum dimigrasi, DB mati): anggap tidak di-ban dan lanjutkan inspeksi.
     * Firewall tidak boleh menjatuhkan situs; deteksi per request tetap berjalan tanpa database.
     * Dilaporkan sekali per proses supaya log tidak banjir.
     */
    private function unavailable(\Throwable $e): void
    {
        static $reported = false;
        if (! $reported) {
            $reported = true;
            report(new \RuntimeException('waffle: tabel waffle_bans tidak bisa dibaca (sudah `php artisan migrate`?): '.$e->getMessage(), 0, $e));
        }
    }

    private function isRange(string $target): bool
    {
        return str_contains($target, '/');
    }

    /** Jaringan IPv6 /64 dicek lewat subjek persis; rentang IPv6 lain (/48, /32) tetap lewat daftar rentang. */
    private function isIpv6Subject(string $target): bool
    {
        return str_contains($target, ':') && str_ends_with($target, '/'.(int) config('waffle.client_ip.ipv6_prefix', 64));
    }
}
