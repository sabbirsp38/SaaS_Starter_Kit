<?php

use App\Models\AuthToken;
use App\Models\User;
use App\Notifications\ResetPasswordNotification;
use App\Notifications\VerifyEmailNotification;
use App\Services\Auth\LinkSigner;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;

it('registers a user with a password of at least 10 characters and creates an organization (AUTH-1)', function () {
    Notification::fake();

    $this->postJson('/api/v1/auth/register', [
        'name' => 'Short Password',
        'email' => 'short@example.com',
        'password' => 'short123',
        'password_confirmation' => 'short123',
    ])->assertStatus(422)
        ->assertJsonPath('error.code', 'validation_failed')
        ->assertJsonStructure(['error' => ['code', 'message', 'fields' => ['password']]]);

    $response = $this->postJson('/api/v1/auth/register', [
        'name' => 'Jane Doe',
        'email' => 'jane@example.com',
        'password' => 'correct-horse-battery',
        'password_confirmation' => 'correct-horse-battery',
    ])->assertCreated()
        ->assertJsonPath('data.email', 'jane@example.com')
        ->assertJsonStructure(['data', 'meta']);

    $user = User::query()->where('email', 'jane@example.com')->firstOrFail();
    expect($user->organizations()->count())->toBe(1);
    expect($user->memberships()->first()->role)->toBe('owner');

    Notification::assertSentTo($user, VerifyEmailNotification::class);

    $this->getJson('/api/v1/me')->assertOk()->assertJsonPath('data.user.id', $response->json('data.id'));
});

it('returns a generic error for bad credentials (AUTH-1)', function () {
    User::factory()->create(['email' => 'known@example.com']);

    $known = $this->postJson('/api/v1/auth/login', ['email' => 'known@example.com', 'password' => 'wrong-password']);
    $unknown = $this->postJson('/api/v1/auth/login', ['email' => 'nobody@example.com', 'password' => 'wrong-password']);

    $known->assertStatus(422);
    $unknown->assertStatus(422);
    expect($known->json('error.fields'))->toBe($unknown->json('error.fields'));
    expect($known->json('error.fields.email.0'))->toBe('These credentials do not match our records.');
});

it('limits login to 5 attempts per minute (AUTH-1)', function () {
    User::factory()->create(['email' => 'limit@example.com']);

    foreach (range(1, 5) as $attempt) {
        $this->postJson('/api/v1/auth/login', ['email' => 'limit@example.com', 'password' => 'wrong-password'])
            ->assertStatus(422);
    }

    $this->postJson('/api/v1/auth/login', ['email' => 'limit@example.com', 'password' => 'password1234'])
        ->assertStatus(429)
        ->assertJsonPath('error.code', 'too_many_attempts');
});

it('logs in and logs out (AUTH-1)', function () {
    $user = User::factory()->create(['email' => 'login@example.com']);

    $this->postJson('/api/v1/auth/login', ['email' => 'login@example.com', 'password' => 'password1234'])
        ->assertOk()
        ->assertJsonPath('data.two_factor_required', false)
        ->assertJsonPath('data.user.id', $user->id);

    $this->getJson('/api/v1/me')->assertOk();

    $this->postJson('/api/v1/auth/logout')->assertOk();

    $this->getJson('/api/v1/me')->assertStatus(401)->assertJsonPath('error.code', 'unauthenticated');
});

it('blocks suspended users from logging in', function () {
    User::factory()->suspended()->create(['email' => 'suspended@example.com']);

    $this->postJson('/api/v1/auth/login', ['email' => 'suspended@example.com', 'password' => 'password1234'])
        ->assertStatus(403)
        ->assertJsonPath('error.code', 'account_suspended');
});

