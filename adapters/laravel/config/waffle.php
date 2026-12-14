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
        // Urutan dicoba; yang pertama ada dan sah dipakai. Header CDN satu nilai (CF-Connecting-IP, True-Client-IP)
        // hanya dipercaya bila hop yang menyerahkannya adalah proxy tepercaya PUBLIK (mis. preset cloudflare); dari
        // nginx lokal saja header itu diabaikan, karena nginx meneruskan nilai kiriman klien apa adanya.
        // X-Real-IP tidak ada di bawaan: header satu nilai yang tidak bisa diverifikasi. nginx dengan proxy_pass tanpa
        // proxy_set_header meneruskan nilai kiriman klien, dan IP palsu dari except.ips melewati firewall sepenuhnya.
        // Tambahkan hanya bila proxy Anda MENIMPANYA (proxy_set_header X-Real-IP $remote_addr) dan tidak mengirim XFF.
        'headers' => ['cf-connecting-ip', 'true-client-ip', 'x-forwarded-for', 'forwarded'],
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
        'body' => true,      // form dan JSON (diratakan: user.name, items.0.id); body lain non-biner (XML, teks) sebagai "_raw"
        'cookies' => true,
        'path' => true,      // segmen path, setelah decode
        // Referer ke host aplikasi sendiri (host request, host APP_URL) diperiksa tanpa skema dan host-nya, hanya path,
        // query dan fragmen: http://127.0.0.1:8000/ dari halaman aplikasi sendiri bukan SSRF.
        'headers' => ['user-agent', 'referer', 'x-forwarded-host', 'x-original-url', 'x-rewrite-url'],
    ],

    'limits' => [
        // Nilai sampai ukuran ini dipindai UTUH (mesin linear: ±20 ms per 128 KB). Nilai lebih besar dipindai per
        // potongan 8 KB untuk deteksi, tetapi dianggap tidak terpindai utuh (oversize): potongan tidak melihat payload
        // yang bagian-bagiannya dipisah padding panjang.
        'max_value_bytes' => 131072,
        // Anggaran pindai per request untuk bagian nilai di atas 8 KB (8 KB pertama tiap nilai selalu dipindai dan
        // tidak dihitung). Nilai yang tidak muat di anggaran dianggap oversize.
        'max_scan_bytes' => 524288,
        // Nilai yang tidak terpindai utuh: skip | flag (catat, +1 reputasi) | block (hanya pada enforce).
        // Bawaan block: selain itu padding panjang cukup untuk meloloskan payload. Data shadow menunjukkan request sah
        // yang sebesar itu; naikkan max_value_bytes/max_scan_bytes atau kecualikan route-nya sebelum enforce.
        'oversize_action' => 'block',
        'max_params' => 1000,        // parameter sisanya digabung menjadi satu nilai "_rest" (tetap diperiksa), request ditandai
        'max_depth' => 64,           // kedalaman JSON yang diratakan; subtree yang lebih dalam diperiksa utuh sebagai JSON
    ],

    /*
    | Upload berbahaya: file yang bisa dijalankan server (shell.php, shell.php.jpg, shell.asp;.jpg, .htaccess, gambar
    | berisi kode PHP atau stub Phar). Temuan selalu memblokir pada enforce, berapa pun block_threshold.
    | Diperiksa: nama file asli dari klien, isi file (MIME hasil deteksi isi, tag PHP di awal, penanda kode di dalam
    | gambar, isi arsip zip), field nama file dari uploader bertahap (resumableFilename, qqfilename, filename, ...),
    | file yang dikirim sebagai data: URI atau base64 di form/JSON, dan bila request membawa file: field yang biasa
    | menamai atau menaruh file (name, path, key, save_as, ext, ...) dengan daftar ekstensi yang lebih sempit.
    | Validasi tipe file di aplikasi tetap wajib (aturan validasi mimes/extensions); ini lapisan kedua.
    */
    'upload' => [
        'enabled' => env('WAFFLE_UPLOAD_GUARD', true),
        // Ekstensi yang ditolak, juga bila berada di tengah nama dan dijalankan Apache (shell.php.jpg).
        // null = daftar bawaan (Support\UploadGuard::BLOCK_EXTENSIONS): php, php2-8, phtml, pht, phar, phps, pgif, inc,
        // asp, aspx, asa, ashx, asmx, jsp, jspx, war, cgi, pl, shtml. Tambahkan 'cer' bila IIS Anda menjalankan .cer.
        'block_extensions' => null,
        // Daftar putih, mis. ['jpg', 'png', 'pdf']: ekstensi terakhir di luar daftar ini juga ditolak. null = tidak dipakai.
        'allow_extensions' => null,
        // Periksa isi file: MIME PHP, dan kode PHP atau stub Phar di dalam gambar (polyglot).
        'inspect_content' => true,
        // Isi arsip zip (dikenali dari isinya): entri ../ atau path absolut (zip slip), symlink, .htaccess, dan file yang
        // bisa dijalankan (php, phtml, phar, asp(x), jsp(x), shtml, cgi). Butuh ext-zip; tanpa itu dilewati.
        'inspect_archives' => true,
        // Arsip dengan entri lebih banyak dari ini diblokir utuh (memeriksa sebagian meloloskan entri di ujungnya).
        'archive_max_entries' => 20000,
        // Bagian awal file yang dipindai untuk polyglot; file yang lebih besar juga dipindai 1 MB terakhirnya.
        'scan_bytes' => 8388608,
        // Route yang memang menerima file kode (mis. alat developer): pola Str::is. Pemeriksaan lain tetap berjalan.
        'except_paths' => [],
    ],

    /*
    | Open redirect ke host lain: parameter redirect (next, return_to, redirect_url, continue, ...) yang berisi URL
    | absolut atau protocol-relative ke host selain host aplikasi. URL dibaca seperti peramban membacanya, termasuk
    | https://app.example@evil.example, /\evil.example, /%09/evil.example dan http:evil.example.
    | Host yang selalu diizinkan: host request ini dan host APP_URL.
    */
    'redirect' => [
        // off | flag (dicatat, skor 3) | block (403 pada enforce, berapa pun block_threshold)
        'action' => env('WAFFLE_REDIRECT_GUARD', 'block'),
        // Host lain yang boleh dituju: 'partner.example', '*.example.com' (subdomain saja; tulis juga 'example.com'
        // bila domain induknya boleh).
        'allowed_hosts' => [],
        // Nama parameter yang diperiksa (tanpa _ dan -, huruf besar-kecil sama). null = daftar bawaan
        // Support\RedirectGuard::PARAMS. url, uri, target, callback dan redirect_uri sengaja tidak termasuk: nilainya
        // sering sah menunjuk ke luar (formulir tautan, webhook, OAuth).
        'params' => null,
        // Route yang memang meneruskan ke luar (mis. pelacak klik): pola Str::is. Pemeriksaan lain tetap berjalan.
        'except_paths' => [],
    ],

    /*
    | Bila mesin gagal (galat PCRE pada nilai jahat), request tidak boleh dianggap aman diam-diam:
    | penyerang bisa sengaja memicu galat untuk melewati inspeksi. block = fail-closed (disarankan), allow = fail-open.
    */
    'on_error' => 'block',

    'except' => [
        'ips' => [],                       // tidak pernah diperiksa atau di-ban (CIDR dan preset didukung)
        'paths' => [],                     // pola Str::is, mis. 'webhooks/*'
        // Hanya nilai skalar yang dilewati: password[$ne]=1 (array) tetap diperiksa.
        'params' => ['password', 'password_confirmation', 'current_password', '_token', '_method'],
        // Dilewati hanya bila isinya memang terenkripsi Laravel (iv/value/mac); nama yang cocok saja tidak cukup.
        'cookies' => ['XSRF-TOKEN', '*_session', 'remember_web_*'],
    ],

    'storage' => [
        'connection' => null,        // koneksi database; null = default
        /*
        | State cepat (reputasi, cache ban, rate limit, statistik):
        |   redis : atomik (skrip Lua, jam Redis), disarankan untuk produksi dan lebih dari satu server
        |   cache : cache Laravel (database/file/memcached/array), portabel, atomik lewat increment() cache;
        |           cache database di SQLite: set 'transaction_mode' => 'IMMEDIATE' bila banyak request paralel
        |   auto  : redis bila CACHE_STORE=redis, selain itu cache
        */
        'driver' => env('WAFFLE_STORE', 'auto'),
        'redis_connection' => env('WAFFLE_REDIS_CONNECTION', 'default'),
        'cache_store' => null,       // untuk driver cache dan pengaturan panel; null = default
        'retention_days' => 30,      // `php artisan waffle:prune` menghapus event yang lebih tua
        'auto_prune' => env('WAFFLE_AUTO_PRUNE', true), // jadwalkan waffle:prune harian di scheduler Laravel (schedule:run)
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
        // Bahasa panel: auto (pilihan pengelola di panel, lalu Accept-Language, lalu app.locale, lalu en) atau id | en | zh | ru.
        // Pilihan di panel (cookie) selalu menang. Teks: php artisan vendor:publish --tag=waffle-lang.
        'locale' => env('WAFFLE_PANEL_LOCALE', 'auto'),
        // Zona waktu tampilan panel. Kosong = APP_TIMEZONE, lalu app.timezone. Data tetap disimpan dalam app.timezone;
        // opsi ini berguna karena skeleton Laravel terbaru menulis 'timezone' => 'UTC' di config/app.php sehingga
        // APP_TIMEZONE di .env tidak dipakai aplikasi.
        'timezone' => env('WAFFLE_TIMEZONE', env('APP_TIMEZONE')),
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
        // Pesan untuk klien. Selama nilai ini tidak diubah, JSON dan halaman HTML memakai teks bawaan dalam bahasa
        // klien (lihat locale di bawah); bila diubah, teks ini dipakai apa adanya di keduanya.
        'message' => 'Request diblokir oleh firewall.',
        // Bahasa halaman blokir: auto (Accept-Language pengunjung, lalu app.locale, lalu en) atau id | en | zh | ru.
        // Teks dapat ditimpa di lang/vendor/waffle/{locale}/blocked.php (php artisan vendor:publish --tag=waffle-lang).
        'locale' => env('WAFFLE_BLOCK_LOCALE', 'auto'),
    ],
];
