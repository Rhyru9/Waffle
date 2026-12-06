<?php

namespace Waffle\Laravel\Support;

use Waffle\Laravel\State\StateStore;

/**
 * Penghitung per jam: requests, flagged, blocked. Event detail ada di tabel waffle_events; penghitung ini untuk volume
 * (request bersih tidak ditulis ke database). Disimpan 8 hari.
 */
final class Stats
{
    public const COUNTERS = ['requests', 'flagged', 'blocked'];

    private const TTL = 691200;

    public function __construct(private StateStore $state)
    {
    }

    public function hit(string $counter, ?int $at = null): void
    {
        $this->state->count($this->key($counter, $at ?? time()), self::TTL);
    }

    /** @return list<array{hour:int,requests:int,flagged:int,blocked:int}> dari yang terlama */
    public function hourly(int $hours = 24): array
    {
        $now = intdiv(time(), 3600) * 3600;
        $keys = [];
        for ($i = $hours - 1; $i >= 0; $i--) {
            foreach (self::COUNTERS as $c) {
                $keys[] = $this->key($c, $now - $i * 3600);
            }
        }
        $values = $this->state->counts($keys);
        $out = [];
        for ($i = $hours - 1; $i >= 0; $i--) {
            $hour = $now - $i * 3600;
            $row = ['hour' => $hour];
            foreach (self::COUNTERS as $c) {
                $row[$c] = $values[$this->key($c, $hour)] ?? 0;
            }
            $out[] = $row;
        }

        return $out;
    }

    private function key(string $counter, int $at): string
    {
        return 'stats:'.gmdate('YmdH', $at).':'.$counter;
    }
}
