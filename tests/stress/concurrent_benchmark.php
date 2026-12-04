<?php

/**
 * Ztrack Energy — Concurrent HTTP Stress & Load Benchmark Runner (PHP curl_multi)
 *
 * Simulates 200–500 concurrent users hitting mixed read/write API routes and outputs
 * p50 / p95 / p99 latency + throughput + status breakdown.
 *
 * Modes:
 *   1) Self-contained multi-worker local benchmark (uses isolated SQLite WAL DB & N PHP HTTP workers):
 *      php tests/stress/concurrent_benchmark.php --self-test --concurrency=200 --requests=1000 --workers=8
 *      php tests/stress/concurrent_benchmark.php --self-test --concurrency=500 --requests=1500 --workers=12
 *
 *   2) Against a live/Nginx-load-balanced server:
 *      php tests/stress/concurrent_benchmark.php --base-url=http://127.0.0.1:8085 --concurrency=500 --requests=2000
 */

declare(strict_types=1);

$rootDir = realpath(__DIR__ . '/../..');
if ($rootDir === false) {
    fwrite(STDERR, "Failed to resolve project root.\n");
    exit(1);
}

require $rootDir . '/vendor/autoload.php';

$opts = getopt('', [
    'self-test',
    'base-url:',
    'concurrency:',
    'requests:',
    'workers:',
    'user-pool:',
]);

$selfTest = array_key_exists('self-test', $opts);
$concurrency = max(1, (int) ($opts['concurrency'] ?? 200));
$totalRequests = max($concurrency, (int) ($opts['requests'] ?? ($concurrency * 3)));
$workerCount = max(1, min(24, (int) ($opts['workers'] ?? 8)));
$userPoolSize = max(1, min(100, (int) ($opts['user-pool'] ?? 30)));
$baseUrlArg = isset($opts['base-url']) ? rtrim((string) $opts['base-url'], '/') : '';

if (!$selfTest && $baseUrlArg === '') {
    $selfTest = true;
}

if (!function_exists('curl_multi_init')) {
    fwrite(STDERR, "PHP curl extension is required for concurrent_benchmark.php.\n");
    exit(1);
}

$workerProcs = [];
$workerUrls = [];
$tempDbPath = $rootDir . '/storage/framework/stress-benchmark-' . getmypid() . '.sqlite';
$tempRouterPath = $rootDir . '/storage/framework/stress-router-' . getmypid() . '.php';

$cleanup = static function () use (&$workerProcs, $tempDbPath, $tempRouterPath): void {
    foreach ($workerProcs as $proc) {
        if (is_resource($proc['handle'])) {
            if (PHP_OS_FAMILY === 'Windows' && !empty($proc['pid'])) {
                @exec('taskkill /F /T /PID ' . (int) $proc['pid'] . ' >NUL 2>&1');
            }
            @proc_terminate($proc['handle']);
            @proc_close($proc['handle']);
        }
    }
    $workerProcs = [];
    foreach ([$tempDbPath, $tempDbPath . '-wal', $tempDbPath . '-shm', $tempRouterPath] as $file) {
        if (is_file($file)) {
            @unlink($file);
        }
    }
};

register_shutdown_function($cleanup);

/**
 * Bootstrap isolated SQLite WAL database & multi-worker PHP HTTP pool when running --self-test.
 */
