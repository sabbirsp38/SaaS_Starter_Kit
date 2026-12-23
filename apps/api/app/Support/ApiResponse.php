<?php

namespace App\Support;

use Illuminate\Contracts\Pagination\CursorPaginator;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\JsonResource;

class ApiResponse
{
    /**
     * @param  array<string, mixed>  $meta
     */
    public static function data(mixed $data, array $meta = [], int $status = 200): JsonResponse
    {
        if ($data instanceof JsonResource) {
            $data = $data->resolve(request());
        }

        return response()->json([
            'data' => $data,
            'meta' => (object) $meta,
        ], $status);
    }

    public static function paginated(CursorPaginator $paginator, string $resource): JsonResponse
    {
        $items = $resource::collection($paginator->items())->resolve(request());

        return response()->json([
            'data' => $items,
            'meta' => [
                'per_page' => $paginator->perPage(),
                'next_cursor' => $paginator->nextCursor()?->encode(),
                'prev_cursor' => $paginator->previousCursor()?->encode(),
                'has_more' => $paginator->hasMorePages(),
            ],
        ]);
    }

    /**
     * @param  array<string, array<int, string>>  $fields
     */
    public static function error(string $code, string $message, int $status, array $fields = []): JsonResponse
    {
        return response()->json([
            'error' => [
                'code' => $code,
                'message' => $message,
                'fields' => (object) $fields,
            ],
        ], $status);
    }

    public static function perPage(): int
    {
        $perPage = (int) request()->integer('per_page', 20);

        return max(1, min(100, $perPage > 0 ? $perPage : 20));
    }
}
