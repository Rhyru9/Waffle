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
 *   5. isi: MIME hasil deteksi isi adalah PHP, atau isinya diawali tag PHP
 *   6. isi gambar (polyglot): penanda kode PHP atau stub Phar di dalam data gambar
 *   7. isi arsip zip (dikenali dari isinya, bukan namanya: tanda tangan di awal ATAU record akhir di ujung file, sehingga
 *      zip yang didahului data lain ikut terbaca seperti oleh ZipArchive): entri yang keluar folder (../, /abs, C:\),
 *      symlink, dan entri yang melanggar 2-4 dengan daftar sempit (run.pl atau config.inc di arsip proyek tidak
 *      dijalankan web server); arsip di atas archive_max_entries diblokir utuh; hanya direktori pusat yang dibaca,
 *      tidak ada yang diekstrak
 *   8. field nama file dari uploader bertahap (resumableFilename, qqfilename, ...), karena file-nya disusun belakangan
 *   9. upload sebagai teks di form/JSON: data: URI dan base64 yang isinya diawali tanda tangan file, diperiksa seperti 5-7
 *  10. bila request membawa file (1-9), field yang biasa dipakai aplikasi untuk menamai atau menaruh file (name, path, key,
 *      save_as, ext, ...) dengan daftar ekstensi yang lebih sempit (bukan pl/inc: "sklep.pl" bisa nama toko)
 * Tidak dicakup: arsip di dalam arsip, format arsip selain zip (tar, 7z, rar), nama yang aplikasi susun dari field dengan
 * nama lain, dan file di atas scan_bytes hanya diperiksa bagian awal dan akhirnya.
 */
final class UploadGuard
{
    public const BLOCK_EXTENSIONS = [
        'php', 'php2', 'php3', 'php4', 'php5', 'php6', 'php7', 'php8', 'phtml', 'pht', 'phar', 'phps', 'pgif', 'inc',
        'asp', 'aspx', 'asa', 'ashx', 'asmx', 'jsp', 'jspx', 'war', 'cgi', 'pl', 'shtml',
    ];

    /** Ekstensi yang tetap dijalankan Apache walau bukan ekstensi terakhir (AddHandler / multi-ekstensi). */
    private const HANDLER_EXTENSIONS = ['php', 'php2', 'php3', 'php4', 'php5', 'php6', 'php7', 'php8', 'phtml', 'pht', 'phar', 'shtml', 'cgi'];

    /** Untuk field umum (name, path, ext): hanya ekstensi yang tidak pernah muncul sebagai kata atau domain biasa. */
    private const STRICT_EXTENSIONS = ['php', 'php2', 'php3', 'php4', 'php5', 'php6', 'php7', 'php8', 'phtml', 'pht', 'phar', 'phps',
        'asp', 'aspx', 'ashx', 'asmx', 'jsp', 'jspx', 'shtml', 'cgi'];

    private const SERVER_CONFIG = ['.htaccess', '.user.ini', 'web.config'];

    private const PHP_MIME = ['text/x-php', 'application/x-php', 'application/x-httpd-php', 'application/x-httpd-php-source'];

    private const IMAGE_EXTENSIONS = ['jpg', 'jpeg', 'jpe', 'png', 'gif', 'webp', 'bmp', 'ico', 'svg', 'tif', 'tiff', 'avif', 'heic'];

    /**
     * Penanda kode di dalam data gambar. Sengaja panjang: data gambar terkompresi hampir acak, jadi penanda pendek
     * seperti "<?=" saja muncul kebetulan di file sah. "<?=" hanya bila diikuti superglobal atau fungsi eksekusi.
     */
    private const POLYGLOT = '/<\?php[\s\/]|<\?=\s*(?:\$_(?:get|post|request|cookie|server|files)\b|`|(?:system|exec|passthru|shell_exec|popen|proc_open|eval|assert|include|require)\s*\()|__halt_compiler\s*\(\s*\)\s*;/i';

    /** Isi yang diawali tag PHP (setelah BOM dan spasi). */
    private const PHP_START = '/^(?:\xEF\xBB\xBF)?\s*<\?(?:php\b|=)/i';

    /** Nama field (huruf kecil, tanpa _ dan -) yang berisi nama file dari uploader bertahap. Selalu diperiksa. */
    private const NAME_FIELDS = [
        'filename', 'originalname', 'originalfilename', 'clientfilename', 'clientoriginalname', 'uploadname',
        'uploadfilename', 'resumablefilename', 'qqfilename', 'flowfilename', 'dzfilename',
    ];

