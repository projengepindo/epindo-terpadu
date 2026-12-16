# EPINDO ERP & KPI

Aplikasi web terintegrasi **ERP, OPAC, dan KPI** untuk PT Elektroplating Superindo (EPINDO), perusahaan jasa **elektroplating**. Satu aplikasi, satu basis data, dan satu login untuk:

- **ERP ISO 9001** — Register SPP, progress & BAST, workspace 6 line produksi, loading shift, serta portal manager.
- **OPAC** — Objective Plan Activity tahunan, produktivitas & NG internal per line, budgeting, maintenance, dan subsistem 5S/Safety/Suggestion System.
- **KPI** — katalog KPI per divisi/departemen, target per periode, input realisasi, persetujuan berjenjang, dashboard, dan laporan.
- **CBD Calculator** — kalkulator cost breakdown untuk penawaran harga plating.

Seluruh data operasional disambungkan ke tabel eksisting `project_epindo` secara read-only (API internal atau koneksi database), dengan normalisasi kode line ERP (`PHC1` → `PHC`) agar KPI dan OPAC memakai sumber data yang sama.

Antarmuka sepenuhnya berbahasa Indonesia.

---

## Fitur utama

- **Struktur organisasi EPINDO** — 5 divisi, 12 departemen, dan 6 line produksi (PZ6, PZIR, PN1, PBR, PHC, PEN), sesuai Struktur Organisasi dan Matrik Activity Plan 2027.
- **KPI library elektroplating** — 109 KPI siap pakai yang diturunkan dari activity matrix A–K (Sales, CSO/PPIC, Produksi, Engineering & Utility/WWTP, QA/QC, Maintenance, Purchasing, Finance, IT, HR/GA, SHE, Incoming/FG & Delivery).
- **Target per periode** — target bulanan dapat disalin dari target default atau disesuaikan.
- **Polaritas KPI** — `max` (semakin tinggi semakin baik), `min` (semakin rendah semakin baik), `stabilize` (mendekati target).
- **Workflow realisasi** — Draft → Diajukan → Disetujui / Ditolak, dengan catatan reviewer.
- **Aturan persetujuan** — periode harus terbuka, tidak boleh menyetujui pengajuan sendiri (kecuali Super Admin), periode terkunci bersifat immutable.
- **Skor otomatis** — skor = bobot × pencapaian, cap 120%, grade A–E.
- **Dashboard** — skor perusahaan/divisi/departemen, tren 6 periode, peringkat divisi, kelengkapan input, status sinkronisasi ERP.
- **Laporan & export CSV/PDF** — filter periode, divisi, departemen, dan dasar penilaian (semua input / hanya disetujui). PDF memakai layout landscape A4 siap cetak.
- **Integrasi ERP real-time** - jalur utama REST API ERP EPINDO (`/api/v1/epindo/*`, header `X-API-Key`) dengan fallback koneksi read-only ke database ERP `project_epindo`, pemetaan KPI per endpoint/field, sinkron otomatis lewat penjadwal (tiap jam; tombol manual hanya di luar production), uji koneksi, status pemetaan, serta fallback manual/CSV.
- **Integrasi mesin/PLC/API** — endpoint ingest dengan token Bearer yang disimpan sebagai hash.
- **Audit log** — pencatatan aksi penting (input, approval, perubahan master, ingest, sinkron ERP).
- **Target penjualan bulanan (Marketing/Sales)** — target penjualan ditetapkan di awal tahun pada departemen Sales & Marketing, lalu dibagi ke masing-masing bulan (`sales-target` di halaman Input Realisasi) sebagai acuan target KPI MKT-01 (Pertumbuhan Penjualan vs Target) per periode.

---

## Struktur organisasi & KPI

Struktur mengikuti dokumen **Struktur Organisasi EPINDO** (FES-AHR-0-030, revisi 27 / 02 Januari 2025) dan **Matrik Activity Plan Departemen 2027**.

