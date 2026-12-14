<?php

namespace Waffle\Laravel\State;

/**
 * State store yang tidak pernah menjatuhkan request. Redis atau cache yang mati tidak boleh membuat seluruh situs
 * menjawab 500: setiap panggilan yang gagal dijawab dengan nilai netral, dilaporkan sekali per proses, dan store tidak
 * dipanggil lagi selama RETRY_SECONDS (supaya request tidak menunggu timeout koneksi satu per satu).
 *
 * Selama store mati: deteksi dan ban dari database tetap berjalan (BanList membaca tabel saat cache kosong); rate limit,
 * reputasi (ban otomatis) dan statistik berhenti sampai store kembali.
 */
final class FailSafeState implements StateStore, ClaimStore
{
    public const RETRY_SECONDS = 30;

    /** Per proses: worker PHP-FPM atau Octane yang sama tidak mencoba store yang mati di setiap request. */
    private static float $downUntil = 0.0;

    private static bool $reported = false;

    public function __construct(private StateStore $inner)
    {
    }

    public function inner(): StateStore
    {
        return $this->inner;
    }

    /** Untuk tes: lupakan kegagalan sebelumnya. */
    public static function reset(): void
    {
        self::$downUntil = 0.0;
        self::$reported = false;
    }

    public function reputationAdd(string $subject, float $points, int $halfLife): float
    {
        return $this->guard(fn () => $this->inner->reputationAdd($subject, $points, $halfLife), 0.0);
    }

    public function reputation(string $subject, int $halfLife): float
    {
        return $this->guard(fn () => $this->inner->reputation($subject, $halfLife), 0.0);
    }

    public function reputationReset(string $subject): void
    {
        $this->guard(fn () => $this->inner->reputationReset($subject), null);
    }

    public function banGet(string $subject): array|false|null
    {
        return $this->guard(fn () => $this->inner->banGet($subject), null); // null = tidak ada di cache: BanList membaca tabel
    }

    public function banPut(string $subject, array|false $entry, int $ttl): void
    {
        $this->guard(fn () => $this->inner->banPut($subject, $entry, $ttl), null);
    }

    public function banForget(string $subject): void
    {
        $this->guard(fn () => $this->inner->banForget($subject), null);
    }

    public function rangesGet(): ?array
    {
        return $this->guard(fn () => $this->inner->rangesGet(), null);
    }

    public function rangesPut(array $ranges, int $ttl): void
    {
        $this->guard(fn () => $this->inner->rangesPut($ranges, $ttl), null);
    }

    public function rangesForget(): void
    {
        $this->guard(fn () => $this->inner->rangesForget(), null);
    }

    public function hit(string $subject, int $window): int
    {
        return $this->guard(fn () => $this->inner->hit($subject, $window), 0);
    }

    public function count(string $key, int $ttl, int $by = 1): void
    {
        $this->guard(fn () => $this->inner->count($key, $ttl, $by), null);
    }

    public function counts(array $keys): array
    {
        return $this->guard(fn () => $this->inner->counts($keys), array_fill_keys($keys, 0));
    }

    /**
     * Store mati, atau store dalam tanpa ClaimStore: anggap kunci berhasil diambil, sehingga ban tetap dijatuhkan seperti
     * sebelum ada claim (yang hilang hanya pencegahan ban ganda pada request paralel). Selama store mati reputasi
     * bernilai 0, jadi jarang terpanggil.
     */
    public function claim(string $key, int $ttl): bool
    {
        $inner = $this->inner;

        return $inner instanceof ClaimStore ? $this->guard(fn () => $inner->claim($key, $ttl), true) : true;
    }

    public function claimed(string $key): bool
    {
        $inner = $this->inner;

        return $inner instanceof ClaimStore && $this->guard(fn () => $inner->claimed($key), false);
    }

    public function release(string $key): void
    {
        $inner = $this->inner;
        if ($inner instanceof ClaimStore) {
            $this->guard(fn () => $inner->release($key), null);
        }
    }

    public function driver(): string
    {
        return $this->inner->driver();
    }

    /**
     * @template T
     * @param \Closure(): T $call
     * @param T $fallback
     * @return T
     */
    private function guard(\Closure $call, mixed $fallback): mixed
    {
        if (self::$downUntil > microtime(true)) {
            return $fallback;
        }
        try {
            return $call();
        } catch (\Throwable $e) {
            self::$downUntil = microtime(true) + self::RETRY_SECONDS;
            if (! self::$reported) {
                self::$reported = true;
                report(new \RuntimeException(
                    'waffle: state store ('.$this->inner->driver().') tidak bisa dipakai; rate limit, reputasi dan statistik '
                    .'berhenti sementara, deteksi dan ban dari database tetap berjalan: '.$e->getMessage(), 0, $e,
                ));
            }

            return $fallback;
        }
    }
}
