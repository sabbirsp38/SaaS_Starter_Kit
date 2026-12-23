<?php

namespace App\Policies;

use App\Models\Membership;
use App\Models\User;
use App\Support\Permissions;

class MembershipPolicy
{
    public function update(User $user, Membership $membership): bool
    {
        $organization = $membership->organization;
        if ($organization === null || ! Permissions::roleHas($organization->roleFor($user), 'members.manage')) {
            return false;
        }

        // Nobody changes the owner's role except through an ownership transfer.
        if ($membership->role === Membership::ROLE_OWNER) {
            return false;
        }

        $actorRole = $organization->roleFor($user);

        // Admins cannot change other admins.
        return $actorRole === Membership::ROLE_OWNER || $membership->role === Membership::ROLE_MEMBER;
    }

    public function delete(User $user, Membership $membership): bool
    {
        if ($membership->role === Membership::ROLE_OWNER) {
            return false;
        }

        if ($membership->user_id === $user->id) {
            return true;
        }

        return $this->update($user, $membership);
    }
}
