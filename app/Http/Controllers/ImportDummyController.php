<?php

namespace App\Http\Controllers;

use App\Services\AuditLogger;
use App\Services\DummyDataCleanerService;
use Illuminate\Http\Request;

/**
 * Manajemen Data Dummy: menghapus data dummy yang tersisa di database lokal.
 */
class ImportDummyController extends Controller
{
    public function __construct(
        private readonly DummyDataCleanerService $dummyCleaner,
    ) {}

    private function abortInProduction(): void
    {
        abort_if(app()->isProduction(), 404);
    }

    public function index()
    {
        $this->abortInProduction();

        $counts = $this->dummyCleaner->count();
        $stats = [
            'parts' => $counts['parts'],
            'production_trials' => $counts['production_trials'],
            'surat_jalans' => $counts['surat_jalans'],
            'part_returns' => $counts['part_returns'],
            'kpi_actuals' => $counts['kpi_actuals'],
            'sales_targets' => $counts['sales_targets'],
        ];

        return view('import-dummy.index', [
            'stats' => $stats,
        ]);
    }

    public function deleteDummy(Request $request)
    {
        $this->abortInProduction();

        $deleted = $this->dummyCleaner->purge('Hapus manual oleh admin');

        AuditLogger::log('delete', null, 'Menghapus seluruh data dummy proses & KPI');

        return back()->with('status', 'Semua data dummy berhasil dihapus ('.array_sum($deleted).' baris).');
    }
}
