<?php

namespace App\Http\Middleware;

use App\Models\InventoryTransaction;
use App\Models\Lead;
use App\Models\Project;
use App\Models\ProjectSubsidyAndCollection;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Event;
use Laravel\Sanctum\PersonalAccessToken;
use Symfony\Component\HttpFoundation\Response;

class LogManualTestFlow
{
    private const SENSITIVE_KEYS = [
        'password',
        'password_confirmation',
        'current_password',
        'new_password',
        'pin',
        'pin_confirmation',
        'otp',
        'token',
        '_token',
    ];

    private static ?int $registeredDispatcherId = null;

    private static bool $isCollecting = false;

    /** @var array<int, string> */
    private static array $stateTransitions = [];

    private static bool $hasSqlWrite = false;

    public function handle(Request $request, Closure $next): Response
    {
        $this->ensureListenersRegistered();

        $startNs = hrtime(true);
        $timestampIst = now('Asia/Kolkata')->format('Y-m-d H:i:s.v P');

        $uploadedFiles = $this->extractUploadedFiles($request->allFiles());
        $base64Uploads = $this->extractBase64FieldSizes($request->all());
        $payloadKeys = $this->extractPayloadKeys($request, array_keys($request->allFiles()));
        $queryKeys = $this->filterSensitiveKeys(array_keys($request->query()));

        self::$stateTransitions = [];
        self::$hasSqlWrite = false;
        self::$isCollecting = true;

        $response = null;

        try {
            $response = $next($request);

            return $response;
        } finally {
            $executionMs = round((hrtime(true) - $startNs) / 1_000_000, 2);
            $transitions = self::$stateTransitions;
            $hasSqlWrite = self::$hasSqlWrite;

            self::$isCollecting = false;
            self::$stateTransitions = [];
            self::$hasSqlWrite = false;

            $this->writeTelemetryEntry(
                $request,
                $response,
                $timestampIst,
                $executionMs,
                $payloadKeys,
                $queryKeys,
                array_merge($uploadedFiles, $base64Uploads),
                $transitions,
                $hasSqlWrite,
                !empty($base64Uploads)
            );
        }
    }

    private function ensureListenersRegistered(): void
    {
        $events = app('events');
        $dispatcherId = spl_object_id($events);
        if (self::$registeredDispatcherId === $dispatcherId) {
            return;
        }

        self::$registeredDispatcherId = $dispatcherId;

        Event::listen('eloquent.created: *', function (string $eventName, array $data): void {
            if (!self::$isCollecting || empty($data[0])) {
                return;
            }
            $model = $data[0];
            if ($model instanceof PersonalAccessToken) {
                return;
            }
            self::$hasSqlWrite = true;

            if ($model instanceof Lead) {
                self::$stateTransitions[] = sprintf(
                    'Lead #%d created (stage=%s, team=%s)',
                    $model->id,
                    (string) $model->current_stage,
                    (string) $model->active_team
                );
            } elseif ($model instanceof Project) {
                self::$stateTransitions[] = sprintf(
                    'Project #%d (%s) created (stage=%s, team=%s, status=%s)',
                    $model->id,
                    (string) ($model->project_code ?? 'N/A'),
                    (string) $model->current_stage,
                    (string) $model->active_team,
                    (string) $model->status
                );
            } elseif ($model instanceof InventoryTransaction) {
                self::$stateTransitions[] = sprintf(
                    'Inventory Txn #%d: item #%d %s qty=%d balance=%d%s',
                    $model->id,
                    (int) $model->inventory_item_id,
                    (string) $model->transaction_type,
                    (int) $model->quantity_change,
                    (int) $model->balance_after,
                    $model->project_id ? " (project #{$model->project_id})" : ''
                );
            }
        });

        Event::listen('eloquent.updating: *', function (string $eventName, array $data): void {
            if (!self::$isCollecting || empty($data[0])) {
                return;
            }
            $model = $data[0];
            if ($model instanceof PersonalAccessToken) {
                return;
            }
            self::$hasSqlWrite = true;

            if ($model instanceof Lead) {
                $changes = $this->formatDirtyTransitions($model, ['current_stage', 'active_team', 'sales_executive_id']);
                if ($changes !== '') {
                    self::$stateTransitions[] = "Lead #{$model->id}: {$changes}";
                }
            } elseif ($model instanceof Project) {
                $changes = $this->formatDirtyTransitions($model, ['current_stage', 'active_team', 'status', 'installer_id', 'documentator_id', 'subsidy_team_id', 'collection_team_id']);
                if ($changes !== '') {
                    self::$stateTransitions[] = "Project #{$model->id}: {$changes}";
                }
            } elseif ($model instanceof ProjectSubsidyAndCollection) {
                $changes = $this->formatDirtyTransitions($model, [
                    'central_subsidy_status',
                    'central_portal_stage',
                    'state_subsidy_status',
                    'state_portal_stage',
                    'reconciliation_status',
                    'payment_reconciled',
                ]);
                if ($changes !== '') {
                    self::$stateTransitions[] = "Subsidy/Collection (Project #{$model->project_id}): {$changes}";
                }
            }
        });

        Event::listen('eloquent.deleted: *', function (string $eventName, array $data): void {
            if (!self::$isCollecting || empty($data[0])) {
                return;
            }
            if ($data[0] instanceof PersonalAccessToken) {
                return;
            }
            self::$hasSqlWrite = true;
        });
    }