if ($selfTest) {
    $phpBin = PHP_BINARY;
    if (is_file($tempDbPath)) {
        @unlink($tempDbPath);
    }
    touch($tempDbPath);

    // Boot Laravel application bound strictly to the isolated temporary SQLite database
    putenv('APP_ENV=testing');
    putenv('APP_DEBUG=false');
    putenv('DB_CONNECTION=sqlite');
    putenv("DB_DATABASE={$tempDbPath}");
    putenv('CACHE_DRIVER=file');
    putenv('SESSION_DRIVER=file');
    putenv('QUEUE_CONNECTION=sync');
    putenv('FILESYSTEM_DISK=r2_local_fallback');

    $_ENV['APP_ENV'] = 'testing';
    $_ENV['APP_DEBUG'] = 'false';
    $_ENV['DB_CONNECTION'] = 'sqlite';
    $_ENV['DB_DATABASE'] = $tempDbPath;
    $_ENV['CACHE_DRIVER'] = 'file';
    $_ENV['SESSION_DRIVER'] = 'file';
    $_ENV['QUEUE_CONNECTION'] = 'sync';
    $_ENV['FILESYSTEM_DISK'] = 'r2_local_fallback';

    $app = require $rootDir . '/bootstrap/app.php';
    /** @var \Illuminate\Contracts\Console\Kernel $kernel */
    $kernel = $app->make(\Illuminate\Contracts\Console\Kernel::class);
    $kernel->bootstrap();

    // Enable SQLite WAL + busy_timeout so concurrent PHP workers serialize writes cleanly
    $pdo = \Illuminate\Support\Facades\DB::connection('sqlite')->getPdo();
    $pdo->exec('PRAGMA journal_mode = WAL;');
    $pdo->exec('PRAGMA synchronous = NORMAL;');
    $pdo->exec('PRAGMA busy_timeout = 8000;');

    \Illuminate\Support\Facades\Artisan::call('migrate:fresh', ['--force' => true]);
    \Illuminate\Support\Facades\Artisan::call('db:seed', ['--class' => 'Database\\Seeders\\RolePermissionSeeder', '--force' => true]);
    \Illuminate\Support\Facades\Artisan::call('db:seed', ['--class' => 'Database\\Seeders\\UserSeeder', '--force' => true]);
    \Illuminate\Support\Facades\Artisan::call('db:seed', ['--class' => 'Database\\Seeders\\InventorySeeder', '--force' => true]);

    // Ensure at least one active project + abundant warehouse stock for inventory-quantities write load
    $installer = \App\Models\User::where('sub_role', 'installer')->firstOrFail();
    $panelSku = \App\Models\InventoryItem::where('category', 'solar_panel')->firstOrFail();
    $panelSku->update(['available_quantity' => 500000]);

    $seedLead = \App\Models\Lead::create([
        'source' => 'website_form',
        'consumer_name' => 'Stress Benchmark Consumer',
        'phone' => '9899990001',
        'address' => 'Sector 62, Noida',
        'pincode' => '201301',
        'capacity_kw' => 4.00,
        'current_stage' => 'installers_onsite',
        'active_team' => 'installer',
    ]);
    $seedProject = \App\Models\Project::create([
        'lead_id' => $seedLead->id,
        'installer_id' => $installer->id,
        'current_stage' => 'installers_onsite',
        'active_team' => 'installer',
        'status' => 'undergoing',
        'total_value' => 220000,
    ]);

    // Pre-issue realistic pool of Sanctum tokens so 200-500 concurrent VUs represent multiple field staff
    $adminUser = \App\Models\User::where('role', 'admin')->firstOrFail();
    $teleUser = \App\Models\User::where('sub_role', 'tele_sales')->firstOrFail();

    $tokens = [
        'admin' => [],
        'tele' => [],
        'installer' => [],
    ];
    for ($u = 0; $u < $userPoolSize; $u++) {
        $aUser = \App\Models\User::create([
            'name' => "Stress Admin {$u}",
            'email' => "stress.admin.{$u}@ztrack.local",
            'phone' => sprintf('970000%04d', $u),
            'password' => $adminUser->password,
            'role' => 'admin',
            'is_active' => true,
        ]);
        $aUser->assignRole('admin');
        $tokens['admin'][] = $aUser->createToken('stress')->plainTextToken;

        $tUser = \App\Models\User::create([
            'name' => "Stress Tele {$u}",
            'email' => "stress.tele.{$u}@ztrack.local",
            'phone' => sprintf('971000%04d', $u),
            'password' => $teleUser->password,
            'role' => 'employee',
            'sub_role' => 'tele_sales',
            'is_active' => true,
        ]);
        $tUser->assignRole('tele_sales');
        $tokens['tele'][] = $tUser->createToken('stress')->plainTextToken;

        $iUser = \App\Models\User::create([
            'name' => "Stress Installer {$u}",
            'email' => "stress.inst.{$u}@ztrack.local",
            'phone' => sprintf('972000%04d', $u),
            'password' => $installer->password,
            'role' => 'employee',
            'sub_role' => 'installer',
            'is_active' => true,
        ]);
        $iUser->assignRole('installer');
        $tokens['installer'][] = $iUser->createToken('stress')->plainTextToken;
    }

    // Also create projects (each with its own unique lead) owned by stress installers so GET/POST installer endpoints hit valid rows
    $installerProjects = [];
    $allStressInstallers = \App\Models\User::where('email', 'like', 'stress.inst.%')->get();
    foreach ($allStressInstallers as $idx => $sInst) {
        $l = \App\Models\Lead::create([
            'source' => 'website_form',
            'consumer_name' => "Stress Consumer {$idx}",
            'phone' => sprintf('988000%04d', $idx),
            'address' => "Sector 62, Noida #{$idx}",
            'pincode' => '201301',
            'capacity_kw' => 4.00,
            'current_stage' => 'installers_onsite',
            'active_team' => 'installer',
        ]);
        $p = \App\Models\Project::create([
            'lead_id' => $l->id,
            'installer_id' => $sInst->id,
            'current_stage' => 'installers_onsite',
            'active_team' => 'installer',
            'status' => 'undergoing',
            'total_value' => 220000,
        ]);
        $installerProjects[$idx] = $p->id;
    }

    $projectId = $seedProject->id;
    $inventoryItemId = $panelSku->id;

    // Spawn worker HTTP servers mirroring upstream PHP-FPM / Nginx pool
    $basePort = 18200 + (getmypid() % 1000);
    $baseEnv = getenv();
    $workerEnv = array_merge(is_array($baseEnv) ? $baseEnv : [], [
        'APP_ENV' => 'testing',
        'APP_DEBUG' => 'false',
        'DB_CONNECTION' => 'sqlite',
        'DB_DATABASE' => $tempDbPath,
        'CACHE_DRIVER' => 'array',
        'SESSION_DRIVER' => 'array',
        'QUEUE_CONNECTION' => 'sync',
        'FILESYSTEM_DISK' => 'r2_local_fallback',
    ]);

    $opcachePath = dirname($phpBin) . DIRECTORY_SEPARATOR . 'ext' . DIRECTORY_SEPARATOR . 'php_opcache.dll';
    $opcacheFlags = is_file($opcachePath)
        ? sprintf('-d "zend_extension=%s" -d opcache.enable=1 -d opcache.enable_cli=1 -d opcache.memory_consumption=128 -d opcache.max_accelerated_files=20000', $opcachePath)
        : '';

    // Write lightweight worker router using SQLite BEGIN IMMEDIATE + busy_timeout=15000ms
    // so multi-worker SQLite writes queue cleanly just like MySQL 8 InnoDB row locks.
    $routerCode = <<<'PHP'
<?php
$root = dirname(__DIR__, 2);
require $root . '/vendor/autoload.php';
Illuminate\Database\Connection::resolverFor('sqlite', function ($connection, $database, $prefix, $config) {
    return new class($connection, $database, $prefix, $config) extends Illuminate\Database\SQLiteConnection {
        private bool $inImmediateTx = false;

        protected function createTransaction()
        {
            if ($this->transactions == 0) {
                $this->reconnectIfMissingConnection();
                try {
                    $this->getPdo()->exec('BEGIN IMMEDIATE');
                    $this->inImmediateTx = true;
                } catch (Throwable $e) {
                    $this->handleBeginTransactionException($e);
                }
            } elseif ($this->transactions >= 1 && $this->queryGrammar->supportsSavepoints()) {
                $this->createSavepoint();
            }
        }

        public function transaction(\Closure $callback, $attempts = 1)
        {
            for ($currentAttempt = 1; $currentAttempt <= max(10, (int) $attempts); $currentAttempt++) {
                $this->beginTransaction();
                try {
                    $callbackResult = $callback($this);
                } catch (Throwable $e) {
                    $this->handleTransactionException($e, $currentAttempt, max(10, (int) $attempts));
                    usleep(random_int(5000, 20000));
                    continue;
                }

                try {
                    if ($this->transactions == 1) {
                        $this->fireConnectionEvent('committing');
                        if ($this->inImmediateTx) {
                            $this->getPdo()->exec('COMMIT');
                            $this->inImmediateTx = false;
                        } else {
                            $this->getPdo()->commit();
                        }
                    }
                    $this->transactions = max(0, $this->transactions - 1);
                    if ($this->afterCommitCallbacksShouldBeExecuted()) {
                        $this->transactionsManager?->commit($this->getName());
                    }
                } catch (Throwable $e) {
                    $this->handleCommitTransactionException($e, $currentAttempt, max(10, (int) $attempts));
                    continue;
                }

                $this->fireConnectionEvent('committed');
                return $callbackResult;
            }
        }

        public function commit()
        {
            if ($this->transactionLevel() == 1) {
                $this->fireConnectionEvent('committing');
                if ($this->inImmediateTx) {
                    $this->getPdo()->exec('COMMIT');
                    $this->inImmediateTx = false;
                } else {
                    $this->getPdo()->commit();
                }
            }
            $this->transactions = max(0, $this->transactions - 1);
            if ($this->afterCommitCallbacksShouldBeExecuted()) {
                $this->transactionsManager?->commit($this->getName());
            }
            $this->fireConnectionEvent('committed');
        }

        protected function performRollBack($toLevel)
        {
            if ($toLevel == 0) {
                if ($this->inImmediateTx) {
                    $this->getPdo()->exec('ROLLBACK');
                    $this->inImmediateTx = false;
                    return;
                }
            }
            parent::performRollBack($toLevel);
        }
    };
});
$app = require $root . '/bootstrap/app.php';
$kernel = $app->make(Illuminate\Contracts\Http\Kernel::class);
$app->booted(function () {
    try {
        $pdo = Illuminate\Support\Facades\DB::connection('sqlite')->getPdo();
        $pdo->exec('PRAGMA busy_timeout = 30000;');
        $pdo->exec('PRAGMA synchronous = NORMAL;');
    } catch (Throwable) {}
});
$response = $kernel->handle($request = Illuminate\Http\Request::capture());
$response->send();
$kernel->terminate($request, $response);
PHP;
    file_put_contents($tempRouterPath, $routerCode);

    for ($w = 0; $w < $workerCount; $w++) {
        $port = $basePort + $w;
        $cmd = sprintf(
            '"%s" %s -S 127.0.0.1:%d -t "%s" "%s"',
            $phpBin,
            $opcacheFlags,
            $port,
            $rootDir . DIRECTORY_SEPARATOR . 'public',
            $tempRouterPath
        );
        $descriptors = [
            0 => ['pipe', 'r'],
            1 => ['file', PHP_OS_FAMILY === 'Windows' ? 'NUL' : '/dev/null', 'w'],
            2 => ['file', PHP_OS_FAMILY === 'Windows' ? 'NUL' : '/dev/null', 'w'],
        ];
        $proc = proc_open($cmd, $descriptors, $pipes, $rootDir, $workerEnv);
        if (!is_resource($proc)) {
            fwrite(STDERR, "Failed to spawn PHP worker on port {$port}\n");
            exit(1);
        }
        $status = proc_get_status($proc);
        $workerProcs[] = ['handle' => $proc, 'pid' => $status['pid'] ?? null, 'port' => $port];
        $workerUrls[] = "http://127.0.0.1:{$port}";
    }

    // Wait for all workers to respond on /api/health
    $deadline = microtime(true) + 15.0;
    foreach ($workerUrls as $url) {
        $ready = false;
        while (microtime(true) < $deadline) {
            $ch = curl_init("{$url}/api/health");
            curl_setopt_array($ch, [
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_TIMEOUT_MS => 1000,
            ]);
            $res = curl_exec($ch);
            $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
            curl_close($ch);
            if ($code === 200 && is_string($res)) {
                $ready = true;
                break;
            }
            usleep(50000);
        }
        if (!$ready) {
            fwrite(STDERR, "Worker {$url} failed health check.\n");
            exit(1);
        }
    }
} else {
    // External live target mode
    $workerUrls = array_map('trim', explode(',', $baseUrlArg));
    $login = static function (string $url, string $email, string $password): string {
        $ch = curl_init("{$url}/api/login");
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'Accept: application/json'],
            CURLOPT_POSTFIELDS => json_encode(['email' => $email, 'password' => $password]),
        ]);
        $raw = (string) curl_exec($ch);
        $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        $json = json_decode($raw, true);
        if ($code !== 200 || empty($json['data']['token'])) {
            throw new RuntimeException("Login failed for {$email} (HTTP {$code})");
        }
        return (string) $json['data']['token'];
    };

    $primary = $workerUrls[0];
    $tokens = [
        'admin' => [$login($primary, 'admin@ztrackenergy.com', 'Admin@12345')],
        'tele' => [$login($primary, 'telesales@ztrackenergy.com', 'Ztrack@123')],
        'installer' => [$login($primary, 'installer@ztrackenergy.com', 'Ztrack@123')],
    ];

    $ch = curl_init("{$primary}/api/installer/projects?per_page=1");
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HTTPHEADER => ["Authorization: Bearer {$tokens['installer'][0]}", 'Accept: application/json'],
    ]);
    $projJson = json_decode((string) curl_exec($ch), true);
    curl_close($ch);
    $projectId = (int) ($projJson['data']['projects']['data'][0]['id'] ?? 1);
    $installerProjects = [$projectId];

    $ch = curl_init("{$primary}/api/installer/projects/{$projectId}");
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HTTPHEADER => ["Authorization: Bearer {$tokens['installer'][0]}", 'Accept: application/json'],
    ]);
    $detailJson = json_decode((string) curl_exec($ch), true);
    curl_close($ch);
    $inventoryItemId = (int) ($detailJson['data']['available_inventory_skus'][0]['id'] ?? 1);
}

