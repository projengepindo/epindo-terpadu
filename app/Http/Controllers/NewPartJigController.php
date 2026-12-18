<?php

namespace App\Http\Controllers;

use App\Models\MarketingNewPart;
use App\Models\MarketingNewPartLog;
use App\Policies\NewPartPolicy;
use App\Services\AuditLogger;
use App\Services\NewPartEngineeringService;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;

class NewPartJigController extends Controller
{
    public function __construct(
        private readonly NewPartEngineeringService $engService,
        private readonly NewPartPolicy $policy,
    ) {}

    public function show(Request $request, MarketingNewPart $newPart): View
    {
        $payload = $this->engService->loadOrInitialize($newPart);
        $cbdMeta = is_array($payload['cbd_meta'] ?? null) ? $payload['cbd_meta'] : [];
        $jigReq = $this->engService->loadJigRequest($newPart);

        $defaultNo = sprintf('JIG-REQ-%s-%03d', now()->format('Ym'), $newPart->id);
        $jigRequest = array_merge([
            'request_no' => $defaultNo,
            'status' => 'draft',
            'request_date' => now()->toDateString(),
            'jig_owner' => $cbdMeta['jig_owner'] ?? 'PT. ELEKTROPLATING SUPERINDO',
            'qty_requested' => (int) ($cbdMeta['total_jigs'] ?? ($cbdMeta['jig_qty'] ?? 1)),
            'target_date' => now()->addDays(14)->toDateString(),
            'budget_rp' => 0,
            'marketing_notes' => '',
            'requested_by' => null,
            'requested_at' => null,
            'realisasi_date' => '',
            'qty_realisasi' => '',
            'actual_cost_rp' => '',
            'vendor_or_pic' => '',
            'engineering_notes' => '',
            'evidence_path' => null,
            'evidence_name' => null,
            'evidence_mime' => null,
            'realized_by' => null,
            'realized_at' => null,
            'closed_by' => null,
            'closed_at' => null,
        ], $jigReq);

        $user = $request->user();

        return view('marketing-cso.jig-request', [
            'newPart' => $newPart,
            'cbdMeta' => $cbdMeta,
            'jigRequest' => $jigRequest,
            'canEditMarketing' => $user ? $this->policy->editMarketing($user) : false,
            'canEditEngineering' => $user ? $this->policy->editEngineering($user) : false,
            'canReopen' => (bool) ($user && ($user->isSuperAdmin() || $this->policy->approveKaEngineering($user))),
        ]);
    }

