# Audit CRUD Slave terhadap Tabel Master (Masa Transisi Replikasi)

- **Master**: `~/Development/erp_epindo_4` (DB `project_epindo`; salinan lokal ddev: MySQL 5.7, 500 tabel)
- **Slave**: `epindo-terpadu` (project ini; ddev: MySQL 8.0, 579 tabel)
- **Tanggal audit**: 2026-12-10 (revisi 4: keputusan pemilik + perbaikan A-1 diterapkan)
- **Sifat audit**: read-only. Kode aplikasi tidak diubah. Query ke DB hanya `SELECT` dan `information_schema`.
- **Cakupan data**: salinan lokal ddev, bukan server produksi `192.168.1.121` (tidak diakses).

## 0. Aturan dan fakta yang menjadi dasar audit

Ditetapkan pemilik project:

1. **Slave tidak boleh menulis langsung ke master.** Perubahan pada master hanya lewat API yang disediakan project `erp_epindo_4`. Cara lain dianggap tidak standar.
2. **Replikasi MySQL master → slave** dengan pengecualian (`replicate-ignore-table`, `project_epindo.*`): `cache`, `cache_locks`, `failed_jobs`, `job_batches`, `jobs`, `migrations`, `model_has_permissions`, `permissions`, `model_has_roles`, `password_reset_tokens`, `role_has_permissions`, `roles`, `sessions`, `users`. Tabel-tabel ini dimiliki slave dan boleh berbeda dari master.
3. **Sync lokal 5 menit (`epindo:sync`) tidak diperlukan setelah handoff** dan seharusnya ditiadakan. Sync hanya dipakai pada tahap pengembangan untuk menarik data.
4. **Tabel tambahan di slave di luar replika master boleh di-CRUD** karena tidak akan konflik dengan master.
5. **Tabel `users` slave dikustomisasi sendiri** dan tidak mengikuti master, sehingga tidak perlu terhubung ke master.
6. **Selisih data diabaikan**: kedua project masih tahap development, dan master (`erp_epindo_4`) diperlakukan sebagai pengganti produksi karena struktur dan jumlah tabelnya sama persis.
7. **API master akan ditambah bertahap**; saat ini hanya endpoint chemical di bawah.

Konsekuensi untuk audit: tabel master yang direplikasi bersifat **read-only di sisi slave**. Tulis ke tabel itu dari slave (lewat koneksi apa pun) melanggar aturan 1 dan, bila terjadi pada DB replika, dapat menghentikan replikasi (duplicate key / row tidak ditemukan).

### API tulis yang tersedia di master
Dari `erp_epindo_4/routes/api.php` (satu-satunya API), token Bearer statis (`services.chemical_line_api.token`, middleware `chemical.api.token`):

| Method | Path | Fungsi |
|---|---|---|
| `PUT/PATCH` | `/api/chemical/pemakaian-line` | update batch `jml_pemakaian_line` |
| `PUT/PATCH` | `/api/chemical/pemakaian-line/{table}/{id}` | update satu baris |

Hanya mengubah `jml_pemakaian_line` pada sumber chemical (`usage_chemical`, `mtc_chemical`, `ekstra_chemical`; `PemakaianChemicalLineService`). **Tidak ada API** untuk customer, forecast, part, loading, dan entitas lain. Slave saat ini tidak memanggil API ini (tidak ada panggilan HTTP tulis di kode slave).

Catatan: `config/erp.php` (`api.base_url` = `/api/v1/epindo`) merujuk endpoint yang **tidak ada** di master. Endpoint itu ditiru lokal oleh `ErpApiService` → `EpindoTableApiService` (hanya SELECT).

---

## 1. Ringkasan

| Kelas | Arti | Status |
|---|---|---|
| **A** | Slave menulis **langsung** ke tabel master | 1 pelanggaran (A-1), **sudah diperbaiki** (bagian 3) |
| **B** | Tabel yang dikecualikan dari replikasi (`users`, RBAC, dll.) | Sesuai desain, tidak ada temuan |
| **C** | Tabel slave-only yang diisi `epindo:sync` | 8 item; **diperbolehkan** (tabel slave-only). Jadwal sync sudah ditiadakan |
| **D** | Selisih data tabel master | **Diabaikan** (tahap development) |

