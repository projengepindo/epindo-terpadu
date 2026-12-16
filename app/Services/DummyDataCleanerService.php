<?php

namespace App\Services;

use App\Models\KpiActual;
use App\Models\Part;
use App\Models\PartReturn;
use App\Models\ProductionTrial;
use App\Models\SalesTargetMonthly;
use App\Models\SuratJalan;
use Illuminate\Support\Facades\DB;

/**
 * Menghapus seluruh data dummy ERP/KPI secara atomik saat sinkronisasi
 * dengan server induk (project_epindo) berhasil dilakukan.
 */
class DummyDataCleanerService
{
    public function __construct(
        private readonly AuditTrailService $audit,
    ) {}

    /**
     * Query seluruh KpiActual yang berasal dari data dummy / DemoDataSeeder
     * (tidak menyentuh realisasi hasil sinkron ERP live atau modul PM).
     */
    private function dummyKpiActualsQuery()
    {
        return KpiActual::query()
            ->where(function ($q) {
                $q->where('note', 'Data dummy untuk tampilan awal')
                    ->orWhere('note', 'Data awal, menunggu verifikasi ulang.')
                    ->orWhere('note', 'like', 'Tersinkron otomatis dari %.')
                    ->orWhere(function ($sub) {
                        $sub->where('source', 'manual')
                            ->whereNull('note');
                    });
            })
            ->where(function ($q) {
                $q->whereNull('note')
                    ->orWhere('note', 'not like', 'Sinkron otomatis dari ERP%');
            })
            ->where('source', '!=', 'pm_module');
    }

    /**
     * Hitung jumlah data dummy yang masih ada di database lokal.
     *
     * @return array<string, int>
     */
    public function count(): array
    {
        return [
            'part_returns' => PartReturn::where('barcode', 'like', 'DUMMY-%')->orWhere('barcode', 'like', 'PR-2026-001-BC')->count(),
            'surat_jalans' => SuratJalan::where('barcode', 'like', 'DUMMY-%')->orWhere('barcode', 'like', 'SJ-2026-001-BC')->count(),
            'production_trials' => ProductionTrial::where('barcode', 'like', 'DUMMY-%')->count(),
            'parts' => Part::where('code', 'like', 'DUMMY-%')->orWhere('code', 'PART-001')->count(),
            'kpi_actuals' => $this->dummyKpiActualsQuery()->count(),
            'sales_targets' => SalesTargetMonthly::where('note', 'like', '%dummy%')->count(),
        ];
    }

    /**
     * Hapus semua data dummy ERP/KPI dalam satu transaksi.
     *
     * @return array<string, int> Jumlah baris yang dihapus per tabel
     */
    public function purge(string $reason = 'Sinkronisasi ERP berhasil'): array
    {
        $deleted = [];

        DB::transaction(function () use (&$deleted) {
            $deleted['part_returns'] = PartReturn::where('barcode', 'like', 'DUMMY-%')
                ->orWhere('barcode', 'like', 'PR-2026-001-BC')
                ->delete();

            $deleted['surat_jalans'] = SuratJalan::where('barcode', 'like', 'DUMMY-%')
                ->orWhere('barcode', 'like', 'SJ-2026-001-BC')
                ->delete();

            $deleted['production_trials'] = ProductionTrial::where('barcode', 'like', 'DUMMY-%')->delete();

            $deleted['parts'] = Part::where('code', 'like', 'DUMMY-%')
                ->orWhere('code', 'PART-001')
                ->delete();

            $deleted['kpi_actuals'] = $this->dummyKpiActualsQuery()->delete();

            $deleted['sales_targets'] = SalesTargetMonthly::where('note', 'like', '%dummy%')->delete();
        });

        $total = array_sum($deleted);
        if ($total > 0) {
            $this->audit->record("Auto-hapus {$total} data dummy ERP ({$reason})");
        }

        return $deleted;
    }
}
