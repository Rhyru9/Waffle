<?php
declare(strict_types=1);

// Ledakan request paralel dari satu IP lewat HTTP kernel Laravel (enforce): harus menghasilkan SATU ban tingkat pertama.
// Dulu setiap request yang sedang berjalan membaca reputasi >= ambang sebelum reputasi di-reset, lalu menulis ban sendiri:
// 8 request paralel = 4 baris ban dengan offense 1-4, sehingga ban yang berlaku 7 hari pada pelanggaran pertama.
// Dijalankan untuk store cache file dan database (SQLite), dua store yang dipakai instalasi tanpa Redis. Setiap store di
// proses PHP terpisah (aplikasi Laravel dibangun sekali per proses), lalu WORKERS proses anak (pcntl_fork) mengirim
// request bersamaan ke database SQLite berkas yang sama.
// Run: php adapters/laravel/test/burst.php (butuh composer install, pcntl dan pdo_sqlite; tanpa itu dilewati).

use Illuminate\Contracts\Http\Kernel;
use Illuminate\Foundation\Application;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

const WORKERS = 8;

if (! function_exists('pcntl_fork') || ! extension_loaded('pdo_sqlite')) {
    echo "burst: dilewati (butuh pcntl dan pdo_sqlite)\n";
    exit(0);
}

$store = $argv[1] ?? null;
if ($store === null) {
    $failed = 0;
    foreach (['file', 'database'] as $s) {
        passthru(escapeshellarg(PHP_BINARY).' '.escapeshellarg(__FILE__).' '.$s, $code);
        $failed += $code === 0 ? 0 : 1;
    }
    if ($failed > 0) {
        exit(1);
    }
    echo "burst ok\n";
    exit(0);
}

$root = dirname(__DIR__, 3);
require $root.'/vendor/autoload.php';
$parent = getmypid();
$base = sys_get_temp_dir().'/waffle-burst-test-'.$parent;
foreach (['bootstrap/cache', 'storage/framework/views', 'storage/framework/cache/data', 'storage/logs'] as $dir) {
    @mkdir("$base/$dir", 0777, true);
}
touch("$base/db.sqlite");
register_shutdown_function(function () use ($base, $parent): void {
    if (getmypid() === $parent) {
        (new Illuminate\Filesystem\Filesystem)->deleteDirectory($base);
    }
});

$env = [
    'APP_ENV' => 'testing', 'APP_DEBUG' => 'false', 'APP_KEY' => 'base64:'.base64_encode(random_bytes(32)),
    'DB_CONNECTION' => 'sqlite', 'DB_DATABASE' => "$base/db.sqlite", 'CACHE_STORE' => $store, 'SESSION_DRIVER' => 'array',
    'LOG_CHANNEL' => 'null', 'WAFFLE_MODE' => 'enforce', 'WAFFLE_STORE' => 'cache', 'WAFFLE_TRUSTED_PROXIES' => '127.0.0.1,::1',
];
foreach ($env as $k => $v) {
    putenv("$k=$v");
    $_ENV[$k] = $_SERVER[$k] = $v;
}
$app = Application::configure(basePath: $base)
    ->withProviders([Waffle\Laravel\WaffleServiceProvider::class])
    ->withRouting(using: function (): void {
        Illuminate\Support\Facades\Route::any('/probe', fn () => 'ok');
    })
    ->withMiddleware(function (): void {
    })
    ->withExceptions(function (): void {
    })
    ->create();
$kernel = $app->make(Kernel::class);
$kernel->bootstrap();
config([
    'waffle.rules_path' => $root, 'waffle.compiled_path' => "$base/bootstrap/cache/waffle-pack.php",
    'database.connections.sqlite.busy_timeout' => 20000, 'database.connections.sqlite.journal_mode' => 'wal',
]);
$app->forgetInstance(Waffle\Laravel\Engine::class);
$app['migrator']->getRepository()->createRepository();
$app['migrator']->run([$root.'/adapters/laravel/database/migrations']);
if ($store === 'database') {
    DB::statement('CREATE TABLE cache (key varchar PRIMARY KEY, value text NOT NULL, expiration integer NOT NULL)');
    DB::statement('CREATE TABLE cache_locks (key varchar PRIMARY KEY, owner varchar NOT NULL, expiration integer NOT NULL)');
}

$sqli = "1' UNION SELECT password FROM users--";
$attacker = '198.51.100.7';
$send = function (string $ip, string $q) use ($kernel): array {
    $r = Request::create('/probe', 'GET', ['id' => $q], [], [], ['REMOTE_ADDR' => $ip]);
    $status = $kernel->handle($r)->getStatusCode();

    return [$status, $r->attributes->get('waffle.verdict')?->action];
};
$send('192.0.2.1', 'hello'); // paket aturan dikompilasi sekali di induk, bukan diperebutkan anak-anaknya
DB::disconnect();

$start = microtime(true) + 1.0;
$pids = [];
for ($w = 0; $w < WORKERS; $w++) {
    $pid = pcntl_fork();
    if ($pid === 0) {
        // Kode keluar: 10 + kode tindakan (0 allow, 1 flag, 2 block, 3 ban), +4 bila status bukan 403; 255 = gagal.
        try {
            DB::purge();
            while (microtime(true) < $start) {
                usleep(100);
            }
            [$status, $action] = $send($attacker, $sqli);
            $code = array_search($action, ['allow', 'flag', 'block', 'ban'], true);
            exit(10 + ($code === false ? 0 : $code) + ($status === 403 ? 0 : 4));
        } catch (\Throwable $e) {
            fwrite(STDERR, '  proses anak: '.$e->getMessage()."\n");
            exit(255);
        }
    }
    $pids[] = $pid;
}
$actions = [];
$bad = 0;
foreach ($pids as $pid) {
    pcntl_waitpid($pid, $status);
    $code = pcntl_wifexited($status) ? pcntl_wexitstatus($status) : 255;
    if ($code === 255 || $code >= 14) {
        $bad++;
    } else {
        $actions[] = ['allow', 'flag', 'block', 'ban'][$code - 10];
    }
}
DB::purge();
$rows = DB::table('waffle_bans')->where('ip', $attacker)->get();
$bans = count(array_filter($actions, fn ($a) => $a === 'ban'));
$length = $rows->count() === 1 ? strtotime((string) $rows[0]->expires_at) - strtotime((string) $rows[0]->created_at) : null;
printf("  %-8s %d request paralel: %d baris ban, tindakan %s\n", $store, WORKERS, $rows->count(), implode(',', $actions));
$failed = 0;
if ($bad > 0) {
    fwrite(STDERR, "burst $store: $bad proses gagal atau tidak dijawab 403\n");
    $failed++;
}
if ($rows->count() !== 1 || $bans !== 1 || (int) $rows[0]->offense !== 1 || $length !== 600) {
    $detail = json_encode($rows->map(fn ($r) => ['offense' => (int) $r->offense, 'expires_at' => $r->expires_at])->all());
    fwrite(STDERR, "burst $store: harap tepat satu ban offense 1 selama 600 s, dapat $detail dengan $bans tindakan ban\n");
    $failed++;
}
exit($failed > 0 ? 1 : 0);