// Build request workload plan across the 5 target routes
$routeLabels = [
    'POST /api/public/inquiry',
    'GET /api/admin/overview',
    'GET /api/telesales/leads',
    'GET /api/installer/projects',
    'POST /api/installer/projects/{id}/inventory-quantities',
];

$queue = [];
for ($i = 0; $i < $totalRequests; $i++) {
    $slot = $i % 20;
    $userIdx = $i % count($tokens['admin']);
    $clientIp = sprintf('198.51.%d.%d', intdiv($i % 500, 250) + 1, ($i % 250) + 1);

    if ($slot < 3) {
        $queue[] = [
            'route' => 'POST /api/public/inquiry',
            'method' => 'POST',
            'path' => '/api/public/inquiry',
            'headers' => [
                'Content-Type: application/json',
                'Accept: application/json',
                "X-Forwarded-For: {$clientIp}",
            ],
            'body' => json_encode([
                'consumer_name' => "Bench Lead {$i}",
                'phone' => sprintf('98%08d', 10000000 + $i),
                'address' => 'Sector 62, Noida',
                'pincode' => '201301',
                'capacity_kw' => ($i % 2 === 0) ? 3.00 : 5.00,
                'connection_type' => 'residential',
            ]),
        ];
    } elseif ($slot < 8) {
        $token = $tokens['admin'][$userIdx];
        $queue[] = [
            'route' => 'GET /api/admin/overview',
            'method' => 'GET',
            'path' => '/api/admin/overview',
            'headers' => [
                "Authorization: Bearer {$token}",
                'Accept: application/json',
                "X-Forwarded-For: {$clientIp}",
            ],
            'body' => null,
        ];
    } elseif ($slot < 13) {
        $token = $tokens['tele'][$userIdx % count($tokens['tele'])];
        $queue[] = [
            'route' => 'GET /api/telesales/leads',
            'method' => 'GET',
            'path' => '/api/telesales/leads?per_page=25',
            'headers' => [
                "Authorization: Bearer {$token}",
                'Accept: application/json',
                "X-Forwarded-For: {$clientIp}",
            ],
            'body' => null,
        ];
    } elseif ($slot < 17) {
        $token = $tokens['installer'][$userIdx % count($tokens['installer'])];
        $queue[] = [
            'route' => 'GET /api/installer/projects',
            'method' => 'GET',
            'path' => '/api/installer/projects?per_page=25',
            'headers' => [
                "Authorization: Bearer {$token}",
                'Accept: application/json',
                "X-Forwarded-For: {$clientIp}",
            ],
            'body' => null,
        ];
    } else {
        $instIdx = $userIdx % count($tokens['installer']);
        $token = $tokens['installer'][$instIdx];
        $targetProj = $installerProjects[$instIdx] ?? $projectId;
        $queue[] = [
            'route' => 'POST /api/installer/projects/{id}/inventory-quantities',
            'method' => 'POST',
            'path' => "/api/installer/projects/{$targetProj}/inventory-quantities",
            'headers' => [
                "Authorization: Bearer {$token}",
                'Content-Type: application/json',
                'Accept: application/json',
                "X-Forwarded-For: {$clientIp}",
            ],
            'body' => json_encode([
                'items' => [['inventory_item_id' => $inventoryItemId, 'quantity_used' => 1]],
            ]),
        ];
    }
}

