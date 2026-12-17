<?php

namespace App\Console\Commands;

use App\Models\SolutionAnalysisSchedule;
use App\Services\SolutionAnalysisService;
use Carbon\Carbon;
use Database\Seeders\SolutionAnalysisSeeder;
use Illuminate\Console\Command;

class SyncSolutionAnalysisCommand extends Command
{
    protected $signature = 'solution-analysis:sync
        {--year= : Sinkronkan seluruh hasil analisa laboratorium untuk 1 tahun penuh (mis. 2026)}
        {--from= : Tanggal mulai (YYYY-MM-DD)}
        {--to= : Tanggal akhir (YYYY-MM-DD)}
        {--date= : Sinkronkan satu tanggal tertentu (YYYY-MM-DD)}
        {--today : Sinkronkan hanya tanggal hari ini (untuk scheduler rutin)}
        {--line= : Filter satu line produksi (PZ6/PZIR/PN1/PBR/PHC/PEN)}
        {--skip-standards : Lewati sinkronisasi standar analisa_dan_proses terlebih dahulu}
        {--force : Timpa juga hasil manual yang belum disetujui/dikunci}';

    protected $description = 'Sinkronkan hasil analisa laboratorium & checksheet dari ERP project_epindo (harian, rentang, atau 1 tahun penuh)';

    public function handle(SolutionAnalysisService $service): int
    {
        if (! $service->erpAvailable()) {
            $this->error('Koneksi database ERP project_epindo (epindo_master) tidak tersedia. Periksa konfigurasi EPINDO_MASTER_* di .env.');

            return self::FAILURE;
        }

        if (SolutionAnalysisSchedule::query()->where('is_active', true)->doesntExist()) {
            $this->warn('Master jadwal analisa larutan belum terisi. Menjalankan SolutionAnalysisSeeder...');
            $this->call('db:seed', ['--class' => SolutionAnalysisSeeder::class, '--force' => true]);
        }

        [$from, $to, $label] = $this->resolveRange();
        $line = $this->option('line') ? strtoupper(trim((string) $this->option('line'))) : null;
        $syncStandards = ! (bool) $this->option('skip-standards');
        $force = (bool) $this->option('force');

        $this->info("Memulai sinkronisasi analisa laboratorium ERP ({$label})".($line ? " · Line {$line}" : ' · Semua Line').'...');

        $startedAt = microtime(true);

        $summary = $service->syncRange($from, $to, [
            'line' => $line,
            'sync_standards' => $syncStandards,
            'force' => $force,
            'refresh_synced' => true,
            'progress' => fn (string $msg) => $this->line('  • '.$msg),
        ]);

        $elapsed = round(microtime(true) - $startedAt, 2);

        if (! empty($summary['error']) && (int) $summary['lab_synced'] === 0 && (int) $summary['checksheet_synced'] === 0) {
            $this->error('Sinkronisasi gagal: '.$summary['error']);

            return self::FAILURE;
        }

        $this->newLine();
        $this->info("Sinkronisasi selesai dalam {$elapsed} detik.");

        if ($syncStandards) {
            $std = $summary['standards'] ?? [];
            $this->line(sprintf(
                'Standar ERP (analisa_dan_proses): %d jadwal cocok (%d parameter), %d belum cocok.',
                (int) ($std['matched'] ?? 0),
                (int) ($std['parameters'] ?? 0),
                (int) ($std['unmatched'] ?? 0),
            ));
        }

        $this->line(sprintf(
            'Periode %s s.d. %s (%d hari berdata): Lab dibaca %d, dibuat %d slot baru, tersinkron %d item (diperbarui %d), dilewati terkunci %d, dilewati manual %d.',
            $summary['from'],
            $summary['to'],
            (int) $summary['dates_processed'],
            (int) $summary['lab_read'],
            (int) $summary['lab_created'],
            (int) $summary['lab_synced'],
            (int) $summary['lab_updated'],
            (int) $summary['lab_skipped_locked'],
            (int) $summary['lab_skipped_manual'],
        ));

        if ((int) $summary['checksheet_read'] > 0 || (int) $summary['checksheet_synced'] > 0) {
            $this->line(sprintf(
                'Checksheet pH/Suhu/Ampere: dibaca %d baris, tersinkron %d item.',
                (int) $summary['checksheet_read'],
                (int) $summary['checksheet_synced'],
            ));
        }

        $rows = [];
        foreach (($summary['by_line'] ?? []) as $lc => $st) {
            $rows[] = [
                $lc,
                number_format((int) ($st['lab_read'] ?? 0)),
                number_format((int) ($st['lab_created'] ?? 0)),
                number_format((int) ($st['lab_synced'] ?? 0)),
                number_format((int) ($st['checksheet_synced'] ?? 0)),
            ];
        }

        if ($rows !== []) {
            $this->table(
                ['Line', 'Lab ERP Dibaca', 'Slot Baru', 'Lab Tersinkron', 'Checksheet Tersinkron'],
                $rows
            );
        }

        return (int) ($summary['failed'] ?? 0) > 0 && (int) ($summary['lab_synced'] ?? 0) === 0
            ? self::FAILURE
            : self::SUCCESS;
    }

    /**
     * @return array{0: Carbon, 1: Carbon, 2: string}
     */
    private function resolveRange(): array
    {
        if ($this->option('today')) {
            $d = today()->startOfDay();

            return [$d, $d->copy(), 'Hari Ini '.$d->format('d-m-Y')];
        }

        if ($this->option('date')) {
            $d = Carbon::parse((string) $this->option('date'))->startOfDay();

            return [$d, $d->copy(), 'Tanggal '.$d->format('d-m-Y')];
        }

        if ($this->option('from') || $this->option('to')) {
            $from = $this->option('from')
                ? Carbon::parse((string) $this->option('from'))->startOfDay()
                : today()->startOfYear();
            $to = $this->option('to')
                ? Carbon::parse((string) $this->option('to'))->startOfDay()
                : today()->startOfDay();

            return [$from, $to, $from->format('d-m-Y').' s.d. '.$to->format('d-m-Y')];
        }

        $year = $this->option('year')
            ? max(2020, min(2035, (int) $this->option('year')))
            : (int) now()->year;

        return [
            Carbon::create($year, 1, 1)->startOfDay(),
            Carbon::create($year, 12, 31)->startOfDay(),
            "Tahun {$year}",
        ];
    }
}
