<?php

namespace App\Policies;

use App\Models\ApiKey;
use App\Models\Membership;
use App\Models\Organization;
use App\Models\Project;
use App\Models\User;
use App\Support\Permissions;

class ProjectPolicy
{
    public function viewAny(User $user, Organization $organization): bool
    {
        return $this->allows($user, $organization, 'projects.view');
    }

    public function view(User $user, Project $project): bool
    {
        return $project->organization !== null && $this->allows($user, $project->organization, 'projects.view');
    }

    public function create(User $user, Organization $organization): bool
    {
        return $this->allows($user, $organization, 'projects.create');
    }

    public function update(User $user, Project $project): bool
    {
        return $project->organization !== null && $this->allows($user, $project->organization, 'projects.update');
    }

    public function delete(User $user, Project $project): bool
    {
        if ($project->organization === null) {
            return false;
        }

        $role = $project->organization->roleFor($user);

        if (in_array($role, [Membership::ROLE_OWNER, Membership::ROLE_ADMIN], true)) {
            return Permissions::roleHas($role, 'projects.delete');
        }

        // Members may delete projects they created.
        return $role === Membership::ROLE_MEMBER && $project->created_by === $user->id;
    }

    public function apiKeyAllows(?ApiKey $apiKey, string $scope, Organization $organization): bool
    {
        return $apiKey !== null
            && $apiKey->organization_id === $organization->id
            && $apiKey->revoked_at === null
            && $apiKey->hasScope($scope);
    }

    private function allows(User $user, Organization $organization, string $permission): bool
    {
        return Permissions::roleHas($organization->roleFor($user), $permission);
    }
}
