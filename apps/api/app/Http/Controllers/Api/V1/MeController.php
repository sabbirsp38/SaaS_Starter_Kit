<?php

namespace App\Http\Controllers\Api\V1;

use App\Actions\Auth\SessionManager;
use App\Http\Controllers\Controller;
use App\Http\Resources\OrganizationResource;
use App\Http\Resources\UserResource;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Support\ApiResponse;
use App\Support\Permissions;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;

class MeController extends Controller
{
    /**
     * Current user, memberships and permissions.
     */
    public function show(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $organizations = $user->organizations()
            ->withCount('memberships')
            ->orderBy('organizations.name')
            ->get();

        $impersonatorId = $request->session()->get('impersonator_id');
        $impersonator = is_string($impersonatorId) ? User::query()->find($impersonatorId) : null;

        return ApiResponse::data([
            'user' => (new UserResource($user))->resolve($request),
            'organizations' => OrganizationResource::collection($organizations)->resolve($request),
            'permissions' => $organizations->mapWithKeys(fn ($organization) => [
                $organization->slug => Permissions::forRole($organization->pivot->role),
            ]),
            'unread_notifications' => $user->unreadNotifications()->count(),
            'impersonation' => $impersonator ? [
                'active' => true,
                'impersonator' => [
                    'id' => $impersonator->id,
                    'name' => $impersonator->name,
                    'email' => $impersonator->email,
                ],
            ] : ['active' => false],
        ]);
    }

    public function update(Request $request, AuditLogger $audit): JsonResponse
    {
        $user = $request->user();

        $validated = $request->validate([
            'name' => ['sometimes', 'required', 'string', 'max:255'],
            'email' => ['sometimes', 'required', 'email', 'max:255', Rule::unique('users', 'email')->ignore($user->id)],
        ]);

        if (isset($validated['email'])) {
            $validated['email'] = strtolower($validated['email']);
        }

        $emailChanged = isset($validated['email']) && $validated['email'] !== $user->email;

        $user->fill($validated);
        if ($emailChanged) {
            $user->email_verified_at = null;
        }
        $user->save();

        if ($emailChanged) {
            $user->sendEmailVerificationNotification();
        }

        $audit->record('user.profile_updated', $user, null, ['fields' => array_keys($validated)]);

        return ApiResponse::data(new UserResource($user));
    }

    public function updatePassword(Request $request, SessionManager $sessions, AuditLogger $audit): JsonResponse
    {
        $user = $request->user();

        $rules = [
            'password' => ['required', 'confirmed', Password::min(10)],
        ];
        if ($user->password !== null) {
            $rules['current_password'] = ['required', 'string'];
        }

        $request->validate($rules);

        if ($user->password !== null && ! Hash::check($request->string('current_password')->toString(), $user->password)) {
            throw ValidationException::withMessages(['current_password' => ['The provided password is incorrect.']]);
        }

        $user->forceFill(['password' => $request->string('password')->toString()])->save();
        $sessions->revokeAll($user, $request->session()->getId());
        $audit->record('auth.password_changed', $user);

        return ApiResponse::data(['message' => 'Password updated. Other sessions were signed out.']);
    }
}
