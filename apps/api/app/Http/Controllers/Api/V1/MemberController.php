<?php

namespace App\Http\Controllers\Api\V1;

use App\Exceptions\ApiException;
use App\Http\Controllers\Controller;
use App\Http\Resources\MemberResource;
use App\Models\Membership;
use App\Models\Organization;
use App\Models\User;
use App\Notifications\AppNotification;
use App\Services\Audit\AuditLogger;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

/**
 * Member management (ORG-3). Exactly one owner always exists.
 */
class MemberController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $organization = $this->organization($request);
        Gate::authorize('viewMembers', $organization);

        $query = $organization->memberships()->with('user:id,name,email');

        if ($search = trim((string) $request->query('search', ''))) {
            $query->whereHas('user', function ($q) use ($search) {
                $q->where('name', 'ilike', '%'.$search.'%')->orWhere('email', 'ilike', '%'.$search.'%');
            });
        }

        return ApiResponse::paginated(
            $query->orderBy('created_at')->orderBy('id')->cursorPaginate(ApiResponse::perPage()),
            MemberResource::class,
        );
    }

    public function update(Request $request, string $member, AuditLogger $audit): JsonResponse
    {
        $organization = $this->organization($request);
        $membership = $this->membership($organization, $member);
        Gate::authorize('update', $membership);

        $validated = $request->validate([
            'role' => ['required', Rule::in([Membership::ROLE_ADMIN, Membership::ROLE_MEMBER])],
        ]);

        $previous = $membership->role;
        $membership->update(['role' => $validated['role']]);

        $audit->record('member.role_changed', $membership, $organization->id, [
            'user_id' => $membership->user_id,
            'from' => $previous,
            'to' => $validated['role'],
        ]);

        return ApiResponse::data(new MemberResource($membership->load('user')));
    }

    public function destroy(Request $request, string $member, AuditLogger $audit): JsonResponse
    {
        $organization = $this->organization($request);
        $membership = $this->membership($organization, $member);

        if ($membership->role === Membership::ROLE_OWNER) {
            throw ApiException::make(
                'owner_cannot_leave',
                'The owner cannot be removed. Transfer ownership first.',
                422,
            );
        }

        Gate::authorize('delete', $membership);

        $membership->delete();
        $audit->record('member.removed', null, $organization->id, [
            'user_id' => $membership->user_id,
            'role' => $membership->role,
            'self' => $membership->user_id === $request->user()->id,
        ]);

        return ApiResponse::data(['removed' => true]);
    }

    /**
     * Leave an organization. The owner must transfer ownership first.
     */
    public function leave(Request $request, AuditLogger $audit): JsonResponse
    {
        $organization = $this->organization($request);
        $membership = $organization->memberships()->where('user_id', $request->user()->id)->firstOrFail();

        if ($membership->role === Membership::ROLE_OWNER) {
            throw ApiException::make('owner_cannot_leave', 'Transfer ownership before leaving the organization.', 422);
        }

        $membership->delete();
        $audit->record('member.left', null, $organization->id, ['user_id' => $request->user()->id]);

        return ApiResponse::data(['left' => true]);
    }

    /**
     * Transfer ownership to another member. Owner only (ORG-3).
     */
    public function transferOwnership(Request $request, string $member, AuditLogger $audit): JsonResponse
    {
        $organization = $this->organization($request);
        Gate::authorize('transferOwnership', $organization);

        $target = $this->membership($organization, $member);

        if ($target->user_id === $request->user()->id) {
            throw ApiException::make('invalid_transfer', 'You already own this organization.', 422);
        }

        DB::transaction(function () use ($organization, $target, $request, $audit) {
            $locked = Organization::query()->lockForUpdate()->findOrFail($organization->id);

            Membership::query()
                ->where('organization_id', $locked->id)
                ->where('role', Membership::ROLE_OWNER)
                ->update(['role' => Membership::ROLE_ADMIN]);

            $target->update(['role' => Membership::ROLE_OWNER]);
            $locked->update([
                'owner_id' => $target->user_id,
                'billing_email' => $target->user?->email,
            ]);

            $audit->record('organization.ownership_transferred', $locked, $locked->id, [
                'from' => $request->user()->id,
                'to' => $target->user_id,
            ]);
        });

        /** @var User|null $newOwner */
        $newOwner = $target->user;
        $newOwner?->notify(new AppNotification(
            category: 'invitations',
            title: 'You are now the owner of '.$organization->name,
            message: $request->user()->name.' transferred ownership of '.$organization->name.' to you.',
            url: rtrim((string) config('app.frontend_url'), '/').'/'.$organization->slug.'/settings/general',
            organizationId: $organization->id,
        ));

        return ApiResponse::data(new MemberResource($target->refresh()->load('user')));
    }

    private function organization(Request $request): Organization
    {
        return $request->attributes->get('organization');
    }

    private function membership(Organization $organization, string $id): Membership
    {
        $membership = $organization->memberships()
            ->where(fn ($query) => $query->where('id', $id)->orWhere('user_id', $id))
            ->first();

        if ($membership === null) {
            throw ApiException::notFound();
        }

        return $membership;
    }
}
