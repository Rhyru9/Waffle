<?php

namespace Waffle\Laravel\State;

use Illuminate\Cache\ArrayStore;
use Illuminate\Cache\DatabaseStore;
use Illuminate\Cache\FileStore;
use Illuminate\Contracts\Cache\Repository as Cache;

/**
 * State di atas cache Laravel (database, file, memcached, array, DynamoDB).
 *
 * Reputasi atomik tanpa baca-ubah-tulis. Dulu nilainya dibaca, diluruhkan, ditambah, lalu ditulis: request paralel dari
 * satu subjek saling menimpa, dan dengan 8 proses paralel hanya 16-19% poin yang tercatat (test/state.php), sehingga
 * penyerang yang mengirim payload secara paralel praktis tidak pernah ter-ban.
 *
 * Sekarang reputasi disimpan sebagai jumlah berbobot yang cukup DITAMBAH dengan increment() milik cache (atomik di
 * database, Redis, memcached, DynamoDB):
 *     R(t) = sum p_i * 2^-((t - t_i) / T) = 2^-((t - s) / T) * sum p_i * 2^((t_i - s) / T)
 * Bagian kanan tidak bergantung pada t, jadi setiap poin cukup ditambahkan sekali dengan bobot 2^((t_i - s) / T) relatif
 * terhadap awal jendela s. Supaya bobot tidak tumbuh tanpa batas, jendela berganti setiap SPAN half-life (bobot paling
 * besar 2^SPAN); jendela sebelumnya ikut dibaca dengan faktor 2^-SPAN, dan yang lebih tua (sudah meluruh ke <= 2^-2SPAN,
 * < 0,002%) diabaikan. Nilai disimpan sebagai bilangan bulat dalam seperseribu poin.
 *
 * Store file tidak punya increment atomik (baca lalu tulis berkas): di sana increment dibungkus lock berkas milik cache.
 *
 * Store database, file dan array tidak membuang entri kedaluwarsa sendiri (hanya saat kuncinya dibaca lagi). Kunci
 * reputasi dan rate limit per alamat jarang dibaca ulang setelah alamat itu pergi, jadi di store database baris
 * `waffle:*` yang sudah kedaluwarsa dihapus sesekali (purgeExpired, peluang 1/GC_ODDS per penambahan, dan oleh
 * `php artisan waffle:prune`). BanList tidak menyimpan cache per alamat di store seperti ini (lihat expiresKeys).
 */
final class CacheState implements StateStore, ClaimStore
{
    /** Panjang jendela akumulator dalam satuan half-life. */
    private const SPAN = 8;

    /** Poin disimpan sebagai bilangan bulat: seperseribu poin. */
    private const SCALE = 1000;

    /** Percobaan increment saat SQLite sibuk; jeda acak naik eksponensial sampai 50 ms (total paling lama ~0,4 detik). */
    private const BUSY_ATTEMPTS = 12;

    /** Peluang pembersihan baris kedaluwarsa di store database: satu dari GC_ODDS penambahan. */
    private const GC_ODDS = 200;

    /** @var \Closure(): float */
    private \Closure $clock;

    /** Penambahan yang tidak tercatat karena SQLite tetap sibuk setelah BUSY_ATTEMPTS (lihat retryBusy). */
    private int $dropped = 0;

    /** @param (\Closure(): float)|null $clock jam (detik, pecahan); hanya diganti oleh tes */
    public function __construct(private Cache $cache, ?\Closure $clock = null)
    {
        $this->clock = $clock ?? fn (): float => microtime(true);
    }

    /**
     * Jumlah penambahan (reputasi, rate limit, statistik) milik objek ini yang tidak tercatat karena database cache
     * tetap terkunci. Selain itu tidak ada penambahan yang hilang: tes paralel memeriksa tercatat + dibuang = total.
     */
    public function droppedWrites(): int
    {
        return $this->dropped;
    }

    public function reputationAdd(string $subject, float $points, int $halfLife): float
    {
        $halfLife = max(1, $halfLife);
        $now = ($this->clock)();
        [$window, $start] = $this->window($now, $halfLife);
        $weighted = (int) round($points * self::SCALE * 2 ** (($now - $start) / $halfLife));
        $key = $this->repKey($subject, $halfLife, $window);
        $sum = $this->increment($key, $weighted, $halfLife * self::SPAN * 2 + 60, fn () => $this->rememberHalfLife($key));
        $previous = (int) $this->cache->get($this->repKey($subject, $halfLife, $window - 1), 0);

        return $this->decayed($sum, $previous, $now, $start, $halfLife);
    }

    public function reputation(string $subject, int $halfLife): float
    {
        $halfLife = max(1, $halfLife);
        $now = ($this->clock)();
        [$window, $start] = $this->window($now, $halfLife);
        $sum = (int) $this->cache->get($this->repKey($subject, $halfLife, $window), 0);
        $previous = (int) $this->cache->get($this->repKey($subject, $halfLife, $window - 1), 0);

        return $this->decayed($sum, $previous, $now, $start, $halfLife);
    }

