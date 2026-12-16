<?php

namespace App\Http\Controllers\Api;

use App\Enums\ActualStatus;
use App\Http\Controllers\Controller;
use App\Models\Department;
use App\Models\IntegrationLog;
use App\Models\IntegrationSource;
use App\Models\Kpi;
use App\Models\KpiActual;
use App\Models\KpiPeriod;
use App\Services\AuditLogger;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class IngestController extends Controller
{
    /**
     * Endpoint penerimaan data dari ERP / mesin / skrip integrasi.
     *
     * Header:
     *   Authorization: Bearer <token>
     *   atau X-Ingest-Token: <token>
     *
     * Body:
     * {
     *   "period": "2026-12",
     *   "submit": false,
     *   "items": [
     *     {"kpi_code": "PLT-01", "department_code": "PLT", "actual_value": 98.5, "note": "dari MES"}
     *   ]
     * }
     */
    public function store(Request $request, IntegrationSource $source)
    {
        if (! $source->is_active) {
            return response()->json(['message' => 'Sumber integrasi tidak aktif.'], 403);
        }

        $plain = $request->bearerToken() ?: $request->header('X-Ingest-Token');

        if (! $plain || ! $source->token_hash || ! hash_equals($source->token_hash, hash('sha256', $plain))) {
            return response()->json(['message' => 'Token tidak valid.'], 401);
        }

        $data = $request->validate([
            'period' => ['required', 'string', 'regex:/^\d{4}-(0[1-9]|1[0-2])$/'],
            'submit' => ['nullable', 'boolean'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.kpi_code' => ['required', 'string'],
            'items.*.department_code' => ['nullable', 'string'],
            'items.*.actual_value' => ['required', 'numeric'],
            'items.*.note' => ['nullable', 'string', 'max:1000'],
        ]);

        [$year, $month] = array_map('intval', explode('-', $data['period']));
        $period = KpiPeriod::firstOrCreate(
            ['year' => $year, 'month' => $month],
            ['status' => 'open'],
        );

        if (! $period->allowsInput()) {
            return response()->json([
                'message' => "Periode {$period->label} sudah ditutup atau terkunci.",
            ], 422);
        }

        $submit = $request->boolean('submit');
        $processed = 0;
        $skipped = 0;
        $errors = [];

        DB::transaction(function () use ($data, $period, $submit, $source, &$processed, &$skipped, &$errors) {
            foreach ($data['items'] as $index => $item) {
                $query = Kpi::where('code', $item['kpi_code']);

                if (! empty($item['department_code'])) {
                    $departmentId = Department::where('code', $item['department_code'])->value('id');
                    $query->where('department_id', $departmentId);
                }

                $kpis = $query->get();

                if ($kpis->count() === 0) {
                    $errors[] = "Baris {$index}: KPI '{$item['kpi_code']}' tidak ditemukan.";
                    $skipped++;

                    continue;
                }

                if ($kpis->count() > 1) {
                    $errors[] = "Baris {$index}: KPI '{$item['kpi_code']}' dipakai di beberapa departemen. Sertakan department_code.";
                    $skipped++;

                    continue;
                }

                $kpi = $kpis->first();

                $actual = KpiActual::firstOrNew([
                    'kpi_id' => $kpi->id,
                    'kpi_period_id' => $period->id,
                ]);

                if ($actual->exists && $actual->status === ActualStatus::Approved) {
                    $errors[] = "Baris {$index}: KPI '{$item['kpi_code']}' sudah disetujui, dilewati.";
                    $skipped++;

                    continue;
                }

                $actual->fill([
                    'actual_value' => $item['actual_value'],
                    'note' => $item['note'] ?? null,
                    'source' => $source->type,
                    'status' => $submit ? ActualStatus::Submitted : ActualStatus::Draft,
                    'submitted_by' => $submit ? null : null,
                    'submitted_at' => $submit ? now() : null,
                ]);
                $actual->save();
                $processed++;
            }
        });

        $source->forceFill(['last_synced_at' => now()])->save();

        IntegrationLog::create([
            'integration_source_id' => $source->id,
            'direction' => 'push',
            'status' => empty($errors) ? 'success' : 'partial',
            'message' => "{$processed} diproses, {$skipped} dilewati.",
            'payload' => ['period' => $data['period'], 'errors' => $errors],
            'records_affected' => $processed,
        ]);

        AuditLogger::log('ingest', $source, "Ingest {$processed} realisasi KPI periode {$period->label} dari {$source->name}");

        return response()->json([
            'ok' => empty($errors),
            'period' => $period->label,
            'processed' => $processed,
            'skipped' => $skipped,
            'errors' => $errors,
        ]);
    }
}
