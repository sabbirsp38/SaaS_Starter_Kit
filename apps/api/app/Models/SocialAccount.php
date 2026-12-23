<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property string $provider
 * @property string|null $email
 * @property-read User|null $user
 */
class SocialAccount extends Model
{
    use HasUlids;

    protected $fillable = ['user_id', 'provider', 'provider_id', 'email'];

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
