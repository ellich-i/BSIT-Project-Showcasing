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
 * Must run AFTER authentication, so the Sanctum user is known. The whole
 * request runs inside one transaction, because set_config(..., true) only
 * lasts until the transaction ends. That keeps one request's identity from
 * ever leaking into the next one that reuses the connection.
 */
class SetDatabaseUser
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user('sanctum');

        return DB::transaction(function () use ($next, $request, $user) {
            DB::select(
                'SELECT set_config(?, ?, true), set_config(?, ?, true)',
                [
                    'app.user_id', $user ? (string) $user->id : '',
                    'app.role', $user?->role ?? '',
                ]
            );

            return $next($request);
        });
    }
}
