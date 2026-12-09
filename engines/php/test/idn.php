<?php
declare(strict_types=1);

// Unicode look-alikes of a loopback host, checked against this platform's curl (libidn2 on Linux, the system IDN
// on macOS and Windows): every host that curl actually connects to on 127.0.0.1 must be detected as SSRF.
// Hosts come from fixtures/idn-hosts.json (one look-alike character per host; tools/gen_idn_hosts.py) plus the
// integer, hex and trailing-dot forms. Requests run in parallel against a local `php -S`; nothing leaves the machine.
// Skipped when ext-curl is missing or curl was built without IDN support.
require dirname(__DIR__) . "/src/Inspector.php";

use Waffle\Inspector;

if (!function_exists('curl_multi_init')) {
    echo "php idn tests skipped (no ext-curl)\n";
    exit(0);
}
$version = curl_version();
if (!($version['features'] & CURL_VERSION_IDN)) {
    echo "php idn tests skipped (curl {$version['version']} without IDN)\n";
    exit(0);
}

$root = dirname(__DIR__, 3);
$engine = Inspector::load($root);
$map = json_decode((string) file_get_contents("$root/fixtures/idn-hosts.json"), true)['map'];

$hosts = [];
foreach ($map as $target => $codepoints) {
    $target = (string) $target; // PHP turns the keys "0", "1", ... into integers
    foreach ($codepoints as $cp) {
        $char = mb_chr($cp, 'UTF-8');
        if ($target === '.') {
            $hosts[] = str_replace('.', $char, '127.0.0.1');
        } else {
            $base = ctype_digit($target) ? '127.0.0.1' : 'localhost';
            $hosts[] = substr_replace($base, $char, strpos($base, $target), 1);
        }
    }
}
$hosts = array_merge($hosts, ['２１３０７０６４３３', '０x7f000001', '１２７.１', '127.0.0.⒈', 'ｌｏｃａｌｈｏｓｔ。', 'localhost.']);

$dir = sys_get_temp_dir() . '/waffle-idn-' . getmypid();
@mkdir($dir);
file_put_contents("$dir/index.php", '<?php echo "waffle-idn-ok";');
$log = fopen("$dir/server.log", 'w');
$server = null;
$port = 0;
for ($try = 0; $try < 10 && $server === null; $try++) {
    $port = random_int(20000, 60000);
    $proc = proc_open([PHP_BINARY, '-S', "127.0.0.1:$port", '-t', $dir], [0 => ['pipe', 'r'], 1 => $log, 2 => $log], $pipes);
    for ($wait = 0; $wait < 50; $wait++) {
        usleep(100000);
        if ($sock = @fsockopen('127.0.0.1', $port, $errno, $errstr, 0.2)) {
            fclose($sock);
            $server = $proc;
            break;
        }
    }
    if ($server === null) {
        proc_terminate($proc);
    }
}
$cleanup = function () use (&$server, $dir, $log): void {
    if ($server !== null) {
        proc_terminate($server);
    }
    fclose($log);
    foreach (glob("$dir/*") ?: [] as $f) {
        @unlink($f);
    }
    @rmdir($dir);
};
if ($server === null) {
    $cleanup();
    fwrite(STDERR, "php idn tests: could not start php -S on 127.0.0.1\n");
    exit(1);
}

$fetch = function (array $hosts) use ($port): array {
    $multi = curl_multi_init();
    $handles = [];
    foreach ($hosts as $i => $host) {
        $h = curl_init("http://$host:$port/");
        curl_setopt_array($h, [
            CURLOPT_RETURNTRANSFER => true, CURLOPT_CONNECTTIMEOUT_MS => 5000, CURLOPT_TIMEOUT_MS => 10000,
            CURLOPT_PROXY => '', CURLOPT_NOPROXY => '*',
        ]);
        curl_multi_add_handle($multi, $h);
        $handles[$i] = $h;
    }
    do {
        $status = curl_multi_exec($multi, $running);
        if ($running) {
            curl_multi_select($multi, 0.5);
        }
    } while ($running && $status === CURLM_OK);
    $reached = [];
    foreach ($handles as $i => $h) {
        if (curl_multi_getcontent($h) === 'waffle-idn-ok') {
            $reached[] = $hosts[$i];
        }
        curl_multi_remove_handle($multi, $h);
    }
    curl_multi_close($multi);

    return $reached;
};

$failed = 0;
if ($fetch(['127.0.0.1', 'localhost']) !== ['127.0.0.1', 'localhost']) {
    fwrite(STDERR, "php idn tests: curl does not reach the local server on 127.0.0.1 / localhost\n");
    $failed++;
}
$reached = [];
foreach (array_chunk($hosts, 50) as $chunk) {
    $reached = array_merge($reached, $fetch($chunk));
}
foreach ($reached as $host) {
    // A protocol-relative ASCII host ("//localhost./") is read as an open redirect in a redirect parameter, as before;
    // the look-alike rules cover "//" themselves.
    $urls = ["http://$host/", "http://$host:8080/admin"];
    if (preg_match('/[^\x00-\x7f]/', $host) === 1) {
        $urls[] = "//$host/";
    }
    foreach ($urls as $url) {
        $hit = $engine->inspect('url', $url);
        if ($hit === null || $hit['class'] !== 'ssrf' || $hit['score'] < 3) {
            fwrite(STDERR, "curl reaches loopback through $url but it is not detected as ssrf: " . json_encode($hit) . "\n");
            $failed++;
        }
    }
}
$cleanup();
if ($failed > 0) {
    exit(1);
}
printf("php idn tests ok (curl %s: %d of %d look-alike hosts reach loopback, all detected)\n", $version['version'], count($reached), count($hosts));
