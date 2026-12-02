<?php

namespace Wafer\Laravel\State;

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
        $this->cache->put('wafer:rep:'.$subject, ['p' => $value, 't' => microtime(true)], $halfLife * 10);

        return $value;
    }

    public function reputation(string $subject, int $halfLife): float
    {
        $e = $this->cache->get('wafer:rep:'.$subject);
        if (! is_array($e)) {
            return 0.0;
        }

        return (float) $e['p'] * 0.5 ** (max(0.0, microtime(true) - (float) $e['t']) / max(1, $halfLife));
    }

    public function reputationReset(string $subject): void
    {
        $this->cache->forget('wafer:rep:'.$subject);
    }

    public function banGet(string $subject): array|false|null
    {
        $v = $this->cache->get('wafer:ban:'.$subject);

        return is_array($v) || $v === false ? $v : null;
    }

    public function banPut(string $subject, array|false $entry, int $ttl): void
    {
        $this->cache->put('wafer:ban:'.$subject, $entry, max(1, $ttl));
    }

    public function banForget(string $subject): void
    {
        $this->cache->forget('wafer:ban:'.$subject);
    }

    public function rangesGet(): ?array
    {
        $v = $this->cache->get('wafer:ban-ranges');

        return is_array($v) ? $v : null;
    }

    public function rangesPut(array $ranges, int $ttl): void
    {
        $this->cache->put('wafer:ban-ranges', $ranges, $ttl);
    }

    public function rangesForget(): void
    {
        $this->cache->forget('wafer:ban-ranges');
    }

    public function hit(string $subject, int $window): int
    {
        $key = 'wafer:rate:'.$subject.':'.intdiv(time(), $window);
        $this->cache->add($key, 0, $window + 1);

        return (int) $this->cache->increment($key);
    }

    public function count(string $key, int $ttl): void
    {
        $this->cache->add('wafer:'.$key, 0, $ttl);
        $this->cache->increment('wafer:'.$key);
    }

    public function counts(array $keys): array
    {
        $out = [];
        foreach ($keys as $k) {
            $out[$k] = (int) $this->cache->get('wafer:'.$k, 0);
        }

        return $out;
    }

    public function driver(): string
    {
        return 'cache';
    }
}
