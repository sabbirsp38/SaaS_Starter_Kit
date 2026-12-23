<?php

namespace App\Http\Controllers\Api\V1;

use App\Actions\Organizations\CreateOrganization;
use App\Http\Controllers\Controller;
use App\Http\Resources\OrganizationResource;
use App\Http\Resources\ProjectResource;
use App\Models\AuditLog;
use App\Models\Organization;
use App\Services\Audit\AuditLogger;
use App\Services\Billing\PlanLimits;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class OrganizationController extends Controller
{
    /**
     * List organizations the current user belongs to (ORG-1).
     */
    public function index(Request $request): JsonResponse
    {
        $organizations = $request->user()->organizations()
            ->withCount('memberships')
            ->orderBy('organizations.name')
            ->get();

        return ApiResponse::data(OrganizationResource::collection($organizations));
    }

    /**
     * Create an organization. The creator becomes Owner (ORG-1).
     */
    public function store(Request $request, CreateOrganization $createOrganization): JsonResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'slug' => ['nullable', 'string', 'min:2', 'max:60', 'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/', Rule::unique('organizations', 'slug'), Rule::notIn($createOrganization->reserved())],
        ]);

        $organization = $createOrganization->handle($request->user(), $validated['name'], $validated['slug'] ?? null);
        $organization->setAttribute('current_role', 'owner');

        return ApiResponse::data(new OrganizationResource($organization), [], 201);
    }

    public function show(Request $request): JsonResponse
    {
        $organization = $this->organization($request);
        Gate::authorize('view', $organization);

        $organization->loadCount(['memberships', 'projects']);
        $organization->setAttribute('current_role', $request->attributes->get('organization_role'));

        return ApiResponse::data(new OrganizationResource($organization), [
            'projects_count' => $organization->projects_count,
        ]);
    }

    /**
     * Rename an organization or change its slug (ORG-1).
     */
    public function update(Request $request, CreateOrganization $createOrganization, AuditLogger $audit): JsonResponse
    {
        $organization = $this->organization($request);
        Gate::authorize('update', $organization);

        $validated = $request->validate([
            'name' => ['sometimes', 'required', 'string', 'max:255'],
            'slug' => ['sometimes', 'required', 'string', 'min:2', 'max:60', 'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/', Rule::unique('organizations', 'slug')->ignore($organization->id), Rule::notIn($createOrganization->reserved())],
        ]);

        $before = $organization->only(['name', 'slug']);
        $organization->fill($validated)->save();
        $audit->record('organization.updated', $organization, $organization->id, ['before' => $before, 'after' => $organization->only(['name', 'slug'])]);

        $organization->setAttribute('current_role', $request->attributes->get('organization_role'));

        return ApiResponse::data(new OrganizationResource($organization));
    }

    /**
     * Delete an organization. Owner only.
     */
    public function destroy(Request $request, AuditLogger $audit): JsonResponse
    {
        $organization = $this->organization($request);
        Gate::authorize('delete', $organization);

        $request->validate([
            'confirmation' => ['required', 'string', Rule::in([$organization->slug])],
        ], ['confirmation.in' => 'Type the organization slug to confirm deletion.']);

        DB::transaction(function () use ($organization, $audit) {
            $audit->record('organization.deleted', $organization, null, ['name' => $organization->name, 'slug' => $organization->slug]);
            $organization->delete();
        });

        return ApiResponse::data(['deleted' => true]);
    }

    /**
     * Record switching the active organization (ORG-1).
     */
    public function switch(Request $request): JsonResponse
    {
        $organization = $this->organization($request);
        $request->session()->put('current_organization_id', $organization->id);
        $organization->setAttribute('current_role', $request->attributes->get('organization_role'));

        return ApiResponse::data(new OrganizationResource($organization));
    }

    /**
     * Dashboard summary for an organization (APP-1).
     */
    public function dashboard(Request $request, PlanLimits $limits): JsonResponse
    {
        $organization = $this->organization($request);
        Gate::authorize('view', $organization);

        $plan = $limits->planFor($organization);

        $recentProjects = $organization->projects()
            ->with('creator:id,name')
            ->latest()
            ->limit(5)
            ->get();

        return ApiResponse::data([
            'organization' => [
                'id' => $organization->id,
                'name' => $organization->name,
                'slug' => $organization->slug,
                'role' => $request->attributes->get('organization_role'),
            ],
            'stats' => [
                'members' => $organization->memberships()->count(),
                'projects' => $organization->projects()->count(),
                'active_projects' => $organization->projects()->where('status', 'active')->count(),
                'pending_invitations' => $organization->invitations()->whereNull('accepted_at')->whereNull('revoked_at')->where('expires_at', '>', now())->count(),
            ],
            'plan' => [
                'key' => $plan->key,
                'name' => $plan->name,
                'limits' => $plan->limits,
                'seats_used' => $limits->seatsUsed($organization),
            ],
            'recent_projects' => ProjectResource::collection($recentProjects)->resolve($request),
            'recent_activity' => AuditLog::query()
                ->where('organization_id', $organization->id)
                ->with('actor:id,name')
                ->latest()
                ->limit(8)
                ->get()
                ->map(fn ($log) => [
                    'id' => $log->id,
                    'action' => $log->action,
                    'actor' => $log->actor?->name,
                    'created_at' => $log->created_at?->toIso8601String(),
                ]),
        ]);
    }

    private function organization(Request $request): Organization
    {
        /** @var Organization $organization */
        $organization = $request->attributes->get('organization');

        return $organization;
    }
}
