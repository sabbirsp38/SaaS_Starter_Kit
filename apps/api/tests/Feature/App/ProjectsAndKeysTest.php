<?php

use App\Models\ApiKey;
use App\Models\Membership;
use App\Models\Project;
use App\Models\User;
use App\Notifications\AppNotification;
use Illuminate\Support\Facades\Notification;

beforeEach(function () {
    $this->owner = User::factory()->create();
    $this->organization = organizationOwnedBy($this->owner, ['plan_key' => 'business']);
    $this->base = '/api/v1/organizations/'.$this->organization->slug;
});

it('creates, reads, updates and deletes projects with validation (APP-4)', function () {
    $this->actingAs($this->owner)->postJson($this->base.'/projects', ['name' => 'A'])
        ->assertStatus(422)
        ->assertJsonStructure(['error' => ['fields' => ['name']]]);

    $this->actingAs($this->owner)->postJson($this->base.'/projects', ['name' => 'Valid', 'status' => 'bogus'])
        ->assertStatus(422);

    $id = $this->actingAs($this->owner)->postJson($this->base.'/projects', [
        'name' => 'Launch plan',
        'description' => 'Prepare the launch',
    ])->assertCreated()->assertJsonPath('data.created_by.id', $this->owner->id)->json('data.id');

    $this->actingAs($this->owner)->getJson($this->base.'/projects/'.$id)->assertOk()->assertJsonPath('data.name', 'Launch plan');

    $this->actingAs($this->owner)->patchJson($this->base.'/projects/'.$id, ['status' => 'completed'])
        ->assertOk()
        ->assertJsonPath('data.status', 'completed');

    $this->actingAs($this->owner)->deleteJson($this->base.'/projects/'.$id)->assertOk();
    $this->actingAs($this->owner)->getJson($this->base.'/projects/'.$id)->assertStatus(404);
});

it('paginates projects with cursors and supports search and filters (APP-4)', function () {
    foreach (range(1, 25) as $i) {
        Project::factory()->create([
            'organization_id' => $this->organization->id,
            'name' => 'Project '.str_pad((string) $i, 2, '0', STR_PAD_LEFT),
            'status' => $i % 2 === 0 ? 'archived' : 'active',
        ]);
    }
    Project::factory()->create(['organization_id' => $this->organization->id, 'name' => 'Unique Needle']);

    $first = $this->actingAs($this->owner)->getJson($this->base.'/projects')->assertOk()
        ->assertJsonCount(20, 'data')
        ->assertJsonPath('meta.per_page', 20)
        ->assertJsonPath('meta.has_more', true);

    $cursor = $first->json('meta.next_cursor');
    $this->actingAs($this->owner)->getJson($this->base.'/projects?cursor='.$cursor)->assertOk()->assertJsonCount(6, 'data');

    $this->actingAs($this->owner)->getJson($this->base.'/projects?per_page=500')->assertOk()->assertJsonPath('meta.per_page', 100);

    $search = $this->actingAs($this->owner)->getJson($this->base.'/projects?search=needle')->assertOk();
    expect(collect($search->json('data'))->pluck('name')->all())->toBe(['Unique Needle']);

    $archived = $this->actingAs($this->owner)->getJson($this->base.'/projects?status=archived&per_page=100')->assertOk();
    expect(collect($archived->json('data'))->pluck('status')->unique()->all())->toBe(['archived']);
});

it('applies project policies to members (APP-4)', function () {
    $member = User::factory()->create();
    addMember($this->organization, $member);
    $other = User::factory()->create();
    addMember($this->organization, $other);

    $project = Project::factory()->create(['organization_id' => $this->organization->id, 'created_by' => $other->id]);

    $this->actingAs($member)->getJson($this->base.'/projects/'.$project->id)->assertOk();
    $this->actingAs($member)->patchJson($this->base.'/projects/'.$project->id, ['name' => 'Edited by member'])->assertOk();
    $this->actingAs($member)->deleteJson($this->base.'/projects/'.$project->id)->assertStatus(403);
    $this->actingAs($other)->deleteJson($this->base.'/projects/'.$project->id)->assertOk();
});

