# ============================================================
#  EPINDO - Watchdog Web Server (auto-restart)
# ------------------------------------------------------------
#  Memantau port 8000. Jika proses "php artisan serve" mati,
#  server dinyalakan ulang otomatis dalam beberapa detik.
#
#  Jalankan lewat: start-watchdog.bat  (sekali saja / autostart)
#  Hentikan lewat : stop-watchdog.bat
# ============================================================
param(
    [int]    $Port            = 8000,
    [string] $HostAddress     = '127.0.0.1',
    [int]    $IntervalSeconds = 10,
    [int]    $MaxStuckChecks  = 3
)

$ErrorActionPreference = 'Stop'

$root = Split-Path -Parent $PSScriptRoot
if (-not (Test-Path (Join-Path $root 'artisan'))) {
    # Fallback bila script dipindah.
    $root = 'C:\Users\sudad\epindo-terpadu'
}
$root = (Resolve-Path $root).Path
Set-Location $root

$logDir   = Join-Path $root 'storage\logs'
if (-not (Test-Path $logDir)) { New-Item -ItemType Directory -Path $logDir -Force | Out-Null }
$logFile  = Join-Path $logDir 'watchdog.log'
$outLog   = Join-Path $logDir 'serve-watchdog.out.log'
$errLog   = Join-Path $logDir 'serve-watchdog.err.log'

function Write-WatchdogLog {
    param([string]$Message)
    $line = '[{0}] {1}' -f (Get-Date -Format 'yyyy-MM-dd HH:mm:ss'), $Message
    try { Add-Content -LiteralPath $logFile -Value $line -Encoding UTF8 } catch { }
    Write-Host $line
}

function Test-PortListening {
    $client = New-Object System.Net.Sockets.TcpClient
    try {
        $async = $client.BeginConnect($HostAddress, $Port, $null, $null)
        if (-not $async.AsyncWaitHandle.WaitOne(1500)) { return $false }
        $client.EndConnect($async)
        return $true
    } catch {
        return $false
    } finally {
        try { $client.Close() } catch { }
    }
}

function Get-ServeProcesses {
    Get-CimInstance Win32_Process -Filter "Name='php.exe'" -ErrorAction SilentlyContinue |
        Where-Object {
            $_.CommandLine -and (
                ($_.CommandLine -match 'artisan\s+serve' -and $_.CommandLine -match ('--port[= ]' + $Port + '(\s|$)')) -or
                ($_.CommandLine -match ('-S\s+' + [regex]::Escape($HostAddress) + ':' + $Port + '(\s|$)'))
            )
        }
}

function Resolve-PhpExecutable {
    $candidates = @(
        'C:\Users\sudad\Downloads\php-8.5.0-nts-Win32-vs17-x64\php.exe',
        'C:\Users\sudad\tools\php84\php.exe',
        (Join-Path $env:ProgramFiles 'php\php.exe')
    )
    foreach ($c in $candidates) {
        if ($c -and (Test-Path $c)) { return $c }
    }
    $cmd = Get-Command php -ErrorAction SilentlyContinue
    if ($cmd) { return $cmd.Source }
    return $null
}

$phpExe = Resolve-PhpExecutable
if (-not $phpExe) {
    Write-WatchdogLog 'FATAL: php.exe tidak ditemukan. Watchdog berhenti.'
    exit 1
}

# Cegah dua watchdog berjalan sekaligus.
$mutexName = 'Local\EpindoServeWatchdog_' + $Port
$createdNew = $false
$mutex = New-Object System.Threading.Mutex($true, $mutexName, [ref]$createdNew)
if (-not $createdNew) {
    Write-WatchdogLog ('Watchdog sudah berjalan untuk port ' + $Port + '. Keluar.')
    exit 0
}

function Start-LaravelServer {
    Write-WatchdogLog ('Menyalakan server: ' + $phpExe + ' artisan serve --host=' + $HostAddress + ' --port=' + $Port)
    try {
        $serveArgs = @(
            'artisan',
            'serve',
            ("--host={0}" -f $HostAddress),
            ("--port={0}" -f $Port)
        )
        $proc = Start-Process -FilePath $phpExe `
            -ArgumentList $serveArgs `
            -WorkingDirectory $root `
            -WindowStyle Hidden `
            -RedirectStandardOutput $outLog `
            -RedirectStandardError $errLog `
            -PassThru
        Start-Sleep -Seconds 3
        if (Test-PortListening) {
            Write-WatchdogLog ('Server UP di http://' + $HostAddress + ':' + $Port + ' (PID ' + $proc.Id + ').')
            return $true
        }
        Write-WatchdogLog ('Server belum listen setelah start (PID ' + $proc.Id + '). Akan dicoba lagi.')
        return $false
    } catch {
        Write-WatchdogLog ('Gagal menyalakan server: ' + $_.Exception.Message)
        return $false
    }
}

Write-WatchdogLog ('Watchdog aktif. Root=' + $root + ' Port=' + $Port + ' Interval=' + $IntervalSeconds + 's')

$state = ''
$stuckCount = 0

while ($true) {
    try {
        if (Test-PortListening) {
            if ($state -ne 'up') {
                Write-WatchdogLog ('Server terdeteksi UP di http://' + $HostAddress + ':' + $Port + '.')
                $state = 'up'
            }
            $stuckCount = 0
        } else {
            $serveProcs = @(Get-ServeProcesses)
            if ($serveProcs.Count -gt 0) {
                # Proses masih ada tetapi port tidak listen: beri waktu, lalu restart bila macet.
                $stuckCount++
                if ($stuckCount -lt $MaxStuckChecks) {
                    Write-WatchdogLog ('Port ' + $Port + ' belum listen, proses serve masih ada (PID ' + ($serveProcs.ProcessId -join ',') + '). Menunggu (' + $stuckCount + '/' + $MaxStuckChecks + ').')
                } else {
                    Write-WatchdogLog ('Proses serve macet. Menghentikan PID ' + ($serveProcs.ProcessId -join ',') + ' lalu restart.')
                    foreach ($p in $serveProcs) { try { Stop-Process -Id $p.ProcessId -Force -ErrorAction Stop } catch { } }
                    Start-Sleep -Seconds 1
                    if (Start-LaravelServer) { $state = 'up' }
                    $stuckCount = 0
                }
            } else {
                Write-WatchdogLog ('Server DOWN (port ' + $Port + ' tidak listen). Menyalakan ulang...')
                if (Start-LaravelServer) { $state = 'up' } else { $state = 'down'; Start-Sleep -Seconds 5 }
                $stuckCount = 0
            }
        }
    } catch {
        Write-WatchdogLog ('Watchdog error: ' + $_.Exception.Message)
    }

    Start-Sleep -Seconds $IntervalSeconds
}
