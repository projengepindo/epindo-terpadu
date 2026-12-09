<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Batas cap pencapaian
    |--------------------------------------------------------------------------
    |
    | Skor KPI tidak boleh tumbuh tanpa batas. Nilai cap di sini adalah batas
    | maksimum achievement (1.2 = 120% dari target) sebelum dikalikan bobot.
    |
    */
    'default_cap_percent' => (float) env('KPI_DEFAULT_CAP_PERCENT', 120),

    /*
    |--------------------------------------------------------------------------
    | Grade / predikat skor departemen
    |--------------------------------------------------------------------------
    |
    | Skor departemen = jumlah (bobot x achievement tercap) dari seluruh KPI
    | aktif. Total bobot tiap departemen adalah 100, sehingga skor maksimum
    | teoritis = 100 x (cap) = 120.
    |
    */
    'grades' => [
        ['min' => 100, 'label' => 'A', 'name' => 'Istimewa', 'color' => 'emerald'],
        ['min' => 90, 'label' => 'B', 'name' => 'Baik', 'color' => 'sky'],
        ['min' => 80, 'label' => 'C', 'name' => 'Cukup', 'color' => 'amber'],
        ['min' => 70, 'label' => 'D', 'name' => 'Kurang', 'color' => 'orange'],
        ['min' => 0, 'label' => 'E', 'name' => 'Kritis', 'color' => 'rose'],
    ],

    /*
    |--------------------------------------------------------------------------
    | Polaritas KPI
    |--------------------------------------------------------------------------
    */
    'polarities' => [
        'max' => 'Semakin tinggi semakin baik',
        'min' => 'Semakin rendah semakin baik',
        'stabilize' => 'Mendekati target (stabil)',
    ],

    'perspectives' => [
        'financial' => 'Keuangan',
        'customer' => 'Pelanggan',
        'internal' => 'Proses Internal',
        'learning' => 'Pembelajaran & Pertumbuhan',
    ],
];
