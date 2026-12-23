<?php

namespace App\Actions\Organizations;

use App\Models\Membership;
use App\Models\Organization;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class CreateOrganization
{
    public function __construct(private readonly AuditLogger $audit) {}

    /**
     * Create an organization with a unique slug; the creator becomes Owner (ORG-1).
     */
    public function handle(User $user, string $name, ?string $slug = null): Organization
    {
        return DB::transaction(function () use ($user, $name, $slug) {
            $organization = Organization::query()->create([
                'name' => $name,
                'slug' => $this->uniqueSlug($slug ?: $name),
                'owner_id' => $user->id,
                'billing_email' => $user->email,
                'plan_key' => config('plans.default', 'free'),
                'subscription_status' => 'active',
            ]);

            $organization->memberships()->create([
                'user_id' => $user->id,
                'role' => Membership::ROLE_OWNER,
            ]);

            $this->audit->record('organization.created', $organization, $organization->id, ['name' => $name], $user);

            return $organization;
        });
    }

    public function uniqueSlug(string $source, ?string $ignoreId = null): string
    {
        $base = Str::slug($source);
        if ($base === '') {
            $base = 'organization';
        }
        $base = Str::limit($base, 60, '');
        $slug = $base;
        $i = 2;

        while (Organization::query()
            ->where('slug', $slug)
            ->when($ignoreId, fn ($query) => $query->where('id', '!=', $ignoreId))
            ->exists() || in_array($slug, $this->reserved(), true)) {
            $slug = $base.'-'.$i;
            $i++;
        }

        return $slug;
    }

    /**
     * @return array<int, string>
     */
    public function reserved(): array
    {
        return [
            'account', 'admin', 'api', 'login', 'register', 'pricing', 'terms', 'privacy',
            'invite', 'forgot-password', 'reset-password', 'verify-email', 'auth', 'billing',
            'health', 'docs', 'settings', 'dashboard', 'organizations', 'logout', 'sitemap.xml',
        ];
    }
}
