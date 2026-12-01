<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\User;

class AuditLogService
{
    public static function record(
        ?User $actor,
        string $action,
        string $targetTable,
        ?int $targetId = null,
        array $changes = []
    ): AuditLog {
        return AuditLog::create([
            'user_id' => $actor?->id,
            'role' => $actor ? $actor->effectiveRole() : 'system',
            'action' => $action,
            'target_table' => $targetTable,
            'target_id' => $targetId,
            'changes_json' => $changes,
            'created_at' => now(),
        ]);
    }
}
