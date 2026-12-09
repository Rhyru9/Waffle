<?php

namespace Waffle\Laravel\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use Waffle\Laravel\Firewall;
use Waffle\Laravel\Support\Settings;

final class WaffleFirewall
{
    public function __construct(private Firewall $firewall, private Settings $settings)
    {
    }

    public function handle(Request $request, Closure $next): Response
    {
        $verdict = $this->firewall->evaluate($request);
        $request->attributes->set('waffle.verdict', $verdict);

        if (! $verdict->blocks()) {
            return $next($request);
        }

        $status = $verdict->status ?? (int) config('waffle.response.status', 403);
        $message = (string) config('waffle.response.message', 'Request diblokir oleh firewall.');
        // Alasan detail sengaja tidak dikirim ke klien (membantu penyerang menyetel payload); cukup nomor insiden.
        $incident = $verdict->eventId ? 'W-'.$verdict->eventId : ($verdict->banId ? 'B-'.$verdict->banId : null);

        $retry = $status === 429 ? max(1, (int) $this->settings->get('rate_limit.per', 60)) : null;
        $headers = $retry !== null ? ['Retry-After' => (string) $retry] : [];

        if ($request->expectsJson()) {
            return response()->json(['message' => $message, 'incident' => $incident], $status, $headers);
        }

        $client = $request->attributes->get('waffle.client_ip');
        [$locale, $negotiated] = $this->locale($request);
        $headers['Content-Language'] = $locale;
        if ($negotiated) {
            $headers['Vary'] = 'Accept-Language'; // cache/CDN tidak boleh menyajikan bahasa yang salah
        }

        return response()->view('waffle::blocked', [
            'locale' => $locale,
            'message' => $message,
            'incident' => $incident,
            'status' => $status,
            // Jenis menentukan judul dan warna saja; alasan dan kelas serangan tetap tidak dikirim ke klien.
            'kind' => $status === 429 ? 'rate' : ($verdict->banId && ! $verdict->eventId ? 'ban' : 'block'),
            'retry' => $retry,
            'ip' => $client?->ip ?? $request->ip(),
            'time' => gmdate('Y-m-d H:i:s').' UTC',
            'retryUrl' => $request->isMethodSafe() ? $request->fullUrl() : null,
        ], $status, $headers);
    }

    private const LOCALES = ['id', 'en', 'zh', 'ru'];

    /**
     * Bahasa halaman blokir: waffle.response.locale bila dikunci; bila "auto", bahasa pertama di Accept-Language yang
     * didukung (zh-CN -> zh, ru-RU -> ru), lalu app.locale, lalu en.
     *
     * @return array{0:string,1:bool} [locale, ditentukan dari Accept-Language]
     */
    private function locale(Request $request): array
    {
        $fixed = strtolower((string) config('waffle.response.locale', 'auto'));
        if (in_array($fixed, self::LOCALES, true)) {
            return [$fixed, false];
        }
        foreach ($request->getLanguages() as $tag) {
            $primary = strtolower((string) strtok($tag, '_-'));
            if (in_array($primary, self::LOCALES, true)) {
                return [$primary, true];
            }
        }
        $app = strtolower((string) strtok((string) config('app.locale', 'en'), '_-'));

        return [in_array($app, self::LOCALES, true) ? $app : 'en', true];
    }
}
