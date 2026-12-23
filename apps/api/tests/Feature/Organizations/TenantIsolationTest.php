<?php

use App\Models\ApiKey;
use App\Models\Invitation;
use App\Models\Membership;
use App\Models\Project;
use App\Models\User;
use Illuminate\Support\Str;

/**
 * ORG-4: cross-tenant access returns 404. Every tenant resource has a test.
 */
beforeEach(function () {
    $this->outsider = User::factory()->create();
    $this->outsiderOrg = organizationOwnedBy($this->outsider, ['plan_key' => 'business']);

    $this->victimOwner = User::factory()->create();
    $this->victimOrg = organizationOwnedBy($this->victimOwner, ['plan_key' => 'business']);

    $this->victimMember = User::factory()->create();
    $this->victimMembership = addMember($this->victimOrg, $this->victimMember);

    $this->victimProject = Project::factory()->create(['organization_id' => $this->victimOrg->id, 'name' => 'Secret project']);

    $this->victimInvitation = Invitation::query()->create([
        'organization_id' => $this->victimOrg->id,
        'email' => 'pending@example.com',
        'role' => Membership::ROLE_MEMBER,
        'token_hash' => hash('sha256', 'victim-token'),
        'expires_at' => now()->addDays(7),
    ]);

    $this->victimKey = ApiKey::query()->create([
        'organization_id' => $this->victimOrg->id,
        'name' => 'Victim key',
        'prefix' => 'sk_victim',
        'key_hash' => hash('sha256', 'sk_victim_secret'),
        'scopes' => ['projects:read'],
    ]);
});

dataset('organization routes', [
    'show organization' => ['GET', '/api/v1/organizations/{org}'],
    'update organization' => ['PATCH', '/api/v1/organizations/{org}'],
    'delete organization' => ['DELETE', '/api/v1/organizations/{org}'],
    'switch organization' => ['POST', '/api/v1/organizations/{org}/switch'],
    'dashboard' => ['GET', '/api/v1/organizations/{org}/dashboard'],
    'list members' => ['GET', '/api/v1/organizations/{org}/members'],
    'leave organization' => ['DELETE', '/api/v1/organizations/{org}/members/me'],
    'list invitations' => ['GET', '/api/v1/organizations/{org}/invitations'],
    'create invitation' => ['POST', '/api/v1/organizations/{org}/invitations'],
    'billing overview' => ['GET', '/api/v1/organizations/{org}/billing'],
    'billing checkout' => ['POST', '/api/v1/organizations/{org}/billing/checkout'],
    'billing portal' => ['POST', '/api/v1/organizations/{org}/billing/portal'],
    'billing invoices' => ['GET', '/api/v1/organizations/{org}/billing/invoices'],
    'billing change' => ['POST', '/api/v1/organizations/{org}/billing/change'],
    'billing cancel' => ['POST', '/api/v1/organizations/{org}/billing/cancel'],
    'billing resume' => ['POST', '/api/v1/organizations/{org}/billing/resume'],
    'list api keys' => ['GET', '/api/v1/organizations/{org}/api-keys'],
    'create api key' => ['POST', '/api/v1/organizations/{org}/api-keys'],
    'list projects' => ['GET', '/api/v1/organizations/{org}/projects'],
    'create project' => ['POST', '/api/v1/organizations/{org}/projects'],
]);

it('returns 404 for another organization (ORG-4)', function (string $method, string $uri) {
    $uri = str_replace(['{org}'], [$this->victimOrg->slug], $uri);

    $this->actingAs($this->outsider)
        ->json($method, $uri, ['name' => 'Changed', 'email' => 'a@example.com', 'role' => 'member', 'plan' => 'pro', 'interval' => 'monthly', 'scopes' => ['projects:read'], 'confirmation' => $this->victimOrg->slug])
        ->assertStatus(404)
        ->assertJsonPath('error.code', 'not_found');
})->with('organization routes');

it('returns 404 for another organization addressed by id (ORG-4)', function () {
    $this->actingAs($this->outsider)->getJson('/api/v1/organizations/'.$this->victimOrg->id)->assertStatus(404);
    $this->actingAs($this->outsider)->getJson('/api/v1/organizations/'.$this->victimOrg->id.'/projects')->assertStatus(404);
});

