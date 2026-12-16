<?php

namespace App\Http\Controllers;

use App\Enums\RepairStatus;
use App\Models\MachineSparepart;
use App\Models\MachineSparepartMovement;
use App\Models\RepairOrder;
use App\Models\RepairOrderSparepart;
use App\Services\AuditTrailService;
use App\Services\ImageStorageService;
use App\Services\SlaCalculatorService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

class ProgressController extends Controller
{
    public function __construct(
        private readonly SlaCalculatorService $slaService,
        private readonly AuditTrailService $audit,
        private readonly ImageStorageService $imageService,
    ) {}

    public function index(): RedirectResponse
    {
        $first = RepairOrder::latest('tanggal_request')->latest('id')->first();
        if (! $first) {
            return redirect()->route('surat-perintaan-perbaikan.index')->with('error', 'Belum ada dokumen SPK.');
        }

        return redirect()->route('progress.show', $first);
    }

    public function show(RepairOrder $repairOrder): View
    {
        Gate::authorize('view', $repairOrder);
        $repairOrder->load(['jobs', 'spareparts', 'workers', 'reschedules', 'photos']);

        // Ensure 3 worker slots exist
        foreach ([1, 2, 3] as $slot) {
            if (! $repairOrder->workers->firstWhere('slot', $slot)) {
                $repairOrder->workers()->create(['slot' => $slot, 'signed' => false]);
            }
        }
        $repairOrder->load('workers');

        $allOrders = RepairOrder::with('jobs')->orderByDesc('tanggal_request')->orderByDesc('id')->get();
        $sla = $this->slaService->evaluate($repairOrder);
        $masterSpareparts = MachineSparepart::where('is_active', true)->orderBy('nama_part')->get();

        return view('progress.show', [
            'order' => $repairOrder,
            'allOrders' => $allOrders,
            'sla' => $sla,
            'masterSpareparts' => $masterSpareparts,
        ]);
    }

    public function updateJobs(Request $request, RepairOrder $repairOrder): RedirectResponse
    {
        Gate::authorize('controlProgress', $repairOrder);

        $validated = $request->validate([
            'realisasi' => ['required', 'array'],
            'realisasi.*' => ['required', 'numeric', 'min:0'],
        ]);

        DB::transaction(function () use ($repairOrder, $validated) {
            foreach ($repairOrder->jobs as $job) {
                if (array_key_exists($job->id, $validated['realisasi'])) {
                    $val = min((float) $job->unit, max(0, (float) $validated['realisasi'][$job->id]));
                    $job->update(['realisasi' => $val]);
                }
            }

            $repairOrder->refresh();
            if ($repairOrder->progress_percent > 0 && $repairOrder->status === RepairStatus::WaitingReceiver) {
                $repairOrder->update(['status' => RepairStatus::InProgress]);
            }

            $this->audit->record(
                sprintf('Memperbarui realisasi progress %s menjadi %d%%', $repairOrder->nomor, $repairOrder->progress_percent),
                $repairOrder
            );
        });

        return back()->with('success', 'Realisasi progress pekerjaan berhasil diperbarui.');
    }

    public function updateExecution(Request $request, RepairOrder $repairOrder): RedirectResponse
    {
        Gate::authorize('controlProgress', $repairOrder);

        $validated = $request->validate([
            'tindakan' => ['nullable', 'string'],
            'hasil_pekerjaan' => ['nullable', 'string'],
            'started_at' => ['nullable', 'date'],
            'completed_at' => ['nullable', 'date', 'after_or_equal:started_at'],
            'repair_hours' => ['nullable', 'numeric', 'min:0', 'max:9999'],
            'downtime_hours' => ['nullable', 'numeric', 'min:0', 'max:9999'],
            'time_keterangan' => ['nullable', 'string', 'max:255'],
        ]);

        $repairHours = (float) ($validated['repair_hours'] ?? 0);
        $downtimeHours = (float) ($validated['downtime_hours'] ?? 0);

        // Aturan: hanya SPP dengan status STOP / STOP LINE yang dihitung Downtime; selain itu masuk ke Repair
        if (! $repairOrder->isStopDowntime()) {
            if ($downtimeHours > 0) {
                $repairHours = $repairHours > 0 ? round($repairHours + $downtimeHours, 2) : $downtimeHours;
            }
            $downtimeHours = 0.0;
        }

        $repairOrder->update([
            'tindakan' => $validated['tindakan'] ?? null,
            'hasil_pekerjaan' => $validated['hasil_pekerjaan'] ?? null,
            'started_at' => $validated['started_at'] ?: null,
            'completed_at' => $validated['completed_at'] ?: null,
            'repair_hours' => $repairHours,
            'downtime_hours' => $downtimeHours,
            'time_keterangan' => $validated['time_keterangan'] ?? null,
        ]);

        $this->audit->record("Memperbarui tindakan, hasil & waktu pengerjaan {$repairOrder->nomor}", $repairOrder);

        return back()->with('success', 'Tindakan, hasil & catatan waktu pengerjaan tersimpan.');
    }

