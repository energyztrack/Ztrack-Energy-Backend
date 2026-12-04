param(
    [int]$Port = 8085,
    [switch]$SyncAppConfig
)

$ErrorActionPreference = 'Continue'
$repoRoot = Split-Path -Parent $PSScriptRoot
Set-Location $repoRoot

$phpExe = 'C:\Users\aksha\AppData\Local\Microsoft\WinGet\Packages\PHP.PHP.8.2_Microsoft.Winget.Source_8wekyb3d8bbwe\php.exe'
if (-not (Test-Path $phpExe)) {
    $phpExe = (Get-Command php -ErrorAction Stop).Source
}

$adbExe = Join-Path $env:LOCALAPPDATA 'Android\Sdk\platform-tools\adb.exe'
$serverRouter = Join-Path $repoRoot 'vendor\laravel\framework\src\Illuminate\Foundation\resources\server.php'

function Get-PrimaryLanIp {
    $ips = Get-NetIPAddress -AddressFamily IPv4 -ErrorAction SilentlyContinue |
        Where-Object {
            $_.IPAddress -match '^(192\.168\.|10\.|172\.(1[6-9]|2[0-9]|3[01])\.)' -and
            $_.InterfaceAlias -notmatch 'Loopback|vEthernet|WSL|Bluetooth' -and
            $_.PrefixOrigin -ne 'WellKnown'
        } |
        Sort-Object InterfaceMetric
    if ($ips) {
        return ($ips | Select-Object -First 1 -ExpandProperty IPAddress)
    }
    return '127.0.0.1'
}

function Sync-EnvAppUrl([string]$LanIp, [int]$ServerPort) {
    $envPath = Join-Path $repoRoot '.env'
    if (-not (Test-Path $envPath)) { return }
    $targetUrl = "http://${LanIp}:${ServerPort}"
    $content = Get-Content $envPath -Raw
    if ($content -match '(?m)^APP_URL=.*$') {
        $updated = [regex]::Replace($content, '(?m)^APP_URL=.*$', "APP_URL=$targetUrl")
        if ($updated -ne $content) {
            Set-Content $envPath -Value $updated -NoNewline
            Write-Host "[ztrack-server] Updated .env APP_URL=$targetUrl"
        }
    }
    if ($SyncAppConfig) {
        $cfgPath = Join-Path $repoRoot 'ztrack_mobile_app\lib\core\config\app_config.dart'
        if (Test-Path $cfgPath) {
            $cfg = Get-Content $cfgPath -Raw
            $newCfg = [regex]::Replace($cfg, "http://192\.168\.\d+\.\d+:\d+/api", "${targetUrl}/api")
            if ($newCfg -ne $cfg) {
                Set-Content $cfgPath -Value $newCfg -NoNewline
                Write-Host "[ztrack-server] Updated AppConfig default URL to ${targetUrl}/api"
            }
        }
    }
}

function Stop-StaleListeners([int]$ServerPort) {
    $lines = netstat -ano 2>$null | Select-String ":$ServerPort\s+.*LISTENING\s+(\d+)"
    foreach ($match in $lines) {
        $pidStr = $match.Matches[0].Groups[1].Value
        $listenerPid = 0
        if ([int]::TryParse($pidStr, [ref]$listenerPid) -and $listenerPid -gt 0 -and $listenerPid -ne $PID) {
            Write-Host "[ztrack-server] Stopping stale listener PID $listenerPid on port $ServerPort..."
            Stop-Process -Id $listenerPid -Force -ErrorAction SilentlyContinue
        }
    }
    Start-Sleep -Milliseconds 300
}

function Sync-AdbReverse([string]$AdbPath, [int]$ServerPort) {
    if (-not (Test-Path $AdbPath)) { return }
    $devices = & $AdbPath devices 2>$null | Select-String '^([^\s]+)\s+device$'
    foreach ($d in $devices) {
        $serial = $d.Matches[0].Groups[1].Value
        & $AdbPath -s $serial reverse "tcp:$ServerPort" "tcp:$ServerPort" 2>$null | Out-Null
    }
}

$lanIp = Get-PrimaryLanIp
Sync-EnvAppUrl -LanIp $lanIp -ServerPort $Port
Stop-StaleListeners -ServerPort $Port

$publicDir = Join-Path $repoRoot 'public'
Write-Host "[ztrack-server] Serving Ztrack Energy API at http://0.0.0.0:$Port (LAN: http://${lanIp}:$Port)"
Write-Host "[ztrack-server] PHP binary: $phpExe"

while ($true) {
    Sync-AdbReverse -AdbPath $adbExe -ServerPort $Port
    $proc = Start-Process -FilePath $phpExe -ArgumentList @(
        '-d', 'upload_max_filesize=40M',
        '-d', 'post_max_size=45M',
        '-S', "0.0.0.0:$Port",
        '-t', $publicDir,
        $serverRouter
    ) -WorkingDirectory $publicDir -NoNewWindow -PassThru

    while (-not $proc.HasExited) {
        Sync-AdbReverse -AdbPath $adbExe -ServerPort $Port
        Start-Sleep -Seconds 5
    }

    Write-Warning "[ztrack-server] PHP server exited cleanly/unexpectedly (code $($proc.ExitCode)); restarting in 1s..."
    Start-Sleep -Seconds 1
}
