<?php

namespace Database\Seeders;

use App\Actions\Organizations\CreateOrganization;
use App\Models\Membership;
use App\Models\Project;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call(PlanSeeder::class);

        $password = Hash::make(config('app.seed_password', 'Password123!'));

        $admin = User::query()->updateOrCreate(
            ['email' => 'admin@example.com'],
            [
                'name' => 'Super Admin',
                'password' => $password,
                'email_verified_at' => now(),
                'is_super_admin' => true,
            ],
        );

        $owner = User::query()->updateOrCreate(
            ['email' => 'owner@example.com'],
            ['name' => 'Olivia Owner', 'password' => $password, 'email_verified_at' => now()],
        );

        $member = User::query()->updateOrCreate(
            ['email' => 'member@example.com'],
            ['name' => 'Marcus Member', 'password' => $password, 'email_verified_at' => now()],
        );

        $adminMember = User::query()->updateOrCreate(
            ['email' => 'team-admin@example.com'],
            ['name' => 'Amara Admin', 'password' => $password, 'email_verified_at' => now()],
        );

        $create = app(CreateOrganization::class);

        if (! $admin->organizations()->exists()) {
            $create->handle($admin, 'Platform');
        }

        $acme = $owner->organizations()->where('slug', 'acme')->first() ?? $create->handle($owner, 'Acme Inc', 'acme');

        $acme->memberships()->firstOrCreate(['user_id' => $member->id], ['role' => Membership::ROLE_MEMBER]);
        $acme->memberships()->firstOrCreate(['user_id' => $adminMember->id], ['role' => Membership::ROLE_ADMIN]);

        if ($acme->projects()->doesntExist()) {
            foreach ([
                ['Website redesign', 'Refresh the marketing site and pricing page.', 'active'],
                ['Mobile onboarding', 'Improve the first-run experience.', 'active'],
                ['Data export', 'Allow customers to export their data.', 'completed'],
            ] as [$name, $description, $status]) {
                Project::query()->create([
                    'organization_id' => $acme->id,
                    'name' => $name,
                    'description' => $description,
                    'status' => $status,
                    'created_by' => $owner->id,
                ]);
            }
        }

        if (! $member->organizations()->where('owner_id', $member->id)->exists()) {
            $create->handle($member, 'Marcus Studio');
        }
    }
}