    public function storeSparepart(Request $request, RepairOrder $repairOrder): RedirectResponse
    {
        Gate::authorize('controlProgress', $repairOrder);

        $validated = $request->validate([
            'machine_sparepart_id' => ['nullable', 'integer', 'exists:machine_spareparts,id'],
            'nama_sparepart' => ['required_without:machine_sparepart_id', 'nullable', 'string', 'max:255'],
            'jumlah' => ['required', 'numeric', 'min:0.1'],
            'satuan' => ['nullable', 'string', 'max:40'],
        ]);

        $sp = DB::transaction(function () use ($validated, $repairOrder, $request) {
            $masterId = $validated['machine_sparepart_id'] ?? null;
            $nama = trim((string) ($validated['nama_sparepart'] ?? ''));
            $satuan = trim((string) ($validated['satuan'] ?? 'Pcs'));

            if ($masterId) {
                $master = MachineSparepart::lockForUpdate()->find($masterId);
                if ($master) {
                    $nama = $nama !== '' ? $nama : $master->nama_part;
                    $satuan = $satuan !== '' ? $satuan : $master->satuan;
                    $before = (float) $master->stok_aktual;
                    $qty = (float) $validated['jumlah'];
                    $after = max(0.0, round($before - $qty, 2));
                    $master->update(['stok_aktual' => $after]);

                    MachineSparepartMovement::create([
                        'machine_sparepart_id' => $master->id,
                        'repair_order_id' => $repairOrder->id,
                        'maintenance_machine_id' => $master->maintenance_machine_id,
                        'type' => 'out',
                        'qty' => $qty,
                        'stok_sebelum' => $before,
                        'stok_sesudah' => $after,
                        'reference_no' => $repairOrder->nomor,
                        'tanggal' => now()->toDateString(),
                        'keterangan' => "Pemakaian perbaikan {$repairOrder->nomor} ({$repairOrder->nama_mesin})",
                        'created_by' => $request->user()?->id,
                    ]);
                }
            }

            return $repairOrder->spareparts()->create([
                'machine_sparepart_id' => $masterId,
                'nama_sparepart' => $nama,
                'jumlah' => (float) $validated['jumlah'],
                'satuan' => $satuan ?: 'Pcs',
            ]);
        });

        $this->audit->record("Menambahkan spare part {$sp->nama_sparepart} ({$sp->jumlah} {$sp->satuan}) pada {$repairOrder->nomor}", $repairOrder);

        return back()->with('success', 'Spare part berhasil ditambahkan.');
    }