**Hasil utama**
- Satu-satunya penulisan ke tabel master dari kode slave adalah **A-1** (`MarketingController`). Master **tidak menyediakan API** untuk operasi ini, jadi tidak ada jalur sah. Sesuai keputusan pemilik, fitur tersebut **telah dihapus** dari slave.
- Tidak ada kode slave yang menulis ke tabel master yang direplikasi lewat koneksi default DB slave. Satu-satunya model Eloquent bernama-master adalah `User → users`, yang dikecualikan dari replikasi.
- Migrasi slave tidak membuat atau mengubah tabel yang direplikasi (satu-satunya tabel bernama sama yang disentuh adalah `users`, yang dikecualikan).

---

## 2. Bukti dari database aktual

| Pengukuran | Hasil |
|---|---|
| Tabel master / slave / irisan nama | 500 / 579 / 500 |
| Tabel slave-only | 79 (tabel aplikasi KPI + 11 tabel dari master produksi, lihat bawah) |
| Baris identik (tidak kosong) / kosong di keduanya / berbeda | 437 / 41 / 22 |
| Model Eloquent slave yang memakai tabel bernama-master | 1 dari 63 (`User → users`) |

- Scan statis `app/`, `routes/`, `database/seeders`, `database/factories` untuk akses ke 500 nama tabel master (`table()`, `from()`, SQL mentah `INSERT/UPDATE/DELETE/ALTER/DROP`): **hanya `MarketingController` yang menulis**. Hit lain pada `LineLoadingController:482` adalah false positif (kata "update shift" pada docblock).
- 11 tabel ada di DB slave tetapi tidak di DB master lokal: `checksheet_ph`, `checksheet_ampere`, `checksheet_autonomous_mtc`, `monitor_temperatures`, `penambahan_chemical`, `laporan_pemagnetan`, `part_pemagnetan`, `verifikasi_dozing_pump`, `chemical_line_sync`, `features`, `personal_access_tokens`. Tidak ada di migrasi slave; tidak termasuk daftar pengecualian, jadi kemungkinan besar direplikasi dari master produksi (DB master lokal ddev lebih lama). Kode slave hanya **membaca** `monitor_temperatures` dan `checksheet_ph`/`ampere`.

---

## 3. Kelas A: Tulis langsung ke tabel master

### A-1. Modul Marketing: master customer & forecast (Severity: **Kritis**, melanggar aturan 1). **STATUS: SUDAH DIPERBAIKI**

Perbaikan yang diterapkan (2026-12-10), sesuai keputusan pemilik:
- `MarketingController`: dihapus `customerCreate`, `customerStore`, `customerEdit`, `customerUpdate`, `customerDestroy`, `forecastCreate`, `forecastStore`; import yang tak terpakai dibersihkan; docblock menyatakan modul hanya baca.
- `routes/web.php`: dihapus 7 rute tulis (`marketing.customer.create|store|edit|update|destroy`, `marketing.forecast.create|store`). Rute baca tetap: `marketing.customer.index|show`, `marketing.forecast.index`, dashboard, `cso-dashboard`, `karyawan`.
- View: dihapus `customer-form.blade.php` dan `forecast-form.blade.php`; tombol Tambah/Edit/Hapus dan tautan sidebar dibersihkan di `customer-index`, `forecast-index`, `index`.
- Tes baru `tests/Feature/MarketingMasterReadOnlyTest.php` (2 tes) memastikan tidak ada rute `marketing.*` selain GET/HEAD dan ketujuh rute di atas sudah tidak ada.

Uraian temuan asli (sebelum perbaikan):

`app/Http/Controllers/MarketingController.php:33-36`: `erp()` mengembalikan `DB::connection('epindo_master')`.

