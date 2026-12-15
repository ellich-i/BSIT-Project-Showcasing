<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

/**
 * Tells PostgreSQL who is making this request, so Row Level Security can
 * decide which rows they may see or change.
 *
 * Must run AFTER authentication, so $request->user() is known.
 */
class SetDatabaseUser
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        return DB::transaction(function () use ($request, $next, $user) {
            // The third argument "true" makes the setting local to this
            // transaction, so it can never leak into the next request.
            DB::select(
                "SELECT set_config('app.user_id', ?, true), set_config('app.role', ?, true)",
                [$user ? (string) $user->id : '', $user?->role ?? '']
            );

            return $next($request);
        });
    }
}