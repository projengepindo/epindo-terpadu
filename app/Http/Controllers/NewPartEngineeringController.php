<?php

namespace App\Http\Controllers;

use App\Models\MarketingNewPart;
use App\Models\MarketingNewPartLog;
use App\Policies\NewPartPolicy;
use App\Services\AuditLogger;
use App\Services\NewPartEngineeringService;
use App\Services\NewPartWorkflowService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class NewPartEngineeringController extends Controller
{
    public function __construct(
        private readonly NewPartEngineeringService $engService,
        private readonly NewPartWorkflowService $workflow,
        private readonly NewPartPolicy $policy,
    ) {}

    /** 2d. Update ringkas hasil Trial Engineering dari Pipeline */
    public function recordTrial(Request $request, MarketingNewPart $newPart): RedirectResponse
    {
        abort_unless(
            $request->user() && ($this->policy->editEngineering($request->user()) || $this->policy->approveKaEngineering($request->user())),
            403,
            'Akses ditolak: Hanya divisi Engineering / Super Admin yang dapat memperbarui status Trial Engineering.'
        );

        $validated = $request->validate([
            'hasil_trial_engineering' => ['required', 'in:ok,ng'],
            'tgl_trial' => ['required', 'date'],
            'catatan_engineering' => ['nullable', 'string', 'max:255'],
        ]);

        $summary = $this->engService->getSummary($newPart);
        if ($this->workflow->isCustomerApprovedOrPromoted($newPart) || ($summary['fully_approved'] && $summary['quality_signed'])) {
            return back()->with('error', "Tahap d. Trial Engineering {$newPart->code} sudah di-approval dan terkunci.");
        }
        if ($validated['hasil_trial_engineering'] === 'ok') {
            if (! $summary['quality_signed'] || strtoupper((string) $summary['quality_judgement']) !== 'OK') {
                return redirect()->route('marketing-cso.new-parts.engineering', ['newPart' => $newPart, 'doc' => 'trial', 'trial_date' => $validated['tgl_trial']])
                    ->with('error', "Status Trial Engineering (OK) untuk {$newPart->code} harus berasal dari Form QUALITY CHECK yang sudah ditandatangani secara digital oleh Supervisor Quality dengan Final Judgement = OK.");
            }
            if (! $summary['fully_approved']) {
                return redirect()->route('marketing-cso.new-parts.engineering', ['newPart' => $newPart, 'trial_date' => $validated['tgl_trial']])
                    ->with('error', "Status Trial Engineering (OK) untuk {$newPart->code} belum dapat disimpan: Data Trial Report (FES-AMK-1-004) dan Form QCPC (Form 4.2-1D-4) wajib di-approval oleh Kepala Engineering terlebih dahulu.");
            }
        }

        $newPart->update([
            'hasil_trial_engineering' => $validated['hasil_trial_engineering'],
            'tgl_trial' => $validated['tgl_trial'],
            'catatan_engineering' => $validated['catatan_engineering'] ?? null,
            'stage' => 'engineering_trial',
        ]);

        MarketingNewPartLog::create([
            'marketing_new_part_id' => $newPart->id,
            'stage' => 'engineering_trial',
            'pic_name' => $request->user()?->name ?? 'Engineering',
            'notes' => 'Hasil trial & tes Engineering: '.strtoupper($validated['hasil_trial_engineering']).' — '.($validated['catatan_engineering'] ?? ''),
        ]);

        return redirect()->route('marketing-cso.index', ['tab' => 'new-part'])
            ->with('success', "Hasil trial Engineering ({$newPart->code}): ".strtoupper($validated['hasil_trial_engineering']).'.');
    }

    /** Halaman Form Trial Report (FES-AMK-1-004), Form QCPC (Form 4.2-1D-4), & Sampul QCPC */
    public function show(Request $request, MarketingNewPart $newPart): View
    {
        $trialDate = $request->filled('trial_date') ? (string) $request->query('trial_date') : null;
        $forceSync = $request->boolean('sync_erp');
        $activeTab = in_array($request->query('doc'), ['trial', 'qcpc', 'qcpc-cover'], true) ? (string) $request->query('doc') : 'trial';

        $payload = $this->engService->loadOrInitialize($newPart, $trialDate, $forceSync);
        if ($forceSync) {
            $this->engService->save($newPart, $payload);
        }

        $user = $request->user();

        return view('marketing-cso.engineering-trial-qcpc', [
            'newPart' => $newPart,
            'payload' => $payload,
            'activeTab' => $activeTab,
            'canApproveKaEng' => $user ? $this->policy->approveKaEngineering($user) : false,
            'canSignQualitySpv' => $user ? $this->policy->signQualitySupervisor($user) : false,
            'defaultSignatureImage' => $user?->default_signature_image,
        ]);
    }

    /** Simpan isian Form Trial Report, Form QCPC, & Sampul QCPC */
    public function save(Request $request, MarketingNewPart $newPart): RedirectResponse
    {
        $user = $request->user();
        abort_unless(
            $user && ($this->policy->editEngineering($user) || $this->policy->signQualitySupervisor($user)),
            403,
            'Akses ditolak: Hanya divisi Engineering / QA-QC / Super Admin yang dapat menyimpan Form Trial & QCPC.'
        );

        $trialDate = (string) $request->input('trial_date', $newPart->tgl_trial?->toDateString() ?? now()->toDateString());
        $activeTab = in_array($request->input('doc'), ['trial', 'qcpc', 'qcpc-cover'], true) ? (string) $request->input('doc') : 'trial';

        $payload = $this->engService->loadOrInitialize($newPart, $trialDate, false);
        $allEngApproved = ! empty($payload['approvals']['ka_eng_trial']['approved'])
            && ! empty($payload['approvals']['ka_eng_qcpc']['approved'])
            && ! empty($payload['approvals']['spv_quality']['signed']);

        if ($allEngApproved || $newPart->stage === 'promoted_regular') {
            return back()->with('error', "Form Trial & QCPC {$newPart->code} sudah memenuhi semua approval dan terkunci. Gunakan tombol Buka Kunci (Revisi) jika perlu mengubah data.");
        }

        if ($activeTab === 'trial' || $request->has('flow_aktual')) {
            $payload['trial']['saved'] = true;
            $payload['trial']['date'] = $trialDate;
            $payload['trial']['revision'] = trim((string) $request->input('trial_revision', $payload['trial']['revision'] ?? '00')) ?: '00';
            $payload['trial']['reason'] = (string) $request->input('trial_reason', $payload['trial']['reason'] ?? 'New Part');
            $payload['trial']['quantity'] = (string) $request->input('trial_quantity', $payload['trial']['quantity'] ?? '40 pcs');
            $payload['trial']['model'] = (string) $request->input('trial_model', $payload['trial']['model'] ?? '-');
            $payload['trial']['weight'] = (string) $request->input('trial_weight', $payload['trial']['weight'] ?? '-');
            $payload['trial']['spec'] = (string) $request->input('trial_spec', $payload['trial']['spec'] ?? '');
            $payload['trial']['remarks'] = (string) $request->input('trial_remarks', $payload['trial']['remarks'] ?? '-');
            $payload['trial']['req_cust'] = (string) $request->input('trial_req_cust', $payload['trial']['req_cust'] ?? '-');

            if ($request->boolean('remove_drawing_image')) {
                $payload['trial']['drawing_image'] = null;
            }
            if ($request->hasFile('drawing_image')) {
                $request->validate(['drawing_image' => ['image', 'max:5120']]);
                $file = $request->file('drawing_image');
                $dir = public_path('uploads/new-part-drawings');
                if (! is_dir($dir)) {
                    @mkdir($dir, 0775, true);
                }
                $ext = strtolower($file->getClientOriginalExtension() ?: 'png');
                $filename = "np-{$newPart->id}-".time().".{$ext}";
                $file->move($dir, $filename);
                $payload['trial']['drawing_image'] = 'uploads/new-part-drawings/'.$filename;
            }

            $prosesList = (array) $request->input('flow_proses', []);
            $itemList = (array) $request->input('flow_item', []);
            $standarList = (array) $request->input('flow_standar', []);
            $aktualList = (array) $request->input('flow_aktual', []);
            $ketList = (array) $request->input('flow_ket', []);
            $erpSrcList = (array) $request->input('flow_erp_source', []);

            if (! empty($prosesList) || ! empty($itemList)) {
                $rebuilt = [];
                $procNo = 0;
                $lastProc = null;
                $count = max(count($prosesList), count($itemList), count($standarList), count($aktualList));
                for ($i = 0; $i < $count; $i++) {
                    $pName = trim((string) ($prosesList[$i] ?? ''));
                    $itName = trim((string) ($itemList[$i] ?? ''));
                    $stdVal = trim((string) ($standarList[$i] ?? ''));
                    $aktVal = trim((string) ($aktualList[$i] ?? ''));
                    $ketVal = trim((string) ($ketList[$i] ?? ''));
                    if ($pName === '' && $itName === '' && $stdVal === '' && $aktVal === '') {
                        continue;
                    }
                    if ($pName === '') {
                        $pName = $lastProc ?: 'PROSES';
                    }
                    if ($pName !== $lastProc) {
                        $procNo++;
                        $lastProc = $pName;
                    }
                    $rebuilt[] = [
                        'no' => $procNo,
                        'proses' => $pName,
                        'item_check' => $itName ?: '-',
                        'standar' => $stdVal,
                        'aktual' => $aktVal,
                        'keterangan' => $ketVal,
                        'erp_source' => trim((string) ($erpSrcList[$i] ?? '')) ?: null,
                    ];
                }
                $payload['trial']['flow_rows'] = $rebuilt;

                if (empty($payload['approvals']['ka_eng_qcpc']['approved'])) {
                    $payload['qcpc']['rows'] = $this->engService->buildQcpcRowsFromTrialFlow(
                        $rebuilt,
                        $payload['line'] ?? strtoupper((string) ($newPart->standar_line ?: 'PZ6')),
                        $payload['line_label'] ?? ('LINE '.strtoupper((string) ($newPart->standar_line ?: 'PZ6'))),
                        (string) ($newPart->warna ?: ($payload['qcpc']['variant'] ?? 'Blue')),
                        $payload['qcpc']['rows'] ?? []
                    );
                }
            } else {
                foreach ($payload['trial']['flow_rows'] as $idx => &$row) {
                    if (array_key_exists($idx, $standarList)) {
                        $row['standar'] = (string) $standarList[$idx];
                    }
                    if (array_key_exists($idx, $aktualList)) {
                        $row['aktual'] = (string) $aktualList[$idx];
                    }
                    if (array_key_exists($idx, $ketList)) {
                        $row['keterangan'] = (string) $ketList[$idx];
                    }
                }
                unset($row);
            }

            $q = $payload['trial']['quality'] ?? [];
            foreach ([
                'appearance_ok', 'appearance_ng', 'appearance_remarks', 'appearance_pic',
                'thickness_std', 'thickness_actual', 'thickness_actual_2', 'thickness_remarks', 'thickness_pic',
                'sst_wr_std', 'sst_wr_actual', 'sst_rr_std', 'sst_rr_actual', 'sst_remarks', 'sst_pic',
                'cass_std', 'cass_actual', 'cass_actual_2', 'cass_remarks', 'cass_pic',
                'extra1_no', 'extra1_item', 'extra1_method', 'extra1_std', 'extra1_actual',
                'extra2_no', 'extra2_item', 'extra2_method', 'extra2_std', 'extra2_actual',
                'final_judgement', 'comment',
            ] as $field) {
                if ($request->has("quality_{$field}")) {
                    $q[$field] = (string) $request->input("quality_{$field}");
                }
            }
            $payload['trial']['quality'] = $q;
        }

        if ($activeTab === 'qcpc' || $request->has('qcpc_actual')) {
            $payload['qcpc']['saved'] = true;
            $qActual = (array) $request->input('qcpc_actual', []);
            $qStd = (array) $request->input('qcpc_std', []);
            $qRem = (array) $request->input('qcpc_rem', []);
            foreach ($payload['qcpc']['rows'] as $idx => &$qrow) {
                if (array_key_exists($idx, $qActual)) {
                    $qrow['actual_erp'] = (string) $qActual[$idx];
                }
                if (array_key_exists($idx, $qStd)) {
                    $qrow['standard'] = (string) $qStd[$idx];
                }
                if (array_key_exists($idx, $qRem)) {
                    $qrow['remarks'] = (string) $qRem[$idx];
                }
            }
            unset($qrow);
        }

        if ($activeTab === 'qcpc-cover' || $request->has('cover_document_number')) {
            $payload['qcpc']['saved'] = true;
            $payload['trial']['revision'] = trim((string) $request->input('trial_revision', $payload['trial']['revision'] ?? '00')) ?: '00';
            $cover = $payload['qcpc']['cover'] ?? $this->engService->defaultQcpcCover($newPart, $payload['line'] ?? 'PZ6', $trialDate);
            $cover['title'] = (string) $request->input('cover_title', $cover['title'] ?? 'DRAFT QUALITY CONTROL PROCESS CHART');
            $cover['validation_date'] = (string) $request->input('cover_validation_date', $cover['validation_date'] ?? '');
            $cover['document_number'] = (string) $request->input('cover_document_number', $cover['document_number'] ?? '');
            $cover['page_label'] = (string) $request->input('cover_page_label', $cover['page_label'] ?? '1 of 5');

            $contacts = (array) $request->input('cover_contacts', []);
            if (! empty($contacts)) {
                $cover['contacts'] = $contacts;
            }

            $revNos = (array) $request->input('cover_rev_no', []);
            $revContents = (array) $request->input('cover_rev_content', []);
            $revDates = (array) $request->input('cover_rev_date', []);
            $revApprovals = (array) $request->input('cover_rev_approval', []);
            if (! empty($revNos) || ! empty($revContents)) {
                $revs = [];
                $maxCount = max(count($revNos), count($revContents), 5);
                for ($i = 0; $i < $maxCount; $i++) {
                    $revs[] = [
                        'rev' => (string) ($revNos[$i] ?? ''),
                        'content' => (string) ($revContents[$i] ?? ''),
                        'date' => (string) ($revDates[$i] ?? ''),
                        'approval' => (string) ($revApprovals[$i] ?? ''),
                    ];
                }
                $cover['revisions'] = $revs;
            }
            $payload['qcpc']['cover'] = $cover;
        }

        $payload['approvals']['dibuat'] = [
            'name' => $user->name ?? 'Engineering',
            'approved_at' => now()->format('d/m/Y H:i').' WIB',
        ];

        $this->engService->save($newPart, $payload);

        if ($trialDate) {
            $newPart->update(['tgl_trial' => $trialDate]);
        }

        $savedLabel = match ($activeTab) {
            'qcpc' => 'Form QCPC (Form 4.2-1D-4)',
            'qcpc-cover' => 'Sampul QCPC (Cover — Form 4.2-1D-4)',
            default => 'Form Trial Report (FES-AMK-1-004)',
        };

        return redirect()->route('marketing-cso.new-parts.engineering', ['newPart' => $newPart, 'doc' => $activeTab])
            ->with('success', "{$savedLabel} untuk {$newPart->code} berhasil disimpan.");
    }

    /** Approval Data Trial & QCPC oleh Kepala Engineering (Ka.Eng) */
    public function approve(Request $request, MarketingNewPart $newPart): RedirectResponse
    {
        $user = $request->user();
        if (! $user || ! $this->policy->approveKaEngineering($user)) {
            return back()->with('error', 'Akses ditolak: Hanya Kepala Engineering / Kepala Divisi Engineering / Super Admin yang dapat melakukan approval Trial & QCPC.');
        }

        $scope = (string) $request->input('scope', 'both');
        $notes = trim((string) $request->input('approval_notes', ''));
        $payload = $this->engService->loadOrInitialize($newPart);
        $allEngApproved = ! empty($payload['approvals']['ka_eng_trial']['approved'])
            && ! empty($payload['approvals']['ka_eng_qcpc']['approved'])
            && ! empty($payload['approvals']['spv_quality']['signed']);
        if ($allEngApproved || $newPart->stage === 'promoted_regular') {
            return back()->with('error', "QUALITY CHECK {$newPart->code} sudah memenuhi semua approval sehingga terkunci. Gunakan tombol Buka Kunci (Revisi) bila perlu revisi.");
        }

        $stamp = [
            'approved' => true,
            'name' => $user->name,
            'role' => is_object($user->role) ? $user->role->value : (string) $user->role,
            'approved_at' => now()->format('d/m/Y H:i').' WIB',
            'notes' => $notes !== '' ? $notes : null,
        ];

        if ($scope === 'trial' || $scope === 'both') {
            $payload['trial']['saved'] = true;
            $payload['approvals']['ka_eng_trial'] = $stamp;
        }
        if ($scope === 'qcpc' || $scope === 'both') {
            $payload['qcpc']['saved'] = true;
            $payload['approvals']['ka_eng_qcpc'] = $stamp;
        }

        $this->engService->save($newPart, $payload);

        $bothApproved = ! empty($payload['approvals']['ka_eng_trial']['approved']) && ! empty($payload['approvals']['ka_eng_qcpc']['approved']);
        $qualitySigned = ! empty($payload['approvals']['spv_quality']['signed']);
        if ($bothApproved && $qualitySigned) {
            $judgement = strtolower((string) ($payload['approvals']['spv_quality']['judgement'] ?? $payload['trial']['quality']['final_judgement'] ?? 'ng')) === 'ok' ? 'ok' : 'ng';
            $newPart->update([
                'hasil_trial_engineering' => $judgement,
                'tgl_trial' => $payload['trial']['date'] ?? now()->toDateString(),
                'catatan_engineering' => trim(($payload['trial']['quality']['comment'] ?? '') ?: "Trial Report & QCPC Approved Ka.Eng ({$user->name}) + Quality Check Signed SPV Quality ({$payload['approvals']['spv_quality']['name']})"),
                'stage' => 'engineering_trial',
            ]);

            MarketingNewPartLog::create([
                'marketing_new_part_id' => $newPart->id,
                'stage' => 'engineering_trial',
                'pic_name' => $user->name,
                'notes' => "Trial Report & QCPC di-approval oleh Kepala Engineering ({$user->name}). Status Quality Check: ".strtoupper($judgement),
            ]);

            AuditLogger::log('approve', $newPart, "Ka.Eng Approve Trial & QCPC {$newPart->code} ({$user->name})");
        }

        return redirect()->route('marketing-cso.new-parts.engineering', ['newPart' => $newPart, 'doc' => $scope === 'qcpc' ? 'qcpc' : 'trial'])
            ->with('success', $bothApproved
                ? ($qualitySigned
                    ? "Trial Report & QCPC {$newPart->code} telah di-approval oleh Kepala Engineering ({$user->name}). Status tahap d. Trial Eng diperbarui sesuai Quality Check."
                    : "Trial Report & QCPC {$newPart->code} telah di-approval oleh Kepala Engineering ({$user->name}). Menunggu tanda tangan digital Supervisor Quality pada bagian QUALITY CHECK untuk mengisi status OK.")
                : "Approval Kepala Engineering berhasil dicatat untuk {$newPart->code}.");
    }

    /** TTD Digital Supervisor Quality pada bagian QUALITY CHECK */
    public function signQuality(Request $request, MarketingNewPart $newPart): RedirectResponse
    {
        $user = $request->user();
        if (! $user || ! $this->policy->signQualitySupervisor($user)) {
            return back()->with('error', 'Akses ditolak: Hanya divisi QA/QC (Supervisor Quality / Ka.QA) atau Super Admin yang dapat menandatangani QUALITY CHECK.');
        }

        $validated = $request->validate([
            'final_judgement' => ['required', 'in:OK,NG'],
            'signature_image' => ['required', 'string', 'starts_with:data:image/png;base64,'],
            'quality_notes' => ['nullable', 'string', 'max:500'],
        ]);

        $payload = $this->engService->loadOrInitialize($newPart);
        $allEngApproved = ! empty($payload['approvals']['ka_eng_trial']['approved'])
            && ! empty($payload['approvals']['ka_eng_qcpc']['approved'])
            && ! empty($payload['approvals']['spv_quality']['signed']);
        if ($allEngApproved || $newPart->stage === 'promoted_regular') {
            return back()->with('error', "QUALITY CHECK {$newPart->code} sudah memenuhi semua approval sehingga terkunci. Gunakan tombol Buka Kunci (Revisi) bila perlu revisi.");
        }

        $signedAt = now()->format('d/m/Y H:i').' WIB';
        $sigHash = substr(hash('sha256', "{$newPart->id}|{$newPart->code}|{$user->id}|{$validated['final_judgement']}|{$signedAt}"), 0, 16);

        $payload['trial']['saved'] = true;
        $payload['trial']['quality']['final_judgement'] = $validated['final_judgement'];
        if (! empty($validated['quality_notes'])) {
            $payload['trial']['quality']['comment'] = $validated['quality_notes'];
        }

        $payload['approvals']['spv_quality'] = [
            'signed' => true,
            'name' => $user->name,
            'role' => is_object($user->role) ? $user->role->value : (string) $user->role,
            'judgement' => $validated['final_judgement'],
            'signature_image' => $validated['signature_image'],
            'signature_hash' => $sigHash,
            'signed_at' => $signedAt,
            'notes' => $validated['quality_notes'] ?? null,
        ];

        $this->engService->save($newPart, $payload);

        $judgementLower = strtolower($validated['final_judgement']);
        $bothApproved = ! empty($payload['approvals']['ka_eng_trial']['approved']) && ! empty($payload['approvals']['ka_eng_qcpc']['approved']);
        if ($judgementLower === 'ng' || ($judgementLower === 'ok' && $bothApproved)) {
            $newPart->update([
                'hasil_trial_engineering' => $judgementLower,
                'tgl_trial' => $payload['trial']['date'] ?? now()->toDateString(),
                'catatan_engineering' => trim(($payload['trial']['quality']['comment'] ?? '') ?: "Quality Check {$validated['final_judgement']} — TTD Digital SPV Quality: {$user->name} ({$signedAt})"),
                'stage' => 'engineering_trial',
            ]);
        }

        MarketingNewPartLog::create([
            'marketing_new_part_id' => $newPart->id,
            'stage' => 'engineering_trial',
            'pic_name' => $user->name,
            'notes' => "Quality Check ditandatangani digital oleh Supervisor Quality ({$user->name}) — Final Judgement: {$validated['final_judgement']} [Hash: {$sigHash}]",
        ]);

        AuditLogger::log('sign', $newPart, "SPV Quality TTD Digital Quality Check {$newPart->code}: {$validated['final_judgement']}");

        $msg = ($judgementLower === 'ok' && ! $bothApproved)
            ? "QUALITY CHECK {$newPart->code} berhasil ditandatangani secara digital oleh {$user->name} (Final Judgement: OK). Menunggu Approval Kepala Engineering pada Trial Report & QCPC untuk mengesahkan status Trial Engineering = OK."
            : "QUALITY CHECK {$newPart->code} berhasil ditandatangani secara digital oleh {$user->name} dengan Final Judgement: {$validated['final_judgement']}. Status Trial Engineering otomatis diperbarui menjadi {$validated['final_judgement']}.";

        return redirect()->route('marketing-cso.new-parts.engineering', ['newPart' => $newPart, 'doc' => 'trial'])
            ->with('success', $msg);
    }

    /** Buka Kunci (Revisi) Form Trial & QCPC khusus Super Admin / Kepala Engineering */
    public function unlock(Request $request, MarketingNewPart $newPart): RedirectResponse
    {
        $user = $request->user();
        if (! $user || ! $this->policy->approveKaEngineering($user)) {
            return back()->with('error', 'Akses ditolak: Hanya Super Admin / Kepala Engineering yang dapat membuka kunci revisi.');
        }

        $payload = $this->engService->loadOrInitialize($newPart);
        $curRev = (int) preg_replace('/[^0-9]/', '', (string) ($payload['trial']['revision'] ?? '0'));
        $nextRev = str_pad((string) ($curRev + 1), 2, '0', STR_PAD_LEFT);
        $payload['trial']['revision'] = $nextRev;

        $payload['approvals']['ka_eng_trial']['approved'] = false;
        $payload['approvals']['ka_eng_qcpc']['approved'] = false;
        $payload['approvals']['spv_quality']['signed'] = false;

        $this->engService->save($newPart, $payload);

        MarketingNewPartLog::create([
            'marketing_new_part_id' => $newPart->id,
            'stage' => $newPart->stage,
            'pic_name' => $user->name,
            'notes' => "Form Trial & QCPC dibuka kunci untuk Revisi {$nextRev} oleh {$user->name}",
        ]);

        AuditLogger::log('unlock', $newPart, "Unlock Trial & QCPC {$newPart->code} untuk Revisi {$nextRev} ({$user->name})");

        return redirect()->route('marketing-cso.new-parts.engineering', ['newPart' => $newPart, 'doc' => (string) $request->input('doc', 'trial')])
            ->with('success', "Kunci Form Trial & QCPC {$newPart->code} berhasil dibuka untuk Revisi {$nextRev}. Silakan lakukan perubahan lalu lakukan approval ulang.");
    }
}