// Least-connections round-robin worker selector
$workerActive = array_fill(0, count($workerUrls), 0);
$pickWorker = static function () use (&$workerActive): int {
    $minIdx = 0;
    $minVal = $workerActive[0];
    foreach ($workerActive as $idx => $cnt) {
        if ($cnt < $minVal) {
            $minVal = $cnt;
            $minIdx = $idx;
        }
    }
    return $minIdx;
};

// Execute curl_multi sliding window at target concurrency
$mh = curl_multi_init();
curl_multi_setopt($mh, CURLMOPT_MAXCONNECTS, $concurrency);

$inFlight = [];
$nextIndex = 0;
$latenciesMs = [];
$perRouteLatencies = [];
$statusCounts = [];
$curlErrors = 0;

$enqueue = static function () use (
    &$nextIndex,
    $totalRequests,
    $queue,
    $workerUrls,
    &$workerActive,
    $pickWorker,
    $mh,
    &$inFlight
): bool {
    if ($nextIndex >= $totalRequests) {
        return false;
    }

    $job = $queue[$nextIndex++];
    $wIdx = $pickWorker();
    $workerActive[$wIdx]++;
    $url = $workerUrls[$wIdx] . $job['path'];

    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HTTPHEADER => $job['headers'],
        CURLOPT_CONNECTTIMEOUT => 15,
        CURLOPT_TIMEOUT => 60,
        CURLOPT_CUSTOMREQUEST => $job['method'],
    ]);
    if ($job['body'] !== null) {
        curl_setopt($ch, CURLOPT_POSTFIELDS, $job['body']);
    }

    curl_multi_add_handle($mh, $ch);
    $inFlight[(int) $ch] = [
        'handle' => $ch,
        'worker' => $wIdx,
        'route' => $job['route'],
        'started_at' => microtime(true),
    ];

    return true;
};

