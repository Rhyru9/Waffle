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

        $headers = $status === 429 ? ['Retry-After' => (string) max(1, (int) $this->settings->get('rate_limit.per', 60))] : [];

        if ($request->expectsJson()) {
            return response()->json(['message' => $message, 'incident' => $incident], $status, $headers);
        }

        return response()->view('waffle::blocked', ['message' => $message, 'incident' => $incident], $status, $headers);
    }
}
