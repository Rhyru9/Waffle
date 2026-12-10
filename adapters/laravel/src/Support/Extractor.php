<?php

namespace Waffle\Laravel\Support;

use Illuminate\Http\Request;
use Illuminate\Support\Str;

/**
 * Mengubah request menjadi daftar (lokasi, nama, nilai) yang diperiksa satu per satu.
 * Struktur bersarang (q[a][b], JSON) diratakan menjadi nama bertitik: user.address.city, items.0.id.
 * Kunci operator ("$ne", "$where") ditulis dalam kurung, user[$ne], seperti nama PHP aslinya: aturan nosqli
 * (view k) mencocokkan "[$op" dan tidak melihat "user.$ne". Nama parameter masuk view mesin hanya sebagai kunci
 * (gerbang aturan); kunci yang tidak berbentuk nama (mis. JSON utuh yang dikirim sebagai form, payload di nama)
 * juga diperiksa sebagai nilai, karena aplikasi yang membaca body mentah melihatnya sebagai data.
 */
final class Extractor
{
    public bool $truncated = false;

    /** @var list<array{location:string,name:string,value:string}> */
    private array $items = [];

    /** Nilai di atas max_params: tidak dibuang, digabung menjadi satu nilai "_rest" yang tetap diperiksa. */
    private array $overflow = [];

    /** Bentuk nama yang wajar untuk sebuah kunci; selain ini kuncinya juga diperiksa sebagai nilai. */
    private const PLAIN_KEY = '/^[\p{L}\p{N}_\-.:@$ ]{0,64}$/u';

    /** @param array<string,mixed> $settings */
    public function __construct(private array $settings)
    {
    }

    /** @return list<array{location:string,name:string,value:string}> */
    public function extract(Request $request): array
    {
        $this->items = [];
        $this->overflow = [];
        $this->truncated = false;
        $inspect = $this->settings['inspect'] ?? [];
        // Dicocokkan persis, seperti PHP dan Laravel membaca nama parameter: bagi aplikasi "PASSWORD" bukan "password"
        // (model tanpa guard tetap menulisnya ke kolom, sementara cast hashed dan $dontFlash tidak berlaku padanya).
        $skipParams = array_map(fn ($p) => (string) $p, (array) ($this->settings['except']['params'] ?? []));

        if ($inspect['path'] ?? true) {
            // Path utuh dengan nama parameter "path": aturan dengan key ^path$ (probing /.git/config, /.env, ...) butuh
            // seluruh path, bukan per segmen. Di-decode sekali; mesin men-decode sisanya (encoding ganda tetap terlihat).
            $path = rawurldecode($request->getPathInfo());
            if ($path !== '' && $path !== '/') {
                $this->push('path', 'path', $path);
            }
        }
        if ($inspect['query'] ?? true) {
            $this->walk('query', '', $request->query->all(), $skipParams, 0);
            $this->rawKeys('query', (string) $request->server->get('QUERY_STRING', ''));
        }
        if ($inspect['body'] ?? true) {
            $body = $request->isJson() ? $this->json($request) : $request->request->all();
            if ($body === [] && ! $request->isJson() && ($raw = $this->rawBody($request)) !== null) {
                // XML, text/plain, GraphQL, dll.: tidak diurai PHP menjadi parameter, tetapi aplikasi tetap membacanya
                // (getContent()). Tanpa ini XXE di body application/xml lewat begitu saja.
                $body = ['_raw' => $raw];
            }
            $this->walk('body', '', $body, $skipParams, 0);
            if (! $request->isJson() && str_contains(strtolower((string) $request->headers->get('CONTENT_TYPE')), 'application/x-www-form-urlencoded')) {
                $this->rawKeys('body', $request->getContent());
            }
            $this->walk('file', '', $request->files->all(), $skipParams, 0);
        }
        if ($inspect['cookies'] ?? true) {
            $skipCookies = $this->settings['except']['cookies'] ?? [];
            foreach ($request->cookies->all() as $name => $value) {
                // Pola nama saja tidak cukup: klien bebas menamai cookie "x_session". Yang dilewati hanya cookie yang
                // namanya cocok DAN isinya memang terenkripsi Laravel (payload iv/value/mac), yang tidak bisa dipalsukan.
                if (Str::is($skipCookies, (string) $name) && self::encrypted($value)) {
                    continue;
                }
                $this->walk('cookie', (string) $name, $value, [], 0);
            }
        }
        foreach ($inspect['headers'] ?? [] as $header) {
            $value = $request->headers->get($header);
            if ($value !== null && $value !== '') {
                $this->push('header', strtolower($header), $value);
            }
        }

        if ($this->overflow !== []) {
            $this->items[] = ['location' => 'request', 'name' => '_rest', 'value' => implode("\n", $this->overflow)];
        }

        return $this->items;
    }

