<?php

namespace App\Http\Resources;

use App\Models\Organization;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Organization */
class OrganizationResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'slug' => $this->slug,
            'owner_id' => $this->owner_id,
            'role' => $this->when(isset($this->pivot) || $this->resource->getAttribute('current_role') !== null, fn () => $this->pivot->role ?? $this->resource->getAttribute('current_role')),
            'plan_key' => $this->plan_key,
            'billing_interval' => $this->billing_interval,
            'subscription_status' => $this->subscription_status,
            'suspended_at' => $this->suspended_at?->toIso8601String(),
            'members_count' => $this->whenCounted('memberships'),
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
