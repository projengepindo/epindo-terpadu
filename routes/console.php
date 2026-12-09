<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Sinkronisasi data master produksi, loading, lab, OPAC & OEE dari epindo_master setiap 5 menit.
Schedule::command('epindo:sync 2026')
    ->everyFiveMinutes()
    ->withoutOverlapping()
    ->runInBackground();

// Sinkronisasi realisasi KPI dari ERP berjalan otomatis setiap 15 menit bila ERP_ENABLED=true.
Schedule::command('erp:sync 2026-12')
    ->everyFifteenMinutes()
    ->withoutOverlapping()
    ->runInBackground();
