<?php

namespace App\Services\Audit;

use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;

class AuditLogger
{
    /**
     * @param  array<string, mixed>  $meta
     */
    public function record(
        string $action,
        ?Model $target = null,
        ?string $organizationId = null,
        array $meta = [],
        ?User $actor = null,
    ): AuditLog {
        $request = app()->bound('request') ? request() : null;
        $actor ??= Auth::user();
        $impersonatorId = $request?->hasSession() ? $request->session()->get('impersonator_id') : null;

        if ($target !== null && $organizationId === null && isset($target->organization_id)) {
            $organizationId = (string) $target->organization_id;
        }

        return AuditLog::query()->create([
            'organization_id' => $organizationId,
            'actor_id' => $actor?->getKey(),
            'impersonator_id' => is_string($impersonatorId) ? $impersonatorId : null,
            'action' => $action,
            'target_type' => $target ? Str::snake(class_basename($target)) : null,
            'target_id' => $target ? (string) $target->getKey() : null,
            'meta' => $meta === [] ? null : $meta,
            'ip' => $request?->ip(),
        ]);
    }
}