$wallStart = microtime(true);

while (count($inFlight) < $concurrency && $enqueue()) {
    // Fill initial concurrency window
}

do {
    $status = curl_multi_exec($mh, $active);

    while ($info = curl_multi_info_read($mh)) {
        $ch = $info['handle'];
        $id = (int) $ch;
        $meta = $inFlight[$id];
        unset($inFlight[$id]);
        $workerActive[$meta['worker']]--;

        $elapsedMs = (microtime(true) - $meta['started_at']) * 1000.0;
        $httpCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);

        if ($info['result'] !== CURLE_OK || $httpCode === 0) {
            $curlErrors++;
            $statusCounts['transport_err'] = ($statusCounts['transport_err'] ?? 0) + 1;
        } else {
            $statusCounts[$httpCode] = ($statusCounts[$httpCode] ?? 0) + 1;
        }

        $latenciesMs[] = $elapsedMs;
        $perRouteLatencies[$meta['route']][] = $elapsedMs;

        curl_multi_remove_handle($mh, $ch);
        curl_close($ch);

        $enqueue();
    }

    if ($active > 0) {
        if (curl_multi_select($mh, 0.05) === -1) {
            usleep(1000);
        }
    }
} while ($active > 0 || count($inFlight) > 0);

$wallSec = max(0.001, microtime(true) - $wallStart);
curl_multi_close($mh);

