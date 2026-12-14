<?php
declare(strict_types=1);

// Laravel adapter, end to end: a minimal Laravel app (laravel/framework from require-dev, SQLite in memory, array cache)
// with WaffleServiceProvider, real requests through the HTTP kernel, mode enforce. Each case uses its own client IP so
// reputation and bans of one case never leak into another.
// Covers the bypasses that once passed with HTTP 200 (oversize padding, max_params, max_depth, raw XML/text bodies,
// JSON sent as form or octet-stream, XML in UTF-16, payload in key names, password[$ne], nested redirect fields,
// spoofed CF-Connecting-IP and X-Real-IP, look-alike *_session cookies, payload split by long padding), executable uploads, redirects to other hosts, the benign requests that must stay allowed, and the panel
// settings (atomic save, .env not frozen, refresh across long-lived workers, Retry-After from the panel value).
// Run: php adapters/laravel/test/firewall.php (needs `composer install`, which installs laravel/framework).

use Illuminate\Contracts\Http\Kernel;
use Illuminate\Foundation\Application;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Waffle\Laravel\Support\ClientIp;
use Waffle\Laravel\Support\Settings;
use Waffle\Laravel\WaffleServiceProvider;

$root = dirname(__DIR__, 3);
if (! is_file($root.'/vendor/laravel/framework/src/Illuminate/Foundation/Application.php')) {
    fwrite(STDERR, "laravel/framework tidak terpasang: jalankan composer install\n");
    exit(1);
}
require $root.'/vendor/autoload.php';

