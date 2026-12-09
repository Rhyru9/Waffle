<?php

namespace Waffle\Laravel\Support;

use DateTimeZone;
use Illuminate\Support\Carbon;

/**
 * Zona waktu tampilan panel.
 *
 * Kolom waktu ditulis dengan now(), yaitu dalam app.timezone; itu tidak diubah (anjuran Laravel: simpan dalam satu
 * zona, konversi saat ditampilkan). Panel mengonversi ke zona tampilan:
 *   waffle.panel.timezone (WAFFLE_TIMEZONE, lalu APP_TIMEZONE)  ->  app.timezone  ->  UTC
 *
 * Alasan tidak cukup memakai app.timezone: skeleton Laravel terbaru menulis 'timezone' => 'UTC' langsung di
 * config/app.php, sehingga APP_TIMEZONE di .env diabaikan aplikasi dan panel menampilkan jam UTC.
 */
final class PanelTime
{
    /** Zona tampilan panel; nama zona yang tidak dikenal dilewati, bukan menggagalkan halaman. */
    public static function zone(): string
    {
        $panel = config('waffle.panel.timezone');

        return self::valid($panel) ? $panel : self::storage();
    }

    /** Zona tempat kolom waktu ditulis (app.timezone). */
    public static function storage(): string
    {
        $app = config('app.timezone');

        return self::valid($app) ? $app : 'UTC';
    }

    /** Nilai kolom waktu dari database, sebagai waktu di zona panel. */
    public static function db(mixed $value): ?Carbon
    {
        if ($value === null || $value === '') {
            return null;
        }

        return Carbon::parse((string) $value, self::storage())->setTimezone(self::zone());
    }

    /** Unix timestamp sebagai waktu di zona panel. */
    public static function ts(int $timestamp): Carbon
    {
        return Carbon::createFromTimestamp($timestamp, self::zone());
    }

    /** Detik selisih zona panel terhadap UTC saat ini (untuk menyelaraskan batas jam/hari). */
    public static function offset(): int
    {
        $tz = new DateTimeZone(self::zone());

        return $tz->getOffset(new \DateTimeImmutable('now', $tz));
    }

    /** Mis. "Asia/Jakarta (UTC+07:00)". */
    public static function label(): string
    {
        return self::zone().' (UTC'.Carbon::now(self::zone())->format('P').')';
    }

    private static function valid(mixed $tz): bool
    {
        if (! is_string($tz) || $tz === '') {
            return false;
        }
        try {
            new DateTimeZone($tz);

            return true;
        } catch (\Exception) {
            return false;
        }
    }
}
