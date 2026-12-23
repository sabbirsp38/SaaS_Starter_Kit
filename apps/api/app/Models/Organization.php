<?php

namespace App\Models;

use Database\Factories\OrganizationFactory;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Laravel\Cashier\Billable;

/**
 * @property string $id
 * @property string $name
 * @property string $slug
 * @property string|null $owner_id
 * @property string $plan_key
 * @property string|null $billing_interval
 * @property string|null $pending_plan_key
 * @property string|null $pending_billing_interval
 * @property Carbon|null $pending_change_at
 * @property string|null $subscription_status
 * @property Carbon|null $subscription_ends_at
 * @property Carbon|null $current_period_ends_at
 * @property Carbon|null $suspended_at
 * @property string|null $pm_type
 * @property string|null $pm_last_four
 * @property-read User|null $owner
 * @property-read Collection<int, Membership> $memberships
 */
class Organization extends Model
{
    /** @use HasFactory<OrganizationFactory> */
    use Billable, HasFactory, HasUlids;

    protected $fillable = [
        'name',
        'slug',
        'owner_id',
        'stripe_id',
        'billing_email',
        'plan_key',
        'billing_interval',
        'pending_plan_key',
        'pending_billing_interval',
        'pending_change_at',
        'subscription_status',
        'subscription_ends_at',
        'current_period_ends_at',
        'suspended_at',
    ];

    protected function casts(): array
    {
        return [
            'trial_ends_at' => 'datetime',
            'pending_change_at' => 'datetime',
            'subscription_ends_at' => 'datetime',
            'current_period_ends_at' => 'datetime',
            'suspended_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id');
    }

    /** @return HasMany<Membership, $this> */
    public function memberships(): HasMany
    {
        return $this->hasMany(Membership::class);
    }

    /** @return BelongsToMany<User, $this> */
    public function members(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'memberships')
            ->withPivot(['id', 'role'])
            ->withTimestamps();
    }

    /** @return HasMany<Invitation, $this> */
    public function invitations(): HasMany
    {
        return $this->hasMany(Invitation::class);
    }

    /** @return HasMany<Project, $this> */
    public function projects(): HasMany
    {
        return $this->hasMany(Project::class);
    }

    /** @return HasMany<ApiKey, $this> */
    public function apiKeys(): HasMany
    {
        return $this->hasMany(ApiKey::class);
    }

    /** @return HasMany<BillingInvoice, $this> */
    public function billingInvoices(): HasMany
    {
        return $this->hasMany(BillingInvoice::class);
    }

    /** @return BelongsTo<Plan, $this> */
    public function plan(): BelongsTo
    {
        return $this->belongsTo(Plan::class, 'plan_key', 'key');
    }

    public function roleFor(User $user): ?string
    {
        return $this->memberships()->where('user_id', $user->id)->value('role');
    }

    public function isSuspended(): bool
    {
        return $this->suspended_at !== null;
    }

    public function stripeName(): ?string
    {
        return $this->name;
    }

    public function stripeEmail(): ?string
    {
        return $this->billing_email ?: $this->owner?->email;
    }
}
