# ============================================================
#  EPINDO - Hentikan & lepas Watchdog Web Server
# ------------------------------------------------------------
#  - Menghentikan proses serve-watchdog.ps1 yang berjalan.
#  - Menghapus shortcut autostart.
#  Catatan: proses web server Laravel (port 8000) TIDAK dihentikan.
# ============================================================
$ErrorActionPreference = 'SilentlyContinue'

$root = Split-Path -Parent $PSScriptRoot
if (-not (Test-Path (Join-Path $root 'artisan'))) { $root = 'C:\Users\sudad\epindo-terpadu' }
$root = (Resolve-Path $root).Path

$startupDir = [Environment]::GetFolderPath('Startup')
$shortcut   = Join-Path $startupDir 'EPINDO Serve Watchdog.lnk'

if (Test-Path $shortcut) {
    Remove-Item -LiteralPath $shortcut -Force
    Write-Host ('Autostart dihapus: ' + $shortcut)
} else {
    Write-Host 'Autostart tidak ditemukan (mungkin sudah dihapus).'
}

$stopped = 0
$watchdog = Join-Path $PSScriptRoot 'serve-watchdog.ps1'
$pattern  = '-File\s+"?' + [regex]::Escape($watchdog) + '"?\s*$'
Get-CimInstance Win32_Process -Filter "Name='powershell.exe'" -ErrorAction SilentlyContinue |
    Where-Object { $_.ProcessId -ne $PID -and $_.CommandLine -and $_.CommandLine -match $pattern } |
    ForEach-Object {
        try { Stop-Process -Id $_.ProcessId -Force -ErrorAction Stop; $stopped++ } catch { }
    }

Write-Host ('Proses watchdog dihentikan: ' + $stopped)
Write-Host ''
Write-Host 'Server Laravel di port 8000 tetap berjalan. Hentikan manual jika perlu.' -ForegroundColor Gray
