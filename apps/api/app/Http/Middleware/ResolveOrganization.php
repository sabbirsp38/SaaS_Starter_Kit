<?php

namespace App\Http\Middleware;

use App\Models\ApiKey;
use App\Models\Organization;
use App\Support\ApiResponse;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Resolves the organization from the route and enforces tenant isolation (ORG-4).
 * Users who are not members receive 404 so the existence of other tenants is hidden.
 */
class ResolveOrganization
{
    public function handle(Request $request, Closure $next): Response
    {
        $identifier = (string) $request->route('org');
        $request->route()->forgetParameter('org');

        $organization = Organization::query()
            ->where(function ($query) use ($identifier) {
                $query->where('slug', $identifier);
                if (preg_match('/^[0-9A-HJKMNP-TV-Z]{26}$/i', $identifier)) {
                    $query->orWhere('id', strtoupper($identifier));
                }
            })
            ->first();

        if ($organization === null) {
            return ApiResponse::error('not_found', 'The requested resource was not found.', 404);
        }

        /** @var ApiKey|null $apiKey */
        $apiKey = $request->attributes->get('api_key');

        if ($apiKey !== null) {
            if ($apiKey->organization_id !== $organization->id) {
                return ApiResponse::error('not_found', 'The requested resource was not found.', 404);
            }
            $request->attributes->set('organization_role', 'api_key');
        } else {
            $user = $request->user();
            $role = $user ? $organization->roleFor($user) : null;

            if ($role === null) {
                return ApiResponse::error('not_found', 'The requested resource was not found.', 404);
            }

            $request->attributes->set('organization_role', $role);
        }

        if ($organization->isSuspended() && ! $request->isMethod('GET')) {
            return ApiResponse::error('organization_suspended', 'This organization has been suspended.', 403);
        }

        $request->attributes->set('organization', $organization);
        $request->route()->setParameter('organization', $organization);

        return $next($request);
    }
}
