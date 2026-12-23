<?php

namespace App\Actions\Auth;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class SessionManager
{
    public function login(Request $request, User $user, bool $remember = false): void
    {
        Auth::guard('web')->login($user, $remember);
        $request->session()->regenerate();
        $request->session()->put('session_registered', true);
        $request->session()->put('session_public_id', bin2hex(random_bytes(16)));
        $request->session()->forget(['two_factor_user_id', 'two_factor_remember', 'oauth_link']);
    }

    public function logout(Request $request): void
    {
        Auth::guard('web')->logout();
        Auth::guard('sanctum')->forgetUser();
        Auth::forgetGuards();
        $request->session()->invalidate();
        $request->session()->regenerateToken();
        $request->setUserResolver(fn () => null);
    }

    /**
     * Delete every stored session for a user, optionally keeping one (AUTH-2, AUTH-5).
     */
    public function revokeAll(User $user, ?string $exceptSessionId = null): int
    {
        return DB::table('sessions')
            ->where('user_id', $user->id)
            ->when($exceptSessionId, fn ($query) => $query->where('id', '!=', $exceptSessionId))
            ->delete();
    }
}