$percentile = static function (array $sorted, float $pct): float {
    if (empty($sorted)) {
        return 0.0;
    }
    $pos = ($pct / 100.0) * (count($sorted) - 1);
    $low = (int) floor($pos);
    $high = (int) ceil($pos);
    if ($low === $high) {
        return $sorted[$low];
    }
    return $sorted[$low] + ($sorted[$high] - $sorted[$low]) * ($pos - $low);
};

sort($latenciesMs);
$rps = count($latenciesMs) / $wallSec;
$count5xx = 0;
foreach ($statusCounts as $code => $cnt) {
    if (is_int($code) && $code >= 500) {
        $count5xx += $cnt;
    }
}

echo "\n====================================================================\n";
echo "ZTRACK ENERGY — CONCURRENT STRESS BENCHMARK REPORT\n";
echo "====================================================================\n";
echo sprintf("Target Mode       : %s (%d worker node%s)\n", $selfTest ? 'Self-Test Local Upstream Pool' : 'Live Target', count($workerUrls), count($workerUrls) > 1 ? 's' : '');
echo sprintf("Concurrency (VUs) : %d\n", $concurrency);
echo sprintf("Total Requests    : %d\n", count($latenciesMs));
echo sprintf("Wall Time         : %.2f s\n", $wallSec);
echo sprintf("Throughput        : %.2f req/s\n", $rps);
echo sprintf("5xx Errors        : %d\n", $count5xx);
echo sprintf("Transport Errors  : %d\n", $curlErrors);
echo sprintf("Latency min / p50 : %.2f ms / %.2f ms\n", $latenciesMs[0] ?? 0, $percentile($latenciesMs, 50));
echo sprintf("Latency p95 / p99 : %.2f ms / %.2f ms\n", $percentile($latenciesMs, 95), $percentile($latenciesMs, 99));
echo sprintf("Latency max       : %.2f ms\n", $latenciesMs[count($latenciesMs) - 1] ?? 0);
echo "Status Codes      : " . json_encode($statusCounts) . "\n";
echo "--------------------------------------------------------------------\n";
echo "Per-Route Latency Breakdown (ms):\n";
foreach ($routeLabels as $route) {
    $vals = $perRouteLatencies[$route] ?? [];
    sort($vals);
    echo sprintf(
        "  %-56s n=%-4d p50=%7.2f  p95=%7.2f  p99=%7.2f\n",
        $route,
        count($vals),
        $percentile($vals, 50),
        $percentile($vals, 95),
        $percentile($vals, 99)
    );
}
echo "====================================================================\n";

if ($count5xx > 0 || $curlErrors > 0) {
    exit(1);
}
exit(0);
