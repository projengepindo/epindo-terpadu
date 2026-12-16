<?php

namespace App\Http\Controllers;

use App\Models\KpiActual;
use App\Models\SalesTargetMonthly;
use App\Services\AuditLogger;
use App\Services\DummyDataCleanerService;
use App\Support\MasterReplica;
use Illuminate\Http\Request;

/**
 * Manajemen Data Dummy & Import Data Sesungguhnya.
 *
 * Digunakan sebelum database ERP terkoneksi. Setelah koneksi
 * ERP Induk hidup, sinkronisasi otomatis menghapus semua data dummy
 * dan menggantinya dengan data dari database induk `project_epindo`.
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

        [$erpConnected, $erpError] = $this->checkErpConnectionWithError();

        return view('import-dummy.index', [
            'stats' => $stats,
            'erpConnected' => $erpConnected,
            'erpError' => $erpError,
        ]);
    }

    public function deleteDummy(Request $request)
    {
        $this->abortInProduction();

        $deleted = $this->dummyCleaner->purge('Hapus manual oleh admin');

        AuditLogger::log('delete', null, 'Menghapus seluruh data dummy proses & KPI');

        return back()->with('status', 'Semua data dummy berhasil dihapus ('.array_sum($deleted).' baris). Siap untuk impor data sesungguhnya.');
    }

    public function importReal(Request $request)
    {
        $this->abortInProduction();

        $erpConnected = $this->checkErpConnection();

        if (! $erpConnected) {
            return back()->withErrors([
                'import' => 'Impor data sesungguhnya belum dapat dijalankan.',
            ]);
        }

        $request->validate([
            'confirm_delete_dummy' => ['required', 'accepted'],
        ]);

        $this->dummyCleaner->purge('Impor data sesungguhnya dari ERP');

        return back()->with('status', 'Data dummy dihapus. Siap menerima impor data sesungguhnya dari ERP.');
    }

    private function checkErpConnection(): bool
    {
        return $this->checkErpConnectionWithError()[0];
    }

    /**
     * @return array{0: bool, 1: ?string}
     */
    private function checkErpConnectionWithError(): array
    {
        if (! (bool) env('EPINDO_MASTER_ENABLED', false)) {
            return [false, 'EPINDO_MASTER_ENABLED belum bernilai true.'];
        }

        try {
            DB::connection('epindo_master')->getPdo();

            return [true, null];
        } catch (\Throwable $e) {
            return [false, $e->getMessage()];
        }
    }
}
