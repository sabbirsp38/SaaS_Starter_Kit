<?php

namespace App\Http\Middleware;

use App\Support\ApiResponse;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Rejects suspended users and sessions that were revoked (AUTH-5).
 */
class EnsureAccountIsActive
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        // Revoking a session deletes its row from the sessions table. The next request
        // made with that session cookie then has no authenticated user and receives 401.

        if ($user !== null && $user->isSuspended()) {
            if ($request->hasSession()) {
                Auth::guard('web')->logout();
                $request->session()->invalidate();
            }

            return ApiResponse::error('account_suspended', 'This account has been suspended.', 403);
        }

        return $next($request);
    }
}