    /**
     * Body mentah yang tidak diurai PHP. Biner atau teks ditentukan dari ISINYA, bukan Content-Type: klien memilih
     * Content-Type sendiri, dan $request->json()/getContent() tetap membaca JSON yang dikirim sebagai
     * application/octet-stream. Teks = UTF-8 sah tanpa byte NUL; gambar, zip, PDF, protobuf praktis tidak pernah begitu.
     */
    private function rawBody(Request $request): ?string
    {
        $content = $request->getContent();
        if ($content === '') {
            return null;
        }
        if (! str_contains($content, "\0") && mb_check_encoding($content, 'UTF-8')) {
            return $content;
        }

        // XML UTF-16/32 (dengan BOM atau byte NUL berselang) dibaca libxml seperti biasa; tanpa ini XXE cukup dikirim
        // dalam UTF-16 untuk lolos sebagai "biner".
        return self::utf16($content);
    }

    /**
     * Teks UTF-16/UTF-32 sebagai UTF-8, atau null bila nilainya bukan itu. Dikenali dari BOM, atau dari byte NUL yang
     * berselang (teks ASCII dalam UTF-16 tanpa BOM). Biner biasa (PNG, zip) tidak punya pola itu.
     */
    public static function utf16(string $value): ?string
    {
        if (strlen($value) < 4 || ! str_contains($value, "\0")) {
            return null;
        }
        $encoding = match (true) {
            str_starts_with($value, "\xFF\xFE\0\0") => 'UTF-32LE',
            str_starts_with($value, "\0\0\xFE\xFF") => 'UTF-32BE',
            str_starts_with($value, "\xFF\xFE") => 'UTF-16LE',
            str_starts_with($value, "\xFE\xFF") => 'UTF-16BE',
            default => null,
        };
        if ($encoding === null) {
            $sample = substr($value, 0, 4096);
            $pairs = intdiv(strlen($sample), 2);
            $odd = $even = 0;
            for ($i = 0; $i + 1 < strlen($sample); $i += 2) {
                $even += $sample[$i] === "\0" ? 1 : 0;
                $odd += $sample[$i + 1] === "\0" ? 1 : 0;
            }
            $encoding = match (true) {
                $odd >= $pairs * 0.6 && $even < $pairs * 0.1 => 'UTF-16LE',
                $even >= $pairs * 0.6 && $odd < $pairs * 0.1 => 'UTF-16BE',
                default => null,
            };
        }
        if ($encoding === null) {
            return null;
        }
        if (str_starts_with($encoding, 'UTF-16') && strlen($value) % 2 !== 0) {
            // TrimStrings Laravel (trim() PHP) membuang byte NUL di ujung: kembalikan byte tinggi yang hilang.
            $value = $encoding === 'UTF-16LE' ? $value."\0" : "\0".$value;
        }
        $text = @mb_convert_encoding($value, 'UTF-8', $encoding);

        return is_string($text) && mb_check_encoding($text, 'UTF-8') ? ltrim($text, "\u{FEFF}") : null;
    }

    /** Cookie terenkripsi Laravel: base64 dari JSON {iv, value, mac[, tag]}. */
    private static function encrypted(mixed $value): bool
    {
        if (! is_string($value) || strlen($value) < 64) {
            return false;
        }
        $json = json_decode((string) base64_decode($value, true), true);

        return is_array($json) && isset($json['iv'], $json['value'], $json['mac'])
            && is_string($json['iv']) && is_string($json['value']) && is_string($json['mac']);
    }

    /** @return array<string,mixed> */
    private function json(Request $request): array
    {
        $content = $request->getContent();
        if ($content === '') {
            return [];
        }
        $data = json_decode($content, true, 512);
        if (! is_array($data)) {
            // JSON rusak atau skalar: periksa teks mentah agar tidak menjadi jalan pintas melewati inspeksi.
            return ['_raw' => $content];
        }

        return $data;
    }

