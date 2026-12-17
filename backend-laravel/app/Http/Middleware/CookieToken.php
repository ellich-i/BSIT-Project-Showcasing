<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * The browser keeps the Sanctum token in an httpOnly cookie (JavaScript cannot
 * read it, which limits XSS damage). This middleware copies it into the
 * Authorization header so that auth:sanctum can find it, exactly like a
 * normal Bearer token from Week 12.
 */
class CookieToken
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! $request->bearerToken() && $request->cookie('token')) {
            $request->headers->set('Authorization', 'Bearer '.$request->cookie('token'));
        }

        return $next($request);
    }
}
