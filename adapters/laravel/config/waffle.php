<?php

return [

    /*
    | off     : firewall tidak berjalan sama sekali.
    | shadow  : semua request diperiksa dan dicatat, tidak ada yang diblokir. Mulai dari sini.
    | enforce : request berbahaya diblokir, IP dengan reputasi buruk di-ban.
    | Nilai di panel (tabel waffle_settings) menimpa nilai ini.
    */
    'mode' => env('WAFFLE_MODE', 'shadow'),

    // true = firewall dipasang ke semua request otomatis. false = pasang sendiri lewat alias middleware 'waffle'.
    'global_middleware' => env('WAFFLE_GLOBAL', true),

    /*
    | Skor minimum agar sebuah parameter dicatat sebagai temuan (skor = jumlah bobot aturan yang cocok, 1-4 per aturan).
    | null = ambang paket aturan (3).
    */
    'detect_threshold' => null,

    /*
    | Skor minimum agar request diblokir pada mode enforce. 4 menangkap <script> dan {{7*7}} (skor 4); pada shadow test
    | CSIC 2010 ambang 3 pun 0 false positive. Naikkan bila data shadow aplikasi Anda menunjukkan salah tandai.
    */
    'block_threshold' => 4,

    /*
    | Reputasi IP: setiap temuan menambah poin sebesar skornya, poin meluruh setengah setiap half_life detik.
    | Jika poin >= ban_threshold, IP di-ban. Durasi ban naik bertahap untuk pelanggar berulang.
    */
    /*
    | IP asli klien. Header penerusan hanya dipercaya bila koneksi langsung datang dari trusted_proxies.
    | Preset: 'cloudflare' (rentang resmi Cloudflare), 'private' (10/8, 172.16/12, 192.168/16, loopback, fc00::/7).
    |   Langsung ke PHP-FPM / tanpa proxy : []            (pakai REMOTE_ADDR)
    |   nginx/Caddy di mesin yang sama    : ['127.0.0.1', '::1']
    |   Docker / Kubernetes / LB privat   : ['private']
    |   Di belakang Cloudflare            : ['cloudflare']  (+ 'private' bila ada proxy lokal di belakangnya)
    | Salah konfigurasi di sini = ban mengenai IP proxy (semua pengunjung) atau penyerang memalsukan IP.
    */
    'client_ip' => [
        'trusted_proxies' => array_filter(explode(',', (string) env('WAFFLE_TRUSTED_PROXIES', '127.0.0.1,::1'))),
        // Urutan dicoba; yang pertama ada dan sah dipakai. Header satu nilai (CF-Connecting-IP) hanya dipasang CDN-nya.
        'headers' => ['cf-connecting-ip', 'true-client-ip', 'x-forwarded-for', 'forwarded', 'x-real-ip'],
        // IPv6: reputasi dan ban per jaringan /64 (satu pelanggan = satu /64; berganti alamat di dalamnya gratis).
        'ipv6_prefix' => 64,
    ],

    // Batas laju per subjek (jendela tetap). Melewati batas: 429 pada enforce dan `points` ke reputasi per request.
    'rate_limit' => [
        'enabled' => env('WAFFLE_RATE_LIMIT', false),
        'max' => 300,
        'per' => 60,
        'points' => 1,
    ],

    'reputation' => [
        'enabled' => true,
        'half_life' => 600,
        'ban_threshold' => 15,
        'flag_points' => 1, // poin untuk temuan di bawah block_threshold (hanya ditandai). Temuan yang memblokir menambah skornya.
        // Dengan half_life 600 & ban_threshold 15, skor 3 hanya mem-ban bila dikirim lebih cepat dari ~1/menit
        // (lihat docs/REPUTATION.md). Field bersintaks: kecualikan lewat except.params atau set 0.
        'ban_durations' => [600, 3600, 86400, 604800], // 10 menit, 1 jam, 1 hari, 7 hari
        'offense_memory' => 2592000, // pelanggaran diingat 30 hari untuk eskalasi
    ],

    // Lokasi yang diperiksa.
    'inspect' => [
        'query' => true,
        'body' => true,      // form dan JSON (diratakan: user.name, items.0.id)
        'cookies' => true,
        'path' => true,      // segmen path, setelah decode
        'headers' => ['user-agent', 'referer', 'x-forwarded-host', 'x-original-url', 'x-rewrite-url'],
    ],

    'limits' => [
        'max_value_bytes' => 8192,      // ambang "oversize": nilai lebih besar ditandai (+1 reputasi) tetapi TETAP diperiksa
        'max_inspect_bytes' => 262144,  // di atas ini hanya awal+akhir (max_value_bytes) yang diperiksa, bukan seluruh nilai
        'oversize_action' => 'flag',    // skip | flag (catat, +1 reputasi, tetap diperiksa) | block (hanya pada enforce)
        'max_params' => 1000,           // parameter sisanya tidak diperiksa dan request ditandai
        'max_depth' => 64,              // kedalaman JSON yang diratakan
    ],

    /*
    | Bila mesin gagal (galat PCRE pada nilai jahat), request tidak boleh dianggap aman diam-diam:
    | penyerang bisa sengaja memicu galat untuk melewati inspeksi. block = fail-closed (disarankan), allow = fail-open.
    */
    'on_error' => 'block',

    'except' => [
        'ips' => [],                       // tidak pernah diperiksa atau di-ban (CIDR dan preset didukung)
        'paths' => [],                     // pola Str::is, mis. 'webhooks/*'
        'params' => ['password', 'password_confirmation', 'current_password', '_token', '_method'],
        'cookies' => ['XSRF-TOKEN', '*_session', 'remember_web_*'], // nilai terenkripsi Laravel
    ],

    'storage' => [
        'connection' => null,        // koneksi database; null = default
        /*
        | State cepat (reputasi, cache ban, rate limit, statistik):
        |   redis : atomik (skrip Lua, jam Redis), disarankan untuk produksi dan lebih dari satu server
        |   cache : cache Laravel (file/database/array), portabel, reputasi tidak atomik
        |   auto  : redis bila CACHE_STORE=redis, selain itu cache
        */
        'driver' => env('WAFFLE_STORE', 'auto'),
        'redis_connection' => env('WAFFLE_REDIS_CONNECTION', 'default'),
        'cache_store' => null,       // untuk driver cache dan pengaturan panel; null = default
        'retention_days' => 30,      // `php artisan waffle:prune` menghapus event yang lebih tua
        'store_value_bytes' => 512,  // potongan nilai yang disimpan di event (untuk analisis, bukan nilai penuh)
    ],

    // Folder paket aturan. null = vendor/waffle/rules.
    'rules_path' => null,

    // File cache pack terkompilasi (memuat ulang aturan butuh ±160 ms; dari cache beberapa ms).
    'compiled_path' => null, // null = bootstrap/cache/waffle-pack.php

    'panel' => [
        'enabled' => true,
        'path' => 'waf',
        'middleware' => ['web'],
        // Akses diatur oleh Gate 'viewWaffle' (bawaan: hanya environment local).
        // Untuk produksi tanpa tabel user, aktifkan auth Basic berbasis .env di bawah.
        'auth' => [
            // true = panel meminta HTTP Basic auth. false = kembali ke Gate 'viewWaffle' saja.
            'enabled' => env('WAFFLE_AUTH', false),
            'username' => env('WAFFLE_USER'),
            // Pilih SALAH SATU. password_hash lebih baik; password polos hanya untuk kemudahan.
            'password' => env('WAFFLE_PASSWORD'),
            'password_hash' => env('WAFFLE_PASSWORD_HASH'),
            'realm' => env('WAFFLE_AUTH_REALM', 'Waffle panel'),
            // Brute-force: maksimal percobaan gagal per subjek IP (IPv6 per prefix) dalam jendela decay_seconds.
            'max_attempts' => env('WAFFLE_AUTH_MAX_ATTEMPTS', 10),
            'decay_seconds' => env('WAFFLE_AUTH_DECAY_SECONDS', 60),
            // Wajib HTTPS. Bawaan: true kecuali local/testing. Di staging/produksi pakai TLS.
            // Di belakang proxy TLS, pastikan TrustProxies Laravel benar atau set false secara sadar.
            'require_https' => env(
                'WAFFLE_AUTH_REQUIRE_HTTPS',
                ! in_array(strtolower((string) env('APP_ENV', 'production')), ['local', 'testing'], true),
            ),
        ],
    ],

    'response' => [
        'status' => 403,
        'message' => 'Request diblokir oleh firewall.',
    ],
];
