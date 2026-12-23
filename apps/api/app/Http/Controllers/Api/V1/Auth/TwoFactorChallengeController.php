<?php

namespace App\Http\Controllers\Api\V1\Auth;

use App\Actions\Auth\SessionManager;
use App\Http\Controllers\Controller;
use App\Http\Resources\UserResource;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Services\Auth\RecoveryCodes;
use App\Services\Auth\Totp;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;

class TwoFactorChallengeController extends Controller
{
    /**
     * Complete login with a TOTP code or a recovery code (AUTH-4).
     */
    public function __invoke(
        Request $request,
        SessionManager $sessions,
        Totp $totp,
        RecoveryCodes $recoveryCodes,
        AuditLogger $audit,
    ): JsonResponse {
        $request->validate([
            'code' => ['required_without:recovery_code', 'nullable', 'string'],
            'recovery_code' => ['required_without:code', 'nullable', 'string'],
        ]);

        $userId = $request->session()->get('two_factor_user_id');
        $user = is_string($userId) ? User::query()->find($userId) : null;

        if ($user === null || ! $user->hasTwoFactorEnabled()) {
            return ApiResponse::error('two_factor_session_expired', 'Start the login process again.', 422);
        }

        $key = 'two-factor:'.$user->id.'|'.$request->ip();
        if (RateLimiter::tooManyAttempts($key, 5)) {
            return ApiResponse::error('too_many_attempts', 'Too many attempts. Please try again later.', 429);
        }

        $valid = false;
        $method = 'totp';

        if ($request->filled('code')) {
            $valid = $totp->verify((string) $user->two_factor_secret, $request->string('code')->toString());
        } elseif ($request->filled('recovery_code')) {
            $method = 'recovery_code';
            $valid = $recoveryCodes->consume($user, $request->string('recovery_code')->toString());
        }

        if (! $valid) {
            RateLimiter::hit($key, 60);

            throw ValidationException::withMessages([
                $request->filled('code') ? 'code' : 'recovery_code' => ['The provided code is invalid.'],
            ]);
        }

        if ($user->isSuspended()) {
            return ApiResponse::error('account_suspended', 'This account has been suspended.', 403);
        }

        RateLimiter::clear($key);
        $remember = (bool) $request->session()->get('two_factor_remember', false);
        $sessions->login($request, $user, $remember);
        $audit->record('auth.login', $user, null, ['method' => $method], $user);

        return ApiResponse::data([
            'two_factor_required' => false,
            'user' => (new UserResource($user))->resolve($request),
        ]);
    }
}