    public function saveMarketing(Request $request, MarketingNewPart $newPart): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user && $this->policy->editMarketing($user), 403, 'Akses ditolak: Hanya divisi Marketing / Super Admin yang dapat membuat Permintaan Pembuatan Jig.');

        $payload = $this->engService->loadOrInitialize($newPart);
        $current = $this->engService->loadJigRequest($newPart);

        if (($current['status'] ?? 'draft') === 'closed' && ! $user->isSuperAdmin()) {
            return back()->with('error', 'Aktivitas pembuatan Jig sudah CLOSED dan terkunci.');
        }

        $validated = $request->validate([
            'request_date' => ['required', 'date'],
            'jig_owner' => ['required', 'string', 'max:100'],
            'qty_requested' => ['required', 'integer', 'min:1'],
            'target_date' => ['required', 'date'],
            'budget_rp' => ['required', 'numeric', 'min:0'],
            'marketing_notes' => ['nullable', 'string', 'max:2000'],
        ]);

        $reqNo = $current['request_no'] ?? sprintf('JIG-REQ-%s-%03d', now()->format('Ym'), $newPart->id);

        $jigUpdated = array_merge($current, [
            'request_no' => $reqNo,
            'status' => ($current['status'] ?? 'draft') === 'closed' ? 'closed' : 'open',
            'request_date' => $validated['request_date'],
            'jig_owner' => $validated['jig_owner'],
            'qty_requested' => (int) $validated['qty_requested'],
            'target_date' => $validated['target_date'],
            'budget_rp' => round((float) $validated['budget_rp'], 2),
            'marketing_notes' => trim((string) ($validated['marketing_notes'] ?? '')),
            'requested_by' => $user->name ?? 'Staff Marketing',
            'requested_at' => now()->format('d/m/Y H:i'),
        ]);

        $this->engService->saveJigRequest($newPart, $jigUpdated);

        $payload['cbd_meta'] = array_merge(is_array($payload['cbd_meta'] ?? null) ? $payload['cbd_meta'] : [], [
            'jig_need' => 'Perlu',
            'jig_owner' => $validated['jig_owner'],
            'total_jigs' => (int) $validated['qty_requested'],
        ]);
        $this->engService->save($newPart, $payload);

        MarketingNewPartLog::create([
            'marketing_new_part_id' => $newPart->id,
            'stage' => $newPart->stage,
            'pic_name' => $user->name ?? 'Staff Marketing',
            'notes' => sprintf(
                'Permintaan Pembuatan Jig %s dikirim ke Engineering: %d unit (%s), Target %s, Budget Rp %s.',
                $reqNo,
                (int) $validated['qty_requested'],
                $validated['jig_owner'],
                Carbon::parse($validated['target_date'])->format('d/m/Y'),
                number_format((float) $validated['budget_rp'], 0, ',', '.')
            ),
        ]);

        AuditLogger::log('update', $newPart, "Permintaan Pembuatan Jig {$reqNo} oleh Marketing ke Engineering");

        return back()->with('success', "Permintaan Pembuatan Jig {$reqNo} berhasil dikirim ke Engineering (Status: OPEN).");
    }

    public function saveEngineering(Request $request, MarketingNewPart $newPart): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user && $this->policy->editEngineering($user), 403, 'Akses ditolak: Hanya divisi Engineering / Super Admin yang dapat mengisi Realisasi & Closing Jig.');

        $current = $this->engService->loadJigRequest($newPart);

        if (($current['status'] ?? 'draft') === 'closed' && ! $user->isSuperAdmin()) {
            return back()->with('error', 'Aktivitas pembuatan Jig sudah CLOSED dan terkunci.');
        }

        $action = $request->input('action_mode') === 'close' ? 'close' : 'progress';

        $validated = $request->validate([
            'realisasi_date' => [$action === 'close' ? 'required' : 'nullable', 'date'],
            'qty_realisasi' => [$action === 'close' ? 'required' : 'nullable', 'integer', 'min:1'],
            'actual_cost_rp' => [$action === 'close' ? 'required' : 'nullable', 'numeric', 'min:0'],
            'vendor_or_pic' => ['nullable', 'string', 'max:150'],
            'engineering_notes' => ['nullable', 'string', 'max:2000'],
            'closing_evidence' => ['nullable', 'file', 'mimes:pdf,jpg,jpeg,png,webp', 'max:10240'],
        ]);

        $evidencePath = $current['evidence_path'] ?? null;
        $evidenceName = $current['evidence_name'] ?? null;
        $evidenceMime = $current['evidence_mime'] ?? null;

        $file = $request->file('closing_evidence');
        if ($file && $file->isValid()) {
            $evidencePath = $file->store('new-part-jig-evidence', 'local');
            $evidenceName = $file->getClientOriginalName();
            $evidenceMime = $file->getMimeType();
        }

        if ($action === 'close' && empty($evidencePath)) {
            return back()->withInput()->with('error', 'Wajib melampirkan file bukti (PDF atau Gambar) untuk melakukan Closing aktivitas pembuatan Jig.');
        }

        $reqNo = $current['request_no'] ?? sprintf('JIG-REQ-%s-%03d', now()->format('Ym'), $newPart->id);

        $updated = array_merge($current, [
            'request_no' => $reqNo,
            'realisasi_date' => $validated['realisasi_date'] ?? ($current['realisasi_date'] ?? ''),
            'qty_realisasi' => isset($validated['qty_realisasi']) && $validated['qty_realisasi'] !== '' ? (int) $validated['qty_realisasi'] : ($current['qty_realisasi'] ?? ''),
            'actual_cost_rp' => isset($validated['actual_cost_rp']) && $validated['actual_cost_rp'] !== '' ? round((float) $validated['actual_cost_rp'], 2) : ($current['actual_cost_rp'] ?? ''),
            'vendor_or_pic' => trim((string) ($validated['vendor_or_pic'] ?? ($current['vendor_or_pic'] ?? ''))),
            'engineering_notes' => trim((string) ($validated['engineering_notes'] ?? ($current['engineering_notes'] ?? ''))),
            'evidence_path' => $evidencePath,
            'evidence_name' => $evidenceName,
            'evidence_mime' => $evidenceMime,
            'realized_by' => $user->name ?? 'Engineering',
            'realized_at' => now()->format('d/m/Y H:i'),
        ]);

        if ($action === 'close') {
            $updated['status'] = 'closed';
            $updated['closed_by'] = $user->name ?? 'Engineering';
            $updated['closed_at'] = now()->format('d/m/Y H:i');
        } elseif (($updated['status'] ?? 'draft') === 'draft') {
            $updated['status'] = 'open';
        }

        $this->engService->saveJigRequest($newPart, $updated);

        MarketingNewPartLog::create([
            'marketing_new_part_id' => $newPart->id,
            'stage' => $newPart->stage,
            'pic_name' => $user->name ?? 'Engineering',
            'notes' => $action === 'close'
                ? sprintf(
                    'CLOSING Pembuatan Jig %s oleh Engineering: %d unit selesai tgl %s, Biaya Aktual Rp %s (Bukti: %s).',
                    $reqNo,
                    (int) ($updated['qty_realisasi'] ?? 0),
                    $updated['realisasi_date'] ? Carbon::parse($updated['realisasi_date'])->format('d/m/Y') : '-',
                    number_format((float) ($updated['actual_cost_rp'] ?? 0), 0, ',', '.'),
                    $evidenceName ?: 'Lampiran'
                )
                : "Update progress realisasi pembuatan Jig {$reqNo} oleh Engineering.",
        ]);

        AuditLogger::log('update', $newPart, ($action === 'close' ? 'Closing' : 'Progress')." Pembuatan Jig {$reqNo} oleh Engineering");

        return back()->with(
            'success',
            $action === 'close'
                ? "Aktivitas pembuatan Jig {$reqNo} berhasil di-CLOSING (🔒 CLOSED) beserta bukti lampiran ({$evidenceName})."
                : "Progress realisasi pembuatan Jig {$reqNo} berhasil disimpan."
        );
    }

    public function reopen(Request $request, MarketingNewPart $newPart): RedirectResponse
    {
        $user = $request->user();
        abort_unless($user && ($user->isSuperAdmin() || $this->policy->approveKaEngineering($user)), 403, 'Akses ditolak.');

        $current = $this->engService->loadJigRequest($newPart);
        if (! empty($current)) {
            $current['status'] = 'open';
            $current['closed_by'] = null;
            $current['closed_at'] = null;
            $this->engService->saveJigRequest($newPart, $current);
        }

        return back()->with('success', 'Status permintaan pembuatan Jig dibuka kembali (OPEN) untuk revisi.');
    }

    public function showEvidence(MarketingNewPart $newPart)
    {
        $jigReq = $this->engService->loadJigRequest($newPart);
        $path = trim((string) ($jigReq['evidence_path'] ?? ''));
        abort_if($path === '' || ! Storage::disk('local')->exists($path), 404, 'File bukti closing tidak ditemukan.');

        return Storage::disk('local')->response($path);
    }
}
