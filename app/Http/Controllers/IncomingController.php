<?php

namespace App\Http\Controllers;

use App\Models\IncomingBuffingLog;
use App\Models\IncomingCheckCard;
use App\Models\IncomingReceipt;
use App\Services\AuditLogger;
use App\Services\RealtimeNotifier;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class IncomingController extends Controller
{
    public function index(Request $request): View
    {
        $tab = (string) $request->query('tab', 'receipts');
        if (! in_array($tab, ['receipts', 'raw-loading', 'buffing', 'cards', 'erp-live'], true)) {
            $tab = 'receipts';
        }

        $lineFilter = strtoupper(trim((string) $request->query('line', '')));
        $search = trim((string) $request->query('q', ''));
        $dateFrom = trim((string) $request->query('date_from', now()->startOfMonth()->toDateString()));
        $dateTo = trim((string) $request->query('date_to', now()->toDateString()));

        $allReceipts = IncomingReceipt::with(['checkCards', 'buffingLogs'])
            ->when($dateFrom !== '', fn ($q) => $q->whereDate('tgl_input', '>=', $dateFrom))
            ->when($dateTo !== '', fn ($q) => $q->whereDate('tgl_input', '<=', $dateTo))
            ->latest('tgl_input')
            ->latest('id')
            ->get();

        $receipts = $allReceipts->filter(function (IncomingReceipt $r) use ($lineFilter, $search) {
            if ($lineFilter !== '' && strtoupper($r->standar_line) !== $lineFilter) {
                return false;
            }
            if ($search !== '') {
                $hay = strtolower($r->incoming_number.' '.$r->no_sj_customer.' '.$r->customer.' '.$r->nama_part.' '.($r->subcon_name ?? ''));
                if (! str_contains($hay, strtolower($search))) {
                    return false;
                }
            }

            return true;
        })->values();

        // Group receipts by tgl_input (date) then by customer
        $groupedReceipts = $receipts->groupBy(function ($r) {
            return $r->tgl_input ? $r->tgl_input->format('Y-m-d') : 'Tanpa Tanggal';
        })->map(function ($dateGroup) {
            return $dateGroup->groupBy('customer');
        });

        $rawLoadingReceipts = $receipts->where('perlu_buffing', false)->values();
        $buffingReceipts = $receipts->where('perlu_buffing', true)->values();
        $checkCards = IncomingCheckCard::with('receipt')
            ->when($lineFilter !== '', fn ($q) => $q->where('line_code', $lineFilter))
            ->when($dateFrom !== '' || $dateTo !== '', fn ($q) => $q->whereHas('receipt', function ($rq) use ($dateFrom, $dateTo) {
                if ($dateFrom !== '') {
                    $rq->whereDate('tgl_input', '>=', $dateFrom);
                }
                if ($dateTo !== '') {
                    $rq->whereDate('tgl_input', '<=', $dateTo);
                }
            }))
            ->latest('id')
            ->get();

        // KPI Kinerja Tim Incoming (SLA <= 1 hari kerja)
        $totalSj = $allReceipts->count();
        $lateSjList = $allReceipts->where('is_late_input', true)->values();
        $lateCount = $lateSjList->count();
        $onTimePct = $totalSj > 0 ? round((($totalSj - $lateCount) / $totalSj) * 100, 1) : 100.0;
        $slaTeamGood = $lateCount === 0;

        $pendingVerif = $allReceipts->where('status', 'pending_verification')->count();
        $inBuffingCount = $allReceipts->whereIn('status', ['ready_for_subcon_buffing', 'at_subcon_buffing', 'waiting_buffing_inspection'])->count();
        $okCardsCount = $checkCards->where('card_type', 'OK')->count();
        $ngCardsCount = $checkCards->where('card_type', 'NG')->count();
        $ngMatCardsCount = $checkCards->where('card_type', 'NG_MATERIAL')->count();

        // Live ERP reference (epindo_master.incoming & inspeksi_incoming_subcon)
        $erpMasterEnabled = $this->isErpMasterEnabled();
        $erpIncoming = collect();
        $erpSubcon = collect();
        if ($erpMasterEnabled && $tab === 'erp-live') {
            try {
                $m = DB::connection('epindo_master');
                $erpIncoming = $m->table('incoming as i')
                    ->leftJoin('mstcustomer as c', 'c.cus_id', '=', 'i.cus_id')
                    ->leftJoin('part_all as p', 'p.part_id', '=', 'i.part_id')
                    ->whereNull('i.deleted_at')
                    ->when($dateFrom !== '', fn ($q) => $q->whereDate('i.tgl_input', '>=', $dateFrom))
                    ->when($dateTo !== '', fn ($q) => $q->whereDate('i.tgl_input', '<=', $dateTo))
                    ->when($search !== '', fn ($q) => $q->where(function ($w) use ($search) {
                        $w->where('i.no_sj_customer', 'like', "%{$search}%")
                            ->orWhere('p.partname', 'like', "%{$search}%")
                            ->orWhere('c.cus_code', 'like', "%{$search}%");
                    }))
                    ->orderByDesc('i.id')
                    ->limit(80)
                    ->get([
                        'i.id', 'i.tgl_sj_customer', 'i.tgl_input', 'i.no_sj_customer', 'i.no_po_customer',
                        'c.cus_code', 'p.partname', 'i.qty_sj', 'i.qty_aktual', 'i.tipe_qty', 'i.jenis_part', 'i.pic',
                    ]);

                $erpSubcon = $m->table('inspeksi_incoming_subcon as s')
                    ->leftJoin('part_all as p', 'p.part_id', '=', 's.part_id')
                    ->whereNull('s.deleted_at')
                    ->orderByDesc('s.id')
                    ->limit(50)
                    ->get(['s.id', 's.tgl_sj', 's.no_sj', 'p.partname', 's.qty_sj', 's.jml_ok', 's.jml_ng', 's.jns_ng', 's.jns_material']);
            } catch (\Throwable) {
            }
        }

        // Analisa & Saran Otomatis
        $analysis = [];
        if ($lateCount > 0) {
            $sjSample = $lateSjList->take(3)->map(fn ($r) => "{$r->no_sj_customer} ({$r->input_delay_workdays} hari kerja)")->implode(', ');
            $analysis[] = "PERINGATAN SLA: {$lateCount} Surat Jalan diinput melebihi 1 hari kerja ({$sjSample}). Kinerja tim Incoming TIDAK BAGUS — tingkatkan ketepatan waktu input SJ.";
        } else {
            $analysis[] = 'Kinerja input Surat Jalan tim Incoming BAGUS (100% diinput <= 1 hari kerja).';
        }
        if ($pendingVerif > 0) {
            $analysis[] = "Ada {$pendingVerif} SJ menunggu verifikasi nama part & input Qty Aktual.";
        }
        if ($inBuffingCount > 0) {
            $analysis[] = "Ada {$inBuffingCount} lot sedang dalam siklus Subcon Buffing / Inspeksi Kualitas Buffing.";
        }

        return view('incoming.index', compact(
            'tab', 'lineFilter', 'search', 'dateFrom', 'dateTo',
            'receipts', 'groupedReceipts', 'rawLoadingReceipts', 'buffingReceipts', 'checkCards',
            'totalSj', 'lateSjList', 'lateCount', 'onTimePct', 'slaTeamGood',
            'pendingVerif', 'inBuffingCount', 'okCardsCount', 'ngCardsCount', 'ngMatCardsCount',
            'erpMasterEnabled', 'erpIncoming', 'erpSubcon', 'analysis'
        ));
    }

    /** 1. Input Surat Jalan dari Customer + Evaluasi SLA <= 1 Hari Kerja */
    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'no_sj_customer' => ['required', 'string', 'max:100'],
            'tgl_sj_customer' => ['required', 'date'],
            'tgl_input' => ['required', 'date'],
            'no_po_customer' => ['nullable', 'string', 'max:100'],
            'customer' => ['required', 'string', 'max:150'],
            'nama_part' => ['required', 'string', 'max:255'],
            'satuan' => ['required', 'string', 'max:30'],
            'qty_sj' => ['required', 'numeric', 'min:0.01'],
            'standar_line' => ['required', 'in:PZ6,PZIR,PN1,PBR,PHC,PEN'],
            'perlu_buffing' => ['nullable', 'boolean'],
        ]);

        $workdays = $this->countWorkdays($validated['tgl_sj_customer'], $validated['tgl_input']);
        $isLate = $workdays > 1;
        $user = $request->user();

        $prefix = 'INC-'.date('ym', strtotime($validated['tgl_input'])).'-';
        $seq = IncomingReceipt::where('incoming_number', 'like', $prefix.'%')->count() + 1;

        $receipt = IncomingReceipt::create([
            'incoming_number' => $prefix.str_pad((string) $seq, 3, '0', STR_PAD_LEFT),
            'no_sj_customer' => $validated['no_sj_customer'],
            'tgl_sj_customer' => $validated['tgl_sj_customer'],
            'tgl_input' => $validated['tgl_input'],
            'input_delay_workdays' => $workdays,
            'is_late_input' => $isLate,
            'no_po_customer' => $validated['no_po_customer'] ?? null,
            'customer' => $validated['customer'],
            'nama_part' => $validated['nama_part'],
            'satuan' => $validated['satuan'],
            'qty_sj' => (float) $validated['qty_sj'],
            'standar_line' => $validated['standar_line'],
            'perlu_buffing' => (bool) ($validated['perlu_buffing'] ?? false),
            'status' => 'pending_verification',
            'pic_incoming' => $user?->name ?? 'Tim Incoming',
            'created_by' => $user?->id,
        ]);

        AuditLogger::log('create', $receipt, "Input Incoming SJ {$receipt->no_sj_customer} (delay {$workdays} hari kerja)");

        if ($isLate) {
            RealtimeNotifier::broadcast('incoming.sla_late', [
                'incoming_number' => $receipt->incoming_number,
                'no_sj_customer' => $receipt->no_sj_customer,
                'delay_workdays' => $workdays,
                'message' => "NOTIFIKASI SLA: Input SJ {$receipt->no_sj_customer} terlambat {$workdays} hari kerja (> 1 hari kerja). Kinerja tim Incoming tidak bagus.",
            ]);

            return redirect()->route('incoming.index', ['tab' => 'receipts'])
                ->with('error', "NOTIFIKASI KETERLAMBATAN: SJ {$receipt->no_sj_customer} diinput {$workdays} hari kerja setelah Tgl SJ (> 1 hari kerja)! Kinerja tim Incoming dinilai TIDAK BAGUS.");
        }

        return redirect()->route('incoming.index', ['tab' => 'receipts'])
            ->with('success', "Incoming {$receipt->incoming_number} (SJ {$receipt->no_sj_customer}) berhasil diinput tepat waktu ({$workdays} hari kerja). Silakan verifikasi & input Qty Aktual.");
    }

    /** 2. Verifikasi Nama Part & Input Qty Aktual -> Teruskan ke Line Produksi (Check Card OK) atau Subcon Buffing */
    public function verifyActual(Request $request, IncomingReceipt $receipt): RedirectResponse
    {
        $validated = $request->validate([
            'qty_aktual' => ['required', 'numeric', 'min:0'],
            'verified_part_match' => ['required', 'accepted'],
            'verifikasi_catatan' => ['nullable', 'string', 'max:255'],
        ]);

        $qtyAktual = (float) $validated['qty_aktual'];
        $user = $request->user();

        DB::transaction(function () use ($receipt, $qtyAktual, $validated, $user) {
            if ($receipt->perlu_buffing) {
                $receipt->update([
                    'qty_aktual' => $qtyAktual,
                    'verified_part_match' => true,
                    'verifikasi_catatan' => $validated['verifikasi_catatan'] ?? null,
                    'status' => 'ready_for_subcon_buffing',
                    'qty_in_buffing' => $qtyAktual,
                ]);
            } else {
                $receipt->update([
                    'qty_aktual' => $qtyAktual,
                    'verified_part_match' => true,
                    'verifikasi_catatan' => $validated['verifikasi_catatan'] ?? null,
                    'status' => 'completed_ok',
                    'qty_ok_total' => $qtyAktual,
                ]);

                // Langsung terbitkan Check Card OK untuk proses Loading di Line standar
                $this->createCheckCard($receipt, 'OK', $qtyAktual, 0, $user?->name ?? 'Tim Incoming', 'Lolos verifikasi incoming langsung ke Line '.$receipt->standar_line);
            }
        });

        $msg = $receipt->perlu_buffing
            ? "Qty Aktual ({$qtyAktual} {$receipt->satuan}) terverifikasi. Part diteruskan ke proses Subcont Buffing Eksternal."
            : "Qty Aktual ({$qtyAktual} {$receipt->satuan}) terverifikasi. Check Card OK diterbitkan untuk Loading Line {$receipt->standar_line}.";

        return redirect()->route('incoming.index', ['tab' => $receipt->perlu_buffing ? 'buffing' : 'cards'])
            ->with('success', $msg);
    }

    /** 3. Kirim ke Subcont Buffing Eksternal */
    public function sendToBuffing(Request $request, IncomingReceipt $receipt): RedirectResponse
    {
        $validated = $request->validate([
            'subcon_name' => ['required', 'string', 'max:150'],
            'no_sj_subcon_out' => ['required', 'string', 'max:100'],
            'tgl_kirim_subcon' => ['required', 'date'],
        ]);

        $nextCycle = $receipt->buffing_cycle + 1;
        $qty = (float) ($receipt->qty_in_buffing ?: $receipt->qty_aktual);

        DB::transaction(function () use ($receipt, $validated, $nextCycle, $qty, $request) {
            $receipt->update([
                'subcon_name' => $validated['subcon_name'],
                'no_sj_subcon_out' => $validated['no_sj_subcon_out'],
                'tgl_kirim_subcon' => $validated['tgl_kirim_subcon'],
                'buffing_cycle' => $nextCycle,
                'status' => 'at_subcon_buffing',
            ]);

            IncomingBuffingLog::create([
                'incoming_receipt_id' => $receipt->id,
                'cycle_no' => $nextCycle,
                'action' => 'send_subcon',
                'subcon_name' => $validated['subcon_name'],
                'no_sj_subcon' => $validated['no_sj_subcon_out'],
                'qty' => $qty,
                'pic_name' => $request->user()?->name ?? 'Tim Incoming',
                'notes' => "Kirim ke Subcont Buffing (Siklus #{$nextCycle})",
                'tanggal' => $validated['tgl_kirim_subcon'],
            ]);
        });

        return redirect()->route('incoming.index', ['tab' => 'buffing'])
            ->with('success', "{$receipt->nama_part} ({$qty} {$receipt->satuan}) dikirim ke Subcont Buffing {$validated['subcon_name']} (Siklus #{$nextCycle}).");
    }

    /** 4. Terima Pengembalian dari Subcont Buffing ke Incoming -> Menunggu Inspeksi Buffing */
    public function returnFromBuffing(Request $request, IncomingReceipt $receipt): RedirectResponse
    {
        $validated = $request->validate([
            'no_sj_subcon_in' => ['required', 'string', 'max:100'],
            'tgl_kembali_subcon' => ['required', 'date'],
        ]);

        $qty = (float) ($receipt->qty_in_buffing ?: $receipt->qty_aktual);

        DB::transaction(function () use ($receipt, $validated, $qty, $request) {
            $receipt->update([
                'no_sj_subcon_in' => $validated['no_sj_subcon_in'],
                'tgl_kembali_subcon' => $validated['tgl_kembali_subcon'],
                'status' => 'waiting_buffing_inspection',
            ]);

            IncomingBuffingLog::create([
                'incoming_receipt_id' => $receipt->id,
                'cycle_no' => max(1, (int) $receipt->buffing_cycle),
                'action' => 'return_subcon',
                'subcon_name' => $receipt->subcon_name,
                'no_sj_subcon' => $validated['no_sj_subcon_in'],
                'qty' => $qty,
                'pic_name' => $request->user()?->name ?? 'Tim Incoming',
                'notes' => 'Part selesai buffing diterima kembali di Incoming untuk inspeksi kualitas',
                'tanggal' => $validated['tgl_kembali_subcon'],
            ]);
        });

        return redirect()->route('incoming.index', ['tab' => 'buffing'])
            ->with('success', "Part dari Subcont ({$validated['no_sj_subcon_in']}) masuk ke antrian Inspeksi Kualitas Buffing.");
    }

    /** 5. Inspeksi Kualitas Buffing: OK (Check Card OK) | NG Buffing (Check Card NG -> Rework Subcon) | NG Material */
    public function inspectBuffing(Request $request, IncomingReceipt $receipt): RedirectResponse
    {
        $validated = $request->validate([
            'qty_ok' => ['required', 'numeric', 'min:0'],
            'qty_ng_rework' => ['required', 'numeric', 'min:0'],
            'qty_ng_material' => ['required', 'numeric', 'min:0'],
            'notes' => ['nullable', 'string', 'max:255'],
        ]);

        $qOk = (float) $validated['qty_ok'];
        $qRework = (float) $validated['qty_ng_rework'];
        $qNgMat = (float) $validated['qty_ng_material'];
        $expected = (float) $receipt->qty_in_buffing;

        if (abs(($qOk + $qRework + $qNgMat) - $expected) > 0.01) {
            return back()->with('error', "Total (OK + NG Rework + NG Material = ".($qOk + $qRework + $qNgMat).") harus sama dengan qty inspeksi ({$expected}).");
        }

        $inspector = $request->user()?->name ?? 'Inspeksi Buffing';
        $cycle = max(1, (int) $receipt->buffing_cycle);

        DB::transaction(function () use ($receipt, $qOk, $qRework, $qNgMat, $inspector, $cycle, $validated) {
            if ($qOk > 0) {
                $this->createCheckCard($receipt, 'OK', $qOk, $cycle, $inspector, $validated['notes'] ?? "OK Inspeksi Buffing Siklus #{$cycle} — siap Loading {$receipt->standar_line}");
                IncomingBuffingLog::create([
                    'incoming_receipt_id' => $receipt->id,
                    'cycle_no' => $cycle,
                    'action' => 'inspect_ok',
                    'subcon_name' => $receipt->subcon_name,
                    'qty' => $qOk,
                    'pic_name' => $inspector,
                    'notes' => 'Part OK dibuatkan Check Card OK untuk Loading',
                    'tanggal' => now()->toDateString(),
                ]);
            }

            if ($qRework > 0) {
                $this->createCheckCard($receipt, 'NG', $qRework, $cycle, $inspector, $validated['notes'] ?? "NG Buffing Siklus #{$cycle} — dikembalikan ke Subcont {$receipt->subcon_name}");
                IncomingBuffingLog::create([
                    'incoming_receipt_id' => $receipt->id,
                    'cycle_no' => $cycle,
                    'action' => 'inspect_ng_rework',
                    'subcon_name' => $receipt->subcon_name,
                    'qty' => $qRework,
                    'pic_name' => $inspector,
                    'notes' => "NG Buffing dikembalikan ke Subcont untuk proses ulang (Siklus #{$cycle})",
                    'tanggal' => now()->toDateString(),
                ]);
            }

            if ($qNgMat > 0) {
                $this->createCheckCard($receipt, 'NG_MATERIAL', $qNgMat, $cycle, $inspector, $validated['notes'] ?? 'NG Material — tidak dapat diproses buffing ulang');
                IncomingBuffingLog::create([
                    'incoming_receipt_id' => $receipt->id,
                    'cycle_no' => $cycle,
                    'action' => 'inspect_ng_material',
                    'subcon_name' => $receipt->subcon_name,
                    'qty' => $qNgMat,
                    'pic_name' => $inspector,
                    'notes' => 'Dinyatakan NG Material (tidak bisa diproses ulang)',
                    'tanggal' => now()->toDateString(),
                ]);
            }

            $newOkTotal = round((float) $receipt->qty_ok_total + $qOk, 2);
            $newNgMatTotal = round((float) $receipt->qty_ng_material_total + $qNgMat, 2);

            if ($qRework > 0) {
                // Masih ada NG yang harus dikirim ulang ke Subcont Buffing (loop berulang)
                $nextStatus = 'ready_for_subcon_buffing';
            } elseif ($newOkTotal > 0) {
                $nextStatus = 'completed_ok';
            } else {
                $nextStatus = 'ng_material';
            }

            $receipt->update([
                'qty_ok_total' => $newOkTotal,
                'qty_ng_material_total' => $newNgMatTotal,
                'qty_in_buffing' => $qRework,
                'status' => $nextStatus,
            ]);
        });

        $msg = "Hasil Inspeksi Buffing Siklus #{$cycle}: OK = {$qOk}, NG Rework Subcont = {$qRework}, NG Material = {$qNgMat}.";

        return redirect()->route('incoming.index', ['tab' => $qRework > 0 ? 'buffing' : 'cards'])
            ->with('success', $msg);
    }

    /** Tandai Check Card OK sudah dipakai Loading oleh Produksi */
    public function markCardLoaded(IncomingCheckCard $card): RedirectResponse
    {
        if ($card->card_type !== 'OK') {
            return back()->with('error', 'Hanya Check Card OK yang dapat digunakan untuk proses Loading produksi.');
        }

        $card->update(['status' => 'loaded']);

        return back()->with('success', "Check Card {$card->card_number} ditandai sudah masuk proses Loading Line {$card->line_code}.");
    }

    private function createCheckCard(IncomingReceipt $receipt, string $type, float $qty, int $cycle, string $inspector, string $notes): IncomingCheckCard
    {
        $prefix = match ($type) {
            'OK' => 'CC-OK-',
            'NG' => 'CC-NG-',
            default => 'CC-NGM-',
        };
        $seq = IncomingCheckCard::where('card_number', 'like', $prefix.'%')->count() + 1;

        return IncomingCheckCard::create([
            'card_number' => $prefix.now()->format('ym').'-'.str_pad((string) $seq, 3, '0', STR_PAD_LEFT),
            'incoming_receipt_id' => $receipt->id,
            'card_type' => $type,
            'line_code' => $receipt->standar_line,
            'nama_part' => $receipt->nama_part,
            'qty' => $qty,
            'satuan' => $receipt->satuan,
            'buffing_cycle' => $cycle,
            'status' => match ($type) {
                'OK' => 'ready_loading',
                'NG' => 'returned_to_subcon',
                default => 'scrapped',
            },
            'inspector_name' => $inspector,
            'notes' => $notes,
        ]);
    }

    /** Hitung jumlah hari kerja (Senin–Jumat) antara Tgl SJ Customer dan Tgl Input */
    private function countWorkdays(string $tglSj, string $tglInput): int
    {
        $start = Carbon::parse($tglSj)->startOfDay();
        $end = Carbon::parse($tglInput)->startOfDay();
        if ($end->lte($start)) {
            return 0;
        }

        $days = 0;
        $cursor = $start->copy();
        while ($cursor->lt($end)) {
            $cursor->addDay();
            if (! $cursor->isWeekend()) {
                $days++;
            }
        }

        return $days;
    }

    private function isErpMasterEnabled(): bool
    {
        return (bool) env('EPINDO_MASTER_ENABLED', true)
            && ! empty(config('database.connections.epindo_master.host'))
            && ! empty(config('database.connections.epindo_master.database'))
            && ! empty(config('database.connections.epindo_master.username'));
    }

    /** Sinkronisasi data Incoming Customer & Inspeksi Subcont Buffing dari epindo_master (bulan berjalan). */
    public function syncFromErp(): RedirectResponse
    {
        if (! $this->isErpMasterEnabled()) {
            return back()->with('error', 'Koneksi epindo_master belum aktif.');
        }

        $m = DB::connection('epindo_master');
        $minDate = (string) config('epindo.sync_start_date', '2026-01-01');
        $minYear = (int) date('Y', strtotime($minDate));
        $year = max($minYear, (int) now()->year);
        $month = (int) now()->month;

        $normalizeLine = function (?string $raw): string {
            $u = strtoupper(trim((string) $raw));
            if ($u === '' || str_contains($u, 'PZ5') || str_contains($u, 'PZ6')) {
                return 'PZ6';
            }
            if (str_contains($u, 'PZIR')) {
                return 'PZIR';
            }
            if (str_contains($u, 'PN1') || str_contains($u, 'NIKEL') || str_contains($u, 'NICKEL')) {
                return 'PN1';
            }
            if (str_contains($u, 'PBR') || str_contains($u, 'BARREL')) {
                return 'PBR';
            }
            if (str_contains($u, 'PHC')) {
                return 'PHC';
            }
            if (str_contains($u, 'PEN')) {
                return 'PEN';
            }

            return 'PZ6';
        };

        $incCreated = 0;
        $rows = $m->table('incoming as i')
            ->leftJoin('mstcustomer as c', 'c.cus_id', '=', 'i.cus_id')
            ->leftJoin('part_all as p', 'p.part_id', '=', 'i.part_id')
            ->whereNull('i.deleted_at')
            ->whereDate('i.tgl_input', '>=', $minDate)
            ->whereYear('i.tgl_input', $year)
            ->whereMonth('i.tgl_input', $month)
            ->orderByDesc('i.id')
            ->limit(150)
            ->get([
                'i.id', 'i.tgl_sj_customer', 'i.tgl_input', 'i.no_sj_customer', 'i.no_po_customer',
                'c.cus_code', 'p.partname', 'p.processline1', 'i.qty_sj', 'i.qty_aktual', 'i.tipe_qty', 'i.jenis_part', 'i.pic',
            ]);

        foreach ($rows as $r) {
            $num = 'INC-ERP-'.$r->id;
            if (IncomingReceipt::where('incoming_number', $num)->exists()) {
                continue;
            }
            $tglSj = $r->tgl_sj_customer ?: ($r->tgl_input ?: now()->toDateString());
            $tglIn = $r->tgl_input ?: now()->toDateString();
            $delay = $this->countWorkdays((string) $tglSj, (string) $tglIn);
            $line = $normalizeLine($r->processline1 ?? 'PZ6');
            $qtySj = (float) ($r->qty_sj ?? 0);
            $qtyAkt = $r->qty_aktual !== null ? (float) $r->qty_aktual : null;
            $hasAkt = $qtyAkt !== null && $qtyAkt > 0;

            $rc = IncomingReceipt::create([
                'incoming_number' => $num,
                'no_sj_customer' => substr(trim((string) ($r->no_sj_customer ?: '-')), 0, 100),
                'tgl_sj_customer' => $tglSj,
                'tgl_input' => $tglIn,
                'input_delay_workdays' => $delay,
                'is_late_input' => $delay > 1,
                'no_po_customer' => $r->no_po_customer ? substr(trim((string) $r->no_po_customer), 0, 100) : null,
                'customer' => substr(trim((string) ($r->cus_code ?: 'CUST')), 0, 150),
                'nama_part' => substr(trim((string) ($r->partname ?: 'Part')), 0, 255),
                'satuan' => substr(trim((string) ($r->tipe_qty ?: 'Pcs')), 0, 30),
                'qty_sj' => $qtySj,
                'qty_aktual' => $qtyAkt,
                'verified_part_match' => $hasAkt,
                'standar_line' => $line,
                'perlu_buffing' => false,
                'status' => $hasAkt ? 'completed_ok' : 'pending_verification',
                'qty_ok_total' => $hasAkt ? $qtyAkt : 0,
                'pic_incoming' => $r->pic ?: 'Tim Incoming ERP',
            ]);

            if ($hasAkt) {
                $this->createCheckCard($rc, 'OK', $qtyAkt, 0, $r->pic ?: 'Tim Incoming ERP', 'Sinkron dari epindo_master.incoming #'.$r->id);
            }
            $incCreated++;
        }

        $subCreated = 0;
        $subRows = $m->table('inspeksi_incoming_subcon as s')
            ->leftJoin('part_all as p', 'p.part_id', '=', 's.part_id')
            ->whereNull('s.deleted_at')
            ->whereDate('s.tgl_sj', '>=', $minDate)
            ->whereYear('s.tgl_sj', $year)
            ->whereMonth('s.tgl_sj', $month)
            ->orderByDesc('s.id')
            ->limit(50)
            ->get([
                's.id', 's.tgl_sj', 's.no_sj', 'p.partname', 'p.processline1',
                's.qty_sj', 's.jml_ok', 's.jml_ng', 's.tipe_qty', 's.jns_ng',
            ]);

        foreach ($subRows as $sr) {
            $num = 'INC-SUB-'.$sr->id;
            if (IncomingReceipt::where('incoming_number', $num)->exists()) {
                continue;
            }
            $tgl = $sr->tgl_sj ?: now()->toDateString();
            $line = $normalizeLine($sr->processline1 ?? 'PZ6');
            $qtyOk = (float) ($sr->jml_ok ?? 0);
            $qtyNg = (float) ($sr->jml_ng ?? 0);
            $qtySj = (float) ($sr->qty_sj ?? ($qtyOk + $qtyNg));

            $rc = IncomingReceipt::create([
                'incoming_number' => $num,
                'no_sj_customer' => substr(trim((string) ($sr->no_sj ?: '-')), 0, 100),
                'tgl_sj_customer' => $tgl,
                'tgl_input' => $tgl,
                'input_delay_workdays' => 0,
                'is_late_input' => false,
                'customer' => 'Subcont Buffing',
                'nama_part' => substr(trim((string) ($sr->partname ?: 'Part Buffing')), 0, 255),
                'satuan' => substr(trim((string) ($sr->tipe_qty ?: 'Pcs')), 0, 30),
                'qty_sj' => $qtySj,
                'qty_aktual' => $qtySj,
                'verified_part_match' => true,
                'standar_line' => $line,
                'perlu_buffing' => true,
                'subcon_name' => 'Subcont Buffing ERP',
                'no_sj_subcon_in' => $sr->no_sj,
                'tgl_kembali_subcon' => $tgl,
                'buffing_cycle' => 1,
                'qty_in_buffing' => $qtyNg,
                'qty_ok_total' => $qtyOk,
                'status' => $qtyNg > 0 ? 'ready_for_subcon_buffing' : 'completed_ok',
                'pic_incoming' => 'Inspeksi Buffing ERP',
            ]);

            if ($qtyOk > 0) {
                $this->createCheckCard($rc, 'OK', $qtyOk, 1, 'Inspeksi Buffing ERP', 'OK Inspeksi Subcon Buffing ERP');
            }
            if ($qtyNg > 0) {
                $this->createCheckCard($rc, 'NG', $qtyNg, 1, 'Inspeksi Buffing ERP', 'NG Buffing ('.($sr->jns_ng ?: 'Rework').') — retur Subcont');
            }
            $subCreated++;
        }

        AuditLogger::log('sync', null, "Sinkron Incoming ERP: {$incCreated} SJ customer, {$subCreated} inspeksi subcont buffing");

        return back()->with('success', "Sinkronisasi Incoming ERP selesai: {$incCreated} SJ Incoming & {$subCreated} Inspeksi Subcont Buffing ditambahkan.");
    }
}
