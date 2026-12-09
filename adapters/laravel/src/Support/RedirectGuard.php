<?php

namespace Waffle\Laravel\Support;

use Illuminate\Http\Request;
use Illuminate\Support\Str;

/**
 * Open redirect ke host lain. Aturan mesin hanya mengenali bentuk yang mencurigakan dari teksnya (//evil, /\evil,
 * javascript:); URL absolut biasa (https://evil.example) tidak bisa dibedakan dari tautan sah tanpa tahu host
 * aplikasi. Di sini host itu diketahui, jadi parameter redirect yang menunjuk ke host lain ditandai atau diblokir.
 *
 * URL dibaca seperti peramban membacanya: tab/CR/LF dibuang di mana pun, karakter kontrol dan spasi di ujung dibuang,
 * "\" sama dengan "/", "http:evil", "http:/evil" dan "///evil" menuju host evil, userinfo (app@evil) dan port dibuang,
 * titik di ujung host dibuang, persen di host di-decode, host Unicode diubah ke punycode (bila ext-intl ada).
 *
 * Host yang diizinkan: host request ini (aman: korban yang mengklik tautan mengirim Host asli), host APP_URL, dan
 * redirect.allowed_hosts ("*.example.com" = subdomain saja, dipisah di titik).
 */
final class RedirectGuard
{
    /**
     * Nama parameter (huruf kecil, tanpa _ dan -) yang berisi tujuan redirect setelah aksi. Sengaja TIDAK termasuk
     * url, uri, target, callback dan redirect_uri: nilainya sering sah menunjuk ke luar (formulir tautan, webhook,
     * OAuth tempat aplikasi menjadi server otorisasi dan redirect_uri adalah aplikasi klien).
     */
    public const PARAMS = ['next', 'redirect', 'redirectto', 'redirecturl', 'return', 'returnto', 'returnurl',
        'returnpath', 'continue', 'dest', 'destination', 'goto', 'forward', 'back'];

    /** @var list<string> */
    private array $params;

    /** @var list<string> */
    private array $allowed;

    /**
     * @param array<string,mixed> $config waffle.redirect
     * @param list<string> $ownHosts host aplikasi (host request, host APP_URL)
     */
    public function __construct(private array $config, array $ownHosts)
    {
        $params = is_array($config['params'] ?? null) ? $config['params'] : self::PARAMS;
        $this->params = array_values(array_map(fn ($p) => self::key((string) $p), $params));
        $allowed = is_array($config['allowed_hosts'] ?? null) ? $config['allowed_hosts'] : [];
        $this->allowed = array_values(array_filter(array_map(
            fn ($h) => self::normalizeHost((string) $h),
            array_merge($ownHosts, $allowed),
        )));
    }

    public function excludes(string $path): bool
    {
        $paths = $this->config['except_paths'] ?? [];

        return $paths !== [] && Str::is($paths, ltrim($path, '/'));
    }

    /**
     * Parameter redirect yang menunjuk ke host lain.
     *
     * @return list<array{location:string,name:string,value:string,host:string}>
     */
    public function inspect(Request $request): array
    {
        $hits = [];
        $sources = ['query' => $request->query->all(), 'body' => $request->isJson() ? $request->json()->all() : $request->request->all()];
        foreach ($sources as $location => $data) {
            foreach ($this->fields($data, '', 0) as [$name, $value]) {
                if (($host = $this->offsiteHost($value)) !== null) {
                    $hits[] = ['location' => $location, 'name' => $name, 'value' => $value, 'host' => $host];
                }
            }
        }

        return $hits;
    }

    /** Host tujuan bila nilai ini membawa peramban ke host yang tidak diizinkan, selain itu null. */
    public function offsiteHost(string $value): ?string
    {
        $host = self::target($value);
        if ($host === null || $host === '') {
            return null;
        }

        return $this->allows($host) ? null : $host;
    }

    /**
     * Host yang dituju nilai ini bila nilai itu absolut (http/https) atau protocol-relative, selain itu null
     * (path relatif, skema lain: javascript: dan data: urusan aturan mesin).
     */
    public static function target(string $value): ?string
    {
        $v = str_replace(["\t", "\n", "\r"], '', $value);
        $v = trim($v, "\x00..\x20");
        $v = str_replace('\\', '/', $v);
        if (preg_match('/^([a-z][a-z0-9+.\-]*):/i', $v, $m) === 1) {
            if (! in_array(strtolower($m[1]), ['http', 'https'], true)) {
                return null;
            }
            $rest = ltrim(substr($v, strlen($m[0])), '/');
        } elseif (str_starts_with($v, '//')) {
            $rest = ltrim($v, '/');
        } else {
            return null;
        }
        $authority = (string) preg_split('/[\/?#]/', $rest, 2)[0];
        if (($at = strrpos($authority, '@')) !== false) {
            $authority = substr($authority, $at + 1);
        }

        return self::normalizeHost($authority);
    }

    /** Host dalam bentuk pembanding: huruf kecil, tanpa port dan titik di ujung, persen di-decode, punycode. */
    public static function normalizeHost(string $host): string
    {
        $host = trim($host);
        if (str_contains($host, '://')) {
            $host = (string) parse_url($host, PHP_URL_HOST); // entri seperti "https://shop.example" di allowed_hosts
        }
        if (str_starts_with($host, '[')) {
            $end = strpos($host, ']');
            $host = $end === false ? $host : substr($host, 0, $end + 1);
        } else {
            $host = (string) preg_replace('/:[0-9]*$/', '', $host);
        }
        $host = strtolower(rtrim(rawurldecode($host), '.'));
        if ($host !== '' && preg_match('/[^\x00-\x7f]/', $host) === 1 && function_exists('idn_to_ascii')) {
            $ascii = idn_to_ascii($host, IDNA_NONTRANSITIONAL_TO_ASCII, INTL_IDNA_VARIANT_UTS46);
            if (is_string($ascii) && $ascii !== '') {
                $host = strtolower(rtrim($ascii, '.'));
            }
        }

        return $host;
    }

    private function allows(string $host): bool
    {
        foreach ($this->allowed as $entry) {
            if (str_starts_with($entry, '*.')) {
                if (str_ends_with($host, substr($entry, 1)) && strlen($host) > strlen($entry) - 1) {
                    return true;
                }
            } elseif ($host === $entry) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param array<mixed> $data
     * @return \Generator<array{0:string,1:string}>
     */
    private function fields(array $data, string $prefix, int $depth): \Generator
    {
        if ($depth > 16) {
            return;
        }
        foreach ($data as $key => $value) {
            $name = $prefix === '' ? (string) $key : $prefix.'.'.$key;
            if (is_array($value)) {
                yield from $this->fields($value, $name, $depth + 1);
            } elseif (is_string($value) && in_array(self::key((string) $key), $this->params, true)) {
                yield [$name, $value];
            }
        }
    }

    private static function key(string $name): string
    {
        return str_replace(['_', '-'], '', strtolower(trim($name)));
    }
}
