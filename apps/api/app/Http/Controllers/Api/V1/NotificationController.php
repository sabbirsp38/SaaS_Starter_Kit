<?php

namespace App\Http\Controllers\Api\V1;

use App\Exceptions\ApiException;
use App\Http\Controllers\Controller;
use App\Http\Resources\NotificationResource;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * In-app notifications and preferences (APP-3).
 */
class NotificationController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $query = $request->user()->notifications();

        if ($request->boolean('unread')) {
            $query->whereNull('read_at');
        }

        $response = ApiResponse::paginated($query->orderByDesc('created_at')->orderByDesc('id')->cursorPaginate(ApiResponse::perPage()), NotificationResource::class);
        $payload = $response->getData(true);
        $payload['meta']['unread'] = $request->user()->unreadNotifications()->count();

        return response()->json($payload);
    }

    public function markRead(Request $request, string $notification): JsonResponse
    {
        $record = $request->user()->notifications()->where('id', $notification)->first();

        if ($record === null) {
            throw ApiException::notFound();
        }

        $record->markAsRead();

        return ApiResponse::data(new NotificationResource($record));
    }

    public function markAllRead(Request $request): JsonResponse
    {
        $request->user()->unreadNotifications()->update(['read_at' => now()]);

        return ApiResponse::data(['read' => true]);
    }

    public function preferences(Request $request): JsonResponse
    {
        return ApiResponse::data($request->user()->notificationPreferences());
    }

    public function updatePreferences(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'email_invitations' => ['sometimes', 'boolean'],
            'email_billing' => ['sometimes', 'boolean'],
            'email_security' => ['sometimes', 'boolean'],
            'email_projects' => ['sometimes', 'boolean'],
            'in_app' => ['sometimes', 'boolean'],
        ]);

        $user = $request->user();
        $user->forceFill([
            'notification_preferences' => array_merge($user->notificationPreferences(), $validated),
        ])->save();

        return ApiResponse::data($user->notificationPreferences());
    }
}