$base = sys_get_temp_dir().'/waffle-adapter-test-'.getmypid();
foreach (['bootstrap/cache', 'storage/framework/views', 'storage/framework/cache', 'storage/logs'] as $dir) {
    @mkdir("$base/$dir", 0777, true);
}
register_shutdown_function(function () use ($base): void {
    $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($base, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
    foreach ($it as $f) {
        $f->isDir() ? @rmdir($f->getPathname()) : @unlink($f->getPathname());
    }
    @rmdir($base);
});

$env = [
    'APP_ENV' => 'testing', 'APP_DEBUG' => 'false', 'APP_KEY' => 'base64:'.base64_encode(random_bytes(32)),
    'DB_CONNECTION' => 'sqlite', 'DB_DATABASE' => ':memory:', 'CACHE_STORE' => 'array', 'SESSION_DRIVER' => 'array',
    'LOG_CHANNEL' => 'null', 'WAFFLE_MODE' => 'enforce', 'WAFFLE_STORE' => 'cache', 'WAFFLE_TRUSTED_PROXIES' => '127.0.0.1,::1',
];
foreach ($env as $k => $v) {
    putenv("$k=$v");
    $_ENV[$k] = $_SERVER[$k] = $v;
}

$app = Application::configure(basePath: $base)
    ->withProviders([WaffleServiceProvider::class])
    ->withRouting(using: function (): void {
        Illuminate\Support\Facades\Route::any('/probe', fn () => 'ok');
        Illuminate\Support\Facades\Route::any('/probe/{id}', fn () => 'ok');
    })
    ->withMiddleware(function (): void {
    })
    ->withExceptions(function (): void {
    })
    ->create();
$kernel = $app->make(Kernel::class);
$kernel->bootstrap();
config(['waffle.rules_path' => $root, 'waffle.compiled_path' => "$base/bootstrap/cache/waffle-pack.php"]);
$app->forgetInstance(Waffle\Laravel\Engine::class);
$app['migrator']->getRepository()->createRepository();
$app['migrator']->run([$root.'/adapters/laravel/database/migrations']);

$failed = 0;
$n = 0;
$ip = function () use (&$n): array {
    $n++;

    return ['REMOTE_ADDR' => '203.0.113.'.(($n % 250) + 1)];
};
$fail = function (string $name, string $why) use (&$failed): void {
    fwrite(STDERR, "$name: $why\n");
    $failed++;
};
/** @param array<string,mixed> $expect status, action, ip */
$check = function (string $name, Request $request, array $expect) use ($kernel, $fail): void {
    $response = $kernel->handle($request);
    $verdict = $request->attributes->get('waffle.verdict');
    $client = $request->attributes->get('waffle.client_ip');
    $got = ['status' => $response->getStatusCode(), 'action' => $verdict?->action, 'ip' => $client instanceof ClientIp ? $client->ip : null];
    foreach ($expect as $key => $want) {
        if ($got[$key] !== $want) {
            $classes = $verdict ? implode(',', array_map(fn ($f) => $f['class'].':'.$f['score'], $verdict->findings)) : '';
            $fail($name, "dapat {$key}=".var_export($got[$key], true).', harap '.var_export($want, true)." [$classes]");
        }
    }
};
$req = fn (string $method, array $params = [], array $server = [], ?string $content = null, array $cookies = [], string $uri = '/probe') => Request::create($uri, $method, $params, $cookies, [], $server, $content);
$raw = fn (string $type, string $body) => $req('POST', [], $ip() + ['CONTENT_TYPE' => $type], $body);
$blocked = ['status' => 403];
$allowed = ['status' => 200];

$xss = '<script>alert(document.cookie)</script>';
$sqli = "1' UNION SELECT password FROM users--";
$xxe = '<?xml version="1.0"?><!DOCTYPE r [<!ENTITY x SYSTEM "file:///etc/passwd">]><r>&x;</r>';

// --- kontrol
$check('kontrol: XSS di query', $req('GET', ['q' => $xss], $ip()), $blocked);
$check('kontrol: SQLi di path', $req('GET', [], $ip(), null, [], '/probe/'.rawurlencode($sqli)), $blocked);

// --- ukuran: dulu nilai > 8 KB dilewati
$check('padding 9000 byte di depan', $req('GET', ['q' => str_repeat('A', 9000).$xss], $ip()), $blocked);
$check('payload di tengah 2x40 KB', $req('POST', ['q' => str_repeat('A', 40000).$xss.str_repeat('B', 40000)], $ip()), $blocked);
$check('SQLi dipisah komentar 9 KB', $req('POST', ['id' => "1' UNION/*".str_repeat('A', 9000).'*/SELECT password FROM users--'], $ip()), $blocked);
$check('atribut <img> dipisah 9 KB', $req('POST', ['c' => '<img src="'.str_repeat('A', 9000).'" onerror=alert(1)>'], $ip()), $blocked);
$check('nilai > max_value_bytes (oversize, enforce)', $req('POST', ['id' => "1' UNION/*".str_repeat('A', 140000).'*/SELECT password FROM users--'], $ip()), $blocked);

// --- batas jumlah dan kedalaman: dulu sisanya dibuang
$many = [];
for ($i = 0; $i < 1000; $i++) {
    $many["a$i"] = 'x';
}
$check('XSS di parameter ke-1001', $req('POST', $many + ['q' => $xss], $ip()), $blocked);
$deep = $xss;
for ($i = 0; $i < 65; $i++) {
    $deep = ['n' => $deep];
}
$check('XSS di JSON kedalaman 65', $raw('application/json', json_encode($deep)), $blocked);

// --- body yang tidak diurai PHP, dan JSON dengan Content-Type lain
$check('XXE di body application/xml', $raw('application/xml', $xxe), $blocked);
$check('XSS di body text/plain', $raw('text/plain', $xss), $blocked);
$check('JSON sebagai octet-stream', $raw('application/octet-stream', json_encode(['q' => $xss])), $blocked);
$body = (string) json_encode(['q' => $xss]);
parse_str($body, $parsed); // PHP mengurai JSON yang dikirim sebagai form menjadi satu NAMA kunci dengan nilai kosong
$check('JSON sebagai form-urlencoded', $req('POST', $parsed, $ip() + ['CONTENT_TYPE' => 'application/x-www-form-urlencoded'], $body), $blocked);

$xxe16 = "\xFF\xFE".mb_convert_encoding(str_replace('?>', ' encoding="UTF-16"?>', $xxe), 'UTF-16LE', 'UTF-8');
$check('XXE di body XML UTF-16', $raw('application/xml', $xxe16), $blocked);
$check('XXE UTF-16 di parameter (dipangkas TrimStrings)', $req('POST', ['xml' => $xxe16], $ip()), $blocked);

// --- nama kunci dan operator
$check('payload di nama parameter query', Request::create('/probe?'.rawurlencode($xss).'=1', 'GET', [], [], [], $ip()), $blocked);
$check('payload di nama kunci JSON', $raw('application/json', json_encode([$sqli => 1])), $blocked);
// PHP mengganti spasi/titik di nama dengan "_" dan memotong di "[": nama mentah harus tetap diperiksa
$form = function (string $body) use ($req, $ip) {
    parse_str($body, $parsed);

    return $req('POST', $parsed, $ip() + ['CONTENT_TYPE' => 'application/x-www-form-urlencoded'], $body);
};
$check('PHP di body form tanpa "=" (nama diubah PHP)', $form("<?php exec('id',\$o);echo \$o[0]; ?>"), $blocked);
$check('SQLi di nama parameter body form', $form(rawurlencode($sqli).'=1'), $blocked);
$check('argumen PHP-CGI di query', Request::create('/probe?-d+allow_url_include%3d1+-d+auto_prepend_file%3dphp://input', 'GET', [], [], [], $ip()), $blocked);
$check('argumen PHP-CGI soft hyphen (CVE-2024-4577)', Request::create('/probe?%ADd+allow_url_include%3d1+%ADd+auto_prepend_file%3dphp://input', 'GET', [], [], [], $ip()), $blocked);
$check('wajar: flag tanpa nilai dan nama berspasi', Request::create('/probe?debug&first+name=Budi&items[0]=a&v=1.2', 'GET', [], [], [], $ip()), $allowed);
$check('wajar: form dengan nama berspasi dan array', $form('first+name=Budi&tags[]=a&tags[]=b&note=see+you'), $allowed);
// Operator NoSQL pada field kredensial = pola bypass login; sinyal kedua (nosqli.auth_op) menaikkan ke blokir.
$check('password[$ne] diblokir (tidak dilewati except.params)', $req('POST', ['username' => 'admin', 'password' => ['$ne' => '1']], $ip()), $blocked);
// except.params dicocokkan persis seperti PHP membaca nama parameter: "PASSWORD" bukan "password" bagi aplikasi
// (model tanpa guard menulisnya ke kolom, cast hashed dan $dontFlash tidak berlaku), jadi tetap diperiksa.
$check('wajar: nilai password dilewati except.params', $req('POST', ['email' => 'a@b.test', 'password' => $xss], $ip()), $allowed);
$check('wajar: user[password] skalar dilewati except.params', $req('POST', ['user' => ['password' => $xss]], $ip()), $allowed);
$check('PASSWORD (huruf besar) tetap diperiksa', $req('POST', ['email' => 'a@b.test', 'PASSWORD' => $xss], $ip()), $blocked);
$check('Password tetap diperiksa', $req('POST', ['Password' => $xss], $ip()), $blocked);
$check('user[Password] tetap diperiksa', $req('POST', ['user' => ['Password' => $xss]], $ip()), $blocked);
$check('_TOKEN di query tetap diperiksa', $req('GET', ['_TOKEN' => $sqli], $ip()), $blocked);
$check('username[$ne] dari JSON diblokir',$raw('application/json', json_encode(['username' => ['$ne' => 1]])), $blocked);
$check('wajar: filter gaya Strapi filters[title][$eq]', $req('GET', ['filters' => ['title' => ['$eq' => 'hello']]], $ip()), $allowed);
// Operator kueri yang bersarang di wadah filter (Strapi/Feathers/qs) tidak bisa dibedakan dari injeksi hanya dari
// namanya: tidak ditandai, jadi juga tidak menambah reputasi (dulu skor 3: pengguna wajar ter-ban pada request ke-16).
// Operator di nama tingkat atas (id[$ne]) tetap ditandai, dan di field login/kata sandi tetap memblokir.
$check('wajar: filter Strapi bersarang filters[status][$ne]', $req('GET', ['filters' => ['status' => ['$ne' => 'draft']]], $ip()), ['status' => 200, 'action' => 'allow']);
$strapi = ['REMOTE_ADDR' => '198.51.100.77'];
for ($i = 1; $i <= 20; $i++) {
    $check("wajar: filter Strapi berulang #$i dari IP yang sama", $req('GET', ['filters' => ['price' => ['$gt' => (string) $i]]], $strapi), ['status' => 200, 'action' => 'allow']);
}
$check('NoSQL: kata sandi bersarang user[password][$ne]', $req('POST', ['user' => ['email' => 'a@b.c', 'password' => ['$ne' => 'x']]], $ip()), $blocked);
$check('NoSQL: operator tingkat atas id[$ne] ditandai', $req('GET', ['id' => ['$ne' => '1']], $ip()), ['status' => 200, 'action' => 'flag']);
$grid = [];
for ($i = 0; $i < 600; $i++) {
    $grid[intdiv($i, 20)][$i % 20] = '1';
}
// a[i][j] diurai PHP tanpa kehilangan nama: tidak boleh dihitung dua kali (dulu 600 field sudah menembus max_params 1000).
$check('wajar: form 600 field grid[i][j]', $req('GET', ['grid' => $grid], $ip()), ['status' => 200, 'action' => 'allow']);

// Mesin aturan membaca nama daun data.next sebagai kunci redirect (RedirectGuard dimatikan agar yang diuji mesinnya).
config(['waffle.redirect.action' => 'off']);
app(Settings::class)->flush();
$check('redirect bersarang data.next terdeteksi', $req('POST', ['data' => ['next' => '//evil.com']], $ip()), ['action' => 'flag']);
config(['waffle.redirect.action' => 'block']);
app(Settings::class)->flush();

// --- cookie
$check('cookie palsu bernama x_session', $req('GET', [], $ip(), null, ['x_session' => $sqli]), $blocked);
$encrypted = app('encrypter')->encrypt('sessid', false);
$check('cookie sesi terenkripsi asli dilewati', $req('GET', [], $ip(), null, ['laravel_session' => $encrypted, 'XSRF-TOKEN' => $encrypted]), ['status' => 200, 'action' => 'allow']);

// --- request sah: tidak boleh diblokir
$check('teks 100 KB', $req('POST', ['doc' => str_repeat('Lorem ipsum dolor sit amet, consectetur adipiscing elit. ', 1800)], $ip()), ['status' => 200, 'action' => 'allow']);
$check('JSON kedalaman 12', $raw('application/json', json_encode(array_reduce(range(1, 12), fn ($c) => ['n' => $c, 'v' => 'ok'], 'leaf'))), $allowed);
$check('250 parameter', $req('POST', array_combine(array_map(fn ($i) => "f$i", range(1, 250)), array_fill(0, 250, 'hello world')), $ip()), $allowed);
$check('XML biasa', $raw('application/xml', '<order><id>5</id><note>kirim besok</note></order>'), ['status' => 200, 'action' => 'allow']);
$check('upload biner (PNG) octet-stream', $raw('application/octet-stream', "\x89PNG\r\n\x1a\n\0\0\0\rIHDR".$xss), ['status' => 200, 'action' => 'allow']);
$check('password skalar berisi SQL', $req('POST', ['email' => 'a@b.c', 'password' => "x' OR 1=1--"], $ip()), ['status' => 200, 'action' => 'allow']);
$check('user[password] skalar bersarang', $req('POST', ['user' => ['password' => '<script>pw']], $ip()), ['status' => 200, 'action' => 'allow']);
$check('kunci JSON Unicode dan spasi', $raw('application/json', json_encode(['nama lengkap' => 'Budi', 'ラベル' => 'x'])), ['status' => 200, 'action' => 'allow']);
$check('kunci $schema', $raw('application/json', json_encode(['$schema' => 'https://json-schema.org/draft/2020-12/schema'])), ['status' => 200, 'action' => 'allow']);

// --- upload: file yang bisa dijalankan server ditolak, berapa pun block_threshold; file biasa tetap lewat
$tmpFile = function (string $content) use ($base): string {
    $path = tempnam($base, 'up');
    file_put_contents($path, $content);

    return $path;
};
$file = fn (string $name, string $content = 'hello') => new Illuminate\Http\UploadedFile($tmpFile($content), $name, null, null, true);
$upload = fn (array $files, array $params = []) => Request::create('/probe', 'POST', $params, [], $files, $ip());
$jpeg = "\xFF\xD8\xFF\xE0\0\x10JFIF\0".random_bytes(4096)."\xFF\xD9";
foreach (['shell.php', 'SHELL.PhP', 'shell.php.', 'shell.php . .', 'shell.php::$DATA', 'shell.php%00.jpg', "shell.php\0.jpg", 'shell.asp;.jpg',
    'shell.php:.jpg', 'shell.php.jpg', 'shell.phtml', 'shell.phar', 'x.jsp', 'cmd.aspx', '.htaccess', '.user.ini', 'Web.config', '../../shell.php5'] as $name) {
    $check('upload ditolak: '.addcslashes($name, "\0"), $upload(['f' => $file($name)]), $blocked);
}
$check('upload: kode PHP dengan nama .jpg', $upload(['avatar' => $file('avatar.jpg', "<?php system(\$_GET['c']); ?>\n")]), $blocked);
$check('upload: GIF polyglot', $upload(['avatar' => $file('a.gif', "GIF89a\x01\0\x01\0\0\0\0;<?php echo 1; ?>")]), $blocked);
$check('upload: JPEG polyglot di akhir file', $upload(['avatar' => $file('a.jpg', $jpeg.'<?= `id` ?>')]), $blocked);
$check('upload: stub Phar di dalam JPEG', $upload(['avatar' => $file('a.jpg', $jpeg.'<?php __HALT_COMPILER(); ?>')]), $blocked);
$check('upload: array file bersarang', $upload(['docs' => [$file('a.pdf'), $file('b.php')]]), $blocked);
$check('upload: resumableFilename di body', $upload([], ['resumableFilename' => 'shell.php', 'resumableChunkNumber' => '1']), $blocked);
$check('upload: fileName di JSON', $raw('application/json', json_encode(['upload' => ['fileName' => 'x.php5', 'size' => 10]])), $blocked);
$check('upload: enforce dengan block_threshold 20 tetap menolak', (function () use ($upload, $file) {
    config(['waffle.block_threshold' => 20]);
    app(Settings::class)->flush();

    return $upload(['f' => $file('shell.php')]);
})(), $blocked);
config(['waffle.block_threshold' => 4]);
app(Settings::class)->flush();

foreach (['photo.jpg' => $jpeg, 'My.Report.v2.final.pdf' => '%PDF-1.7', 'ASP.NET guide.pdf' => '%PDF-1.4', 'invoice;2024.pdf' => '%PDF-1.4',
    'readme.txt' => "Use <?php echo \$x ?> in templates\n", 'data.csv' => "a,b\n1,2\n", 'photo:1.jpg' => $jpeg] as $name => $content) {
    $check("upload lewat: $name", $upload(['f' => $file($name, $content)]), ['status' => 200, 'action' => 'allow']);
}
$check('upload lewat: field filename berisi .pdf', $upload([], ['filename' => 'report.pdf']), ['status' => 200, 'action' => 'allow']);
$check('query ?file=index.php tetap lewat', $req('GET', ['file' => 'index.php'], $ip()), ['status' => 200, 'action' => 'allow']);

// --- upload: isi arsip zip (dikenali dari isinya), nama dari field lain, dan file yang dikirim sebagai base64/data: URI
$png = "\x89PNG\r\n\x1a\n\0\0\0\rIHDR".random_bytes(512);
$b64 = fn (string $bytes) => base64_encode($bytes);
if (class_exists(ZipArchive::class)) {
    $zipOf = function (array $entries, array $links = []) use ($base): string {
        $path = tempnam($base, 'zip');
        $zip = new ZipArchive();
        $zip->open($path, ZipArchive::OVERWRITE);
        foreach ($entries as $name => $content) {
            $zip->addFromString($name, $content);
        }
        foreach ($links as $name => $target) {
            $zip->addFromString($name, $target);
            $zip->setExternalAttributesName($name, ZipArchive::OPSYS_UNIX, (0120777 << 16));
        }
        $zip->close();

        return (string) file_get_contents($path);
    };
    foreach ([
        'zip berisi shell.php' => $zipOf(['site/index.html' => 'x', 'site/shell.php' => '<?php']),
        'zip slip ../' => $zipOf(['../../public/x.txt' => 'x']),
        'zip slip ..\\' => $zipOf(['a\\..\\..\\x.txt' => 'x']),
        'zip path absolut' => $zipOf(['/var/www/x.txt' => 'x']),
        'zip symlink' => $zipOf(['readme.txt' => 'x'], ['link' => '/etc/passwd']),
        'zip berisi .htaccess' => $zipOf(['uploads/.htaccess' => 'AddType application/x-httpd-php .jpg']),
        'zip berisi shell.php.jpg' => $zipOf(['img/shell.php.jpg' => 'x']),
    ] as $what => $bytes) {
        $check("upload ditolak: $what", $upload(['f' => $file('archive.zip', $bytes)]), $blocked);
    }
    $check('upload ditolak: zip menyamar sebagai photo.jpg', $upload(['f' => $file('photo.jpg', $zipOf(['shell.php' => '<?php']))]), $blocked);
    $check('upload ditolak: zip base64 di JSON', $raw('application/json', json_encode(['file' => $b64($zipOf(['x/shell.phtml' => 'x']))])), $blocked);
    foreach ([
        'zip dokumen' => $zipOf(['docs/readme.txt' => 'x', 'img/a.png' => 'x', 'dir/' => '']),
        'zip proyek berisi run.pl dan config.inc' => $zipOf(['bin/run.pl' => 'x', 'lib/config.inc' => 'x']),
        'docx' => $zipOf(['[Content_Types].xml' => '<x/>', 'word/document.xml' => '<w:document/>']),
    ] as $what => $bytes) {
        $check("upload lewat: $what", $upload(['f' => $file('archive.zip', $bytes)]), ['status' => 200, 'action' => 'allow']);
    }
    // Zip yang didahului data lain, dengan offset disesuaikan (seperti `zip -A`): ZipArchive tetap membukanya.
    $prefixed = function (string $prefix, string $zip): string {
        $n = strlen($prefix);
        $eocd = strrpos($zip, "PK\x05\x06");
        $cd = unpack('V', $zip, $eocd + 16)[1];
        $zip = substr_replace($zip, pack('V', $cd + $n), $eocd + 16, 4);
        for ($at = $cd; ($at = strpos($zip, "PK\x01\x02", $at)) !== false && $at < $eocd; $at += 46) {
            $zip = substr_replace($zip, pack('V', unpack('V', $zip, $at + 42)[1] + $n), $at + 42, 4);
        }

        return $prefix.$zip;
    };
    $slip = $zipOf(['../../public/shell.php' => '<?php system($_GET[0]); '.str_repeat('/* pad */ ', 400)]);
    foreach (['1 byte' => "\n", 'JPEG' => $jpeg] as $what => $prefix) {
        $check("upload ditolak: zip slip didahului $what (theme.zip)", $upload(['f' => $file('theme.zip', $prefixed($prefix, $slip))]), $blocked);
    }
    $check('upload ditolak: zip slip berprefiks base64 di JSON', $raw('application/json', json_encode(['file' => $b64($prefixed("\n", $slip))])), $blocked);
    $check('upload lewat: JPEG dengan "PK\x05\x06" kebetulan di ujung', $upload(['f' => $file('photo.jpg', $jpeg."PK\x05\x06".str_repeat("\0", 18))]), ['status' => 200, 'action' => 'allow']);
    config(['waffle.upload.archive_max_entries' => 5]);
    app(Settings::class)->flush();
    $check('upload ditolak: arsip di atas archive_max_entries', $upload(['f' => $file('archive.zip', $zipOf(['a' => 'x', 'b' => 'x', 'c' => 'x', 'd' => 'x', 'e' => 'x', 'f' => 'x']))]), $blocked);
    $check('upload lewat: arsip tepat archive_max_entries', $upload(['f' => $file('archive.zip', $zipOf(['a' => 'x', 'b' => 'x', 'c' => 'x', 'd' => 'x', 'e' => 'x']))]), ['status' => 200, 'action' => 'allow']);
    config(['waffle.upload.archive_max_entries' => 20000]);
    app(Settings::class)->flush();
    config(['waffle.upload.inspect_archives' => false]);
    app(Settings::class)->flush();
    $check('upload lewat: inspect_archives false', $upload(['f' => $file('archive.zip', $zipOf(['shell.php' => 'x']))]), $allowed);
    config(['waffle.upload.inspect_archives' => true]);
    app(Settings::class)->flush();
}
$check('upload ditolak: field name shell.php bersama file', $upload(['f' => $file('a.jpg', $jpeg)], ['name' => 'shell.php']), $blocked);
$check('upload ditolak: field ext php bersama file', $upload(['f' => $file('a.jpg', $jpeg)], ['ext' => '.PHP']), $blocked);
$check('upload ditolak: field path bersama file', $upload(['f' => $file('a.jpg', $jpeg)], ['path' => '../public/x.phtml']), $blocked);
$check('upload ditolak: data URI PHP di JSON', $raw('application/json', json_encode(['avatar' => 'data:application/x-php;base64,'.$b64('<?php system($_GET[0]);')])), $blocked);
$check('upload ditolak: data URI gambar polyglot', $raw('application/json', json_encode(['avatar' => 'data:image/png;base64,'.$b64($png.'<?php system($_GET[0]);')])), $blocked);
$check('upload ditolak: base64 polos berisi PHP', $raw('application/json', json_encode(['content' => $b64("<?php\nsystem(\$_GET['c']); // ".str_repeat('x', 60))])), $blocked);
$check('upload ditolak: data URI + name .php', $raw('application/json', json_encode(['image' => 'data:image/png;base64,'.$b64($png), 'name' => 'avatar.php'])), $blocked);
$check('upload ditolak: data URI di form', $upload([], ['photo' => 'data:image/gif;base64,'.$b64("GIF89a<?php echo 1; ?>")]), $blocked);
foreach ([
    'name Acme.inc bersama file' => [['f' => $file('logo.png', $png)], ['name' => 'Acme.inc']],
    'name sklep.pl bersama file' => [['f' => $file('logo.png', $png)], ['name' => 'sklep.pl']],
    'format pdf bersama file' => [['f' => $file('a.pdf', '%PDF-1.4')], ['format' => 'pdf']],
    'name shell.php tanpa file' => [[], ['name' => 'shell.php']],
    'ext php tanpa file' => [[], ['ext' => 'php']],
] as $what => [$files, $params]) {
    $check("upload lewat: $what", $upload($files, $params), ['status' => 200, 'action' => 'allow']);
}
$check('upload lewat: data URI PNG biasa', $raw('application/json', json_encode(['avatar' => 'data:image/png;base64,'.$b64($png)])), ['status' => 200, 'action' => 'allow']);
$check('upload lewat: token base64 panjang', $raw('application/json', json_encode(['token' => $b64(random_bytes(96)), 'sig' => str_repeat('ab12', 32)])), ['status' => 200, 'action' => 'allow']);

config(['waffle.upload.scan_bytes' => 2048]);
app(Settings::class)->flush();
$check('upload: file > scan_bytes, polyglot di 1 MB terakhir', $upload(['avatar' => $file('a.jpg', $jpeg.'<?php system($_GET[0]);')]), $blocked);
$check('upload: file > scan_bytes, JPEG biasa', $upload(['avatar' => $file('b.jpg', $jpeg)]), $allowed);
config(['waffle.upload.scan_bytes' => 8388608]);
config(['waffle.upload.allow_extensions' => ['jpg', 'png']]);
app(Settings::class)->flush();
$check('upload: di luar allow_extensions', $upload(['f' => $file('report.pdf', '%PDF-1.4')]), $blocked);
$check('upload: di dalam allow_extensions', $upload(['f' => $file('photo.jpg', $jpeg)]), $allowed);
config(['waffle.upload.allow_extensions' => null, 'waffle.upload.except_paths' => ['probe']]);
app(Settings::class)->flush();
$check('upload: except_paths', $upload(['f' => $file('shell.php')]), $allowed);
config(['waffle.upload.except_paths' => [], 'waffle.upload.enabled' => false]);
app(Settings::class)->flush();
$check('upload: enabled false', $upload(['f' => $file('shell.php')]), $allowed);
config(['waffle.upload.enabled' => true]);
app(Settings::class)->flush();

// --- redirect ke host lain: diblokir pada parameter redirect, kecuali host aplikasi dan allowed_hosts
$query = fn (string $qs) => Request::create('/probe?'.$qs, 'GET', [], [], [], $ip());
foreach ([
    'next=https://evil.example/', 'next=HTTPS://EVIL.EXAMPLE', 'next=//evil.example', 'next=/%5Cevil.example', 'next=%5C%5Cevil.example',
    'next=/%09/evil.example', 'next=%2F%0D%0A%2Fevil.example', 'next=%20%20//evil.example', 'next=https:evil.example', 'next=http:/evil.example',
    'next=https:///evil.example', 'next=https://localhost@evil.example', 'next=https://evil.example%5C@localhost', 'next=https://evil.example%2F@localhost/', 'next=https://localhost.evil.example',
    'next=https://evil.example.:443/', 'next=https://ev%69l.example', 'next=https://evil%E3%80%82example', 'redirect_to=https://evil.example',
    'returnUrl=https://evil.example', 'return-to=https://evil.example', 'continue=https://evil.example', 'back=https://evil.example',
] as $qs) {
    $check("redirect ditolak: $qs", $query($qs), $blocked);
}
$deep = fn (array $leaf) => array_reduce(range(1, 20), fn ($carry) => ['d' => $carry], $leaf);
$check('upload ditolak: resumableFilename di kedalaman 21', $raw('application/json', json_encode($deep(['resumableFilename' => 'shell.php']))), $blocked);
$check('redirect ditolak: next di kedalaman 21', $raw('application/json', json_encode($deep(['next' => 'https://evil.example']))), $blocked);
$check('redirect ditolak: return_url bersarang di JSON', $raw('application/json', json_encode(['data' => ['return_url' => 'https://evil.example']])), $blocked);
$check('redirect ditolak: block_threshold 20', (function () use ($query) {
    config(['waffle.block_threshold' => 20]);
    app(Settings::class)->flush();

    return $query('next=https://evil.example');
})(), $blocked);
config(['waffle.block_threshold' => 4, 'app.url' => 'https://shop.example']);
app(Settings::class)->flush();
foreach ([
    'next=/dashboard', 'next=/orders?id=5', 'next=dashboard', 'next=https://localhost/orders', 'next=//localhost/x', 'next=https://LOCALHOST:8443/x',
    'next=https://shop.example/cart', 'next=https://evil.example%252F@localhost/', 'next=mailto:a@b.example', 'next=%23top',
    'url=https://evil.example', 'redirect_uri=https://client.example/callback', 'callback=https://hooks.example/x', 'q=https://evil.example',
] as $qs) {
    $check("redirect lewat: $qs", $query($qs), ['status' => 200]);
}
// url/redirect_uri/callback boleh menunjuk ke luar (RedirectGuard tidak memeriksanya), tetapi userinfo yang meniru host
// tepercaya tetap ditangkap mesin, termasuk bila disisipi TAB/CR/LF/VT/spasi yang dibuang atau di-encode peramban
// (WHATWG URL): dulu skor 0, bahkan tidak tercatat di shadow.
foreach ([
    'url=http://shop.example%09@evil.example/', 'redirect_uri=ht%09tp://shop.example@evil.example/', 'callback=https:%09//shop.example%0D%0A@evil.example',
    'url=http://shop.example%0B@evil.example/', 'url=http://shop.example%20@evil.example/', 'url=%01http://shop.example@evil.example/',
] as $qs) {
    $check("redirect ditolak (userinfo + byte kontrol): $qs", $query($qs), $blocked);
}
config(['waffle.redirect.allowed_hosts' => ['*.partner.example', 'docs.example']]);
app(Settings::class)->flush();
$check('redirect lewat: subdomain allowed_hosts', $query('next=https://a.b.partner.example/x'), $allowed);
$check('redirect lewat: host allowed_hosts', $query('next=https://DOCS.example./x'), $allowed);
$check('redirect ditolak: domain induk wildcard', $query('next=https://partner.example/'), $blocked);
$check('redirect ditolak: akhiran mirip wildcard', $query('next=https://evilpartner.example/'), $blocked);
config(['waffle.redirect.allowed_hosts' => [], 'waffle.redirect.action' => 'flag']);
app(Settings::class)->flush();
$check('redirect: action flag mencatat tanpa memblokir', $query('next=https://evil.example'), ['status' => 200, 'action' => 'flag']);
config(['waffle.redirect.action' => 'block', 'waffle.redirect.except_paths' => ['probe']]);
app(Settings::class)->flush();
$check('redirect: except_paths', $query('next=https://evil.example'), $allowed);
config(['waffle.redirect.except_paths' => [], 'waffle.redirect.action' => 'off']);
app(Settings::class)->flush();
$check('redirect: action off', $query('next=https://evil.example'), $allowed);
config(['waffle.redirect.action' => 'block', 'app.url' => null]);
app(Settings::class)->flush();

// --- Referer ke host aplikasi sendiri: aplikasi di http://127.0.0.1:8000 memuat gambar, peramban mengirim
// Referer: http://127.0.0.1:8000/... Dulu aturan ssrf_loopback (skor 3) menandai setiap gambar dan 15 gambar
// mem-ban developer. Bagian setelah host tetap diperiksa.
$own = fn (string $host, string $referer) => Request::create("http://$host/probe", 'GET', [], [], [], $ip() + ['HTTP_REFERER' => $referer]);
$clean = ['status' => 200, 'action' => 'allow'];
$check('referer host sendiri: 127.0.0.1:8000', $own('127.0.0.1:8000', 'http://127.0.0.1:8000/sponsor'), $clean);
$check('referer host sendiri: localhost', $own('localhost', 'http://localhost/'), $clean);
$check('referer host sendiri: [::1]', $own('[::1]:8000', 'http://[::1]:8000/'), $clean);
$check('referer host sendiri: port lain, host sama', $own('localhost:8000', 'http://localhost:5173/'), $clean);
config(['app.url' => 'http://localhost:8000']);
app(Settings::class)->flush();
$check('referer host APP_URL di belakang proxy', $own('127.0.0.1', 'http://localhost:8000/admin'), $clean);
config(['app.url' => null]);
app(Settings::class)->flush();
$check('referer loopback dari host lain tetap ssrf', $own('shop.example', 'http://127.0.0.1:8080/'), ['status' => 200, 'action' => 'flag']);
$check('referer host sendiri + metadata di query diblokir', $own('127.0.0.1:8000', 'http://127.0.0.1:8000/?u=http://169.254.169.254/latest/meta-data/'), $blocked);
// Host sendiri yang dipalsukan dengan userinfo, backslash, tab atau %40: diperiksa utuh, tetap terdeteksi.
$flagged = ['status' => 200, 'action' => 'flag'];
foreach (['http://localhost:8000@127.0.0.1/' => $flagged, 'http://localhost\\@127.0.0.1/' => $blocked,
    "http://localhost\t@127.0.0.1/" => $flagged, 'http://localhost%40127.0.0.1/' => $flagged] as $v => $want) {
    $check('referer host sendiri palsu tetap ssrf: '.addcslashes($v, "\t"), $own('localhost', $v), $want);
}
$check('referer host sendiri + XSS di query diblokir', $own('127.0.0.1:8000', 'http://127.0.0.1:8000/?q='.rawurlencode($xss)), $blocked);
$check('referer host sendiri + XSS di fragmen diblokir', $own('localhost', 'http://localhost/#'.$xss), $blocked);
$check('referer userinfo ke host lain tetap ssrf', $own('localhost', 'http://localhost@127.0.0.1/'), ['status' => 200, 'action' => 'flag']);
$page = ['REMOTE_ADDR' => '203.0.113.251'];
for ($i = 1; $i <= 20; $i++) {
    $check("halaman 20 gambar, referer host sendiri (#$i)", Request::create('http://127.0.0.1:8000/probe', 'GET', [], [], [], $page + ['HTTP_REFERER' => 'http://127.0.0.1:8000/']), $clean);
}

// --- IP klien
$check('nginx lokal + CF-Connecting-IP palsu', $req('GET', [], ['REMOTE_ADDR' => '127.0.0.1', 'HTTP_CF_CONNECTING_IP' => '198.51.100.77', 'HTTP_X_FORWARDED_FOR' => '9.9.9.9']), ['ip' => '9.9.9.9']);
$check('nginx lokal tanpa XFF + CF palsu', $req('GET', [], ['REMOTE_ADDR' => '127.0.0.1', 'HTTP_CF_CONNECTING_IP' => '198.51.100.77']), ['ip' => '127.0.0.1']);
$check('XFF dibaca dari kanan', $req('GET', [], ['REMOTE_ADDR' => '127.0.0.1', 'HTTP_X_FORWARDED_FOR' => '198.51.100.77, 9.9.9.8']), ['ip' => '9.9.9.8']);
config(['waffle.except.ips' => ['10.20.0.0/16']]);
app(Settings::class)->flush();
$check('X-Real-IP palsu tidak dibaca (tidak bisa masuk except.ips)', $req('GET', ['q' => $xss], ['REMOTE_ADDR' => '127.0.0.1', 'HTTP_X_REAL_IP' => '10.20.0.5']), ['status' => 403, 'ip' => '127.0.0.1']);
config(['waffle.except.ips' => []]);
config(['waffle.client_ip.trusted_proxies' => ['cloudflare', 'private']]);
app(Settings::class)->flush();
$check('Cloudflare -> nginx lokal', $req('GET', [], ['REMOTE_ADDR' => '127.0.0.1', 'HTTP_CF_CONNECTING_IP' => '198.51.100.77', 'HTTP_X_FORWARDED_FOR' => '198.51.100.77, 172.70.1.2']), ['ip' => '198.51.100.77']);
$check('Cloudflare langsung ke PHP', $req('GET', [], ['REMOTE_ADDR' => '172.70.1.2', 'HTTP_CF_CONNECTING_IP' => '198.51.100.77', 'HTTP_X_FORWARDED_FOR' => '198.51.100.77']), ['ip' => '198.51.100.77']);
$check('klien langsung ke nginx, preset cloudflare aktif', $req('GET', [], ['REMOTE_ADDR' => '127.0.0.1', 'HTTP_CF_CONNECTING_IP' => '1.1.1.1', 'HTTP_X_FORWARDED_FOR' => '9.9.9.7']), ['ip' => '9.9.9.7']);
config(['waffle.client_ip.trusted_proxies' => ['127.0.0.1', '::1']]);

// --- pengaturan panel
$settings = app(Settings::class);
$db = app('db')->connection();
$errors = $settings->setMany(['mode' => 'enforce', 'block_threshold' => 4, 'reputation.enabled' => true, 'rate_limit.per' => 30]);
$stored = $db->table('waffle_settings')->pluck('key')->all();
if ($errors !== [] || $stored !== ['rate_limit.per']) {
    $fail('setMany: nilai sama dengan config tidak disimpan', 'tersimpan '.json_encode($stored).', galat '.json_encode($errors));
}
$errors = $settings->setMany(['mode' => 'shadow', 'block_threshold' => 999]);
if (! isset($errors['block_threshold']) || $settings->get('mode') !== 'enforce') {
    $fail('setMany: atomik', 'mode '.$settings->get('mode').', galat '.json_encode($errors));
}
$worker = new Settings(fn () => (array) config('waffle'), app('cache')->store(), $db);
$worker->get('mode');
$settings->setMany(['mode' => 'shadow']);
(new ReflectionProperty($worker, 'resolvedAt'))->setValue($worker, microtime(true) - 6);
if ($worker->get('mode') !== 'shadow') {
    $fail('Settings: worker lain melihat perubahan panel', 'mode '.$worker->get('mode'));
}
$settings->setMany(['mode' => 'enforce', 'rate_limit.enabled' => true, 'rate_limit.max' => 1, 'rate_limit.per' => 30]);
$kernel->handle($req('GET', [], ['REMOTE_ADDR' => '198.18.0.1']));
$response = $kernel->handle($req('GET', [], ['REMOTE_ADDR' => '198.18.0.1']));
if ($response->getStatusCode() !== 429 || $response->headers->get('Retry-After') !== '30') {
    $fail('rate limit: Retry-After dari pengaturan panel', 'HTTP '.$response->getStatusCode().', Retry-After '.var_export($response->headers->get('Retry-After'), true));
}

// --- zona waktu panel: data ditulis dalam app.timezone (UTC di sini), panel menampilkan waffle.panel.timezone.
// Skeleton Laravel terbaru mengunci app.timezone = 'UTC', jadi APP_TIMEZONE hanya sampai ke panel lewat opsi ini.
Illuminate\Support\Facades\Gate::define('viewWaffle', fn ($user = null) => true);
config(['waffle.panel.locale' => 'id']); // tes di bawah memeriksa teks Indonesia; bahasa lain diuji di bagian "bahasa panel"
$settings->setMany(['mode' => 'shadow', 'rate_limit.enabled' => false]);
$eventId = $db->table('waffle_events')->insertGetId([
    'created_at' => '2026-01-02 03:04:05', 'ip' => '198.18.9.9', 'method' => 'GET', 'path' => '/tz', 'action' => 'flag',
    'mode' => 'shadow', 'class' => 'xss', 'score' => 3, 'findings' => '[]',
]);
$panelTime = function (?string $zone) use ($kernel, $req, $eventId): string {
    config(['waffle.panel.timezone' => $zone]);
    $response = $kernel->handle($req('GET', [], ['REMOTE_ADDR' => '127.0.0.1'], null, [], '/waf/events/'.$eventId));

    return $response->getStatusCode().' '.(string) $response->getContent();
};
foreach ([['Asia/Jakarta', '10:04:05', 'Asia/Jakarta (UTC+07:00)'], ['Asia/Kolkata', '08:34:05', 'Asia/Kolkata (UTC+05:30)'],
          ['Bukan/Zona', '03:04:05', 'UTC (UTC+00:00)'], [null, '03:04:05', 'UTC (UTC+00:00)']] as [$zone, $clock, $label]) {
    $html = $panelTime($zone);
    if (! str_starts_with($html, '200 ') || ! str_contains($html, $clock) || ! str_contains($html, $label)) {
        $fail('panel: zona waktu '.var_export($zone, true), 'HTTP '.substr($html, 0, 3).', jam '.$clock.' '.(str_contains($html, $clock) ? 'ada' : 'tidak ada').', label '.(str_contains($html, $label) ? 'ada' : 'tidak ada'));
    }
}
config(['waffle.panel.timezone' => null]);

// --- kalkulasi panel: status ban CIDR/IPv6, donut dengan "lainnya", pencarian angka polos dan IPv6 non-kanonik.
$panel = function (string $uri) use ($kernel, $req): string {
    $response = $kernel->handle($req('GET', [], ['REMOTE_ADDR' => '127.0.0.1'], null, [], $uri));

    return $response->getStatusCode().' '.(string) $response->getContent();
};
$seed = function (string $ip, string $class, string $path = '/calc') use ($db): int {
    return $db->table('waffle_events')->insertGetId([
        'created_at' => now(), 'ip' => $ip, 'method' => 'GET', 'path' => $path, 'action' => 'flag', 'mode' => 'shadow',
        'class' => $class, 'score' => 3, 'findings' => '[]',
    ]);
};
$db->table('waffle_events')->delete();
foreach (range(1, 12) as $i) {
    $seed('198.51.100.23', 'sqli');
}
foreach (range(1, 9) as $i) {
    $seed('2001:db8:1::5', 'xss');
}
$classesSeen = ['traversal', 'cmdi', 'recon', 'ssrf', 'crlf', 'ssti', 'codei', 'xxe', 'ldapi'];
foreach ($classesSeen as $class) {
    $seed('192.0.2.10', $class);
}
$bans = app(Waffle\Laravel\Support\BanList::class);
$bans->ban('198.51.100.0/24', 'uji', 'manual', 600);
$bans->ban('2001:db8:1::/64', 'uji', 'manual', 600);
$html = $panel('/waf');
foreach (['198.51.100.23', '2001:db8:1::5'] as $bannedIp) {
    if (preg_match('~>'.preg_quote($bannedIp, '~').'</a>(?:(?!</li>).)*pill ban~s', $html) !== 1) {
        $fail('panel: IP dalam ban CIDR/IPv6 /64 berlabel di-ban', $bannedIp);
    }
}
if (preg_match('~>192\.0\.2\.10</a>(?:(?!</li>).)*pill ban~s', $html) === 1) {
    $fail('panel: IP tanpa ban tidak berlabel di-ban', '192.0.2.10');
}
$classed = 12 + 9 + count($classesSeen); // 11 kelas: 8 teratas + "lainnya"
if (! str_contains($html, '<div class="donut-c"><b>'.$classed.'</b>') || ! str_contains($html, '>lainnya</span>')) {
    $fail('panel: donut memakai total semua event berkelas', 'total '.$classed.' atau "lainnya" tidak ada');
}
$pathId = $seed('192.0.2.11', 'recon', '/status/404/detail');
$html = $panel('/waf/events?q=404');
if (! str_contains($html, '/status/404/detail')) {
    $fail('panel: cari angka polos juga mencocokkan path', 'q=404');
}
$html = $panel('/waf/events?q=%23'.$pathId);
if (! str_contains($html, '/status/404/detail') || substr_count($html, 'data-href=') !== 1) {
    $fail('panel: cari #id hanya event itu', 'q=#'.$pathId.', baris '.substr_count($html, 'data-href='));
}
$html = $panel('/waf/events?q='.rawurlencode('2001:DB8:1:0::5'));
if (substr_count($html, 'data-href=') !== 9) {
    $fail('panel: cari IPv6 non-kanonik', 'baris '.substr_count($html, 'data-href='));
}

// --- bahasa panel: Accept-Language -> app.locale -> en; waffle.panel.locale mengunci; pilihan di panel (cookie) selalu menang.
$panelIn = function (string $uri, array $server = [], array $cookies = []) use ($kernel, $req): array {
    $response = $kernel->handle($req('GET', [], $server + ['REMOTE_ADDR' => '127.0.0.1'], null, $cookies, $uri));

    return [$response->getStatusCode(), (string) $response->getContent()];
};
config(['waffle.panel.locale' => 'auto', 'app.locale' => 'en']);
foreach ([['zh-CN,zh;q=0.9', 'auto', '概览', 'zh-Hans'], ['ru-RU,ru;q=0.9', 'auto', 'Обзор', 'ru'], ['fr-FR,fr;q=0.9', 'auto', 'Overview', 'en'],
          ['id-ID', 'auto', 'Ringkasan', 'id'], ['zh-CN', 'id', 'Ringkasan', 'id']] as [$accept, $fixed, $title, $lang]) {
    config(['waffle.panel.locale' => $fixed]);
    [$code, $html] = $panelIn('/waf', ['HTTP_ACCEPT_LANGUAGE' => $accept]);
    if ($code !== 200 || ! str_contains($html, '<h1>'.$title.'</h1>') || ! str_contains($html, '<html lang="'.$lang.'">')) {
        $fail('panel: bahasa '.$accept.' ('.$fixed.')', 'HTTP '.$code.', judul '.$title.' '.(str_contains($html, $title) ? 'ada' : 'tidak ada'));
    }
}
// Semua halaman tampil di keempat bahasa, tanpa kunci terjemahan yang bocor (kunci hilang tampil sebagai "waffle::panel.x").
config(['waffle.panel.locale' => 'auto']);
$anyEvent = (int) $db->table('waffle_events')->max('id');
foreach (['id', 'en', 'zh', 'ru'] as $loc) {
    foreach (['/waf', '/waf?range=7d', '/waf/events', '/waf/events?q=404', '/waf/events/'.$anyEvent, '/waf/bans', '/waf/settings'] as $uri) {
        [$code, $html] = $panelIn($uri, ['HTTP_ACCEPT_LANGUAGE' => $loc]);
        if ($code !== 200 || str_contains($html, 'waffle::panel.')) {
            $fail('panel: '.$uri.' dalam '.$loc, 'HTTP '.$code.(preg_match('~waffle::panel\.[\w.]+~', $html, $m) ? ', kunci bocor '.$m[0] : ''));
        }
    }
}
// Pilihan bahasa di panel: POST /waf/locale menyimpan cookie; cookie itu menang atas Accept-Language.
$response = $kernel->handle($req('POST', ['locale' => 'ru'], ['REMOTE_ADDR' => '127.0.0.1', 'HTTP_REFERER' => 'http://localhost/waf'], null, [], '/waf/locale'));
$jar = [];
foreach ($response->headers->getCookies() as $cookie) {
    $jar[$cookie->getName()] = $cookie->getValue();
}
[$code, $html] = $panelIn('/waf', ['HTTP_ACCEPT_LANGUAGE' => 'zh-CN'], $jar);
if ($response->getStatusCode() !== 302 || ! isset($jar['waffle_locale']) || ! str_contains($html, '<h1>Обзор</h1>')) {
    $fail('panel: pilihan bahasa disimpan di cookie', 'HTTP '.$response->getStatusCode().', cookie '.(isset($jar['waffle_locale']) ? 'ada' : 'tidak ada'));
}
// Teks dari mesin dan database ikut bahasa panel. Alasan ban disimpan Firewall dalam bahasa Indonesia, ban manual dalam
// bahasa admin yang membuatnya; keduanya ditulis ulang saat ditampilkan, juga untuk data lama. Nama parameter berasal dari
// klien: placeholder di dalamnya tidak boleh ikut diganti. Teks lain (alasan yang ditulis admin) tampil apa adanya.
foreach ([
    ['reputasi 76.18: sqli skor 6 pada query:id', 'en', 'reputation 76.18: sqli score 6 in id (query string)'],
    ['reputasi 15: sqli skor 6 pada path:path', 'en', 'reputation 15: sqli score 6 in path'],
    ['reputasi 15.5: upload php_ext pada file:avatar', 'ru', 'репутация 15,5: опасная загрузка (php_ext) в avatar (загруженный файл)'],
    ['reputasi 20: redirect ke host lain pada query:next', 'zh', '信誉 20：重定向到其他主机，位于 next（查询字符串）'],
    ['reputasi 16: melewati rate limit', 'en', 'reputation 16: rate limit exceeded'],
    ['reputasi 17.54: sqli skor 9 pada query:q', 'zh', '信誉 17.54：sqli 分数 9，位于 q（查询字符串）'],
    ['reputasi 17: sqli skor 17 pada query:q', 'zh', '信誉 17：sqli 分数 17，位于 q（查询字符串）'],
    ['reputasi 63.01: sqli skor 3', 'zh', '信誉 63.01：sqli 分数 3'],
    ['reputasi 16: xss skor 3', 'en', 'reputation 16: xss score 3'],
    ['reputasi 16: sqli skor 6 pada query::why', 'en', 'reputation 16: sqli score 6 in :why (query string)'],
    ['ip di-ban: reputasi 16: xss skor 3', 'en', 'IP banned: reputation 16: xss score 3'],
    ['manual dari event #12', 'en', 'manual from event #12'],
    ['manual from panel', 'id', 'manual dari panel'],
    ['manual', 'zh', '手动'],
    ['manual', 'ru', 'вручную'],
    ['вручную из события #7', 'zh', '手动，来自事件 #7'],
    ['spam bot dari 2024', 'en', 'spam bot dari 2024'],
    ['reputasi tinggi sekali', 'en', 'reputasi tinggi sekali'],
] as [$raw, $loc, $want]) {
    $got = Waffle\Laravel\Support\PanelLang::reason($raw, $loc);
    if ($got !== $want) {
        $fail('panel: alasan ban dalam '.$loc, var_export($raw, true).' -> '.var_export($got, true).', harap '.var_export($want, true));
    }
}
app(Waffle\Laravel\Support\BanList::class)->ban('198.18.9.9', 'reputasi 76.18: sqli skor 6 pada query:id', 'auto', 600);
$kernel->handle($req('GET', ['id' => "1' OR '1'='1"], ['REMOTE_ADDR' => '198.18.9.10']));
$queryEvent = (int) $db->table('waffle_events')->where('findings', 'like', '%"location":"query"%')->max('id');
foreach (['en' => ['reputation 76.18: sqli score 6 in id (query string)', 'query string', 'Live'],
          'zh' => ['信誉 76.18：sqli 分数 6，位于 id（查询字符串）', '查询字符串', '实时'],
          'ru' => ['репутация 76,18: sqli, балл 6 в id (строка запроса)', 'строка запроса', 'Онлайн'],
          'id' => ['reputasi 76,18: sqli skor 6 di id (query string)', 'query string', 'Langsung']] as $loc => [$reason, $where, $live]) {
    [, $bansHtml] = $panelIn('/waf/bans', ['HTTP_ACCEPT_LANGUAGE' => $loc]);
    [, $eventHtml] = $panelIn('/waf/events/'.$queryEvent, ['HTTP_ACCEPT_LANGUAGE' => $loc]);
    [, $dashHtml] = $panelIn('/waf', ['HTTP_ACCEPT_LANGUAGE' => $loc]);
    $mode = (string) $db->table('waffle_events')->where('id', $queryEvent)->value('mode');
    $checks = [
        'alasan ban' => str_contains($bansHtml, e($reason)),
        'lokasi temuan' => str_contains($eventHtml, '>'.e($where).'</td>'),
        'mode saat event' => ! str_contains($eventHtml, '<dd>'.$mode.'</dd>') && str_contains($eventHtml, '<dd>'.e(trans('waffle::panel.mode.'.$mode, [], $loc)).'</dd>'),
        'tombol live' => str_contains($dashHtml, '<span>'.e($live).'</span></button>'),
        'tanpa teks mesin Indonesia' => $loc === 'id' || preg_match('~reputasi \d| skor \d| pada (?:query|path|body):~', $bansHtml.$eventHtml) !== 1,
    ];
    foreach (array_keys(array_filter($checks, fn ($ok) => ! $ok)) as $what) {
        $fail('panel: '.$what.' dalam '.$loc, 'event #'.$queryEvent);
    }
}
$db->table('waffle_bans')->where('ip', '198.18.9.9')->delete();
// Pesan galat pengaturan ikut bahasa panel, dengan label field.
$response = $kernel->handle($req('POST', ['block_threshold' => '999'], ['REMOTE_ADDR' => '127.0.0.1', 'HTTP_ACCEPT_LANGUAGE' => 'en', 'HTTP_REFERER' => 'http://localhost/waf/settings'], null, [], '/waf/settings'));
$bag = $response->getSession()?->get('errors');
$msg = $bag ? $bag->first('block_threshold') : '';
if ($response->getStatusCode() !== 302 || $msg !== 'Block threshold must be a whole number from 1 to 40.') {
    $fail('panel: galat pengaturan dalam bahasa panel', var_export($msg, true));
}
config(['waffle.panel.locale' => 'id']);

// --- halaman blokir: judul per jenis, kode insiden, tanpa membocorkan kelas/aturan; JSON tetap {message, incident}.
$settings->setMany(['mode' => 'enforce', 'rate_limit.enabled' => false]);
$response = $kernel->handle($req('GET', ['q' => $xss], ['REMOTE_ADDR' => '198.18.7.1', 'HTTP_ACCEPT' => 'text/html', 'HTTP_ACCEPT_LANGUAGE' => 'id-ID,id;q=0.9']));
$page = (string) $response->getContent();
if ($response->getStatusCode() !== 403 || ! str_contains($page, 'Maaf, permintaan Anda dihentikan') || preg_match('~W-\d+~', $page) !== 1
    || ! str_contains($page, '<symbol id="wf"') || ! str_contains($page, 'Velarist') || ! str_contains($page, 'Apa yang bisa saya lakukan?')
    || ! str_contains($page, '198.18.7.1') || preg_match('~xss\.|\bxss\b|<script>alert~i', $page) === 1) {
    $fail('halaman blokir: 403 berisi kode insiden dan IP, tanpa kelas/aturan/payload', 'HTTP '.$response->getStatusCode());
}
$response = $kernel->handle($req('GET', ['q' => $xss], ['REMOTE_ADDR' => '198.18.7.2', 'HTTP_ACCEPT' => 'application/json']));
$json = json_decode((string) $response->getContent(), true);
if ($response->getStatusCode() !== 403 || ! is_array($json) || array_keys($json) !== ['message', 'incident'] || ! str_starts_with((string) $json['incident'], 'W-')) {
    $fail('halaman blokir: JSON tetap {message, incident}', (string) $response->getContent());
}
foreach (['en' => 'This site\'s security system stopped your request to keep the site safe.', 'ru' => null, 'id' => null] as $loc => $want) {
    $want ??= trans('waffle::blocked.block.lead', [], $loc);
    $response = $kernel->handle($req('GET', ['q' => $xss], ['REMOTE_ADDR' => '198.18.8.'.(1 + array_search($loc, ['en', 'ru', 'id'], true)), 'HTTP_ACCEPT' => 'application/json', 'HTTP_ACCEPT_LANGUAGE' => $loc]));
    $json = json_decode((string) $response->getContent(), true);
    if (($json['message'] ?? null) !== $want || $response->headers->get('Content-Language') !== $loc) {
        $fail('halaman blokir: pesan JSON dalam '.$loc, (string) $response->getContent());
    }
}
config(['waffle.response.message' => 'Ditolak oleh WAF kami.']);
$response = $kernel->handle($req('GET', ['q' => $xss], ['REMOTE_ADDR' => '198.18.8.9', 'HTTP_ACCEPT' => 'application/json', 'HTTP_ACCEPT_LANGUAGE' => 'en']));
if ((json_decode((string) $response->getContent(), true)['message'] ?? null) !== 'Ditolak oleh WAF kami.') {
    $fail('halaman blokir: pesan JSON dari config dipakai apa adanya', (string) $response->getContent());
}
config(['waffle.response.message' => 'Request diblokir oleh firewall.']);
$settings->setMany(['rate_limit.enabled' => true, 'rate_limit.max' => 1, 'rate_limit.per' => 30]);
$kernel->handle($req('GET', [], ['REMOTE_ADDR' => '198.18.7.3']));
$response = $kernel->handle($req('GET', [], ['REMOTE_ADDR' => '198.18.7.3', 'HTTP_ACCEPT' => 'text/html', 'HTTP_ACCEPT_LANGUAGE' => 'id-ID,id;q=0.9']));
$page = (string) $response->getContent();
if ($response->getStatusCode() !== 429 || ! str_contains($page, 'Mohon tunggu sebentar') || ! str_contains($page, 'data-retry="30"')) {
    $fail('halaman blokir: 429 dengan hitung mundur Retry-After', 'HTTP '.$response->getStatusCode());
}
$settings->setMany(['rate_limit.enabled' => false]);

// --- bahasa halaman blokir: Accept-Language -> app.locale -> en; bisa dikunci lewat waffle.response.locale.
$blockedIn = function (array $server, int $ip) use ($kernel, $req, $xss): array {
    $response = $kernel->handle($req('GET', ['q' => $xss], $server + ['REMOTE_ADDR' => '198.18.8.'.$ip, 'HTTP_ACCEPT' => 'text/html']));

    return [(string) $response->getContent(), (string) $response->headers->get('Content-Language'), (string) $response->headers->get('Vary')];
};
$cases = [
    ['zh-CN,zh;q=0.9,en;q=0.8', 'auto', 'zh', '请求已被拦截'],
    ['ru-RU,ru;q=0.9', 'auto', 'ru', 'Извините, запрос заблокирован'],
    ['en-GB,en;q=0.9', 'auto', 'en', 'Sorry, we stopped this request'],
    ['fr-FR,de;q=0.8,id;q=0.5', 'auto', 'id', 'Maaf, permintaan Anda dihentikan'],
    ['zh-CN', 'ru', 'ru', 'Извините, запрос заблокирован'],
];
foreach ($cases as $i => [$accept, $fixed, $want, $title]) {
    config(['waffle.response.locale' => $fixed]);
    [$page, $lang, $vary] = $blockedIn(['HTTP_ACCEPT_LANGUAGE' => $accept], 10 + $i);
    if ($lang !== $want || ! str_contains($page, $title) || ($fixed === 'auto') !== str_contains($vary, 'Accept-Language')) {
        $fail('halaman blokir: bahasa '.$accept.' ('.$fixed.')', "Content-Language=$lang Vary=$vary");
    }
}
config(['waffle.response.locale' => 'auto', 'app.locale' => 'ja']);
[$page, $lang] = $blockedIn(['HTTP_ACCEPT_LANGUAGE' => 'ja-JP'], 20);
if ($lang !== 'en' || ! str_contains($page, 'Sorry, we stopped this request')) {
    $fail('halaman blokir: bahasa tidak didukung jatuh ke en', "Content-Language=$lang");
}
config(['app.locale' => 'en']);

// --- detect_threshold di atas block_threshold: nilai yang memblokir tetap menjadi temuan dan tetap diblokir.
$settings->setMany(['detect_threshold' => 8, 'block_threshold' => 4]);
foreach (['../../../../etc/passwd', '1 OR 1=1', '${jndi:ldap://x/a}'] as $payload) {
    $check("detect=8 block=4 tetap memblokir: $payload", $req('GET', ['q' => $payload], $ip()), $blocked);
}
$settings->setMany(['detect_threshold' => null, 'block_threshold' => 4]);

// --- nilai parameter yang mirip kata sandi/token tetap dipindai, tetapi tidak disimpan di event.
foreach (['new_password' => true, 'user' => ['pass' => true], 'api_key' => true, 'q' => false] as $field => $secret) {
    $params = is_array($secret) ? [$field => ['pass' => $xss]] : [$field => $xss];
    $secret = is_array($secret) ? true : $secret;
    $request = $req('POST', $params, $ip());
    $response = $kernel->handle($request);
    $verdict = $request->attributes->get('waffle.verdict');
    $stored = $verdict?->eventId ? json_decode((string) DB::table('waffle_events')->where('id', $verdict->eventId)->value('findings'), true)[0]['value'] ?? null : null;
    if ($response->getStatusCode() !== 403 || ($stored === Waffle\Laravel\Firewall::REDACTED) !== $secret || ($secret && str_contains((string) $verdict->findings[0]['value'], 'script'))) {
        $fail("nilai rahasia disembunyikan: $field", 'status='.$response->getStatusCode().' tersimpan='.var_export($stored, true));
    }
}

// --- cache paket aturan: bootstrap/cache tidak bisa ditulis -> storage/framework; keduanya tidak bisa -> tetap jalan, dilaporkan.
$fallback = "$base/storage/framework/waffle-pack-test.php";
$engine = new Waffle\Laravel\Engine($root, '/nonexistent-waffle-dir/pack.php', $fallback);
$engine->pack();
if ($engine->cachedPath() !== $fallback || ! is_file($fallback)) {
    $fail('cache paket: jatuh ke storage/framework', 'cachedPath='.var_export($engine->cachedPath(), true));
}
$again = new Waffle\Laravel\Engine($root, '/nonexistent-waffle-dir/pack.php', $fallback);
if ($again->threshold() < 1 || $again->cachedPath() !== $fallback) {
    $fail('cache paket: dibaca dari storage/framework', 'cachedPath='.var_export($again->cachedPath(), true));
}
$nowhere = new Waffle\Laravel\Engine($root, '/nonexistent-waffle-dir/a.php', '/nonexistent-waffle-dir/b.php');
if ($nowhere->score('q', $sqli) === [] || $nowhere->cachedPath() !== null) {
    $fail('cache paket: tanpa folder yang bisa ditulis tetap memeriksa', 'cachedPath='.var_export($nowhere->cachedPath(), true));
}

// --- penghitung request dicuplik di store yang increment-nya mahal; flagged/blocked tetap tepat.
$calls = [];
$spy = new class($calls) implements Waffle\Laravel\State\StateStore {
    public function __construct(private array &$log)
    {
    }

    public function count(string $key, int $ttl, int $by = 1): void
    {
        $this->log[] = [$key, $by];
    }

    public function reputationAdd(string $s, float $p, int $h): float { return 0.0; }
    public function reputation(string $s, int $h): float { return 0.0; }
    public function reputationReset(string $s): void {}
    public function banGet(string $s): array|false|null { return null; }
    public function banPut(string $s, array|false $e, int $t): void {}
    public function banForget(string $s): void {}
    public function rangesGet(): ?array { return null; }
    public function rangesPut(array $r, int $t): void {}
    public function rangesForget(): void {}
    public function hit(string $s, int $w): int { return 0; }
    public function counts(array $k): array { return []; }
    public function driver(): string { return 'spy'; }
};
$sampled = new Waffle\Laravel\Support\Stats($spy, Waffle\Laravel\Support\Stats::COSTLY_SAMPLE);
for ($i = 0; $i < 1000; $i++) {
    $sampled->hit('requests');
}
$sampled->hit('blocked');
$sum = array_sum(array_map(fn ($c) => str_ends_with($c[0], ':requests') ? $c[1] : 0, $calls));
$writes = count(array_filter($calls, fn ($c) => str_ends_with($c[0], ':requests')));
$blockedBy = array_values(array_filter($calls, fn ($c) => str_ends_with($c[0], ':blocked')))[0][1] ?? null;
if ($writes > 300 || $sum < 500 || $sum > 1500 || $sum % 10 !== 0 || $blockedBy !== 1) {
    $fail('statistik: cuplikan request', "tulis=$writes jumlah=$sum blocked+=".var_export($blockedBy, true));
}
$dbState = new Waffle\Laravel\State\CacheState(Cache::repository(new Illuminate\Cache\DatabaseStore(DB::connection(), 'cache')));
if (! $dbState->costlyIncrement() || (new Waffle\Laravel\State\CacheState(Cache::store('array')))->costlyIncrement()) {
    $fail('statistik: store database dicuplik, array tidak', '');
}

// --- store cache yang menyimpan entri kedaluwarsa (database, file, array): tidak boleh tumbuh satu kunci per pengunjung.
// Cache "tidak di-ban" 60 detik dulu ditulis untuk setiap alamat; di store ini barisnya tidak pernah dihapus.
$expiring = fn (Illuminate\Contracts\Cache\Store $store): bool => (new Waffle\Laravel\State\CacheState(Cache::repository($store)))->expiresKeys();
if ($expiring(new Illuminate\Cache\DatabaseStore(DB::connection(), 'cache')) || $expiring(new Illuminate\Cache\ArrayStore)
    || $expiring(new Illuminate\Cache\FileStore(new Illuminate\Filesystem\Filesystem, sys_get_temp_dir())) || ! $expiring(new Illuminate\Cache\NullStore)) {
    $fail('state: store tanpa kedaluwarsa sendiri dikenali', 'database/file/array harus false, store lain true');
}
$arrayStore = Cache::store('array')->getStore();
$banKeys = fn (): int => count(array_filter(array_keys((new ReflectionProperty($arrayStore, 'storage'))->getValue($arrayStore)),
    fn ($k) => str_contains($k, 'waffle:ban:')));
$visitors = app(Waffle\Laravel\Support\BanList::class);
$before = $banKeys();
for ($i = 1; $i <= 50; $i++) {
    $visitors->active("100.64.7.$i");
}
if ($banKeys() !== $before) {
    $fail('ban: tanpa kunci cache per pengunjung di store array', ($banKeys() - $before).' kunci baru untuk 50 alamat');
}
$visitors->ban('100.64.7.77', 'uji tanpa cache per subjek', 'manual', 600);
$hit = $visitors->active('100.64.7.77');
$visitors->lift('100.64.7.77');
if (($hit['target'] ?? null) !== '100.64.7.77' || $visitors->active('100.64.7.77') !== null) {
    $fail('ban: tetap terbaca dan tercabut tanpa cache per subjek', var_export($hit, true));
}
DB::statement('CREATE TABLE waffle_gc_cache (key varchar PRIMARY KEY, value text NOT NULL, expiration integer NOT NULL)');
$gcStore = new Illuminate\Cache\DatabaseStore(DB::connection(), 'waffle_gc_cache', 'app-cache-');
DB::table('waffle_gc_cache')->insert([
    ['key' => 'app-cache-waffle:rep:198.18.0.1:5', 'value' => 'i:1;', 'expiration' => time() - 10],    // kedaluwarsa
    ['key' => 'app-cache-waffle:rate:198.18.0.2:9', 'value' => 'i:1;', 'expiration' => time() - 1],    // kedaluwarsa
    ['key' => 'app-cache-waffle:rep:198.18.0.3:5', 'value' => 'i:1;', 'expiration' => time() + 600],   // masih berlaku
    ['key' => 'app-cache-session:abc', 'value' => 'i:1;', 'expiration' => time() - 10],               // bukan milik waffle
]);
$purged = (new Waffle\Laravel\State\CacheState(Cache::repository($gcStore)))->purgeExpired();
$left = DB::table('waffle_gc_cache')->orderBy('key')->pluck('key')->all();
if ($purged !== 2 || $left !== ['app-cache-session:abc', 'app-cache-waffle:rep:198.18.0.3:5']) {
    $fail('state: purgeExpired hanya menghapus kunci waffle yang kedaluwarsa', "dihapus=$purged sisa=".implode(',', $left));
}
if ((new Waffle\Laravel\State\CacheState(Cache::store('array')))->purgeExpired() !== 0) {
    $fail('state: purgeExpired tidak menyentuh store selain database', '');
}

// --- cache/Redis mati: situs tidak boleh jatuh. Deteksi tetap memblokir; ban dari database tetap berlaku.
if (! app(Waffle\Laravel\State\StateStore::class) instanceof Waffle\Laravel\State\FailSafeState) {
    $fail('state store dibungkus FailSafeState', get_class(app(Waffle\Laravel\State\StateStore::class)));
}
Cache::extend('waffle-down', fn () => Cache::repository(new class implements Illuminate\Contracts\Cache\Store {
    public function get($key) { throw new RuntimeException('Connection refused'); }
    public function many(array $keys) { throw new RuntimeException('Connection refused'); }
    public function put($key, $value, $seconds) { throw new RuntimeException('Connection refused'); }
    public function putMany(array $values, $seconds) { throw new RuntimeException('Connection refused'); }
    public function increment($key, $value = 1) { throw new RuntimeException('Connection refused'); }
    public function decrement($key, $value = 1) { throw new RuntimeException('Connection refused'); }
    public function forever($key, $value) { throw new RuntimeException('Connection refused'); }
    public function touch($key, $seconds) { throw new RuntimeException('Connection refused'); }
    public function forget($key) { throw new RuntimeException('Connection refused'); }
    public function flush() { throw new RuntimeException('Connection refused'); }
    public function getPrefix() { return ''; }
}));
$swap = function (string $store) use ($app): void {
    config(['cache.stores.waffle-down' => ['driver' => 'waffle-down'], 'waffle.storage.cache_store' => $store]);
    foreach ([Waffle\Laravel\Support\Settings::class, Waffle\Laravel\State\StateStore::class, Waffle\Laravel\Support\BanList::class,
        Waffle\Laravel\Support\Stats::class, Waffle\Laravel\Firewall::class] as $class) {
        $app->forgetInstance($class);
    }
    Waffle\Laravel\State\FailSafeState::reset();
};
app(Waffle\Laravel\Support\BanList::class)->ban('198.51.100.77', 'tes cache mati', 'manual', null);
$swap('waffle-down');
$check('cache mati: request biasa lewat', $req('GET', ['q' => 'hello world'], $ip()), ['status' => 200, 'action' => 'allow']);
$check('cache mati: serangan tetap diblokir', $req('GET', ['q' => $sqli], $ip()), $blocked);
$check('cache mati: request biasa berikutnya lewat', $req('GET', ['q' => 'hello again'], $ip()), ['status' => 200, 'action' => 'allow']);
$check('cache mati: ban dari database tetap berlaku', $req('GET', ['q' => 'hi'], ['REMOTE_ADDR' => '198.51.100.77']), $blocked);
$swap('array');
app(Waffle\Laravel\Support\BanList::class)->lift('198.51.100.77');
$settings = app(Waffle\Laravel\Support\Settings::class);

// --- reputasi dan ban (regresi): satu ban per ledakan request paralel, ban yang dicabut tidak ikut eskalasi, poin upload
// pada block_threshold > 4, ban simulasi di shadow, ban_durations kosong. Jam dimajukan dengan Carbon::setTestNow
// (ban, kunci claim dan cache array mengikuti jam ini; peluruhan reputasi memakai jam asli, cukup kecil di sini).
$settings->setMany(['mode' => 'enforce', 'block_threshold' => 4, 'rate_limit.enabled' => false, 'reputation.enabled' => true]);
$bans = app(Waffle\Laravel\Support\BanList::class);
$state = app(Waffle\Laravel\State\StateStore::class);
$travel = fn (int $seconds) => Illuminate\Support\Carbon::setTestNow(Illuminate\Support\Carbon::now()->addSeconds($seconds));
$attack = function (string $addr) use ($kernel, $req, $sqli): array {
    $r = $req('GET', ['id' => $sqli], ['REMOTE_ADDR' => $addr]);
    $status = $kernel->handle($r)->getStatusCode();

    return [$status, $r->attributes->get('waffle.verdict')];
};
$untilBan = function (string $addr) use ($attack): bool {
    for ($i = 0; $i < 6; $i++) {
        if ($attack($addr)[1]?->action === 'ban') {
            return true;
        }
    }

    return false;
};
$banRows = fn (string $addr): array => DB::table('waffle_bans')->where('ip', $addr)->orderBy('id')->get()->all();
$length = fn (object $row): ?int => $row->expires_at === null ? null
    : Illuminate\Support\Carbon::parse($row->expires_at)->getTimestamp() - Illuminate\Support\Carbon::parse($row->created_at)->getTimestamp();
$describe = fn (array $rows): string => json_encode(array_map(fn ($r) => ['offense' => (int) $r->offense, 'detik' => $length($r)], $rows));

// eskalasi tetap berjalan untuk ban yang berakhir sendiri: 600 s, lalu 3600 s
$who = '192.0.2.10';
$first = $untilBan($who);
$travel(700);
$second = $untilBan($who);
$rows = $banRows($who);
if (! $first || ! $second || count($rows) !== 2 || (int) $rows[0]->offense !== 1 || $length($rows[0]) !== 600
    || (int) $rows[1]->offense !== 2 || $length($rows[1]) !== 3600) {
    $fail('ban: eskalasi setelah ban berakhir', $describe($rows));
}

// ban yang dicabut admin (PanelController::unban) tidak menaikkan tingkat ban berikutnya, dan kuncinya ikut dilepas
$who = '192.0.2.11';
$untilBan($who);
$bans->lift($who);
$state->reputationReset($who);
$again = $untilBan($who);
$rows = $banRows($who);
if (! $again || count($rows) !== 2 || (int) $rows[1]->offense !== 1 || $length($rows[1]) !== 600) {
    $fail('ban: ban yang dicabut tidak ikut eskalasi', ($again ? '' : 'tidak di-ban lagi setelah dicabut; ').$describe($rows));
}

// request paralel lain sedang mem-ban subjek ini (kunci dipegang): request ini diblokir tanpa menulis ban kedua
$who = '192.0.2.12';
$state->claim(Waffle\Laravel\Firewall::BAN_CLAIM.$who, Waffle\Laravel\Firewall::BAN_CLAIM_TTL);
$attack($who);
[$status, $verdict] = $attack($who);
if ($status !== 403 || $verdict?->action !== 'block' || $banRows($who) !== []) {
    $fail('ban: kunci dipegang request lain', "status $status, action ".var_export($verdict?->action, true).', '.count($banRows($who)).' ban');
}
$travel(Waffle\Laravel\Firewall::BAN_CLAIM_TTL + 1);
[, $verdict] = $attack($who); // kunci kedaluwarsa, reputasi masih di atas ambang
if ($verdict?->action !== 'ban' || count($banRows($who)) !== 1) {
    $fail('ban: setelah kunci kedaluwarsa', 'action '.var_export($verdict?->action, true).', '.count($banRows($who)).' ban');
}

// ban gagal disimpan: request diblokir dan kunci dilepas, request berikutnya mem-ban
$who = '192.0.2.13';
$attack($who);
DB::statement('ALTER TABLE waffle_bans RENAME TO waffle_bans_off');
[$status, $verdict] = $attack($who);
DB::statement('ALTER TABLE waffle_bans_off RENAME TO waffle_bans');
[, $next] = $attack($who);
if ($status !== 403 || $verdict?->action !== 'block' || $next?->action !== 'ban') {
    $fail('ban: gagal disimpan lalu dicoba lagi', "status $status, action ".var_export($verdict?->action, true).', berikutnya '.var_export($next?->action, true));
}

// upload shell pada block_threshold 8: diblokir dan menambah 4 poin (bukan flag_points 1), sehingga berulang -> ban
$settings->setMany(['block_threshold' => 8]);
$who = '192.0.2.14';
$shell = fn () => Request::create('/probe', 'POST', [], [], ['f' => $file('shell.php')], ['REMOTE_ADDR' => $who]);
$kernel->handle($r = $shell());
$points = $state->reputation($who, 600);
for ($i = 0; $i < 3; $i++) {
    $kernel->handle($r = $shell());
}
if (abs($points - 4.0) > 0.01 || $r->attributes->get('waffle.verdict')?->action !== 'ban') {
    $fail('ban: poin upload pada block_threshold 8', sprintf('poin %.2f (harap 4), upload ke-4: %s', $points, var_export($r->attributes->get('waffle.verdict')?->action, true)));
}
$settings->setMany(['block_threshold' => 4]);

// shadow meniru enforce: satu would=ban, lalu would=block tanpa poin selama ban simulasi; tidak ada ban sungguhan
$settings->setMany(['mode' => 'shadow']);
$who = '192.0.2.15';
$would = [];
for ($i = 0; $i < 6; $i++) {
    $would[] = $attack($who)[1]?->would;
}
$want = ['block', 'ban', 'block', 'block', 'block', 'block'];
if ($would !== $want || $banRows($who) !== [] || $state->reputation($who, 600) > 0.01) {
    $fail('shadow: ban simulasi', 'would '.json_encode($would).', '.count($banRows($who)).' ban, reputasi '.$state->reputation($who, 600));
}
$travel(601); // ban simulasi 600 s berakhir: reputasi dihitung lagi dari nol
$would = [$attack($who)[1]?->would, $attack($who)[1]?->would];
if ($would !== ['block', 'ban']) {
    $fail('shadow: setelah ban simulasi berakhir', 'would '.json_encode($would));
}
$bans->lift($who); // pencabutan juga mengakhiri ban simulasi
$after = [$attack($who)[1], $attack($who)[1]];
if (str_starts_with((string) $after[0]?->reason, 'ip akan di-ban') || $after[1]?->would !== 'ban') {
    $fail('shadow: dicabut', 'alasan '.var_export($after[0]?->reason, true).', would berikutnya '.var_export($after[1]?->would, true));
}
$settings->setMany(['mode' => 'enforce']);

// ban_durations kosong: tingkat bawaan (600 s), bukan ban permanen
config(['waffle.reputation.ban_durations' => []]);
$settings->flush();
$who = '192.0.2.16';
$untilBan($who);
$rows = $banRows($who);
if (count($rows) !== 1 || $length($rows[0]) !== 600) {
    $fail('ban: ban_durations kosong', $describe($rows));
}
config(['waffle.reputation.ban_durations' => [600, 3600, 86400, 604800]]);
$settings->flush();

// StateStore buatan sendiri tanpa ClaimStore tetap berjalan dengan perilaku lama
$plain = new class implements Waffle\Laravel\State\StateStore {
    public function reputationAdd(string $s, float $p, int $h): float { return 20.0; }
    public function reputation(string $s, int $h): float { return 20.0; }
    public function reputationReset(string $s): void {}
    public function banGet(string $s): array|false|null { return null; }
    public function banPut(string $s, array|false $e, int $t): void {}
    public function banForget(string $s): void {}
    public function rangesGet(): ?array { return null; }
    public function rangesPut(array $r, int $t): void {}
    public function rangesForget(): void {}
    public function hit(string $s, int $w): int { return 0; }
    public function count(string $k, int $t, int $by = 1): void {}
    public function counts(array $k): array { return []; }
    public function driver(): string { return 'plain'; }
};
$wrapped = new Waffle\Laravel\State\FailSafeState($plain);
$plainBans = new Waffle\Laravel\Support\BanList($wrapped, DB::connection());
$plainFw = new Waffle\Laravel\Firewall(app(Waffle\Laravel\Engine::class), $settings, $plainBans, $wrapped, new Waffle\Laravel\Support\Stats($wrapped), DB::connection());
$enforced = $plainFw->evaluate($req('GET', ['id' => $sqli], ['REMOTE_ADDR' => '192.0.2.17']));
$plainBans->lift('192.0.2.17');
$settings->setMany(['mode' => 'shadow']);
$shadowed = [$plainFw->evaluate($req('GET', ['id' => $sqli], ['REMOTE_ADDR' => '192.0.2.18']))->would,
    $plainFw->evaluate($req('GET', ['id' => $sqli], ['REMOTE_ADDR' => '192.0.2.18']))->would];
if ($enforced->action !== 'ban' || $shadowed !== ['ban', 'ban']) {
    $fail('state tanpa ClaimStore', 'enforce '.$enforced->action.', shadow '.json_encode($shadowed));
}
Illuminate\Support\Carbon::setTestNow();

// --- panel: hanya route panel yang dikecualikan. Dulu setiap /waf/... dilewati, jadi di aplikasi dengan route fallback
// atau catch-all, /waf/apa-saja?q=<payload> sampai ke kode aplikasi tanpa diperiksa (dan tanpa cek ban).
$settings->setMany(['mode' => 'enforce']);
Illuminate\Support\Facades\Route::fallback(fn () => 'fallback aplikasi');
app('router')->getRoutes()->refreshNameLookups();
$panelCase = function (string $name, string $method, string $uri, string $want) use ($kernel, $sqli, $fail): void {
    $r = Request::create($uri, $method, ['q' => $sqli], [], [], ['REMOTE_ADDR' => '192.0.2.'.random_int(100, 250)]);
    $response = $kernel->handle($r);
    $got = $r->attributes->get('waffle.verdict')?->action;
    if ($got !== $want || ($want === 'block' && $response->getStatusCode() !== 403)) {
        $fail("panel: $name", 'action '.var_export($got, true).', HTTP '.$response->getStatusCode().", harap $want");
    }
};
$panelCase('awalan /waf ke route fallback aplikasi diperiksa', 'GET', '/waf/apa-saja', 'block');
$panelCase('/waf/events/<bukan angka> (fallback) diperiksa', 'GET', '/waf/events/1x', 'block');
$panelCase('method yang bukan milik route panel diperiksa', 'DELETE', '/waf/events', 'block');
$panelCase('halaman panel tetap dikecualikan', 'GET', '/waf/events', 'allow');
$panelCase('beranda panel tetap dikecualikan', 'GET', '/waf', 'allow');
$panelCase('form panel tetap dikecualikan', 'POST', '/waf/settings', 'allow');

// --- waffle:doctor: bukti proxy tepercaya yang tidak menulis X-Forwarded-For (IP bisa dipalsukan klien)
$doctor = function () use ($app): string {
    Illuminate\Support\Facades\Artisan::call('waffle:doctor');

    return Illuminate\Support\Facades\Artisan::output();
};
$event = fn (string $remote, string $source) => DB::table('waffle_events')->insert([
    'created_at' => now(), 'ip' => '203.0.113.200', 'remote_ip' => $remote, 'ip_source' => $source, 'method' => 'GET',
    'path' => '/probe', 'action' => 'block', 'mode' => 'enforce', 'class' => 'sqli', 'score' => 9, 'findings' => '[]',
]);
DB::table('waffle_events')->whereIn('ip_source', ['remote_addr', 'forwarded'])->delete();
$event('127.0.0.1', 'x-forwarded-for');
$event('198.51.100.9', 'remote_addr'); // pengunjung langsung, bukan dari proxy tepercaya: wajar
$clean = $doctor();
$event('127.0.0.1', 'remote_addr');
$event('127.0.0.1', 'forwarded');
$dirty = $doctor();
if (! str_contains($clean, 'tidak ada tanda proxy') || str_contains($clean, 'tanpa X-Forwarded-For (')
    || ! str_contains($dirty, '1 event (7 hari) datang dari proxy tepercaya tanpa X-Forwarded-For (127.0.0.1)')
    || ! str_contains($dirty, '1 event (7 hari) memakai IP dari header Forwarded')) {
    $fail('doctor: proxy tanpa X-Forwarded-For', "bersih:\n$clean\nbermasalah:\n$dirty");
}
config(['waffle.client_ip.trusted_proxies' => ['127.0.0.1', 'proxi-lokal', 'cloudflare']]);
$settings->flush();
if (! str_contains($doctor(), 'bukan IP, CIDR, atau preset (diabaikan): proxi-lokal')) {
    $fail('doctor: entri trusted_proxies tidak sah', 'tidak dilaporkan');
}
config(['waffle.client_ip.trusted_proxies' => []]);
$settings->flush();
if (! str_contains($doctor(), 'ip klien: REMOTE_ADDR')) {
    $fail('doctor: tanpa proxy tepercaya', 'tidak dilaporkan');
}
config(['waffle.client_ip.trusted_proxies' => ['127.0.0.1', '::1']]);
$settings->flush();
DB::table('waffle_events')->whereIn('ip_source', ['remote_addr', 'forwarded'])->delete();

// --- panel: textarea daftar yang dikosongkan menyimpan daftar kosong (dulu kembali ke nilai config/.env)
config(['waffle.panel.auth.enabled' => true, 'waffle.panel.auth.username' => 'admin', 'waffle.panel.auth.password' => 'rahasia-tes',
    'waffle.panel.auth.require_https' => false, 'waffle.except.ips' => ['10.9.0.0/16']]);
$settings->flush();
$saveSettings = function (array $fields) use ($kernel): int {
    $form = ['mode' => 'enforce', 'block_threshold' => '4', 'reputation__enabled' => '1', 'reputation__ban_threshold' => '15',
        'reputation__half_life' => '600', 'limits__oversize_action' => 'block', 'on_error' => 'block', 'rate_limit__max' => '300',
        'rate_limit__per' => '60', 'except__paths' => '', 'except__ips' => '', 'client_ip__trusted_proxies' => '127.0.0.1, ::1'];
    $r = Request::create('/waf/settings', 'POST', $fields + $form, [], [], ['REMOTE_ADDR' => '127.0.0.1', 'PHP_AUTH_USER' => 'admin',
        'PHP_AUTH_PW' => 'rahasia-tes', 'HTTP_REFERER' => 'http://localhost/waf/settings']);

    return $kernel->handle($r)->getStatusCode();
};
$saveSettings(['except__ips' => '10.9.0.0/16, 192.0.2.0/24']);
$settings->flush();
$filled = $settings->get('except.ips');
$saveSettings(['except__ips' => '', 'client_ip__trusted_proxies' => '']);
$settings->flush();
if ($filled !== ['10.9.0.0/16', '192.0.2.0/24'] || $settings->get('except.ips') !== [] || $settings->get('client_ip.trusted_proxies') !== []) {
    $fail('panel: daftar dikosongkan', 'terisi '.json_encode($filled).', except.ips '.json_encode($settings->get('except.ips'))
        .', trusted_proxies '.json_encode($settings->get('client_ip.trusted_proxies')));
}
$check('panel: IP dari except.ips config diperiksa lagi setelah daftar dikosongkan', $req('GET', ['q' => $sqli], ['REMOTE_ADDR' => '10.9.1.1']), $blocked);
$settings->setMany(array_fill_keys(array_keys(Settings::EDITABLE), null));
config(['waffle.panel.auth.enabled' => false, 'waffle.except.ips' => []]);
$settings->setMany(['mode' => 'enforce', 'rate_limit.enabled' => false]);

// --- oversize/batas yang tidak memblokir tidak menambah reputasi (dulu oversize_action=flag tetap berujung ban)
$article = str_repeat('Lorem ipsum dolor sit amet, consectetur adipiscing elit. ', 3000); // ±170 KB
$settings->setMany(['limits.oversize_action' => 'flag']);
$who = '192.0.2.30';
$saved = [];
for ($i = 0; $i < 18; $i++) {
    $r = Request::create('/probe', 'POST', ['body' => $article], [], [], ['REMOTE_ADDR' => $who]);
    $saved[] = $kernel->handle($r)->getStatusCode().'/'.$r->attributes->get('waffle.verdict')?->action;
}
if (array_unique($saved) !== ['200/flag'] || $state->reputation($who, 600) > 0.01) {
    $fail('oversize flag: tidak berujung ban', implode(' ', $saved).', reputasi '.$state->reputation($who, 600));
}
$settings->setMany(['limits.oversize_action' => 'block']);
$who = '192.0.2.31';
$check('oversize block: tetap 403', Request::create('/probe', 'POST', ['body' => $article], [], [], ['REMOTE_ADDR' => $who]), $blocked);
if (abs($state->reputation($who, 600) - 1.0) > 0.01) {
    $fail('oversize block: tetap 1 poin', 'reputasi '.$state->reputation($who, 600));
}
$wide = [];
for ($i = 0; $i < 1100; $i++) {
    $wide["f$i"] = 'x';
}
$who = '192.0.2.32';
$check('max_params terlampaui (form wajar): ditandai, lewat', $req('POST', $wide, ['REMOTE_ADDR' => $who]), ['status' => 200, 'action' => 'flag']);
if ($state->reputation($who, 600) > 0.01) {
    $fail('max_params: tanpa poin reputasi', 'reputasi '.$state->reputation($who, 600));
}

// --- shadow: selama ban simulasi tidak menulis event (dulu satu baris per request, 300 request = 9,6 MB)
$settings->setMany(['mode' => 'shadow']);
$who = '192.0.2.33';
for ($i = 0; $i < 8; $i++) {
    $attack($who);
}
$rows = DB::table('waffle_events')->where('ip', $who)->pluck('would')->all();
if ($rows !== ['block', 'ban']) {
    $fail('shadow: tanpa event selama ban simulasi', 'event '.json_encode($rows));
}
$settings->setMany(['mode' => 'enforce']);

// --- header email di field bersarang dinilai dengan nama daunnya (dulu skor 3, ditandai saja), tetapi field body
// bersarang bernama "path" tidak dinilai sebagai path URL (aturan recon.*)
$mail = "victim@example.com\r\nBcc: spam@evil.example";
$check('email bersarang: user[email]', $req('POST', ['user' => ['email' => $mail]], $ip()), $blocked);
$asJson = fn (array $body) => $req('POST', [], $ip() + ['CONTENT_TYPE' => 'application/json'], json_encode($body));
$check('email bersarang: JSON data.0.reply_to', $asJson(['data' => [['reply_to' => $mail]]]), $blocked);
$check('path bersarang di body bukan path URL', $asJson(['file' => ['path' => '/.env'], 'image' => ['path' => 'backup.zip']]),
    ['status' => 200, 'action' => 'allow']);

// --- waffle:ban: --minutes divalidasi, except.ips dari pengaturan panel
$artisan = function (array $args): array {
    $code = Illuminate\Support\Facades\Artisan::call('waffle:ban', $args);

    return [$code, Illuminate\Support\Facades\Artisan::output()];
};
foreach (['abc', '0', '-5', '1.5', '5256001'] as $bad) {
    [$code] = $artisan(['ip' => '192.0.2.40', '--minutes' => $bad]);
    if ($code !== 1) {
        $fail("waffle:ban --minutes=$bad", "exit $code, harap 1");
    }
}
if ($banRows('192.0.2.40') !== []) {
    $fail('waffle:ban: durasi tidak sah tidak menulis ban', count($banRows('192.0.2.40')).' ban');
}
$artisan(['ip' => '192.0.2.41', '--minutes' => '30']);
$artisan(['ip' => '192.0.2.42', '--minutes' => '']);
$thirty = $banRows('192.0.2.41');
$forever = $banRows('192.0.2.42');
if (count($thirty) !== 1 || $length($thirty[0]) !== 1800 || count($forever) !== 1 || $forever[0]->expires_at !== null) {
    $fail('waffle:ban: durasi', '30 menit '.$describe($thirty).', kosong '.$describe($forever));
}
$settings->setMany(['except.ips' => ['192.0.2.43']]);
[, $out] = $artisan(['ip' => '192.0.2.43']);
if (! str_contains($out, 'ada di except.ips')) {
    $fail('waffle:ban: except.ips dari panel', trim($out));
}
$settings->setMany(['except.ips' => null]);
foreach (['192.0.2.41', '192.0.2.42', '192.0.2.43'] as $lifted) {
    $bans->lift($lifted);
}

// --- waffle:prune dijadwalkan harian otomatis (WAFFLE_AUTO_PRUNE=false mematikannya)
$scheduled = function () use ($app): array {
    $app->forgetInstance(Illuminate\Console\Scheduling\Schedule::class);
    $schedule = $app->make(Illuminate\Console\Scheduling\Schedule::class);

    return array_values(array_map(fn ($e) => $e->expression, array_filter($schedule->events(), fn ($e) => str_contains((string) $e->command, 'waffle:prune'))));
};
$on = $scheduled();
config(['waffle.storage.auto_prune' => false]);
$off = $scheduled();
config(['waffle.storage.auto_prune' => true]);
if ($on !== ['0 0 * * *'] || $off !== []) {
    $fail('waffle:prune terjadwal', 'aktif '.json_encode($on).', dimatikan '.json_encode($off));
}

$settings->setMany(['mode' => 'shadow']);

if ($failed > 0) {
    exit(1);
}
echo "laravel adapter ok ($n request + pengaturan)\n";
