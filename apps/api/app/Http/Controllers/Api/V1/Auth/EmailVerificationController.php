<?php

namespace App\Http\Controllers\Api\V1\Auth;

use App\Http\Controllers\Controller;
use App\Models\AuthToken;
use App\Models\User;
use App\Notifications\VerifyEmailNotification;
use App\Services\Audit\AuditLogger;
use App\Services\Auth\LinkSigner;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class EmailVerificationController extends Controller
{
    /**
     * Verify an email address with a signed, expiring, single-use link (AUTH-2).
     */
    public function verify(Request $request, string $id, string $hash, LinkSigner $signer, AuditLogger $audit): JsonResponse
    {
        $token = (string) $request->query('token', '');
        $invalid = ApiResponse::error('invalid_verification_link', 'This verification link is invalid, expired, or has already been used.', 422);

        if (! $signer->valid(
            'email_verification',
            $id.'|'.$hash.'|'.$token,
            $request->query('expires'),
            $request->query('signature'),
        )) {
            return $invalid;
        }

        $user = User::query()->find($id);

        if ($user === null || ! hash_equals(sha1($user->getEmailForVerification()), $hash)) {
            return $invalid;
        }

        $record = AuthToken::query()
            ->where('user_id', $user->id)
            ->where('purpose', 'email_verification')
            ->where('token_hash', hash('sha256', $token))
            ->whereNull('used_at')
            ->where('expires_at', '>', now())
            ->first();

        if ($record === null) {
            return $invalid;
        }

        $record->forceFill(['used_at' => now()])->save();

        if (! $user->hasVerifiedEmail()) {
            $user->markEmailAsVerified();
            $audit->record('auth.email_verified', $user, null, [], $user);
        }

        return ApiResponse::data(['verified' => true]);
    }

    /**
     * Resend the verification email.
     */
    public function resend(Request $request): JsonResponse
    {
        $user = $request->user();

        if ($user->hasVerifiedEmail()) {
            return ApiResponse::data(['message' => 'Your email address is already verified.']);
        }

        $user->notify(new VerifyEmailNotification);

        return ApiResponse::data(['message' => 'A new verification link has been sent.']);
    }
}
