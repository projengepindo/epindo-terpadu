<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Identitas program
    |--------------------------------------------------------------------------
    |
    | Nama program menggambarkan isi aplikasi: ERP ISO 9001, OPAC, dan KPI
    | dalam satu platform. Nilai ini mengikuti APP_NAME di .env.
    |
    */

    'brand' => [
        'name' => env('APP_NAME', 'EPINDO ERP & KPI'),
        'tagline' => 'ERP · OPAC · KPI Terintegrasi',
        'company' => 'PT Elektroplating Superindo (EPINDO)',
    ],

    // Otomatis hapus semua data dummy saat sinkronisasi live ERP berhasil.
    'auto_purge_dummy_on_sync' => (bool) env('ERP_AUTO_PURGE_DUMMY', true),

    // Batas tanggal awal data yang disinkronkan dari ERP existing (default 1 Januari 2026).
    'sync_start_date' => env('EPINDO_SYNC_START_DATE', '2026-01-01'),

    // Periode berlaku penjadwalan & notifikasi Preventive Maintenance (di luar rentang ini tidak ada jadwal/notif).
    'pm_start_date' => env('EPINDO_PM_START_DATE', '2027-01-01'),
    'pm_end_date' => env('EPINDO_PM_END_DATE', '2027-12-31'),

    // Password proteksi sheet & struktur workbook hasil export Excel OPAC.
    'opac_excel_password' => env('OPAC_EXCEL_PASSWORD', 'EPINDO-OPAC'),

    /*
    |--------------------------------------------------------------------------
    | Peta line aplikasi ke tabel eksisting project_epindo
    |--------------------------------------------------------------------------
    |
    | Aplikasi memakai kode line kanonik 6 line: PZ6, PZIR, PN1, PBR, PHC, PEN.
    | Di database induk, PHC ditulis sebagai PHC1 sehingga perlu dinormalisasi
    | saat membaca maupun menulis. Tabel transaksi per line juga berbeda nama,
    | sehingga daftar ini menjadi satu-satunya sumber pemetaan.
    |
    */

    'lines' => [
        'PZ6' => [
            'name' => 'Line PZ6',
            'erp_code' => 'PZ6',
            'aliases' => ['PZ6'],
            'tables' => [
                'inspeksi' => 'inspeksi_pz6',
                'ng_inspeksi' => 'ng_inspeksi_pz6',
                'shift' => 'shift_pz6',
                'loading' => 'loading_pz6',
                'hanger' => 'hanger_pz6',
            ],
        ],
        'PZIR' => [
            'name' => 'Line PZIR',
            'erp_code' => 'PZIR',
            'aliases' => ['PZIR'],
            'tables' => [
                'inspeksi' => 'inspeksi_pzir',
                'ng_inspeksi' => 'ng_inspeksi_pzir',
                'shift' => 'shift_pzir',
                'loading' => 'loading_pzir',
                'hanger' => 'hanger_pz6',
            ],
        ],
        'PN1' => [
            'name' => 'Line PN1 (Nikel)',
            'erp_code' => 'PN1',
            'aliases' => ['PN1', 'NIKEL'],
            'tables' => [
                'inspeksi' => 'inspeksi_nikel',
                'ng_inspeksi' => 'ng_inspeksi_nickel',
                'shift' => 'shift_nikel',
                'loading' => 'loading_nikel',
                'hanger' => 'hanger_pz6',
            ],
        ],
        'PBR' => [
            'name' => 'Line PBR (Barrel)',
            'erp_code' => 'PBR',
            'aliases' => ['PBR', 'BARREL'],
            'tables' => [
                'inspeksi' => 'inspeksi_barrel',
                'ng_inspeksi' => 'ng_inspeksi_barrel',
                'shift' => 'shift_barrel',
                'loading' => 'loading_barrel',
                'hanger' => 'hanger_pz6',
            ],
        ],
        'PHC' => [
            'name' => 'Line PHC',
            'erp_code' => 'PHC1',
            'aliases' => ['PHC', 'PHC1'],
            'tables' => [
                'inspeksi' => 'inspeksi_phc',
                'ng_inspeksi' => 'ng_inspeksi_phc',
                'shift' => 'shift_phc',
                'loading' => 'loading_phc',
                'hanger' => 'hanger_pz6',
            ],
        ],
        'PEN' => [
            'name' => 'Line PEN',
            'erp_code' => 'PEN',
            'aliases' => ['PEN'],
            'tables' => [
                'inspeksi' => 'inspeksi_pen',
                'ng_inspeksi' => 'ng_inspeksi_pen',
                'shift' => 'shift_pen',
                'loading' => 'loading_pen',
                'hanger' => 'hanger_pz6',
            ],
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Master data project_epindo
    |--------------------------------------------------------------------------
    |
    | Tabel induk yang menjadi acuan kanonik saat aplikasi menyambungkan data
    | ERP (customer, part, line, karyawan, organisasi) ke KPI/OPAC.
    |
    */

    'master_tables' => [
        'line' => ['table' => 'tb_line', 'key' => 'line', 'label' => 'Master line (7 baris, termasuk PZ5 legacy)'],
        'customer' => ['table' => 'mstcustomer', 'key' => 'cus_id', 'label' => 'Master customer / partner'],
        'part' => ['table' => 'part_all', 'key' => 'id', 'label' => 'Master part (2.604 part)'],
        'employee' => ['table' => 'karyawan_all', 'key' => 'id', 'label' => 'Master karyawan aktif'],
        'user' => ['table' => 'users', 'key' => 'id', 'label' => 'Akun pengguna ERP'],
        'department' => ['table' => 'departemen_karyawan', 'key' => 'id', 'label' => 'Master departemen'],
        'division' => ['table' => 'divisi_karyawan', 'key' => 'id', 'label' => 'Master divisi'],
    ],

    /*
    |--------------------------------------------------------------------------
    | Sumber data KPI/OPAC per kelompok metrik
    |--------------------------------------------------------------------------
    |
    | Daftar ini dipakai untuk dokumentasi "Kamus Data ERP" pada halaman
    | Integrasi dan untuk memastikan pemetaan KPI menunjuk tabel yang ada.
    |
    */

    'kpi_sources' => [
        'productivity' => [
            'label' => 'Produktivitas DM²/MH (OPAC & KPI PRD)',
            'tables' => ['laporan_spv', 'isi_laporan_spv', 'kapasitas_target_productivity', 'laporan_qc_productivity'],
        ],
        'ng_internal' => [
            'label' => 'NG internal per line (OPAC & KPI QA)',
            'tables' => ['inspeksi', 'inspeksi_pz6', 'inspeksi_pzir', 'inspeksi_nikel', 'inspeksi_barrel', 'inspeksi_phc', 'inspeksi_pen', 'ng_inspeksi'],
        ],
        'customer_incoming' => [
            'label' => 'Kedatangan material customer (KPI CSO/INC)',
            'tables' => ['laporan_cso', 'incoming_laporan_cso', 'item_laporan_cso'],
        ],
        'delivery_otd' => [
            'label' => 'Delivery / OTD (KPI CSO)',
            'tables' => ['laporan_spv', 'item_laporan_cso', 'laporan_qc_delivery_claim'],
        ],
        'maintenance' => [
            'label' => 'Maintenance & downtime (KPI MNT/ENG)',
            'tables' => ['mtc_mesin', 'listmesin_mtc', 'repair_jig', 'tipe_jig'],
        ],
        'qcpc' => [
            'label' => 'Kepatuhan parameter proses QCPC',
            'tables' => ['hasil_analisa', 'item_hasil_analisa', 'monitor_temperatures', 'checksheet_ph', 'checksheet_ampere'],
        ],
        'finance' => [
            'label' => 'Penjualan, invoice & budget (KPI MKT/FIN)',
            'tables' => ['invoice', 'kapasitas_target_sales', 'budget_purch', 'item_budget_purch'],
        ],
        'utility' => [
            'label' => 'Air & utilitas (KPI ENG)',
            'tables' => ['air', 'usage_chemical', 'pemakaian_chemical_line'],
        ],
        'people' => [
            'label' => 'Karyawan, training & penilaian (KPI HRD)',
            'tables' => ['karyawan_all', 'training_karyawan', 'penilaian_karyawan', 'lembur_karyawan', 'absensi_x100c'],
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Daftar Hari Libur Nasional Indonesia (untuk penjadwalan PM & QA Schedule)
    |--------------------------------------------------------------------------
    */
    'national_holidays' => [
        // 2026
        '2026-01-01', // Tahun Baru 2026 Masehi
        '2026-01-16', // Isra Mikraj Nabi Muhammad SAW
        '2026-02-17', // Tahun Baru Imlek 2577 Kongzili
        '2026-03-19', // Hari Suci Nyepi (Tahun Baru Saka 1948)
        '2026-03-21', // Hari Raya Idul Fitri 1447 H
        '2026-03-22', // Hari Raya Idul Fitri 1447 H
        '2026-04-03', // Wafat Yesus Kristus
        '2026-04-05', // Kebangkitan Yesus Kristus (Paskah)
        '2026-05-01', // Hari Buruh Internasional
        '2026-05-14', // Kenaikan Yesus Kristus
        '2026-05-27', // Hari Raya Idul Adha 1447 H
        '2026-05-31', // Hari Raya Waisak 2570 BE
        '2026-06-01', // Hari Lahir Pancasila
        '2026-06-16', // Tahun Baru Islam 1448 H
        '2026-08-17', // Hari Kemerdekaan RI
        '2026-08-25', // Maulid Nabi Muhammad SAW
        '2026-12-25', // Hari Raya Natal

        // 2027
        '2027-01-01', // Tahun Baru 2027 Masehi
        '2027-01-05', // Isra Mikraj Nabi Muhammad SAW
        '2027-02-06', // Tahun Baru Imlek 2578 Kongzili
        '2027-03-09', // Hari Suci Nyepi
        '2027-03-10', // Hari Raya Idul Fitri 1448 H
        '2027-03-11', // Hari Raya Idul Fitri 1448 H
        '2027-03-26', // Wafat Yesus Kristus
        '2027-05-01', // Hari Buruh Internasional
        '2027-05-06', // Kenaikan Yesus Kristus
        '2027-05-17', // Hari Raya Idul Adha 1448 H
        '2027-05-20', // Hari Raya Waisak 2571 BE
        '2027-06-01', // Hari Lahir Pancasila
        '2027-06-06', // Tahun Baru Islam 1449 H
        '2027-08-17', // Hari Kemerdekaan RI
        '2027-08-14', // Maulid Nabi Muhammad SAW
        '2027-12-25', // Hari Raya Natal
    ],

];
