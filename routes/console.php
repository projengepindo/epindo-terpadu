<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Penarikan data otomatis (berurutan per jam agar tidak saling menimpa).
Schedule::command('opac:sync-master')
    ->hourlyAt(0)
    ->withoutOverlapping(30)
    ->runInBackground();

// Sinkronisasi realisasi KPI dari ERP berjalan otomatis tiap jam di menit ke-10 bila ERP_ENABLED=true.
Schedule::command('erp:sync '.now()->format('Y-m'))
    ->hourlyAt(10)
    ->withoutOverlapping(30)
    ->runInBackground();

// Sinkronisasi data master produksi, loading, lab, OPAC & OEE dari epindo_master setiap 5 menit.
Schedule::command('epindo:sync '.now()->year)
    ->everyFiveMinutes()
    ->withoutOverlapping(30)
    ->runInBackground();

// Sinkronisasi hasil analisa laboratorium & checksheet ERP harian setiap jam di menit ke-20.
Schedule::command('solution-analysis:sync --today --skip-standards')
    ->hourlyAt(20)
    ->withoutOverlapping(30)
    ->runInBackground();

// Generate jadwal uji QA harian (SST + Thiciency) setiap pagi pukul 06:00 WIB.
Schedule::command('qa:generate-schedule')
    ->dailyAt('06:00')
    ->withoutOverlapping(30)
    ->runInBackground();

// Generate jadwal CASS bulanan setiap tanggal 25 pukul 07:00 WIB.
Schedule::command('qa:generate-schedule --cass')
    ->monthlyOn(25, '07:00')
    ->withoutOverlapping(30)
    ->runInBackground();

// Cek jadwal kalibrasi/verifikasi jatuh tempo (H-30 / H-7 / overdue) setiap pagi pukul 06:15 WIB.
Schedule::command('qa-calibration:check-due')
    ->dailyAt('06:15')
    ->withoutOverlapping(30)
    ->runInBackground();

// Sinkronkan PIC alat ukur dari karyawan aktif setiap Senin pukul 06:40 WIB.
Schedule::command('qa-calibration:sync-pics')
    ->weeklyOn(1, '06:40')
    ->withoutOverlapping(30)
    ->runInBackground();

// Notifikasi H-1 / overdue tindak lanjut laporan harian produksi setiap pagi 07:00 WIB.
Schedule::command('produksi:check-due')
    ->dailyAt('07:00')
    ->withoutOverlapping(30)
    ->runInBackground();

// Sinkron supervisor line dari loading_shifts setiap hari jam 06:30 (sebelum notifikasi).
Schedule::command('produksi:sync-supervisors')
    ->dailyAt('06:30')
    ->withoutOverlapping(30)
    ->runInBackground();
// GENERATE PRODUCTION PLANNING: DISABLED TEMPORARY

// Indeks knowledge base Engineering AI Agent (QCPC, loading, laporan harian) setiap hari 02:30 WIB.
Schedule::command('eng-ai:index --months=12 --prune')
    ->dailyAt('02:30')
    ->withoutOverlapping(30)
    ->runInBackground();

// Sinkronkan dokumen baru ke Chroma (embedding Ollama) setiap hari 02:45 WIB.
Schedule::command('eng-ai:index --months=12 --embed')
    ->dailyAt('02:45')
    ->withoutOverlapping(30)
    ->runInBackground();

// Indeks SOP / manual / datasheet dari storage/app/eng-docs setiap hari 03:00 WIB.
// Opsi --prune membuang chunk yang file sumbernya sudah tidak ada.
Schedule::command('eng-ai:docs --prune')
    ->dailyAt('03:00')
    ->withoutOverlapping(30)
    ->runInBackground();

// Ambil pengetahuan eksternal open-access (arXiv, Europe PMC, forum, TDS)
// setiap hari 03:30 WIB. Hanya aktif bila ENG_AI_EXTERNAL_ENABLED=true.
Schedule::command('eng-ai:external')
    ->dailyAt('03:30')
    ->withoutOverlapping(30)
    ->runInBackground();

// Bangun ulang ontologi proses metal finishing di Neo4j setiap hari 04:00 WIB.
// Hanya aktif bila Neo4j berjalan (docker compose ... up -d neo4j).
Schedule::command('eng-ai:graph')
    ->dailyAt('04:00')
    ->withoutOverlapping(30)
    ->runInBackground();
