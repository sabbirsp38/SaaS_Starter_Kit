<?php

namespace App\Http\Resources;

use App\Models\Invitation;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Invitation */
class InvitationResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'email' => $this->email,
            'role' => $this->role,
            'status' => $this->status(),
            'expires_at' => $this->expires_at->toIso8601String(),
            'invited_by' => $this->whenLoaded('inviter', fn () => $this->inviter?->name),
            'organization' => $this->whenLoaded('organization', fn () => [
                'name' => $this->organization->name,
                'slug' => $this->organization->slug,
            ]),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
