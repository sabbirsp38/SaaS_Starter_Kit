<?php

namespace App\Policies;

use App\Models\Membership;
use App\Models\Organization;
use App\Models\User;
use App\Support\Permissions;

class OrganizationPolicy
{
    public function view(User $user, Organization $organization): bool
    {
        return $this->allows($user, $organization, 'organization.view');
    }

    public function update(User $user, Organization $organization): bool
    {
        return $this->allows($user, $organization, 'organization.update');
    }

    public function delete(User $user, Organization $organization): bool
    {
        return $organization->owner_id === $user->id
            && $this->allows($user, $organization, 'organization.delete');
    }

    public function transferOwnership(User $user, Organization $organization): bool
    {
        return $organization->owner_id === $user->id
            && $this->allows($user, $organization, 'organization.transfer_ownership');
    }

    public function viewMembers(User $user, Organization $organization): bool
    {
        return $this->allows($user, $organization, 'members.view');
    }

    public function manageMembers(User $user, Organization $organization): bool
    {
        return $this->allows($user, $organization, 'members.manage');
    }

    public function manageInvitations(User $user, Organization $organization): bool
    {
        return $this->allows($user, $organization, 'invitations.manage');
    }

    public function viewBilling(User $user, Organization $organization): bool
    {
        return $organization->roleFor($user) === Membership::ROLE_OWNER
            && $this->allows($user, $organization, 'billing.view');
    }

    public function manageBilling(User $user, Organization $organization): bool
    {
        return $organization->roleFor($user) === Membership::ROLE_OWNER
            && $this->allows($user, $organization, 'billing.manage');
    }

    public function manageApiKeys(User $user, Organization $organization): bool
    {
        return $this->allows($user, $organization, 'api_keys.manage');
    }

    private function allows(User $user, Organization $organization, string $permission): bool
    {
        return Permissions::roleHas($organization->roleFor($user), $permission);
    }
}
