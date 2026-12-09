<?php

namespace Waffle\Laravel\Support;

use Waffle\Laravel\State\StateStore;

/**
 * Penghitung per jam: requests, flagged, blocked. Event detail ada di tabel waffle_events; penghitung ini untuk volume
 * (request bersih tidak ditulis ke database). Disimpan 8 hari.
 *
 * Penghitung "requests" ditulis di setiap request. Di store yang increment-nya mahal (cache database: transaksi dan kunci
 * baris yang sama untuk semua request; cache file: tanpa kunci) ia dicuplik: rata-rata satu dari $sample request menambah
 * $sample, sehingga jumlahnya perkiraan. flagged dan blocked selalu tepat.
 */
final class Stats
{
    public const COUNTERS = ['requests', 'flagged', 'blocked'];

    private const TTL = 691200;

    /** Cuplikan penghitung request di cache database/file: satu dari sepuluh request menulis. */
    public const COSTLY_SAMPLE = 10;

    public function __construct(private StateStore $state, private int $sample = 1)
    {
    }

    public function hit(string $counter, ?int $at = null): void
    {
        $by = 1;
        if ($counter === 'requests' && $this->sample > 1) {
            if (random_int(1, $this->sample) !== 1) {
                return;
            }
            $by = $this->sample;
        }
        $this->state->count($this->key($counter, $at ?? time()), self::TTL, $by);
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