    private function formatDirtyTransitions(object $model, array $fields): string
    {
        $parts = [];
        foreach ($fields as $field) {
            if ($model->isDirty($field)) {
                $old = $model->getOriginal($field);
                $new = $model->getAttribute($field);
                $parts[] = sprintf(
                    '%s: %s -> %s',
                    $field,
                    $old === null || $old === '' ? 'null' : (string) $old,
                    $new === null || $new === '' ? 'null' : (string) $new
                );
            }
        }

        return implode(', ', $parts);
    }

    /**
     * @param  array<string, mixed>  $files
     * @return array<int, array<string, mixed>>
     */
    private function extractUploadedFiles(array $files, string $prefix = ''): array
    {
        $result = [];

        foreach ($files as $key => $value) {
            $field = $prefix === '' ? (string) $key : "{$prefix}.{$key}";
            if ($value instanceof UploadedFile) {
                $size = $value->isValid() ? (int) $value->getSize() : 0;
                $result[] = [
                    'field' => $field,
                    'name' => $value->getClientOriginalName(),
                    'mime' => $value->getClientMimeType(),
                    'size_bytes' => $size,
                    'size_kb' => round($size / 1024, 2),
                ];
            } elseif (is_array($value)) {
                $result = array_merge($result, $this->extractUploadedFiles($value, $field));
            }
        }

        return $result;
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array<int, array<string, mixed>>
     */
    private function extractBase64FieldSizes(array $input, string $prefix = ''): array
    {
        $result = [];

        foreach ($input as $key => $value) {
            $field = $prefix === '' ? (string) $key : "{$prefix}.{$key}";
            if (is_string($value)) {
                $isBase64Key = str_contains(strtolower((string) $key), 'base64');
                $isDataUri = str_starts_with($value, 'data:image/') || str_starts_with($value, 'data:application/pdf');
                if (($isBase64Key || $isDataUri) && strlen($value) > 128) {
                    $size = strlen($value);
                    $result[] = [
                        'field' => $field,
                        'name' => 'inline_base64',
                        'mime' => $isDataUri ? strtok(substr($value, 5), ';') : 'application/octet-stream',
                        'size_bytes' => $size,
                        'size_kb' => round($size / 1024, 2),
                    ];
                }
            } elseif (is_array($value)) {
                $result = array_merge($result, $this->extractBase64FieldSizes($value, $field));
            }
        }

        return $result;
    }

    /**
     * @param  array<int, string>  $fileRootKeys
     * @return array<int, string>
     */
    private function extractPayloadKeys(Request $request, array $fileRootKeys): array
    {
        $body = $request->isJson() ? $request->json()->all() : $request->request->all();
        if (!is_array($body)) {
            return [];
        }

        $keys = array_diff(array_keys($body), $fileRootKeys);

        return $this->filterSensitiveKeys(array_values($keys));
    }

    /**
     * @param  array<int, string|int>  $keys
     * @return array<int, string>
     */
    private function filterSensitiveKeys(array $keys): array
    {
        $filtered = [];
        foreach ($keys as $key) {
            $k = (string) $key;
            if (!in_array(strtolower($k), self::SENSITIVE_KEYS, true)) {
                $filtered[] = $k;
            }
        }

        return $filtered;
    }

    private function writeTelemetryEntry(
        Request $request,
        ?Response $response,
        string $timestampIst,
        float $executionMs,
        array $payloadKeys,
        array $queryKeys,
        array $uploadedFiles,
        array $transitions,
        bool $hasSqlWrite,
        bool $hasBase64Upload
    ): void {
        try {
            $status = $response ? $response->getStatusCode() : 500;
            $decodedResponse = $this->decodeJsonResponse($response);

            $user = $request->user() ?? auth('sanctum')->user() ?? auth()->user();
            $userId = $user?->id;
            $role = $user?->role;
            $subRole = $user?->sub_role;

            if ($userId === null && isset($decodedResponse['data']['user']) && is_array($decodedResponse['data']['user'])) {
                $respUser = $decodedResponse['data']['user'];
                $userId = $respUser['id'] ?? null;
                $role = $respUser['role'] ?? null;
                $subRole = $respUser['sub_role'] ?? null;
            }

            $storageTarget = $this->resolveStorageTarget(
                $request,
                $status,
                $uploadedFiles,
                $hasSqlWrite,
                $hasBase64Upload
            );

            $entry = [
                'timestamp' => $timestampIst,
                'user_id' => $userId,
                'role' => $role,
                'sub_role' => $subRole,
                'method' => $request->getMethod(),
                'endpoint' => '/' . ltrim($request->path(), '/'),
                'query_keys' => $queryKeys,
                'payload_keys' => $payloadKeys,
                'uploaded_files' => $uploadedFiles,
                'http_status' => $status,
                'execution_ms' => $executionMs,
                'storage_target' => $storageTarget,
                'state_transition' => $transitions,
            ];

            if ($status >= 400 && is_array($decodedResponse)) {
                $entry['error'] = [
                    'message' => isset($decodedResponse['message']) ? mb_substr((string) $decodedResponse['message'], 0, 500) : null,
                    'errors' => $decodedResponse['errors'] ?? null,
                ];
            }

            $logPath = storage_path('logs/manual_test_flow.log');
            $dir = dirname($logPath);
            if (!is_dir($dir)) {
                @mkdir($dir, 0775, true);
            }

            file_put_contents(
                $logPath,
                json_encode($entry, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . PHP_EOL,
                FILE_APPEND | LOCK_EX
            );
        } catch (\Throwable) {
            // Non-intrusive telemetry must never disrupt API execution.
        }
    }

    /**
     * @return array<string, mixed>|null
     */
    private function decodeJsonResponse(?Response $response): ?array
    {
        if (!$response) {
            return null;
        }
        $content = $response->getContent();
        if (!is_string($content) || $content === '') {
            return null;
        }
        $decoded = json_decode($content, true);

        return is_array($decoded) ? $decoded : null;
    }

    private function resolveStorageTarget(
        Request $request,
        int $status,
        array $uploadedFiles,
        bool $hasSqlWrite,
        bool $hasBase64Upload
    ): string {
        $path = strtolower($request->path());
        $generatesOrStoresMedia = str_contains($path, 'quotation')
            || str_contains($path, 'upload')
            || str_contains($path, 'proofs/')
            || str_contains($path, 'validate-selfie')
            || str_contains($path, 'submit-assessment')
            || str_contains($path, 'submit-agreement')
            || str_contains($path, 'documents/update')
            || str_contains($path, 'submit-pdf');

        $touchedMedia = $status < 400 && (
            !empty($uploadedFiles)
            || $hasBase64Upload
            || (!$request->isMethod('GET') && $generatesOrStoresMedia)
        );

        if ($touchedMedia) {
            $mediaDisk = $this->isR2Configured() ? 'Cloudflare R2' : 'Local Media (r2_local_fallback)';

            return $hasSqlWrite ? "SQL + {$mediaDisk}" : $mediaDisk;
        }

        return $hasSqlWrite ? 'SQL (Write)' : 'SQL (Read)';
    }

    private function isR2Configured(): bool
    {
        $r2Config = config('filesystems.disks.r2', []);
        $endpoint = (string) ($r2Config['endpoint'] ?? '');

        return !empty($r2Config['key'])
            && !empty($r2Config['secret'])
            && !empty($r2Config['bucket'])
            && $endpoint !== ''
            && !str_contains($endpoint, '<account_id>');
    }
}
