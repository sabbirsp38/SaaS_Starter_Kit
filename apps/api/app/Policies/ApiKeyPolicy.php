<?php

namespace App\Policies;

use App\Models\ApiKey;
use App\Models\Organization;
use App\Models\User;
use App\Support\Permissions;

class ApiKeyPolicy
{
    public function viewAny(User $user, Organization $organization): bool
    {
        return Permissions::roleHas($organization->roleFor($user), 'api_keys.manage');
    }

    public function create(User $user, Organization $organization): bool
    {
        return $this->viewAny($user, $organization);
    }

    public function delete(User $user, ApiKey $apiKey): bool
    {
        return $apiKey->organization !== null && $this->viewAny($user, $apiKey->organization);
    }
}
