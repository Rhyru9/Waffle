<?php

namespace Waffle\Laravel\Support;

use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\File\UploadedFile;

/**
 * Upload berbahaya: file yang bisa dijalankan server atau dipakai untuk mengubah konfigurasinya.
 * Mesin aturan hanya melihat nama file sebagai teks dan sengaja tidak memblokir "shell.php" (?file=index.php wajar).
 * Di sini konteksnya pasti (memang upload), jadi nama dan isi diperiksa ketat:
 *   1. ekstensi terakhir ada di daftar blokir (atau tidak ada di allow_extensions bila diisi)
 *   2. nama dinormalkan seperti server membacanya: dipotong di NUL, ";" (IIS) dan ":" (NTFS ADS), "::$DATA" dan titik/spasi
 *      di ujung dibuang (Windows), path klien dibuang
 *   3. ekstensi di tengah yang dijalankan Apache dengan multi-ekstensi (shell.php.jpg)
 *   4. nama konfigurasi server: .htaccess, .user.ini, web.config
 *   5. isi: MIME hasil deteksi isi adalah PHP
 *   6. isi gambar (polyglot): penanda kode PHP atau stub Phar di dalam data gambar
 *   7. field nama file di body (uploader bertahap: resumableFilename, qqfilename, ...), karena file-nya disusun belakangan
 * Tidak dicakup: nama yang dibuat aplikasi dari input lain, isi arsip (zip), ekstensi khusus konfigurasi server,
 * dan file di atas scan_bytes hanya diperiksa bagian awal dan akhirnya.
 */
final class UploadGuard
{
    public const BLOCK_EXTENSIONS = [
        'php', 'php2', 'php3', 'php4', 'php5', 'php6', 'php7', 'php8', 'phtml', 'pht', 'phar', 'phps', 'pgif', 'inc',
        'asp', 'aspx', 'asa', 'ashx', 'asmx', 'jsp', 'jspx', 'war', 'cgi', 'pl', 'shtml',
    ];

    /** Ekstensi yang tetap dijalankan Apache walau bukan ekstensi terakhir (AddHandler / multi-ekstensi). */
    private const HANDLER_EXTENSIONS = ['php', 'php2', 'php3', 'php4', 'php5', 'php6', 'php7', 'php8', 'phtml', 'pht', 'phar', 'shtml', 'cgi'];

    private const SERVER_CONFIG = ['.htaccess', '.user.ini', 'web.config'];

    private const PHP_MIME = ['text/x-php', 'application/x-php', 'application/x-httpd-php', 'application/x-httpd-php-source'];

    private const IMAGE_EXTENSIONS = ['jpg', 'jpeg', 'jpe', 'png', 'gif', 'webp', 'bmp', 'ico', 'svg', 'tif', 'tiff', 'avif', 'heic'];

    /**
     * Penanda kode di dalam data gambar. Sengaja panjang: data gambar terkompresi hampir acak, jadi penanda pendek
     * seperti "<?=" saja muncul kebetulan di file sah. "<?=" hanya bila diikuti superglobal atau fungsi eksekusi.
     */
    private const POLYGLOT = '/<\?php[\s\/]|<\?=\s*(?:\$_(?:get|post|request|cookie|server|files)\b|`|(?:system|exec|passthru|shell_exec|popen|proc_open|eval|assert|include|require)\s*\()|__halt_compiler\s*\(\s*\)\s*;/i';

    /** Nama field (huruf kecil, tanpa _ dan -) yang berisi nama file dari uploader bertahap. */
    private const NAME_FIELDS = [
        'filename', 'originalname', 'originalfilename', 'clientfilename', 'clientoriginalname', 'uploadname',
        'uploadfilename', 'resumablefilename', 'qqfilename', 'flowfilename', 'dzfilename',
    ];

    /** Bagian akhir file yang ikut diperiksa bila file lebih besar dari scan_bytes. */
    private const TAIL_BYTES = 1048576;

    /** @param array<string,mixed> $config waffle.upload */
    public function __construct(private array $config)
    {
    }

    /**
     * Temuan untuk satu request.
     *
     * @return list<array{location:string,name:string,value:string,rule:string}>
     */
    public function inspect(Request $request): array
    {
        $hits = [];
        foreach ($this->files($request->files->all(), '') as [$name, $file]) {
            $original = (string) $file->getClientOriginalName();
            $rule = $this->checkName($original) ?? $this->checkContent($file, $original);
            if ($rule !== null) {
                $hits[] = ['location' => 'file', 'name' => $name, 'value' => $original, 'rule' => $rule];
            }
        }
        $body = $request->isJson() ? $request->json()->all() : $request->request->all();
        foreach ($this->nameFields($body, '', 0) as [$name, $value]) {
            if (($rule = $this->checkName($value)) !== null) {
                $hits[] = ['location' => 'body', 'name' => $name, 'value' => $value, 'rule' => $rule];
            }
        }

        return $hits;
    }

