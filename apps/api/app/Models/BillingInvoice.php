<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property Carbon|null $issued_at
 * @property-read Organization|null $organization
 */
class BillingInvoice extends Model
{
    use HasUlids;

    protected $fillable = [
        'organization_id',
        'provider_invoice_id',
        'number',
        'amount_paid',
        'currency',
        'status',
        'hosted_invoice_url',
        'issued_at',
    ];

    protected function casts(): array
    {
        return [
            'issued_at' => 'datetime',
            'amount_paid' => 'integer',
        ];
    }

    /** @return BelongsTo<Organization, $this> */
    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }
}
