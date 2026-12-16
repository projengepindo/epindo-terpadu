@echo off
setlocal EnableExtensions
set "PATH=%SystemRoot%\System32;%SystemRoot%\System32\WindowsPowerShell\v1.0;%PATH%"
cd /d "%~dp0"

rem ------------------------------------------------------------------
rem  EPINDO ERP & KPI - startup
rem  Menjalankan Laravel, Reverb (WebSocket), dan queue worker sekaligus.
rem  Double-click file ini untuk menyalakan seluruh layanan.
rem ------------------------------------------------------------------

if exist "C:\Users\sudad\tools\php85\php.exe" (
    set "PHP=C:\Users\sudad\tools\php85\php.exe"
) else (
    set "PHP=php"
)

echo ============================================================
echo   EPINDO ERP ^& KPI - Startup
echo ============================================================
echo   PHP     : %PHP%
echo   Laravel : http://127.0.0.1:8000
echo   Reverb  : ws://127.0.0.1:8080
echo ============================================================
echo.

netstat -ano | findstr /R /C:":8080 .*LISTENING" >nul
if errorlevel 1 (
    echo [START] Reverb WebSocket
    start "EPINDO - Reverb" /min cmd /k ""%PHP%" artisan reverb:start --host=127.0.0.1 --port=8080"
) else (
    echo [SKIP]  Reverb sudah berjalan di port 8080.
)

netstat -ano | findstr /R /C:":8000 .*LISTENING" >nul
if errorlevel 1 (
    echo [START] Laravel HTTP server
    start "EPINDO - Laravel" /min cmd /k ""%PHP%" artisan serve --host=127.0.0.1 --port=8000"
) else (
    echo [SKIP]  Laravel sudah berjalan di port 8000.
)

powershell -NoProfile -ExecutionPolicy Bypass -File "%~dp0scripts\check-service.ps1" -Pattern "queue:work" >nul 2>&1
if errorlevel 1 (
    echo [START] Queue worker
    start "EPINDO - Queue" /min cmd /k ""%PHP%" artisan queue:work --tries=1"
) else (
    echo [SKIP]  Queue worker sudah berjalan.
)

powershell -NoProfile -ExecutionPolicy Bypass -File "%~dp0scripts\check-service.ps1" -Pattern "schedule:work" >nul 2>&1
if errorlevel 1 (
    echo [START] Scheduler (sinkron otomatis epindo:sync tiap 5 menit)
    start "EPINDO - Scheduler" /min cmd /k ""%PHP%" artisan schedule:work"
) else (
    echo [SKIP]  Scheduler sudah berjalan.
)

echo.
echo Semua proses dijalankan di jendela terpisah.
echo Tutup masing-masing jendela untuk menghentikan prosesnya.
echo.
endlocal
