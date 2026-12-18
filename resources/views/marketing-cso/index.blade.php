@extends('layouts.erp', [
    'title' => 'Marketing & CSO — EPINDO',
    'breadcrumbs' => [['label' => 'Operasional'], ['label' => 'Marketing & CSO']],
])

@section('content')
<div class="space-y-4">
    @if(session('new_part_id'))
        <div class="bg-amber-50 border border-amber-300 rounded-xl px-4 py-3 flex flex-wrap items-center justify-between gap-2 text-xs shadow-2xs">
            <div class="text-amber-950 font-semibold">
                ⏳ New Part sudah otomatis masuk ke <b>Daftar Item CBD</b> dengan status <b>Menunggu dihitung harga</b> dan siap dilengkapi di form perhitungan.
            </div>
            <a href="{{ route('cbd.index', ['new_part' => session('new_part_id')]) }}" class="px-3.5 py-1.5 rounded-lg bg-amber-600 hover:bg-amber-700 text-white font-extrabold transition shrink-0">
                Buka &amp; Hitung di CBD →
            </a>
        </div>
    @endif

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
                    <h2 class="text-sm font-extrabold text-slate-800">PO Customer Part Regular — {{ $month }}/{{ $year }}</h2>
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
                                    <td class="py-1.5 px-3 text-right font-mono font-bold">
                                        @if($canViewCbdPrice)
                                            Rp {{ number_format((float) $pi->price_part, 0, ',', '.') }}
                                        @else
                                            <span class="text-slate-400 text-[10px] font-sans">🔒 Terbatas</span>
                                        @endif
                                    </td>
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
                    <h2 class="text-sm font-extrabold text-slate-800">Forecast Customer — {{ $month }}/{{ $year }}</h2>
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
                                    <td class="py-1.5 px-3 text-right font-mono">
                                        @if($canViewCbdPrice)
                                            Rp {{ number_format((float) $fi->pricetotal, 0, ',', '.') }}
                                        @else
                                            <span class="text-slate-400 text-[10px] font-sans">🔒 Terbatas</span>
                                        @endif
                                    </td>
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
                    <h2 class="text-sm font-extrabold text-slate-800">Planning Produksi Dibuat oleh CSO</h2>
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
        {{-- RINGKASAN KPI SLA, LEAD-TIME & MONITORING JIG NEW PART --}}
        @php $nm = $newPartMetrics ?? []; @endphp
        <div class="grid grid-cols-2 sm:grid-cols-4 xl:grid-cols-6 gap-2.5">
            <div class="bg-white rounded-xl border border-[#e3e6f0] p-3 shadow-2xs">
                <div class="text-[10px] font-bold uppercase text-slate-500">New Part Aktif</div>
                <div class="text-xl font-extrabold font-mono text-[#1B365D] mt-0.5">{{ $nm['active'] ?? 0 }} <span class="text-[10px] font-normal text-slate-400">/ {{ $nm['total'] ?? 0 }}</span></div>
                <div class="text-[10px] text-slate-500 mt-0.5">Regular: <b class="text-emerald-700">{{ $nm['promoted'] ?? 0 }}</b> · Batal: <b class="text-rose-700">{{ $nm['cancelled'] ?? 0 }}</b></div>
            </div>
            <div class="bg-white rounded-xl border border-[#e3e6f0] p-3 shadow-2xs">
                <div class="text-[10px] font-bold uppercase text-slate-500">Menunggu CBD</div>
                <div class="text-xl font-extrabold font-mono {{ ($nm['waiting_cbd'] ?? 0) > 0 ? 'text-amber-700' : 'text-emerald-700' }} mt-0.5">{{ $nm['waiting_cbd'] ?? 0 }}</div>
                <div class="text-[10px] text-slate-500 mt-0.5">Tahap b: Hitung Harga</div>
            </div>
            <div class="bg-white rounded-xl border border-[#e3e6f0] p-3 shadow-2xs">
                <div class="text-[10px] font-bold uppercase text-slate-500">Trial / QC Pending</div>
                <div class="text-xl font-extrabold font-mono {{ ($nm['waiting_trial_qc'] ?? 0) > 0 ? 'text-indigo-700' : 'text-emerald-700' }} mt-0.5">{{ $nm['waiting_trial_qc'] ?? 0 }}</div>
                <div class="text-[10px] text-slate-500 mt-0.5">Menunggu SPV QC / Ka.Eng</div>
            </div>
            <div class="bg-white rounded-xl border border-[#e3e6f0] p-3 shadow-2xs">
                <div class="text-[10px] font-bold uppercase text-slate-500">Rata-rata Lead Time</div>
                <div class="text-xl font-extrabold font-mono text-slate-800 mt-0.5">{{ number_format((float) ($nm['avg_lead_days'] ?? 0), 1, ',', '.') }} <span class="text-xs font-bold text-slate-500">Hari</span></div>
                <div class="text-[10px] text-slate-500 mt-0.5">Terima Gambar → Regular</div>
            </div>
            <div class="bg-white rounded-xl border border-[#e3e6f0] p-3 shadow-2xs">
                <div class="text-[10px] font-bold uppercase text-slate-500">Monitoring Jig</div>
                <div class="text-xl font-extrabold font-mono text-slate-800 mt-0.5">{{ $nm['jig_closed'] ?? 0 }}<span class="text-xs text-slate-400">/{{ $nm['jig_needed'] ?? 0 }}</span></div>
                <div class="text-[10px] text-slate-500 mt-0.5">
                    Open: <b class="text-amber-700">{{ $nm['jig_open'] ?? 0 }}</b>
                    @if(($nm['jig_overdue'] ?? 0) > 0)
                        · <b class="text-rose-700">Overdue: {{ $nm['jig_overdue'] }}</b>
                    @endif
                </div>
            </div>
            <div class="bg-white rounded-xl border border-[#e3e6f0] p-3 shadow-2xs">
                <div class="text-[10px] font-bold uppercase text-slate-500">Budget vs Aktual Jig</div>
                @if(($nm['jig_budget_total'] ?? 0) > 0)
                    @php $jVar = (float) ($nm['jig_variance'] ?? 0); @endphp
                    <div class="text-sm font-extrabold font-mono {{ $jVar >= 0 ? 'text-emerald-700' : 'text-rose-700' }} mt-1">
                        {{ $jVar >= 0 ? 'Hemat' : 'Over' }} Rp {{ number_format(abs($jVar), 0, ',', '.') }}
                    </div>
                    <div class="text-[9.5px] font-mono text-slate-500 mt-0.5">
                        Akt Rp {{ number_format((float) ($nm['jig_actual_total'] ?? 0), 0, ',', '.') }} / Bud Rp {{ number_format((float) ($nm['jig_budget_total'] ?? 0), 0, ',', '.') }}
                    </div>
                @else
                    <div class="text-sm font-bold text-slate-400 mt-1">—</div>
                    <div class="text-[10px] text-slate-400">Belum ada budget Jig</div>
                @endif
            </div>
        </div>

        {{-- TABEL ARSIP & DATA APPROVAL NEW PART PER STEP (MUDAH DIBUKA) --}}
        <div class="bg-white rounded-xl border border-[#e3e6f0] shadow-2xs overflow-hidden">
            <div class="px-4 py-3 bg-[#f8f9fc] border-b border-[#e3e6f0] space-y-2.5">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <div>
                        <h2 class="text-sm font-extrabold text-slate-800">📂 Tabel Arsip &amp; Data Approval New Part per Step (a → f)</h2>
                        <p class="text-[11px] text-slate-500">Semua data New Part dan dokumen tiap tahap yang sudah di-approval tersimpan rapi di tabel ini dan dapat langsung dibuka per dokumen.</p>
                    </div>
                    <div class="flex flex-wrap items-center gap-2">
                        <span class="px-2.5 py-1 rounded-full bg-blue-50 text-[#4e73df] text-[11px] font-extrabold font-mono">{{ $newParts->count() }} Ditampilkan</span>
                        <a href="{{ route('marketing-cso.new-parts.create') }}"
                           style="background:#047857; color:#ffffff; padding:6px 14px; border-radius:7px; font-size:12px; font-weight:800; text-decoration:none; display:inline-flex; align-items:center; gap:5px;">
                            + Tambah New Part
                        </a>
                        <a href="{{ route('marketing-cso.new-parts.pipeline') }}" class="px-3 py-1.5 rounded-lg bg-[#1B365D] hover:bg-[#142947] text-white text-xs font-extrabold transition">
                            ⚙️ Buka Halaman Pipeline (b → f) →
                        </a>
                    </div>
                </div>
                {{-- Filter Cepat Status New Part --}}
                <div class="flex flex-wrap items-center gap-1.5 pt-1 border-t border-slate-200/70 text-[10.5px]">
                    <span class="font-bold text-slate-500 mr-1">Filter Tahap:</span>
                    @foreach([
                        'all' => 'Semua ('.($nm['total'] ?? 0).')',
                        'active' => 'Aktif ('.($nm['active'] ?? 0).')',
                        'waiting_cbd' => 'Menunggu CBD ('.($nm['waiting_cbd'] ?? 0).')',
                        'trial_qc' => 'Trial/QC Pending ('.($nm['waiting_trial_qc'] ?? 0).')',
                        'approved' => 'Approved Cust.',
                        'promoted' => 'Regular ('.($nm['promoted'] ?? 0).')',
                        'cancelled' => 'Batal ('.($nm['cancelled'] ?? 0).')',
                    ] as $stKey => $stLabel)
                        <a href="{{ route('marketing-cso.index', array_merge(request()->query(), ['tab' => 'new-part', 'stage' => $stKey])) }}"
                           style="padding:3px 9px; border-radius:999px; font-weight:700; text-decoration:none; {{ ($stageFilter ?? 'all') === $stKey ? 'background:#1B365D; color:#ffffff;' : 'background:#ffffff; color:#475569; border:1px solid #cbd5e1;' }}">
                            {{ $stLabel }}
                        </a>
                    @endforeach
                </div>
            </div>
            <div class="overflow-x-auto">
                <table class="w-full text-left border-collapse text-[11px]">
                    <thead>
                        <tr class="bg-slate-50 text-slate-700 font-extrabold border-b border-[#e3e6f0]">
                            <th class="py-2 px-3">Kode / Part / Customer</th>
                            <th class="py-2 px-2 text-center">a. Gambar</th>
                            <th class="py-2 px-2 text-center">b. Harga (CBD)</th>
                            <th class="py-2 px-2 text-center">Investasi Jig</th>
                            <th class="py-2 px-2 text-center">Target Maspro</th>
                            <th class="py-2 px-2 text-center">c. Penawaran</th>
                            <th class="py-2 px-2 text-center">d. Trial &amp; QCPC (Approved)</th>
                            <th class="py-2 px-2 text-center">e. Appr. Customer</th>
                            <th class="py-2 px-2 text-center">f. Regular</th>
                            <th class="py-2 px-3 text-center">Riwayat Step</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-[#e3e6f0]">
                        @forelse($newParts as $np)
                            @php
                                $eSum = $engineeringSummaries[$np->id] ?? ['trial_approved' => false, 'qcpc_approved' => false, 'quality_signed' => false, 'quality_judgement' => null, 'quality_signer' => null, 'fully_approved' => false, 'ka_eng_name' => null];
                                $nSum = $negotiationSummaries[$np->id] ?? ['saved' => false, 'harga_deal' => null, 'mkt_signed' => false, 'prod_signed' => false, 'fully_signed' => false];
                            @endphp
                            <tr class="hover:bg-slate-50/70 align-top">
                                <td class="py-2 px-3">
                                    <div class="font-mono font-extrabold text-[#4e73df]">{{ $np->code }}</div>
                                    <div class="font-bold text-slate-900">{{ $np->part_name }}</div>
                                    <div class="text-[10px] text-slate-500">{{ $np->customer_name }} · <b>{{ $np->standar_line }}</b> · {{ $np->warna ?: '-' }} {{ $np->mikron }}µm</div>
                                </td>
                                <td class="py-2 px-2 text-center">
                                    @php
                                        $partPhoto = !empty($eSum['drawing_image'])
                                            ? $eSum['drawing_image']
                                            : ((is_string($np->drawing_ref) && str_starts_with($np->drawing_ref, 'uploads/')) ? $np->drawing_ref : null);
                                    @endphp
                                    @if($partPhoto)
                                        <a href="{{ asset($partPhoto) }}" target="_blank" title="Klik untuk melihat gambar/foto ukuran penuh" class="inline-block mb-1">
                                            <img src="{{ asset($partPhoto) }}" alt="Foto {{ $np->part_name }}" class="w-12 h-12 object-cover rounded-lg border border-slate-300 shadow-2xs mx-auto hover:scale-105 transition">
                                        </a>
                                    @endif
                                    <div>
                                        <span class="inline-block px-2 py-0.5 rounded bg-emerald-50 text-emerald-800 border border-emerald-200 font-bold text-[10px]">✓ Diterima</span>
                                    </div>
                                    <div class="text-[10px] font-mono text-slate-500 mt-0.5">{{ $np->tgl_terima_gambar?->format('d/m/Y') ?? '-' }}</div>
                                </td>
                                <td class="py-2 px-2 text-center">
                                    @if($canViewCbdPrice)
                                        @if($np->harga_hitung && (float) $np->harga_hitung > 0)
                                            <div class="font-mono font-extrabold text-emerald-700">Rp {{ number_format((float) $np->harga_hitung, 0, ',', '.') }}</div>
                                        @else
                                            <span class="inline-block px-1.5 py-0.5 rounded bg-amber-50 text-amber-800 text-[10px] font-bold">Menunggu</span>
                                        @endif
                                        <div class="mt-1">
                                            <a href="{{ route('cbd.index', ['new_part' => $np->id]) }}" class="inline-block px-2 py-0.5 rounded bg-blue-50 hover:bg-blue-100 text-blue-800 border border-blue-200 font-bold text-[10px]">Buka CBD →</a>
                                        </div>
                                    @else
                                        <span class="inline-block px-2 py-0.5 rounded bg-slate-100 text-slate-500 border border-slate-200 font-bold text-[10px]" title="Khusus Staff Marketing, Ka.Div Marketing/Engineering/Produksi & Super Admin">🔒 Terbatas</span>
                                    @endif
                                </td>
                                @php
                                    $cbdMeta = is_array($eSum['cbd_meta'] ?? null) ? $eSum['cbd_meta'] : [];
                                    $jigReq = is_array($eSum['jig_request'] ?? null) ? $eSum['jig_request'] : [];
                                    $jigReqStatus = $jigReq['status'] ?? null;
                                    $jigNeed = $cbdMeta['jig_need'] ?? null;
                                    $jigOwner = $cbdMeta['jig_owner'] ?? null;
                                    $totalJigs = (int) ($cbdMeta['total_jigs'] ?? ($cbdMeta['jig_qty'] ?? 0));
                                    $targetMaspro = $cbdMeta['target_masspro'] ?? null;
                                    $forecastBln = (int) ($cbdMeta['forecast_bln'] ?? 0);
                                @endphp
                                <td class="py-2 px-2 text-center space-y-1">
                                    @if($jigNeed === 'Perlu')
                                        <span style="display:inline-block; padding:1px 6px; border-radius:4px; font-size:9.5px; font-weight:800; {{ $jigOwner === 'Customer' ? 'background:#dbeafe; color:#1e40af; border:1px solid #93c5fd;' : 'background:#fef3c7; color:#92400e; border:1px solid #fcd34d;' }}">
                                            Perlu · {{ $jigOwner === 'Customer' ? 'Customer' : 'PT. EPINDO' }}
                                        </span>
                                        <div class="text-[9.5px] text-slate-600 leading-tight">
                                            {{ $jigOwner === 'Customer' ? 'Investasi oleh Customer' : 'Investasi oleh PT. ELEKTROPLATING SUPERINDO' }}
                                        </div>
                                        @if($totalJigs > 0)
                                            <div class="text-[9.5px] font-mono font-bold text-slate-700">{{ number_format($totalJigs, 0, ',', '.') }} Unit Jig</div>
                                        @endif
                                        <div>
                                            <a href="{{ route('marketing-cso.new-parts.jig-request', $np) }}"
                                               style="display:inline-block; padding:2px 7px; border-radius:4px; font-size:9.5px; font-weight:800; text-decoration:none; {{ $jigReqStatus === 'closed' ? 'background:#dcfce7; color:#166534; border:1px solid #86efac;' : ($jigReqStatus === 'open' ? 'background:#fef3c7; color:#92400e; border:1px solid #fcd34d;' : 'background:#1e3a8a; color:#ffffff;') }}">
                                                🛠️ Form Jig {{ $jigReqStatus === 'closed' ? '(✓ Closed)' : ($jigReqStatus === 'open' ? '(⏳ Open)' : '→') }}
                                            </a>
                                        </div>
                                    @elseif($jigNeed === 'Tidak Perlu')
                                        <span class="inline-block px-1.5 py-0.5 rounded bg-slate-100 text-slate-600 text-[10px] font-bold">Tidak Perlu</span>
                                    @else
                                        <span class="text-slate-400 text-[10px]">—</span>
                                    @endif
                                </td>
                                <td class="py-2 px-2 text-center">
                                    @if($targetMaspro)
                                        <div class="font-mono font-extrabold text-slate-900">{{ $targetMaspro }}</div>
                                        @if($forecastBln > 0)
                                            <div class="text-[9.5px] font-mono text-slate-500 mt-0.5">{{ number_format($forecastBln, 0, ',', '.') }} pcs/bln</div>
                                        @endif
                                    @else
                                        <span class="text-slate-400 text-[10px]">—</span>
                                    @endif
                                </td>
                                <td class="py-2 px-2 text-center">
                                    @if($np->no_penawaran)
                                        <div class="font-mono font-bold text-slate-800">{{ $np->no_penawaran }}</div>
                                        <div class="text-[10px] text-slate-500">{{ $np->tgl_penawaran?->format('d/m/Y') ?? '' }}</div>
                                    @else
                                        <span class="text-slate-400 text-[10px]">Belum kirim</span>
                                    @endif
                                    @if($canViewCbdPrice)
                                        <div class="mt-1">
                                            <a href="{{ route('cbd.index', ['new_part' => $np->id, 'tab' => 'quot']) }}" class="inline-block px-2 py-0.5 rounded bg-indigo-50 hover:bg-indigo-100 text-indigo-800 border border-indigo-200 font-bold text-[10px]">Form Penawaran →</a>
                                        </div>
                                    @endif
                                </td>
                                <td class="py-2 px-2 text-center space-y-1">
                                    <div class="flex flex-wrap justify-center gap-1">
                                        <span class="px-1.5 py-0.5 rounded text-[9.5px] font-bold {{ $eSum['quality_signed'] ? ($eSum['quality_judgement'] === 'OK' ? 'bg-emerald-100 text-emerald-900' : 'bg-red-100 text-red-800') : 'bg-slate-100 text-slate-500' }}">
                                            QC: {{ $eSum['quality_signed'] ? $eSum['quality_judgement'] : 'Pending' }}
                                        </span>
                                        <span class="px-1.5 py-0.5 rounded text-[9.5px] font-bold {{ $eSum['fully_approved'] ? 'bg-emerald-100 text-emerald-900' : 'bg-amber-50 text-amber-800' }}">
                                            Ka.Eng: {{ $eSum['fully_approved'] ? '✓' : 'Pending' }}
                                        </span>
                                    </div>
                                    <div class="flex flex-wrap justify-center gap-1">
                                        <a href="{{ route('marketing-cso.new-parts.engineering', ['newPart' => $np, 'doc' => 'trial']) }}" class="px-1.5 py-0.5 rounded bg-blue-50 hover:bg-blue-100 text-blue-800 border border-blue-200 font-bold text-[9.5px]">📋 Trial</a>
                                        <a href="{{ route('marketing-cso.new-parts.engineering', ['newPart' => $np, 'doc' => 'qcpc']) }}" class="px-1.5 py-0.5 rounded bg-cyan-50 hover:bg-cyan-100 text-cyan-800 border border-cyan-200 font-bold text-[9.5px]">📑 QCPC</a>
                                        <a href="{{ route('marketing-cso.new-parts.engineering', ['newPart' => $np, 'doc' => 'qcpc-cover']) }}" class="px-1.5 py-0.5 rounded bg-slate-100 hover:bg-slate-200 text-slate-800 border border-slate-300 font-bold text-[9.5px]">📄 Sampul</a>
                                    </div>
                                </td>
                                <td class="py-2 px-2 text-center space-y-1">
                                    @if($np->approval_customer === 'approved')
                                        <span class="inline-block px-2 py-0.5 rounded bg-emerald-100 text-emerald-900 font-extrabold text-[10px]">✓ APPROVED</span>
                                        @if($canViewCbdPrice && $np->harga_approved)
                                            <div class="font-mono text-[10px] font-bold text-emerald-700">Rp {{ number_format((float) $np->harga_approved, 0, ',', '.') }}</div>
                                        @endif
                                    @elseif($np->approval_customer === 'rejected')
                                        <span class="inline-block px-2 py-0.5 rounded bg-red-100 text-red-800 font-extrabold text-[10px]">✗ REJECTED</span>
                                    @else
                                        <span class="text-slate-400 text-[10px]">Pending</span>
                                    @endif
                                    @if($canViewCbdPrice)
                                        <div>
                                            <a href="{{ route('marketing-cso.new-parts.negotiation', $np) }}" class="inline-block px-2 py-0.5 rounded font-bold text-[9.5px] border transition {{ $nSum['fully_signed'] ? 'bg-emerald-50 text-emerald-800 border-emerald-300' : 'bg-amber-50 hover:bg-amber-100 text-amber-900 border-amber-300' }}">
                                                🤝 Negosiasi {{ $nSum['fully_signed'] ? '(✓ 2 Ka.Div)' : '→' }}
                                            </a>
                                        </div>
                                    @endif
                                </td>
                                <td class="py-2 px-2 text-center">
                                    @if($np->stage === 'promoted_regular')
                                        <span class="inline-block px-2 py-0.5 rounded bg-emerald-100 text-emerald-900 font-extrabold text-[10px]">✓ Regular</span>
                                    @elseif($np->stage === 'cancelled')
                                        <span class="inline-block px-2 py-0.5 rounded bg-rose-100 text-rose-800 font-extrabold text-[10px]">✕ BATAL</span>
                                    @else
                                        <span class="px-1.5 py-0.5 rounded bg-slate-100 text-slate-600 text-[9.5px] font-bold">{{ strtoupper(str_replace('_', ' ', $np->stage)) }}</span>
                                    @endif
                                </td>
                                <td class="py-2 px-3 text-center space-y-1">
                                    <div>
                                        <a href="{{ route('marketing-cso.new-parts.pipeline', ['part' => $np->id]) }}" class="inline-block px-2.5 py-1 rounded bg-[#1B365D] hover:bg-[#142947] text-white font-bold text-[10px]">
                                            ⚙️ Pipeline {{ ($np->approval_customer === 'approved' || $np->stage === 'promoted_regular') ? '(🔒)' : '→' }}
                                        </a>
                                    </div>
                                    <details class="text-left inline-block">
                                        <summary class="cursor-pointer px-2 py-1 rounded bg-slate-100 hover:bg-slate-200 text-slate-700 font-bold text-[10px] select-none list-none">
                                            📜 Riwayat ({{ $np->logs->count() }})
                                        </summary>
                                        <div class="mt-1.5 p-2 rounded-lg bg-slate-50 border border-slate-200 space-y-1 min-w-56 max-w-xs text-[10px]">
                                            @forelse($np->logs->sortByDesc('id') as $lg)
                                                <div class="border-b border-slate-200 pb-1 last:border-0 last:pb-0">
                                                    <div class="font-bold text-slate-800">{{ strtoupper(str_replace('_', ' ', $lg->stage)) }} · <span class="text-[#4e73df]">{{ $lg->pic_name }}</span></div>
                                                    <div class="text-slate-600">{{ $lg->notes }}</div>
                                                    <div class="text-[9px] font-mono text-slate-400">{{ $lg->created_at?->format('d/m/Y H:i') }}</div>
                                                </div>
                                            @empty
                                                <div class="text-slate-400 italic">Belum ada riwayat.</div>
                                            @endforelse
                                        </div>
                                    </details>
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="10" class="py-6 text-center text-slate-400">Belum ada data New Part.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>

    {{-- TAB 4: MASTER PART REGULAR --}}
    @else
        <div class="space-y-4">
            @if($promotedParts->isNotEmpty())
                <div class="bg-white rounded-xl border border-emerald-200 shadow-2xs overflow-hidden">
                    <div class="px-4 py-3 bg-emerald-50 border-b border-emerald-200 flex flex-wrap items-center justify-between gap-2">
                        <div>
                            <h2 class="text-sm font-extrabold text-emerald-900">Part Regular Baru (Hasil Promosi New Part Tahap f)</h2>
                            <p class="text-[11px] text-emerald-800/80">Siap diimpor/handoff ke tabel master ERP <code>project_epindo.part_all</code>.</p>
                        </div>
                        <a href="{{ route('marketing-cso.regular-parts.export-erp') }}"
                           style="background:#047857; color:#ffffff; padding:6px 12px; border-radius:7px; font-size:11.5px; font-weight:800; text-decoration:none;">
                            📥 Export CSV Master ERP (part_all)
                        </a>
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
                                    <td class="py-2 px-3 text-right font-mono font-bold">
                                        @if($canViewCbdPrice)
                                            Rp {{ number_format($rp->harga_regular, 0, ',', '.') }}
                                        @else
                                            <span class="text-slate-400 text-[10px] font-sans">🔒 Terbatas</span>
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif

            <div class="bg-white rounded-xl border border-[#e3e6f0] shadow-2xs overflow-hidden">
                <div class="px-4 py-3 border-b border-[#e3e6f0]">
                    <h2 class="text-sm font-extrabold text-slate-800">Master Part Regular ERP Existing (100 Terbaru)</h2>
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
