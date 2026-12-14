<?php

namespace Waffle\Laravel\State;

use Illuminate\Redis\Connections\Connection;

/**
 * State di Redis. Reputasi dihitung di dalam Redis oleh satu skrip Lua (baca, luruhkan, tambah, tulis dalam satu
 * langkah atomik), jadi request paralel dari satu IP tidak saling menimpa. Waktu diambil dari jam Redis (TIME),
 * bukan jam tiap server aplikasi, supaya peluruhan konsisten di belakang load balancer.
 *
 * Bekerja dengan phpredis dan predis. Kunci memakai awalan sendiri (waffle:) di samping prefix koneksi Laravel.
 */
final class RedisState implements StateStore, ClaimStore
{
    private const REP_ADD = <<<'LUA'
local t = redis.call('TIME')
local now = tonumber(t[1]) + tonumber(t[2]) / 1000000
local hl = tonumber(ARGV[1])
local add = tonumber(ARGV[2])
local v = redis.call('HMGET', KEYS[1], 'p', 't')
local p = 0
if v[1] then
  p = tonumber(v[1]) * math.pow(0.5, math.max(0, now - tonumber(v[2])) / hl)
end
p = p + add
redis.call('HSET', KEYS[1], 'p', string.format('%.6f', p), 't', string.format('%.6f', now))
redis.call('EXPIRE', KEYS[1], math.ceil(hl * 10))
return string.format('%.6f', p)
LUA;

    private const REP_GET = <<<'LUA'
local v = redis.call('HMGET', KEYS[1], 'p', 't')
if not v[1] then return '0' end
local t = redis.call('TIME')
local now = tonumber(t[1]) + tonumber(t[2]) / 1000000
return string.format('%.6f', tonumber(v[1]) * math.pow(0.5, math.max(0, now - tonumber(v[2])) / tonumber(ARGV[1])))
LUA;

    // INCR + EXPIRE pada hit pertama, atomik: kunci jendela tidak pernah tertinggal tanpa TTL.
    private const HIT = <<<'LUA'
local n = redis.call('INCR', KEYS[1])
if n == 1 then redis.call('EXPIRE', KEYS[1], tonumber(ARGV[1])) end
return n
LUA;

    // INCRBY + EXPIRE saat kunci baru dibuat, atomik.
    private const COUNT = <<<'LUA'
local n = redis.call('INCRBY', KEYS[1], tonumber(ARGV[2]))
if n == tonumber(ARGV[2]) then redis.call('EXPIRE', KEYS[1], tonumber(ARGV[1])) end
return n
LUA;

    // SET NX EX: atomik; mengembalikan 1 hanya bila kunci baru dibuat.
    private const CLAIM = <<<'LUA'
if redis.call('SET', KEYS[1], '1', 'EX', tonumber(ARGV[1]), 'NX') then return 1 end
return 0
LUA;

    public function __construct(private Connection $redis)
    {
    }

    public function reputationAdd(string $subject, float $points, int $halfLife): float
    {
        return (float) $this->redis->eval(self::REP_ADD, 1, 'waffle:rep:'.$subject, max(1, $halfLife), $points);
    }

    public function reputation(string $subject, int $halfLife): float
    {
        return (float) $this->redis->eval(self::REP_GET, 1, 'waffle:rep:'.$subject, max(1, $halfLife));
    }

    public function reputationReset(string $subject): void
    {
        $this->redis->del('waffle:rep:'.$subject);
    }

    public function banGet(string $subject): array|false|null
    {
        $raw = $this->redis->get('waffle:ban:'.$subject);
        if ($raw === null || $raw === false) {
            return null;
        }
        $v = json_decode($raw, true);

        return is_array($v) ? $v : false;
    }

    public function banPut(string $subject, array|false $entry, int $ttl): void
    {
        $this->redis->setex('waffle:ban:'.$subject, max(1, $ttl), $entry === false ? '0' : json_encode($entry));
    }

    public function banForget(string $subject): void
    {
        $this->redis->del('waffle:ban:'.$subject);
    }

    public function rangesGet(): ?array
    {
        $raw = $this->redis->get('waffle:ban-ranges');
        $v = is_string($raw) ? json_decode($raw, true) : null;

        return is_array($v) ? $v : null;
    }

    public function rangesPut(array $ranges, int $ttl): void
    {
        $this->redis->setex('waffle:ban-ranges', max(1, $ttl), json_encode($ranges));
    }

    public function rangesForget(): void
    {
        $this->redis->del('waffle:ban-ranges');
    }

    public function hit(string $subject, int $window): int
    {
        return (int) $this->redis->eval(self::HIT, 1, 'waffle:rate:'.$subject.':'.intdiv(time(), $window), $window + 1);
    }

    public function count(string $key, int $ttl, int $by = 1): void
    {
        $this->redis->eval(self::COUNT, 1, 'waffle:'.$key, $ttl, $by);
    }

    public function counts(array $keys): array
    {
        if ($keys === []) {
            return [];
        }
        $values = $this->redis->mget(array_map(fn ($k) => 'waffle:'.$k, $keys));
        $out = [];
        foreach (array_values($keys) as $i => $k) {
            $out[$k] = (int) ($values[$i] ?? 0);
        }

        return $out;
    }

    public function claim(string $key, int $ttl): bool
    {
        return (int) $this->redis->eval(self::CLAIM, 1, 'waffle:claim:'.$key, max(1, $ttl)) === 1;
    }

    public function claimed(string $key): bool
    {
        return (int) $this->redis->exists('waffle:claim:'.$key) > 0;
    }

    public function release(string $key): void
    {
        $this->redis->del('waffle:claim:'.$key);
    }

    public function driver(): string
    {
        return 'redis';
    }
}
