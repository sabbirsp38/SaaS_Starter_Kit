<?php

namespace App\Support;

use App\Models\Membership;

class Permissions
{
    /**
     * Permissions granted to each organization role (section 4).
     *
     * @var array<string, array<int, string>>
     */
    public const ROLE_PERMISSIONS = [
        Membership::ROLE_OWNER => [
            'organization.view',
            'organization.update',
            'organization.delete',
            'organization.transfer_ownership',
            'members.view',
            'members.manage',
            'invitations.manage',
            'billing.view',
            'billing.manage',
            'api_keys.manage',
            'projects.view',
            'projects.create',
            'projects.update',
            'projects.delete',
        ],
        Membership::ROLE_ADMIN => [
            'organization.view',
            'organization.update',
            'members.view',
            'members.manage',
            'invitations.manage',
            'api_keys.manage',
            'projects.view',
            'projects.create',
            'projects.update',
            'projects.delete',
        ],
        Membership::ROLE_MEMBER => [
            'organization.view',
            'members.view',
            'projects.view',
            'projects.create',
            'projects.update',
        ],
    ];

    /**
     * @return array<int, string>
     */
    public static function forRole(?string $role): array
    {
        return self::ROLE_PERMISSIONS[$role ?? ''] ?? [];
    }

    public static function roleHas(?string $role, string $permission): bool
    {
        return in_array($permission, self::forRole($role), true);
    }
}