| Divisi | Departemen | Fokus utama |
|---|---|---|
| MKT-CSO | Sales & Marketing | Business growth, profitabilitas customer, forecast |
| MKT-CSO | CSO & PPIC | OTD, planning compliance, WIP, inventory |
| PROD | Produksi Plating | OEE, reject, rework, konsumsi kimia, produktivitas 6 line |
| PROD | Engineering & Utility (WWTP) | Air, energi, kimia, baku mutu limbah, B3 |
| PROD | Maintenance | PM, MTTR/MTBF, critical spare, biaya maintenance |
| MSQA | QA / QC | Quality outflow, CTQ, audit proses, RCA/CAPA, PPM |
| MSQA | Incoming, FG & Delivery | Penerimaan, inventory, WIP, pengiriman |
| ADM | Purchasing / Procurement | Cost saving, supplier OTD/defect, audit supplier |
| ADM | Finance & Accounting | Budget, DSO/AR, cash flow, profitability, reporting |
| ADM | IT & Software Development | Uptime, digitalisasi, akurasi integrasi, keamanan |
| HRGA | HR & GA | Training, appraisal, absenteeism, turnover, engagement |
| HRGA | SHE / Safety | LTIFR, HIRADC, APD, unsafe closure, drill |

**6 line produksi:** PZ6, PZIR, PN1 (Nikel), PBR (Barrel), PHC, PEN. Setiap line memiliki KPI produktivitas DM²/man-hour sendiri (target: PZ6 475, PZIR 118, PN1 165, PBR 1.000, PHC 25, PEN 144) dan dapat difilter pada proses sinkronisasi ERP.

Bobot KPI setiap departemen **wajib 100%**. Total katalog awal: **109 KPI**, **24 pemetaan ERP** (18 lewat REST API + 6 lewat database), sisanya diisi manual/CSV atau menunggu pemetaan tambahan.

---

## Integrasi ERP (read-only, real-time)

Ada dua jalur integrasi:

| Driver | Sumber | Kegunaan |
|---|---|---|
| `api` (disarankan) | Tabel ERP lokal (replika) lewat `ErpApiService` → `EpindoTableApiService`, tanpa HTTP | Agregat siap pakai: OEE, NG, QCPC, incoming, downtime, produktivitas OPAC per line |
| `database` | MySQL ERP `project_epindo` (`192.168.1.121:3306`) | Query tabel/kolom langsung (read-only) |
| `auto` | Keduanya | Menjalankan pemetaan `api` dan `sql` yang aktif |

Aplikasi KPI **hanya membaca** data ERP. Jangan pernah memakai akun ERP dengan hak tulis. Driver `api` tidak memerlukan API key; untuk driver database gunakan user read-only atau read-replica.

### Konfigurasi `.env`

```dotenv
ERP_ENABLED=true
ERP_DRIVER=api
ERP_API_TIMEOUT=20
ERP_API_VERIFY=true

# Driver database membaca replika master di database lokal (DB_*); tidak ada kredensial server master.

ERP_SYNC_ON_DASHBOARD=false
ERP_SYNC_TTL=900
ERP_SYNC_STATUS=submitted
```

Klien eksternal (Power BI, AI) memanggil `/api/v1/epindo/*` dan `/api/v1/ai/*` dengan header `X-API-Key` (atau `Authorization: Bearer`) berisi nilai `EPINDO_API_KEY`, atau dengan sesi login. Endpoint `/api/v1/kpi/*`, `/api/v1/master/*`, `/api/v1/report/*`, `/api/v1/sales-target`, dan `/api/v1/surat-perintaan-perbaikan` hanya menerima sesi login. Allowlist endpoint ERP ada di `config/erp.php` (`catalog`, `forecast-hours`, `customer-incoming`, `production-capacity`, `jig-availability`, `manpower`, `maintenance-downtime`, `quality-ng`, `qcpc-chemical`, `qcpc-parameters`, `oee-analytics`).

Jika `ERP_ENABLED=false` atau koneksi gagal, seluruh KPI tetap dapat diisi manual atau lewat import CSV. Nilai realisasi menyimpan `source` (`erp`, `manual`, `import`, `machine`, `api`) dan halaman Integrasi menampilkan nilai terakhir, waktu sinkron, serta error per pemetaan.

### Kamus Data ERP (`config/epindo.php`)

