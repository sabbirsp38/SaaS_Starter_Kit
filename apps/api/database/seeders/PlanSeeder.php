<?php

namespace Database\Seeders;

use App\Models\Plan;
use Illuminate\Database\Seeder;

class PlanSeeder extends Seeder
{
    public function run(): void
    {
        foreach (config('plans.plans') as $key => $plan) {
            $existing = Plan::query()->where('key', $key)->first();

            $priceIds = $plan['stripe_price_ids'];
            if ($existing !== null) {
                foreach ($priceIds as $interval => $id) {
                    if (blank($id) && filled($existing->stripe_price_ids[$interval] ?? null)) {
                        $priceIds[$interval] = $existing->stripe_price_ids[$interval];
                    }
                }
            }

            Plan::query()->updateOrCreate(
                ['key' => $key],
                [
                    'name' => $plan['name'],
                    'description' => $plan['description'],
                    'stripe_price_ids' => $priceIds,
                    'prices' => $existing !== null ? $existing->prices : $plan['prices'],
                    'limits' => $existing !== null ? $existing->limits : $plan['limits'],
                    'features' => $existing !== null ? $existing->features : $plan['features'],
                    'sort_order' => $plan['sort_order'],
                    'is_active' => $existing !== null ? $existing->is_active : true,
                ],
            );
        }
    }
}
