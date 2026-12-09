<?php

namespace Waffle\Laravel;

use Waffle\Inspector;
use Waffle\Pack\Loader;

/**
 * Memegang mesin waffle/rules untuk satu proses. Pack terkompilasi disimpan sebagai file PHP (dibaca lewat opcache),
 * karena Loader::load() memverifikasi hash dan mengompilasi 159 pola (±160 ms) — terlalu mahal untuk setiap request.
 *
 * Kunci cache = sha256 integrity.json + sidik jari kode penerjemah regex. Bila paket aturan atau mesinnya berubah,
 * kunci berubah dan pack dikompilasi ulang (dengan verifikasi integritas penuh).
 *
 * Bila compiled_path tidak bisa ditulis (bootstrap/cache read-only), cache ditulis ke $fallbackPath (storage/framework,
 * yang memang harus bisa ditulis Laravel). Bukan folder temp sistem: path yang bisa ditebak di sana bisa diisi file PHP
 * oleh pengguna lain di server yang sama, dan file ini di-require. Bila keduanya gagal, setiap request mengompilasi ulang
 * (±160 ms); itu dilaporkan sekali per proses, dan waffle:cache gagal.
 */
final class Engine
{
    private const CACHE_FORMAT = 2;

    private ?Inspector $inspector = null;

    private ?array $pack = null;

    /** Path tempat cache terakhir berhasil ditulis atau dibaca, null bila belum ada. */
    private ?string $cachedPath = null;

    private static bool $reported = false;

    public function __construct(private string $rulesPath, private string $compiledPath, private ?string $fallbackPath = null)
    {
    }

    public function cachedPath(): ?string
    {
        return $this->cachedPath;
    }

    public static function defaultRulesPath(): string
    {
        return dirname((new \ReflectionClass(Inspector::class))->getFileName(), 4);
    }

    public function inspector(): Inspector
    {
        return $this->inspector ??= new Inspector($this->pack());
    }

    public function threshold(): int
    {
        return (int) $this->pack()['threshold'];
    }

    public function version(): string
    {
        return (string) $this->pack()['version'];
    }

    public function rulesPath(): string
    {
        return $this->rulesPath;
    }

    public function compiledPath(): string
    {
        return $this->compiledPath;
    }

    /** @return list<array{class:string,score:int,rules:list<string>,families:list<string>}> kelas dengan skor > 0, skor tertinggi dulu */
    public function score(string $param, string $value): array
    {
        $hits = array_values(array_filter(
            $this->inspector()->scoreClasses($param, $value),
            fn (array $c) => $c['score'] > 0,
        ));
        // usort stabil sejak PHP 8: kelas dengan skor sama tetap dalam urutan paket (pemecah seri v3).
        usort($hits, fn (array $a, array $b) => $b['score'] <=> $a['score']);

        return $hits;
    }

    /** @return array<string,mixed> */
    public function pack(): array
    {
        if ($this->pack !== null) {
            return $this->pack;
        }
        $key = $this->cacheKey();
        foreach ($this->paths() as $path) {
            if (is_file($path)) {
                $cached = require $path;
                if (is_array($cached) && ($cached['key'] ?? null) === $key) {
                    $this->cachedPath = $path;

                    return $this->pack = $cached['pack'];
                }
            }
        }

        return $this->pack = $this->compile($key);
    }

    /** Verifikasi + kompilasi penuh, lalu tulis cache secara atomik. */
    public function compile(?string $key = null): array
    {
        $key ??= $this->cacheKey();
        $pack = Loader::load($this->rulesPath);
        $data = '<?php return '.var_export(['key' => $key, 'pack' => $pack], true).";\n";
        $this->cachedPath = null;
        foreach ($this->paths() as $path) {
            if ($this->write($path, $data)) {
                $this->cachedPath = $path;
                break;
            }
        }
        if ($this->cachedPath === null && ! self::$reported) {
            self::$reported = true;
            report(new \RuntimeException('waffle: cache paket aturan tidak bisa ditulis ('.implode(', ', $this->paths())
                .'); setiap request memverifikasi dan mengompilasi ulang paket (±160 ms). Jadikan folder itu bisa ditulis, '
                .'atau jalankan `php artisan waffle:cache` saat build.'));
        }
        $this->pack = $pack;
        $this->inspector = null;

        return $pack;
    }

    public function clear(): void
    {
        foreach ($this->paths() as $path) {
            if (is_file($path)) {
                @unlink($path);
            }
        }
        $this->cachedPath = null;
        $this->pack = null;
        $this->inspector = null;
    }

    /** @return list<string> */
    private function paths(): array
    {
        return array_values(array_unique(array_filter([$this->compiledPath, $this->fallbackPath])));
    }

    /** Tulis atomik; false bila folder tidak bisa ditulis atau rename ditolak. */
    private function write(string $path, string $data): bool
    {
        $dir = dirname($path);
        if (! is_dir($dir) || ! is_writable($dir)) {
            return false;
        }
        $tmp = $path.'.'.bin2hex(random_bytes(4)).'.tmp';
        // Windows can refuse the rename while another process has the target open. Keep the
        // compiled pack in memory for this process and drop the temp file instead of crashing.
        if (@file_put_contents($tmp, $data) === false || ! @rename($tmp, $path)) {
            @unlink($tmp);

            return false;
        }
        if (function_exists('opcache_invalidate')) {
            @opcache_invalidate($path, true);
        }

        return true;
    }

    private function cacheKey(): string
    {
        $integrity = $this->rulesPath.'/integrity.json';
        if (! is_file($integrity)) {
            throw new \RuntimeException("paket aturan tidak ditemukan: {$integrity}");
        }
        $src = $this->rulesPath.'/engines/php/src';
        // integrity.json kecil (±1 KB) dan mengunci isi paket; kode mesin cukup dicek lewat stat (murah, per request).
        // PHP/PCRE/bitness ikut masuk kunci: build Windows sering berbeda dari CI Linux, dan cache regex
        // tidak boleh dianggap setara hanya karena file paketnya sama.
        $parts = [
            'format:' . self::CACHE_FORMAT,
            'php:' . PHP_VERSION_ID,
            'bits:' . PHP_INT_SIZE,
            'pcre:' . PCRE_VERSION,
            'integrity:' . hash_file('sha256', $integrity),
        ];
        foreach (['Py/Dialect.php', 'Py/Data.php', 'Pack/Loader.php', 'V3/Score.php'] as $file) {
            $parts[] = is_file("$src/$file") ? filesize("$src/$file").':'.filemtime("$src/$file") : '-';
        }

        return hash('sha256', implode('|', $parts));
    }
}