Pemetaan antara aplikasi dan tabel eksisting `project_epindo` disimpan di satu tempat, `config/epindo.php`, dan ditampilkan pada halaman **Integrasi → Kamus Data ERP**:

- **Line** — kode kanonik aplikasi (`PZ6`, `PZIR`, `PN1`, `PBR`, `PHC`, `PEN`), kode ERP (`PHC` ditulis `PHC1`), alias, serta tabel `inspeksi_*`, `ng_inspeksi_*`, `shift_*`, dan `loading_*` per line.
- **Master data** — `tb_line`, `mstcustomer`, `part_all`, `karyawan_all`, `users`, `departemen_karyawan`, `divisi_karyawan`.
- **Sumber KPI/OPAC** — kelompok metrik (produktivitas, NG internal, incoming customer, delivery/OTD, maintenance, QCPC, finance, utilitas, people) beserta tabel asalnya.

Dengan pemetaan ini, KPI dan OPAC membaca sumber yang sama dengan ERP: `laporan_spv` + `isi_laporan_spv` untuk produktivitas, `item_laporan_cso` yang berelasi ke `laporan_spv` (bukan `laporan_cso`) untuk delivery, dan `inspeksi_*` per line untuk NG internal. Kode `PHC1` selalu dinormalisasi menjadi `PHC` (`ProductionLine::normalizeErpCode()`).

### Sinkronisasi

```powershell
$php = 'C:\Users\sudad\tools\php85\php.exe'

# periode berjalan
& $php artisan erp:sync

# periode tertentu + hanya KPI tertentu
& $php artisan erp:sync 2026-12 --kpi=MKT-01 --kpi=CSO-01

# filter line, uji hitung, atau langsung setujui
& $php artisan erp:sync 2026-12 --line=PZ6 --dry-run
& $php artisan erp:sync 2026-12 --approve
```

- Penjadwal (`routes/console.php`) menjalankan `opac:sync-master` tiap jam menit 0 dan `erp:sync` menit 10, dengan `withoutOverlapping`. `kpi:sync-system` tidak dijadwalkan karena menulis realisasi berstatus Approved dan melewati review. Di production sinkron hanya berjalan lewat jadwal; tombol sinkron manual dan route-nya mengembalikan 404. Di luar production tombol di halaman Integrasi tetap tersedia.
- Realisasi yang sudah **disetujui** (manual maupun hasil ERP) tidak ditimpa kecuali memakai `--force`; ini menjaga integritas approval.
- Periode **tertutup/terkunci** tidak menerima sinkronisasi.
- Setiap sinkronisasi dicatat di `integration_logs` dan audit log.

### Format pemetaan (`erp_metric_mappings`)

Satu KPI memiliki satu pemetaan. Kolom `source_type` menentukan jalur: `api` atau `sql`.

**Pemetaan API** (`source_type = api`):

| Kolom | Contoh | Keterangan |
|---|---|---|
| `api_endpoint` | `production-capacity` | Nama endpoint pada allowlist |
| `api_scope` | `summary`, `record`, `overall` | Bagian respons yang dibaca |
| `api_line` | `PZ6` | Line untuk scope `record` (opsional) |
| `api_field` | `opac_prod_actual` | Nama field numerik |
| `api_aggregate` | `avg`, `sum`, `min`, `max`, `count`, `first` | Agregasi bila scope `record` tanpa line |

**Pemetaan SQL** (`source_type = sql`) memakai JSON numerator/denominator:

```json
{
  "table": "inspeksi",
  "date_column": "created_at",
  "value_column": "part_ng",
  "aggregation": "sum",
  "filters": [
    {"column": "line", "operator": "=", "value": "{line}"}
  ],
  "joins": [
    {"table": "laporan_spv", "first": "isi_laporan_spv.id_laporan",
     "second": "laporan_spv.id", "type": "inner"}
  ]
}
```

- `aggregation`: `sum`, `count`, `avg`, `min`, `max`, `distinct_count`.
- `result_type`: `value`, `percent`, `ppm`, `ratio`; hasil dapat dikali/dibagi lewat `result_multiplier` / `result_divisor`.
- Placeholder: `{year}`, `{month}`, `{period}`, `{date_start}`, `{date_end}`, `{line}`.
- Hanya tabel/kolom pada `config/erp.php` (`allowlist`) yang boleh dipakai. Validasi mapping menolak tabel/kolom/operator di luar allowlist.