it('returns 404 when accessing another tenant\'s project through the attacker\'s own organization (ORG-4)', function () {
    $base = '/api/v1/organizations/'.$this->outsiderOrg->slug.'/projects/'.$this->victimProject->id;

    $this->actingAs($this->outsider)->getJson($base)->assertStatus(404);
    $this->actingAs($this->outsider)->patchJson($base, ['name' => 'Stolen'])->assertStatus(404);
    $this->actingAs($this->outsider)->deleteJson($base)->assertStatus(404);

    expect($this->victimProject->fresh()->name)->toBe('Secret project');

    $list = $this->actingAs($this->outsider)->getJson('/api/v1/organizations/'.$this->outsiderOrg->slug.'/projects?search=Secret')->assertOk();
    expect($list->json('data'))->toBe([]);
});

it('returns 404 for another tenant\'s project through that tenant\'s URL (ORG-4)', function () {
    $base = '/api/v1/organizations/'.$this->victimOrg->slug.'/projects/'.$this->victimProject->id;

    $this->actingAs($this->outsider)->getJson($base)->assertStatus(404);
    $this->actingAs($this->outsider)->patchJson($base, ['name' => 'Stolen'])->assertStatus(404);
    $this->actingAs($this->outsider)->deleteJson($base)->assertStatus(404);
});

it('returns 404 for another tenant\'s members (ORG-4)', function () {
    $direct = '/api/v1/organizations/'.$this->victimOrg->slug.'/members/'.$this->victimMembership->id;
    $throughOwn = '/api/v1/organizations/'.$this->outsiderOrg->slug.'/members/'.$this->victimMembership->id;

    $this->actingAs($this->outsider)->patchJson($direct, ['role' => 'admin'])->assertStatus(404);
    $this->actingAs($this->outsider)->deleteJson($direct)->assertStatus(404);
    $this->actingAs($this->outsider)->postJson($direct.'/transfer-ownership')->assertStatus(404);

    $this->actingAs($this->outsider)->patchJson($throughOwn, ['role' => 'admin'])->assertStatus(404);
    $this->actingAs($this->outsider)->deleteJson($throughOwn)->assertStatus(404);
    $this->actingAs($this->outsider)->postJson($throughOwn.'/transfer-ownership')->assertStatus(404);

    expect($this->victimMembership->fresh()->role)->toBe('member');
});

it('returns 404 for another tenant\'s invitations (ORG-4)', function () {
    foreach ([$this->victimOrg->slug, $this->outsiderOrg->slug] as $slug) {
        $base = '/api/v1/organizations/'.$slug.'/invitations/'.$this->victimInvitation->id;
        $this->actingAs($this->outsider)->postJson($base.'/resend')->assertStatus(404);
        $this->actingAs($this->outsider)->deleteJson($base)->assertStatus(404);
    }

    expect($this->victimInvitation->fresh()->revoked_at)->toBeNull();
});

it('returns 404 for another tenant\'s API keys (ORG-4)', function () {
    foreach ([$this->victimOrg->slug, $this->outsiderOrg->slug] as $slug) {
        $this->actingAs($this->outsider)
            ->deleteJson('/api/v1/organizations/'.$slug.'/api-keys/'.$this->victimKey->id)
            ->assertStatus(404);
    }

    expect($this->victimKey->fresh()->revoked_at)->toBeNull();
});

it('prevents an API key from reading another organization (ORG-4, APP-2)', function () {
    $plain = 'sk_'.Str::random(48);
    ApiKey::query()->create([
        'organization_id' => $this->outsiderOrg->id,
        'name' => 'Outsider key',
        'prefix' => substr($plain, 0, 11),
        'key_hash' => hash('sha256', $plain),
        'scopes' => ['projects:read', 'projects:write'],
    ]);

    $this->withHeader('Authorization', 'Bearer '.$plain)
        ->getJson('/api/v1/organizations/'.$this->victimOrg->slug.'/projects')
        ->assertStatus(404);

    $this->withHeader('Authorization', 'Bearer '.$plain)
        ->getJson('/api/v1/organizations/'.$this->outsiderOrg->slug.'/projects')
        ->assertOk();
});

it('does not list other tenants in the organization list (ORG-4)', function () {
    $response = $this->actingAs($this->outsider)->getJson('/api/v1/organizations')->assertOk();
    $slugs = collect($response->json('data'))->pluck('slug');

    expect($slugs)->toContain($this->outsiderOrg->slug);
    expect($slugs)->not->toContain($this->victimOrg->slug);
});
