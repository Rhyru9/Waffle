<?php

namespace Waffle\Laravel\State;

/**
 * State cepat per subjek (IP atau jaringan /64) yang dibaca setiap request: reputasi, status ban, penghitung.
 * Sumber kebenaran ban tetap tabel waffle_bans; store ini hanya cache-nya.
 */
interface StateStore
{
    /** Tambah poin dengan peluruhan eksponensial dan kembalikan nilai baru. Harus atomik bila backend mendukung. */
    public function reputationAdd(string $subject, float $points, int $halfLife): float;

    public function reputation(string $subject, int $halfLife): float;

    public function reputationReset(string $subject): void;

    /** @return array|false|null array = ban aktif, false = diketahui tidak di-ban, null = tidak ada di cache */
    public function banGet(string $subject): array|false|null;

    public function banPut(string $subject, array|false $entry, int $ttl): void;

    public function banForget(string $subject): void;

    /** @return list<array{cidr:string,id:int,expires_at:?int,reason:string}>|null */
    public function rangesGet(): ?array;

    public function rangesPut(array $ranges, int $ttl): void;

    public function rangesForget(): void;

    /** Jendela tetap: tambah 1 dan kembalikan jumlah dalam jendela berjalan. */
    public function hit(string $subject, int $window): int;

    /** Tambah $by ke penghitung $key (dibuat dengan umur $ttl detik bila belum ada). */
    public function count(string $key, int $ttl, int $by = 1): void;

    /** @param list<string> $keys @return array<string,int> */
    public function counts(array $keys): array;

    public function driver(): string;
}
