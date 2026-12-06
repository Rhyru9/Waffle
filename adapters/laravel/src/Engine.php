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
 */
final class Engine
{
    private ?Inspector $inspector = null;

    private ?array $pack = null;

    public function __construct(private string $rulesPath, private string $compiledPath)
    {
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
        if (is_file($this->compiledPath)) {
            $cached = require $this->compiledPath;
            if (is_array($cached) && ($cached['key'] ?? null) === $key) {
                return $this->pack = $cached['pack'];
            }
        }

        return $this->pack = $this->compile($key);
    }

    /** Verifikasi + kompilasi penuh, lalu tulis cache secara atomik. */
    public function compile(?string $key = null): array
    {
        $key ??= $this->cacheKey();
        $pack = Loader::load($this->rulesPath);
        $dir = dirname($this->compiledPath);
        if (is_dir($dir) && is_writable($dir)) {
            $tmp = $this->compiledPath.'.'.bin2hex(random_bytes(4)).'.tmp';
            file_put_contents($tmp, '<?php return '.var_export(['key' => $key, 'pack' => $pack], true).";\n");
            rename($tmp, $this->compiledPath);
            if (function_exists('opcache_invalidate')) {
                @opcache_invalidate($this->compiledPath, true);
            }
        }
        $this->pack = $pack;
        $this->inspector = null;

        return $pack;
    }

    public function clear(): void
    {
        if (is_file($this->compiledPath)) {
            unlink($this->compiledPath);
        }
        $this->pack = null;
        $this->inspector = null;
    }

    private function cacheKey(): string
    {
        $integrity = $this->rulesPath.'/integrity.json';
        if (! is_file($integrity)) {
            throw new \RuntimeException("paket aturan tidak ditemukan: {$integrity}");
        }
        $src = $this->rulesPath.'/engines/php/src';
        // integrity.json kecil (±1 KB) dan mengunci isi paket; kode mesin cukup dicek lewat stat (murah, per request).
        $parts = [hash_file('sha256', $integrity)];
        foreach (['Py/Dialect.php', 'Py/Data.php', 'Pack/Loader.php', 'V3/Score.php'] as $file) {
            $parts[] = is_file("$src/$file") ? filesize("$src/$file").':'.filemtime("$src/$file") : '-';
        }

        return hash('sha256', implode('|', $parts));
    }
}
