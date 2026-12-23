<?php

use App\Models\AuditLog;
use App\Models\User;

beforeEach(function () {
    $this->admin = User::factory()->superAdmin()->create();
    $this->user = User::factory()->create(['name' => 'Target Person', 'email' => 'target@example.com']);
    $this->organization = organizationOwnedBy($this->user);
});

it('hides the admin panel from regular users (ADM-1)', function () {
    foreach (['/api/v1/admin', '/api/v1/admin/users', '/api/v1/admin/organizations', '/api/v1/admin/audit-logs'] as $uri) {
        $this->actingAs($this->user)->getJson($uri)->assertStatus(404);
    }

    $this->actingAs($this->user)->postJson('/api/v1/admin/users/'.$this->admin->id.'/suspend')->assertStatus(404);
});

it('searches users and organizations, suspends them and shows subscriptions (ADM-1)', function () {
    $this->actingAs($this->admin)->getJson('/api/v1/admin/users?search=target')
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.email', 'target@example.com');

    $this->actingAs($this->admin)->getJson('/api/v1/admin/organizations?search='.$this->organization->slug)
        ->assertOk()
        ->assertJsonPath('data.0.subscription.plan_key', 'free');

    $this->actingAs($this->admin)->getJson('/api/v1/admin/organizations/'.$this->organization->id)
        ->assertOk()
        ->assertJsonPath('data.subscription.plan_key', 'free');

    $this->actingAs($this->admin)->postJson('/api/v1/admin/users/'.$this->user->id.'/suspend', ['reason' => 'Abuse'])->assertOk();
    expect($this->user->fresh()->isSuspended())->toBeTrue();

    $this->postJson('/api/v1/auth/login', ['email' => 'target@example.com', 'password' => 'password1234'])->assertStatus(403);

    $this->actingAs($this->admin)->postJson('/api/v1/admin/users/'.$this->user->id.'/unsuspend')->assertOk();
    expect($this->user->fresh()->isSuspended())->toBeFalse();

    $this->actingAs($this->admin)->postJson('/api/v1/admin/organizations/'.$this->organization->id.'/suspend')->assertOk();
    $this->actingAs($this->user)->postJson('/api/v1/organizations/'.$this->organization->slug.'/projects', ['name' => 'Blocked'])
        ->assertStatus(403)
        ->assertJsonPath('error.code', 'organization_suspended');

    foreach (['admin.user_suspended', 'admin.user_unsuspended', 'admin.organization_suspended', 'admin.users_viewed'] as $action) {
        $log = AuditLog::query()->where('action', $action)->first();
        expect($log)->not->toBeNull();
        expect($log->actor_id)->toBe($this->admin->id);
        expect($log->ip)->not->toBeNull();
        expect($log->created_at)->not->toBeNull();
    }
});

it('impersonates users with an audit record and reports impersonation to the UI (ADM-2)', function () {
    $this->postJson('/api/v1/auth/login', ['email' => $this->admin->email, 'password' => 'password1234'])->assertOk();

    $response = $this->postJson('/api/v1/admin/users/'.$this->user->id.'/impersonate')->assertOk();
    expect($response->json('data.impersonating.id'))->toBe($this->user->id);

    expect(AuditLog::query()->where('action', 'admin.impersonation_started')->where('actor_id', $this->admin->id)->where('target_id', $this->user->id)->exists())->toBeTrue();

    $this->getJson('/api/v1/me')
        ->assertOk()
        ->assertJsonPath('data.user.id', $this->user->id)
        ->assertJsonPath('data.impersonation.active', true)
        ->assertJsonPath('data.impersonation.impersonator.id', $this->admin->id);

    $this->getJson('/api/v1/admin/users')->assertStatus(403);

    $this->postJson('/api/v1/impersonation/stop')->assertOk();

    expect(AuditLog::query()->where('action', 'admin.impersonation_stopped')->exists())->toBeTrue();

    $this->getJson('/api/v1/me')
        ->assertOk()
        ->assertJsonPath('data.user.id', $this->admin->id)
        ->assertJsonPath('data.impersonation.active', false);
});

it('lists audit logs with actor, action, target, IP and time (ADM-2)', function () {
    $this->actingAs($this->admin)->postJson('/api/v1/admin/organizations/'.$this->organization->id.'/suspend');

    $this->actingAs($this->admin)->getJson('/api/v1/admin/audit-logs?action=admin.organization')
        ->assertOk()
        ->assertJsonPath('data.0.action', 'admin.organization_suspended')
        ->assertJsonPath('data.0.actor.id', $this->admin->id)
        ->assertJsonPath('data.0.target_id', $this->organization->id)
        ->assertJsonStructure(['data' => [['actor', 'action', 'target_type', 'target_id', 'ip', 'created_at']], 'meta' => ['next_cursor']]);
});

it('manages plans from the admin panel with an audit record (ADM-1, BIL-1)', function () {
    $this->actingAs($this->admin)->patchJson('/api/v1/admin/plans/pro', ['limits' => ['projects' => 75]])
        ->assertOk()
        ->assertJsonPath('data.limits.projects', 75)
        ->assertJsonPath('data.limits.seats', 10);

    expect(AuditLog::query()->where('action', 'admin.plan_updated')->exists())->toBeTrue();
});