**Pemetaan API aktif (18):** OEE (`oee-analytics`), efisiensi loading & produktivitas OPAC total serta 6 line (`production-capacity`), NG internal (`quality-ng`), kepatuhan QCPC/CTQ (`qcpc-parameters`), incoming material (`customer-incoming`), downtime & availability (`maintenance-downtime`).

**Pemetaan SQL cadangan (6):** sales vs target (`invoice`/`kapasitas_target_sales`), OTD (`item_laporan_cso`), reject (`inspeksi`), air (`air`), claim PPM (`laporan_qc_delivery_claim`), dan defect incoming subcon (`inspeksi_incoming_subcon`). Pemetaan SQL hanya dipakai bila `ERP_DRIVER=database` atau `auto`.

---

## Teknologi

| Komponen | Versi / pilihan |
|---|---|
| Framework | Laravel 13 (terkunci di 13.45) |
| PHP | 8.5 atau lebih baru (samakan dengan eaisy-v2; `config/database.php` memakai `Pdo\Mysql`) |
| Database | SQLite untuk lokal; MySQL untuk production (`DB_CONNECTION=mysql`) |
| Frontend | Blade; Tailwind (Vite), Alpine.js, Chart.js, dan pustaka lain disajikan dari `public/` (tanpa CDN); Echo (Reverb) lewat Vite |
| Build tool | Vite (`npm run build`). Nilai `VITE_*` dibakar saat build |

---

## Menjalankan aplikasi (Windows)

Toolchain yang dipakai di mesin ini:

- PHP 8.5: `C:\Users\sudad\tools\php85\php.exe`
- Composer: `C:\Users\sudad\tools\composer.phar`

```powershell
Set-Location 'C:\Users\sudad\epindo-terpadu'

# 1. Siapkan environment
Copy-Item .env.example .env
C:\Users\sudad\tools\php85\php.exe artisan key:generate

# 2. Migrasi + data demo (LOKAL SAJA: perintah ini menghapus seluruh tabel)
C:\Users\sudad\tools\php85\php.exe artisan migrate:fresh --seed

# 3. Jalankan seluruh layanan (Laravel + Reverb + queue)
.\start-server.bat

# atau lewat Composer
composer start
```

Atau jalankan manual di terminal terpisah:

```powershell
# Terminal 1 - Laravel
C:\Users\sudad\tools\php85\php.exe artisan serve --host=127.0.0.1 --port=8000

# Terminal 2 - Reverb (WebSocket real-time)
C:\Users\sudad\tools\php85\php.exe artisan reverb:start --host=127.0.0.1 --port=8080

# Terminal 3 - Queue worker
C:\Users\sudad\tools\php85\php.exe artisan queue:work --tries=1
```

Buka **http://127.0.0.1:8000**.

Perintah di atas untuk pengembangan. Di production jangan memakai `artisan serve`, `migrate:fresh`, atau `db:seed`; ikuti bagian **Deploy produksi**.

`start-server.bat` otomatis menyalakan Reverb dan tidak akan menjalankan ulang
layanan yang sudah aktif (port `8000`/`8080` terpakai, atau queue worker sudah
berjalan). Setiap layanan dibuka di jendela terpisah dengan status minimized.

### Shortcut & autostart

Shortcut **EPINDO ERP & KPI** (ikon logo EPINDO) sudah dibuat di dua lokasi:

| Lokasi | Fungsi |
|---|---|
| Desktop | Menyalakan seluruh layanan dengan sekali klik |
| `%APPDATA%\Microsoft\Windows\Start Menu\Programs\Startup` | Menyalakan layanan otomatis saat Windows login |

Karena shortcut Startup ada, aplikasi langsung siap dipakai setelah login tanpa
perlu membuka terminal. Jika tidak ingin menyala otomatis, hapus shortcut di
folder Startup tersebut (Desktop tetap bisa dipakai manual).

Untuk mode pengembangan dengan hot reload Vite, gunakan:

```powershell
composer dev
```

Perintah itu menjalankan server, queue, Reverb, dan Vite sekaligus.

