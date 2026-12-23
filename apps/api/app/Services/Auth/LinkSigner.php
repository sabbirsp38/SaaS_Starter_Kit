<?php

namespace App\Services\Auth;

class LinkSigner
{
    public function sign(string $purpose, string $subject, int $expires): string
    {
        return hash_hmac('sha256', $purpose.'|'.$subject.'|'.$expires, (string) config('app.key'));
    }

    public function valid(string $purpose, string $subject, mixed $expires, mixed $signature): bool
    {
        if (! is_numeric($expires) || ! is_string($signature) || $signature === '') {
            return false;
        }

        if ((int) $expires < time()) {
            return false;
        }

        return hash_equals($this->sign($purpose, $subject, (int) $expires), $signature);
    }
}
