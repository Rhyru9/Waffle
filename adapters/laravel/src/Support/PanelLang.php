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

    /** Lokasi temuan (path, query, body, file, cookie, header, request) dalam bahasa panel; lokasi lain apa adanya. */
    public static function location(?string $location, ?string $locale = null): string
    {
        return self::known('loc', (string) $location, $locale);
    }

    /** Sumber IP klien: remote_addr dan spoofed diterjemahkan, nama header (x-forwarded-for, ...) apa adanya. */
    public static function ipSource(?string $source, ?string $locale = null): string
    {
        return self::known('ip_src', $source ?? 'remote_addr', $locale);
    }

    /**
     * Alasan ban/blokir dalam bahasa panel. Firewall menyimpan alasan sebagai teks Indonesia di waffle_bans.reason
     * ("reputasi 15.2: sqli skor 6 pada query:id"), dan ban manual dari panel disimpan dalam bahasa admin yang
     * membuatnya. Bentuk-bentuk itu dikenali dan ditulis ulang, juga untuk data lama; teks lain (alasan yang ditulis
     * admin, waffle:ban --reason) ditampilkan apa adanya. Hasilnya teks biasa: escape tetap tugas pemanggil.
     */
    public static function reason(?string $reason, ?string $locale = null): string
    {
        $locale ??= self::locale();
        $reason = (string) $reason;
        if (preg_match('/^reputasi (-?\d+)(?:\.(\d+))?: (.*)$/s', $reason, $m) === 1) {
            $rep = self::num((float) ($m[1].'.'.($m[2] ?: '0')), strlen($m[2]), $locale);

            return self::t('reason.reputation', ['rep' => $rep, 'why' => self::reasonPart($m[3], $locale)], $locale);
        }

        return self::reasonPart($reason, $locale);
    }

    private static function reasonPart(string $reason, string $locale): string
    {
        $where = fn (string $location, string $param): string => $param === '' || $param === $location
            ? self::location($location, $locale)
            : self::t('reason.where', ['param' => $param, 'loc' => self::location($location, $locale)], $locale);
        // Nama lokasi dari Extractor dan guard; nama parameter (bebas, dari klien) selalu bagian terakhir.
        $at = ' pada (path|query|body|file|cookie|header|request):(.*)$/s';
        $fixed = [
            'mesin gagal memeriksa nilai (fail-closed)' => 'error', 'nilai melebihi batas ukuran' => 'oversize',
            'melewati rate limit' => 'rate', 'batas inspeksi' => 'limit',
        ];

        return match (true) {
            preg_match('/^ip di-ban: (.*)$/s', $reason, $m) === 1 => self::t('reason.banned', ['why' => self::reason($m[1], $locale)], $locale),
            preg_match('/^([a-z]+) skor (\d+)'.$at, $reason, $m) === 1 => self::t('reason.score_at', ['class' => $m[1], 'score' => $m[2], 'where' => $where($m[3], $m[4])], $locale),
            preg_match('/^upload (\S+)'.$at, $reason, $m) === 1 => self::t('reason.upload', ['rule' => $m[1], 'where' => $where($m[2], $m[3])], $locale),
            preg_match('/^redirect ke host lain'.$at, $reason, $m) === 1 => self::t('reason.redirect', ['where' => $where($m[1], $m[2])], $locale),
            preg_match('/^([a-z]+) skor (\d+)$/', $reason, $m) === 1 => self::t('reason.score', ['class' => $m[1], 'score' => $m[2]], $locale),
            isset($fixed[$reason]) => self::t('reason.'.$fixed[$reason], [], $locale),
            default => self::manualReason($reason, $locale),
        };
    }

    /** Ban manual dari panel ("manual dari event #12", "manual from panel"), disimpan dalam bahasa mana pun. */
    private static function manualReason(string $reason, string $locale): string
    {
        if ($reason === 'manual') {
            return self::t('bans.source.manual', [], $locale); // bawaan waffle:ban tanpa --reason
        }
        foreach (array_keys(self::LOCALES) as $from) {
            if ($reason === self::t('bans.reason_panel', [], $from)) {
                return self::t('bans.reason_panel', [], $locale);
            }
            $template = self::t('event.ban_reason', [], $from);
            if (! str_contains($template, ':id')) {
                continue;
            }
            $pattern = '/^'.str_replace(preg_quote(':id', '/'), '(\d+)', preg_quote($template, '/')).'$/u';
            if (preg_match($pattern, $reason, $m) === 1) {
                return self::t('event.ban_reason', ['id' => $m[1]], $locale);
            }
        }

        return $reason;
    }

    private static function known(string $group, string $value, ?string $locale): string
    {
        $locale ??= self::locale();
        $key = 'waffle::panel.'.$group.'.'.$value;

        return preg_match('/^[a-z_]+$/', $value) === 1 && trans()->has($key, $locale, false) ? (string) trans($key, [], $locale) : $value;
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
