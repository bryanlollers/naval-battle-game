<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class RequirePlayer
{
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->user()->player === null) {
            return response()->json(['message' => 'Complete onboarding to enter the Docks.'], 403);
        }

        return $next($request);
    }
}
