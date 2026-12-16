<?php

namespace App\Http\Controllers;

use App\Models\ErpMetricMapping;
use App\Models\IntegrationLog;
use App\Models\IntegrationSource;
use App\Models\KpiPeriod;
use App\Services\AuditLogger;
use App\Services\EpindoErpCatalogService;
use App\Services\ErpApiService;
use App\Services\ErpSyncService;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class IntegrationController extends Controller
{
    public function index(EpindoErpCatalogService $catalog, ErpApiService $erpApi)
    {
        $sources = IntegrationSource::withCount('logs')->latest()->get();
        $logs = IntegrationLog::with('source')->latest()->limit(25)->get();
        $mappings = ErpMetricMapping::with('kpi.department.division')->orderBy('code')->get();
        $erpPeriod = KpiPeriod::resolve();
        $erpDriver = config('erp.driver', 'api');
        $erpApiBase = $erpApi->baseUrl();
        $erpApiConfigured = $erpApi->isConfigured();
        $erpLines = $catalog->lineCatalog();
        $erpMasterTables = $catalog->masterTables();
        $erpKpiSources = $catalog->kpiSourceGroups();

        return view('integrations.index', compact(
            'sources', 'logs', 'mappings', 'erpPeriod',
            'erpDriver', 'erpApiBase', 'erpApiConfigured',
            'erpLines', 'erpMasterTables', 'erpKpiSources',
        ));
    }

    public function testErp(ErpSyncService $sync)
    {
        $result = $sync->testConnection();

        $message = sprintf(
            '%s: %s%s',
            $result['ok'] ? 'Koneksi berhasil' : 'Koneksi gagal',
            $result['message'],
            $result['data_source'] ? ' (sumber data: '.$result['data_source'].')' : '',
        );

        return redirect()->route('integrations.index')
            ->with($result['ok'] ? 'status' : 'warning', $message);
    }

    public function syncErp(Request $request, ErpSyncService $sync)
    {
        // Production menarik data lewat jadwal otomatis (opac:sync-master, erp:sync, kpi:sync-system).
        abort_if(app()->isProduction(), 404);

        $data = $request->validate([
            'period_id' => ['nullable', 'exists:kpi_periods,id'],
            'approve' => ['nullable', 'boolean'],
            'force' => ['nullable', 'boolean'],
            'dry_run' => ['nullable', 'boolean'],
        ]);

        $period = ! empty($data['period_id'])
            ? KpiPeriod::findOrFail($data['period_id'])
            : KpiPeriod::resolve();

        if (! $period) {
            return back()->withErrors(['period' => 'Belum ada periode KPI.']);
        }

        $result = $sync->syncPeriod($period, [
            'approve' => $request->boolean('approve'),
            'force' => $request->boolean('force'),
            'dry_run' => $request->boolean('dry_run'),
        ]);

        AuditLogger::log('sync', $period, "Sinkron ERP periode {$period->label}: {$result['updated']} KPI diperbarui.");

        $message = sprintf(
            'Sinkron ERP %s: %d diproses, %d diperbarui, %d dilewati, %d gagal.',
            $period->label,
            $result['processed'],
            $result['updated'],
            $result['skipped'],
            $result['failed'],
        );

        return redirect()->route('integrations.index')
            ->with($result['failed'] > 0 ? 'warning' : 'status', $message)
            ->with('erp_sync_result', $result);
    }

    public function store(Request $request)
    {
        $data = $this->validated($request);

        $source = IntegrationSource::create($data);
        $plain = $source->issueToken();

        AuditLogger::log('create', $source, "Menambah sumber integrasi {$source->name}");

        return redirect()->route('integrations.index')
            ->with('status', "Sumber integrasi dibuat. Simpan token berikut (hanya ditampilkan sekali): {$plain}")
            ->with('ingest_token', $plain);
    }

    public function update(Request $request, IntegrationSource $integration)
    {
        $data = $this->validated($request, $integration);
        $integration->update($data);

        AuditLogger::log('update', $integration, "Mengubah sumber integrasi {$integration->name}");

        return redirect()->route('integrations.index')->with('status', 'Sumber integrasi diperbarui.');
    }

    public function rotateToken(IntegrationSource $integration)
    {
        $plain = $integration->issueToken();

        AuditLogger::log('update', $integration, "Merotasi token integrasi {$integration->name}");

        return redirect()->route('integrations.index')
            ->with('status', 'Token baru dibuat. Token lama tidak berlaku lagi.')
            ->with('ingest_token', $plain);
    }

    public function destroy(IntegrationSource $integration)
    {
        AuditLogger::log('delete', $integration, "Menghapus sumber integrasi {$integration->name}");
        $integration->delete();

        return redirect()->route('integrations.index')->with('status', 'Sumber integrasi dihapus.');
    }

    private function validated(Request $request, ?IntegrationSource $source = null): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'type' => ['required', Rule::in(['erp', 'machine', 'csv', 'api'])],
            'base_url' => ['nullable', 'url', 'max:255'],
            'auth_type' => ['required', Rule::in(['none', 'bearer', 'basic', 'api_key'])],
            'api_key' => ['nullable', 'string', 'max:1000'],
            'mapping' => ['nullable', 'string'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        if (! empty($data['mapping'])) {
            json_decode($data['mapping'], true);
            if (json_last_error() !== JSON_ERROR_NONE) {
                throw ValidationException::withMessages([
                    'mapping' => 'Mapping harus berupa JSON yang valid.',
                ]);
            }
            $data['mapping'] = json_decode($data['mapping'], true);
        } else {
            $data['mapping'] = null;
        }

        if (! empty($data['api_key'])) {
            $data['credentials'] = ['api_key' => $data['api_key']];
        }
        unset($data['api_key']);

        $data['is_active'] = $request->boolean('is_active');

        return $data;
    }
}
