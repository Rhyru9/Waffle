<?php
declare(strict_types=1);

// CacheState: reputasi di bawah request paralel dan peluruhannya.
// Beberapa proses (pcntl_fork) menambah poin ke subjek yang sama pada store bersama (file dan database SQLite, dua store
// yang dipakai instalasi tanpa Redis). Implementasi baca-ubah-tulis kehilangan sebagian besar poin di sini.
// Lalu peluruhan diperiksa dengan jam buatan: half-life, pergantian jendela akumulator, dan reset.
// Juga claim (kunci sekali-ambil untuk satu ban per ledakan request paralel): tepat satu pemenang di antara proses
// paralel, lalu dilepas dan kedaluwarsa.
// Run: php adapters/laravel/test/state.php (butuh composer install; bagian paralel butuh pcntl, store database butuh
// pdo_sqlite. Tanpa keduanya bagian itu dilewati, seperti di Windows).

use Illuminate\Cache\DatabaseStore;
use Illuminate\Cache\FileStore;
use Illuminate\Cache\Repository;
use Illuminate\Database\Capsule\Manager as Capsule;
use Illuminate\Filesystem\Filesystem;
use Waffle\Laravel\State\CacheState;

$root = dirname(__DIR__, 3);
require $root.'/vendor/autoload.php';

$failed = 0;
$fail = function (string $name, string $why) use (&$failed): void {
    fwrite(STDERR, "$name: $why\n");
    $failed++;
};
$base = sys_get_temp_dir().'/waffle-state-test-'.getmypid();
@mkdir($base.'/cache', 0777, true);
register_shutdown_function(function () use ($base): void {
    if (getmypid() !== (int) substr($base, strrpos($base, '-') + 1)) {
        return; // anak hasil fork tidak membersihkan
    }
    (new Filesystem)->deleteDirectory($base);
});

$stores = [
    'file' => fn () => new Repository((new FileStore(new Filesystem, $base.'/cache'))->setLockDirectory($base.'/locks')),
];
// Store database hanya dipakai bagian paralel. Tanpa pdo_sqlite (PHP Windows bawaan) bagian itu dilewati seperti
// tanpa pcntl, alih-alih seluruh tes berhenti dengan "could not find driver".
if (extension_loaded('pdo_sqlite')) {
    $stores['database'] = function () use ($base) {
        $capsule = new Capsule;
        $capsule->addConnection(['driver' => 'sqlite', 'database' => $base.'/cache.sqlite', 'prefix' => '', 'busy_timeout' => 20000]);
        return new Repository(new DatabaseStore($capsule->getConnection(), 'cache', '', 'cache_locks'));
    };
    touch($base.'/cache.sqlite');
    $init = new Capsule;
    $init->addConnection(['driver' => 'sqlite', 'database' => $base.'/cache.sqlite', 'prefix' => '']);
    $init->getConnection()->statement('PRAGMA journal_mode=WAL');
    $init->getConnection()->statement('CREATE TABLE cache (key varchar PRIMARY KEY, value text NOT NULL, expiration integer NOT NULL)');
    $init->getConnection()->statement('CREATE TABLE cache_locks (key varchar PRIMARY KEY, owner varchar NOT NULL, expiration integer NOT NULL)');
} else {
    echo "  (pdo_sqlite tidak ada: store database dilewati)\n";
}