    public function reputationReset(string $subject): void
    {
        // Half-life tidak diketahui di sini: hapus kunci jendela berjalan dan sebelumnya untuk half-life yang pernah
        // dipakai subjek ini (dicatat di indeks kecil per subjek).
        $now = ($this->clock)();
        foreach ((array) $this->cache->get('waffle:rep-hl:'.$subject, []) as $halfLife) {
            [$window] = $this->window($now, (int) $halfLife);
            $this->cache->forget($this->repKey($subject, (int) $halfLife, $window));
            $this->cache->forget($this->repKey($subject, (int) $halfLife, $window - 1));
        }
        $this->cache->forget('waffle:rep:'.$subject); // bentuk lama (sebelum akumulator)
    }

    /** @return array{0:int,1:float} [nomor jendela, awal jendela dalam detik] */
    private function window(float $now, int $halfLife): array
    {
        $length = $halfLife * self::SPAN;
        $window = (int) floor($now / $length);

        return [$window, (float) $window * $length];
    }

    private function repKey(string $subject, int $halfLife, int $window): string
    {
        return 'waffle:rep:'.$subject.':'.$halfLife.':'.$window;
    }

    private function decayed(int $sum, int $previous, float $now, float $start, int $halfLife): float
    {
        $raw = ($sum + $previous * 2 ** -self::SPAN) / self::SCALE;

        return max(0.0, $raw * 2 ** (-max(0.0, $now - $start) / $halfLife));
    }

    /**
     * Buat kunci bilangan bulat bila belum ada, tambah $by secara atomik, kembalikan nilai barunya.
     *   - database, Redis, memcached, DynamoDB: increment() cache sudah atomik.
     *   - file: increment() membaca lalu menulis berkas tanpa kunci; dibungkus lock berkas milik cache.
     *   - database SQLite: increment() Laravel memakai transaksi DEFERRED; dua penulis bersamaan membuat salah satunya
     *     langsung gagal "database is locked" (busy_timeout tidak berlaku saat kunci baca dinaikkan ke kunci tulis).
     *     Transaksi itu sudah di-rollback, jadi aman diulang. Tanpa pengulangan, galat ini membuat FailSafeState
     *     mematikan reputasi, rate limit dan statistik selama 30 detik: request paralel cukup untuk melumpuhkannya.
     *
     * @param \Closure(): void|null $created dipanggil sekali bila kunci baru dibuat
     */
    private function increment(string $key, int $by, int $ttl, ?\Closure $created = null): int
    {
        if (random_int(1, self::GC_ODDS) === 1) {
            try {
                $this->purgeExpired();
            } catch (\Throwable) {
                // pembersihan boleh gagal (SQLite sibuk, tabel terkunci): coba lagi pada undian berikutnya
            }
        }
        if ($this->retryBusy(fn () => $this->cache->add($key, 0, $ttl), false) && $created !== null) {
            $created();
        }
        $store = $this->store();
        $add = fn () => $this->retryBusy(fn () => $this->cache->increment($key, $by), null);
        if ($store instanceof FileStore) {
            $lock = $store->lock($key.':lock', 5)->betweenBlockedAttemptsSleepFor(5);
            try {
                $value = $lock->block(2, $add);
            } catch (\Illuminate\Contracts\Cache\LockTimeoutException) {
                $value = $add(); // lock macet: tetap catat, walau tanpa jaminan atomik
            }
        } else {
            $value = $add();
        }
        if (! is_int($value)) {
            // increment() tetap sibuk (null), atau kuncinya tidak ada karena add() tetap sibuk (false): tidak tercatat.
            $this->dropped++;

            return (int) $this->cache->get($key, 0);
        }

        return $value;
    }

    /**
     * Ulangi panggilan yang gagal karena SQLite sibuk (SQLITE_BUSY/LOCKED); galat lain diteruskan. Bila tetap sibuk
     * setelah BUSY_ATTEMPTS, kembalikan $exhausted (dihitung di droppedWrites): satu penambahan hilang pada beban
     * ekstrem (diukur 2026-12-10: 32 proses x 50 penambahan tanpa jeda, ≤0,13% dibuang di macOS, 1,4-2,3% di VM
     * Linux 4 CPU) jauh lebih ringan daripada melempar galat, yang membuat FailSafeState mematikan
     * reputasi dan rate limit 30 detik. Untuk banyak penulis paralel pakai Redis, atau SQLite dengan
     * 'transaction_mode' => 'IMMEDIATE' (PHP >= 8.4), yang menunggu kunci tulis lewat busy_timeout.
     */
    private function retryBusy(\Closure $call, mixed $exhausted): mixed
    {
        for ($attempt = 1; ; $attempt++) {
            try {
                return $call();
            } catch (\Illuminate\Database\QueryException $e) {
                $code = $e->errorInfo[1] ?? null;
                if (! in_array($code, [5, 6], true)) {
                    throw $e;
                }
                if ($attempt >= self::BUSY_ATTEMPTS) {
                    return $exhausted;
                }
                // Jeda acak (full jitter) yang naik eksponensial: penulis yang bersaing tidak bertabrakan lagi bersamaan.
                usleep(random_int(1000, 1000 * min(50, 2 ** $attempt)));
            }
        }
    }

