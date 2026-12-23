<?php

namespace App\Http\Controllers\Api\V1;

use App\Exceptions\ApiException;
use App\Http\Controllers\Controller;
use App\Http\Resources\InvitationResource;
use App\Models\Invitation;
use App\Models\Membership;
use App\Models\Organization;
use App\Models\User;
use App\Notifications\AppNotification;
use App\Notifications\InvitationNotification;
use App\Services\Audit\AuditLogger;
use App\Services\Billing\PlanLimits;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/**
 * Invitations by email (ORG-2). Tokens expire in 7 days.
 */
class InvitationController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $organization = $this->organization($request);
        Gate::authorize('manageInvitations', $organization);

        $invitations = $organization->invitations()
            ->with('inviter:id,name')
            ->whereNull('accepted_at')
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->cursorPaginate(ApiResponse::perPage());

        return ApiResponse::paginated($invitations, InvitationResource::class);
    }

    public function store(Request $request, PlanLimits $limits, AuditLogger $audit): JsonResponse
    {
        $organization = $this->organization($request);
        Gate::authorize('manageInvitations', $organization);

        $validated = $request->validate([
            'email' => ['required', 'email', 'max:255'],
            'role' => ['required', Rule::in([Membership::ROLE_ADMIN, Membership::ROLE_MEMBER])],
        ]);

        $email = strtolower(trim($validated['email']));

        if ($organization->members()->where('users.email', $email)->exists()) {
            throw ApiException::make('already_member', 'This person is already a member of the organization.', 422, [
                'email' => ['This person is already a member of the organization.'],
            ]);
        }

        $existing = $organization->invitations()
            ->where('email', $email)
            ->whereNull('accepted_at')
            ->whereNull('revoked_at')
            ->where('expires_at', '>', now())
            ->exists();

        if ($existing) {
            throw ApiException::make('invitation_exists', 'An invitation is already pending for this email. Resend it instead.', 422, [
                'email' => ['An invitation is already pending for this email.'],
            ]);
        }

        $limits->ensureWithinLimit($organization, 'seats', $limits->seatsUsed($organization));

        [$invitation, $token] = $this->createInvitation($organization, $email, $validated['role'], $request->user());
        $this->sendInvitation($invitation, $token, $request->user());

        $audit->record('invitation.created', $invitation, $organization->id, ['email' => $email, 'role' => $validated['role']]);

        return ApiResponse::data(new InvitationResource($invitation->load('inviter')), [], 201);
    }

    public function resend(Request $request, string $invitation, PlanLimits $limits, AuditLogger $audit): JsonResponse
    {
        $organization = $this->organization($request);
        Gate::authorize('manageInvitations', $organization);

        $record = $this->invitation($organization, $invitation);

        if ($record->accepted_at !== null) {
            throw ApiException::make('invitation_accepted', 'This invitation has already been accepted.', 422);
        }

        $wasPending = $record->isPending();
        if (! $wasPending) {
            $limits->ensureWithinLimit($organization, 'seats', $limits->seatsUsed($organization));
        }

        $token = Str::random(64);
        $record->forceFill([
            'token_hash' => hash('sha256', $token),
            'expires_at' => now()->addDays(7),
            'revoked_at' => null,
        ])->save();

        $this->sendInvitation($record, $token, $request->user());
        $audit->record('invitation.resent', $record, $organization->id, ['email' => $record->email]);

        return ApiResponse::data(new InvitationResource($record->load('inviter')));
    }

    public function destroy(Request $request, string $invitation, AuditLogger $audit): JsonResponse
    {
        $organization = $this->organization($request);
        Gate::authorize('manageInvitations', $organization);

        $record = $this->invitation($organization, $invitation);
        $record->forceFill(['revoked_at' => now()])->save();
        $audit->record('invitation.revoked', $record, $organization->id, ['email' => $record->email]);

        return ApiResponse::data(['revoked' => true]);
    }

    /**
     * Public details for an invitation link.
     */
    public function show(string $token): JsonResponse
    {
        $invitation = Invitation::query()->with('organization:id,name,slug')->where('token_hash', hash('sha256', $token))->first();

        if ($invitation === null) {
            throw ApiException::notFound('This invitation link is invalid.');
        }

        return ApiResponse::data(new InvitationResource($invitation));
    }

    /**
     * Accept an invitation. The signed-in user's email must match the invitation.
     */
    public function accept(Request $request, string $token, PlanLimits $limits, AuditLogger $audit): JsonResponse
    {
        $user = $request->user();

        $organization = DB::transaction(function () use ($token, $user, $audit) {
            $invitation = Invitation::query()->where('token_hash', hash('sha256', $token))->lockForUpdate()->first();

            if ($invitation === null) {
                throw ApiException::notFound('This invitation link is invalid.');
            }

            if (! $invitation->isPending()) {
                throw ApiException::make('invitation_'.$invitation->status(), 'This invitation is '.$invitation->status().'.', 422);
            }

            if (strtolower($user->email) !== strtolower($invitation->email)) {
                throw ApiException::make('invitation_email_mismatch', 'This invitation was sent to a different email address. Sign in with '.$invitation->email.'.', 403);
            }

            $organization = Organization::query()->lockForUpdate()->findOrFail($invitation->organization_id);

            if ($organization->isSuspended()) {
                throw ApiException::make('organization_suspended', 'This organization has been suspended.', 403);
            }

            if (! $organization->memberships()->where('user_id', $user->id)->exists()) {
                $organization->memberships()->create([
                    'user_id' => $user->id,
                    'role' => $invitation->role,
                ]);
            }

            $invitation->forceFill(['accepted_at' => now()])->save();
            $audit->record('invitation.accepted', $invitation, $organization->id, ['email' => $user->email, 'role' => $invitation->role], $user);

            return $organization;
        });

        $organization->invitations()->where('token_hash', hash('sha256', $token))->first()?->inviter?->notify(new AppNotification(
            category: 'invitations',
            title: $user->name.' joined '.$organization->name,
            message: $user->email.' accepted your invitation.',
            url: rtrim((string) config('app.frontend_url'), '/').'/'.$organization->slug.'/settings/members',
            organizationId: $organization->id,
        ));

        return ApiResponse::data([
            'organization' => [
                'id' => $organization->id,
                'name' => $organization->name,
                'slug' => $organization->slug,
            ],
        ]);
    }

    /**
     * @return array{0: Invitation, 1: string}
     */
    private function createInvitation(Organization $organization, string $email, string $role, User $inviter): array
    {
        $token = Str::random(64);

        $invitation = $organization->invitations()->create([
            'email' => $email,
            'role' => $role,
            'token_hash' => hash('sha256', $token),
            'invited_by' => $inviter->id,
            'expires_at' => now()->addDays(7),
        ]);

        return [$invitation, $token];
    }

    private function sendInvitation(Invitation $invitation, string $token, User $inviter): void
    {
        $organization = $invitation->organization;
        $notification = new InvitationNotification($organization->name, $inviter->name, $invitation->role, $token);

        $recipient = User::query()->where('email', $invitation->email)->first();

        if ($recipient !== null) {
            if ($recipient->wantsNotification('invitations', 'mail')) {
                $recipient->notify($notification);
            }
            if ($recipient->wantsNotification('invitations', 'database')) {
                $recipient->notify(new AppNotification(
                    category: 'invitations',
                    title: 'Invitation to '.$organization->name,
                    message: $inviter->name.' invited you to join '.$organization->name.' as '.$invitation->role.'.',
                    url: rtrim((string) config('app.frontend_url'), '/').'/invite/'.$token,
                    organizationId: $organization->id,
                    email: false,
                ));
            }

            return;
        }

        Notification::route('mail', $invitation->email)->notify($notification);
    }

    private function organization(Request $request): Organization
    {
        return $request->attributes->get('organization');
    }

    private function invitation(Organization $organization, string $id): Invitation
    {
        $invitation = $organization->invitations()->where('id', $id)->first();

        if ($invitation === null) {
            throw ApiException::notFound();
        }

        return $invitation;
    }
}
