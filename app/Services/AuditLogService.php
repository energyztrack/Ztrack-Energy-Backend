<?php

namespace App\Services;

use App\Jobs\PersistAuditLogJob;
use App\Models\User;
use Illuminate\Support\Str;

class AuditLogService
{
    public static function record(
        ?User $actor,
        string $action,
        string $targetTable,
        ?int $targetId = null,
        array $changes = [],
        ?int $projectId = null
    ): void {
        $resolvedProjectId = $projectId
            ?? (isset($changes['project_id']) && is_numeric($changes['project_id']) ? (int) $changes['project_id'] : null)
            ?? ($targetTable === 'projects' ? $targetId : null);

        $ipAddress = null;
        $userAgent = null;
        if (!app()->runningInConsole() || app()->runningUnitTests()) {
            try {
                if (app()->bound('request') && ($req = request())) {
                    $ipAddress = $req->ip();
                    $ua = trim((string) $req->userAgent());
                    $userAgent = $ua !== '' ? Str::limit($ua, 500, '') : null;
                }
            } catch (\Throwable) {
                // Ignore if request context is unavailable
            }
        }

        PersistAuditLogJob::dispatch(
            $actor?->id,
            $actor ? $actor->effectiveRole() : 'system',
            $action,
            $targetTable,
            $targetId,
            $changes,
            now()->toDateTimeString(),
            $actor?->sub_role,
            $resolvedProjectId,
            $ipAddress,
            $userAgent
        );
    }

    public static function recordKycAccess(
        ?User $actor,
        ?int $projectId,
        ?int $kycId,
        string $source,
        array $extra = []
    ): void {
        static::record(
            $actor,
            'VIEWED_SENSITIVE_KYC',
            $kycId ? 'project_kyc_documents' : 'projects',
            $kycId ?? $projectId,
            array_merge([
                'project_id' => $projectId,
                'source' => $source,
            ], $extra),
            $projectId
        );
    }
}