    private function rememberHalfLife(string $key): void
    {
        // waffle:rep:<subjek>:<half-life>:<jendela>; subjek IPv6 berisi ":", jadi dipotong dari kanan.
        $parts = explode(':', $key);
        $halfLife = (int) $parts[count($parts) - 2];
        $subject = implode(':', array_slice($parts, 2, -2));
        $index = 'waffle:rep-hl:'.$subject;
        $known = (array) $this->cache->get($index, []);
        if (! in_array($halfLife, $known, true)) {
            $known[] = $halfLife;
            $this->cache->put($index, array_slice($known, -4), $halfLife * self::SPAN * 2 + 60);
        }
    }

    public function banGet(string $subject): array|false|null
    {
        $v = $this->cache->get('waffle:ban:'.$subject);

        return is_array($v) || $v === false ? $v : null;
    }

    public function banPut(string $subject, array|false $entry, int $ttl): void
    {
        $this->cache->put('waffle:ban:'.$subject, $entry, max(1, $ttl));
    }

    public function banForget(string $subject): void
    {
        $this->cache->forget('waffle:ban:'.$subject);
    }

    public function rangesGet(): ?array
    {
        $v = $this->cache->get('waffle:ban-ranges');

        return is_array($v) ? $v : null;
    }

    public function rangesPut(array $ranges, int $ttl): void
    {
        $this->cache->put('waffle:ban-ranges', $ranges, $ttl);
    }

    public function rangesForget(): void
    {
        $this->cache->forget('waffle:ban-ranges');
    }

    public function hit(string $subject, int $window): int
    {
        return $this->increment('waffle:rate:'.$subject.':'.intdiv(time(), $window), 1, $window + 1);
    }

    public function count(string $key, int $ttl, int $by = 1): void
    {
        $this->increment('waffle:'.$key, $by, $ttl);
    }

    /**
     * Store yang increment-nya mahal atau tidak atomik: database (transaksi + SELECT ... FOR UPDATE pada satu baris yang
     * sama untuk semua request) dan file (baca-tulis tanpa kunci). Penghitung request dicuplik di store seperti ini.
     */
    public function costlyIncrement(): bool
    {
        $store = $this->store();

        return $store instanceof DatabaseStore || $store instanceof FileStore;
    }

    public function counts(array $keys): array
    {
        $out = [];
        foreach ($keys as $k) {
            $out[$k] = (int) $this->cache->get('waffle:'.$k, 0);
        }

        return $out;
    }

    /**
     * add() cache: atomik di database (INSERT pada kunci unik), file (lock berkas eksklusif), Redis, memcached dan
     * DynamoDB. SQLite yang tetap sibuk dianggap gagal mengambil: pemanggil mencoba lagi pada request berikutnya.
     */
    public function claim(string $key, int $ttl): bool
    {
        return $this->retryBusy(fn () => $this->cache->add('waffle:claim:'.$key, 1, max(1, $ttl)), false) === true;
    }

    public function claimed(string $key): bool
    {
        return $this->cache->get('waffle:claim:'.$key) !== null;
    }

    public function release(string $key): void
    {
        $this->cache->forget('waffle:claim:'.$key);
    }

    public function driver(): string
    {
        return 'cache';
    }

    /**
     * true bila store membuang kunci kedaluwarsa sendiri (memcached, DynamoDB, APCu). false untuk database, file dan
     * array: di sana entri kedaluwarsa tetap tersimpan sampai kuncinya dibaca lagi. Lihat BanList.
     */
    public function expiresKeys(): bool
    {
        $store = $this->store();

        return ! ($store instanceof DatabaseStore || $store instanceof FileStore || $store instanceof ArrayStore);
    }

    /**
     * Hapus baris `waffle:*` yang sudah kedaluwarsa dari store database; store lain: 0. Baris kedaluwarsa sudah dianggap
     * tidak ada oleh get(), jadi menghapusnya tidak mengubah state apa pun. Prefix cache tidak di-escape untuk LIKE: "_"
     * atau "%" di prefix paling jauh ikut mengenai baris kedaluwarsa milik kunci lain, yang juga sudah tidak berlaku.
     *
     * @return int jumlah baris yang dihapus
     */
    public function purgeExpired(): int
    {
        $store = $this->store();
        if (! $store instanceof DatabaseStore) {
            return 0;
        }
        $table = (fn () => $this->table())->call($store); // DatabaseStore::table() protected; nama tabel dan koneksinya

        return $table->where('key', 'like', $store->getPrefix().'waffle:%')->where('expiration', '<=', time())->delete();
    }

    private function store(): ?object
    {
        return $this->cache instanceof \Illuminate\Cache\Repository ? $this->cache->getStore() : null;
    }
}
