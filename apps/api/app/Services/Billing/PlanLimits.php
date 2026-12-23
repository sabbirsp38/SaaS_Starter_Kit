<?php

namespace App\Services\Billing;

use App\Exceptions\ApiException;
use App\Models\Organization;
use App\Models\Plan;

class PlanLimits
{
    public function planFor(Organization $organization): Plan
    {
        $plan = Plan::query()->where('key', $organization->plan_key)->first()
            ?? Plan::query()->where('key', config('plans.default', 'free'))->first();

        if ($plan === null) {
            throw ApiException::make('plan_unavailable', 'No billing plan is configured.', 500);
        }

        return $plan;
    }

    /**
     * Enforce a numeric limit from the organization's plan (BIL-4).
     * A null limit means unlimited.
     */
    public function ensureWithinLimit(Organization $organization, string $limit, int $currentUsage, int $adding = 1): void
    {
        $plan = $this->planFor($organization);
        $max = $plan->limit($limit);

        if ($max !== null && $currentUsage + $adding > $max) {
            throw ApiException::planLimit(sprintf(
                'Your %s plan allows up to %d %s. Upgrade your plan to add more.',
                $plan->name,
                $max,
                str_replace('_', ' ', $limit),
            ));
        }
    }

    public function ensureFeature(Organization $organization, string $feature): void
    {
        $plan = $this->planFor($organization);

        if (! $plan->hasFeature($feature)) {
            throw ApiException::planLimit(sprintf(
                'The %s feature is not included in your %s plan. Upgrade your plan to use it.',
                str_replace('_', ' ', $feature),
                $plan->name,
            ));
        }
    }

    public function seatsUsed(Organization $organization): int
    {
        $members = $organization->memberships()->count();
        $pending = $organization->invitations()
            ->whereNull('accepted_at')
            ->whereNull('revoked_at')
            ->where('expires_at', '>', now())
            ->count();

        return $members + $pending;
    }
}
