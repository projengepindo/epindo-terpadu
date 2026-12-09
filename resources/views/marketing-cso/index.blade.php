@extends('layouts.erp', [
    'title' => 'Marketing & CSO — EPINDO',
    'breadcrumbs' => [['label' => 'Operasional'], ['label' => 'Marketing & CSO']],
])

@section('content')
<div class="space-y-4">
    {{-- Header + Filter --}}
    <div class="bg-white rounded-xl border border-[#e3e6f0] p-4 shadow-2xs space-y-3">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <div>
                <h1 class="text-lg font-extrabold text-slate-800 flex items-center gap-2">
                    <i data-lucide="briefcase" class="w-5 h-5 text-[#4e73df]"></i>
                    <span>Divisi Marketing &amp; CSO</span>
                </h1>
                <p class="text-xs text-slate-500 mt-0.5">
                    <b>1. Part Regular</b> (PO Customer, Forecast, Kontrol Kedatangan, Pengiriman &amp; Planning Produksi oleh CSO) • <b>2. New Part</b> (a. Terima Gambar → b. Hitung Harga → c. Penawaran → d. Trial Engineering → e. Approval Customer → f. Master Part Regular).
                </p>
            </div>
            <div class="flex flex-wrap items-center gap-2">
                @if($erpEnabled)
                    <form method="POST" action="{{ route('marketing-cso.sync-erp') }}">
                        @csrf
                        <button type="submit" class="px-3 py-2 rounded-lg bg-slate-100 hover:bg-slate-200 text-slate-700 text-xs font-bold border border-[#d1d3e2] flex items-center gap-1.5">
                            <i data-lucide="refresh-cw" class="w-3.5 h-3.5 text-[#4e73df]"></i>
                            Sinkron Data ERP
                        </button>
                    </form>
                @endif
                <a href="{{ route('cbd.index') }}" class="px-3 py-2 rounded-lg bg-slate-100 hover:bg-slate-200 text-slate-700 text-xs font-bold border border-[#d1d3e2] flex items-center gap-1.5">
                    <i data-lucide="calculator" class="w-3.5 h-3.5 text-[#4e73df]"></i>
                    Buka CBD Calculator
                </a>
            </div>
        </div>

        {{-- Filter Bar --}}
        <form method="GET" action="{{ route('marketing-cso.index') }}" class="grid grid-cols-1 sm:grid-cols-12 gap-2.5 items-end pt-2 border-t border-[#e3e6f0] text-xs">
            <input type="hidden" name="tab" value="{{ $tab }}">
            <div class="sm:col-span-2">
                <label class="block text-[10.5px] font-bold text-slate-500 mb-1">Bulan</label>
                <select name="month" class="w-full px-2.5 py-1.5 border border-[#d1d3e2] rounded-lg">
                    @for($m = 1; $m <= 12; $m++)
                        <option value="{{ $m }}" @selected($month === $m)>Bulan {{ $m }}</option>
                    @endfor
                </select>
            </div>
            <div class="sm:col-span-2">
                <label class="block text-[10.5px] font-bold text-slate-500 mb-1">Tahun</label>
                <select name="year" class="w-full px-2.5 py-1.5 border border-[#d1d3e2] rounded-lg">
                    @foreach([2026, 2027] as $yr)
                        <option value="{{ $yr }}" @selected($year === $yr)>{{ $yr }}</option>
                    @endforeach
                </select>
            </div>
            <div class="sm:col-span-2">
                <label class="block text-[10.5px] font-bold text-slate-500 mb-1">Line</label>
                <select name="line" class="w-full px-2.5 py-1.5 border border-[#d1d3e2] rounded-lg">
                    <option value="">Semua Line</option>
                    @foreach(['PZ6', 'PZIR', 'PN1', 'PBR', 'PHC', 'PEN'] as $ln)
                        <option value="{{ $ln }}" @selected($lineFilter === $ln)>{{ $ln }}</option>
                    @endforeach
                </select>
            </div>
            <div class="sm:col-span-4">
                <label class="block text-[10.5px] font-bold text-slate-500 mb-1">Cari Customer / Part / No. PO</label>
                <input type="text" name="q" value="{{ $search }}" placeholder="Kata kunci..." class="w-full px-2.5 py-1.5 border border-[#d1d3e2] rounded-lg">
            </div>
            <div class="sm:col-span-2 flex gap-1.5">
                <button type="submit" class="flex-1 px-3 py-1.5 bg-[#4e73df] hover:bg-[#3658c7] text-white rounded-lg font-bold">Tampilkan</button>
                <a href="{{ route('marketing-cso.index', ['tab' => $tab]) }}" class="px-2.5 py-1.5 bg-slate-100 hover:bg-slate-200 text-slate-700 rounded-lg font-semibold">Reset</a>
            </div>
        </form>

        {{-- Tabs --}}
        <div class="flex flex-wrap items-center gap-1.5 pt-1 border-t border-[#e3e6f0]">
            @foreach([
                'regular-po' => '1. Part Regular: PO & Forecast',
                'cso-control' => 'Kontrol CSO (Kedatangan, Kirim & Planning)',
                'new-part' => '2. New Part Workflow a→f ('.$newParts->count().')',
                'master-regular' => 'Master Part Regular ('.$promotedParts->count().' Baru + ERP)',
            ] as $tKey => $tLbl)
                <a href="{{ route('marketing-cso.index', ['tab' => $tKey, 'month' => $month, 'year' => $year, 'line' => $lineFilter, 'q' => $search]) }}"
                    class="px-3 py-1.5 rounded-lg text-xs font-extrabold transition {{ $tab === $tKey ? 'bg-[#4e73df] text-white shadow-xs' : 'bg-slate-50 text-slate-600 border border-[#d1d3e2] hover:border-[#4e73df]' }}">
                    {{ $tLbl }}
                </a>
            @endforeach
        </div>
    </div>

    {{-- KPI Cards --}}
    <div class="grid grid-cols-2 lg:grid-cols-5 gap-3">
        <div class="bg-white rounded-xl border border-[#e3e6f0] border-l-4 border-l-[#4e73df] p-3 shadow-2xs">
            <div class="text-[10px] font-bold uppercase text-slate-500">PO Customer ({{ $month }}/{{ $year }})</div>
            <div class="text-2xl font-extrabold font-mono text-slate-800 mt-0.5">{{ number_format($poCountMonth) }}</div>
            <div class="text-[10px] text-slate-500">Order Part Regular</div>
        </div>
        <div class="bg-white rounded-xl border border-[#e3e6f0] border-l-4 border-l-[#36b9cc] p-3 shadow-2xs">
            <div class="text-[10px] font-bold uppercase text-slate-500">Forecast Regular</div>
            <div class="text-2xl font-extrabold font-mono text-slate-800 mt-0.5">{{ number_format($forecastCountMonth) }}</div>
            <div class="text-[10px] text-slate-500">Dokumen Forecast</div>
        </div>
        <div class="bg-white rounded-xl border border-[#e3e6f0] border-l-4 border-l-[#1cc88a] p-3 shadow-2xs">
            <div class="text-[10px] font-bold uppercase text-slate-500">Kontrol CSO / Planning</div>
            <div class="text-xl font-extrabold font-mono text-emerald-700 mt-0.5">{{ $csoReportCount }} / {{ $planningCountMonth }}</div>
            <div class="text-[10px] text-slate-500">Laporan CSO / Planning</div>
        </div>
        <div class="bg-white rounded-xl border border-[#e3e6f0] border-l-4 border-l-[#f6c23e] p-3 shadow-2xs">
            <div class="text-[10px] font-bold uppercase text-slate-500">Surat Jalan Pengiriman</div>
            <div class="text-2xl font-extrabold font-mono text-amber-600 mt-0.5">{{ number_format($sjCountMonth) }}</div>
            <div class="text-[10px] text-slate-500">Delivery Bulan {{ $month }}</div>
        </div>
        <div class="bg-white rounded-xl border border-[#e3e6f0] border-l-4 border-l-[#e74a3b] p-3 shadow-2xs">
            <div class="text-[10px] font-bold uppercase text-slate-500">Pipeline New Part</div>
            <div class="text-2xl font-extrabold font-mono text-indigo-700 mt-0.5">{{ $newParts->count() }}</div>
            <div class="text-[10px] text-slate-500">{{ $promotedParts->count() }} Lolos ke Regular</div>
        </div>
    </div>

    {{-- Analisa & Saran --}}
    <div class="bg-amber-50/70 border border-amber-200 rounded-xl p-3 space-y-1">
        <div class="text-xs font-extrabold text-amber-900 flex items-center gap-1.5">
            <i data-lucide="sparkles" class="w-3.5 h-3.5 text-amber-600"></i>
            Analisa &amp; Saran Marketing &amp; CSO
        </div>
        <ul class="list-disc pl-5 text-xs text-amber-900/90 space-y-0.5">
            @foreach($analysis as $item)
                <li>{{ $item }}</li>
            @endforeach
        </ul>
    </div>

    {{-- TAB 1: PART REGULAR (PO CUSTOMER & FORECAST) --}}
    @if($tab === 'regular-po')
        <div class="grid grid-cols-1 xl:grid-cols-2 gap-4">
            <div class="bg-white rounded-xl border border-[#e3e6f0] shadow-2xs overflow-hidden">
                <div class="px-4 py-3 border-b border-[#e3e6f0]">
                    <h2 class="text-sm font-extrabold text-slate-800">PO Customer Part Regular (`epindo_master.po_customer`) — {{ $month }}/{{ $year }}</h2>
                </div>
                <div class="overflow-x-auto max-h-[500px]">
                    <table class="w-full text-left border-collapse text-xs">
                        <thead class="sticky top-0 bg-[#f8f9fc]">
                            <tr class="text-slate-600 font-bold border-b border-[#e3e6f0]">
                                <th class="py-2 px-3">No. PO / Customer</th>
                                <th class="py-2 px-3">Nama Part</th>
                                <th class="py-2 px-3 text-right">Qty PO / Sisa</th>
                                <th class="py-2 px-3 text-right">Harga</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse($poItems as $pi)
                                <tr class="border-b border-[#e3e6f0]">
                                    <td class="py-1.5 px-3">
                                        <div class="font-mono font-bold text-[#4e73df]">{{ $pi->no_po }}</div>
                                        <div class="font-bold text-slate-700">{{ $pi->cus_code }}</div>
                                    </td>
                                    <td class="py-1.5 px-3">
                                        <div class="font-semibold text-slate-800">{{ $pi->partname }}</div>
                                        <div class="text-[10px] text-slate-400">{{ $pi->processline1 ?: '-' }}</div>
                                    </td>
                                    <td class="py-1.5 px-3 text-right font-mono">
                                        <div>{{ number_format((float) $pi->qty_po, 0, ',', '.') }}</div>
                                        <div class="text-[10px] {{ (float) $pi->sisa_qty > 0 ? 'text-amber-700 font-bold' : 'text-emerald-700' }}">Sisa: {{ number_format((float) $pi->sisa_qty, 0, ',', '.') }}</div>
                                    </td>
                                    <td class="py-1.5 px-3 text-right font-mono font-bold">Rp {{ number_format((float) $pi->price_part, 0, ',', '.') }}</td>
                                </tr>
                            @empty
                                <tr><td colspan="4" class="py-8 text-center text-slate-400">Tidak ada PO Customer pada periode ini.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>

            <div class="bg-white rounded-xl border border-[#e3e6f0] shadow-2xs overflow-hidden">
                <div class="px-4 py-3 border-b border-[#e3e6f0]">
                    <h2 class="text-sm font-extrabold text-slate-800">Forecast Customer (`epindo_master.forecast`) — {{ $month }}/{{ $year }}</h2>
                </div>
                <div class="overflow-x-auto max-h-[500px]">
                    <table class="w-full text-left border-collapse text-xs">
                        <thead class="sticky top-0 bg-[#f8f9fc]">
                            <tr class="text-slate-600 font-bold border-b border-[#e3e6f0]">
                                <th class="py-2 px-3">Line / Customer</th>
                                <th class="py-2 px-3">Nama Part</th>
                                <th class="py-2 px-3 text-right">Qty Forecast</th>
                                <th class="py-2 px-3 text-right">Harga</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse($forecastItems as $fi)
                                <tr class="border-b border-[#e3e6f0]">
                                    <td class="py-1.5 px-3">
                                        <span class="px-1.5 py-0.5 rounded bg-blue-50 text-[#4e73df] font-mono font-bold text-[10px]">{{ $fi->line ?: '-' }}</span>
                                        <div class="font-bold text-slate-700 mt-0.5">{{ $fi->cus_code }}</div>
                                    </td>
                                    <td class="py-1.5 px-3">
                                        <div class="font-semibold text-slate-800">{{ $fi->partname }}</div>
                                        <div class="text-[10px] text-slate-400">{{ $fi->keterangan ?: '-' }}</div>
                                    </td>
                                    <td class="py-1.5 px-3 text-right font-mono font-bold">{{ number_format((float) $fi->qty, 0, ',', '.') }}</td>
                                    <td class="py-1.5 px-3 text-right font-mono">Rp {{ number_format((float) $fi->pricetotal, 0, ',', '.') }}</td>
                                </tr>
                            @empty
                                <tr><td colspan="4" class="py-8 text-center text-slate-400">Tidak ada Forecast pada periode ini.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

    {{-- TAB 2: KONTROL CSO (KEDATANGAN, PENGIRIMAN & PLANNING PRODUKSI) --}}
    @elseif($tab === 'cso-control')
        <div class="space-y-4">
            <div class="grid grid-cols-1 xl:grid-cols-2 gap-4">
                <div class="bg-white rounded-xl border border-[#e3e6f0] shadow-2xs overflow-hidden">
                    <div class="px-4 py-3 border-b border-[#e3e6f0]">
                        <h2 class="text-sm font-extrabold text-slate-800">Kontrol Kedatangan Material oleh CSO (`incoming_laporan_cso`)</h2>
                    </div>
                    <div class="overflow-x-auto max-h-80">
                        <table class="w-full text-left border-collapse text-xs">
                            <thead class="sticky top-0 bg-[#f8f9fc]">
                                <tr class="text-slate-600 font-bold border-b border-[#e3e6f0]">
                                    <th class="py-2 px-3">Tanggal / PIC</th>
                                    <th class="py-2 px-3">Line</th>
                                    <th class="py-2 px-3 text-right">Target Harian</th>
                                    <th class="py-2 px-3 text-right">Aktual</th>
                                    <th class="py-2 px-3 text-right">%</th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse($csoIncoming as $ci)
                                    <tr class="border-b border-[#e3e6f0]">
                                        <td class="py-1.5 px-3"><span class="font-mono">{{ $ci->tgl_laporan }}</span><div class="text-[10px] text-slate-400">{{ $ci->pic_cso }}</div></td>
                                        <td class="py-1.5 px-3 font-mono font-bold text-[#4e73df]">{{ $ci->line }}</td>
                                        <td class="py-1.5 px-3 text-right font-mono">{{ number_format((float) $ci->target_akumulasi_harian, 1, ',', '.') }}</td>
                                        <td class="py-1.5 px-3 text-right font-mono font-bold">{{ number_format((float) $ci->aktual_pencapaian_akumulasi_harian, 1, ',', '.') }}</td>
                                        <td class="py-1.5 px-3 text-right font-mono font-extrabold {{ (float) $ci->persentase_pencapaian >= 100 ? 'text-emerald-700' : 'text-amber-700' }}">{{ number_format((float) $ci->persentase_pencapaian, 1, ',', '.') }}%</td>
                                    </tr>
                                @empty
                                    <tr><td colspan="5" class="py-6 text-center text-slate-400">Tidak ada data laporan CSO.</td></tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </div>

                <div class="bg-white rounded-xl border border-[#e3e6f0] shadow-2xs overflow-hidden">
                    <div class="px-4 py-3 border-b border-[#e3e6f0]">
                        <h2 class="text-sm font-extrabold text-slate-800">Kontrol Pengiriman / Surat Jalan (`surat_jalan`)</h2>
                    </div>
                    <div class="overflow-x-auto max-h-80">
                        <table class="w-full text-left border-collapse text-xs">
                            <thead class="sticky top-0 bg-[#f8f9fc]">
                                <tr class="text-slate-600 font-bold border-b border-[#e3e6f0]">
                                    <th class="py-2 px-3">No. Surat Jalan</th>
                                    <th class="py-2 px-3">Tgl Terbit</th>
                                    <th class="py-2 px-3">No. PO / Material</th>
                                    <th class="py-2 px-3 text-center">Status</th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse($csoShipments as $sj)
                                    <tr class="border-b border-[#e3e6f0]">
                                        <td class="py-1.5 px-3 font-mono font-bold text-[#4e73df]">{{ $sj->no_surat_jalan }}</td>
                                        <td class="py-1.5 px-3 font-mono">{{ $sj->tgl_terbit }}</td>
                                        <td class="py-1.5 px-3">{{ $sj->no_po_epindo ?: '-' }} <span class="text-slate-400">{{ $sj->jns_material }}</span></td>
                                        <td class="py-1.5 px-3 text-center"><span class="px-2 py-0.5 rounded bg-slate-100 text-slate-700 text-[10px] font-bold">{{ $sj->status ?: 'Terbit' }}</span></td>
                                    </tr>
                                @empty
                                    <tr><td colspan="4" class="py-6 text-center text-slate-400">Tidak ada surat jalan.</td></tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

            <div class="bg-white rounded-xl border border-[#e3e6f0] shadow-2xs overflow-hidden">
                <div class="px-4 py-3 border-b border-[#e3e6f0]">
                    <h2 class="text-sm font-extrabold text-slate-800">Planning Produksi Dibuat oleh CSO (`epindo_master.planning_produksi`)</h2>
                </div>
                <div class="overflow-x-auto max-h-80">
                    <table class="w-full text-left border-collapse text-xs">
                        <thead class="sticky top-0 bg-[#f8f9fc]">
                            <tr class="text-slate-600 font-bold border-b border-[#e3e6f0]">
                                <th class="py-2 px-3">Tanggal Shift</th>
                                <th class="py-2 px-3">Jam Shift</th>
                                <th class="py-2 px-3">Line</th>
                                <th class="py-2 px-3">Leader</th>
                                <th class="py-2 px-3 text-center">Status</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse($csoPlannings as $cp)
                                <tr class="border-b border-[#e3e6f0]">
                                    <td class="py-1.5 px-3 font-mono font-bold">{{ $cp->tgl_shift }}</td>
                                    <td class="py-1.5 px-3 font-mono">{{ $cp->jam_shift }}</td>
                                    <td class="py-1.5 px-3 font-mono font-bold text-[#4e73df]">{{ $cp->line }}</td>
                                    <td class="py-1.5 px-3 font-semibold">{{ $cp->name_leader }}</td>
                                    <td class="py-1.5 px-3 text-center"><span class="px-2 py-0.5 rounded bg-blue-50 text-[#4e73df] text-[10px] font-bold">{{ $cp->status ?: 'Planned' }}</span></td>
                                </tr>
                            @empty
                                <tr><td colspan="5" class="py-6 text-center text-slate-400">Tidak ada planning produksi.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

    {{-- TAB 3: NEW PART WORKFLOW (6 TAHAP a -> f) --}}
    @elseif($tab === 'new-part')
        <div class="grid grid-cols-1 lg:grid-cols-12 gap-4 items-start">
            {{-- Form 2a: Terima Gambar / Part --}}
            <div class="lg:col-span-4 bg-white rounded-xl border border-[#e3e6f0] p-4 shadow-2xs space-y-3">
                <div>
                    <h2 class="text-sm font-extrabold text-[#4e73df]">a. Terima Gambar / Sample New Part</h2>
                    <p class="text-[11px] text-slate-500">Staff Marketing menginput part baru yang diterima dari customer.</p>
                </div>
                <form method="POST" action="{{ route('marketing-cso.new-parts.store') }}" class="space-y-2.5 text-xs">
                    @csrf
                    <div class="grid grid-cols-3 gap-2">
                        <div>
                            <label class="block font-bold text-slate-600 mb-1">Kode Cust</label>
                            <input type="text" name="customer_code" placeholder="YSI / KMR" class="w-full px-2 py-1.5 border border-[#d1d3e2] rounded-lg font-mono">
                        </div>
                        <div class="col-span-2">
                            <label class="block font-bold text-slate-600 mb-1">Nama Customer *</label>
                            <input type="text" name="customer_name" required placeholder="PT ..." class="w-full px-2 py-1.5 border border-[#d1d3e2] rounded-lg">
                        </div>
                    </div>
                    <div class="grid grid-cols-2 gap-2">
                        <div>
                            <label class="block font-bold text-slate-600 mb-1">Nama Part *</label>
                            <input type="text" name="part_name" required class="w-full px-2 py-1.5 border border-[#d1d3e2] rounded-lg">
                        </div>
                        <div>
                            <label class="block font-bold text-slate-600 mb-1">Part No / Drawing Ref</label>
                            <input type="text" name="part_no" placeholder="DRW-..." class="w-full px-2 py-1.5 border border-[#d1d3e2] rounded-lg font-mono">
                        </div>
                    </div>
                    <div class="grid grid-cols-3 gap-2">
                        <div>
                            <label class="block font-bold text-slate-600 mb-1">Warna</label>
                            <input type="text" name="warna" value="Black" class="w-full px-2 py-1.5 border border-[#d1d3e2] rounded-lg">
                        </div>
                        <div>
                            <label class="block font-bold text-slate-600 mb-1">Mikron *</label>
                            <input type="number" step="0.1" min="0.1" name="mikron" value="8" required class="w-full px-2 py-1.5 border border-[#d1d3e2] rounded-lg font-mono">
                        </div>
                        <div>
                            <label class="block font-bold text-slate-600 mb-1">Luas (dm²) *</label>
                            <input type="number" step="0.01" min="0" name="luas_dm2" value="1.5" required class="w-full px-2 py-1.5 border border-[#d1d3e2] rounded-lg font-mono">
                        </div>
                    </div>
                    <div class="grid grid-cols-2 gap-2">
                        <div>
                            <label class="block font-bold text-slate-600 mb-1">Standar Line *</label>
                            <select name="standar_line" class="w-full px-2 py-1.5 border border-[#d1d3e2] rounded-lg font-bold">
                                @foreach(['PZ6', 'PZIR', 'PN1', 'PBR', 'PHC', 'PEN'] as $ln)
                                    <option value="{{ $ln }}">{{ $ln }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div>
                            <label class="block font-bold text-slate-600 mb-1">Tgl Terima Gambar *</label>
                            <input type="date" name="tgl_terima_gambar" value="{{ now()->toDateString() }}" required class="w-full px-2 py-1.5 border border-[#d1d3e2] rounded-lg">
                        </div>
                    </div>
                    <input type="text" name="spesifikasi" placeholder="Spesifikasi teknis (material, SST, dll)" class="w-full px-2 py-1.5 border border-[#d1d3e2] rounded-lg">
                    <button type="submit" class="w-full py-2 btn-epindo-green rounded-lg font-extrabold">Simpan Penerimaan Gambar (a)</button>
                </form>
            </div>

            {{-- Pipeline New Part (Tahap b s/d f) --}}
            <div class="lg:col-span-8 bg-white rounded-xl border border-[#e3e6f0] shadow-2xs overflow-hidden">
                <div class="px-4 py-3 border-b border-[#e3e6f0]">
                    <h2 class="text-sm font-extrabold text-slate-800">Pipeline New Part (b. Hitung Harga → c. Penawaran → d. Trial Engineering → e. Approval Customer → f. Master Regular)</h2>
                </div>
                <div class="divide-y divide-[#e3e6f0]">
                    @forelse($newParts as $np)
                        <div class="p-4 space-y-2.5 text-xs">
                            <div class="flex flex-wrap items-center justify-between gap-2">
                                <div>
                                    <span class="font-mono font-bold text-[#4e73df]">{{ $np->code }}</span> ·
                                    <span class="font-extrabold text-slate-900">{{ $np->part_name }}</span>
                                    <span class="text-slate-500">({{ $np->customer_name }} · Line {{ $np->standar_line }} · {{ $np->warna }} {{ $np->mikron }}μm · {{ $np->luas_dm2 }} dm²)</span>
                                </div>
                                <span class="px-2 py-0.5 rounded-full text-[10px] font-extrabold {{ $np->stage === 'promoted_regular' ? 'bg-emerald-100 text-emerald-700' : 'bg-blue-100 text-blue-800' }}">
                                    {{ strtoupper(str_replace('_', ' ', $np->stage)) }}
                                </span>
                            </div>

                            <div class="grid grid-cols-1 md:grid-cols-2 gap-2.5 bg-[#f8f9fc] p-2.5 rounded-lg border border-[#e3e6f0]">
                                {{-- b. Hitung Harga --}}
                                <form method="POST" action="{{ route('marketing-cso.new-parts.price', $np) }}" class="flex items-center gap-1.5">
                                    @csrf
                                    <span class="font-bold text-slate-600 w-24 shrink-0">b. Harga (Rp):</span>
                                    <input type="number" step="1" min="1" name="harga_hitung" value="{{ $np->harga_hitung }}" placeholder="Hitung harga" required class="flex-1 px-2 py-1 border border-[#d1d3e2] bg-white rounded font-mono">
                                    <button type="submit" class="px-2 py-1 bg-slate-700 text-white rounded font-bold text-[10.5px]">Simpan</button>
                                </form>

                                {{-- c. Kirim Penawaran --}}
                                <form method="POST" action="{{ route('marketing-cso.new-parts.quotation', $np) }}" class="flex items-center gap-1.5">
                                    @csrf
                                    <span class="font-bold text-slate-600 w-24 shrink-0">c. Penawaran:</span>
                                    <input type="text" name="no_penawaran" value="{{ $np->no_penawaran }}" placeholder="No. Penawaran" required class="flex-1 px-2 py-1 border border-[#d1d3e2] bg-white rounded font-mono">
                                    <input type="date" name="tgl_penawaran" value="{{ $np->tgl_penawaran?->toDateString() ?? now()->toDateString() }}" required class="px-1.5 py-1 border border-[#d1d3e2] bg-white rounded">
                                    <button type="submit" class="px-2 py-1 bg-blue-600 text-white rounded font-bold text-[10.5px]">Kirim</button>
                                </form>

                                {{-- d. Trial & Tes Engineering --}}
                                <form method="POST" action="{{ route('marketing-cso.new-parts.trial', $np) }}" class="flex items-center gap-1.5">
                                    @csrf
                                    <span class="font-bold text-slate-600 w-24 shrink-0">d. Trial Eng:</span>
                                    <select name="hasil_trial_engineering" class="px-2 py-1 border border-[#d1d3e2] bg-white rounded font-bold">
                                        <option value="ok" @selected($np->hasil_trial_engineering === 'ok')>OK</option>
                                        <option value="ng" @selected($np->hasil_trial_engineering === 'ng')>NG</option>
                                    </select>
                                    <input type="hidden" name="tgl_trial" value="{{ now()->toDateString() }}">
                                    <input type="text" name="catatan_engineering" value="{{ $np->catatan_engineering }}" placeholder="Hasil tes..." class="flex-1 px-2 py-1 border border-[#d1d3e2] bg-white rounded">
                                    <button type="submit" class="px-2 py-1 bg-amber-600 text-white rounded font-bold text-[10.5px]">Update</button>
                                </form>

                                {{-- e. Approval Harga Customer --}}
                                <form method="POST" action="{{ route('marketing-cso.new-parts.approval', $np) }}" class="flex items-center gap-1.5">
                                    @csrf
                                    <span class="font-bold text-slate-600 w-24 shrink-0">e. Appr Cust:</span>
                                    <select name="approval_customer" class="px-2 py-1 border border-[#d1d3e2] bg-white rounded font-bold">
                                        <option value="approved" @selected($np->approval_customer === 'approved')>Approved</option>
                                        <option value="rejected" @selected($np->approval_customer === 'rejected')>Rejected</option>
                                    </select>
                                    <input type="hidden" name="tgl_approval_customer" value="{{ now()->toDateString() }}">
                                    <input type="number" step="1" name="harga_approved" value="{{ $np->harga_approved ?? $np->harga_hitung }}" placeholder="Harga Deal" class="w-24 px-2 py-1 border border-[#d1d3e2] bg-white rounded font-mono">
                                    <button type="submit" class="px-2 py-1 bg-indigo-600 text-white rounded font-bold text-[10.5px]">Simpan</button>
                                </form>
                            </div>

                            {{-- f. Masuk ke Data Master sebagai Part Regular --}}
                            <div class="flex items-center justify-between pt-1">
                                <span class="text-[11px] text-slate-500">
                                    Trial Eng: <b class="{{ $np->hasil_trial_engineering === 'ok' ? 'text-emerald-700' : 'text-amber-700' }}">{{ strtoupper($np->hasil_trial_engineering) }}</b> ·
                                    Approval Customer: <b class="{{ $np->approval_customer === 'approved' ? 'text-emerald-700' : 'text-amber-700' }}">{{ strtoupper($np->approval_customer) }}</b>
                                </span>
                                @if($np->stage !== 'promoted_regular')
                                    <form method="POST" action="{{ route('marketing-cso.new-parts.promote', $np) }}">
                                        @csrf
                                        <button type="submit" class="px-3 py-1.5 btn-epindo-green rounded-lg font-extrabold text-[11px]">
                                            f. Masukkan ke Master Part Regular →
                                        </button>
                                    </form>
                                @else
                                    <span class="text-emerald-700 font-extrabold text-[11px]">✓ Sudah Bergabung di Master Part Regular</span>
                                @endif
                            </div>
                        </div>
                    @empty
                        <div class="p-8 text-center text-slate-400">Belum ada New Part. Input penerimaan gambar pada form di sebelah kiri.</div>
                    @endforelse
                </div>
            </div>
        </div>

    {{-- TAB 4: MASTER PART REGULAR --}}
    @else
        <div class="space-y-4">
            @if($promotedParts->isNotEmpty())
                <div class="bg-white rounded-xl border border-emerald-200 shadow-2xs overflow-hidden">
                    <div class="px-4 py-3 bg-emerald-50 border-b border-emerald-200">
                        <h2 class="text-sm font-extrabold text-emerald-900">Part Regular Baru (Hasil Promosi New Part Tahap f)</h2>
                    </div>
                    <table class="w-full text-left border-collapse text-xs">
                        <thead>
                            <tr class="bg-[#f8f9fc] text-slate-600 font-bold border-b border-[#e3e6f0]">
                                <th class="py-2 px-3">Kode</th>
                                <th class="py-2 px-3">Customer</th>
                                <th class="py-2 px-3">Nama Part</th>
                                <th class="py-2 px-3">Line / Spek</th>
                                <th class="py-2 px-3 text-right">Harga Regular</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($promotedParts as $rp)
                                <tr class="border-b border-[#e3e6f0]">
                                    <td class="py-2 px-3 font-mono font-bold text-emerald-700">{{ $rp->part_code }}</td>
                                    <td class="py-2 px-3 font-bold">{{ $rp->customer_name }}</td>
                                    <td class="py-2 px-3 font-semibold">{{ $rp->part_name }}</td>
                                    <td class="py-2 px-3">{{ $rp->standar_line }} · {{ $rp->warna }} {{ $rp->mikron }}μm</td>
                                    <td class="py-2 px-3 text-right font-mono font-bold">Rp {{ number_format($rp->harga_regular, 0, ',', '.') }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif

            <div class="bg-white rounded-xl border border-[#e3e6f0] shadow-2xs overflow-hidden">
                <div class="px-4 py-3 border-b border-[#e3e6f0]">
                    <h2 class="text-sm font-extrabold text-slate-800">Master Part Regular ERP Existing (`epindo_master.part_all` — 100 Terbaru)</h2>
                </div>
                <div class="overflow-x-auto">
                    <table class="w-full text-left border-collapse text-xs">
                        <thead>
                            <tr class="bg-[#f8f9fc] text-slate-600 font-bold border-b border-[#e3e6f0]">
                                <th class="py-2 px-3">ID</th>
                                <th class="py-2 px-3">Customer</th>
                                <th class="py-2 px-3">Nama Part</th>
                                <th class="py-2 px-3">Line</th>
                                <th class="py-2 px-3">Warna / Mikron</th>
                                <th class="py-2 px-3 text-right">Luas (dm²)</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse($masterParts as $mp)
                                <tr class="border-b border-[#e3e6f0]">
                                    <td class="py-1.5 px-3 font-mono text-slate-500">#{{ $mp->part_id }}</td>
                                    <td class="py-1.5 px-3 font-bold text-[#4e73df]">{{ $mp->cus_code }}</td>
                                    <td class="py-1.5 px-3 font-semibold">{{ $mp->partname }}</td>
                                    <td class="py-1.5 px-3 font-mono">{{ $mp->processline1 ?: '-' }}</td>
                                    <td class="py-1.5 px-3">{{ $mp->color1 }} · {{ $mp->mikron }}μm</td>
                                    <td class="py-1.5 px-3 text-right font-mono">{{ $mp->wide }}</td>
                                </tr>
                            @empty
                                <tr><td colspan="6" class="py-6 text-center text-slate-400">Tidak ada data part.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    @endif
</div>
@endsection
