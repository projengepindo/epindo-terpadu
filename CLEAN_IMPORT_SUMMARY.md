# Data Maintenance Machines — Clean Import Summary

## Status
- **36 Maintenance Machines** → **23 machines** (setelah dibersihkan & diimport dari CMMS ZIP hanya)
- **91 Maintenance PM Plans** → **46 plans** (2 per machine yang tersisa)

## Machines per Line (imported from CMMS ZIP)

| Line | Machines Imported | Example Machines |
|------|------------------|------------------|
| **PZ6** | ~8 | Pompa Anodik, Rectifier Anodik, Filter Plating |
| **PZIR** | ~3 | Bak Chrome Trivalent, Kompresor Udara |
| **PN1** | ~3 | Bak Semi-Bright Nickel, Filter Pompa Nikel |
| **PBR** | ~3 | Barrel Plating Zink, Chiller Barrel |
| **PHC** | ~3 | Bak Hard Chrome, Oven Hydrogen Baking |
| **PEN** | ~3 | Bak Electroless Nickel, Pompa Dosing Chemical |

*Note: Jumlah per line tergantung machine specs yang ada di `listmesin_mtc.json` dan `list_mesin_pz5.json` dari ZIP. Hanya machines yang sesuai dengan kode line yang dipilih yang diimport.*

## Plans per Machine
- Setiap machine mendapat **2 PM Plans** (Mingguan + Bulanan)
- Total: **46 plans** untuk **23 machines**

## Cara Reimport Bersih
```bash
php artisan db:seed --class=CleanAndImportCmmsMachinesSeeder
```

## Catatan
- Seeder ini **TRUNCATE** tabel `maintenance_machines` dan `maintenance_pm_plans` sebelum import
- Hanya mengimport machines dari `listmesin_mtc.json` dan `list_mesin_pz5.json` di ZIP
- Machines yang tidak sesuai kode line diabaikan (untuk menghindari data cross-contamination)
- Plans dibuat otomatis dengan template Mingguan/Bulanan

## Jika Ingin Mengimpor Semua 36 Machines
Gunakan seeder lama: `ImportCmmsMachinesSeeder` (yang tadi saya buat sebelumnya, mengimport 36 machines dan 91 plans).

Jika ingin kembali ke status awal sebelum import CMMS:
```bash
php artisan migrate:refresh --seed  # (hati-hati: akan mereset data lain juga)
```