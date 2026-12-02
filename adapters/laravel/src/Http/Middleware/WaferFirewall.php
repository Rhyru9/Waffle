<?php

namespace Wafer\Laravel\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use Wafer\Laravel\Firewall;

final class WaferFirewall
{
    public function __construct(private Firewall $firewall)
    {
    }

    public function handle(Request $request, Closure $next): Response
    {
        $verdict = $this->firewall->evaluate($request);
        $request->attributes->set('wafer.verdict', $verdict);

        if (! $verdict->blocks()) {
            return $next($request);
        }

        $status = $verdict->status ?? (int) config('wafer.response.status', 403);
        $message = (string) config('wafer.response.message', 'Request diblokir oleh firewall.');
        // Alasan detail sengaja tidak dikirim ke klien (membantu penyerang menyetel payload); cukup nomor insiden.
        $incident = $verdict->eventId ? 'W-'.$verdict->eventId : ($verdict->banId ? 'B-'.$verdict->banId : null);

        $headers = $status === 429 ? ['Retry-After' => (string) max(1, (int) config('wafer.rate_limit.per', 60))] : [];

        if ($request->expectsJson()) {
            return response()->json(['message' => $message, 'incident' => $incident], $status, $headers);
        }

        return response()->view('wafer::blocked', ['message' => $message, 'incident' => $incident], $status, $headers);
    }
}
