<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Penarikan data otomatis (tanpa tombol manual). Dijalankan berurutan per jam
// agar tidak saling menimpa; withoutOverlapping mencegah run ganda bila lambat.
Schedule::command('opac:sync-master')->hourlyAt(0)->withoutOverlapping();
Schedule::command('erp:sync')->hourlyAt(10)->withoutOverlapping();
Schedule::command('kpi:sync-system', [now()->year])->hourlyAt(20)->withoutOverlapping();
