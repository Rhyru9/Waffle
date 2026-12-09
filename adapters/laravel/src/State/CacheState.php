<?php

namespace Waffle\Laravel\State;

use Illuminate\Contracts\Cache\Repository as Cache;

/**
 * State di atas cache Laravel (file, database, memcached, array). Portabel, tetapi reputasi tidak atomik:
 * request paralel dari subjek yang sama bisa kehilangan sebagian poin (ban sedikit terlambat, tidak salah sasaran).
 * Untuk produksi pakai RedisState.
 */
final class CacheState implements StateStore
{
    public function __construct(private Cache $cache)
    {
    }

    public function reputationAdd(string $subject, float $points, int $halfLife): float
    {
        $value = $this->reputation($subject, $halfLife) + $points;
        $this->cache->put('waffle:rep:'.$subject, ['p' => $value, 't' => microtime(true)], $halfLife * 10);

        return $value;
    }

    public function reputation(string $subject, int $halfLife): float
    {
        $e = $this->cache->get('waffle:rep:'.$subject);
        if (! is_array($e)) {
            return 0.0;
        }

        return (float) $e['p'] * 0.5 ** (max(0.0, microtime(true) - (float) $e['t']) / max(1, $halfLife));
    }

    public function reputationReset(string $subject): void
    {
        $this->cache->forget('waffle:rep:'.$subject);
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
        $key = 'waffle:rate:'.$subject.':'.intdiv(time(), $window);
        $this->cache->add($key, 0, $window + 1);

        return (int) $this->cache->increment($key);
    }

    public function count(string $key, int $ttl, int $by = 1): void
    {
        $this->cache->add('waffle:'.$key, 0, $ttl);
        $this->cache->increment('waffle:'.$key, $by);
    }

    /**
     * Store yang increment-nya mahal atau tidak atomik: database (transaksi + SELECT ... FOR UPDATE pada satu baris yang
     * sama untuk semua request) dan file (baca-tulis tanpa kunci). Penghitung request dicuplik di store seperti ini.
     */
    public function costlyIncrement(): bool
    {
        $store = $this->cache instanceof \Illuminate\Cache\Repository ? $this->cache->getStore() : null;

        return $store instanceof \Illuminate\Cache\DatabaseStore || $store instanceof \Illuminate\Cache\FileStore;
    }

    public function counts(array $keys): array
    {
        $out = [];
        foreach ($keys as $k) {
            $out[$k] = (int) $this->cache->get('waffle:'.$k, 0);
        }

        return $out;
    }

    public function driver(): string
    {
        return 'cache';
    }
}
