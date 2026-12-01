<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureUserHasRole
{
    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next, string ...$roles): Response
    {
        $user = $request->user();

        if (! $user) {
            return $request->expectsJson()
                ? response()->json(['message' => 'Unauthenticated.'], 401)
                : redirect()->route('login');
        }

        if (! $user->hasRole(...$roles)) {
            $message = 'This page is not available for your account.';

            return $request->expectsJson()
                ? response()->json(['message' => $message], 403)
                : redirect()->route('dashboard')->with('swal_error', $message);
        }

        return $next($request);
    }
}
