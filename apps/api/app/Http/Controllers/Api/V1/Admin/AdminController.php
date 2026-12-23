<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Exceptions\ApiException;
use App\Http\Controllers\Controller;
use App\Http\Resources\AuditLogResource;
use App\Http\Resources\OrganizationResource;
use App\Http\Resources\PlanResource;
use App\Http\Resources\UserResource;
use App\Models\AuditLog;
use App\Models\Organization;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\User;
use App\Models\WebhookEvent;
use App\Services\Audit\AuditLogger;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * Platform admin panel (ADM-1, ADM-2). Every action writes an audit record.
 */
class AdminController extends Controller
{
    public function overview(Request $request, AuditLogger $audit): JsonResponse
    {
        $audit->record('admin.overview_viewed');

        return ApiResponse::data([
            'users' => User::query()->count(),
            'suspended_users' => User::query()->whereNotNull('suspended_at')->count(),
            'organizations' => Organization::query()->count(),
            'suspended_organizations' => Organization::query()->whereNotNull('suspended_at')->count(),
            'paid_organizations' => Organization::query()->where('plan_key', '!=', 'free')->count(),
            'plans' => Organization::query()->select('plan_key', DB::raw('count(*) as total'))->groupBy('plan_key')->pluck('total', 'plan_key'),
            'failed_webhooks' => WebhookEvent::query()->where('status', 'failed')->count(),
            'recent_audit_logs' => AuditLogResource::collection(
                AuditLog::query()->with(['actor:id,name,email', 'organization:id,name'])->latest()->limit(10)->get(),
            )->resolve($request),
        ]);
    }

    public function users(Request $request, AuditLogger $audit): JsonResponse
    {
        $request->validate([
            'search' => ['nullable', 'string', 'max:120'],
            'status' => ['nullable', Rule::in(['active', 'suspended'])],
        ]);

        $query = User::query()->withCount('memberships');

        if ($search = trim((string) $request->query('search', ''))) {
            $query->where(fn ($q) => $q->where('name', 'ilike', '%'.$search.'%')->orWhere('email', 'ilike', '%'.$search.'%'));
        }

        if ($request->query('status') === 'suspended') {
            $query->whereNotNull('suspended_at');
        } elseif ($request->query('status') === 'active') {
            $query->whereNull('suspended_at');
        }

        $audit->record('admin.users_viewed', null, null, ['search' => $search ?: null]);

        $paginator = $query->orderByDesc('created_at')->orderByDesc('id')->cursorPaginate(ApiResponse::perPage());

        return response()->json([
            'data' => collect($paginator->items())->map(fn (User $user) => array_merge(
                (new UserResource($user))->resolve($request),
                ['organizations_count' => $user->memberships_count],
            )),
            'meta' => [
                'per_page' => $paginator->perPage(),
                'next_cursor' => $paginator->nextCursor()?->encode(),
                'prev_cursor' => $paginator->previousCursor()?->encode(),
                'has_more' => $paginator->hasMorePages(),
            ],
        ]);
    }

    public function suspendUser(Request $request, string $user, AuditLogger $audit): JsonResponse
    {
        $target = User::query()->find($user) ?? throw ApiException::notFound();

        if ($target->id === $request->user()->id) {
            throw ApiException::make('cannot_suspend_self', 'You cannot suspend your own account.', 422);
        }

        $validated = $request->validate(['reason' => ['nullable', 'string', 'max:500']]);

        $target->forceFill(['suspended_at' => now(), 'remember_token' => null])->save();
        DB::table('sessions')->where('user_id', $target->id)->delete();

        $audit->record('admin.user_suspended', $target, null, ['email' => $target->email, 'reason' => $validated['reason'] ?? null]);

        return ApiResponse::data(new UserResource($target));
    }

    public function unsuspendUser(string $user, AuditLogger $audit): JsonResponse
    {
        $target = User::query()->find($user) ?? throw ApiException::notFound();
        $target->forceFill(['suspended_at' => null])->save();
        $audit->record('admin.user_unsuspended', $target, null, ['email' => $target->email]);

        return ApiResponse::data(new UserResource($target));
    }

