<?php
declare(strict_types=1);

// Runs fixtures/bad-packs.json: the same list engines/js/test/pack-bad.test.js runs. Each case starts from a copy of
// the real pack, applies its steps, recomputes the locks as `relock` says, then the pack must be accepted or
// rejected (with the message the list gives, when it gives one).
require dirname(__DIR__) . "/src/Inspector.php";

use Waffle\Pack\Loader;

$root = dirname(__DIR__, 3);
$list = json_decode((string) file_get_contents($root . "/fixtures/bad-packs.json"), false, 64, JSON_THROW_ON_ERROR);
$failed = 0;
$fail = static function (string $message) use (&$failed): void {
    fwrite(STDERR, $message . "\n");
    $failed++;
};

function removeTree(string $path): void
{
    if (is_link($path) || is_file($path)) {
        unlink($path);
        return;
    }
    foreach (scandir($path) ?: [] as $entry) {
        if ($entry !== "." && $entry !== "..") {
            removeTree($path . "/" . $entry);
        }
    }
    rmdir($path);
}

function copyTree(string $from, string $to): void
{
    if (is_dir($from)) {
        mkdir($to, 0777, true);
        foreach (scandir($from) ?: [] as $entry) {
            if ($entry !== "." && $entry !== "..") {
                copyTree($from . "/" . $entry, $to . "/" . $entry);
            }
        }
        return;
    }
    copy($from, $to);
}

/** @return array{base:string,dir:string,outside:string} */
function freshPack(string $root): array
{
    $base = sys_get_temp_dir() . "/waffle-bad-" . bin2hex(random_bytes(6));
    mkdir($base . "/pack", 0777, true);
    mkdir($base . "/outside", 0777, true);
    foreach (["pack.json", "integrity.json", "classes", "fixtures", "schema"] as $item) {
        copyTree($root . "/" . $item, $base . "/pack/" . $item);
    }
    return ["base" => $base, "dir" => $base . "/pack", "outside" => $base . "/outside"];
}

/** JSON the way tools/integrity.mjs writes it: two-space indent, no escaped slashes or unicode, trailing newline. */
function encodeJson(mixed $value): string
{
    $text = json_encode($value, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
    return preg_replace_callback('/^( +)/m', static fn(array $m): string => str_repeat(" ", intdiv(strlen($m[1]), 2)), $text) . "\n";
}

function &walkPath(mixed &$node, array $path): mixed
{
    $current = &$node;
    foreach ($path as $key) {
        if (is_array($current)) {
            $current = &$current[$key];
        } else {
            $current = &$current->{$key};
        }
    }
    return $current;
}

function mutateJson(mixed &$data, array $path, mixed $value, bool $remove): void
{
    $key = array_pop($path);
    $parent = &walkPath($data, $path);
    if (is_array($parent)) {
        if ($remove) {
            unset($parent[$key]);
        } else {
            $parent[$key] = $value;
        }
    } elseif ($remove) {
        unset($parent->{$key});
    } else {
        $parent->{$key} = $value;
    }
}

function editJson(string $file, callable $edit): void
{
    $data = json_decode((string) file_get_contents($file), false, 64, JSON_THROW_ON_ERROR);
    $edit($data);
    file_put_contents($file, encodeJson($data));
}

/** @param array{base:string,dir:string,outside:string} $pack */
function applyStep(array $pack, object $step): void
{
    $full = $pack["dir"] . "/" . $step->file;
    switch ($step->op) {
        case "set":
            editJson($full, static function (&$data) use ($step): void {
                mutateJson($data, $step->path, $step->value, false);
            });
            return;
        case "delete":
            editJson($full, static function (&$data) use ($step): void {
                mutateJson($data, $step->path, null, true);
            });
            return;
        case "append":
            editJson($full, static function (&$data) use ($step): void {
                $copy = unserialize(serialize(walkPath($data, $step->from)));
                $list = &walkPath($data, $step->path);
                $list[] = $copy;
            });
            return;
        case "swap":
            editJson($full, static function (&$data) use ($step): void {
                $list = &walkPath($data, $step->path);
                [$list[$step->a], $list[$step->b]] = [$list[$step->b], $list[$step->a]];
            });
            return;
        case "write":
            file_put_contents($full, $step->text);
            return;
        case "prefix":
            file_put_contents($full, $step->text . file_get_contents($full));
            return;
        case "crlf": // what a Windows checkout with core.autocrlf=true does to a text file
            file_put_contents($full, str_replace("\n", "\r\n", str_replace("\r\n", "\n", (string) file_get_contents($full))));
            return;
        case "remove":
            unlink($full);
            return;
        case "symlink":
            $target = $pack["outside"] . "/" . str_replace("/", "_", $step->file);
            copy($full, $target);
            unlink($full);
            symlink($target, $full);
            return;
    }
    throw new RuntimeException("unknown step {$step->op}");
}

function relock(string $dir, string $mode): void
{
    if ($mode === "none") {
        return;
    }
    if ($mode === "all") {
        $pack = json_decode((string) file_get_contents($dir . "/pack.json"), false, 64, JSON_THROW_ON_ERROR);
        foreach ($pack->classes as $entry) {
            if (is_object($entry) && isset($entry->file) && is_string($entry->file) && is_file($dir . "/" . $entry->file)) {
                $entry->sha256 = hash("sha256", (string) file_get_contents($dir . "/" . $entry->file));
            }
        }
        file_put_contents($dir . "/pack.json", encodeJson($pack));
    }
    $integrity = json_decode((string) file_get_contents($dir . "/integrity.json"), false, 64, JSON_THROW_ON_ERROR);
    $integrity->pack = hash("sha256", (string) file_get_contents($dir . "/pack.json"));
    foreach (array_keys(get_object_vars($integrity->files)) as $rel) {
        if (is_file($dir . "/" . $rel)) {
            $integrity->files->{$rel} = hash("sha256", (string) file_get_contents($dir . "/" . $rel));
        }
    }
    file_put_contents($dir . "/integrity.json", encodeJson($integrity));
}

// ---- the list ------------------------------------------------------------------------------------------------
if (count($list->cases) < 100) {
    $fail("the list is not supposed to be this small: " . count($list->cases));
}
foreach ($list->cases as $item) {
    $pack = freshPack($root);
    try {
        foreach ($item->steps as $step) {
            applyStep($pack, $step);
        }
        relock($pack["dir"], $item->relock);
        try {
            Loader::load($pack["dir"]);
            $message = null;
        } catch (Throwable $error) {
            $message = $error->getMessage();
        }
        if ($item->error === false) {
            if ($message !== null) {
                $fail("{$item->name}: must load, was rejected: {$message}");
            }
        } elseif ($message === null) {
            $fail("{$item->name}: must be rejected, it loaded");
        } elseif (is_string($item->error) && !str_contains($message, $item->error)) {
            $fail("{$item->name}: message was \"{$message}\", expected \"{$item->error}\"");
        }
    } finally {
        removeTree($pack["base"]);
    }
}

// ---- relock() is what tools/integrity.mjs writes --------------------------------------------------------------
$pack = freshPack($root);
try {
    relock($pack["dir"], "all");
    foreach (["pack.json", "integrity.json"] as $file) {
        if (file_get_contents($pack["dir"] . "/" . $file) !== file_get_contents($root . "/" . $file)) {
            $fail("relock() changed {$file} of the clean pack: its bytes differ from tools/integrity.mjs's");
        }
    }
} finally {
    removeTree($pack["base"]);
}

if ($failed > 0) {
    exit(1);
}
echo "php bad-pack tests ok (" . count($list->cases) . " cases)\n";