> Jika `php` di `PATH` sudah versi 8.5+, cukup gunakan `php artisan ...`.

---

## Deploy produksi

Database production dipakai bersama aplikasi eaisy-v2, jadi aturan berikut wajib diikuti:

- Gunakan PHP 8.5 (sama dengan eaisy-v2) dengan ekstensi di bawah ini.
- Atur `APP_ENV=production` dan `APP_DEBUG=false`. Dalam mode ini aplikasi menolak perintah destruktif dan seeder demo.
- **Aset tanpa internet.** Build dilakukan di mesin dev, bukan di server: `npm ci && npm run build` dengan nilai `VITE_REVERB_*` final. Salin `public/build`, `public/vendor`, dan `public/assets` bersama kode. Aplikasi tidak memuat resource dari CDN; test `ViewAssetsAreLocalTest` menjaga aturan ini.
- **Tidak ada queue worker.** Tidak ada job yang dikirim ke antrean; `start-server.bat` hanya untuk pengembangan.
- **Laporan audit** disimpan di `docs/audit/` (di luar `public/`) dan hanya diunduh pengguna yang sudah login, lewat menu Panduan.
- Migrasi dengan `php artisan migrate --force`. Bootstrap master data hanya sekali, lalu buat super admin pertama:

  ```powershell
  php artisan db:seed --class=ProductionBootstrapSeeder --force
  php artisan epindo:create-admin
  ```

  Bootstrap menolak berjalan bila katalog KPI sudah berisi.
- Web server: IIS dengan `public/web.config` (URL Rewrite). Reverb berjalan sebagai layanan terpisah: `php artisan reverb:start --host=0.0.0.0 --port=8080` (mis. lewat NSSM). Batasi port dengan firewall.
- Variabel penting: `REVERB_SERVER_HOST`, `REVERB_ALLOWED_ORIGINS` (origin situs, dipisah koma), `VITE_REVERB_HOST` (nama host yang diketik pengguna; dibakar saat `npm run build`), dan `SESSION_SECURE_COOKIE=false` untuk akses HTTP.
- **Penjadwal wajib aktif.** Laravel scheduler perlu dipicu tiap menit. Pilih salah satu:
  - Windows Task Scheduler: tugas tiap 1 menit, program path lengkap `php.exe` (alias `php8` tidak dikenali), argumen `artisan schedule:run`, folder kerja folder proyek, centang *Run whether user is logged on or not*, dan *Do not start a new instance*.
  - NSSM: layanan `php.exe artisan schedule:work` (mirip layanan Reverb), startup *Automatic*.
  - Cek dengan `php artisan schedule:list` (harus memuat dua perintah sinkron di atas: opac:sync-master dan erp:sync).
- Lihat juga bagian **Sinkronisasi**: penarikan data tidak lagi lewat tombol di production.
- Sebelum migrasi: cadangkan database (`migrate` menambah kolom ke tabel `users` milik bersama). Pastikan tabel `migrations` sudah mencatat tiga migrasi dasar `0001_01_01_*` (dicatat oleh eaisy-v2; migrasi dasar kini melewati tabel yang sudah ada). Bandingkan tabel yang akan dibuat migrasi (`database/migrations`) dengan `information_schema.TABLES`, lalu jalankan `php artisan migrate:status` serta `php artisan migrate --pretend --force`.
- Isi `.env` production minimal sebagai berikut. Aplikasi menolak boot bila `APP_DEBUG=true` atau `REVERB_APP_SECRET` masih `epindo-secret`.

  ```dotenv
  APP_ENV=production
  APP_DEBUG=false
  DB_CONNECTION=mysql
  LOG_STACK=daily
  LOG_LEVEL=warning
  ERP_ENABLED=true                    # tanpa ini, penarikan data ERP tidak berjalan
  ERP_SYNC_ON_DASHBOARD=false         # penarikan dilakukan jadwal, bukan saat dashboard dibuka
  CACHE_PREFIX=epindo-terpadu-
  SESSION_LIFETIME=120                # minimal sama dengan eaisy-v2
  REVERB_APP_SECRET=<acak, minimal 32 karakter>
  REVERB_ALLOWED_ORIGINS=<origin situs, dipisah koma>
  EPINDO_API_KEY=<acak; hanya bila ada klien Power BI/AI>
  ```