    public function organizations(Request $request, AuditLogger $audit): JsonResponse
    {
        $request->validate([
            'search' => ['nullable', 'string', 'max:120'],
            'plan' => ['nullable', 'string', 'max:50'],
        ]);

        $query = Organization::query()->with('owner:id,name,email')->withCount('memberships');

        if ($search = trim((string) $request->query('search', ''))) {
            $query->where(fn ($q) => $q->where('name', 'ilike', '%'.$search.'%')->orWhere('slug', 'ilike', '%'.$search.'%'));
        }

        if ($plan = $request->query('plan')) {
            $query->where('plan_key', $plan);
        }

        $audit->record('admin.organizations_viewed', null, null, ['search' => $search ?: null]);

        $paginator = $query->orderByDesc('created_at')->orderByDesc('id')->cursorPaginate(ApiResponse::perPage());

        return response()->json([
            'data' => collect($paginator->items())->map(fn (Organization $organization) => array_merge(
                (new OrganizationResource($organization))->resolve($request),
                [
                    'owner' => $organization->owner ? ['id' => $organization->owner->id, 'name' => $organization->owner->name, 'email' => $organization->owner->email] : null,
                    'subscription' => [
                        'plan_key' => $organization->plan_key,
                        'interval' => $organization->billing_interval,
                        'status' => $organization->subscription_status,
                        'ends_at' => $organization->subscription_ends_at?->toIso8601String(),
                        'stripe_customer' => $organization->stripe_id,
                    ],
                ],
            )),
            'meta' => [
                'per_page' => $paginator->perPage(),
                'next_cursor' => $paginator->nextCursor()?->encode(),
                'prev_cursor' => $paginator->previousCursor()?->encode(),
                'has_more' => $paginator->hasMorePages(),
            ],
        ]);
    }

    public function organization(Request $request, string $organization, AuditLogger $audit): JsonResponse
    {
        $model = Organization::query()->with(['owner:id,name,email', 'memberships.user:id,name,email'])->find($organization)
            ?? throw ApiException::notFound();

        $audit->record('admin.organization_viewed', $model, $model->id);

        return ApiResponse::data([
            'organization' => (new OrganizationResource($model))->resolve($request),
            'owner' => $model->owner ? (new UserResource($model->owner))->resolve($request) : null,
            'members' => $model->memberships->map(fn ($membership) => [
                'id' => $membership->id,
                'name' => $membership->user?->name,
                'email' => $membership->user?->email,
                'role' => $membership->role,
            ]),
            'subscriptions' => Subscription::query()->where('organization_id', $model->id)->get()->map(fn ($subscription) => [
                'id' => $subscription->id,
                'stripe_id' => $subscription->stripe_id,
                'status' => $subscription->stripe_status,
                'price' => $subscription->stripe_price,
                'ends_at' => $subscription->ends_at?->toIso8601String(),
            ]),
            'subscription' => [
                'plan_key' => $model->plan_key,
                'interval' => $model->billing_interval,
                'status' => $model->subscription_status,
                'pending_plan_key' => $model->pending_plan_key,
            ],
        ]);
    }

    public function suspendOrganization(Request $request, string $organization, AuditLogger $audit): JsonResponse
    {
        $model = Organization::query()->find($organization) ?? throw ApiException::notFound();
        $validated = $request->validate(['reason' => ['nullable', 'string', 'max:500']]);

        $model->forceFill(['suspended_at' => now()])->save();
        $audit->record('admin.organization_suspended', $model, $model->id, ['reason' => $validated['reason'] ?? null]);

        return ApiResponse::data(new OrganizationResource($model));
    }

    public function unsuspendOrganization(string $organization, AuditLogger $audit): JsonResponse
    {
        $model = Organization::query()->find($organization) ?? throw ApiException::notFound();
        $model->forceFill(['suspended_at' => null])->save();
        $audit->record('admin.organization_unsuspended', $model, $model->id);

        return ApiResponse::data(new OrganizationResource($model));
    }

    public function plans(Request $request, AuditLogger $audit): JsonResponse
    {
        $audit->record('admin.plans_viewed');

        return ApiResponse::data(PlanResource::collection(Plan::query()->orderBy('sort_order')->get()));
    }

