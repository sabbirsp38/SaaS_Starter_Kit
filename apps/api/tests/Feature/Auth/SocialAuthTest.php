<?php

use App\Models\SocialAccount;
use App\Models\User;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\User as SocialiteUser;

function fakeSocialUser(string $id, string $email, bool $verified = true): SocialiteUser
{
    $user = new SocialiteUser;
    $user->map([
        'id' => $id,
        'name' => 'Social User',
        'email' => $email,
    ]);
    $user->user = ['email_verified' => $verified, 'email' => $email];

    return $user;
}

beforeEach(function () {
    config([
        'services.google.client_id' => 'test-client',
        'services.google.client_secret' => 'test-secret',
        'services.github.client_id' => 'test-client',
        'services.github.client_secret' => 'test-secret',
    ]);
});

it('creates a new account from a verified Google login (AUTH-3)', function () {
    Socialite::fake('google', fakeSocialUser('g-1', 'newgoogle@example.com'));

    $this->get('/api/v1/auth/google/callback')->assertRedirect();

    $user = User::query()->where('email', 'newgoogle@example.com')->first();
    expect($user)->not->toBeNull();
    expect($user->hasVerifiedEmail())->toBeTrue();
    expect(SocialAccount::query()->where('user_id', $user->id)->where('provider', 'google')->exists())->toBeTrue();
    expect($user->organizations()->count())->toBe(1);

    $this->getJson('/api/v1/me')->assertOk()->assertJsonPath('data.user.id', $user->id);
});

it('does not link an existing account without proof of ownership (AUTH-3)', function () {
    $existing = User::factory()->create(['email' => 'existing@example.com']);
    Socialite::fake('github', fakeSocialUser('gh-1', 'existing@example.com'));

    $response = $this->get('/api/v1/auth/github/callback');
    $response->assertRedirect();
    expect($response->headers->get('Location'))->toContain('/login/link');

    expect(SocialAccount::query()->where('user_id', $existing->id)->exists())->toBeFalse();
    $this->getJson('/api/v1/me')->assertStatus(401);

    $this->postJson('/api/v1/auth/oauth/link', ['password' => 'wrong-password'])->assertStatus(422);
    expect(SocialAccount::query()->where('user_id', $existing->id)->exists())->toBeFalse();

    $this->postJson('/api/v1/auth/oauth/link', ['password' => 'password1234'])
        ->assertOk()
        ->assertJsonPath('data.linked', 'github');

    expect(SocialAccount::query()->where('user_id', $existing->id)->where('provider', 'github')->exists())->toBeTrue();
    $this->getJson('/api/v1/me')->assertOk()->assertJsonPath('data.user.id', $existing->id);
});

it('refuses to link when the provider email is not verified (AUTH-3)', function () {
    $existing = User::factory()->create(['email' => 'unverified-provider@example.com']);
    Socialite::fake('google', fakeSocialUser('g-2', 'unverified-provider@example.com', false));

    $response = $this->get('/api/v1/auth/google/callback');
    expect($response->headers->get('Location'))->toContain('oauth_email_unverified');

    $this->postJson('/api/v1/auth/oauth/link', ['password' => 'password1234'])->assertStatus(422);
    expect(SocialAccount::query()->where('user_id', $existing->id)->exists())->toBeFalse();
});