| Operasi | Tabel master | Method / baris | Rute |
|---|---|---|---|
| INSERT | `mstcustomer` | `customerStore` :146 | `POST marketing/customer` (`marketing.customer.store`) |
| UPDATE | `mstcustomer` | `customerUpdate` :224 | `PUT marketing/customer/{id}` (`marketing.customer.update`) |
| DELETE (hard) | `mstcustomer` | `customerDestroy` :250 | `DELETE marketing/customer/{id}` (`marketing.customer.destroy`) |
| INSERT | `customer_pencapaian_forecast_terendah` | `forecastStore` :308 | `POST marketing/forecast` (`marketing.forecast.store`) |

Rute di `routes/web.php` ±438-455. UI terkait: form customer (`marketing.customer-form`) dan form forecast (`marketing.forecast-form`).

**Mengapa melanggar**
- Menulis ke tabel master (`mstcustomer` 392 baris; forecast 4.339 baris) tanpa melalui API.
- Master tidak menyediakan API untuk customer maupun forecast (bagian 0), jadi operasi ini tidak bisa dipindahkan ke jalur sah.
- Tidak ada guard `EPINDO_MASTER_ENABLED`. Pelindung satu-satunya adalah hak user DB; pesan error `catch` ("koneksi ERP bersifat read-only") menandakan penulisan diasumsikan gagal. Begitu user master berhak tulis, operasi berhasil.
- Jika koneksi `epindo_master` diarahkan ke DB replika, penulisan merusak replikasi.
- `Rule::unique('epindo_master.mstcustomer', 'cus_code')` juga menyentuh master (baca, tidak melanggar).
- `customerDestroy` adalah hard delete; customer dirujuk `part_all` (2.591 part) dan tabel PO/SJ.

**Ke depan**: bila slave perlu mengubah customer/forecast, master harus menambah API terlebih dahulu (di luar lingkup slave). API master akan ditambah bertahap.

---

## 4. Kelas B: Tabel yang dikecualikan dari replikasi (sesuai desain)

Tidak ada temuan. Penyimpangan berikut **diharapkan** karena tabel dikecualikan dari replikasi:

| Tabel | Master | Slave | Keterangan |
|---|---|---|---|
| `users` | 304 | 353 | Skema berbeda (slave 21 kolom, master 9). `slave.username` = `master.email` untuk 304/304 baris. Slave menambah 49 user (ID 404-452) |
| `roles` / `permissions` | 45 / 29 | 10 / 66 | Slave memakai kolom `users.role`, bukan Spatie |
| `model_has_roles` / `model_has_permissions` / `role_has_permissions` | 303 / 41 / 15 | 15 / 112 / 149 | Salinan tidak dipakai kode slave |
| `migrations` | 246 | 62 | Riwayat migrasi masing-masing |

Pemeriksaan tambahan atas `users`:
- Kode slave tidak memetakan ID user master ke `users` slave. `LineWorkspaceService` :1101 dan :1137 membaca `users` dari **koneksi master** (`$m->table('users')`), bukan dari tabel slave. `MeetingAuditController` memakai `User::find` pada `pic_user_id` dari form (user slave).
- ID user slave 404-452 sama dengan ruang ID master (master berikutnya = 404). Karena `users` tidak direplikasi dan tidak ada pemetaan silang, ini tidak menimbulkan konflik di kode saat ini. Hanya perlu diingat jika kelak ada kolom master (mis. `created_by`) yang di-join ke `users` slave.
- Migrasi slave yang mengubah `users` (6 `Schema::table('users')`) aman karena tabel dikecualikan.

---

## 5. Kelas C: Tabel slave-only yang diisi `epindo:sync`

Tabel-tabel di bawah **bukan tabel master** (slave-only), jadi C/U/D lokal diperbolehkan dan tidak ada konflik dengan master. Satu-satunya persoalan: nilai hasil input manual ditimpa bila sync berjalan. Sync hanya alat bantu pengembangan dan seharusnya ditiadakan.