// --- paralel: WORKERS proses x EACH penambahan 1 poin, half-life sangat panjang (peluruhan dapat diabaikan)
const WORKERS = 8;
const EACH = 25;
$halfLife = 10_000_000;
if (function_exists('pcntl_fork')) {
    foreach ($stores as $label => $make) {
        $subject = 'paralel-'.$label;
        $pids = [];
        for ($w = 0; $w < WORKERS; $w++) {
            $pid = pcntl_fork();
            if ($pid === 0) {
                // Kode keluar = jumlah penambahan yang dibuang (SQLite tetap sibuk); 255 = proses gagal.
                try {
                    $state = new CacheState($make());
                    for ($i = 0; $i < EACH; $i++) {
                        $state->reputationAdd($subject, 1.0, $halfLife);
                        $state->count('n-'.$label, 3600);
                    }
                } catch (\Throwable $e) {
                    fwrite(STDERR, "  proses anak: ".$e->getMessage()."\n");
                    exit(255);
                }
                exit(min(254, $state->droppedWrites()));
            }
            $pids[] = $pid;
        }
        $crashed = 0;
        $dropped = 0;
        foreach ($pids as $pid) {
            pcntl_waitpid($pid, $status);
            $code = pcntl_wifexited($status) ? pcntl_wexitstatus($status) : 255;
            if ($code === 255) {
                $crashed++;
            } else {
                $dropped += $code;
            }
        }
        $got = (new CacheState($make()))->reputation($subject, $halfLife);
        $want = WORKERS * EACH;
        $counted = (new CacheState($make()))->counts(['n-'.$label])['n-'.$label];
        printf("  %-8s %d proses x %d: reputasi %.2f dan penghitung %d dari %d, %d penambahan dibuang karena tetap sibuk\n", $label, WORKERS, EACH, $got, $counted, $want, $dropped);
        if ($crashed > 0) {
            $fail("paralel $label", "$crashed proses gagal");
        }
        // Atomik berarti tidak ada penambahan yang hilang selain yang memang dibuang (dan dihitung) setelah
        // BUSY_ATTEMPTS: tercatat + dibuang = total, persis. Baca-ubah-tulis yang saling menimpa (bug lama: 16-19%
        // tercatat) melanggar ini. Banyaknya yang dibuang dibatasi terpisah: retry yang rusak membuang jauh lebih banyak.
        $lost = ($want - $got) + ($want - $counted);
        if (abs($lost - $dropped) > 0.5) {
            $fail("paralel $label", sprintf('reputasi %.2f dan penghitung %d dari %d: %.2f hilang, padahal hanya %d dibuang (penambahan saling menimpa)', $got, $counted, $want, $lost, $dropped));
        }
        if ($dropped > 0.05 * 2 * $want) {
            $fail("paralel $label", "$dropped dari ".(2 * $want)." penambahan dibuang (lebih dari 5%): retry SQLite tidak bekerja");
        }
    }

    // claim: dari WORKERS proses yang mengambil kunci yang sama bersamaan, tepat satu yang menang. Firewall memakai ini
    // agar satu ledakan request paralel menghasilkan satu ban (dulu 8 request paralel menulis 4 ban, offense 1-4).
    foreach ($stores as $label => $make) {
        $start = microtime(true) + 0.5;
        $pids = [];
        for ($w = 0; $w < WORKERS; $w++) {
            $pid = pcntl_fork();
            if ($pid === 0) {
                try {
                    $state = new CacheState($make());
                    while (microtime(true) < $start) {
                        usleep(100);
                    }
                    exit($state->claim('race-'.$label, 30) ? 1 : 0);
                } catch (\Throwable $e) {
                    fwrite(STDERR, "  proses anak: ".$e->getMessage()."\n");
                    exit(255);
                }
            }
            $pids[] = $pid;
        }
        $won = $crashed = 0;
        foreach ($pids as $pid) {
            pcntl_waitpid($pid, $status);
            $code = pcntl_wifexited($status) ? pcntl_wexitstatus($status) : 255;
            $code === 255 ? $crashed++ : $won += $code;
        }
        printf("  %-8s claim paralel: %d dari %d proses menang\n", $label, $won, WORKERS);
        if ($won !== 1 || $crashed > 0) {
            $fail("claim paralel $label", "$won pemenang (harap 1), $crashed proses gagal");
        }
        if (! (new CacheState($make()))->claimed('race-'.$label)) {
            $fail("claim paralel $label", 'kunci tidak terbaca sebagai dipegang');
        }
    }
} else {
    echo "  (pcntl tidak ada: bagian paralel dilewati)\n";
}

