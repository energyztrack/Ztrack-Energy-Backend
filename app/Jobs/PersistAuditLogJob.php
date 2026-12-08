<?php

namespace App\Jobs;

use App\Models\AuditLog;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

class PersistAuditLogJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    public int $timeout = 15;

    public function __construct(
        public ?int $userId,
        public string $role,
        public string $action,
        public string $targetTable,
        public ?int $targetId,
        public array $changes,
        public string $recordedAt,
        public ?string $subRole = null,
        public ?int $projectId = null,
        public ?string $ipAddress = null,
        public ?string $userAgent = null
    ) {}

    public function handle(): void
    {
        AuditLog::create([
            'user_id' => $this->userId,
            'role' => $this->role,
            'sub_role' => $this->subRole,
            'action' => $this->action,
            'target_table' => $this->targetTable,
            'target_id' => $this->targetId,
            'project_id' => $this->projectId,
            'changes_json' => $this->changes,
            'ip_address' => $this->ipAddress,
            'user_agent' => $this->userAgent,
            'created_at' => $this->recordedAt,
        ]);
    }
}
