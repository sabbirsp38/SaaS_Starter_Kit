<?php

namespace App\Http\Controllers\Api\V1\Auth;

use App\Actions\Auth\SessionManager;
use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\LoginRequest;
use App\Http\Resources\UserResource;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;

class LoginController extends Controller
{
    /**
     * Log in with email and password (AUTH-1). Limited to 5 attempts per minute.
     */
    public function __invoke(LoginRequest $request, SessionManager $sessions, AuditLogger $audit): JsonResponse
    {
        $key = $this->throttleKey($request);

        if (RateLimiter::tooManyAttempts($key, 5)) {
            $seconds = RateLimiter::availableIn($key);

            return ApiResponse::error(
                'too_many_attempts',
                'Too many login attempts. Please try again in '.$seconds.' seconds.',
                429,
            )->header('Retry-After', (string) $seconds);
        }

        $email = $request->string('email')->toString();
        $user = User::query()->where('email', $email)->first();

        if ($user === null || $user->password === null || ! Hash::check($request->string('password')->toString(), $user->password)) {
            RateLimiter::hit($key, 60);

            throw ValidationException::withMessages([
                'email' => ['These credentials do not match our records.'],
            ]);
        }

        if ($user->isSuspended()) {
            RateLimiter::hit($key, 60);

            return ApiResponse::error('account_suspended', 'This account has been suspended.', 403);
        }

        RateLimiter::clear($key);

        if ($user->hasTwoFactorEnabled()) {
            $request->session()->put('two_factor_user_id', $user->id);
            $request->session()->put('two_factor_remember', $request->boolean('remember'));

            return ApiResponse::data([
                'two_factor_required' => true,
            ]);
        }

        $sessions->login($request, $user, $request->boolean('remember'));
        $audit->record('auth.login', $user, null, ['method' => 'password'], $user);

        return ApiResponse::data([
            'two_factor_required' => false,
            'user' => (new UserResource($user))->resolve($request),
        ]);
    }

    private function throttleKey(LoginRequest $request): string
    {
        return 'login:'.strtolower($request->string('email')->toString()).'|'.$request->ip();
    }
}
