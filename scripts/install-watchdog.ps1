# ============================================================
#  EPINDO - Pasang Watchdog Web Server
# ------------------------------------------------------------
#  - Menjalankan serve-watchdog.ps1 sekarang (tanpa jendela).
#  - Membuat shortcut autostart di folder Startup Windows,
#    supaya watchdog hidup otomatis setiap login.
# ============================================================
$ErrorActionPreference = 'Stop'

$root       = Split-Path -Parent $PSScriptRoot
if (-not (Test-Path (Join-Path $root 'artisan'))) { $root = 'C:\Users\sudad\epindo-terpadu' }
$root       = (Resolve-Path $root).Path
$watchdog   = Join-Path $PSScriptRoot 'serve-watchdog.ps1'
$powershell = Join-Path $env:SystemRoot 'System32\WindowsPowerShell\v1.0\powershell.exe'

if (-not (Test-Path $watchdog)) {
    Write-Host 'ERROR: serve-watchdog.ps1 tidak ditemukan.' -ForegroundColor Red
    exit 1
}

# Shortcut autostart (tanpa perlu Administrator).
$startupDir = [Environment]::GetFolderPath('Startup')
$shortcut   = Join-Path $startupDir 'EPINDO Serve Watchdog.lnk'
$argLine    = '-NoProfile -ExecutionPolicy Bypass -WindowStyle Hidden -File "' + $watchdog + '"'

$wsh  = New-Object -ComObject WScript.Shell
$link = $wsh.CreateShortcut($shortcut)
$link.TargetPath       = $powershell
$link.Arguments        = $argLine
$link.WorkingDirectory = $root
$link.WindowStyle      = 7
$link.Description      = 'Auto-restart Laravel EPINDO di http://127.0.0.1:8000'
$link.Save()

Write-Host ''
Write-Host '  EPINDO Watchdog' -ForegroundColor Cyan
Write-Host '  ---------------' -ForegroundColor Cyan
Write-Host ('  Autostart : ' + $shortcut)
Write-Host ('  Log       : ' + (Join-Path $root 'storage\logs\watchdog.log'))
Write-Host ''

# Jalankan sekarang juga (jika belum ada instance lain).
Start-Process -FilePath $powershell -ArgumentList $argLine -WorkingDirectory $root -WindowStyle Hidden
Start-Sleep -Seconds 3

# Pastikan proses watchdog benar-benar hidup.
$watchdogPattern = '-File\s+"?' + [regex]::Escape($watchdog) + '"?\s*$'
$watchdogRunning = @(
    Get-CimInstance Win32_Process -Filter "Name='powershell.exe'" -ErrorAction SilentlyContinue |
        Where-Object { $_.CommandLine -and $_.CommandLine -match $watchdogPattern }
).Count -gt 0

# Laporkan status port.
$listening = $false
try {
    $client = New-Object System.Net.Sockets.TcpClient
    $async  = $client.BeginConnect('127.0.0.1', 8000, $null, $null)
    if ($async.AsyncWaitHandle.WaitOne(1500)) { $client.EndConnect($async); $listening = $true }
    $client.Close()
} catch { }

if ($watchdogRunning) {
    Write-Host '  Watchdog  : AKTIF' -ForegroundColor Green
} else {
    Write-Host '  Watchdog  : TIDAK TERDETEKSI (coba jalankan start-watchdog.bat lagi)' -ForegroundColor Red
}

if ($listening) {
    Write-Host '  Server    : OK - http://127.0.0.1:8000' -ForegroundColor Green
} else {
    Write-Host '  Server    : Watchdog berjalan, menunggu server siap...' -ForegroundColor Yellow
}
Write-Host ''
Write-Host '  Watchdog akan menyalakan ulang server otomatis jika mati.' -ForegroundColor Gray
Write-Host '  Untuk menghentikan: jalankan stop-watchdog.bat' -ForegroundColor Gray
Write-Host ''
