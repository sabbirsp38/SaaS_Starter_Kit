<?php

use App\Http\Controllers\Api\V1\Admin\AdminController;
use App\Http\Controllers\Api\V1\ApiKeyController;
use App\Http\Controllers\Api\V1\Auth\EmailVerificationController;
use App\Http\Controllers\Api\V1\Auth\LoginController;
use App\Http\Controllers\Api\V1\Auth\LogoutController;
use App\Http\Controllers\Api\V1\Auth\PasswordResetController;
use App\Http\Controllers\Api\V1\Auth\RegistrationController;
use App\Http\Controllers\Api\V1\Auth\SessionController;
use App\Http\Controllers\Api\V1\Auth\SocialAuthController;
use App\Http\Controllers\Api\V1\Auth\TwoFactorChallengeController;
use App\Http\Controllers\Api\V1\Auth\TwoFactorController;
use App\Http\Controllers\Api\V1\BillingController;
use App\Http\Controllers\Api\V1\InvitationController;
use App\Http\Controllers\Api\V1\MeController;
use App\Http\Controllers\Api\V1\MemberController;
use App\Http\Controllers\Api\V1\NotificationController;
use App\Http\Controllers\Api\V1\OrganizationController;
use App\Http\Controllers\Api\V1\ProjectController;
use App\Http\Middleware\AuthenticateApiKey;
use App\Http\Middleware\EnsureAccountIsActive;
use App\Http\Middleware\EnsureSuperAdmin;
use App\Http\Middleware\ResolveOrganization;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Redis;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->group(function () {
    Route::get('/health', function () {
        $checks = [];

        try {
            DB::connection()->getPdo();
            $checks['database'] = 'ok';
        } catch (Throwable) {
            $checks['database'] = 'error';
        }

        try {
            if (config('cache.default') === 'redis' || config('queue.default') === 'redis') {
                Redis::connection()->ping();
            }
            $checks['redis'] = 'ok';
        } catch (Throwable) {
            $checks['redis'] = 'error';
        }

        $healthy = ! in_array('error', $checks, true);

        return response()->json([
            'data' => [
                'status' => $healthy ? 'ok' : 'degraded',
                'checks' => $checks,
                'time' => now()->toIso8601String(),
            ],
            'meta' => (object) [],
        ], $healthy ? 200 : 503);
    });

    Route::get('/plans', [BillingController::class, 'plans']);

    Route::post('/webhooks/stripe', [BillingController::class, 'webhook'])->middleware('throttle:120,1');

    Route::prefix('auth')->group(function () {
        Route::post('/register', RegistrationController::class)->middleware('throttle:10,1');
        Route::post('/login', LoginController::class)->middleware('throttle:30,1');
        Route::post('/two-factor-challenge', TwoFactorChallengeController::class)->middleware('throttle:10,1');
        Route::post('/forgot-password', [PasswordResetController::class, 'forgot'])->middleware('throttle:5,1');
        Route::post('/reset-password', [PasswordResetController::class, 'reset'])->middleware('throttle:5,1');
        Route::get('/email/verify/{id}/{hash}', [EmailVerificationController::class, 'verify'])
            ->middleware('throttle:10,1')
            ->name('verification.verify');

        Route::get('/{provider}/redirect', [SocialAuthController::class, 'redirect'])->whereIn('provider', ['google', 'github']);
        Route::get('/{provider}/callback', [SocialAuthController::class, 'callback'])->whereIn('provider', ['google', 'github']);
        Route::post('/oauth/link', [SocialAuthController::class, 'confirmLink'])->middleware('throttle:5,1');

        Route::middleware(['auth:sanctum', EnsureAccountIsActive::class])->group(function () {
            Route::post('/logout', LogoutController::class);
            Route::post('/email/verification-notification', [EmailVerificationController::class, 'resend'])->middleware('throttle:3,1');
        });
    });

    Route::get('/invitations/{token}', [InvitationController::class, 'show'])->middleware('throttle:30,1');

    Route::post('/impersonation/stop', [AdminController::class, 'stopImpersonating'])
        ->middleware(['auth:sanctum', EnsureAccountIsActive::class]);

    Route::middleware(['auth:sanctum', EnsureAccountIsActive::class])->group(function () {
        Route::get('/me', [MeController::class, 'show']);
        Route::patch('/me', [MeController::class, 'update']);
        Route::put('/me/password', [MeController::class, 'updatePassword']);

        Route::get('/me/sessions', [SessionController::class, 'index']);
        Route::delete('/me/sessions', [SessionController::class, 'destroyOthers']);
        Route::delete('/me/sessions/{session}', [SessionController::class, 'destroy']);

        Route::post('/me/two-factor', [TwoFactorController::class, 'enable']);
        Route::post('/me/two-factor/confirm', [TwoFactorController::class, 'confirm'])->middleware('throttle:10,1');
        Route::delete('/me/two-factor', [TwoFactorController::class, 'disable']);
        Route::post('/me/two-factor/recovery-codes', [TwoFactorController::class, 'regenerateRecoveryCodes']);

        Route::get('/me/social-accounts', [SocialAuthController::class, 'index']);
        Route::delete('/me/social-accounts/{provider}', [SocialAuthController::class, 'unlink']);

        Route::get('/me/notification-preferences', [NotificationController::class, 'preferences']);
        Route::patch('/me/notification-preferences', [NotificationController::class, 'updatePreferences']);
        Route::get('/notifications', [NotificationController::class, 'index']);
        Route::post('/notifications/read-all', [NotificationController::class, 'markAllRead']);
        Route::post('/notifications/{notification}/read', [NotificationController::class, 'markRead']);

        Route::get('/organizations', [OrganizationController::class, 'index']);
        Route::post('/organizations', [OrganizationController::class, 'store'])->middleware('throttle:20,1');

        Route::post('/invitations/{token}/accept', [InvitationController::class, 'accept']);

        Route::prefix('admin')->middleware(EnsureSuperAdmin::class)->group(function () {
            Route::get('/', [AdminController::class, 'overview']);
            Route::get('/users', [AdminController::class, 'users']);
            Route::post('/users/{user}/suspend', [AdminController::class, 'suspendUser']);
            Route::post('/users/{user}/unsuspend', [AdminController::class, 'unsuspendUser']);
            Route::post('/users/{user}/impersonate', [AdminController::class, 'impersonate']);
            Route::get('/organizations', [AdminController::class, 'organizations']);
            Route::get('/organizations/{organization}', [AdminController::class, 'organization']);
            Route::post('/organizations/{organization}/suspend', [AdminController::class, 'suspendOrganization']);
            Route::post('/organizations/{organization}/unsuspend', [AdminController::class, 'unsuspendOrganization']);
            Route::get('/plans', [AdminController::class, 'plans']);
            Route::patch('/plans/{plan}', [AdminController::class, 'updatePlan']);
            Route::get('/audit-logs', [AdminController::class, 'auditLogs']);
            Route::get('/webhooks', [AdminController::class, 'webhooks']);
        });
    });

    Route::prefix('organizations/{org}')->middleware([AuthenticateApiKey::class, ResolveOrganization::class])->group(function () {
        Route::group([], function () {
            Route::get('/projects', [ProjectController::class, 'index']);
            Route::post('/projects', [ProjectController::class, 'store']);
            Route::get('/projects/{project}', [ProjectController::class, 'show']);
            Route::match(['patch', 'put'], '/projects/{project}', [ProjectController::class, 'update']);
            Route::delete('/projects/{project}', [ProjectController::class, 'destroy']);
        });

        Route::middleware(['auth:sanctum', EnsureAccountIsActive::class])->group(function () {
            Route::get('/', [OrganizationController::class, 'show']);
            Route::patch('/', [OrganizationController::class, 'update']);
            Route::delete('/', [OrganizationController::class, 'destroy']);
            Route::post('/switch', [OrganizationController::class, 'switch']);
            Route::get('/dashboard', [OrganizationController::class, 'dashboard']);

            Route::get('/members', [MemberController::class, 'index']);
            Route::delete('/members/me', [MemberController::class, 'leave']);
            Route::patch('/members/{member}', [MemberController::class, 'update']);
            Route::delete('/members/{member}', [MemberController::class, 'destroy']);
            Route::post('/members/{member}/transfer-ownership', [MemberController::class, 'transferOwnership']);

            Route::get('/invitations', [InvitationController::class, 'index']);
            Route::post('/invitations', [InvitationController::class, 'store'])->middleware('throttle:30,1');
            Route::post('/invitations/{invitation}/resend', [InvitationController::class, 'resend'])->middleware('throttle:10,1');
            Route::delete('/invitations/{invitation}', [InvitationController::class, 'destroy']);

            Route::get('/billing', [BillingController::class, 'show']);
            Route::post('/billing/checkout', [BillingController::class, 'checkout']);
            Route::post('/billing/checkout/complete', [BillingController::class, 'completeFakeCheckout']);
            Route::post('/billing/portal', [BillingController::class, 'portal']);
            Route::post('/billing/change', [BillingController::class, 'change']);
            Route::post('/billing/cancel', [BillingController::class, 'cancel']);
            Route::post('/billing/resume', [BillingController::class, 'resume']);
            Route::get('/billing/invoices', [BillingController::class, 'invoices']);

            Route::get('/api-keys', [ApiKeyController::class, 'index']);
            Route::post('/api-keys', [ApiKeyController::class, 'store']);
            Route::delete('/api-keys/{apiKey}', [ApiKeyController::class, 'destroy']);
        });
    });
});
