<?php

namespace Waffle\Laravel\Support;

use Symfony\Component\HttpFoundation\IpUtils;

/**
 * Preset rentang proxy tepercaya dan normalisasi alamat IP.
 *
 * Preset dipakai di config `client_ip.trusted_proxies`, mis. ['cloudflare', '10.0.0.0/8'].
 * Daftar Cloudflare disalin dari https://www.cloudflare.com/ips/ (diperiksa 2026-12). Tidak diunduh saat jalan:
 * daftar yang diambil dari jaringan pada saat request adalah permukaan serangan dan titik gagal baru.
 */
final class IpRanges
{
    public const PRESETS = [
        'cloudflare' => [
            '173.245.48.0/20', '103.21.244.0/22', '103.22.200.0/22', '103.31.4.0/22', '141.101.64.0/18',
            '108.162.192.0/18', '190.93.240.0/20', '188.114.96.0/20', '197.234.240.0/22', '198.41.128.0/17',
            '162.158.0.0/15', '104.16.0.0/13', '104.24.0.0/14', '172.64.0.0/13', '131.0.72.0/22',
            '2400:cb00::/32', '2606:4700::/32', '2803:f800::/32', '2405:b500::/32', '2405:8100::/32',
            '2a06:98c0::/29', '2c0f:f248::/32',
        ],
        // Proxy di jaringan sendiri: nginx/Traefik lokal, Docker, Kubernetes, load balancer privat.
        'private' => [
            '127.0.0.0/8', '10.0.0.0/8', '172.16.0.0/12', '192.168.0.0/16', '100.64.0.0/10',
            '::1/128', 'fc00::/7', 'fe80::/10',
        ],
    ];

    /** @param  list<string>  $entries  CIDR, IP tunggal, atau nama preset */
    public static function expand(array $entries): array
    {
        $out = [];
        foreach ($entries as $entry) {
            $entry = trim((string) $entry);
            if ($entry === '') {
                continue;
            }
            array_push($out, ...(self::PRESETS[strtolower($entry)] ?? [$entry]));
        }

        return array_values(array_unique($out));
    }

    public static function contains(string $ip, array $ranges): bool
    {
        return $ranges !== [] && IpUtils::checkIp($ip, $ranges);
    }

    /**
     * Bentuk kanonik: tanpa port, tanpa kurung siku, tanpa zona IPv6, IPv4-mapped IPv6 (::ffff:1.2.3.4) menjadi IPv4,
     * IPv6 dalam bentuk ringkas huruf kecil. null bila bukan IP sah.
     */
    public static function normalize(?string $raw): ?string
    {
        if ($raw === null) {
            return null;
        }
        $ip = trim($raw, " \t\"'");
        if ($ip === '') {
            return null;
        }
        if (str_starts_with($ip, '[')) {                    // [2001:db8::1]:443
            $end = strpos($ip, ']');
            $ip = $end === false ? $ip : substr($ip, 1, $end - 1);
        } elseif (substr_count($ip, ':') === 1) {           // 203.0.113.7:51234
            $ip = explode(':', $ip, 2)[0];
        }
        if (($zone = strpos($ip, '%')) !== false) {         // fe80::1%eth0
            $ip = substr($ip, 0, $zone);
        }
        $bin = @inet_pton($ip);
        if ($bin === false) {
            return null;
        }
        if (strlen($bin) === 16 && str_starts_with($bin, str_repeat("\0", 10)."\xff\xff")) {
            return inet_ntop(substr($bin, 12));
        }

        return inet_ntop($bin);
    }

    /**
     * Subjek reputasi dan ban. IPv4: alamatnya sendiri. IPv6: jaringan /prefix (bawaan /64), karena satu pelanggan
     * biasanya memegang seluruh /64 dan bisa berganti alamat di dalamnya tanpa biaya.
     */
    public static function subject(string $ip, int $ipv6Prefix = 64): string
    {
        if (! str_contains($ip, ':') || $ipv6Prefix >= 128) {
            return $ip;
        }
        $bin = inet_pton($ip);
        $bytes = intdiv($ipv6Prefix, 8);
        $bits = $ipv6Prefix % 8;
        $masked = substr($bin, 0, $bytes);
        if ($bits > 0) {
            $masked .= chr(ord($bin[$bytes]) & (0xFF << (8 - $bits)) & 0xFF);
        }
        $masked = str_pad($masked, 16, "\0");

        return inet_ntop($masked).'/'.$ipv6Prefix;
    }
}
