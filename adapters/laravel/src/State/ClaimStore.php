<?php

namespace Waffle\Laravel\State;

/**
 * Kunci sekali-ambil yang atomik di atas state store. Dipisah dari StateStore supaya implementasi StateStore buatan
 * sendiri tetap berjalan tanpa perubahan: tanpa ClaimStore, Firewall kembali ke perilaku lama (setiap request yang
 * melewati ambang mem-ban, tanpa ban simulasi di shadow). CacheState, RedisState dan FailSafeState mengimplementasikannya.
 */
interface ClaimStore
{
    /**
     * Ambil kunci $key selama $ttl detik: true hanya untuk SATU pemanggil di antara request paralel, false bila kunci
     * sudah dipegang. Dipakai agar satu ledakan request paralel menghasilkan satu ban, bukan satu per request.
     */
    public function claim(string $key, int $ttl): bool;

    /** Apakah kunci $key sedang dipegang (belum kedaluwarsa). */
    public function claimed(string $key): bool;

    public function release(string $key): void;
}