**Status (diterapkan 2026-12-10)**: jadwal otomatis `epindo:sync 2026` (tiap 5 menit) dan `erp:sync 2026-12` (tiap 15 menit) **dihapus** dari `routes/console.php` (`schedule:list`: tidak ada tugas terjadwal).

**Status (diterapkan 2026-12-11)**: lima tombol sync yang **menyalin** baris dari tabel replika ke tabel milik slave dihapus: `procurement.sync-erp`, `incoming.sync-erp`, `marketing-cso.sync-erp`, `preventive-maintenance.sync-erp`, `spareparts.sync-machines` (route, method controller, dan tombol di view). Alasannya: tabel replika A terus diisi replikasi master, sehingga salinan di tabel B membuat data ganda. Contoh yang terbukti: setiap breakdown `mtc_mesin` ikut terhitung sebagai SPP `ERP-MTC-*` di `repair_orders`, sehingga jumlah SPP pada metrik downtime ganda. Jam downtime master tidak terbukti ganda, karena `abnormality_hours` berasal dari laporan produksi. Data ERP tetap dibaca langsung dari replika lewat tab ERP yang sudah ada. Mesin baru untuk PM/Sparepart diinput manual. Baris salinan yang sudah ada tidak dibersihkan. Tes: `tests/Feature/ReplicaCopySyncRemovedTest.php`.

**Tidak diubah** (menghitung nilai KPI, bukan menyalin record): `integrations.erp.sync`, `api/v1/erp/sync-now`, `preventive-maintenance.kpi-sync`, command `erp:sync` dan service `ErpSyncService`/`SystemKpiSyncService`.

**Status (diterapkan 2026-12-11)**: sync OPAC diaktifkan kembali sebagai tombol manual `opac.kpi.sync-master` (hanya level >= 2) yang memanggil `OpacAggregationService::aggregate()`. Tidak ada jadwal otomatis. Sync ini menimpa nilai manual pada baris productivity, NG internal, dan budgeting di `opac_items`, serta menulis ulang `loading_items` dan `loading_shifts` dari replika (konflik C-1 dan C-2). Tes: `tests/Feature/OpacKpiSyncMasterTest.php`.

**Status OPAC (diterapkan 2026-12-10)**: agregasi OPAC/OEE (`EpindoMasterSyncService::syncFromMaster`, `syncLineShiftsFromMaster`) kini membaca **tabel replika di database lokal** (koneksi default), bukan koneksi `epindo_master`. `isConfigured()` berarti tabel replika wajib (`karyawan_all`, `kapasitas_target_productivity`, `laporan_spv`, `isi_laporan_spv`) tersedia. Rumus dan tampilan OPAC tidak berubah; `recalculateLocalSubsystems` (Cost Down, 5S, Safety, SS) tetap berjalan. Log sync mencatat sumber `replika-lokal/<db>`. Kredensial `EPINDO_MASTER_*` tidak lagi dibutuhkan untuk OPAC. Diuji pada DB slave ddev dalam transaksi yang di-rollback: headcount 292, 6 line terbaca, data kembali seperti semula. Konflik C-1 dan C-2 (input manual tertimpa saat agregasi dijalankan) tetap berlaku bila tombol sync dipakai.

**Status koneksi master (diterapkan 2026-12-10)**: seluruh akses ke data master dialihkan ke **database lokal** (replika). Koneksi `epindo_master` dan `erp` dihapus dari `config/database.php`; `config/erp.php` memakai koneksi default (`DB_CONNECTION`). Titik akses tunggal: `App\Support\MasterReplica` (`connection()`, `isAvailable()`, `databaseName()`); penjaga `EPINDO_MASTER_ENABLED` + kredensial diganti `MasterReplica::isAvailable()` (tabel penanda `mstcustomer`, `part_all`, `laporan_spv`, `karyawan_all` ada). 17 file di `app/` diubah (controller HRD, Utility, Incoming, Procurement, Sparepart, Preventive Maintenance, Marketing, Marketing CSO, Line Loading, Division Dashboard, Surat Permintaan Perbaikan, Import Dummy; service LineWorkspace, EpindoTableApi, MaterialMonitoring, PreventiveMaintenance, SystemKpiSync). Variabel `EPINDO_MASTER_*` dan `ERP_DB_*`/`ERP_CONNECTION` dihapus dari `.env.example` dan README; di `.env` lokal masih ada tetapi tidak dipakai lagi. Efek samping yang disengaja: modul yang dulu jatuh ke data contoh (karena `EPINDO_MASTER_ENABLED=false`) kini menampilkan data replika.

