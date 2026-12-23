<?php

use App\Models\Invitation;
use App\Models\Membership;
use App\Models\Organization;
use App\Models\User;
use App\Notifications\InvitationNotification;
use Illuminate\Support\Facades\Notification;

it('creates organizations with unique slugs and makes the creator owner (ORG-1)', function () {
    $user = User::factory()->create();

    $first = $this->actingAs($user)->postJson('/api/v1/organizations', ['name' => 'My Company'])
        ->assertCreated()
        ->assertJsonPath('data.slug', 'my-company')
        ->assertJsonPath('data.role', 'owner');

    $second = $this->actingAs($user)->postJson('/api/v1/organizations', ['name' => 'My Company'])
        ->assertCreated();

    expect($second->json('data.slug'))->toBe('my-company-2');

    $this->actingAs($user)->postJson('/api/v1/organizations', ['name' => 'Other', 'slug' => 'my-company'])
        ->assertStatus(422)
        ->assertJsonPath('error.code', 'validation_failed');

    $this->actingAs($user)->postJson('/api/v1/organizations', ['name' => 'Reserved', 'slug' => 'admin'])
        ->assertStatus(422);

    expect(Membership::query()->where('organization_id', $first->json('data.id'))->where('user_id', $user->id)->value('role'))->toBe('owner');
});

it('renames and switches organizations (ORG-1)', function () {
    $owner = User::factory()->create();
    $organization = organizationOwnedBy($owner);

    $this->actingAs($owner)->patchJson('/api/v1/organizations/'.$organization->slug, ['name' => 'Renamed'])
        ->assertOk()
        ->assertJsonPath('data.name', 'Renamed');

    $this->actingAs($owner)->postJson('/api/v1/organizations/'.$organization->slug.'/switch')
        ->assertOk()
        ->assertJsonPath('data.id', $organization->id);

    $this->actingAs($owner)->getJson('/api/v1/organizations')
        ->assertOk()
        ->assertJsonCount(1, 'data');
});

it('invites members, and invitations expire after 7 days, can be resent and revoked (ORG-2)', function () {
    Notification::fake();
    $owner = User::factory()->create();
    $organization = organizationOwnedBy($owner, ['plan_key' => 'pro']);

    $invitation = $this->actingAs($owner)->postJson('/api/v1/organizations/'.$organization->slug.'/invitations', [
        'email' => 'invitee@example.com',
        'role' => 'member',
    ])->assertCreated()->json('data');

    $record = Invitation::query()->findOrFail($invitation['id']);
    expect($record->expires_at->diffInDays(now(), true))->toBeGreaterThan(6.9);
    Notification::assertSentOnDemand(InvitationNotification::class);

    $oldHash = $record->token_hash;
    $this->actingAs($owner)->postJson('/api/v1/organizations/'.$organization->slug.'/invitations/'.$record->id.'/resend')->assertOk();
    expect($record->fresh()->token_hash)->not->toBe($oldHash);

    $this->actingAs($owner)->deleteJson('/api/v1/organizations/'.$organization->slug.'/invitations/'.$record->id)->assertOk();
    expect($record->fresh()->status())->toBe('revoked');
});

it('respects the seat limit when inviting (ORG-2, BIL-4)', function () {
    $owner = User::factory()->create();
    $organization = organizationOwnedBy($owner);
    addMember($organization, User::factory()->create());

    $this->actingAs($owner)->postJson('/api/v1/organizations/'.$organization->slug.'/invitations', [
        'email' => 'third@example.com',
        'role' => 'member',
    ])->assertStatus(402)->assertJsonPath('error.code', 'plan_limit');
});

it('accepts an invitation only for the invited email and rejects expired invitations (ORG-2)', function () {
    Notification::fake();
    $owner = User::factory()->create();
    $organization = organizationOwnedBy($owner, ['plan_key' => 'pro']);
    $invitee = User::factory()->create(['email' => 'invitee@example.com']);
    $stranger = User::factory()->create(['email' => 'stranger@example.com']);

    $this->actingAs($owner)->postJson('/api/v1/organizations/'.$organization->slug.'/invitations', [
        'email' => 'invitee@example.com',
        'role' => 'admin',
    ])->assertCreated();

    $token = null;
    Notification::assertSentTo($invitee, InvitationNotification::class, function ($notification) use (&$token) {
        $token = $notification->token;

        return true;
    });

    $this->getJson('/api/v1/invitations/'.$token)->assertOk()->assertJsonPath('data.organization.slug', $organization->slug);

    $this->actingAs($stranger)->postJson('/api/v1/invitations/'.$token.'/accept')
        ->assertStatus(403)
        ->assertJsonPath('error.code', 'invitation_email_mismatch');

    $this->actingAs($invitee)->postJson('/api/v1/invitations/'.$token.'/accept')
        ->assertOk()
        ->assertJsonPath('data.organization.slug', $organization->slug);

    expect($organization->roleFor($invitee))->toBe('admin');

    $this->actingAs($invitee)->postJson('/api/v1/invitations/'.$token.'/accept')->assertStatus(422);

    $expiredToken = 'expired-token';
    Invitation::query()->create([
        'organization_id' => $organization->id,
        'email' => $stranger->email,
        'role' => 'member',
        'token_hash' => hash('sha256', $expiredToken),
        'expires_at' => now()->subDay(),
    ]);

    $this->actingAs($stranger)->postJson('/api/v1/invitations/'.$expiredToken.'/accept')
        ->assertStatus(422)
        ->assertJsonPath('error.code', 'invitation_expired');
});