- Jangan jalankan `cache:clear` atau `optimize:clear`: keduanya menghapus tabel `cache` yang dipakai eaisy-v2. Pakai `config:clear` bila perlu.

- Setelah `.env` final, jalankan `php artisan config:cache`. Gunakan `config:clear` untuk membatalkannya. Jangan jalankan `route:cache`: `routes/web.php` memiliki route closure (`/`) yang membuat perintah itu gagal.
- Ekstensi PHP yang harus aktif di IIS: `curl`, `pdo_mysql`, `mbstring`, `openssl`, `fileinfo`, `zip`, dan `gd`.

---

## Akun demo

Hanya untuk lokal/dev. Akun ini dibuat `KpiMasterSeeder` (lewat `migrate:fresh --seed`) dan tidak dibuat di production.

Semua password: **`password`**

| Email | Role | Cakupan |
|---|---|---|
| `admin@kpi.test` | Super Admin | Semua fitur + master data |
| `direktur@kpi.test` | Manajemen | Lihat seluruh perusahaan, approve |
| `kadiv.produksi@kpi.test` | Kepala Divisi | Divisi Produksi |
| `kadep.plating@kpi.test` | Kepala Departemen | Produksi Plating (input + approve) |
| `staff.plating@kpi.test` | Staf | Produksi Plating (input) |
| `viewer@kpi.test` | Pengamat | Lihat seluruh perusahaan (read-only) |

Akun lain mengikuti pola `kadiv.<divisi>@kpi.test`, `kadep.<departemen>@kpi.test`, dan `staff.<departemen>@kpi.test`.

---

## Hak akses

| Role | Input realisasi | Approve | Master data | Lihat seluruh perusahaan |
|---|---|---|---|---|
| Super Admin | ✅ | ✅ | ✅ | ✅ |
| Manajemen | — | ✅ | — | ✅ |
| Kepala Divisi | — | ✅ | — | Divisi sendiri |
| Kepala Departemen | ✅ | ✅ | — | Departemen sendiri |
| Staf | ✅ | — | — | Departemen sendiri |
| Pengamat | — | — | — | ✅ |

Aturan tambahan:
- Pengajuan sendiri tidak dapat disetujui oleh diri sendiri (kecuali Super Admin).
- Hanya periode berstatus **Terbuka** yang dapat diisi/diajukan.
- Periode **Terkunci** tidak dapat diubah.

---

## Rumus penilaian

Pencapaian per KPI:

- `max`: `aktual / target`
- `min`: `target / aktual`
- `stabilize`: `1 - |aktual - target| / target`

Skor per KPI:

```
skor = bobot × min(pencapaian, cap)
```

- `cap` default **120%** (dapat diatur per KPI).
- Total bobot per departemen = **100%**, sehingga skor maksimum teoritis = **120**.
- Skor divisi = rata-rata skor departemen yang sudah terisi.
- Skor perusahaan = rata-rata skor divisi yang sudah terisi.

Grade:

| Skor | Grade | Predikat |
|---|---|---|
| ≥ 100 | A | Istimewa |
| ≥ 90 | B | Baik |
| ≥ 80 | C | Cukup |
| ≥ 70 | D | Kurang |
| < 70 | E | Kritis |

---

## Endpoint integrasi (ingest)

Sumber integrasi dibuat di menu **Integrasi** oleh Super Admin. Token hanya ditampilkan **sekali** saat dibuat/dirotasi.

```http
POST /api/ingest/{source_id}
Authorization: Bearer <token>
Content-Type: application/json

{
  "period": "2026-12",
  "submit": false,
  "items": [
    {
      "kpi_code": "PRD-07",
      "department_code": "PRD",
      "actual_value": 47.2,
      "note": "dari MES"
    }
  ]
}
```

Perilaku:

