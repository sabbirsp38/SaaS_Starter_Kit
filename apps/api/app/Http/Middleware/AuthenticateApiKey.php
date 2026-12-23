<?php

namespace App\Http\Middleware;

use App\Models\ApiKey;
use App\Support\ApiResponse;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Authenticates requests that present an organization API key (APP-2).
 * Session-authenticated requests pass through unchanged.
 */
class AuthenticateApiKey
{
    public function handle(Request $request, Closure $next): Response
    {
        $token = $request->bearerToken();

        // API keys only authenticate the project endpoints. Other organization routes
        // use the signed-in session, so an API key cannot manage keys, members or billing.
        $isProjectRoute = $request->is('api/v1/organizations/*/projects', 'api/v1/organizations/*/projects/*');

        if ($token === null || ! str_starts_with($token, 'sk_') || ! $isProjectRoute) {
            // Session authentication and tenant membership are checked by the following middleware.
            return $next($request);
        }

        $key = ApiKey::query()
            ->where('key_hash', hash('sha256', $token))
            ->whereNull('revoked_at')
            ->first();

        if ($key === null || $key->organization?->isSuspended()) {
            return ApiResponse::error('unauthenticated', 'The API key is invalid or has been revoked.', 401);
        }

        if ($key->last_used_at === null || $key->last_used_at->lt(now()->subMinute())) {
            $key->forceFill(['last_used_at' => now()])->save();
        }

        $request->attributes->set('api_key', $key);

        return $next($request);
    }
}
