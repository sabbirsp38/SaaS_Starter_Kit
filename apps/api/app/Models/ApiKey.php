<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property string $id
 * @property string $organization_id
 * @property list<string> $scopes
 * @property Carbon|null $last_used_at
 * @property Carbon|null $revoked_at
 * @property-read Organization|null $organization
 */
class ApiKey extends Model
{
    use HasUlids;

    public const SCOPES = ['projects:read', 'projects:write'];

    protected $fillable = [
        'organization_id',
        'created_by',
        'name',
        'prefix',
        'key_hash',
        'scopes',
        'last_used_at',
        'revoked_at',
    ];

    protected $hidden = ['key_hash'];

    protected function casts(): array
    {
        return [
            'scopes' => 'array',
            'last_used_at' => 'datetime',
            'revoked_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Organization, $this> */
    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    public function hasScope(string $scope): bool
    {
        return in_array($scope, $this->scopes ?? [], true);
    }
}
