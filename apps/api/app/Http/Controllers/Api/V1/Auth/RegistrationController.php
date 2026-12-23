<?php

namespace App\Http\Controllers\Api\V1\Auth;

use App\Actions\Auth\SessionManager;
use App\Actions\Organizations\CreateOrganization;
use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\RegisterRequest;
use App\Http\Resources\UserResource;
use App\Models\User;
use App\Notifications\VerifyEmailNotification;
use App\Services\Audit\AuditLogger;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;

class RegistrationController extends Controller
{
    /**
     * Register with email and password (AUTH-1).
     */
    public function __invoke(
        RegisterRequest $request,
        SessionManager $sessions,
        CreateOrganization $createOrganization,
        AuditLogger $audit,
    ): JsonResponse {
        $user = DB::transaction(function () use ($request, $createOrganization) {
            $user = User::query()->create([
                'name' => $request->string('name')->toString(),
                'email' => $request->string('email')->toString(),
                'password' => $request->string('password')->toString(),
            ]);

            $organizationName = $request->input('organization_name') ?: $user->name."'s organization";
            $createOrganization->handle($user, $organizationName);

            return $user;
        });

        $user->notify(new VerifyEmailNotification);
        $sessions->login($request, $user);
        $audit->record('auth.registered', $user, null, [], $user);

        return ApiResponse::data(new UserResource($user), [], 201);
    }
}