    /** Aturan yang dilanggar nama file ini, atau null. */
    public function checkName(string $name): ?string
    {
        $block = $this->list('block_extensions', self::BLOCK_EXTENSIONS);
        $allow = $this->config['allow_extensions'] ?? null;
        $allow = is_array($allow) ? array_map(fn ($e) => strtolower(ltrim(trim((string) $e), '.')), $allow) : null;

        foreach (self::variants($name) as $variant) {
            if (in_array($variant, self::SERVER_CONFIG, true)) {
                return 'upload.server_config';
            }
            $parts = explode('.', $variant);
            $extension = count($parts) > 1 ? end($parts) : '';
            if (in_array($extension, $block, true)) {
                return 'upload.executable_ext';
            }
            if ($allow !== null && ! in_array($extension, $allow, true)) {
                return 'upload.ext_not_allowed';
            }
            foreach (array_slice($parts, 1, -1) as $middle) {
                if (in_array($middle, self::HANDLER_EXTENSIONS, true) && in_array($middle, $block, true)) {
                    return 'upload.double_ext';
                }
            }
        }

        return null;
    }

    /**
     * Bentuk nama yang mungkin dipakai server atau sistem berkas. Yang asli selalu ikut: "a;b.php" dipotong menjadi
     * "a", tetapi bentuk utuhnya tetap berakhiran .php.
     *
     * @return list<string>
     */
    public static function variants(string $name): array
    {
        $name = str_replace('\\', '/', $name);
        $name = substr($name, (int) strrpos('/'.$name, '/'));
        $candidates = [$name];
        if (str_contains($name, '%')) {
            $candidates[] = rawurldecode($name); // aplikasi yang men-decode nama file sendiri
        }
        $out = [];
        foreach ($candidates as $candidate) {
            foreach (["\0", ';', ':'] as $cut) {
                if (($p = strpos($candidate, $cut)) !== false) {
                    $candidates[] = substr($candidate, 0, $p);
                }
            }
        }
        foreach ($candidates as $candidate) {
            $candidate = strtolower($candidate);
            do {
                $before = $candidate;
                $candidate = rtrim((string) preg_replace('/::\$data$/', '', $candidate), ". \t\r\n\v\f");
            } while ($candidate !== $before);
            $out[] = $candidate;
        }

        return array_values(array_unique($out));
    }

    private function checkContent(UploadedFile $file, string $original): ?string
    {
        if (! ($this->config['inspect_content'] ?? true)) {
            return null;
        }
        $path = $file->getPathname();
        if ($path === '' || ! is_file($path) || ! is_readable($path)) {
            return null;
        }
        try {
            $mime = strtolower((string) $file->getMimeType());
        } catch (\Throwable) {
            $mime = '';
        }
        if (in_array($mime, self::PHP_MIME, true)) {
            return 'upload.php_content';
        }
        $parts = explode('.', strtolower($original));
        $image = str_starts_with($mime, 'image/') || (count($parts) > 1 && in_array(end($parts), self::IMAGE_EXTENSIONS, true));
        if ($image && $this->polyglot($path)) {
            return 'upload.polyglot';
        }

        return null;
    }

    private function polyglot(string $path): bool
    {
        $limit = max(1024, (int) ($this->config['scan_bytes'] ?? 8388608));
        $size = (int) @filesize($path);
        $handle = @fopen($path, 'rb');
        if ($handle === false) {
            return false;
        }
        try {
            $head = (string) fread($handle, min($size, $limit) ?: 1);
            if (preg_match(self::POLYGLOT, $head) === 1) {
                return true;
            }
            if ($size > $limit) {
                $tail = min(self::TAIL_BYTES, $size - $limit);
                fseek($handle, -$tail, SEEK_END);

                return preg_match(self::POLYGLOT, (string) fread($handle, $tail)) === 1;
            }

            return false;
        } finally {
            fclose($handle);
        }
    }

    /**
     * @param array<mixed> $files
     * @return \Generator<array{0:string,1:UploadedFile}>
     */
    private function files(array $files, string $prefix): \Generator
    {
        foreach ($files as $key => $value) {
            $name = $prefix === '' ? (string) $key : $prefix.'.'.$key;
            if ($value instanceof UploadedFile) {
                yield [$name, $value];
            } elseif (is_array($value)) {
                yield from $this->files($value, $name);
            }
        }
    }

    /**
     * @param array<mixed> $data
     * @return \Generator<array{0:string,1:string}>
     */
    private function nameFields(array $data, string $prefix, int $depth): \Generator
    {
        if ($depth > 16) {
            return;
        }
        foreach ($data as $key => $value) {
            $name = $prefix === '' ? (string) $key : $prefix.'.'.$key;
            if (is_array($value)) {
                yield from $this->nameFields($value, $name, $depth + 1);
            } elseif (is_string($value) && in_array(str_replace(['_', '-'], '', strtolower((string) $key)), self::NAME_FIELDS, true)) {
                yield [$name, $value];
            }
        }
    }

    /** @return list<string> */
    private function list(string $key, array $default): array
    {
        $value = $this->config[$key] ?? $default;

        return array_map(fn ($e) => strtolower(ltrim(trim((string) $e), '.')), is_array($value) ? $value : $default);
    }

    public function excludes(string $path): bool
    {
        $paths = $this->config['except_paths'] ?? [];

        return $paths !== [] && \Illuminate\Support\Str::is($paths, ltrim($path, '/'));
    }
}
