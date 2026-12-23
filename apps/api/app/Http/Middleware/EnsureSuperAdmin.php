<?php

namespace App\Http\Middleware;

use App\Support\ApiResponse;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureSuperAdmin
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($request->hasSession() && $request->session()->has('impersonator_id')) {
            return ApiResponse::error('forbidden', 'Stop impersonating before using the admin panel.', 403);
        }

        if ($user === null || ! $user->is_super_admin) {
            return ApiResponse::error('not_found', 'The requested resource was not found.', 404);
        }

        return $next($request);
    }
}