    /** Field yang sering dipakai aplikasi untuk menamai atau menaruh file. Diperiksa hanya bila request membawa file. */
    private const PLACE_FIELDS = [
        'name', 'basename', 'path', 'filepath', 'uploadpath', 'targetpath', 'destination', 'savename', 'saveas',
        'newname', 'rename', 'key', 'objectkey', 'storagekey',
    ];

    /** Field ekstensi; nilainya ekstensi saja ("php", ".php"). Diperiksa hanya bila request membawa file. */
    private const EXTENSION_FIELDS = ['ext', 'extension', 'fileext', 'fileextension', 'filetype', 'suffix', 'format'];

    /** Bagian akhir file yang ikut diperiksa bila file lebih besar dari scan_bytes. */
    private const TAIL_BYTES = 1048576;

    /** Batas bawaan jumlah entri arsip (archive_max_entries); arsip yang lebih besar diblokir, bukan diperiksa sebagian. */
    private const ARCHIVE_ENTRIES = 20000;

    /**
     * Ujung file tempat record akhir zip (EOCD, "PK\x05\x06") dicari: 22 byte record + komentar paling panjang 65.535 byte.
     * ZipArchive membuka arsip dari record ini, bukan dari awal file, jadi zip yang didahului data lain (gambar, satu
     * byte, stub) tetap zip bagi aplikasi yang mengekstraknya.
     */
    private const EOCD_WINDOW = 65557;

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
        $carries = false;
        foreach ($this->files($request->files->all(), '') as [$name, $file]) {
            $carries = true;
            $original = (string) $file->getClientOriginalName();
            $rule = $this->checkName($original) ?? $this->checkFile($file, $original);
            if ($rule !== null) {
                $hits[] = ['location' => 'file', 'name' => $name, 'value' => $original, 'rule' => $rule];
            }
        }

        $body = $request->isJson() ? $request->json()->all() : $request->request->all();
        $strings = iterator_to_array($this->strings($body, '', ''), false);
        $budget = $this->scanBytes();
        foreach ($strings as [$name, , $value]) {
            if ($budget <= 0) {
                break;
            }
            $payload = $this->payload($value, $budget);
            if ($payload === null) {
                continue;
            }
            $carries = true;
            $budget -= strlen($payload['bytes']);
            if (($rule = $this->checkBytes($payload['bytes'], $payload['mime'], $payload['complete'])) !== null) {
                $hits[] = ['location' => 'body', 'name' => $name, 'value' => $value, 'rule' => $rule];
            }
        }

        foreach ($strings as [$name, $key, $value]) {
            $rule = null;
            if (in_array($key, self::NAME_FIELDS, true)) {
                $rule = $this->checkName($value);
            } elseif ($carries && in_array($key, self::PLACE_FIELDS, true)) {
                $rule = $this->checkName($value, false, self::STRICT_EXTENSIONS);
            } elseif ($carries && in_array($key, self::EXTENSION_FIELDS, true)) {
                $extension = strtolower(trim(ltrim(trim($value), '.')));
                $rule = in_array($extension, array_intersect(self::STRICT_EXTENSIONS, $this->blockList()), true) ? 'upload.ext_field' : null;
            }
            if ($rule !== null) {
                $hits[] = ['location' => 'body', 'name' => $name, 'value' => $value, 'rule' => $rule];
            }
        }