- `period` format `YYYY-MM`; periode dibuat otomatis jika belum ada.
- `submit: true` → realisasi langsung berstatus **Diajukan**; `false` → **Draft**.
- Realisasi yang sudah **Disetujui** tidak akan ditimpa.
- `department_code` opsional, tetapi wajib jika kode KPI dipakai di lebih dari satu departemen.
- Respons: `{ ok, period, processed, skipped, errors[] }`.
- Token salah/ tidak ada → `401`.

Alternatif header token: `X-Ingest-Token: <token>`.

---

## Perintah berguna

```powershell
$php = 'C:\Users\sudad\tools\php85\php.exe'

& $php artisan erp:sync                # tarik realisasi dari ERP (manual)
& $php artisan test                    # jalankan test suite (lokal)
& $php artisan route:list              # daftar route
& $php artisan config:clear            # bersihkan cache konfigurasi
```

**Dilarang di production**, karena database dipakai bersama aplikasi lain: `migrate:fresh`, `migrate:refresh`, `migrate:reset`, `migrate:rollback`, `db:wipe`, dan `db:seed` (selain `ProductionBootstrapSeeder`). Aplikasi memblokir sebagian besar perintah itu. `cache:clear` dan `optimize:clear` juga tidak boleh dipakai, karena menghapus tabel `cache` yang dipakai eaisy-v2.

---

## Struktur singkat

```
app/
  Console/Commands/      SyncErpData (erp:sync)
  Enums/                 Role, Polarity, ActualStatus, PeriodStatus
  Http/Controllers/      Auth, Dashboard, Divisi, Departemen, KPI,
                         Periode, Realisasi, Approval, Laporan,
                         Pengguna, Integrasi, Api\Ingest
  Models/                Division, Department, ProductionLine, Kpi,
                         KpiPeriod, KpiTarget, KpiActual,
                         ErpMetricMapping, IntegrationSource,
                         IntegrationLog, AuditLog, User
  Services/              KpiScoringService, ErpQueryService,
                         ErpApiService, ErpSyncService, AuditLogger
config/erp.php           driver API/database, allowlist endpoint/tabel, TTL
config/kpi.php           cap, grade, perspektif, polaritas
database/seeders/        KpiMasterSeeder, ErpMetricMappingSeeder,
                         DemoDataSeeder
resources/views/         layouts, auth, dashboard, actuals,
                         approvals, reports, divisions, departments,
                         kpis, periods, users, integrations
tests/Feature/           alur input → submit → approve, ingest, CSV,
                         export CSV/PDF, sinkronisasi ERP
tests/Unit/              rumus pencapaian, cap, grade
```

---

## Verifikasi

- **110 test** lulus (**382 assertions**) pada `main` (11 Desember 2026), mencakup:
  - alur simpan → ajukan → setujui,
  - penolakan akses lintas departemen,
  - larangan menyetujui pengajuan sendiri,
  - ingest token valid/invalid dan perlindungan data yang sudah disetujui,
  - export CSV dan PDF,
  - download template dan import CSV realisasi,
  - pembatasan halaman Integrasi hanya untuk Super Admin,
  - dashboard tiap role,
  - kalkulasi sinkronisasi ERP database, filter line, proteksi data yang sudah disetujui (manual & ERP),
  - pembatasan KPI line-specific saat sinkronisasi per line,
  - penolakan sinkronisasi pada periode terkunci,
  - validasi mapping di luar allowlist,
  - sinkronisasi REST API: field summary, record per line, header API key, dan kegagalan field tidak ditemukan (`Http::fake`),
  - normalisasi kode line ERP (`PHC1` → `PHC`) dan pemetaan tabel eksisting `project_epindo`,
  - katalog "Kamus Data ERP" pada halaman Integrasi.
- Seed menghasilkan **5 divisi, 12 departemen, 6 line produksi, 109 KPI, 24 pemetaan ERP (18 API + 6 SQL), 32 pengguna, 6 periode**, serta sekitar **640 realisasi demo** (status periode berjalan dibangkitkan acak); seluruh bobot departemen = 100%.
- Sinkronisasi API live ke ERP `http://127.0.0.1:8000`: 18 pemetaan diproses, 0 gagal (nilai OEE 80,8; NG 0,87%; QCPC 76,1; incoming 94,5%; downtime 10,83 jam).
- Ingest live diuji: token valid → `200`, token salah → `401`.