Tiga sisa juga sudah dibereskan: blok purge dummy yang mati di `ErpSyncService` dihapus beserta dependensi `DummyDataCleanerService`; penanda sumber data (`data_source`, badge "live ERP", badge sumber di widget OEE) dihapus seluruhnya; teks `notes` "Sinkron replika master …" dihapus (kolom `notes` nullable, dan `createCheckCard` menerima `?string`). Purge dummy tetap berjalan lewat `EpindoMasterSyncService` saat sync OPAC sukses.

Lanjutan: `MaterialMonitoringService` tidak lagi memakai data contoh (`sampleParts`, konstanta `CATALOG`) dan tidak lagi menyimpan `lastSource`. Bila replika tidak tersedia atau query gagal, daftar part kosong dan tabel menampilkan "Data tidak tersedia." `EpindoTableApiService` tidak lagi memakai `canQueryMaster()` maupun `data_source`; penjaga memakai `MasterReplica::isAvailable()`. Endpoint tetap membaca replika dengan fallback ke `master_line_metrics` (data hasil agregasi, bukan data contoh) bila query kosong atau gagal.

**Pesan admin dibersihkan (diterapkan 2026-12-10)**: pesan dan label yang menyebut replika dihapus. Penjaga "tabel replika belum tersedia" pada tombol sync di Procurement, Marketing CSO, Incoming, Sparepart dan Preventive Maintenance dihapus (asumsi: slave selalu punya tabel master). Akibatnya bila tabel hilang, aksi sync gagal dengan error, bukan pesan flash. Pesan sukses, gagal dan partial sinkronisasi OPAC kini netral; log sync mencatat sumber `database-lokal/<db>`. Judul bagian "(replika master …)" di HRD, Procurement, Incoming dan Marketing CSO dihapus. Penjaga Import Dummy dipertahankan karena melindungi aksi penghapusan data dummy; pesannya netral. Komentar kode dan docblock tidak diubah.

**Pembersihan modul OPAC dan penjaga replika (diterapkan 2026-12-10)**: 
- Rekalkulasi subsistem (Cost Down, 5S, Safety, SS) dipindah dari `EpindoMasterSyncService` ke `OpacSubsystemService::recalculate()`. `OpacKpiController` memakai service ini.
- Flag `erpEnabled` / `erpMasterEnabled` dan helper `isErpMasterEnabled()` di HRD, Marketing CSO, Utility, Procurement, Incoming dan Sparepart dihapus. Blok `@if` yang dibungkusnya sekarang selalu tampil, karena replika selalu tersedia. Flag `erpMachineCount` di Sparepart tetap dipakai sebagai jumlah mesin, bukan penjaga.
- Agregasi OPAC dan loading dipindah dari `EpindoMasterSyncService` ke `OpacAggregationService` (`aggregate()`, `aggregateLineShifts()`, `hasReplicaTables()`). Kelas ini tidak punya pemicu otomatis: tidak ada tombol, route, command `epindo:sync`, maupun jadwal. Bila agregasi perlu dijalankan lagi, pemicunya harus dibuat secara sengaja.
- Tombol "Sinkronisasi Sekarang" di tab sync OPAC, route `opac.kpi.sync-master`, dan method `OpacKpiController::syncMaster` dihapus.
- `command erp:sync` (integrasi ERP) tidak diubah.

Satu log sync di DB ddev: snapshot awal 2026-12-10 13:27.

