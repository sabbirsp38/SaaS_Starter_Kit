<?php

namespace App\Http\Controllers\Api\V1;

use App\Exceptions\ApiException;
use App\Http\Controllers\Controller;
use App\Http\Resources\ApiKeyResource;
use App\Models\ApiKey;
use App\Models\Organization;
use App\Services\Audit\AuditLogger;
use App\Services\Billing\PlanLimits;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/**
 * Organization API keys: shown once, stored hashed, scoped and revocable (APP-2).
 */
class ApiKeyController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $organization = $this->organization($request);
        Gate::authorize('viewAny', [ApiKey::class, $organization]);

        $keys = $organization->apiKeys()
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->cursorPaginate(ApiResponse::perPage());

        return ApiResponse::paginated($keys, ApiKeyResource::class);
    }

    public function store(Request $request, PlanLimits $limits, AuditLogger $audit): JsonResponse
    {
        $organization = $this->organization($request);
        Gate::authorize('create', [ApiKey::class, $organization]);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'scopes' => ['required', 'array', 'min:1'],
            'scopes.*' => ['string', Rule::in(ApiKey::SCOPES)],
        ]);

        $limits->ensureWithinLimit(
            $organization,
            'api_keys',
            $organization->apiKeys()->whereNull('revoked_at')->count(),
        );

        $plain = 'sk_'.Str::random(48);

        $key = $organization->apiKeys()->create([
            'created_by' => $request->user()->id,
            'name' => $validated['name'],
            'prefix' => substr($plain, 0, 11),
            'key_hash' => hash('sha256', $plain),
            'scopes' => array_values(array_unique($validated['scopes'])),
        ]);

        $audit->record('api_key.created', $key, $organization->id, ['name' => $key->name, 'scopes' => $key->scopes]);

        return ApiResponse::data(array_merge(
            (new ApiKeyResource($key))->resolve($request),
            ['key' => $plain],
        ), ['notice' => 'Copy this key now. It will not be shown again.'], 201);
    }

    public function destroy(Request $request, string $apiKey, AuditLogger $audit): JsonResponse
    {
        $organization = $this->organization($request);

        $key = $organization->apiKeys()->where('id', $apiKey)->first();
        if ($key === null) {
            throw ApiException::notFound();
        }

        Gate::authorize('delete', $key);

        if ($key->revoked_at === null) {
            $key->forceFill(['revoked_at' => now()])->save();
            $audit->record('api_key.revoked', $key, $organization->id, ['name' => $key->name]);
        }

        return ApiResponse::data(new ApiKeyResource($key));
    }

    private function organization(Request $request): Organization
    {
        return $request->attributes->get('organization');
    }
}