// --- peluruhan dengan jam buatan (store array)
$t = 1_800_000_000.0;
$state = new CacheState(new Repository(new Illuminate\Cache\ArrayStore), function () use (&$t): float {
    return $t;
});
$near = function (string $name, float $got, float $want, float $tol = 0.01) use ($fail): void {
    if (abs($got - $want) > $tol) {
        $fail($name, sprintf('dapat %.4f, harap %.4f', $got, $want));
    }
};
$hl = 600;
$near('tambah 4', $state->reputationAdd('a', 4.0, $hl), 4.0);
$t += 600;
$near('satu half-life kemudian', $state->reputation('a', $hl), 2.0);
$near('tambah 1 setelah meluruh', $state->reputationAdd('a', 1.0, $hl), 3.0);
$t += 1200;
$near('dua half-life lagi', $state->reputation('a', $hl), 0.75);

// melewati batas jendela (SPAN = 8 half-life = 4800 s): nilai dari jendela sebelumnya tetap terbawa
$t = ceil($t / 4800) * 4800 - 10;
$near('sebelum batas jendela', $state->reputationAdd('b', 10.0, $hl), 10.0);
$t += 20;
$near('sesudah batas jendela', $state->reputation('b', $hl), 10 * 2 ** (-20 / 600));
$near('tambah di jendela baru', $state->reputationAdd('b', 5.0, $hl), 10 * 2 ** (-20 / 600) + 5);
$t += 4800 * 2;
$near('dua jendela kemudian', $state->reputation('b', $hl), 0.0, 0.001);

// laju yang dibahas docs/REPUTATION.md: skor 3 tiap 30 detik, flag_points 1 -> ban (>= 15) pada request ke-21
$hits = 0;
for ($i = 1; $i <= 40 && $hits === 0; $i++) {
    if ($state->reputationAdd('c', 1.0, $hl) >= 15) {
        $hits = $i;
    }
    $t += 30;
}
if ($hits !== 21) {
    $fail('ban pada laju 1/30 s', "ban pada request ke-$hits, harap ke-21");
}

// reset menghapus semua jendela, termasuk subjek IPv6 (berisi ":") dan half-life lain
$state->reputationAdd('2001:db8::/64', 9.0, $hl);
$state->reputationAdd('2001:db8::/64', 9.0, 300);
$state->reputationReset('2001:db8::/64');
$near('reset IPv6 hl 600', $state->reputation('2001:db8::/64', $hl), 0.0, 0.0001);
$near('reset IPv6 hl 300', $state->reputation('2001:db8::/64', 300), 0.0, 0.0001);
$near('setelah reset bisa naik lagi', $state->reputationAdd('2001:db8::/64', 2.0, $hl), 2.0);
$near('poin pecahan', $state->reputationAdd('frac', 0.25, $hl), 0.25, 0.001);

// claim berurutan (store array, jam Carbon): sekali ambil, dilepas, kedaluwarsa
Illuminate\Support\Carbon::setTestNow(Illuminate\Support\Carbon::now());
$claims = new CacheState(new Repository(new Illuminate\Cache\ArrayStore));
$steps = [
    'ambil pertama' => $claims->claim('k', 30) === true,
    'ambil kedua ditolak' => $claims->claim('k', 30) === false,
    'terbaca dipegang' => $claims->claimed('k') === true,
    'kunci lain bebas' => $claims->claim('k2', 30) === true && $claims->claimed('k3') === false,
];
$claims->release('k');
$steps['dilepas'] = $claims->claimed('k') === false && $claims->claim('k', 30) === true;
Illuminate\Support\Carbon::setTestNow(Illuminate\Support\Carbon::now()->addSeconds(31));
$steps['kedaluwarsa'] = $claims->claimed('k') === false && $claims->claim('k', 30) === true;
Illuminate\Support\Carbon::setTestNow();
foreach ($steps as $name => $ok) {
    if (! $ok) {
        $fail("claim: $name", 'salah');
    }
}

if ($failed > 0) {
    fwrite(STDERR, "$failed state test(s) failed\n");
    exit(1);
}
echo "cache state ok\n";