    public function destroySparepart(RepairOrder $repairOrder, RepairOrderSparepart $sparepart): RedirectResponse
    {
        Gate::authorize('controlProgress', $repairOrder);
        abort_unless($sparepart->repair_order_id === $repairOrder->id, 404);

        $name = $sparepart->nama_sparepart;
        DB::transaction(function () use ($sparepart, $repairOrder) {
            if ($sparepart->machine_sparepart_id) {
                $master = MachineSparepart::lockForUpdate()->find($sparepart->machine_sparepart_id);
                if ($master) {
                    $before = (float) $master->stok_aktual;
                    $qty = (float) $sparepart->jumlah;
                    $after = round($before + $qty, 2);
                    $master->update(['stok_aktual' => $after]);

                    MachineSparepartMovement::create([
                        'machine_sparepart_id' => $master->id,
                        'repair_order_id' => $repairOrder->id,
                        'type' => 'in',
                        'qty' => $qty,
                        'stok_sebelum' => $before,
                        'stok_sesudah' => $after,
                        'reference_no' => $repairOrder->nomor,
                        'tanggal' => now()->toDateString(),
                        'keterangan' => "Pembatalan pemakaian sparepart dari {$repairOrder->nomor}",
                        'created_by' => auth()->id(),
                    ]);
                }
            }
            $sparepart->delete();
        });

        $this->audit->record("Menghapus spare part {$name} dari {$repairOrder->nomor}", $repairOrder);

        return back()->with('success', 'Spare part dihapus.');
    }

    public function signWorker(Request $request, RepairOrder $repairOrder, int $slot): RedirectResponse
    {
        Gate::authorize('controlProgress', $repairOrder);
        abort_unless(in_array($slot, [1, 2, 3], true), 404);

        $validated = $request->validate([
            'nama' => ['required', 'string', 'max:120'],
            'signature_data' => ['required', 'string'],
        ]);

        $sigPath = $this->imageService->storeBase64Image($validated['signature_data'], 'signatures');
        if (! $sigPath) {
            return back()->with('error', 'Tanda tangan pelaksana tidak valid.');
        }

        $worker = $repairOrder->workers()->firstOrCreate(['slot' => $slot]);
        $this->imageService->deleteIfExists($worker->signature_path);

        $worker->update([
            'nama' => trim($validated['nama']),
            'signed' => true,
            'signature_path' => $sigPath,
            'signed_at' => now(),
        ]);

        $this->audit->record("Paraf pelaksana #{$slot} ({$worker->nama}) pada {$repairOrder->nomor}", $repairOrder);

        return back()->with('success', "Paraf pelaksana {$worker->nama} berhasil disimpan.");
    }

    public function signHandover(Request $request, RepairOrder $repairOrder, string $slot): RedirectResponse
    {
        abort_unless(in_array($slot, ['dibuat', 'diterima'], true), 404);

        Gate::authorize($slot === 'dibuat' ? 'signHandoverDibuat' : 'signHandoverDiterima', $repairOrder);

        $validated = $request->validate([
            'signature_data' => ['required', 'string'],
        ]);

        $user = $request->user();
        if ($slot === 'diterima' && ! $repairOrder->handover_dibuat_at && ! $user->isAdminIso()) {
            return back()->with('error', 'Penerima SPK (Level 3) harus mengesahkan kolom "Dibuat" terlebih dahulu sebelum serah terima BAST ditutup.');
        }

        $sigPath = $this->imageService->storeBase64Image($validated['signature_data'], 'signatures');
        if (! $sigPath) {
            return back()->with('error', 'Tanda tangan serah terima tidak valid.');
        }

        DB::transaction(function () use ($repairOrder, $slot, $user, $sigPath) {
            $colPrefix = "handover_{$slot}";
            $this->imageService->deleteIfExists($repairOrder->{"{$colPrefix}_signature_path"});

            $updates = [
                "{$colPrefix}_by" => $user->id,
                "{$colPrefix}_name" => $user->name,
                "{$colPrefix}_at" => now(),
                "{$colPrefix}_signature_path" => $sigPath,
            ];

            if ($slot === 'diterima') {
                $updates['status'] = RepairStatus::Completed;
                if (! $repairOrder->completed_at) {
                    $updates['completed_at'] = now();
                }
                foreach ($repairOrder->jobs as $job) {
                    $job->update(['realisasi' => $job->unit]);
                }
            }

            $repairOrder->update($updates);
            $this->audit->record("Pengesahan BAST ({$slot}) pada {$repairOrder->nomor} oleh {$user->name}", $repairOrder);
        });

        return back()->with('success', 'Serah Terima Perbaikan ('.strtoupper($slot).') berhasil disahkan.');
    }
}