    /** @param array<int,string> $skip */
    private function walk(string $location, string $prefix, mixed $value, array $skip, int $depth): void
    {
        if (is_array($value)) {
            if ($depth >= (int) ($this->settings['limits']['max_depth'] ?? 64)) {
                // Lebih dalam dari max_depth: tidak diratakan lagi, tetapi seluruh sisa subtree tetap diperiksa
                // sebagai satu nilai JSON. Dulu sisa ini dibuang begitu saja (payload di kedalaman 9 lolos).
                $this->truncated = true;
                $this->push($location, $prefix, (string) json_encode($value, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE | JSON_PARTIAL_OUTPUT_ON_ERROR));

                return;
            }
            foreach ($value as $key => $child) {
                $key = (string) $key;
                $name = match (true) {
                    $prefix === '' => $key,
                    str_starts_with($key, '$') => $prefix.'['.$key.']', // operator: user[$ne], bukan user.$ne
                    default => $prefix.'.'.$key,
                };
                if (preg_match(self::PLAIN_KEY, $key) !== 1) {
                    $this->push($location, $name.'#key', $key);
                }
                // Pengecualian (password, _token, ...) hanya untuk nilai skalar. password[$ne]=1 bukan kata sandi,
                // itu operator NoSQL; dulu seluruh subtree di bawah kunci yang dikecualikan ikut dilewati.
                if (! is_array($child) && in_array($key, $skip, true)) {
                    continue;
                }
                $this->walk($location, $name, $child, $skip, $depth + 1);
            }

            return;
        }
        if ($value instanceof \Symfony\Component\HttpFoundation\File\UploadedFile) {
            $this->push($location, $prefix, (string) $value->getClientOriginalName()); // nama file, bukan isinya

            return;
        }
        if (is_bool($value)) {
            $value = $value ? 'true' : 'false';
        }
        if ($value === null) {
            $value = '';
        }
        if (is_scalar($value)) {
            $this->push($location, $prefix, (string) $value);
        }
    }

    /**
     * Nama parameter sebelum PHP mengubahnya. PHP mengganti spasi dan titik di nama dengan "_" dan memotong nama di "["
     * (sisa setelah "]" dibuang), jadi `<?php exec('id')` sampai ke walk() sebagai `<?php_exec('id')` dan aturan yang
     * butuh batas kata tidak menyala lagi. Sumber mentahnya (php://input, QUERY_STRING) tetap dibaca apa adanya oleh
     * interpreter pada serangan PHP-CGI (-d auto_prepend_file=php://input). Hanya nama yang memang diubah PHP (ada
     * spasi, titik, atau "[") dan tidak polos yang ditambahkan, sebagai satu nilai per segmen.
     */
    private function rawKeys(string $location, string $raw): void
    {
        if ($raw === '') {
            return;
        }
        foreach (explode('&', $raw) as $segment) {
            $cut = strpos($segment, '=');
            $key = urldecode($cut === false ? $segment : substr($segment, 0, $cut));
            // a[b][c] diurai PHP tanpa kehilangan apa pun (segmen dalam kurung sampai ke walk() apa adanya, dan diperiksa
            // di sana lewat PLAIN_KEY): jangan diduplikasi, kalau tidak form wajar dengan 500+ field a[i][j] sudah
            // menembus max_params. Yang ditambahkan hanya nama yang benar-benar diubah PHP.
            if ($key !== '' && strpbrk($key, ' .[') !== false && preg_match(self::PLAIN_KEY, $key) !== 1
                && preg_match('/^[^\[\]. ]+(?:\[[^\[\]]*\])+$/', $key) !== 1) {
                $this->push($location, '#rawkey', $key);
            }
        }
    }

    private function push(string $location, string $name, string $value): void
    {
        if (count($this->items) >= (int) ($this->settings['limits']['max_params'] ?? 1000)) {
            // Di atas max_params: digabung ke "_rest" (satu nilai, diperiksa dalam anggaran pindai), bukan dibuang.
            $this->truncated = true;
            $this->overflow[] = $value;

            return;
        }
        $this->items[] = ['location' => $location, 'name' => $name, 'value' => $value];
        if (($text = self::utf16($value)) !== null) {
            // Nilai parameter dalam UTF-16 (mis. XML untuk simplexml_load_string): periksa juga bentuk teksnya.
            $this->items[] = ['location' => $location, 'name' => $name.'#utf16', 'value' => $text];
        }
    }
}
