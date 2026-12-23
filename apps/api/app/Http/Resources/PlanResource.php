<?php

namespace App\Http\Resources;

use App\Models\Plan;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Plan */
class PlanResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'key' => $this->key,
            'name' => $this->name,
            'description' => $this->description,
            'currency' => config('plans.currency', 'usd'),
            'prices' => $this->prices,
            'limits' => $this->limits,
            'features' => $this->features,
            'sort_order' => $this->sort_order,
        ];
    }
}
