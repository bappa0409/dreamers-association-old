<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * API clients have no forced-password page. Until a password is changed,
 * only the routes that make that change possible stay open.
 */
class EnsurePasswordChanged
{
    /** @var array<int,string> */
    protected array $allowed = [
        'api/auth/change-password',
        'api/auth/logout',
        'api/auth/profile',
    ];

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (
            $user &&
            $user->must_change_password &&
            !in_array($request->path(), $this->allowed, true)
        ) {
            return response()->json([
                'success' => false,
                'message' => 'You must change your password before continuing.',
            ], 403);
        }

        return $next($request);
    }
}