it('changes roles, removes members and keeps exactly one owner (ORG-3)', function () {
    $owner = User::factory()->create();
    $organization = organizationOwnedBy($owner);
    $admin = User::factory()->create();
    $member = User::factory()->create();
    $adminMembership = addMember($organization, $admin, Membership::ROLE_ADMIN);
    $memberMembership = addMember($organization, $member);

    $this->actingAs($owner)->patchJson('/api/v1/organizations/'.$organization->slug.'/members/'.$memberMembership->id, ['role' => 'admin'])
        ->assertOk()
        ->assertJsonPath('data.role', 'admin');

    $this->actingAs($member)->patchJson('/api/v1/organizations/'.$organization->slug.'/members/'.$adminMembership->id, ['role' => 'member'])
        ->assertStatus(403);

    $ownerMembership = $organization->memberships()->where('user_id', $owner->id)->firstOrFail();

    $this->actingAs($owner)->patchJson('/api/v1/organizations/'.$organization->slug.'/members/'.$ownerMembership->id, ['role' => 'member'])
        ->assertStatus(403);

    $this->actingAs($owner)->patchJson('/api/v1/organizations/'.$organization->slug.'/members/'.$memberMembership->id, ['role' => 'owner'])
        ->assertStatus(422);

    $this->actingAs($owner)->deleteJson('/api/v1/organizations/'.$organization->slug.'/members/'.$ownerMembership->id)
        ->assertStatus(422)
        ->assertJsonPath('error.code', 'owner_cannot_leave');

    $this->actingAs($owner)->deleteJson('/api/v1/organizations/'.$organization->slug.'/members/me')
        ->assertStatus(422);

    // The member was promoted to admin above, and admins cannot remove other admins.
    $this->actingAs($admin)->deleteJson('/api/v1/organizations/'.$organization->slug.'/members/'.$memberMembership->id)->assertStatus(403);

    $this->actingAs($owner)->deleteJson('/api/v1/organizations/'.$organization->slug.'/members/'.$memberMembership->id)->assertOk();
    expect($organization->memberships()->where('user_id', $member->id)->exists())->toBeFalse();

    expect($organization->memberships()->where('role', 'owner')->count())->toBe(1);
});

it('transfers ownership and demotes the previous owner to admin (ORG-3)', function () {
    $owner = User::factory()->create();
    $organization = organizationOwnedBy($owner);
    $member = User::factory()->create();
    $membership = addMember($organization, $member);
    $admin = User::factory()->create();
    addMember($organization, $admin, Membership::ROLE_ADMIN);

    $this->actingAs($admin)->postJson('/api/v1/organizations/'.$organization->slug.'/members/'.$membership->id.'/transfer-ownership')
        ->assertStatus(403);

    $this->actingAs($owner)->postJson('/api/v1/organizations/'.$organization->slug.'/members/'.$membership->id.'/transfer-ownership')
        ->assertOk()
        ->assertJsonPath('data.role', 'owner');

    $organization->refresh();
    expect($organization->owner_id)->toBe($member->id);
    expect($organization->roleFor($owner))->toBe('admin');
    expect($organization->memberships()->where('role', 'owner')->count())->toBe(1);
});

it('allows only the owner to delete the organization', function () {
    $owner = User::factory()->create();
    $organization = organizationOwnedBy($owner);
    $admin = User::factory()->create();
    addMember($organization, $admin, Membership::ROLE_ADMIN);

    $this->actingAs($admin)->deleteJson('/api/v1/organizations/'.$organization->slug, ['confirmation' => $organization->slug])
        ->assertStatus(403);

    $this->actingAs($owner)->deleteJson('/api/v1/organizations/'.$organization->slug, ['confirmation' => $organization->slug])
        ->assertOk();

    expect(Organization::query()->find($organization->id))->toBeNull();
});

it('prevents members from managing members and invitations', function () {
    $owner = User::factory()->create();
    $organization = organizationOwnedBy($owner, ['plan_key' => 'pro']);
    $member = User::factory()->create();
    addMember($organization, $member);

    $this->actingAs($member)->postJson('/api/v1/organizations/'.$organization->slug.'/invitations', ['email' => 'x@example.com', 'role' => 'member'])
        ->assertStatus(403);

    $this->actingAs($member)->patchJson('/api/v1/organizations/'.$organization->slug, ['name' => 'Hacked'])
        ->assertStatus(403);

    $this->actingAs($member)->getJson('/api/v1/organizations/'.$organization->slug.'/members')->assertOk();
});
