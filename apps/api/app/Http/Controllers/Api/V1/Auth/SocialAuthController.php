<?php

namespace App\Http\Controllers\Api\V1\Auth;

use App\Actions\Auth\SessionManager;
use App\Actions\Organizations\CreateOrganization;
use App\Http\Controllers\Controller;
use App\Models\SocialAccount;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Services\Auth\Totp;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\AbstractProvider;
use Laravel\Socialite\Two\User as SocialiteUser;
use Symfony\Component\HttpFoundation\RedirectResponse as SymfonyRedirect;
use Throwable;

/**
 * Google and GitHub OAuth (AUTH-3).
 */
class SocialAuthController extends Controller
{
    private const PROVIDERS = ['google', 'github'];

    public function redirect(Request $request, string $provider): SymfonyRedirect|JsonResponse
    {
        $this->ensureProvider($provider);

        if (! $this->configured($provider)) {
            return $this->redirectToFrontend('/login', ['error' => $provider.'_not_configured']);
        }

        $request->session()->put('oauth_intent', $request->query('intent') === 'link' && $request->user() ? 'link' : 'login');
        if ($request->query('intent') === 'link' && $request->user()) {
            $request->session()->put('oauth_link_user_id', $request->user()->id);
        }

        /** @var AbstractProvider $driver */
        $driver = Socialite::driver($provider);

        return $driver->scopes($provider === 'github' ? ['user:email'] : ['openid', 'profile', 'email'])->redirect();
    }

    public function callback(Request $request, string $provider, SessionManager $sessions, CreateOrganization $createOrganization, AuditLogger $audit): RedirectResponse
    {
        $this->ensureProvider($provider);

        try {
            /** @var SocialiteUser $socialUser */
            $socialUser = Socialite::driver($provider)->user();
        } catch (Throwable) {
            return $this->redirectToFrontend('/login', ['error' => 'oauth_failed']);
        }

        $providerId = (string) $socialUser->getId();
        $email = $socialUser->getEmail() ? strtolower($socialUser->getEmail()) : null;
        $emailVerified = $this->providerEmailVerified($provider, $socialUser);
        $intent = $request->session()->pull('oauth_intent', 'login');
        $linkUserId = $request->session()->pull('oauth_link_user_id');

        $account = SocialAccount::query()->where('provider', $provider)->where('provider_id', $providerId)->first();

        // Linking requested by a signed-in user from account security settings.
        if ($intent === 'link' && is_string($linkUserId) && $request->user()?->id === $linkUserId) {
            if ($account !== null && $account->user_id !== $linkUserId) {
                return $this->redirectToFrontend('/account/security', ['error' => 'oauth_already_linked']);
            }

            SocialAccount::query()->updateOrCreate(
                ['user_id' => $linkUserId, 'provider' => $provider],
                ['provider_id' => $providerId, 'email' => $email],
            );
            $audit->record('auth.social_linked', $request->user(), null, ['provider' => $provider]);

            return $this->redirectToFrontend('/account/security', ['linked' => $provider]);
        }

        if ($account !== null) {
            $user = $account->user;
            if ($user === null || $user->isSuspended()) {
                return $this->redirectToFrontend('/login', ['error' => 'account_suspended']);
            }

            return $this->finishLogin($request, $user, $provider, $sessions, $audit);
        }

        if ($email === null) {
            return $this->redirectToFrontend('/login', ['error' => 'oauth_email_missing']);
        }

        $existing = User::query()->where('email', $email)->first();

        if ($existing !== null) {
            // Link to an existing account only when the provider email is verified
            // and the user proves ownership of the account.
            $request->session()->put('oauth_link', [
                'provider' => $provider,
                'provider_id' => $providerId,
                'email' => $email,
                'email_verified' => $emailVerified,
                'user_id' => $existing->id,
                'expires_at' => now()->addMinutes(10)->getTimestamp(),
            ]);

            if (! $emailVerified) {
                return $this->redirectToFrontend('/login', ['error' => 'oauth_email_unverified']);
            }

            if ($request->user()?->id === $existing->id) {
                $this->linkPending($request, $existing, $audit);

                return $this->redirectToFrontend('/account/security', ['linked' => $provider]);
            }

            return $this->redirectToFrontend('/login/link', ['provider' => $provider]);
        }

        if (! $emailVerified) {
            return $this->redirectToFrontend('/login', ['error' => 'oauth_email_unverified']);
        }

        $user = DB::transaction(function () use ($socialUser, $email, $provider, $providerId, $createOrganization) {
            $user = User::query()->create([
                'name' => $socialUser->getName() ?: $socialUser->getNickname() ?: strstr($email, '@', true),
                'email' => $email,
                'password' => null,
                'email_verified_at' => now(),
            ]);

            $user->socialAccounts()->create([
                'provider' => $provider,
                'provider_id' => $providerId,
                'email' => $email,
            ]);

            $createOrganization->handle($user, $user->name."'s organization");

            return $user;
        });

        $audit->record('auth.registered', $user, null, ['method' => $provider], $user);

        return $this->finishLogin($request, $user, $provider, $sessions, $audit);
    }

