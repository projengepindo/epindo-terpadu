<?php

namespace App\Http\Controllers;

use App\Models\MarketingNewPart;
use App\Models\MarketingNewPartLog;
use App\Policies\NewPartPolicy;
use App\Services\AuditLogger;
use App\Services\NewPartEngineeringService;
use App\Services\NewPartWorkflowService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class CbdController extends Controller
{
    public function __construct(
        private readonly NewPartEngineeringService $engService,
        private readonly NewPartWorkflowService $workflow,
        private readonly NewPartPolicy $policy,
    ) {}

    public function index(Request $request): View
    {
        abort_unless(
            $request->user() && $this->policy->viewCbdAndPrice($request->user()),
            403,
            'Akses ditolak: CBD Calculator & Harga Part hanya dapat dilihat oleh Staff Marketing, Kepala Divisi Marketing, Kepala Divisi Engineering, Kepala Divisi Produksi, atau Super Admin.'
        );

        $selectedNewPartId = (int) $request->query('new_part', 0);

        $cbdNewParts = MarketingNewPart::query()
            ->where('stage', '!=', 'cancelled')
            ->orderByRaw("CASE WHEN stage = 'received_drawing' OR harga_hitung IS NULL OR harga_hitung <= 0 THEN 0 ELSE 1 END")
            ->orderByDesc('id')
            ->get()
            ->map(function (MarketingNewPart $np) {
                $isPendingPrice = $np->stage === 'received_drawing' || ! $np->harga_hitung || (float) $np->harga_hitung <= 0;
                $sum = $this->engService->getSummary($np);
                $cbdMeta = $sum['cbd_meta'] ?? [];

                return [
                    'id' => $np->id,
                    'code' => $np->code,
                    'customer_code' => $np->customer_code ?? '',
                    'customer_name' => $np->customer_name ?? '',
                    'part_name' => $np->part_name ?? '',
                    'part_no' => $np->part_no ?: ($np->drawing_ref ?: $np->code),
                    'spesifikasi' => $np->spesifikasi ?? '',
                    'warna' => $np->warna ?? '',
                    'mikron' => (float) ($np->mikron ?? 0),
                    'luas_dm2' => (float) ($np->luas_dm2 ?? 0),
                    'standar_line' => strtoupper((string) ($np->standar_line ?: 'PZ6')),
                    'tgl_terima_gambar' => $np->tgl_terima_gambar?->translatedFormat('d F Y') ?? now()->translatedFormat('d F Y'),
                    'tgl_terima_iso' => $np->tgl_terima_gambar?->toDateString() ?? now()->toDateString(),
                    'harga_hitung' => $np->harga_hitung ? (float) $np->harga_hitung : null,
                    'jig_need' => $cbdMeta['jig_need'] ?? null,
                    'jig_owner' => $cbdMeta['jig_owner'] ?? null,
                    'jig_qty' => $cbdMeta['jig_qty'] ?? null,
                    'target_masspro' => $cbdMeta['target_masspro'] ?? null,
                    'forecast_bln' => $cbdMeta['forecast_bln'] ?? null,
                    'stage' => $np->stage,
                    'is_pending_price' => $isPendingPrice,
                    'status_label' => $isPendingPrice ? 'Menunggu dihitung harga' : 'Sudah dihitung harga',
                    'sync_url' => route('cbd.new-parts.sync-price', $np),
                ];
            })
            ->values();

        return view('cbd.index', [
            'cbdNewParts' => $cbdNewParts,
            'selectedNewPartId' => $selectedNewPartId,
        ]);
    }

    public function syncNewPartPrice(Request $request, MarketingNewPart $newPart): JsonResponse
    {
        if (! $request->user() || ! $this->policy->viewCbdAndPrice($request->user())) {
            return response()->json([
                'ok' => false,
                'message' => 'Akses ditolak: Anda tidak memiliki hak akses untuk mengubah perhitungan CBD / harga part.',
            ], 403);
        }

        if ($this->workflow->isCustomerApprovedOrPromoted($newPart)) {
            return response()->json([
                'ok' => false,
                'message' => "Data {$newPart->code} sudah di-approval customer / masuk Master Regular sehingga harga terkunci.",
            ], 423);
        }

        if ($this->workflow->isCancelled($newPart)) {
            return response()->json([
                'ok' => false,
                'message' => "Data {$newPart->code} berstatus dibatalkan (CANCELLED).",
            ], 423);
        }

        $validated = $request->validate([
            'harga_hitung' => ['required', 'numeric', 'min:1'],
            'spesifikasi' => ['nullable', 'string', 'max:255'],
            'mikron' => ['nullable', 'numeric', 'min:0.1'],
            'luas_dm2' => ['nullable', 'numeric', 'min:0'],
            'part_no' => ['nullable', 'string', 'max:100'],
            'part_name' => ['nullable', 'string', 'max:255'],
            'customer_name' => ['nullable', 'string', 'max:150'],
            'qty_max' => ['nullable', 'integer', 'min:1'],
            'weight_gr' => ['nullable', 'numeric', 'min:0'],
            'jig_need' => ['nullable', 'string', 'max:40'],
            'jig_owner' => ['nullable', 'string', 'max:80'],
            'jig_qty' => ['nullable', 'integer', 'min:0'],
            'total_jigs' => ['nullable', 'integer', 'min:0'],
            'target_masspro' => ['nullable', 'integer', 'min:2024', 'max:2040'],
            'forecast_bln' => ['nullable', 'integer', 'min:0'],
        ]);

        $newStage = $newPart->stage === 'received_drawing' ? 'costing' : $newPart->stage;

        $newPart->update([
            'harga_hitung' => round((float) $validated['harga_hitung'], 2),
            'spesifikasi' => $validated['spesifikasi'] ?? $newPart->spesifikasi,
            'mikron' => isset($validated['mikron']) ? (float) $validated['mikron'] : $newPart->mikron,
            'luas_dm2' => isset($validated['luas_dm2']) ? (float) $validated['luas_dm2'] : $newPart->luas_dm2,
            'part_no' => $validated['part_no'] ?? $newPart->part_no,
            'part_name' => $validated['part_name'] ?? $newPart->part_name,
            'customer_name' => $validated['customer_name'] ?? $newPart->customer_name,
            'stage' => $newStage,
        ]);

        $this->engService->syncCbdLoading($newPart, [
            'qty_max' => $validated['qty_max'] ?? null,
            'weight_gr' => $validated['weight_gr'] ?? null,
            'area' => $validated['luas_dm2'] ?? $newPart->luas_dm2,
            'micron' => $validated['mikron'] ?? $newPart->mikron,
            'jig_need' => $validated['jig_need'] ?? 'Tidak Perlu',
            'jig_owner' => ($validated['jig_need'] ?? 'Tidak Perlu') === 'Perlu'
                ? ($validated['jig_owner'] ?? 'PT. ELEKTROPLATING SUPERINDO')
                : '',
            'jig_qty' => $validated['jig_qty'] ?? 0,
            'total_jigs' => $validated['total_jigs'] ?? 0,
            'target_masspro' => $validated['target_masspro'] ?? null,
            'forecast_bln' => $validated['forecast_bln'] ?? 0,
        ]);

        MarketingNewPartLog::create([
            'marketing_new_part_id' => $newPart->id,
            'stage' => $newStage,
            'pic_name' => $request->user()?->name ?? 'Staff Marketing',
            'notes' => 'Harga dihitung melalui CBD Calculator: Rp '.number_format((float) $validated['harga_hitung'], 0, ',', '.'),
        ]);

        AuditLogger::log('update', $newPart, "CBD Hitung Harga {$newPart->code}: Rp {$validated['harga_hitung']}");

        return response()->json([
            'ok' => true,
            'message' => "Harga {$newPart->code} ({$newPart->part_name}) disimpan ke Marketing: Rp ".number_format((float) $validated['harga_hitung'], 0, ',', '.'),
            'new_part' => [
                'id' => $newPart->id,
                'code' => $newPart->code,
                'harga_hitung' => (float) $newPart->harga_hitung,
                'stage' => $newPart->stage,
                'is_pending_price' => false,
                'status_label' => 'Sudah dihitung harga',
            ],
        ]);
    }
}
