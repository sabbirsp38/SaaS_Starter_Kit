<?php

namespace App\Services\Auth;

use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

class RecoveryCodes
{
    /**
     * Generate recovery codes, store only their hashes, and return the plain codes once.
     *
     * @return array<int, string>
     */
    public function regenerate(User $user): array
    {
        $plain = [];
        $hashes = [];

        for ($i = 0; $i < 8; $i++) {
            $code = strtolower(Str::random(5).'-'.Str::random(5));
            $plain[] = $code;
            $hashes[] = Hash::make($code);
        }

        $user->forceFill(['two_factor_recovery_codes' => json_encode($hashes)])->save();

        return $plain;
    }

    public function consume(User $user, string $code): bool
    {
        $code = strtolower(trim($code));
        $hashes = json_decode((string) $user->two_factor_recovery_codes, true);

        if (! is_array($hashes)) {
            return false;
        }

        foreach ($hashes as $index => $hash) {
            if (is_string($hash) && Hash::check($code, $hash)) {
                unset($hashes[$index]);
                $user->forceFill([
                    'two_factor_recovery_codes' => json_encode(array_values($hashes)),
                ])->save();

                return true;
            }
        }

        return false;
    }
}
