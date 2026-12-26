<?php

namespace App\Services\Hr;

use App\Models\Hr\HrAuditLog;
use App\Models\Hr\HrNotification;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;

/**
 * Writes the immutable HR audit trail and in-app notifications.
 */
class HrAudit
{
    public static function log(
        string $action,
        string $entityType,
        ?int $entityId = null,
        ?array $before = null,
        ?array $after = null,
        ?int $userId = null,
        ?int $companyId = null
    ): HrAuditLog {
        $user = Auth::user();
        return HrAuditLog::withoutGlobalScopes()->create([
            'company_id' => $companyId ?? $user?->company_id ?? 1,
            'user_id' => $userId ?? $user?->id,
            'action' => $action,
            'entity_type' => $entityType,
            'entity_id' => $entityId,
            'before' => $before,
            'after' => $after,
            'ip_address' => request()?->ip(),
            'created_at' => now(),
        ]);
    }

    public static function snapshot(?Model $model): ?array
    {
        if (! $model) {
            return null;
        }
        return $model->attributesToArray();
    }

    public static function notify(
        int $companyId,
        ?int $userId,
        string $title,
        string $body = '',
        string $type = 'info',
        ?string $entityType = null,
        ?int $entityId = null
    ): HrNotification {
        return HrNotification::withoutGlobalScopes()->create([
            'company_id' => $companyId,
            'user_id' => $userId,
            'title' => $title,
            'body' => $body,
            'type' => $type,
            'entity_type' => $entityType,
            'entity_id' => $entityId,
        ]);
    }
}
