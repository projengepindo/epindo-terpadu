<?php

namespace App\Http\Controllers;

use App\Models\MachineSparepart;
use App\Models\MachineSparepartMovement;
use App\Models\MaintenanceMachine;
use App\Services\AuditLogger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class SparepartController extends Controller
{
    public function index(Request $request): View
    {
        $search = trim((string) $request->query('q', ''));
        $line = trim((string) $request->query('line', ''));
        $type = trim((string) $request->query('type', ''));
        $status = trim((string) $request->query('status', ''));

        $allSpareparts = MachineSparepart::with('machine')
            ->where('is_active', true)
            ->orderBy('code')
            ->get();

        $filtered = $allSpareparts->filter(function (MachineSparepart $sp) use ($search, $line, $type, $status) {
            if ($search !== '') {
                $hay = strtolower($sp->code.' '.$sp->nama_part.' '.$sp->type_part.' '.$sp->maker.' '.$sp->lokasi_rak.' '.($sp->machine?->name ?? ''));
                if (! str_contains($hay, strtolower($search))) {
                    return false;
                }
            }
            if ($line !== '' && strtoupper((string) $sp->line_code) !== strtoupper($line)) {
                return false;
            }
            if ($type !== '' && strcasecmp((string) $sp->type_part, $type) !== 0) {
                return false;
            }
            if ($status === 'low' && ! $sp->isLowStock()) {
                return false;
            }
            if ($status === 'ok' && $sp->isLowStock()) {
                return false;
            }

            return true;
        })->values();

        $lowStockItems = $allSpareparts->filter(fn (MachineSparepart $sp) => $sp->isLowStock())->values();
        $totalItems = $allSpareparts->count();
        $totalValue = round($allSpareparts->sum(fn (MachineSparepart $sp) => $sp->stockValue()), 0);
        $lowCount = $lowStockItems->count();

        $monthStart = now()->startOfMonth()->toDateString();
        $monthIn = (float) MachineSparepartMovement::where('type', 'in')->where('tanggal', '>=', $monthStart)->sum('qty');
        $monthOut = (float) MachineSparepartMovement::where('type', 'out')->where('tanggal', '>=', $monthStart)->sum('qty');

        $movements = MachineSparepartMovement::with(['sparepart', 'machine', 'repairOrder', 'creator'])
            ->latest('tanggal')
            ->latest('id')
            ->limit(60)
            ->get();

        $machines = MaintenanceMachine::where('is_active', true)->orderBy('line_code')->orderBy('name')->get();
        $lines = $allSpareparts->pluck('line_code')->filter()->unique()->sort()->values();
        $types = $allSpareparts->pluck('type_part')->filter()->unique()->sort()->values();

        $erpMachineCount = 0;
        if ($this->isErpMasterEnabled()) {
            try {
                $erpMachineCount = (int) DB::connection('epindo_master')->table('listmesin_mtc')->count();
            } catch (\Throwable) {
            }
        }

        // Analisa & Saran Otomatis
        $analysis = [];
        if ($lowCount > 0) {
            $names = $lowStockItems->take(4)->map(fn ($s) => "{$s->nama_part} ({$s->stok_aktual}/{$s->qty_min} {$s->satuan})")->implode(', ');
            $analysis[] = "Terdapat {$lowCount} item sparepart di bawah/pada batas stok minimum: {$names}. Segera buat PR/PO pembelian ulang.";
        } else {
            $analysis[] = 'Seluruh item sparepart berada di atas batas stok minimum (aman).';
        }
        if ($monthOut > $monthIn && $monthOut > 0) {
            $analysis[] = "Pemakaian sparepart bulan ini ({$monthOut}) lebih tinggi dari stok masuk ({$monthIn}). Pastikan buffer stok untuk PM terjadwal tetap terjaga.";
        }

        return view('spareparts.index', compact(
            'filtered',
            'allSpareparts',
            'lowStockItems',
            'totalItems',
            'totalValue',
            'lowCount',
            'monthIn',
            'monthOut',
            'movements',
            'machines',
            'lines',
            'types',
            'erpMachineCount',
            'analysis',
            'search',
            'line',
            'type',
            'status',
        ));
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'code' => ['required', 'string', 'max:40', 'unique:machine_spareparts,code'],
            'nama_part' => ['required', 'string', 'max:255'],
            'type_part' => ['nullable', 'string', 'max:100'],
            'maker' => ['nullable', 'string', 'max:80'],
            'satuan' => ['required', 'string', 'max:30'],
            'maintenance_machine_id' => ['nullable', 'integer', 'exists:maintenance_machines,id'],
            'line_code' => ['nullable', 'string', 'max:20'],
            'lokasi_rak' => ['nullable', 'string', 'max:60'],
            'stok_aktual' => ['required', 'numeric', 'min:0'],
            'qty_min' => ['required', 'numeric', 'min:0'],
            'qty_max' => ['nullable', 'numeric', 'min:0'],
            'harga_satuan' => ['nullable', 'numeric', 'min:0'],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);

        DB::transaction(function () use ($validated, $request) {
            $sp = MachineSparepart::create([
                ...$validated,
                'harga_satuan' => $validated['harga_satuan'] ?? 0,
            ]);

            if ((float) $sp->stok_aktual > 0) {
                MachineSparepartMovement::create([
                    'machine_sparepart_id' => $sp->id,
                    'maintenance_machine_id' => $sp->maintenance_machine_id,
                    'type' => 'in',
                    'qty' => (float) $sp->stok_aktual,
                    'stok_sebelum' => 0,
                    'stok_sesudah' => (float) $sp->stok_aktual,
                    'reference_no' => 'STOK-AWAL',
                    'tanggal' => now()->toDateString(),
                    'keterangan' => 'Stok awal master sparepart',
                    'created_by' => $request->user()?->id,
                ]);
            }

            AuditLogger::log('create', $sp, "Tambah master sparepart {$sp->code} - {$sp->nama_part}");
        });

        return back()->with('success', 'Master sparepart mesin berhasil ditambahkan.');
    }

    public function update(Request $request, MachineSparepart $sparepart): RedirectResponse
    {
        $validated = $request->validate([
            'nama_part' => ['required', 'string', 'max:255'],
            'type_part' => ['nullable', 'string', 'max:100'],
            'maker' => ['nullable', 'string', 'max:80'],
            'satuan' => ['required', 'string', 'max:30'],
            'maintenance_machine_id' => ['nullable', 'integer', 'exists:maintenance_machines,id'],
            'line_code' => ['nullable', 'string', 'max:20'],
            'lokasi_rak' => ['nullable', 'string', 'max:60'],
            'qty_min' => ['required', 'numeric', 'min:0'],
            'qty_max' => ['nullable', 'numeric', 'min:0'],
            'harga_satuan' => ['nullable', 'numeric', 'min:0'],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);

        $sparepart->update([
            ...$validated,
            'harga_satuan' => $validated['harga_satuan'] ?? 0,
        ]);

        AuditLogger::log('update', $sparepart, "Update master sparepart {$sparepart->code}");

        return back()->with('success', "Sparepart {$sparepart->code} berhasil diperbarui.");
    }

    public function destroy(MachineSparepart $sparepart): RedirectResponse
    {
        $code = $sparepart->code;
        $sparepart->delete();
        AuditLogger::log('delete', null, "Hapus master sparepart {$code}");

        return back()->with('success', "Sparepart {$code} dihapus.");
    }

    public function storeMovement(Request $request, MachineSparepart $sparepart): RedirectResponse
    {
        $validated = $request->validate([
            'type' => ['required', 'in:in,out,adjustment'],
            'qty' => ['required', 'numeric', 'min:0.01'],
            'maintenance_machine_id' => ['nullable', 'integer', 'exists:maintenance_machines,id'],
            'reference_no' => ['nullable', 'string', 'max:100'],
            'tanggal' => ['required', 'date'],
            'keterangan' => ['nullable', 'string', 'max:255'],
        ]);

        DB::transaction(function () use ($sparepart, $validated, $request) {
            $locked = MachineSparepart::lockForUpdate()->findOrFail($sparepart->id);
            $before = (float) $locked->stok_aktual;
            $qty = (float) $validated['qty'];

            $after = match ($validated['type']) {
                'in' => round($before + $qty, 2),
                'out' => max(0.0, round($before - $qty, 2)),
                'adjustment' => round($qty, 2),
            };

            $locked->update(['stok_aktual' => $after]);

            MachineSparepartMovement::create([
                'machine_sparepart_id' => $locked->id,
                'maintenance_machine_id' => $validated['maintenance_machine_id'] ?? $locked->maintenance_machine_id,
                'type' => $validated['type'],
                'qty' => $qty,
                'stok_sebelum' => $before,
                'stok_sesudah' => $after,
                'reference_no' => $validated['reference_no'] ?? null,
                'tanggal' => $validated['tanggal'],
                'keterangan' => $validated['keterangan'] ?? null,
                'created_by' => $request->user()?->id,
            ]);

            AuditLogger::log('update', $locked, "Mutasi sparepart {$locked->code} ({$validated['type']} {$qty}): {$before} -> {$after}");
        });

        return back()->with('success', "Mutasi stok {$sparepart->nama_part} berhasil dicatat.");
    }

    public function syncMachinesFromErp(): RedirectResponse
    {
        if (! $this->isErpMasterEnabled()) {
            return back()->with('error', 'Koneksi epindo_master belum diaktifkan.');
        }

        $rows = DB::connection('epindo_master')->table('listmesin_mtc')->get();
        $created = 0;

        foreach ($rows as $r) {
            $code = trim((string) ($r->no_seri ?: 'ERP-M-'.$r->id));
            if ($code === '') {
                $code = 'ERP-M-'.$r->id;
            }
            $machine = MaintenanceMachine::firstOrCreate(
                ['code' => substr($code, 0, 40)],
                [
                    'name' => trim((string) ($r->nama_mesin ?: 'Mesin #'.$r->id)),
                    'line_code' => strtoupper(trim((string) ($r->line ?: 'ALL'))),
                    'location' => trim((string) ($r->type_mesin ?? '')),
                    'brand_model' => trim((string) ($r->maker ?? '')),
                    'pm_interval_days' => 30,
                    'is_active' => true,
                ]
            );
            if ($machine->wasRecentlyCreated) {
                $created++;
            }
        }

        return back()->with('success', "Sinkronisasi mesin ERP selesai: {$created} mesin baru ditambahkan (total referensi ERP: {$rows->count()}).");
    }

    private function isErpMasterEnabled(): bool
    {
        return (bool) env('EPINDO_MASTER_ENABLED', true)
            && ! empty(config('database.connections.epindo_master.host'))
            && ! empty(config('database.connections.epindo_master.database'))
            && ! empty(config('database.connections.epindo_master.username'));
    }
}