    /**
     * Prove ownership of an existing account with its password, then link the provider (AUTH-3).
     */
    public function confirmLink(Request $request, AuditLogger $audit, SessionManager $sessions): JsonResponse
    {
        $request->validate(['password' => ['required', 'string']]);
        $pending = $request->session()->get('oauth_link');

        if (! is_array($pending) || ($pending['expires_at'] ?? 0) < time()) {
            return ApiResponse::error('oauth_link_expired', 'The account linking request expired. Start again.', 422);
        }

        if (($pending['email_verified'] ?? false) !== true) {
            return ApiResponse::error('oauth_email_unverified', 'The provider did not verify this email address, so it cannot be linked.', 422);
        }

        $user = User::query()->find($pending['user_id']);

        if ($user === null || $user->password === null || ! Hash::check($request->string('password')->toString(), $user->password)) {
            throw ValidationException::withMessages(['password' => ['These credentials do not match our records.']]);
        }

        if ($user->isSuspended()) {
            return ApiResponse::error('account_suspended', 'This account has been suspended.', 403);
        }

        if ($user->hasTwoFactorEnabled()) {
            $request->validate(['code' => ['required', 'string']]);
            if (! app(Totp::class)->verify((string) $user->two_factor_secret, $request->string('code')->toString())) {
                throw ValidationException::withMessages(['code' => ['The provided code is invalid.']]);
            }
        }

        $this->linkPending($request, $user, $audit);
        $sessions->login($request, $user);

        return ApiResponse::data(['linked' => $pending['provider']]);
    }

    public function index(Request $request): JsonResponse
    {
        return ApiResponse::data(
            $request->user()->socialAccounts()->get(['provider', 'email', 'created_at'])->map(fn ($account) => [
                'provider' => $account->provider,
                'email' => $account->email,
                'linked_at' => $account->created_at?->toIso8601String(),
            ]),
            ['available' => collect(self::PROVIDERS)->mapWithKeys(fn ($p) => [$p => $this->configured($p)])],
        );
    }

    public function unlink(Request $request, string $provider, AuditLogger $audit): JsonResponse
    {
        $this->ensureProvider($provider);
        $user = $request->user();

        $account = $user->socialAccounts()->where('provider', $provider)->first();
        if ($account === null) {
            return ApiResponse::error('not_found', 'The requested resource was not found.', 404);
        }

        if ($user->password === null && $user->socialAccounts()->count() <= 1) {
            return ApiResponse::error('last_login_method', 'Set a password before removing your only sign-in method.', 422);
        }

        $account->delete();
        $audit->record('auth.social_unlinked', $user, null, ['provider' => $provider]);

        return ApiResponse::data(['unlinked' => $provider]);
    }

    private function linkPending(Request $request, User $user, AuditLogger $audit): void
    {
        $pending = $request->session()->pull('oauth_link');

        SocialAccount::query()->updateOrCreate(
            ['user_id' => $user->id, 'provider' => $pending['provider']],
            ['provider_id' => $pending['provider_id'], 'email' => $pending['email']],
        );

        $audit->record('auth.social_linked', $user, null, ['provider' => $pending['provider']], $user);
    }

    private function finishLogin(Request $request, User $user, string $provider, SessionManager $sessions, AuditLogger $audit): RedirectResponse
    {
        if ($user->hasTwoFactorEnabled()) {
            $request->session()->put('two_factor_user_id', $user->id);

            return $this->redirectToFrontend('/login/two-factor');
        }

        $sessions->login($request, $user);
        $audit->record('auth.login', $user, null, ['method' => $provider], $user);

        $organization = $user->organizations()->orderBy('organizations.created_at')->first();

        return $this->redirectToFrontend($organization ? '/'.$organization->slug.'/dashboard' : '/organizations/new');
    }

    private function providerEmailVerified(string $provider, SocialiteUser $user): bool
    {
        $raw = $user->user;

        if ($provider === 'google') {
            return (bool) ($raw['email_verified'] ?? $raw['verified_email'] ?? false);
        }

        if ($provider === 'github') {
            // Socialite returns the primary verified email for GitHub.
            return $user->getEmail() !== null && ($raw['email_verified'] ?? true) !== false;
        }

        return false;
    }

    private function configured(string $provider): bool
    {
        return filled(config("services.{$provider}.client_id")) && filled(config("services.{$provider}.client_secret"));
    }

    private function ensureProvider(string $provider): void
    {
        if (! in_array($provider, self::PROVIDERS, true)) {
            abort(404);
        }
    }

    /**
     * @param  array<string, string>  $query
     */
    private function redirectToFrontend(string $path, array $query = []): RedirectResponse
    {
        $url = rtrim((string) config('app.frontend_url'), '/').$path;
        if ($query !== []) {
            $url .= '?'.http_build_query($query);
        }

        return redirect()->away($url);
    }
}
