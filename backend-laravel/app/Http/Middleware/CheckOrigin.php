<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * CSRF defence for a cookie-based API. Together with SameSite=Strict on the
 * cookie, a state-changing request must come from our own front end.
 */
class CheckOrigin
{
    public function handle(Request $request, Closure $next): Response
    {
        $origin = $request->headers->get('Origin');
        $allowed = rtrim(config('app.frontend_url'), '/');

        if (! $request->isMethodSafe() && $origin && rtrim($origin, '/') !== $allowed) {
            return response()->json(['message' => 'Request origin not allowed.'], 403);
        }

        return $next($request);
    }
}