    public function updatePlan(Request $request, string $plan, AuditLogger $audit): JsonResponse
    {
        $model = Plan::query()->where('key', $plan)->first() ?? throw ApiException::notFound();

        $validated = $request->validate([
            'name' => ['sometimes', 'string', 'max:100'],
            'description' => ['sometimes', 'nullable', 'string', 'max:500'],
            'prices.monthly' => ['sometimes', 'integer', 'min:0'],
            'prices.yearly' => ['sometimes', 'integer', 'min:0'],
            'limits.seats' => ['sometimes', 'nullable', 'integer', 'min:1'],
            'limits.projects' => ['sometimes', 'nullable', 'integer', 'min:0'],
            'limits.api_keys' => ['sometimes', 'nullable', 'integer', 'min:0'],
            'features' => ['sometimes', 'array'],
            'features.*' => ['string', 'max:50'],
            'stripe_price_ids.monthly' => ['sometimes', 'nullable', 'string', 'max:255'],
            'stripe_price_ids.yearly' => ['sometimes', 'nullable', 'string', 'max:255'],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        $before = $model->only(['name', 'prices', 'limits', 'features', 'stripe_price_ids', 'is_active']);

        foreach (['prices', 'limits', 'stripe_price_ids'] as $json) {
            if (isset($validated[$json])) {
                $validated[$json] = array_merge($model->{$json} ?? [], $validated[$json]);
            }
        }

        $model->fill($validated)->save();
        $audit->record('admin.plan_updated', $model, null, ['before' => $before, 'after' => $model->only(array_keys($before))]);

        return ApiResponse::data(new PlanResource($model));
    }

    public function auditLogs(Request $request): JsonResponse
    {
        $request->validate([
            'action' => ['nullable', 'string', 'max:100'],
            'actor_id' => ['nullable', 'string'],
            'organization_id' => ['nullable', 'string'],
        ]);

        $query = AuditLog::query()->with(['actor:id,name,email', 'organization:id,name']);

        if ($action = $request->query('action')) {
            $query->where('action', 'like', $action.'%');
        }
        if ($actor = $request->query('actor_id')) {
            $query->where('actor_id', $actor);
        }
        if ($organization = $request->query('organization_id')) {
            $query->where('organization_id', $organization);
        }

        return ApiResponse::paginated(
            $query->orderByDesc('created_at')->orderByDesc('id')->cursorPaginate(ApiResponse::perPage()),
            AuditLogResource::class,
        );
    }

    public function webhooks(Request $request): JsonResponse
    {
        $events = WebhookEvent::query()->orderByDesc('created_at')->limit(50)->get()->map(fn ($event) => [
            'id' => $event->id,
            'provider' => $event->provider,
            'event_id' => $event->event_id,
            'type' => $event->type,
            'status' => $event->status,
            'attempts' => $event->attempts,
            'processed_at' => $event->processed_at?->toIso8601String(),
            'error' => $event->error,
            'created_at' => $event->created_at?->toIso8601String(),
        ]);

        return ApiResponse::data($events);
    }

    /**
     * Start impersonating a user (ADM-2).
     */
    public function impersonate(Request $request, string $user, AuditLogger $audit): JsonResponse
    {
        $target = User::query()->find($user) ?? throw ApiException::notFound();
        $admin = $request->user();

        if ($target->id === $admin->id) {
            throw ApiException::make('invalid_impersonation', 'You cannot impersonate yourself.', 422);
        }

        if ($target->is_super_admin) {
            throw ApiException::make('invalid_impersonation', 'Super admins cannot be impersonated.', 422);
        }

        if ($target->isSuspended()) {
            throw ApiException::make('invalid_impersonation', 'Suspended users cannot be impersonated.', 422);
        }

        $audit->record('admin.impersonation_started', $target, null, ['target_email' => $target->email], $admin);

        Auth::guard('web')->login($target);
        Auth::guard('sanctum')->setUser($target);
        $request->session()->regenerate();
        $request->session()->put('session_registered', true);
        $request->session()->put('impersonator_id', $admin->id);
        $request->session()->forget('password_hash_web');
        $request->session()->forget('password_hash_sanctum');
        if ($target->getAuthPassword()) {
            $request->session()->put('password_hash_web', hash_hmac('sha256', $target->getAuthPassword(), (string) config('app.key')));
        }

        $organization = $target->organizations()->orderBy('organizations.created_at')->first();

        return ApiResponse::data([
            'impersonating' => (new UserResource($target))->resolve($request),
            'redirect' => $organization ? '/'.$organization->slug.'/dashboard' : '/',
        ]);
    }

    /**
     * Stop impersonating and return to the super admin account.
     */
    public function stopImpersonating(Request $request, AuditLogger $audit): JsonResponse
    {
        $impersonatorId = $request->session()->get('impersonator_id');
        $admin = is_string($impersonatorId) ? User::query()->find($impersonatorId) : null;

        if ($admin === null || ! $admin->is_super_admin) {
            return ApiResponse::error('not_impersonating', 'You are not impersonating anyone.', 422);
        }

        $target = $request->user();
        $request->session()->forget('impersonator_id');

        Auth::guard('web')->login($admin);
        Auth::guard('sanctum')->setUser($admin);
        $request->session()->regenerate();
        $request->session()->put('session_registered', true);
        $request->session()->forget(['password_hash_web', 'password_hash_sanctum']);

        $audit->record('admin.impersonation_stopped', $target, null, ['target_email' => $target?->email], $admin);

        return ApiResponse::data(['stopped' => true, 'redirect' => '/admin/users']);
    }
}