it('shows API keys once, stores them hashed, enforces scopes and supports revocation (APP-2)', function () {
    $created = $this->actingAs($this->owner)->postJson($this->base.'/api-keys', [
        'name' => 'CI',
        'scopes' => ['projects:read'],
    ])->assertCreated();

    $plain = $created->json('data.key');
    expect($plain)->toStartWith('sk_');

    $stored = ApiKey::query()->findOrFail($created->json('data.id'));
    expect($stored->key_hash)->toBe(hash('sha256', $plain));
    expect($stored->key_hash)->not->toBe($plain);

    $list = $this->actingAs($this->owner)->getJson($this->base.'/api-keys')->assertOk();
    expect(json_encode($list->json()))->not->toContain($plain);
    expect($list->json('data.0'))->not->toHaveKey('key_hash');

    auth()->forgetGuards();

    $this->withHeader('Authorization', 'Bearer '.$plain)->getJson($this->base.'/projects')->assertOk();
    $this->withHeader('Authorization', 'Bearer '.$plain)->postJson($this->base.'/projects', ['name' => 'From key'])
        ->assertStatus(403)
        ->assertJsonPath('error.code', 'insufficient_scope');

    // Revoke through the owner's signed-in session, as the API key management screen does.
    $this->withoutHeader('Authorization');
    auth()->forgetGuards();
    $this->postJson('/api/v1/auth/login', [
        'email' => $this->owner->email,
        'password' => 'password1234',
    ])->assertOk();
    $this->deleteJson($this->base.'/api-keys/'.$stored->id)->assertOk();
    expect($stored->fresh()->revoked_at)->not->toBeNull();

    auth()->forgetGuards();
    $this->withHeader('Authorization', 'Bearer '.$plain)->getJson($this->base.'/projects')->assertStatus(401);
});

it('prevents members from managing API keys (APP-2)', function () {
    $member = User::factory()->create();
    addMember($this->organization, $member, Membership::ROLE_MEMBER);

    $this->actingAs($member)->getJson($this->base.'/api-keys')->assertStatus(403);
    $this->actingAs($member)->postJson($this->base.'/api-keys', ['name' => 'Nope', 'scopes' => ['projects:read']])->assertStatus(403);
});

it('honors notification preferences for email and in-app notifications (APP-3)', function () {
    Notification::fake();

    $user = User::factory()->create(['notification_preferences' => ['email_projects' => false, 'in_app' => true]]);
    $user->notify(new AppNotification('projects', 'Title', 'Message'));

    Notification::assertSentTo($user, AppNotification::class, function (AppNotification $notification, array $channels) {
        return $channels === ['database'];
    });

    $muted = User::factory()->create(['notification_preferences' => ['email_projects' => false, 'in_app' => false]]);
    $muted->notify(new AppNotification('projects', 'Title', 'Message'));
    Notification::assertNotSentTo($muted, AppNotification::class);
});

it('stores in-app notifications and lets users read them and update preferences (APP-3)', function () {
    $this->owner->notify(new AppNotification('projects', 'Hello', 'A project changed', email: false));

    $list = $this->actingAs($this->owner)->getJson('/api/v1/notifications')->assertOk()->assertJsonPath('meta.unread', 1);
    $id = $list->json('data.0.id');
    expect(strlen($id))->toBe(26);

    $this->actingAs($this->owner)->postJson('/api/v1/notifications/'.$id.'/read')->assertOk();
    $this->actingAs($this->owner)->getJson('/api/v1/notifications')->assertJsonPath('meta.unread', 0);

    $other = User::factory()->create();
    $this->actingAs($other)->postJson('/api/v1/notifications/'.$id.'/read')->assertStatus(404);

    $this->actingAs($this->owner)->patchJson('/api/v1/me/notification-preferences', ['email_billing' => false, 'in_app' => false])
        ->assertOk()
        ->assertJsonPath('data.email_billing', false)
        ->assertJsonPath('data.in_app', false)
        ->assertJsonPath('data.email_security', true);
});

it('returns the dashboard summary (APP-1)', function () {
    Project::factory()->create(['organization_id' => $this->organization->id]);

    $this->actingAs($this->owner)->getJson($this->base.'/dashboard')
        ->assertOk()
        ->assertJsonPath('data.stats.projects', 1)
        ->assertJsonPath('data.plan.key', 'business')
        ->assertJsonCount(1, 'data.recent_projects');
});

it('updates the profile (APP-1)', function () {
    $this->actingAs($this->owner)->patchJson('/api/v1/me', ['name' => 'New Name'])
        ->assertOk()
        ->assertJsonPath('data.name', 'New Name');
});
