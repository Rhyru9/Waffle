<?php

namespace Waffle\Laravel\Support;

use Illuminate\Http\Request;

/**
 * Menentukan IP asli klien (origin IP) di belakang CDN, load balancer, atau reverse proxy.
 *
 * Aturan kepercayaan: header penerusan HANYA dibaca bila koneksi langsung (REMOTE_ADDR) berasal dari proxy tepercaya.
 * Klien yang menghubungi server langsung bisa mengirim X-Forwarded-For apa pun; menerimanya berarti penyerang bisa
 * memilih IP yang di-ban (orang lain) atau lolos dari ban (IP acak per request).
 *
 * X-Forwarded-For dibaca dari KANAN ke kiri: setiap proxy menambahkan alamat yang ia lihat di ujung kanan, jadi
 * entri paling kanan yang bukan proxy tepercaya adalah klien. Entri di kirinya dikirim klien dan tidak bisa dipercaya.
 */
final class ClientIp
{
    public function __construct(
        public readonly string $ip,          // IP yang dipakai untuk reputasi, ban, dan log
        public readonly string $remote,      // REMOTE_ADDR (koneksi TCP langsung)
        public readonly string $source,      // remote_addr | nama header yang dipakai
        public readonly array $chain = [],   // rantai alamat dari header, kiri ke kanan
        public readonly bool $spoofed = false, // header penerusan datang dari klien yang tidak tepercaya
    ) {
    }

    /**
     * @param  array{trusted_proxies?:list<string>,headers?:list<string>}  $config
     */
    public static function resolve(Request $request, array $config): self
    {
        $remote = IpRanges::normalize($request->server->get('REMOTE_ADDR')) ?? '0.0.0.0';
        $headers = array_map('strtolower', $config['headers'] ?? ['cf-connecting-ip', 'true-client-ip', 'x-forwarded-for', 'forwarded']);
        $trusted = IpRanges::expand($config['trusted_proxies'] ?? []);

        if (! IpRanges::contains($remote, $trusted)) {
            $spoofed = false;
            foreach ($headers as $h) {
                if ($request->headers->has($h)) {
                    $spoofed = true;
                    break;
                }
            }

            return new self($remote, $remote, 'remote_addr', [], $spoofed);
        }

        foreach ($headers as $header) {
            $raw = $request->headers->all($header);
            if ($raw === []) {
                continue;
            }
            $value = implode(',', $raw); // beberapa baris header yang sama digabung, sesuai RFC 9110
            if (! in_array($header, ['x-forwarded-for', 'forwarded', 'x-real-ip'], true)
                && ! self::fromTrustedEdge(self::peer($request, $remote), $trusted)) {
                // Header CDN satu nilai (CF-Connecting-IP, True-Client-IP) tidak punya rantai: nginx/Caddy lokal
                // meneruskannya apa adanya dari klien. Header ini hanya sah bila hop yang menyerahkannya ke proxy
                // lokal adalah proxy tepercaya publik (edge CDN), bukan klien sembarang atau proxy privat sendiri.
                // X-Real-IP (bila dipasang sendiri di config) tidak ikut: ia hanya sah bila proxy lokal menimpanya.
                continue;
            }
            $chain = match ($header) {
                'x-forwarded-for' => self::list($value),
                'forwarded' => self::forwarded($value),
                default => [IpRanges::normalize(trim(explode(',', $value)[0]))], // header satu nilai dari CDN
            };
            $ip = self::rightmostUntrusted($chain, $trusted);
            if ($ip !== null) {
                return new self($ip, $remote, $header, array_map(fn ($a) => $a ?? 'invalid', $chain));
            }
        }

        return new self($remote, $remote, 'remote_addr');
    }

    /**
     * Hop yang menyerahkan request ke infrastruktur sendiri. Bila REMOTE_ADDR bukan proxy privat (edge CDN terhubung
     * langsung), itulah hop-nya. Bila REMOTE_ADDR proxy lokal/privat, hop-nya entri paling kanan X-Forwarded-For
     * (ditulis proxy itu dari koneksi yang ia terima); tanpa X-Forwarded-For, REMOTE_ADDR sendiri.
     */
    private static function peer(Request $request, string $remote): ?string
    {
        $xff = $request->headers->all('x-forwarded-for');
        if ($xff === [] || ! IpRanges::contains($remote, IpRanges::PRESETS['private'])) {
            return $remote;
        }
        $chain = self::list(implode(',', $xff));

        return $chain[count($chain) - 1];
    }

    /** Hop tepercaya DAN publik: edge CDN (mis. preset cloudflare), bukan proxy loopback/privat milik sendiri. */
    private static function fromTrustedEdge(?string $peer, array $trusted): bool
    {
        return $peer !== null
            && IpRanges::contains($peer, $trusted)
            && ! IpRanges::contains($peer, IpRanges::PRESETS['private']);
    }

    /** @return list<?string> */
    private static function list(string $value): array
    {
        return array_map(fn ($part) => IpRanges::normalize($part), explode(',', $value));
    }

    /** RFC 7239: Forwarded: for=192.0.2.60;proto=http, for="[2001:db8::1]:4711" @return list<?string> */
    private static function forwarded(string $value): array
    {
        $out = [];
        foreach (explode(',', $value) as $element) {
            $for = null;
            foreach (explode(';', $element) as $pair) {
                [$k, $v] = array_pad(explode('=', trim($pair), 2), 2, '');
                if (strtolower(trim($k)) === 'for') {
                    $for = IpRanges::normalize($v); // "unknown" dan pengenal tersamar (_hidden) menjadi null
                }
            }
            $out[] = $for;
        }

        return $out;
    }

    /**
     * Jalan dari kanan: lewati proxy tepercaya, ambil yang pertama bukan proxy. Berhenti pada entri rusak:
     * apa pun di kirinya ditulis oleh pihak yang tidak kita percaya. Bila semua tepercaya, pakai yang paling kiri.
     *
     * @param  list<?string>  $chain
     */
    private static function rightmostUntrusted(array $chain, array $trusted): ?string
    {
        $last = null;
        for ($i = count($chain) - 1; $i >= 0; $i--) {
            $ip = $chain[$i];
            if ($ip === null) {
                return $last; // entri rusak: alamat tepercaya terakhir yang terlihat (proxy), bukan tebakan
            }
            if (! IpRanges::contains($ip, $trusted)) {
                return $ip;
            }
            $last = $ip;
        }

        return $last;
    }
}