| ID | Tabel slave | Sumber master | Sync | C/U/D lokal yang berbenturan | Dampak saat sync aktif |
|---|---|---|---|---|---|
| C-1 | `loading_shifts`, `loading_items` (19 / 131 baris) | `shift_*`, `loading_*` | `EpindoMasterSyncService::syncLineShiftsFromMaster` (:477-680): `updateOrCreate` + delete/insert ulang item bulan ≥ 11 | `LineLoadingController::updateNotes` :468, `storeItem` :488 | Item manual hilang; `catatan_loading`/`catatan_inspeksi` ditimpa master |
| C-2 | `opac_items` (21) | `inspeksi*`, `laporan_spv`, `budget_purch` | `syncFromMaster` (:396-440), `recalculateLocalSubsystems` (:687-735) | `OpacController::saveActuals` :146, `uploadActuals` :242, `updateItem` :344, `bulkUpdateActuals` :382 | Input manual baris productivity/ng_internal/budgeting tertimpa |
| C-3 | `maintenance_machines` (13, semuanya manual) | `listmesin_mtc` | `PreventiveMaintenanceController::syncFromErp` :327 (`updateOrCreate`) dan `SparepartController::syncMachinesFromErp` :241 (`firstOrCreate`) | `storeMachine` :249, `destroyPlan` :317 | Dua jalur sync semantik berbeda; kode ERP dipotong 40 vs manual 50 |
| C-4 | `procurement_suppliers` (0) | `supplier` | `ProcurementController::syncFromErp` :693 (`firstOrCreate`) | `storeSupplier` :677 | Dua sumber kebenaran (prefix `ERP-SUP-`) |
| C-5 | `procurement_stocks` (0) | `nonchemical_and_stok` | `syncFromErp` (`updateOrCreate` menimpa `stok_aktual`) | `storeStockUsage` :640 | Pemakaian stok lokal hilang |
| C-6 | `procurement_budgets`, `_items` (0) | `budget_purch`, `item_budget_purch` | `syncFromErp` (`firstOrCreate`) | `storeBudget` :169, `signBudget` :242, `storePp` :286 | Drift |
| C-7 | `incoming_receipts` (0) | `incoming` | `IncomingController::syncFromErp` :481 | `store` :146, `verifyActual` :206, buffing :249-321, `markCardLoaded` :412 | Nomor manual (`count()+1`) bisa bertabrakan |
| C-8 | `marketing_new_parts`, `marketing_regular_parts` (0) | `print_incoming_trial`, `part_all` | `MarketingCsoController::syncFromErp` | `storeNewPart` :266, `promoteToRegular` :410 | Part ganda (lokal vs `part_all`) |

C-1 sampai C-8 **bukan** penulisan ke master. Pada pola handoff, DB slave sudah memuat seluruh tabel master lewat replikasi, sehingga data bisa dibaca lokal tanpa sync.

**Keputusan pemilik (2026-12-11)**: tombol sync penyalin ditiadakan (lihat bagian 5 status). Modul yang membaca langsung dari replika tidak memerlukan sumber pengganti.

---

## 6. Kelas D: Selisih data tabel master (diabaikan)

Sesuai keputusan pemilik, selisih diabaikan karena kedua project masih tahap development dan master lokal setara produksi. Dicatat hanya sebagai referensi. Kode slave tidak menulis ke tabel-tabel ini (bagian 2). Selisih berasal dari waktu snapshot: salinan slave diambil sekitar 2026-12-02 (mis. `shift_pz6` terbaru 2026-12-02 di slave vs 2026-11-30 di master lokal), sedangkan DB master lokal berjalan terus (`usage_chemical` 2026-12-09, `mtc_chemical` 2026-12-10).

