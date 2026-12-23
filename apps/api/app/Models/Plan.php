<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;

/**
 * @property string $key
 * @property string $name
 * @property array<string, string|null> $stripe_price_ids
 * @property array<string, int> $prices
 * @property array<string, int|null> $limits
 * @property list<string> $features
 * @property int $sort_order
 * @property bool $is_active
 */
class Plan extends Model
{
    use HasUlids;

    protected $fillable = [
        'key',
        'name',
        'description',
        'stripe_price_ids',
        'prices',
        'limits',
        'features',
        'sort_order',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'stripe_price_ids' => 'array',
            'prices' => 'array',
            'limits' => 'array',
            'features' => 'array',
            'is_active' => 'boolean',
        ];
    }

    public function limit(string $name): ?int
    {
        $value = $this->limits[$name] ?? null;

        return $value === null ? null : (int) $value;
    }

    public function hasFeature(string $name): bool
    {
        return in_array($name, $this->features ?? [], true);
    }

    public function stripePriceId(string $interval): ?string
    {
        $price = $this->stripe_price_ids[$interval] ?? null;

        return is_string($price) && $price !== '' ? $price : null;
    }
}
