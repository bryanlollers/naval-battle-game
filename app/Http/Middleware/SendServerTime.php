<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Sends the server's clock (Unix milliseconds) so the frontend can line its countdowns up with the server's timers. */
class SendServerTime
{
    public const HEADER = 'X-Server-Time';

    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);
        $response->headers->set(self::HEADER, (string) now()->getTimestampMs());

        return $response;
    }
}
