<?php

namespace Waffle\Laravel\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Symfony\Component\HttpFoundation\Response;
use Waffle\Laravel\Support\ClientIp;
use Waffle\Laravel\Support\IpRanges;

/**
 * HTTP Basic auth untuk panel Waffle, dikendalikan dari .env.
 *
 * Aktif hanya bila waffle.panel.auth.enabled = true (WAFFLE_AUTH=true).
 * - Perbandingan username constant-time; password memakai password_verify bila hash tersedia.
 * - Percobaan gagal dibatasi per subjek IP (IPv6 per prefix, bawaan /64); melewati batas -> 429 + Retry-After.
 * - Konfigurasi tidak lengkap -> 503 (fail-closed), bukan panel terbuka.
 * - require_https -> 403 bila bukan HTTPS.
 * - Sukses menandai request agar Gate 'viewWaffle' bawaan ikut mengizinkan.
 */
final class WafflePanelAuth
{
    /** Laporkan salah konfigurasi sekali per proses, jangan banjiri log tiap request. */
    private static bool $reported = false;

    /**
     * @param Request $request
     * @param Closure $next
     * @return Response
     */
    public function handle(Request $request, Closure $next): Response
    {
        if (! config('waffle.panel.auth.enabled')) {
            return $next($request);
        }

        if (config('waffle.panel.auth.require_https') && ! $request->isSecure()) {
            abort(403, 'Panel Waffle hanya dapat diakses melalui HTTPS.', ['Cache-Control' => 'no-store, private']);
        }

        $user = (string) config('waffle.panel.auth.username', '');
        $plain = (string) config('waffle.panel.auth.password', '');
        $hash = (string) config('waffle.panel.auth.password_hash', '');
        $hashInvalid = $hash !== '' && password_get_info($hash)['algoName'] === 'unknown';

        if ($user === '' || str_contains($user, ':') || ($plain === '' && $hash === '') || $hashInvalid) {
            if (! self::$reported) {
                self::$reported = true;
                report(new \RuntimeException(
                    'waffle: WAFFLE_AUTH=true tetapi konfigurasi tidak valid (user kosong, user memuat ":", '
                    .'password/hash kosong, atau hash tidak dikenali). Panel diblokir (fail-closed).'
                ));
            }

            abort(503, 'Panel authentication is not configured.', ['Cache-Control' => 'no-store, private']);
        }

        $key = 'waffle-panel-auth:'.$this->subject($request);
        $max = max(1, (int) config('waffle.panel.auth.max_attempts', 10));
        $decay = max(1, (int) config('waffle.panel.auth.decay_seconds', 60));

        if (RateLimiter::tooManyAttempts($key, $max)) {
            $headers = [
                'Retry-After' => (string) max(1, RateLimiter::availableIn($key)),
                'Cache-Control' => 'no-store, private',
            ];

            if ($request->expectsJson()) {
                return response()->json(['message' => 'Too many authentication attempts.'], 429, $headers);
            }

            return response('Too many authentication attempts.', 429, $headers);
        }

        $givenUser = (string) $request->getUser();
        $givenPass = (string) $request->getPassword();
        $hasCredentials = $request->getUser() !== null || $request->getPassword() !== null;

        // Selalu evaluasi keduanya agar waktu respons tidak membocorkan bagian mana yang salah.
        $userOk = hash_equals($user, $givenUser);
        $passOk = $hash !== '' ? password_verify($givenPass, $hash) : hash_equals($plain, $givenPass);

        if (! ($userOk && $passOk)) {
            // Jangan hitung tantangan awal tanpa kredensial (handshake browser); hanya percobaan nyata.
            if ($hasCredentials) {
                RateLimiter::hit($key, $decay);
            }

            return $this->challenge($request);
        }

        RateLimiter::clear($key);
        $request->attributes->set('waffle.panel.authenticated', true);

        $response = $next($request);
        $response->headers->set('Cache-Control', 'no-store, private');
        $response->headers->set('X-Robots-Tag', 'noindex, nofollow');

        return $response;
    }

    private function challenge(Request $request): Response
    {
        $realm = preg_replace('/[^A-Za-z0-9 ._\-]/', '', (string) config('waffle.panel.auth.realm', 'Waffle panel')) ?: 'Waffle panel';
        $headers = [
            'WWW-Authenticate' => sprintf('Basic realm="%s", charset="UTF-8"', $realm),
            'Cache-Control' => 'no-store, private',
        ];

        if ($request->expectsJson()) {
            return response()->json(['message' => 'Authentication required.'], 401, $headers);
        }

        return response('Authentication required.', 401, $headers);
    }

    /** Subjek rate limit: IP asli menurut client_ip Waffle; IPv6 dikelompokkan per prefix (bawaan /64). */
    private function subject(Request $request): string
    {
        $client = $request->attributes->get('waffle.client_ip');
        if (! $client instanceof ClientIp) {
            $client = ClientIp::resolve($request, (array) config('waffle.client_ip', []));
        }

        return IpRanges::subject($client->ip, (int) config('waffle.client_ip.ipv6_prefix', 64));
    }
}