| Tabel | Master | Slave | Selisih |
|---|---|---|---|
| `absensi_x100c` | 269.440 | 269.445 | +5 |
| `analisa_dan_proses` | 239 | 243 | +4 |
| `ekstra_chemical` | 4.427 | 4.429 | +2 |
| `loading_barrel` | 252.299 | 252.300 | +1 |
| `loading_barrel_print_incoming` | 28.402 | 28.408 | +6 |
| `loading_phc` | 60.306 | 60.307 | +1 |
| `loading_pz6_print_incoming` | 21.827 | 21.833 | +6 |
| `shift_pz6` | 1.229 | 1.235 | +6 |
| `temp_loading_barrel` | 250.718 | 250.719 | +1 |
| `temp_loading_phc` | 59.609 | 59.610 | +1 |
| `view_pz6` | 325.814 | 325.819 | +5 |
| `pemakaian_chemical_line` | 0 | 6 | +6 |
| `mtc_chemical` | 2.087 | 2.086 | -1 |
| `notification_chemical_mtc` | 1.164 | 1.162 | -2 |
| `usage_chemical` | 65.778 | 65.776 | -2 |

Catatan: perbandingan memakai jumlah baris dan timestamp terbaru, bukan checksum per baris. Tabel dengan jumlah sama (437) tetap dapat berbeda isi.

---

## 7. Sudah diperiksa dan bersih

- **Hanya membaca master / tabel bernama-master**: `ErpQueryService`, `ErpApiService` (hanya mendelegasikan ke `EpindoTableApiService`, tanpa HTTP), `EpindoTableApiService`, `ErpSyncService` (hanya update `ErpMetricMapping`/`IntegrationSource` lokal), `DivisionDashboardController`, `HrdController`, `UtilityController`, `LineWorkspaceService`, `MaterialMonitoringService`, `PreventiveMaintenanceService`, `SystemKpiSyncService`, `SuratPermintaanPerbaikanController`, `SparepartController`, `IncomingController`, `ProcurementController` (sisi master).
- **Tabel organisasi slave independen**: `departments` (12) dan `divisions` (6) berbeda dari master `departemen_karyawan` (25), `divisi_karyawan` (7), `subdepartemen_karyawan` (43). Tidak ada sync; CRUD di `DepartmentController`/`DivisionController` tidak memengaruhi master.
- **Tanpa CRUD dari UI**: `parts`, `surat_jalans`, `part_returns`, `production_trials` (0 baris; hanya seeder dan `DummyDataCleanerService`).
- **Slave tidak memanggil API tulis master** (`/api/chemical/pemakaian-line`). Tidak ada fitur slave yang membutuhkannya saat ini.
- `tests/Feature/ErpSyncTest.php:515` meng-insert fixture ke koneksi `erp` (hanya pada test).

## 8. Pertanyaan terbuka

- ~~**Tombol sync manual, command, dan service sync**~~ **Selesai (2026-12-11)**: lima tombol penyalin dihapus, dan data dibaca langsung dari replika. Command `erp:sync` dan service KPI tetap ada karena menghitung nilai KPI.
- ~~**Tabel slave yang tidak ada di master lokal (bagian 2)**~~ **Keputusan pemilik (2026-12-11)**: tidak ditambahkan ke master dengan sengaja. Master akan menjadi data arsip pada masa transisi dari sistem lama ke sistem baru, sehingga tabel tersebut tidak dianggap selisih replikasi.
- ~~**`users` dan master**~~ **Selesai**: `LineWorkspaceService` tidak lagi membaca `users` dari koneksi master. Kolom `leader` dan `created_by` pada `planning_all` hanya berisi ID user master, sehingga tampilan Planning Produksi (`lines/home.blade.php` :3265, :3389, :3392) kini menampilkan `Leader #ID` dan `User #ID`. Tidak ada lagi akses ke `users` master di seluruh `app/`.
- Hak user DB `epindo_master` di produksi: apakah pernah diberi hak tulis? (tidak dapat diverifikasi dari ddev).

## 9. Batasan

- Hanya DB lokal ddev yang diperiksa; server produksi dan konfigurasi replikasi aktual tidak diakses (daftar pengecualian dari keterangan pemilik).
- Perilaku "tertimpa sync" (C-1, C-2, C-5) disimpulkan dari kode `updateOrCreate`/`delete+insert`; sync master tidak dijalankan.
- Nama tabel sumber pada sebagian baris C disimpulkan dari query sync.