it('verifies email with a signed, expiring, single-use link (AUTH-2)', function () {
    Notification::fake();
    $user = User::factory()->unverified()->create();

    $user->notifyNow(new VerifyEmailNotification);

    $link = null;
    Notification::assertSentTo($user, VerifyEmailNotification::class, function (VerifyEmailNotification $notification) use ($user, &$link) {
        $mail = $notification->toMail($user);
        $link = $mail->actionUrl;

        return true;
    });

    $path = parse_url((string) $link, PHP_URL_PATH);
    $query = parse_url((string) $link, PHP_URL_QUERY);
    preg_match('#/verify-email/([^/]+)/([^/]+)#', (string) $path, $matches);
    $api = '/api/v1/auth/email/verify/'.$matches[1].'/'.$matches[2].'?'.$query;

    $tampered = preg_replace('/signature=[^&]+/', 'signature=invalid', $api);
    $this->getJson($tampered)->assertStatus(422)->assertJsonPath('error.code', 'invalid_verification_link');

    $this->getJson($api)->assertOk()->assertJsonPath('data.verified', true);
    expect($user->fresh()->hasVerifiedEmail())->toBeTrue();

    $this->getJson($api)->assertStatus(422)->assertJsonPath('error.code', 'invalid_verification_link');
});

it('rejects expired verification links (AUTH-2)', function () {
    $user = User::factory()->unverified()->create();
    $token = 'token-value';

    AuthToken::query()->create([
        'user_id' => $user->id,
        'purpose' => 'email_verification',
        'token_hash' => hash('sha256', $token),
        'expires_at' => now()->subMinute(),
    ]);

    $hash = sha1($user->email);
    $expires = now()->subMinute()->getTimestamp();
    $signature = app(LinkSigner::class)->sign('email_verification', $user->id.'|'.$hash.'|'.$token, $expires);

    $this->getJson('/api/v1/auth/email/verify/'.$user->id.'/'.$hash.'?'.http_build_query([
        'token' => $token,
        'expires' => $expires,
        'signature' => $signature,
    ]))->assertStatus(422);

    expect($user->fresh()->hasVerifiedEmail())->toBeFalse();
});

it('resets the password with a single-use link and revokes other sessions (AUTH-2)', function () {
    Notification::fake();
    $user = User::factory()->create(['email' => 'reset@example.com']);

    DB::table('sessions')->insert([
        ['id' => 'other-session-1', 'user_id' => $user->id, 'payload' => '', 'last_activity' => time()],
        ['id' => 'other-session-2', 'user_id' => $user->id, 'payload' => '', 'last_activity' => time()],
    ]);

    $this->postJson('/api/v1/auth/forgot-password', ['email' => 'reset@example.com'])->assertOk();
    $this->postJson('/api/v1/auth/forgot-password', ['email' => 'missing@example.com'])
        ->assertOk()
        ->assertJsonPath('data.message', 'If an account exists for that email, a password reset link has been sent.');

    $url = null;
    Notification::assertSentTo($user, ResetPasswordNotification::class, function (ResetPasswordNotification $notification) use ($user, &$url) {
        $url = $notification->toMail($user)->actionUrl;

        return true;
    });

    parse_str((string) parse_url((string) $url, PHP_URL_QUERY), $params);

    $payload = [
        'email' => $params['email'],
        'token' => $params['token'],
        'expires' => $params['expires'],
        'signature' => $params['signature'],
        'password' => 'brand-new-password',
        'password_confirmation' => 'brand-new-password',
    ];

    $this->postJson('/api/v1/auth/reset-password', array_merge($payload, ['signature' => 'forged']))
        ->assertStatus(422);

    $this->postJson('/api/v1/auth/reset-password', $payload)->assertOk();

    expect(DB::table('sessions')->where('user_id', $user->id)->count())->toBe(0);

    $this->postJson('/api/v1/auth/reset-password', array_merge($payload, [
        'password' => 'another-password-1',
        'password_confirmation' => 'another-password-1',
    ]))->assertStatus(422);

    $this->postJson('/api/v1/auth/login', ['email' => 'reset@example.com', 'password' => 'brand-new-password'])->assertOk();
});
