<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Integrasi ERP (read-only)
    |--------------------------------------------------------------------------
    |
    | Aplikasi KPI TIDAK PERNAH menulis ke database ERP. Koneksi di bawah ini
    | harus memakai user read-only / read-replica. Bila dinonaktifkan, seluruh
    | KPI tetap dapat diisi manual atau lewat import CSV.
    |
    */

    'enabled' => (bool) env('ERP_ENABLED', false),
    // Data master (project_epindo) direplikasi ke database lokal, sehingga dibaca
    // lewat koneksi default aplikasi.
    'connection' => env('DB_CONNECTION', 'mysql'),
    'source_name' => env('ERP_SOURCE_NAME', 'ERP EPINDO (project_epindo)'),
    'sync_on_dashboard' => (bool) env('ERP_SYNC_ON_DASHBOARD', false),
    'cache_ttl' => (int) env('ERP_SYNC_TTL', 900),
    'sync_status' => env('ERP_SYNC_STATUS', 'submitted'),

    /*
    |--------------------------------------------------------------------------
    | Driver integrasi
    |--------------------------------------------------------------------------
    |
    | api      = memakai REST API EPINDO (aplikasi ERP di http://127.0.0.1:8000)
    | database = memakai koneksi MySQL read-only langsung ke project_epindo
    | auto     = menjalankan kedua jenis pemetaan yang aktif
    |
    */

    'driver' => env('ERP_DRIVER', 'api'),

    /*
    |--------------------------------------------------------------------------
    | REST API EPINDO
    |--------------------------------------------------------------------------
    |
    | Aplikasi ERP EPINDO menyediakan endpoint agregat read-only di
    | /api/v1/epindo/*. Autentikasi memakai header X-API-Key (atau Bearer).
    | Endpoint di bawah ini adalah allowlist; mapping KPI tidak boleh
    | memanggil URL di luar daftar tersebut.
    |
    */

    'api' => [
        'base_url' => env('ERP_API_BASE_URL', 'http://127.0.0.1:8000/api/v1/epindo'),
        'api_key' => env('ERP_API_KEY', ''),
        // Kunci yang diterima dari klien eksternal (Power BI, AI) pada /api/v1/epindo/* dan /api/v1/ai/*.
        'inbound_key' => env('EPINDO_API_KEY', ''),
        'timeout' => (int) env('ERP_API_TIMEOUT', 20),
        'verify' => (bool) env('ERP_API_VERIFY', true),
        'endpoints' => [
            'catalog',
            'forecast-hours',
            'customer-incoming',
            'production-capacity',
            'jig-availability',
            'manpower',
            'maintenance-downtime',
            'quality-ng',
            'qcpc-chemical',
            'qcpc-parameters',
            'oee-analytics',
        ],
        'scopes' => ['summary', 'record', 'overall'],
        'aggregates' => ['first', 'avg', 'sum', 'min', 'max', 'count'],
    ],

    /*
    |--------------------------------------------------------------------------
    | Allowlist tabel & kolom ERP
    |--------------------------------------------------------------------------
    |
    | Hanya tabel dan kolom yang terdaftar di sini yang boleh dipakai sebagai
    | sumber pemetaan. Ini mencegah mapping liar / query di luar cakupan.
    | Daftar disusun dari ERD project_epindo.
    |
    */

    'allowlist' => [
        'isi_laporan_spv' => [
            'id', 'id_laporan', 'dmh_line', 'dmh_realisasi', 'jam_kerja', 'mp',
            'target_quality', 'target_dm_produksi', 'jumlah_orang_lembur',
            'jam_lembur', 'created_at',
        ],
        'laporan_spv' => ['id', 'line', 'tgl_start', 'tgl_mulai', 'tgl_selesai', 'created_at'],
        'laporan_qc_productivity' => [
            'id', 'line', 'inspeksi_dm', 'mh', 'nilai_productvity_dm_mh',
            'pencapaian_productvity_dm_mh', 'productivity_dm_mh', 'target', 'created_at',
        ],
        'laporan_qc_delivery_claim' => [
            'id', 'line', 'delivery_harian_dm', 'claim_dm', 'claim_ppm',
            'akumulasi_delivery_dm', 'akumulasi_claim_dm', 'akumulasi_claim_ppm', 'created_at',
        ],
        'item_laporan_cso' => [
            'id', 'id_laporan', 'nilai_delivery_persentase', 'nilai_incoming_persentase',
            'target_harian_delivery', 'target_akumulasi_delivery',
            'target_akumulasi_forecast', 'created_at',
        ],
        'incoming_laporan_cso' => [
            'id', 'id_laporan_cso', 'line', 'persentase_pencapaian',
            'akumulasi_plan_prod', 'created_at',
        ],
        'laporan_cso' => ['id', 'tgl_laporan', 'created_at'],

        'inspeksi' => ['id', 'jml_inspeksi', 'part_ok', 'part_ng', 'dm_ok', 'dm_ng', 'created_at'],
        'inspeksi_pz6' => ['id', 'jml_inspeksi', 'part_ok', 'part_ng', 'dm_ok', 'dm_ng', 'created_at'],
        'inspeksi_pzir' => ['id', 'jml_inspeksi', 'part_ok', 'part_ng', 'dm_ok', 'dm_ng', 'created_at'],
        'inspeksi_nikel' => ['id', 'jml_inspeksi', 'part_ok', 'part_ng', 'dm_ok', 'dm_ng', 'created_at'],
        'inspeksi_barrel' => ['id', 'jml_inspeksi', 'part_ok', 'part_ng', 'dm_ok', 'dm_ng', 'created_at'],
        'inspeksi_phc' => ['id', 'jml_inspeksi', 'part_ok', 'part_ng', 'dm_ok', 'dm_ng', 'created_at'],
        'inspeksi_pen' => ['id', 'jml_inspeksi', 'part_ok', 'part_ng', 'dm_ok', 'dm_ng', 'created_at'],
        'ng_inspeksi' => ['id', 'id_inspeksi', 'jenis_ng', 'ng_part', 'created_at'],
        'ng_inspeksi_pz6' => ['id', 'id_inspeksi', 'jenis_ng', 'ng_part', 'created_at'],
        'ng_inspeksi_pzir' => ['id', 'id_inspeksi', 'jenis_ng', 'ng_part', 'created_at'],
        'ng_inspeksi_nickel' => ['id', 'id_inspeksi', 'jenis_ng', 'jml_ng', 'created_at'],
        'ng_inspeksi_barrel' => ['id', 'id_inspeksi', 'jenis_ng', 'jml_ng', 'created_at'],
        'ng_inspeksi_phc' => ['id', 'id_inspeksi', 'jenis_ng', 'jml_ng', 'created_at'],
        'ng_inspeksi_pen' => ['id', 'id_inspeksi', 'jenis_ng', 'jml_ng', 'created_at'],

        'usage_chemical' => [
            'id', 'tgl', 'line', 'jml_pemakaian_line', 'standar_chemical',
            'jml_chemical_aktual', 'created_at',
        ],
        'pemakaian_chemical_line' => ['id', 'tgl', 'line', 'qty_pakai', 'created_at'],
        'air' => ['id', 'tgl', 'total_total', 'total_air50', 'total_airro', 'total_airrecycle', 'created_at'],
        'target_air' => ['id', 'bulan', 'tahun', 'line', 'rp_dm', 'created_at'],
        'target_listrik' => ['id', 'bulan', 'tahun', 'line', 'rp_dm', 'created_at'],

        'invoice' => ['id', 'tgl_invoice', 'total_amount', 'dpp', 'ppn', 'status', 'created_at'],
        'inspeksi_incoming_subcon' => [
            'id', 'tgl_sj', 'jml_ok', 'jml_ng', 'qty_sj', 'created_at',
        ],
        'mtc_mesin' => ['id', 'tgl', 'status', 'tipe', 'id_mesin', 'created_at'],
        'training_karyawan' => ['id', 'periode', 'id_karyawan_all', 'created_at'],
        'penilaian_karyawan' => ['id', 'periode', 'nilai_angka', 'nilai_huruf', 'created_at'],
        'lembur_karyawan' => [
            'id', 'tgl_mulai', 'tgl_selesai', 'jam_lembur_awal', 'jam_lembur_akhir', 'created_at',
        ],
        'karyawan_all' => ['id', 'status', 'divisi', 'sub_departemen', 'waktu_bergabung', 'created_at'],
        'absensi_x100c' => ['id', 'status', 'user_id', 'waktu', 'created_at'],

        'po_customer' => ['id', 'no_po', 'po_bln', 'po_thn', 'status', 'created_at'],
        'po_item' => ['id', 'po_id', 'qty_po', 'sisa_qty', 'created_at'],
        'item_po_customer' => ['id', 'po_id', 'part_id', 'qty_po', 'price_total', 'created_at'],
        'budget_purch' => ['id', 'bulan', 'tahun', 'departemen', 'status', 'created_at'],
        'item_budget_purch' => ['id', 'id_budget_purch', 'total_harga', 'qty', 'created_at'],
        'sj_customer' => ['id', 'tgl_terbit', 'cus_id', 'status', 'created_at'],
        'item_sj_customer' => ['id', 'sj_id', 'part_id', 'qty', 'created_at'],
        'delivery_note' => ['id', 'id_incoming', 'qty', 'created_at'],
        'item_plan_delivery' => ['id', 'id_plan_delivery', 'tgl_planning', 'qty', 'cus_id', 'created_at'],
        'forecast' => ['id', 'line', 'tgl_revisi', 'forecast_bln', 'forecast_thn', 'created_at'],
        'item_forecast' => ['id', 'id_forecast', 'qty', 'cus_id', 'created_at'],
        'planning_all' => ['id', 'line', 'tgl_shift', 'created_at'],
        'item_planning_all' => ['id', 'id_planning', 'planning_pcs', 'created_at'],

        'kapasitas_target_ng' => ['id', 'line', 'bulan', 'tahun', 'target_ng', 'created_at'],
        'kapasitas_target_productivity' => ['id', 'line', 'bulan', 'tahun', 'target_productivity', 'created_at'],
        'kapasitas_target_ppm' => ['id', 'line', 'bulan', 'tahun', 'target_ppm', 'created_at'],
        'kapasitas_target_sales' => ['id', 'bulan', 'tahun', 'target_sales', 'created_at'],
        'kapasitas_per_line' => ['id', 'line', 'kapasitas', 'created_at'],
        'kapasitas_jam_kerja' => ['id', 'line', 'tanggal', 'jam_kerja', 'created_at'],
        'kapasitas_man_power' => [
            'id', 'line', 'tanggal', 'loading', 'inspeksi_packing', 'packing',
            'engineering', 'ka_line', 'ka_qc', 'leader', 'leader_qc',
            'inspeksi_buffing', 'racking', 'hoist', 'created_at',
        ],
        'tb_line' => ['id', 'line', 'jml_shift', 'urutan_sales', 'created_at'],
    ],

    /*
    |--------------------------------------------------------------------------
    | Operator filter yang diizinkan
    |--------------------------------------------------------------------------
    */

    'operators' => ['=', '!=', '>', '>=', '<', '<=', 'in', 'not_in', 'like', 'not_like', 'null', 'not_null'],

];
