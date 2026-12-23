<?php

namespace App\Http\Controllers\Api\V1\Auth;

use App\Http\Controllers\Controller;
use App\Services\Audit\AuditLogger;
use App\Services\Auth\RecoveryCodes;
use App\Services\Auth\Totp;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

/**
 * TOTP two-factor authentication management (AUTH-4).
 */
class TwoFactorController extends Controller
{
    public function enable(Request $request, Totp $totp): JsonResponse
    {
        $user = $request->user();

        if ($user->hasTwoFactorEnabled()) {
            return ApiResponse::error('two_factor_enabled', 'Two-factor authentication is already enabled.', 422);
        }

        $secret = $totp->generateSecret();
        $user->forceFill([
            'two_factor_secret' => $secret,
            'two_factor_confirmed_at' => null,
            'two_factor_recovery_codes' => null,
        ])->save();

        return ApiResponse::data([
            'secret' => $secret,
            'otpauth_url' => $totp->otpauthUrl($secret, $user->email, (string) config('app.name')),
        ]);
    }

    public function confirm(Request $request, Totp $totp, RecoveryCodes $recoveryCodes, AuditLogger $audit): JsonResponse
    {
        $request->validate(['code' => ['required', 'string']]);
        $user = $request->user();

        if ($user->two_factor_secret === null) {
            return ApiResponse::error('two_factor_not_started', 'Start two-factor setup first.', 422);
        }

        if (! $totp->verify((string) $user->two_factor_secret, $request->string('code')->toString())) {
            throw ValidationException::withMessages(['code' => ['The provided code is invalid.']]);
        }

        $user->forceFill(['two_factor_confirmed_at' => now()])->save();
        $codes = $recoveryCodes->regenerate($user);
        $audit->record('auth.two_factor_enabled', $user, null, [], $user);

        return ApiResponse::data([
            'enabled' => true,
            'recovery_codes' => $codes,
        ]);
    }

    public function disable(Request $request, AuditLogger $audit): JsonResponse
    {
        $user = $request->user();
        $this->confirmPassword($request);

        $user->forceFill([
            'two_factor_secret' => null,
            'two_factor_recovery_codes' => null,
            'two_factor_confirmed_at' => null,
        ])->save();

        $audit->record('auth.two_factor_disabled', $user, null, [], $user);

        return ApiResponse::data(['enabled' => false]);
    }

    public function regenerateRecoveryCodes(Request $request, RecoveryCodes $recoveryCodes, AuditLogger $audit): JsonResponse
    {
        $user = $request->user();

        if (! $user->hasTwoFactorEnabled()) {
            return ApiResponse::error('two_factor_disabled', 'Two-factor authentication is not enabled.', 422);
        }

        $this->confirmPassword($request);
        $codes = $recoveryCodes->regenerate($user);
        $audit->record('auth.recovery_codes_regenerated', $user, null, [], $user);

        return ApiResponse::data(['recovery_codes' => $codes]);
    }

    private function confirmPassword(Request $request): void
    {
        $user = $request->user();

        if ($user->password === null) {
            return;
        }

        $request->validate(['password' => ['required', 'string']]);

        if (! Hash::check($request->string('password')->toString(), $user->password)) {
            throw ValidationException::withMessages(['password' => ['The provided password is incorrect.']]);
        }
    }
}
