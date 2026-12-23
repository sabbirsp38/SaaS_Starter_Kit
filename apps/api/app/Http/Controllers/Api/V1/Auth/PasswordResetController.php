<?php

namespace App\Http\Controllers\Api\V1\Auth;

use App\Actions\Auth\SessionManager;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Notifications\AppNotification;
use App\Notifications\ResetPasswordNotification;
use App\Services\Audit\AuditLogger;
use App\Services\Auth\LinkSigner;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password as PasswordRule;
use Illuminate\Validation\ValidationException;

class PasswordResetController extends Controller
{
    /**
     * Send a password reset link. The response is the same whether or not the email exists (AUTH-2).
     */
    public function forgot(Request $request): JsonResponse
    {
        $request->validate(['email' => ['required', 'email']]);
        $email = strtolower(trim($request->string('email')->toString()));

        $user = User::query()->where('email', $email)->first();

        if ($user !== null && ! $user->isSuspended()) {
            $token = Password::broker()->createToken($user);
            $user->notify(new ResetPasswordNotification($token));
        }

        return ApiResponse::data([
            'message' => 'If an account exists for that email, a password reset link has been sent.',
        ]);
    }

    /**
     * Reset the password using a signed, expiring, single-use token and revoke other sessions (AUTH-2).
     */
    public function reset(Request $request, LinkSigner $signer, SessionManager $sessions, AuditLogger $audit): JsonResponse
    {
        $validated = $request->validate([
            'email' => ['required', 'email'],
            'token' => ['required', 'string'],
            'expires' => ['required'],
            'signature' => ['required', 'string'],
            'password' => ['required', 'confirmed', PasswordRule::min(10)],
        ]);

        $email = strtolower(trim($validated['email']));

        if (! $signer->valid('password_reset', $email.'|'.$validated['token'], $validated['expires'], $validated['signature'])) {
            throw ValidationException::withMessages([
                'token' => ['This password reset link is invalid or has expired.'],
            ]);
        }

        $status = Password::broker()->reset(
            [
                'email' => $email,
                'token' => $validated['token'],
                'password' => $validated['password'],
                'password_confirmation' => $request->input('password_confirmation'),
            ],
            function (User $user, string $password) use ($sessions, $audit, $request) {
                $user->forceFill([
                    'password' => Hash::make($password),
                    'remember_token' => Str::random(60),
                ])->save();

                $current = $request->hasSession() && $request->user()?->id === $user->id
                    ? $request->session()->getId()
                    : null;

                $sessions->revokeAll($user, $current);
                $audit->record('auth.password_reset', $user, null, [], $user);

                $user->notify(new AppNotification(
                    category: 'security',
                    title: 'Your password was changed',
                    message: 'Your password was reset and your other sessions were signed out. If this was not you, contact support.',
                    email: true,
                ));
            },
        );

        if ($status !== Password::PASSWORD_RESET) {
            throw ValidationException::withMessages([
                'token' => ['This password reset link is invalid or has expired.'],
            ]);
        }

        return ApiResponse::data(['message' => 'Your password has been reset. You can now sign in.']);
    }
}
