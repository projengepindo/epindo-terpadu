<?php

namespace App\Http\Controllers;

use App\Enums\RescheduleStatus;
use App\Models\RepairOrder;
use App\Services\AuditTrailService;
use App\Services\ImageStorageService;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class RescheduleController extends Controller
{
    public function __construct(
        private readonly AuditTrailService $audit,
        private readonly ImageStorageService $imageService,
    ) {}

    public function store(Request $request, RepairOrder $repairOrder): RedirectResponse
    {
        Gate::authorize('proposeReschedule', $repairOrder);

        $currentTarget = $repairOrder->effective_commitment_date->format('Y-m-d');

        $validated = $request->validate([
            'new_date' => ['required', 'date', 'after:'.$currentTarget],
            'category' => ['required', 'string', 'max:120'],
            'reason' => ['required', 'string', 'min:10', 'max:2000'],
            'evidence_photo' => ['nullable', 'image', 'max:5120'],
        ], [
            'new_date.after' => 'Usulan Tanggal Reschedule baru harus lebih lambat dari Kesanggupan Tanggal saat ini ('.$repairOrder->effective_commitment_date->format('d-m-Y').').',
            'reason.min' => 'Alasan kendala & mitigasi minimal 10 karakter.',
        ]);

        $photoPath = null;
        if ($request->hasFile('evidence_photo')) {
            $photoPath = $this->imageService->storeUploadedPhoto($request->file('evidence_photo'), 'reschedules');
        }

        $user = $request->user();
        $reschedule = $repairOrder->reschedules()->create([
            'old_date' => $currentTarget,
            'new_date' => $validated['new_date'],
            'category' => $validated['category'],
            'reason' => trim($validated['reason']),
            'evidence_photo_path' => $photoPath,
            'proposed_by' => $user->id,
            'proposed_by_name' => $user->name,
            'proposed_at' => now(),
            'status' => RescheduleStatus::Pending,
        ]);

        $this->audit->record(
            sprintf(
                'Mengajukan Reschedule %s dari %s ke %s (%s)',
                $repairOrder->nomor,
                Carbon::parse($currentTarget)->format('d-m-Y'),
                $reschedule->new_date->format('d-m-Y'),
                $reschedule->category
            ),
            $repairOrder
        );

        return back()->with('success', "Pengajuan Reschedule {$repairOrder->nomor} berhasil dikirim ke Requester.");
    }

    public function decide(Request $request, RepairOrder $repairOrder): RedirectResponse
    {
        Gate::authorize('decideReschedule', $repairOrder);

        $validated = $request->validate([
            'decision' => ['required', Rule::in(['Approved', 'Rejected'])],
            'decision_note' => ['required', 'string', 'min:5', 'max:1000'],
        ], [
            'decision_note.required' => 'Catatan keputusan Requester wajib diisi.',
        ]);

        $pending = $repairOrder->pendingReschedule();
        if (! $pending) {
            return back()->with('error', 'Tidak ada pengajuan reschedule pending pada dokumen ini.');
        }

        $user = $request->user();
        $status = RescheduleStatus::from($validated['decision']);
        $note = trim($validated['decision_note']);

        DB::transaction(function () use ($repairOrder, $pending, $status, $user, $note) {
            $pending->update([
                'status' => $status,
                'decided_by' => $user->id,
                'decided_by_name' => $user->name,
                'decided_at' => now(),
                'decision_note' => $note,
            ]);

            if ($status === RescheduleStatus::Approved) {
                $newDate = $pending->new_date->format('Y-m-d');
                $repairOrder->update([
                    'effective_commitment_date' => $newDate,
                    'commitment_set_by_spk' => true,
                ]);
                $repairOrder->jobs()->update(['target_date' => $newDate]);

                $this->audit->record(
                    sprintf('Menyetujui (APPROVE) Reschedule %s ke tanggal baru %s — Catatan: %s', $repairOrder->nomor, $pending->new_date->format('d-m-Y'), $note),
                    $repairOrder
                );
            } else {
                $this->audit->record(
                    sprintf('Menolak (REJECT) Reschedule %s — Alasan: %s', $repairOrder->nomor, $note),
                    $repairOrder
                );
            }
        });

        if ($status === RescheduleStatus::Approved) {
            return back()->with('success', "Reschedule {$repairOrder->nomor} DISETUJUI. Target baru: {$pending->new_date->format('d-m-Y')}.");
        }

        return back()->with('error', "Pengajuan Reschedule {$repairOrder->nomor} DITOLAK.");
    }
}