        return $hits;
    }

    /**
     * Aturan yang dilanggar nama file ini, atau null.
     *
     * @param bool $allowList terapkan allow_extensions (tidak untuk entri arsip dan field umum)
     * @param list<string>|null $only batasi daftar blokir ke ekstensi ini
     */
    public function checkName(string $name, bool $allowList = true, ?array $only = null): ?string
    {
        $block = $this->blockList();
        if ($only !== null) {
            $block = array_values(array_intersect($block, $only));
        }
        $allow = $this->config['allow_extensions'] ?? null;
        $allow = $allowList && is_array($allow) ? array_map(fn ($e) => strtolower(ltrim(trim((string) $e), '.')), $allow) : null;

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

    private function checkFile(UploadedFile $file, string $original): ?string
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
        $head = (string) @file_get_contents($path, false, null, 0, 64);
        $size = (int) @filesize($path);
        $tail = (string) @file_get_contents($path, false, null, max(0, $size - self::EOCD_WINDOW));
        if (in_array($mime, self::PHP_MIME, true) || preg_match(self::PHP_START, $head) === 1) {
            return 'upload.php_content';
        }
        if (self::zipLike($head, $tail) && ($rule = $this->archive($path)) !== null) {
            return $rule;
        }
        $parts = explode('.', strtolower($original));
        $image = str_starts_with($mime, 'image/') || self::imageMagic($head)
            || (count($parts) > 1 && in_array(end($parts), self::IMAGE_EXTENSIONS, true));
        if ($image && $this->polyglot($path)) {
            return 'upload.polyglot';
        }

        return null;
    }

    /** Pemeriksaan isi untuk file yang dikirim sebagai teks (data: URI, base64). */
    private function checkBytes(string $bytes, string $mime, bool $complete): ?string
    {
        if (! ($this->config['inspect_content'] ?? true)) {
            return null;
        }
        if (in_array($mime, self::PHP_MIME, true) || preg_match(self::PHP_START, $bytes) === 1) {
            return 'upload.php_content';
        }
        if (class_exists(\finfo::class)) {
            $detected = strtolower((string) (new \finfo(FILEINFO_MIME_TYPE))->buffer(substr($bytes, 0, 65536)));
            if (in_array($detected, self::PHP_MIME, true)) {
                return 'upload.php_content';
            }
        }
        if ($complete && self::zipLike($bytes, substr($bytes, -self::EOCD_WINDOW))) {
            $tmp = tempnam(sys_get_temp_dir(), 'waffle-zip');
            if ($tmp !== false) {
                try {
                    file_put_contents($tmp, $bytes);
                    if (($rule = $this->archive($tmp)) !== null) {
                        return $rule;
                    }
                } finally {
                    @unlink($tmp);
                }
            }
        }
        if ((str_starts_with($mime, 'image/') || self::imageMagic($bytes)) && preg_match(self::POLYGLOT, $bytes) === 1) {
            return 'upload.polyglot';
        }

        return null;
    }

    /**
     * Isi file yang dikirim sebagai teks: data: URI apa pun, atau base64 (>= 64 karakter) yang hasil decode-nya diawali
     * tanda tangan file. Base64 lain (token, tanda tangan) bukan file dan tidak disentuh.
     *
     * @return array{mime:string,bytes:string,complete:bool}|null
     */
    private function payload(string $value, int $limit): ?array
    {
        if (preg_match('/^\s*data:([^,;]*)((?:;[^,;]*)*),/i', $value, $m) === 1) {
            $data = substr($value, strlen($m[0]));
            $base64 = stripos($m[2], ';base64') !== false;
            [$bytes, $complete] = $base64 ? self::base64($data, $limit) : [rawurldecode(substr($data, 0, $limit)), strlen($data) <= $limit];

            return ['mime' => strtolower(trim($m[1])), 'bytes' => $bytes, 'complete' => $complete];
        }
        if (strlen($value) < 64 || preg_match('/^[A-Za-z0-9+\/_\-\r\n]+={0,2}\s*$/', $value) !== 1) {
            return null;
        }
        // Tanda tangan dulu dari 64 byte pertama: base64 yang bukan file tidak di-decode seluruhnya.
        [$head] = self::base64(substr(ltrim($value), 0, 88), 64);
        $zip = self::zipLike($head, self::base64Tail($value, self::EOCD_WINDOW));
        $file = $zip || self::imageMagic($head) || str_starts_with($head, '%PDF-') || preg_match(self::PHP_START, $head) === 1;
        if (! $file) {
            return null;
        }
        // Zip didecode utuh berapa pun scan_bytes: isi arsip hanya terbaca dari direktori pusat di ujung file.
        [$bytes, $complete] = self::base64($value, $zip ? strlen($value) : $limit);

        return ['mime' => '', 'bytes' => $bytes, 'complete' => $complete];
    }

    /** @return array{0:string,1:bool} awal hasil decode (paling banyak $limit byte) dan apakah seluruhnya ter-decode */
    private static function base64(string $data, int $limit): array
    {
        $data = strtr((string) preg_replace('/\s+/', '', $data), '-_', '+/');
        $take = intdiv(max(4, intdiv($limit, 3) * 4), 4) * 4;
        $complete = strlen($data) <= $take;
        $chunk = $complete ? $data : substr($data, 0, $take);
        if (strlen($chunk) % 4 !== 0) {
            $chunk .= str_repeat('=', 4 - strlen($chunk) % 4);
        }

        return [(string) base64_decode($chunk, false), $complete];
    }

    /** Zip menurut tanda tangan di awal, atau record akhir (EOCD) di ujung, yang dipakai ZipArchive untuk membukanya. */
    private static function zipLike(string $head, string $tail): bool
    {
        return str_starts_with($head, "PK\x03\x04") || str_contains($tail, "PK\x05\x06");
    }

    /** Paling banyak $bytes byte terakhir hasil decode base64, dari posisi kelipatan 4 supaya decode tetap selaras. */
    private static function base64Tail(string $data, int $bytes): string
    {
        $data = strtr((string) preg_replace('/\s+/', '', $data), '-_', '+/');
        $start = intdiv(max(0, strlen($data) - intdiv($bytes + 2, 3) * 4), 4) * 4;

        return (string) base64_decode(rtrim(substr($data, $start), '='), false);
    }

    private static function imageMagic(string $bytes): bool
    {
        return str_starts_with($bytes, "\x89PNG") || str_starts_with($bytes, "\xFF\xD8\xFF") || str_starts_with($bytes, 'GIF8')
            || (str_starts_with($bytes, 'RIFF') && substr($bytes, 8, 4) === 'WEBP');
    }

    /** Entri zip yang berbahaya bila arsip diekstrak aplikasi, atau null. */
    private function archive(string $path): ?string
    {
        if (! ($this->config['inspect_archives'] ?? true) || ! class_exists(\ZipArchive::class)) {
            return null;
        }
        $zip = new \ZipArchive();
        if ($zip->open($path, \ZipArchive::RDONLY) !== true) {
            return null;
        }
        try {
            // Arsip yang lebih besar dari batas diblokir: memeriksa sebagian saja meloloskan entri berbahaya di ujungnya,
            // sementara extractTo() mengekstrak semuanya.
            if ($zip->numFiles > max(1, (int) ($this->config['archive_max_entries'] ?? self::ARCHIVE_ENTRIES))) {
                return 'upload.archive_too_many';
            }
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $name = $zip->getNameIndex($i, \ZipArchive::FL_UNCHANGED);
                if (! is_string($name)) {
                    continue;
                }
                $entry = str_replace('\\', '/', $name);
                if (preg_match('#(?:^|/)\.\.(?:/|$)#', $entry) === 1 || str_starts_with($entry, '/') || preg_match('/^[a-z]:/i', $entry) === 1) {
                    return 'upload.archive_traversal';
                }
                $opsys = $attr = 0;
                if ($zip->getExternalAttributesIndex($i, $opsys, $attr) && $opsys === \ZipArchive::OPSYS_UNIX
                    && (($attr >> 16) & 0170000) === 0120000) {
                    return 'upload.archive_symlink';
                }
                if (! str_ends_with($entry, '/') && $this->checkName($entry, false, self::STRICT_EXTENSIONS) !== null) {
                    return 'upload.archive_entry';
                }
            }
        } finally {
            $zip->close();
        }

        return null;
    }

    private function polyglot(string $path): bool
    {
        $limit = $this->scanBytes();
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

    private function scanBytes(): int
    {
        return max(1024, (int) ($this->config['scan_bytes'] ?? 8388608));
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
     * Semua nilai teks di body: [nama bertitik, kunci daun (huruf kecil, tanpa _ dan -), nilai].
     *
     * @param array<mixed> $data
     * @return \Generator<array{0:string,1:string,2:string}>
     */
    private function strings(array $data, string $prefix, string $parentKey): \Generator
    {
        foreach ($data as $key => $value) {
            $name = $prefix === '' ? (string) $key : $prefix.'.'.$key;
            // Elemen daftar (files[0]) mewarisi kunci induknya: filenames: ["a.php"] tetap field nama file.
            $leaf = is_int($key) ? $parentKey : str_replace(['_', '-'], '', strtolower((string) $key));
            if (is_array($value)) {
                yield from $this->strings($value, $name, $leaf);
            } elseif (is_string($value)) {
                yield [$name, $leaf, $value];
            }
        }
    }

    /** @return list<string> */
    private function blockList(): array
    {
        $value = $this->config['block_extensions'] ?? self::BLOCK_EXTENSIONS;

        return array_map(fn ($e) => strtolower(ltrim(trim((string) $e), '.')), is_array($value) ? $value : self::BLOCK_EXTENSIONS);
    }

    public function excludes(string $path): bool
    {
        $paths = $this->config['except_paths'] ?? [];

        return $paths !== [] && \Illuminate\Support\Str::is($paths, ltrim($path, '/'));
    }
}
