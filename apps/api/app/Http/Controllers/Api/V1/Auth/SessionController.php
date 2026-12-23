<?php

namespace App\Http\Controllers\Api\V1\Auth;

use App\Actions\Auth\SessionManager;
use App\Http\Controllers\Controller;
use App\Services\Audit\AuditLogger;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Session list and revocation (AUTH-5).
 */
class SessionController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $current = (string) $request->session()->get('session_public_id', '');

        if ($current === '') {
            $current = bin2hex(random_bytes(16));
            $request->session()->put('session_public_id', $current);
        }

        $rows = DB::table('sessions')->where('user_id', $request->user()->id)->orderByDesc('last_activity')->get();
        $currentRowId = $rows->first(fn ($session) => is_string($session->public_id) && hash_equals($session->public_id, $current))?->id;

        $sessions = $rows
            ->map(fn ($session) => [
                'id' => hash('sha256', $session->id),
                'ip_address' => $session->ip_address,
                'user_agent' => $session->user_agent,
                'device' => $this->describeAgent((string) $session->user_agent),
                'last_active_at' => now()->setTimestamp((int) $session->last_activity)->toIso8601String(),
                'is_current' => $currentRowId !== null && hash_equals((string) $currentRowId, (string) $session->id),
            ])
            ->values();

        return ApiResponse::data($sessions);
    }

    public function destroy(Request $request, string $session, SessionManager $sessions, AuditLogger $audit): JsonResponse
    {
        $rows = DB::table('sessions')->where('user_id', $request->user()->id)->get();
        $target = $rows->first(fn ($row) => hash_equals(hash('sha256', $row->id), $session));

        if ($target === null) {
            return ApiResponse::error('not_found', 'The requested resource was not found.', 404);
        }

        DB::table('sessions')->where('id', $target->id)->delete();
        $audit->record('auth.session_revoked', $request->user(), null, ['ip' => $target->ip_address]);

        $publicId = (string) $request->session()->get('session_public_id', '');
        $isCurrent = hash_equals($request->session()->getId(), (string) $target->id)
            || ($publicId !== '' && is_string($target->public_id) && hash_equals($target->public_id, $publicId));

        if ($isCurrent) {
            $sessions->logout($request);
        }

        return ApiResponse::data(['revoked' => true]);
    }

    public function destroyOthers(Request $request, SessionManager $sessions, AuditLogger $audit): JsonResponse
    {
        $count = $sessions->revokeAll($request->user(), $request->session()->getId());
        $audit->record('auth.other_sessions_revoked', $request->user(), null, ['count' => $count]);

        return ApiResponse::data(['revoked' => $count]);
    }

    private function describeAgent(string $agent): string
    {
        $browser = match (true) {
            str_contains($agent, 'Edg/') => 'Edge',
            str_contains($agent, 'Chrome/') => 'Chrome',
            str_contains($agent, 'Firefox/') => 'Firefox',
            str_contains($agent, 'Safari/') => 'Safari',
            default => 'Unknown browser',
        };

        $os = match (true) {
            str_contains($agent, 'Windows') => 'Windows',
            str_contains($agent, 'Mac OS') => 'macOS',
            str_contains($agent, 'Android') => 'Android',
            str_contains($agent, 'iPhone') || str_contains($agent, 'iPad') => 'iOS',
            str_contains($agent, 'Linux') => 'Linux',
            default => 'Unknown OS',
        };

        return $browser.' on '.$os;
    }
}
