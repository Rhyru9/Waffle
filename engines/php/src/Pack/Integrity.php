<?php
declare(strict_types=1);

namespace Waffle\Pack;

/**
 * integrity.json: the lock on the pack. It holds the SHA-256 of pack.json and of every file listed under
 * "files" (at least fixtures/inspect.json and the schema). pack.json in turn holds the SHA-256 of every
 * class file (checked in Loader). Nothing is read twice: the bytes that were hashed are the bytes that get
 * parsed, so a file swapped between "check" and "use" cannot slip through.
 * Mirrors engines/js/src/pack/integrity.js.
 * Proven by: engines/php/test/badpacks.php (every rejection below), tools/integrity.mjs writes the file.
 */
final class Integrity
{
    /** integrity.json must lock at least these; an empty "files" object used to load without complaint. */
    public const REQUIRED_LOCKED = ["fixtures/inspect.json", "schema/rule-pack.schema.json"];

    /** A relative path inside the pack, resolved (symlinks included) and checked to stay inside it. */
    public static function safeFile(string $root, string $rel): string
    {
        if (str_contains($rel, "\\") || str_contains($rel, "..") || str_starts_with($rel, "/") || str_contains($rel, "://")) {
            throw new \RuntimeException("path ditolak: {$rel}");
        }
        $rootReal = realpath($root);
        $full = realpath($root . "/" . $rel);
        if ($rootReal === false || $full === false || !str_starts_with($full, $rootReal . DIRECTORY_SEPARATOR)) {
            throw new \RuntimeException("path keluar paket: {$rel}");
        }
        return $full;
    }

    public static function read(string $root, string $rel): string
    {
        $bytes = file_get_contents(self::safeFile($root, $rel));
        if ($bytes === false) {
            throw new \RuntimeException("tidak bisa membaca: {$rel}");
        }
        return $bytes;
    }

    /**
     * A pack checked out with CRLF line endings (git core.autocrlf on Windows, an archive tool, an editor) fails every hash with
     * the same plain message as a tampered file. That mismatch has one known cause worth naming: the bytes with CRLF turned back
     * into LF hash to the locked value. The file is still refused; only the message says why.
     */
    public static function crlfHint(string $bytes, string $expected): string
    {
        if (!str_contains($bytes, "\r\n")) {
            return "";
        }
        return hash_equals($expected, hash("sha256", str_replace("\r\n", "\n", $bytes)))
            ? " (akhir baris CRLF: hash cocok bila LF; checkout dengan LF, lihat .gitattributes dan core.autocrlf)"
            : "";
    }

    /** A top-level file of the pack (integrity.json, pack.json); a missing file is an error, not an empty string. */
    private static function top(string $root, string $name): string
    {
        $path = $root . "/" . $name;
        $bytes = is_file($path) && is_readable($path) ? file_get_contents($path) : false;
        if ($bytes === false) {
            throw new \RuntimeException("tidak bisa membaca: {$name}");
        }
        return $bytes;
    }

    /** Verifies integrity.json against the files and returns the bytes of pack.json that were hashed. */
    public static function verify(string $root): string
    {
        $integrity = json_decode(self::top($root, "integrity.json"), true, 8, JSON_THROW_ON_ERROR);
        if (!is_array($integrity)) {
            throw new \RuntimeException("integrity.json bentuknya salah");
        }
        $keys = array_keys($integrity);
        sort($keys);
        if ($keys !== ["algorithm", "files", "pack"]) {
            throw new \RuntimeException("integrity.json bentuknya salah");
        }
        if ($integrity["algorithm"] !== "sha256") {
            throw new \RuntimeException("algoritma integrity ditolak");
        }
        $packBytes = self::top($root, "pack.json");
        if (!is_string($integrity["pack"]) || !hash_equals($integrity["pack"], hash("sha256", $packBytes))) {
            throw new \RuntimeException("pack.json tidak cocok dengan integrity.json" . (is_string($integrity["pack"]) ? self::crlfHint($packBytes, $integrity["pack"]) : ""));
        }
        if (!is_array($integrity["files"]) || ($integrity["files"] !== [] && array_is_list($integrity["files"]))) {
            throw new \RuntimeException("integrity.json: files ditolak");
        }
        foreach (self::REQUIRED_LOCKED as $rel) {
            if (!array_key_exists($rel, $integrity["files"])) {
                throw new \RuntimeException("integrity.json tidak mengunci {$rel}");
            }
        }
        foreach ($integrity["files"] as $rel => $expected) {
            $bytes = self::read($root, (string) $rel);
            if (!is_string($expected) || !hash_equals($expected, hash("sha256", $bytes))) {
                throw new \RuntimeException("berkas tidak cocok dengan integrity: {$rel}" . (is_string($expected) ? self::crlfHint($bytes, $expected) : ""));
            }
        }
        return $packBytes;
    }
}
