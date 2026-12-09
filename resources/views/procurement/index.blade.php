@extends('layouts.erp', [
    'title' => 'Pengadaan Barang Non-Chemical — EPINDO',
    'breadcrumbs' => [['label' => 'Operasional'], ['label' => 'Pengadaan Barang Non-Chemical']],
])

@section('content')
<div class="space-y-4">
    {{-- Header + Flow Stepper --}}
    <div class="bg-white rounded-xl border border-[#e3e6f0] p-4 shadow-2xs space-y-3">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <div>
                <h1 class="text-lg font-extrabold text-slate-800 flex items-center gap-2">
                    <i data-lucide="shopping-cart" class="w-5 h-5 text-[#4e73df]"></i>
                    <span>Manajemen Pengadaan Barang Non-Chemical</span>
                </h1>
                <p class="text-xs text-slate-500 mt-0.5">
                    Alur ERP: <b>1. Budget (sebelum bulan berjalan &amp; TTD 3 jenjang)</b> → <b>2. PP (Tgl Pakai)</b> → <b>3–4. Split/Merge PO</b> → <b>5. Gudang Terima</b> → <b>6. User Cek</b> → <b>7. Stok &amp; Pemakaian</b>.
                </p>
            </div>
            @if($erpMasterEnabled)
                <form method="POST" action="{{ route('procurement.sync-erp') }}">
                    @csrf
                    <input type="hidden" name="erp_year" value="{{ $erpYear }}">
                    <input type="hidden" name="erp_month" value="{{ $erpMonth }}">
                    <button type="submit" class="px-3 py-2 rounded-lg bg-slate-100 hover:bg-slate-200 text-slate-700 text-xs font-bold border border-[#d1d3e2] flex items-center gap-1.5">
                        <i data-lucide="refresh-cw" class="w-3.5 h-3.5 text-[#4e73df]"></i>
                        Sinkron Data ERP Existing ({{ $erpMonth }}/{{ $erpYear }})
                    </button>
                </form>
            @endif
        </div>

        {{-- Navigation Tabs --}}
        <div class="flex flex-wrap items-center gap-1.5 pt-1 border-t border-[#e3e6f0]">
            @foreach([
                'budget' => '1. Budget & TTD ('.$kpiBudgetTotal.')',
                'pp' => '2. Permintaan Pembelian / PP ('.$pps->count().')',
                'po' => '3-4. Purchase Order / PO ('.$pos->count().')',
                'receiving' => '5-6. Gudang & Cek User ('.$receipts->count().')',
                'stock' => '7. Stok & Pemakaian ('.$kpiStockCount.')',
                'erp-ref' => 'Referensi ERP & Supplier',
            ] as $tKey => $tLbl)
                <a href="{{ route('procurement.index', ['tab' => $tKey, 'departemen' => $deptFilter]) }}"
                    class="px-3 py-1.5 rounded-lg text-xs font-extrabold transition {{ $tab === $tKey ? 'bg-[#4e73df] text-white shadow-xs' : 'bg-slate-50 text-slate-600 border border-[#d1d3e2] hover:border-[#4e73df]' }}">
                    {{ $tLbl }}
                </a>
            @endforeach
        </div>
    </div>

    {{-- KPI Summary --}}
    <div class="grid grid-cols-2 lg:grid-cols-5 gap-3">
        <div class="bg-white rounded-xl border border-[#e3e6f0] border-l-4 border-l-[#4e73df] p-3 shadow-2xs">
            <div class="text-[10px] font-bold uppercase text-slate-500">Budget Menunggu TTD</div>
            <div class="text-2xl font-extrabold font-mono text-slate-800 mt-0.5">{{ $kpiBudgetPending }}</div>
            <div class="text-[10px] text-slate-500">Pembuat → Kadiv → Direksi</div>
        </div>
        <div class="bg-white rounded-xl border border-[#e3e6f0] border-l-4 border-l-[#36b9cc] p-3 shadow-2xs">
            <div class="text-[10px] font-bold uppercase text-slate-500">PP Siap Dibuatkan PO</div>
            <div class="text-2xl font-extrabold font-mono text-slate-800 mt-0.5">{{ $openPpItems->count() }}</div>
            <div class="text-[10px] text-slate-500">Item dari {{ $kpiPpOpen }} PP Open</div>
        </div>
        <div class="bg-white rounded-xl border border-[#e3e6f0] border-l-4 border-l-[#f6c23e] p-3 shadow-2xs">
            <div class="text-[10px] font-bold uppercase text-slate-500">PO Menunggu Kedatangan</div>
            <div class="text-2xl font-extrabold font-mono text-amber-600 mt-0.5">{{ $kpiPoOpen }}</div>
            <div class="text-[10px] text-slate-500">Diproses Gudang Penerimaan</div>
        </div>
        <div class="bg-white rounded-xl border border-[#e3e6f0] border-l-4 border-l-[#e74a3b] p-3 shadow-2xs">
            <div class="text-[10px] font-bold uppercase text-slate-500">Menunggu Cek User PP</div>
            <div class="text-2xl font-extrabold font-mono text-rose-600 mt-0.5">{{ $kpiWaitingUser }}</div>
            <div class="text-[10px] text-slate-500">Gudang → Serah Terima User</div>
        </div>
        <div class="bg-white rounded-xl border border-[#e3e6f0] border-l-4 border-l-[#1cc88a] p-3 shadow-2xs">
            <div class="text-[10px] font-bold uppercase text-slate-500">Item Stok Non-Chemical</div>
            <div class="text-2xl font-extrabold font-mono text-emerald-600 mt-0.5">{{ $kpiStockCount }}</div>
            <div class="text-[10px] text-slate-500">Siap Pakai &amp; Terpantau</div>
        </div>
    </div>

    {{-- Analisa & Saran --}}
    <div class="bg-amber-50/70 border border-amber-200 rounded-xl p-3 space-y-1">
        <div class="text-xs font-extrabold text-amber-900 flex items-center gap-1.5">
            <i data-lucide="sparkles" class="w-3.5 h-3.5 text-amber-600"></i>
            Analisa &amp; Saran Pengadaan Non-Chemical
        </div>
        <ul class="list-disc pl-5 text-xs text-amber-900/90 space-y-0.5">
            @foreach($analysis as $item)
                <li>{{ $item }}</li>
            @endforeach
        </ul>
    </div>

    {{-- TAB 1: BUDGET & TTD BERJENJANG --}}
    @if($tab === 'budget')
        <div class="grid grid-cols-1 lg:grid-cols-12 gap-4 items-start">
            {{-- Form Buat Budget --}}
            <div class="lg:col-span-5 bg-white rounded-xl border border-[#e3e6f0] p-4 shadow-2xs space-y-3">
                <div>
                    <h2 class="text-sm font-extrabold text-[#4e73df]">Buat Budget Departemen</h2>
                    <p class="text-[11px] text-slate-500">Aturan ERP: Budget wajib dibuat <b>sebelum bulan berjalan</b> (minimal {{ str_pad($defaultBudgetMonth, 2, '0', STR_PAD_LEFT) }}/{{ $defaultBudgetYear }}).</p>
                </div>
                <form method="POST" action="{{ route('procurement.budgets.store') }}" class="space-y-2.5 text-xs">
                    @csrf
                    <div class="grid grid-cols-3 gap-2">
                        <div class="col-span-1">
                            <label class="block font-bold text-slate-600 mb-1">Departemen *</label>
                            <select name="departemen" required class="w-full px-2 py-1.5 border border-[#d1d3e2] rounded-lg">
                                @foreach($departments as $dp)
                                    <option value="{{ $dp }}" @selected($deptFilter === $dp)>{{ $dp }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div>
                            <label class="block font-bold text-slate-600 mb-1">Bulan *</label>
                            <select name="periode_bulan" class="w-full px-2 py-1.5 border border-[#d1d3e2] rounded-lg">
                                @for($m = 1; $m <= 12; $m++)
                                    <option value="{{ $m }}" @selected($m === $defaultBudgetMonth)>Bulan {{ $m }}</option>
                                @endfor
                            </select>
                        </div>
                        <div>
                            <label class="block font-bold text-slate-600 mb-1">Tahun *</label>
                            <select name="periode_tahun" class="w-full px-2 py-1.5 border border-[#d1d3e2] rounded-lg">
                                @foreach([2026, 2027, 2028] as $yr)
                                    <option value="{{ $yr }}" @selected($yr === $defaultBudgetYear)>{{ $yr }}</option>
                                @endforeach
                            </select>
                        </div>
                    </div>

                    <div id="budget-items-wrap" class="space-y-2 border border-[#e3e6f0] rounded-lg p-2.5 bg-[#f8f9fc]">
                        <div class="flex items-center justify-between">
                            <span class="font-bold text-slate-700">Daftar Barang Budget</span>
                            <button type="button" onclick="addBudgetItemRow()" class="px-2 py-0.5 rounded bg-blue-100 text-[#4e73df] font-bold text-[10.5px]">+ Baris</button>
                        </div>
                        <div class="budget-item-row grid grid-cols-12 gap-1.5 items-center">
                            <input type="text" name="items[0][nama_barang]" required placeholder="Nama barang*" class="col-span-5 px-2 py-1 border border-[#d1d3e2] bg-white rounded">
                            <input type="text" name="items[0][spesifikasi]" placeholder="Spek/Merk" class="col-span-3 px-2 py-1 border border-[#d1d3e2] bg-white rounded">
                            <input type="number" step="0.01" min="0.01" name="items[0][qty_budget]" value="1" required placeholder="Qty" class="col-span-2 px-2 py-1 border border-[#d1d3e2] bg-white rounded font-mono">
                            <input type="text" name="items[0][satuan]" value="Pcs" required placeholder="Sat" class="col-span-2 px-2 py-1 border border-[#d1d3e2] bg-white rounded">
                            <input type="number" step="100" min="0" name="items[0][harga_estimasi]" value="0" placeholder="Harga Est (Rp)" class="col-span-12 px-2 py-1 border border-[#d1d3e2] bg-white rounded font-mono text-[11px]">
                        </div>
                    </div>
                    <input type="text" name="notes" placeholder="Catatan budget..." class="w-full px-2.5 py-1.5 border border-[#d1d3e2] rounded-lg">
                    <button type="submit" class="w-full py-2 btn-epindo-green rounded-lg font-extrabold">Ajukan &amp; TTD Pembuat Budget</button>
                </form>
            </div>

            {{-- Tabel Budget & TTD Berjenjang --}}
            <div class="lg:col-span-7 bg-white rounded-xl border border-[#e3e6f0] shadow-2xs overflow-hidden">
                <div class="px-4 py-3 border-b border-[#e3e6f0] flex flex-wrap items-center justify-between gap-2">
                    <h2 class="text-sm font-extrabold text-slate-800">Daftar Budget Departemen &amp; Approval Berjenjang</h2>
                    <form method="GET" action="{{ route('procurement.index') }}" class="flex gap-1.5">
                        <input type="hidden" name="tab" value="budget">
                        <select name="departemen" onchange="this.form.submit()" class="px-2 py-1 border border-[#d1d3e2] rounded text-xs">
                            <option value="">Semua Departemen</option>
                            @foreach($departments as $dp)
                                <option value="{{ $dp }}" @selected($deptFilter === $dp)>{{ $dp }}</option>
                            @endforeach
                        </select>
                    </form>
                </div>
                <div class="overflow-x-auto">
                    <table class="w-full text-left border-collapse text-xs">
                        <thead>
                            <tr class="bg-[#f8f9fc] text-slate-600 font-bold border-b border-[#e3e6f0]">
                                <th class="py-2 px-3">No. Budget / Dept</th>
                                <th class="py-2 px-3">Item Barang</th>
                                <th class="py-2 px-3 text-right">Total</th>
                                <th class="py-2 px-3">TTD Berjenjang</th>
                                <th class="py-2 px-3 text-center">Aksi</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse($budgets as $b)
                                <tr class="border-b border-[#e3e6f0] align-top">
                                    <td class="py-2 px-3">
                                        <div class="font-mono font-bold text-[#4e73df]">{{ $b->budget_number }}</div>
                                        <div class="font-bold text-slate-800">{{ $b->departemen }}</div>
                                        <div class="text-[10.5px] text-slate-500">Periode {{ str_pad($b->periode_bulan, 2, '0', STR_PAD_LEFT) }}/{{ $b->periode_tahun }}</div>
                                    </td>
                                    <td class="py-2 px-3">
                                        @foreach($b->items as $bi)
                                            <div class="text-[11px]">
                                                <b>{{ $bi->nama_barang }}</b> {{ $bi->spesifikasi ? '('.$bi->spesifikasi.')' : '' }}
                                                <span class="font-mono text-slate-500">— {{ $bi->qty_budget }} {{ $bi->satuan }} (Sisa PP: {{ $bi->remainingQty() }})</span>
                                            </div>
                                        @endforeach
                                    </td>
                                    <td class="py-2 px-3 text-right font-mono font-bold">Rp {{ number_format($b->total_budget, 0, ',', '.') }}</td>
                                    <td class="py-2 px-3 text-[10.5px] space-y-0.5">
                                        <div>1. Pembuat: {!! $b->maker_signed_at ? '<span class="text-emerald-700 font-bold">✓ '.$b->maker_name.'</span>' : '<span class="text-slate-400">Menunggu</span>' !!}</div>
                                        <div>2. Kadiv: {!! $b->divhead_signed_at ? '<span class="text-emerald-700 font-bold">✓ '.$b->divhead_name.'</span>' : '<span class="text-amber-600">Menunggu</span>' !!}</div>
                                        <div>3. Direksi: {!! $b->director_signed_at ? '<span class="text-emerald-700 font-bold">✓ '.$b->director_name.'</span>' : '<span class="text-slate-400">Menunggu</span>' !!}</div>
                                    </td>
                                    <td class="py-2 px-3 text-center">
                                        @if($b->status === 'signed_maker')
                                            <form method="POST" action="{{ route('procurement.budgets.sign', $b) }}">
                                                @csrf <input type="hidden" name="stage" value="divhead">
                                                <button type="submit" class="px-2.5 py-1 rounded bg-blue-600 hover:bg-blue-700 text-white font-bold text-[10.5px]">TTD Kadiv</button>
                                            </form>
                                        @elseif($b->status === 'signed_divhead')
                                            <form method="POST" action="{{ route('procurement.budgets.sign', $b) }}">
                                                @csrf <input type="hidden" name="stage" value="director">
                                                <button type="submit" class="px-2.5 py-1 rounded bg-emerald-600 hover:bg-emerald-700 text-white font-bold text-[10.5px]">TTD Direksi</button>
                                            </form>
                                        @elseif($b->status === 'approved')
                                            <span class="px-2 py-0.5 rounded-full bg-emerald-100 text-emerald-700 font-bold text-[10px]">Approved</span>
                                        @else
                                            <span class="px-2 py-0.5 rounded-full bg-rose-100 text-rose-700 font-bold text-[10px]">{{ ucfirst($b->status) }}</span>
                                        @endif
                                    </td>
                                </tr>
                            @empty
                                <tr><td colspan="5" class="py-8 text-center text-slate-400">Belum ada Budget. Buat Budget departemen di sebelah kiri.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

    {{-- TAB 2: PERMINTAAN PEMBELIAN (PP) --}}
    @elseif($tab === 'pp')
        <div class="grid grid-cols-1 lg:grid-cols-12 gap-4 items-start">
            <div class="lg:col-span-5 bg-white rounded-xl border border-[#e3e6f0] p-4 shadow-2xs space-y-3">
                <div>
                    <h2 class="text-sm font-extrabold text-[#4e73df]">Buat Permintaan Pembelian (PP)</h2>
                    <p class="text-[11px] text-slate-500">Hanya dari Budget berstatus <b>Approved</b>. Wajib mencantumkan <b>Tanggal Pemakaian</b>.</p>
                </div>
                @if($approvedBudgets->isEmpty())
                    <div class="p-3 rounded-lg bg-amber-50 border border-amber-200 text-xs text-amber-800">
                        Belum ada Budget yang berstatus <b>Approved</b> (TTD sampai Direksi). Selesaikan approval di Tab <b>1. Budget &amp; TTD</b> terlebih dahulu.
                    </div>
                @else
                    <form method="POST" action="{{ route('procurement.pps.store') }}" class="space-y-3 text-xs">
                        @csrf
                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-2">
                            <div>
                                <label class="block font-bold text-slate-600 mb-1">Pilih Budget Approved *</label>
                                <select id="pp-budget-select" name="procurement_budget_id" onchange="renderPpBudgetItems()" required class="w-full px-2 py-1.5 border border-[#d1d3e2] rounded-lg">
                                    @foreach($approvedBudgets as $ab)
                                        <option value="{{ $ab->id }}">{{ $ab->budget_number }} — {{ $ab->departemen }} ({{ $ab->periode_bulan }}/{{ $ab->periode_tahun }})</option>
                                    @endforeach
                                </select>
                            </div>
                            <div>
                                <label class="block font-bold text-slate-600 mb-1">Tanggal Pemakaian *</label>
                                <input type="date" name="tanggal_pemakaian" value="{{ now()->addDays(7)->toDateString() }}" required class="w-full px-2 py-1.5 border border-[#4e73df] rounded-lg font-bold">
                            </div>
                        </div>
                        <div id="pp-items-container" class="space-y-1.5 border border-[#e3e6f0] rounded-lg p-2.5 bg-[#f8f9fc]"></div>
                        <input type="text" name="notes" placeholder="Catatan ke Purchasing..." class="w-full px-2.5 py-1.5 border border-[#d1d3e2] rounded-lg">
                        <button type="submit" class="w-full py-2 btn-epindo-green rounded-lg font-extrabold">Kirim PP ke Purchasing</button>
                    </form>
                @endif
            </div>

            <div class="lg:col-span-7 bg-white rounded-xl border border-[#e3e6f0] shadow-2xs overflow-hidden">
                <div class="px-4 py-3 border-b border-[#e3e6f0]">
                    <h2 class="text-sm font-extrabold text-slate-800">Daftar Permintaan Pembelian (PP)</h2>
                </div>
                <div class="overflow-x-auto">
                    <table class="w-full text-left border-collapse text-xs">
                        <thead>
                            <tr class="bg-[#f8f9fc] text-slate-600 font-bold border-b border-[#e3e6f0]">
                                <th class="py-2 px-3">No. PP / Dept</th>
                                <th class="py-2 px-3">Tgl Pemakaian</th>
                                <th class="py-2 px-3">Item &amp; Progres PO</th>
                                <th class="py-2 px-3 text-center">Status</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse($pps as $pp)
                                <tr class="border-b border-[#e3e6f0] align-top">
                                    <td class="py-2 px-3">
                                        <div class="font-mono font-bold text-[#4e73df]">{{ $pp->pp_number }}</div>
                                        <div class="font-bold text-slate-800">{{ $pp->departemen }}</div>
                                        <div class="text-[10px] text-slate-400">Budget: {{ $pp->budget?->budget_number }}</div>
                                    </td>
                                    <td class="py-2 px-3 font-mono font-bold text-rose-600">{{ $pp->tanggal_pemakaian?->format('d/m/Y') }}</td>
                                    <td class="py-2 px-3 space-y-0.5">
                                        @foreach($pp->items as $pi)
                                            <div>
                                                <b>{{ $pi->nama_barang }}</b> — Qty PP: <span class="font-mono">{{ $pi->qty_pp }}</span>,
                                                Sudah PO: <span class="font-mono font-bold text-emerald-700">{{ $pi->qty_po }}</span>
                                                {{ $pi->satuan }}
                                            </div>
                                        @endforeach
                                    </td>
                                    <td class="py-2 px-3 text-center">
                                        <span class="px-2 py-0.5 rounded-full text-[10px] font-bold {{ $pp->status === 'full_po' ? 'bg-emerald-100 text-emerald-700' : 'bg-amber-100 text-amber-800' }}">
                                            {{ strtoupper(str_replace('_', ' ', $pp->status)) }}
                                        </span>
                                    </td>
                                </tr>
                            @empty
                                <tr><td colspan="4" class="py-8 text-center text-slate-400">Belum ada PP.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

    {{-- TAB 3: PURCHASE ORDER (SPLIT / MERGE OLEH PURCHASING) --}}
    @elseif($tab === 'po')
        <div class="grid grid-cols-1 lg:grid-cols-12 gap-4 items-start">
            <div class="lg:col-span-6 bg-white rounded-xl border border-[#e3e6f0] p-4 shadow-2xs space-y-3">
                <div>
                    <h2 class="text-sm font-extrabold text-[#4e73df]">Terbitkan Purchase Order (Purchasing)</h2>
                    <p class="text-[11px] text-slate-500">Centang beberapa item dari berbagai PP untuk <b>digabung ke 1 PO</b>, atau ubah Qty PO lebih kecil dari sisa PP untuk <b>dibagi ke banyak supplier</b>.</p>
                </div>
                @if($openPpItems->isEmpty())
                    <div class="p-3 rounded-lg bg-slate-50 border border-slate-200 text-xs text-slate-500">
                        Tidak ada item PP yang menunggu dibuatkan PO.
                    </div>
                @else
                    <form method="POST" action="{{ route('procurement.pos.store') }}" class="space-y-3 text-xs">
                        @csrf
                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-2">
                            <div>
                                <label class="block font-bold text-slate-600 mb-1">Supplier *</label>
                                <select name="supplier_id" class="w-full px-2 py-1.5 border border-[#d1d3e2] rounded-lg">
                                    <option value="">-- Pilih Master Supplier --</option>
                                    @foreach($suppliers as $sup)
                                        <option value="{{ $sup->id }}">{{ $sup->name }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div>
                                <label class="block font-bold text-slate-600 mb-1">Atau Ketik Supplier</label>
                                <input type="text" name="supplier_name" placeholder="Nama supplier..." class="w-full px-2 py-1.5 border border-[#d1d3e2] rounded-lg">
                            </div>
                        </div>
                        <div class="grid grid-cols-2 gap-2">
                            <div>
                                <label class="block font-bold text-slate-600 mb-1">Tanggal PO *</label>
                                <input type="date" name="tanggal_po" value="{{ now()->toDateString() }}" required class="w-full px-2 py-1.5 border border-[#d1d3e2] rounded-lg">
                            </div>
                            <div>
                                <label class="block font-bold text-slate-600 mb-1">Tanggal Kedatangan (ETA) *</label>
                                <input type="date" name="tanggal_kedatangan" value="{{ now()->addDays(5)->toDateString() }}" required class="w-full px-2 py-1.5 border border-[#4e73df] rounded-lg font-bold">
                            </div>
                        </div>
                        <div class="border border-[#e3e6f0] rounded-lg overflow-hidden">
                            <table class="w-full text-left border-collapse text-[11px]">
                                <thead>
                                    <tr class="bg-[#f8f9fc] text-slate-600 font-bold border-b border-[#e3e6f0]">
                                        <th class="p-1.5 text-center">Pilih</th>
                                        <th class="p-1.5">PP / Barang</th>
                                        <th class="p-1.5">Spesifikasi</th>
                                        <th class="p-1.5 w-20">Qty PO</th>
                                        <th class="p-1.5 w-24">Harga (Rp)</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @foreach($openPpItems as $idx => $pi)
                                        <tr class="border-b border-[#e3e6f0]">
                                            <td class="p-1.5 text-center">
                                                <input type="checkbox" name="items[{{ $idx }}][selected]" value="1" checked>
                                                <input type="hidden" name="items[{{ $idx }}][pp_item_id]" value="{{ $pi->id }}">
                                            </td>
                                            <td class="p-1.5">
                                                <div class="font-bold text-slate-800">{{ $pi->nama_barang }}</div>
                                                <div class="text-[10px] text-slate-500">{{ $pi->pp?->pp_number }} ({{ $pi->pp?->departemen }}) · Sisa: {{ $pi->remainingToPo() }} {{ $pi->satuan }}</div>
                                            </td>
                                            <td class="p-1.5">
                                                <input type="text" name="items[{{ $idx }}][spesifikasi]" value="{{ $pi->spesifikasi }}" class="w-full px-1.5 py-1 border border-[#d1d3e2] rounded">
                                            </td>
                                            <td class="p-1.5">
                                                <input type="number" step="0.01" min="0.01" max="{{ $pi->remainingToPo() }}" name="items[{{ $idx }}][qty_po]" value="{{ $pi->remainingToPo() }}" class="w-full px-1.5 py-1 border border-[#d1d3e2] rounded font-mono">
                                            </td>
                                            <td class="p-1.5">
                                                <input type="number" step="100" min="0" name="items[{{ $idx }}][harga_satuan]" value="{{ $pi->harga_estimasi }}" class="w-full px-1.5 py-1 border border-[#d1d3e2] rounded font-mono">
                                            </td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                        <button type="submit" class="w-full py-2 btn-epindo-green rounded-lg font-extrabold">Terbitkan PO ke Supplier</button>
                    </form>
                @endif
            </div>

            <div class="lg:col-span-6 bg-white rounded-xl border border-[#e3e6f0] shadow-2xs overflow-hidden">
                <div class="px-4 py-3 border-b border-[#e3e6f0]">
                    <h2 class="text-sm font-extrabold text-slate-800">Daftar Purchase Order (PO)</h2>
                </div>
                <div class="overflow-x-auto">
                    <table class="w-full text-left border-collapse text-xs">
                        <thead>
                            <tr class="bg-[#f8f9fc] text-slate-600 font-bold border-b border-[#e3e6f0]">
                                <th class="py-2 px-3">No. PO / Supplier</th>
                                <th class="py-2 px-3">ETA</th>
                                <th class="py-2 px-3">Detail Item</th>
                                <th class="py-2 px-3 text-right">Total</th>
                                <th class="py-2 px-3 text-center">Status</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse($pos as $po)
                                <tr class="border-b border-[#e3e6f0] align-top">
                                    <td class="py-2 px-3">
                                        <div class="font-mono font-bold text-[#4e73df]">{{ $po->po_number }}</div>
                                        <div class="font-bold text-slate-800">{{ $po->supplier_name }}</div>
                                    </td>
                                    <td class="py-2 px-3 font-mono">{{ $po->tanggal_kedatangan?->format('d/m/Y') }}</td>
                                    <td class="py-2 px-3 text-[11px] space-y-0.5">
                                        @foreach($po->items as $poi)
                                            <div>
                                                <b>{{ $poi->nama_barang }}</b> {{ $poi->spesifikasi ? '('.$poi->spesifikasi.')' : '' }}:
                                                <span class="font-mono">{{ $poi->qty_po }} {{ $poi->satuan }}</span>
                                                <span class="text-slate-400">({{ $poi->ppItem?->pp?->pp_number }})</span>
                                            </div>
                                        @endforeach
                                    </td>
                                    <td class="py-2 px-3 text-right font-mono font-bold">Rp {{ number_format($po->total_po, 0, ',', '.') }}</td>
                                    <td class="py-2 px-3 text-center">
                                        <span class="px-2 py-0.5 rounded-full text-[10px] font-bold {{ $po->status === 'completed' ? 'bg-emerald-100 text-emerald-700' : 'bg-blue-100 text-blue-800' }}">
                                            {{ strtoupper(str_replace('_', ' ', $po->status)) }}
                                        </span>
                                    </td>
                                </tr>
                            @empty
                                <tr><td colspan="5" class="py-8 text-center text-slate-400">Belum ada PO diterbitkan.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

    {{-- TAB 4: PENERIMAAN GUDANG & PEMERIKSAAN USER --}}
    @elseif($tab === 'receiving')
        <div class="grid grid-cols-1 lg:grid-cols-12 gap-4 items-start">
            {{-- Input Kedatangan Gudang --}}
            <div class="lg:col-span-5 bg-white rounded-xl border border-[#e3e6f0] p-4 shadow-2xs space-y-3">
                <div>
                    <h2 class="text-sm font-extrabold text-[#4e73df]">5. Input Kedatangan Barang (Gudang)</h2>
                    <p class="text-[11px] text-slate-500">Gudang Penerimaan menginput barang datang dari PO, lalu diserahkan ke User pembuat PP untuk dicek.</p>
                </div>
                @if($openPosForWarehouse->isEmpty())
                    <div class="p-3 rounded-lg bg-slate-50 border border-slate-200 text-xs text-slate-500">Tidak ada PO yang menunggu kedatangan.</div>
                @else
                    @foreach($openPosForWarehouse as $opo)
                        <form method="POST" action="{{ route('procurement.receipts.store', $opo) }}" class="border border-[#e3e6f0] rounded-lg p-3 bg-[#f8f9fc] space-y-2 text-xs">
                            @csrf
                            <div class="flex items-center justify-between">
                                <span class="font-mono font-bold text-[#4e73df]">{{ $opo->po_number }} — {{ $opo->supplier_name }}</span>
                                <span class="text-[10.5px] text-slate-500">ETA: {{ $opo->tanggal_kedatangan?->format('d/m/Y') }}</span>
                            </div>
                            <div class="grid grid-cols-2 gap-2">
                                <input type="text" name="no_sj_supplier" placeholder="No. SJ Supplier" class="px-2 py-1 border border-[#d1d3e2] bg-white rounded font-mono">
                                <input type="date" name="tanggal_terima_gudang" value="{{ now()->toDateString() }}" required class="px-2 py-1 border border-[#d1d3e2] bg-white rounded">
                            </div>
                            @foreach($opo->items as $idx => $poi)
                                @if($poi->remainingToReceive() > 0)
                                    <div class="flex items-center justify-between gap-2 bg-white p-1.5 rounded border border-[#e3e6f0]">
                                        <div>
                                            <div class="font-bold">{{ $poi->nama_barang }}</div>
                                            <div class="text-[10px] text-slate-400">Sisa PO: {{ $poi->remainingToReceive() }} {{ $poi->satuan }}</div>
                                        </div>
                                        <input type="hidden" name="items[{{ $idx }}][po_item_id]" value="{{ $poi->id }}">
                                        <input type="number" step="0.01" min="0" max="{{ $poi->remainingToReceive() }}" name="items[{{ $idx }}][qty_diterima]" value="{{ $poi->remainingToReceive() }}" class="w-20 px-2 py-1 border border-[#d1d3e2] rounded font-mono text-right">
                                    </div>
                                @endif
                            @endforeach
                            <button type="submit" class="w-full py-1.5 btn-epindo-green rounded font-extrabold">Catat Terima Gudang → Serahkan ke User</button>
                        </form>
                    @endforeach
                @endif
            </div>

            {{-- Pemeriksaan User Pembuat PP --}}
            <div class="lg:col-span-7 bg-white rounded-xl border border-[#e3e6f0] shadow-2xs overflow-hidden">
                <div class="px-4 py-3 border-b border-[#e3e6f0]">
                    <h2 class="text-sm font-extrabold text-slate-800">6. Pemeriksaan &amp; Penerimaan oleh User Pembuat PP</h2>
                </div>
                <div class="overflow-x-auto">
                    <table class="w-full text-left border-collapse text-xs">
                        <thead>
                            <tr class="bg-[#f8f9fc] text-slate-600 font-bold border-b border-[#e3e6f0]">
                                <th class="py-2 px-3">No. GRN / PO</th>
                                <th class="py-2 px-3">Barang Diterima</th>
                                <th class="py-2 px-3 text-center">Status Cek User</th>
                                <th class="py-2 px-3 text-center">Aksi User PP</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse($receipts as $rc)
                                <tr class="border-b border-[#e3e6f0] align-top">
                                    <td class="py-2 px-3">
                                        <div class="font-mono font-bold text-[#4e73df]">{{ $rc->receipt_number }}</div>
                                        <div class="text-[11px] font-semibold">PO: {{ $rc->po?->po_number }}</div>
                                        <div class="text-[10px] text-slate-400">Gudang: {{ $rc->tanggal_terima_gudang?->format('d/m/Y') }} ({{ $rc->warehouse_pic }})</div>
                                    </td>
                                    <td class="py-2 px-3 space-y-0.5">
                                        @foreach($rc->items as $ri)
                                            <div><b>{{ $ri->nama_barang }}</b> — {{ $ri->qty_diterima }} {{ $ri->satuan }}</div>
                                        @endforeach
                                    </td>
                                    <td class="py-2 px-3 text-center">
                                        @if($rc->status === 'accepted_by_user')
                                            <span class="px-2 py-0.5 rounded-full bg-emerald-100 text-emerald-700 font-bold text-[10px]">Sesuai &amp; Masuk Stok</span>
                                        @elseif($rc->status === 'rejected_by_user')
                                            <span class="px-2 py-0.5 rounded-full bg-rose-100 text-rose-700 font-bold text-[10px]">Ditolak User</span>
                                        @else
                                            <span class="px-2 py-0.5 rounded-full bg-amber-100 text-amber-800 font-bold text-[10px]">Menunggu Cek User</span>
                                        @endif
                                    </td>
                                    <td class="py-2 px-3 text-center">
                                        @if($rc->status === 'waiting_user_check')
                                            <div class="inline-flex gap-1">
                                                <form method="POST" action="{{ route('procurement.receipts.user-check', $rc) }}">
                                                    @csrf <input type="hidden" name="decision" value="accept">
                                                    <button type="submit" class="px-2.5 py-1 rounded bg-emerald-600 hover:bg-emerald-700 text-white font-bold text-[10.5px]">Sesuai &amp; Terima</button>
                                                </form>
                                                <form method="POST" action="{{ route('procurement.receipts.user-check', $rc) }}">
                                                    @csrf <input type="hidden" name="decision" value="reject">
                                                    <button type="submit" class="px-2 py-1 rounded bg-rose-50 hover:bg-rose-100 text-rose-600 font-bold text-[10.5px]">Tolak</button>
                                                </form>
                                            </div>
                                        @else
                                            <span class="text-[10.5px] text-slate-500">{{ $rc->user_checker_name }}</span>
                                        @endif
                                    </td>
                                </tr>
                            @empty
                                <tr><td colspan="4" class="py-8 text-center text-slate-400">Belum ada penerimaan barang.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

    {{-- TAB 5: STOK BARANG & PEMAKAIAN --}}
    @elseif($tab === 'stock')
        <div class="space-y-4">
            <div class="bg-white rounded-xl border border-[#e3e6f0] shadow-2xs overflow-hidden">
                <div class="px-4 py-3 border-b border-[#e3e6f0] flex items-center justify-between">
                    <h2 class="text-sm font-extrabold text-slate-800">7. Stok Barang Non-Chemical (Berkurang Setelah Digunakan)</h2>
                    <span class="text-[11px] text-slate-500">Barang otomatis masuk ke daftar ini setelah dinyatakan <b>Sesuai &amp; Terima</b> oleh User</span>
                </div>
                <div class="overflow-x-auto">
                    <table class="w-full text-left border-collapse text-xs">
                        <thead>
                            <tr class="bg-[#f8f9fc] text-slate-600 font-bold border-b border-[#e3e6f0]">
                                <th class="py-2 px-3">Kode</th>
                                <th class="py-2 px-3">Nama Barang &amp; Spesifikasi</th>
                                <th class="py-2 px-3">Departemen</th>
                                <th class="py-2 px-3 text-right">Stok Tersedia</th>
                                <th class="py-2 px-3">Input Pemakaian Barang</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse($stocks as $stk)
                                <tr class="border-b border-[#e3e6f0]">
                                    <td class="py-2 px-3 font-mono font-bold text-[#4e73df]">{{ $stk->kode_barang }}</td>
                                    <td class="py-2 px-3">
                                        <div class="font-bold text-slate-800">{{ $stk->nama_barang }}</div>
                                        <div class="text-[10.5px] text-slate-400">{{ $stk->spesifikasi ?: '-' }}</div>
                                    </td>
                                    <td class="py-2 px-3">{{ $stk->departemen }}</td>
                                    <td class="py-2 px-3 text-right font-mono font-extrabold {{ $stk->stok_aktual <= 0 ? 'text-rose-600' : 'text-emerald-700' }}">
                                        {{ $stk->stok_aktual }} {{ $stk->satuan }}
                                    </td>
                                    <td class="py-2 px-3">
                                        @if($stk->stok_aktual > 0)
                                            <form method="POST" action="{{ route('procurement.stocks.usage', $stk) }}" class="flex flex-wrap items-center gap-1.5">
                                                @csrf
                                                <input type="hidden" name="tanggal" value="{{ now()->toDateString() }}">
                                                <input type="number" step="0.01" min="0.01" max="{{ $stk->stok_aktual }}" name="qty" value="1" required class="w-16 px-2 py-1 border border-[#d1d3e2] rounded font-mono">
                                                <input type="text" name="keterangan" placeholder="Keperluan pemakaian..." class="flex-1 min-w-[140px] px-2 py-1 border border-[#d1d3e2] rounded">
                                                <button type="submit" class="px-2.5 py-1 rounded bg-amber-600 hover:bg-amber-700 text-white font-bold text-[10.5px]">- Pakai</button>
                                            </form>
                                        @else
                                            <span class="text-[10.5px] text-rose-500 font-semibold">Stok Habis</span>
                                        @endif
                                    </td>
                                </tr>
                            @empty
                                <tr><td colspan="5" class="py-8 text-center text-slate-400">Belum ada stok barang. Selesaikan penerimaan sampai tahap Cek User.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>

            <div class="bg-white rounded-xl border border-[#e3e6f0] shadow-2xs overflow-hidden">
                <div class="px-4 py-3 border-b border-[#e3e6f0]">
                    <h3 class="text-sm font-extrabold text-slate-800">Riwayat Mutasi Masuk &amp; Pemakaian Stok</h3>
                </div>
                <table class="w-full text-left border-collapse text-xs">
                    <thead>
                        <tr class="bg-[#f8f9fc] text-slate-600 font-bold border-b border-[#e3e6f0]">
                            <th class="py-2 px-3">Tanggal</th>
                            <th class="py-2 px-3">Barang</th>
                            <th class="py-2 px-3 text-center">Tipe</th>
                            <th class="py-2 px-3 text-right">Qty</th>
                            <th class="py-2 px-3 text-right">Sebelum → Sesudah</th>
                            <th class="py-2 px-3">Pemakai / Keterangan</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($stockMovements as $sm)
                            <tr class="border-b border-[#e3e6f0]">
                                <td class="py-1.5 px-3 font-mono">{{ $sm->tanggal?->format('Y-m-d') }}</td>
                                <td class="py-1.5 px-3 font-semibold">{{ $sm->stock?->nama_barang }}</td>
                                <td class="py-1.5 px-3 text-center">
                                    <span class="px-2 py-0.5 rounded text-[10px] font-bold {{ $sm->type === 'in' ? 'bg-emerald-100 text-emerald-700' : 'bg-amber-100 text-amber-800' }}">
                                        {{ $sm->type === 'in' ? 'MASUK' : 'PAKAI' }}
                                    </span>
                                </td>
                                <td class="py-1.5 px-3 text-right font-mono font-bold">{{ $sm->qty }} {{ $sm->stock?->satuan }}</td>
                                <td class="py-1.5 px-3 text-right font-mono">{{ $sm->stok_sebelum }} → <b>{{ $sm->stok_sesudah }}</b></td>
                                <td class="py-1.5 px-3 text-slate-600">{{ $sm->pemakai }} — {{ $sm->keterangan }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="6" class="py-6 text-center text-slate-400">Belum ada mutasi stok.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>

    {{-- TAB 6: REFERENSI ERP EXISTING & SUPPLIER --}}
    @else
        <div class="grid grid-cols-1 lg:grid-cols-12 gap-4 items-start">
            <div class="lg:col-span-8 bg-white rounded-xl border border-[#e3e6f0] shadow-2xs overflow-hidden">
                <div class="px-4 py-3 border-b border-[#e3e6f0] flex flex-wrap items-center justify-between gap-2">
                    <h2 class="text-sm font-extrabold text-slate-800">Referensi Budget ERP Existing (`epindo_master`) — {{ $erpMonth }}/{{ $erpYear }}</h2>
                    <form method="GET" action="{{ route('procurement.index') }}" class="flex gap-1.5 text-xs">
                        <input type="hidden" name="tab" value="erp-ref">
                        <select name="erp_month" class="px-2 py-1 border border-[#d1d3e2] rounded">
                            @for($m = 1; $m <= 12; $m++)<option value="{{ $m }}" @selected($erpMonth === $m)>Bln {{ $m }}</option>@endfor
                        </select>
                        <select name="erp_year" class="px-2 py-1 border border-[#d1d3e2] rounded">
                            @foreach([2025, 2026, 2027] as $yr)<option value="{{ $yr }}" @selected($erpYear === $yr)>{{ $yr }}</option>@endforeach
                        </select>
                        <button type="submit" class="px-2.5 py-1 bg-[#4e73df] text-white rounded font-bold">Lihat</button>
                    </form>
                </div>
                <div class="overflow-x-auto">
                    <table class="w-full text-left border-collapse text-xs">
                        <thead>
                            <tr class="bg-[#f8f9fc] text-slate-600 font-bold border-b border-[#e3e6f0]">
                                <th class="py-2 px-3">Tgl</th>
                                <th class="py-2 px-3">Dept</th>
                                <th class="py-2 px-3">Item</th>
                                <th class="py-2 px-3 text-right">Qty Acc</th>
                                <th class="py-2 px-3 text-right">Total Acc</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse($erpBudgets as $eb)
                                <tr class="border-b border-[#e3e6f0]">
                                    <td class="py-1.5 px-3 font-mono">{{ $eb->tgl_input }}</td>
                                    <td class="py-1.5 px-3 font-bold">{{ $eb->departemen }}</td>
                                    <td class="py-1.5 px-3">{{ $eb->item }} <span class="text-slate-400">{{ $eb->merk }}</span></td>
                                    <td class="py-1.5 px-3 text-right font-mono">{{ $eb->qty_acc }} {{ $eb->satuan }}</td>
                                    <td class="py-1.5 px-3 text-right font-mono font-bold">Rp {{ number_format((float) $eb->total_harga_acc, 0, ',', '.') }}</td>
                                </tr>
                            @empty
                                <tr><td colspan="5" class="py-6 text-center text-slate-400">Tidak ada data.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>

            <div class="lg:col-span-4 bg-white rounded-xl border border-[#e3e6f0] p-4 shadow-2xs space-y-3">
                <h3 class="text-sm font-extrabold text-slate-800">Master Supplier ({{ $suppliers->count() }})</h3>
                <form method="POST" action="{{ route('procurement.suppliers.store') }}" class="space-y-2 text-xs">
                    @csrf
                    <div class="grid grid-cols-3 gap-1.5">
                        <input type="text" name="code" required placeholder="Kode*" class="px-2 py-1 border border-[#d1d3e2] rounded font-mono">
                        <input type="text" name="name" required placeholder="Nama Supplier*" class="col-span-2 px-2 py-1 border border-[#d1d3e2] rounded">
                    </div>
                    <button type="submit" class="w-full py-1.5 btn-epindo-green rounded font-bold">+ Tambah Supplier</button>
                </form>
                <div class="max-h-72 overflow-y-auto divide-y divide-[#e3e6f0] text-xs">
                    @foreach($suppliers as $sup)
                        <div class="py-1.5">
                            <div class="font-bold text-slate-800">{{ $sup->name }}</div>
                            <div class="text-[10.5px] text-slate-400 font-mono">{{ $sup->code }} {{ $sup->phone ? '· '.$sup->phone : '' }}</div>
                        </div>
                    @endforeach
                </div>
            </div>
        </div>
    @endif
</div>

<script>
let budgetIdx = 1;
function addBudgetItemRow() {
    const wrap = document.getElementById('budget-items-wrap');
    const div = document.createElement('div');
    div.className = 'budget-item-row grid grid-cols-12 gap-1.5 items-center pt-1.5 border-t border-slate-200';
    div.innerHTML = `
        <input type="text" name="items[${budgetIdx}][nama_barang]" required placeholder="Nama barang*" class="col-span-5 px-2 py-1 border border-[#d1d3e2] bg-white rounded">
        <input type="text" name="items[${budgetIdx}][spesifikasi]" placeholder="Spek/Merk" class="col-span-3 px-2 py-1 border border-[#d1d3e2] bg-white rounded">
        <input type="number" step="0.01" min="0.01" name="items[${budgetIdx}][qty_budget]" value="1" required class="col-span-2 px-2 py-1 border border-[#d1d3e2] bg-white rounded font-mono">
        <input type="text" name="items[${budgetIdx}][satuan]" value="Pcs" required class="col-span-2 px-2 py-1 border border-[#d1d3e2] bg-white rounded">
        <input type="number" step="100" min="0" name="items[${budgetIdx}][harga_estimasi]" value="0" placeholder="Harga Est (Rp)" class="col-span-12 px-2 py-1 border border-[#d1d3e2] bg-white rounded font-mono text-[11px]">
    `;
    wrap.appendChild(div);
    budgetIdx++;
}

const approvedBudgetsData = @json($approvedBudgets->keyBy('id'));
function renderPpBudgetItems() {
    const sel = document.getElementById('pp-budget-select');
    const box = document.getElementById('pp-items-container');
    if (!sel || !box) return;
    const b = approvedBudgetsData[sel.value];
    if (!b || !b.items) { box.innerHTML = ''; return; }
    box.innerHTML = '<div class="font-bold text-slate-700 mb-1">Item dari Budget ' + b.budget_number + '</div>' +
        b.items.map((it, i) => {
            const rem = Math.max(0, Number(it.qty_budget) - Number(it.qty_used_pp || 0));
            return `<div class="grid grid-cols-12 gap-1.5 items-center bg-white p-1.5 rounded border border-[#e3e6f0]">
                <div class="col-span-7">
                    <div class="font-bold text-slate-800">${it.nama_barang}</div>
                    <div class="text-[10px] text-slate-400">${it.spesifikasi || '-'} · Sisa Budget: ${rem} ${it.satuan}</div>
                </div>
                <input type="hidden" name="items[${i}][budget_item_id]" value="${it.id}">
                <input type="number" step="0.01" min="0" max="${rem}" name="items[${i}][qty_pp]" value="${rem}" class="col-span-3 px-2 py-1 border border-[#d1d3e2] rounded font-mono text-right">
                <span class="col-span-2 text-center font-semibold text-slate-600">${it.satuan}</span>
            </div>`;
        }).join('');
}
document.addEventListener('DOMContentLoaded', renderPpBudgetItems);
</script>
@endsection
