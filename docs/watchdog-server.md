# Watchdog Web Server (auto-restart)

Menjaga `php artisan serve` tetap hidup di `http://127.0.0.1:8000`.
Jika proses server mati, watchdog menyalakannya ulang otomatis dalam ±10 detik.

## Cara pakai

| Aksi | Perintah |
| --- | --- |
| Pasang + jalankan + autostart saat login | `start-watchdog.bat` |
| Hentikan watchdog + lepas autostart | `stop-watchdog.bat` |
| Cek riwayat / status | lihat `storage/logs/watchdog.log` |

`start-watchdog.bat` cukup dijalankan **sekali**. Setelah itu watchdog otomatis
hidup setiap kali Windows login (shortcut di folder Startup).

## Yang dibuat

- `scripts/serve-watchdog.ps1` — proses pemantau (berjalan tanpa jendela).
- `scripts/install-watchdog.ps1` — pemasang + pembuat autostart.
- `scripts/uninstall-watchdog.ps1` — penghenti + penghapus autostart.
- `start-watchdog.bat` / `stop-watchdog.bat` — pembungkus untuk double-click.
- Shortcut: `%APPDATA%\Microsoft\Windows\Start Menu\Programs\Startup\EPINDO Serve Watchdog.lnk`

## Perilaku

- Cek port setiap 10 detik.
- Port tidak listen & tidak ada proses server → langsung start.
- Proses ada tetapi port tidak listen (macet) → tunggu 3 kali cek (~30 detik),
  lalu hentikan proses lama dan start ulang.
- Hanya satu instance watchdog yang boleh jalan (mutex).
- Log: `storage/logs/watchdog.log`
- Output/error server: `storage/logs/serve-watchdog.out.log` dan `.err.log`

## Catatan

- Watchdog **tidak** menyalakan Reverb/queue worker. Keduanya tetap dijalankan
  lewat `start-server.bat` seperti biasa.
- `stop-watchdog.bat` tidak mematikan server Laravel yang sedang berjalan,
  hanya menghentikan pemantauan/auto-restart.
