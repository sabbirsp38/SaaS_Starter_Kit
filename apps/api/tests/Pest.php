<?php

use App\Models\Membership;
use App\Models\Organization;
use App\Models\User;
use Database\Seeders\PlanSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

pest()->extend(TestCase::class)
    ->use(RefreshDatabase::class)
    ->beforeEach(function () {
        $this->seed(PlanSeeder::class);
        $this->withHeader('Referer', 'http://localhost:3000');
        $this->withHeader('Origin', 'http://localhost:3000');
        $this->withHeader('Accept', 'application/json');
        $this->withCredentials();
    })
    ->in('Feature');

pest()->extend(TestCase::class)->in('Unit');

/**
 * Create an organization owned by a user.
 */
function organizationOwnedBy(User $owner, array $attributes = []): Organization
{
    return Organization::factory()->create(array_merge(['owner_id' => $owner->id], $attributes));
}

function addMember(Organization $organization, User $user, string $role = Membership::ROLE_MEMBER): Membership
{
    return $organization->memberships()->create([
        'user_id' => $user->id,
        'role' => $role,
    ]);
}
