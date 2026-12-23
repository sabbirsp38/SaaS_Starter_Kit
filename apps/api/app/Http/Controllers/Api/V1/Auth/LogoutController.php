<?php

namespace App\Http\Controllers\Api\V1\Auth;

use App\Actions\Auth\SessionManager;
use App\Http\Controllers\Controller;
use App\Services\Audit\AuditLogger;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class LogoutController extends Controller
{
    public function __invoke(Request $request, SessionManager $sessions, AuditLogger $audit): JsonResponse
    {
        $user = $request->user();
        if ($user !== null) {
            $audit->record('auth.logout', $user, null, [], $user);
        }

        $sessions->logout($request);

        return ApiResponse::data(['logged_out' => true]);
    }
}
