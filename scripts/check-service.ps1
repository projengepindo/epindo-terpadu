# Memeriksa apakah proses PHP dengan pola command line tertentu sedang berjalan.
# Dipakai oleh start-server.bat agar layanan tidak dijalankan dua kali.
# Exit 0 = sudah berjalan, exit 1 = belum berjalan.

param(
    [Parameter(Mandatory = $true)]
    [string] $Pattern
)

$running = Get-CimInstance Win32_Process -Filter "Name='php.exe'" -ErrorAction SilentlyContinue |
    Where-Object { $_.CommandLine -like "*$Pattern*" }

if ($running) {
    exit 0
}

exit 1
