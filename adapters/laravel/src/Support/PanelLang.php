<?php

namespace Waffle\Laravel\Support;

use Illuminate\Http\Request;

/**
 * Bahasa panel pengelola (id, en, zh, ru).
 *
 * Urutan: pilihan pengelola di panel (cookie waffle_locale)  ->  waffle.panel.locale (WAFFLE_PANEL_LOCALE) bila bukan
 * "auto"  ->  Accept-Language browser  ->  app.locale  ->  en.
 * Teks ada di resources/lang/{locale}/panel.php dan dapat ditimpa di lang/vendor/waffle/{locale}/panel.php.
 */
final class PanelLang
{
    public const LOCALES = ['id' => 'Bahasa Indonesia', 'en' => 'English', 'zh' => '中文', 'ru' => 'Русский'];

    public const COOKIE = 'waffle_locale';

    /** Bahasa untuk request ini. */
    public static function locale(?Request $request = null): string
    {
        $request ??= request();
        // Dihitung sekali per request (composer view dipanggil untuk tiap partial).
        if (self::$memo !== null && self::$memo[0] === $request) {
            return self::$memo[1];
        }
        $locale = self::resolve($request);
        self::$memo = [$request, $locale];

        return $locale;
    }

    /** @var array{0:Request,1:string}|null */
    private static ?array $memo = null;

    /** Lupakan hasil cache (untuk tes atau setelah config berubah). */
    public static function flush(): void
    {
        self::$memo = null;
    }

    private static function resolve(Request $request): string
    {
        $chosen = self::pick($request->cookie(self::COOKIE));
        if ($chosen !== null) {
            return $chosen;
        }
        $fixed = self::pick(config('waffle.panel.locale', 'auto'));
        if ($fixed !== null) {
            return $fixed;
        }
        foreach ($request->getLanguages() as $tag) {
            if (($primary = self::pick($tag)) !== null) {
                return $primary;
            }
        }

        return self::pick(config('app.locale')) ?? 'en';
    }

    /** Kode bahasa yang didukung dari tag apa pun (zh-CN, ru_RU, EN), atau null. */
    public static function pick(mixed $tag): ?string
    {
        if (! is_string($tag) || $tag === '') {
            return null;
        }
        $primary = strtolower((string) strtok($tag, '_-'));

        return array_key_exists($primary, self::LOCALES) ? $primary : null;
    }

    public static function t(string $key, array $replace = [], ?string $locale = null): string
    {
        return (string) trans('waffle::panel.'.$key, $replace, $locale ?? self::locale());
    }

    /** Angka dengan pemisah ribuan/desimal sesuai bahasa: 1.234,5 (id), 1,234.5 (en, zh), 1 234,5 (ru). */
    public static function num(float|int|string|null $value, int $decimals = 0, ?string $locale = null): string
    {
        [$dec, $thousands] = match ($locale ?? self::locale()) {
            'id' => [',', '.'],
            'ru' => [',', "\u{202F}"],
            default => ['.', ','],
        };

        return number_format((float) $value, $decimals, $dec, $thousands);
    }

    /** Pemisah desimal (untuk singkatan 1,2K / 1.2K). */
    public static function decimal(?string $locale = null): string
    {
        return in_array($locale ?? self::locale(), ['id', 'ru'], true) ? ',' : '.';
    }

    /** Tag BCP 47 untuk atribut lang dan Intl di JavaScript. */
    public static function html(?string $locale = null): string
    {
        return ['id' => 'id', 'en' => 'en', 'zh' => 'zh-Hans', 'ru' => 'ru'][$locale ?? self::locale()];
    }

    public static function intl(?string $locale = null): string
    {
        return ['id' => 'id-ID', 'en' => 'en-US', 'zh' => 'zh-CN', 'ru' => 'ru-RU'][$locale ?? self::locale()];
    }

    /** Locale Carbon untuk diffForHumans dan translatedFormat. */
    public static function carbon(?string $locale = null): string
    {
        return ['id' => 'id', 'en' => 'en', 'zh' => 'zh_CN', 'ru' => 'ru'][$locale ?? self::locale()];
    }
}
