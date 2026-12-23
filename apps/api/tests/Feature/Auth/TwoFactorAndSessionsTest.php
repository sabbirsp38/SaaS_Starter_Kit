<?php

use App\Models\User;
use App\Services\Auth\Totp;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

function enableTwoFactor(User $user): array
{
    test()->actingAs($user);

    $secret = test()->postJson('/api/v1/me/two-factor')->assertOk()->json('data.secret');
    $code = app(Totp::class)->code($secret);

    $codes = test()->postJson('/api/v1/me/two-factor/confirm', ['code' => $code])
        ->assertOk()
        ->json('data.recovery_codes');

    Auth::guard('web')->logout();
    Auth::forgetGuards();
    test()->flushSession();

    return [$secret, $codes];
}

it('enables TOTP and shows recovery codes once, stored hashed (AUTH-4)', function () {
    $user = User::factory()->create();

    [$secret, $codes] = enableTwoFactor($user);

    expect($codes)->toHaveCount(8);

    $stored = json_decode((string) DB::table('users')->where('id', $user->id)->value('two_factor_recovery_codes'), true);
    expect($stored)->toHaveCount(8);
    foreach ($codes as $index => $code) {
        expect($stored)->not->toContain($code);
        expect(Hash::check($code, $stored[$index]))->toBeTrue();
    }

    $rawSecret = DB::table('users')->where('id', $user->id)->value('two_factor_secret');
    expect($rawSecret)->not->toBe($secret);

    $this->actingAs($user->fresh())->getJson('/api/v1/me')
        ->assertOk()
        ->assertJsonPath('data.user.two_factor_enabled', true)
        ->assertJsonMissingPath('data.user.two_factor_recovery_codes');
});

it('requires a TOTP code or recovery code at login (AUTH-4)', function () {
    $user = User::factory()->create(['email' => '2fa@example.com']);
    [$secret, $codes] = enableTwoFactor($user);

    $this->postJson('/api/v1/auth/login', ['email' => '2fa@example.com', 'password' => 'password1234'])
        ->assertOk()
        ->assertJsonPath('data.two_factor_required', true);

    $this->getJson('/api/v1/me')->assertStatus(401);

    $this->postJson('/api/v1/auth/two-factor-challenge', ['code' => '000000'])->assertStatus(422);

    $this->postJson('/api/v1/auth/two-factor-challenge', ['code' => app(Totp::class)->code($secret)])
        ->assertOk()
        ->assertJsonPath('data.user.id', $user->id);

    $this->postJson('/api/v1/auth/logout');

    $this->postJson('/api/v1/auth/login', ['email' => '2fa@example.com', 'password' => 'password1234']);
    $this->postJson('/api/v1/auth/two-factor-challenge', ['recovery_code' => $codes[0]])->assertOk();
    $this->postJson('/api/v1/auth/logout');

    $this->postJson('/api/v1/auth/login', ['email' => '2fa@example.com', 'password' => 'password1234']);
    $this->postJson('/api/v1/auth/two-factor-challenge', ['recovery_code' => $codes[0]])->assertStatus(422);
});

it('lists sessions and a revoked session receives 401 on its next request (AUTH-5)', function () {
    $user = User::factory()->create(['email' => 'sessions@example.com']);

    DB::table('sessions')->insert([
        'id' => 'another-device',
        'user_id' => $user->id,
        'ip_address' => '10.0.0.5',
        'user_agent' => 'Mozilla/5.0 (Windows NT 10.0) Chrome/120.0',
        'payload' => base64_encode('payload'),
        'last_activity' => time(),
    ]);

    $this->postJson('/api/v1/auth/login', ['email' => 'sessions@example.com', 'password' => 'password1234'])->assertOk();

    $sessions = $this->getJson('/api/v1/me/sessions')->assertOk()->json('data');
    $other = collect($sessions)->firstWhere('ip_address', '10.0.0.5');
    expect($other)->not->toBeNull();
    expect(collect($sessions)->where('is_current', true))->toHaveCount(1);

    $currentId = collect($sessions)->firstWhere('is_current', true)['id'];

    $this->deleteJson('/api/v1/me/sessions/'.$currentId)->assertOk();

    $this->getJson('/api/v1/me')->assertStatus(401);
});

it('cannot revoke another user\'s session (AUTH-5)', function () {
    $user = User::factory()->create();
    $other = User::factory()->create();

    DB::table('sessions')->insert([
        'id' => 'victim-session',
        'user_id' => $other->id,
        'payload' => '',
        'last_activity' => time(),
    ]);

    $this->actingAs($user)
        ->deleteJson('/api/v1/me/sessions/'.hash('sha256', 'victim-session'))
        ->assertStatus(404);

    expect(DB::table('sessions')->where('id', 'victim-session')->exists())->toBeTrue();
});
