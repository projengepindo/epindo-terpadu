@extends('layouts.erp', [
    'title' => 'Incoming Customer & Subcont Buffing — EPINDO',
    'breadcrumbs' => [['label' => 'Operasional'], ['label' => 'Incoming Customer & Buffing']],
])

@section('content')
<div class="space-y-4">
    {{-- Header --}}
    <div class="bg-white rounded-xl border border-[#e3e6f0] p-4 shadow-2xs space-y-3">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <div>
                <h1 class="text-lg font-extrabold text-slate-800 flex items-center gap-2">
                    <i data-lucide="package-check" class="w-5 h-5 text-[#4e73df]"></i>
                    <span>Modul Incoming Customer, Subcont Buffing &amp; Check Card</span>
                </h1>
                <p class="text-xs text-slate-500 mt-0.5">
                    Input SJ Customer (SLA &le; 1 Hari Kerja) → Verifikasi Nama &amp; Qty Aktual → Line Produksi / Subcont Buffing → Inspeksi Buffing (Loop OK / NG Rework / NG Material) → Check Card Loading.
                </p>
            </div>
            <div class="flex flex-wrap items-center gap-2">
                @if($erpMasterEnabled)
                    <form method="POST" action="{{ route('incoming.sync-erp') }}">
                        @csrf
                        <button type="submit" class="px-3 py-2 rounded-lg bg-slate-100 hover:bg-slate-200 text-slate-700 text-xs font-bold border border-[#d1d3e2] flex items-center gap-1.5">
                            <i data-lucide="refresh-cw" class="w-3.5 h-3.5 text-[#4e73df]"></i>
                            Sinkron Data ERP
                        </button>
                    </form>
                @endif
            </div>
        </div>

        {{-- Filter Periode Tanggal, Line & Pencarian --}}
        <form method="GET" action="{{ route('incoming.index') }}" class="grid grid-cols-1 sm:grid-cols-12 gap-2.5 items-end pt-2 border-t border-[#e3e6f0] text-xs">
            <input type="hidden" name="tab" value="{{ $tab }}">
            <div class="sm:col-span-3">
                <label class="block text-[10.5px] font-bold text-slate-500 mb-1">Dari Tanggal</label>
                <input type="date" name="date_from" min="2026-01-01" value="{{ $dateFrom }}" class="w-full px-2.5 py-1.5 border border-[#d1d3e2] rounded-lg">
            </div>
            <div class="sm:col-span-3">
                <label class="block text-[10.5px] font-bold text-slate-500 mb-1">Sampai Tanggal</label>
                <input type="date" name="date_to" min="2026-01-01" value="{{ $dateTo }}" class="w-full px-2.5 py-1.5 border border-[#d1d3e2] rounded-lg">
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
            <div class="sm:col-span-2">
                <label class="block text-[10.5px] font-bold text-slate-500 mb-1">Cari SJ / Part / Customer</label>
                <input type="text" name="q" value="{{ $search }}" placeholder="Kata kunci..." class="w-full px-2.5 py-1.5 border border-[#d1d3e2] rounded-lg">
            </div>
            <div class="sm:col-span-2 flex gap-1.5">
                <button type="submit" class="flex-1 px-3 py-1.5 bg-[#4e73df] hover:bg-[#3658c7] text-white rounded-lg font-bold">Tampilkan</button>
                <a href="{{ route('incoming.index', ['tab' => $tab]) }}" class="px-2.5 py-1.5 bg-slate-100 hover:bg-slate-200 text-slate-700 rounded-lg font-semibold">Reset</a>
            </div>
        </form>

        {{-- Navigation Tabs --}}
        <div class="flex flex-wrap items-center gap-1.5 pt-1 border-t border-[#e3e6f0]">
            @foreach([
                'receipts' => '1. Incoming SJ & Verifikasi ('.$receipts->count().')',
                'raw-loading' => '2a. Raw Material → Loading ('.$rawLoadingReceipts->count().')',
                'buffing' => '2b. Subcont Buffing & Inspeksi ('.$buffingReceipts->count().')',
                'cards' => '3. Check Card OK / NG ('.$checkCards->count().')',
                'erp-live' => 'Referensi Incoming ERP Live',
            ] as $tKey => $tLbl)
                <a href="{{ route('incoming.index', ['tab' => $tKey, 'line' => $lineFilter, 'q' => $search, 'date_from' => $dateFrom, 'date_to' => $dateTo]) }}"
                    class="px-3 py-1.5 rounded-lg text-xs font-extrabold transition {{ $tab === $tKey ? 'bg-[#4e73df] text-white shadow-xs' : 'bg-slate-50 text-slate-600 border border-[#d1d3e2] hover:border-[#4e73df]' }}">
                    {{ $tLbl }}
                </a>
            @endforeach
        </div>
    </div>

    {{-- Notifikasi Peringatan SLA > 1 Hari Kerja --}}
    @if($lateCount > 0)
        <div class="bg-rose-50 border-2 border-rose-400 rounded-xl p-4 shadow-xs space-y-1.5">
            <div class="flex items-center justify-between gap-2">
                <div class="text-sm font-extrabold text-rose-800 flex items-center gap-2">
                    <i data-lucide="alert-triangle" class="w-5 h-5 text-rose-600"></i>
                    <span>NOTIFIKASI KINERJA TIM INCOMING TIDAK BAGUS — INPUT SJ MELEBIHI 1 HARI KERJA ({{ $lateCount }} SJ)</span>
                </div>
                <span class="px-2.5 py-0.5 rounded-full bg-rose-600 text-white text-[11px] font-extrabold">Ketepatan {{ $onTimePct }}%</span>
            </div>
            <div class="text-xs text-rose-800">
                Daftar Surat Jalan terlambat:
                @foreach($lateSjList->take(5) as $ls)
                    <span class="inline-block mr-2 px-2 py-0.5 rounded bg-white border border-rose-300 font-mono font-bold">
                        {{ $ls->no_sj_customer }} ({{ $ls->customer }} · Tgl SJ {{ $ls->tgl_sj_customer?->format('d/m') }} → Input {{ $ls->tgl_input?->format('d/m') }} = {{ $ls->input_delay_workdays }} hari kerja)
                    </span>
                @endforeach
            </div>
        </div>
    @endif

    {{-- KPI Cards --}}
    <div class="grid grid-cols-2 lg:grid-cols-5 gap-3">
        <div class="bg-white rounded-xl border border-[#e3e6f0] border-l-4 {{ $slaTeamGood ? 'border-l-[#1cc88a]' : 'border-l-[#e74a3b]' }} p-3 shadow-2xs">
            <div class="text-[10px] font-bold uppercase text-slate-500">Kinerja SLA Input (&le; 1 HK)</div>
            <div class="text-2xl font-extrabold font-mono {{ $slaTeamGood ? 'text-emerald-600' : 'text-rose-600' }} mt-0.5">{{ $onTimePct }}%</div>
            <div class="text-[10px] {{ $slaTeamGood ? 'text-emerald-700 font-bold' : 'text-rose-600 font-bold' }}">
                {{ $slaTeamGood ? 'Kinerja Bagus' : "Tidak Bagus ({$lateCount} Terlambat)" }}
            </div>
        </div>
        <div class="bg-white rounded-xl border border-[#e3e6f0] border-l-4 border-l-[#4e73df] p-3 shadow-2xs">
            <div class="text-[10px] font-bold uppercase text-slate-500">Menunggu Verifikasi Aktual</div>
            <div class="text-2xl font-extrabold font-mono text-slate-800 mt-0.5">{{ $pendingVerif }}</div>
            <div class="text-[10px] text-slate-500">Cek Nama Part &amp; Qty</div>
        </div>
        <div class="bg-white rounded-xl border border-[#e3e6f0] border-l-4 border-l-[#f6c23e] p-3 shadow-2xs">
            <div class="text-[10px] font-bold uppercase text-slate-500">Proses Subcont Buffing</div>
            <div class="text-2xl font-extrabold font-mono text-amber-600 mt-0.5">{{ $inBuffingCount }}</div>
            <div class="text-[10px] text-slate-500">Subcont / Inspeksi Buffing</div>
        </div>
        <div class="bg-white rounded-xl border border-[#e3e6f0] border-l-4 border-l-[#1cc88a] p-3 shadow-2xs">
            <div class="text-[10px] font-bold uppercase text-slate-500">Check Card OK (Loading)</div>
            <div class="text-2xl font-extrabold font-mono text-emerald-600 mt-0.5">{{ $okCardsCount }}</div>
            <div class="text-[10px] text-slate-500">Siap / Terpakai Loading</div>
        </div>
        <div class="bg-white rounded-xl border border-[#e3e6f0] border-l-4 border-l-[#e74a3b] p-3 shadow-2xs">
            <div class="text-[10px] font-bold uppercase text-slate-500">Check Card NG / NG Mat</div>
            <div class="text-2xl font-extrabold font-mono text-rose-600 mt-0.5">{{ $ngCardsCount }} / {{ $ngMatCardsCount }}</div>
            <div class="text-[10px] text-slate-500">Rework Subcont / Scrap</div>
        </div>
    </div>

    {{-- Analisa & Saran --}}
    <div class="bg-amber-50/70 border border-amber-200 rounded-xl p-3 space-y-1">
        <div class="text-xs font-extrabold text-amber-900 flex items-center gap-1.5">
            <i data-lucide="sparkles" class="w-3.5 h-3.5 text-amber-600"></i>
            Analisa &amp; Saran Pengendalian Incoming
        </div>
        <ul class="list-disc pl-5 text-xs text-amber-900/90 space-y-0.5">
            @foreach($analysis as $item)
                <li>{{ $item }}</li>
            @endforeach
        </ul>
    </div>

    {{-- TAB 1: INCOMING SJ & VERIFIKASI AKTUAL --}}
    @if($tab === 'receipts')
        <div class="bg-white rounded-xl border border-[#e3e6f0] shadow-2xs overflow-hidden">
            <div class="px-4 py-3 border-b border-[#e3e6f0] flex flex-wrap items-center justify-between gap-2">
                <h2 class="text-sm font-extrabold text-slate-800">Daftar Surat Jalan Incoming &amp; Verifikasi Kuantiti Aktual</h2>
                <form method="GET" action="{{ route('incoming.index') }}" class="flex flex-wrap gap-1.5 text-xs">
                    <input type="hidden" name="tab" value="receipts">
                    <input type="text" name="q" value="{{ $search }}" placeholder="Cari SJ / Part / Customer..." class="px-2.5 py-1 border border-[#d1d3e2] rounded">
                    <select name="line" onchange="this.form.submit()" class="px-2 py-1 border border-[#d1d3e2] rounded">
                        <option value="">Semua Line</option>
                        @foreach(['PZ6', 'PZIR', 'PN1', 'PBR', 'PHC', 'PEN'] as $ln)
                            <option value="{{ $ln }}" @selected($lineFilter === $ln)>{{ $ln }}</option>
                        @endforeach
                    </select>
                    <button type="submit" class="px-2.5 py-1 bg-[#4e73df] text-white rounded font-bold">Filter</button>
                </form>
            </div>
            <div class="overflow-x-auto">
                <table class="w-full text-left border-collapse text-xs">
                    <thead>
                        <tr class="bg-[#f8f9fc] text-slate-600 font-bold border-b border-[#e3e6f0]">
                            <th class="py-2 px-3">No. Incoming / SJ</th>
                            <th class="py-2 px-3">Nama Part</th>
                            <th class="py-2 px-3">Tgl SJ → Tgl Input (SLA)</th>
                            <th class="py-2 px-3 text-center">Line / Proses</th>
                            <th class="py-2 px-3 text-right">Qty SJ / Aktual</th>
                            <th class="py-2 px-3 text-center">Status</th>
                            <th class="py-2 px-3">Verifikasi Nama &amp; Qty Aktual</th>
                        </tr>
                    </thead>
                    <tbody>
                        @php
                            $grandTotalSj = 0;
                            $grandTotalAktual = 0;
                        @endphp

                        @foreach($groupedReceipts as $tglInput => $customers)
                            <tr class="bg-slate-100 font-bold text-slate-800 border-b-2 border-slate-300">
                                <td colspan="7" class="py-2 px-3 flex items-center gap-2">
                                    <i data-lucide="calendar" class="w-4 h-4 text-[#4e73df]"></i>
                                    <span>Tanggal Input: <b>{{ \Carbon\Carbon::parse($tglInput)->format('d/m/Y') }}</b></span>
                                </td>
                            </tr>

                            @php $dateTotalSj = 0; $dateTotalAktual = 0; @endphp

                            @foreach($customers as $customerName => $items)
                                <tr class="bg-[#f0f7ff] font-semibold text-slate-700 border-b border-[#e3e6f0]">
                                    <td colspan="7" class="py-2 px-3 flex items-center gap-2">
                                        <i data-lucide="user" class="w-4 h-4 text-[#4e73df]"></i>
                                        <span>Customer: <b>{{ $customerName }}</b></span>
                                        <span class="ml-auto text-[10px] text-slate-500 font-normal">{{ $items->count() }} item</span>
                                    </td>
                                </tr>

                                    @php $custTotalSj = 0; $custTotalAktual = 0; @endphp

                                    @foreach($items as $rc)
                                        @php
                                            $custTotalSj += (float) $rc->qty_sj;
                                            $custTotalAktual += (float) ($rc->qty_aktual ?? 0);
                                            $dateTotalSj += (float) $rc->qty_sj;
                                            $dateTotalAktual += (float) ($rc->qty_aktual ?? 0);
                                            $grandTotalSj += (float) $rc->qty_sj;
                                            $grandTotalAktual += (float) ($rc->qty_aktual ?? 0);
                                        @endphp
                                        <tr class="border-b border-[#e3e6f0] align-top {{ $rc->is_late_input ? 'bg-rose-50/40' : '' }}">
                                            <td class="py-2 px-3 font-mono">
                                                <div class="font-bold text-[#4e73df]">{{ $rc->incoming_number }}</div>
                                                <div class="font-bold text-slate-800">SJ: {{ $rc->no_sj_customer }}</div>
                                            </td>
                                            <td class="py-2 px-3">
                                                <div class="font-bold text-slate-800">{{ $rc->nama_part }}</div>
                                                @if($rc->no_po_customer)
                                                    <div class="text-[10px] text-slate-500 font-mono">PO: {{ $rc->no_po_customer }}</div>
                                                @endif
                                            </td>
                                            <td class="py-2 px-3 font-mono">
                                                <div>{{ $rc->tgl_sj_customer?->format('d/m/Y') }} → {{ $rc->tgl_input?->format('d/m/Y') }}</div>
                                                @if($rc->is_late_input)
                                                    <span class="inline-block mt-0.5 px-1.5 py-0.5 rounded bg-rose-100 text-rose-700 font-bold text-[10px]">
                                                        Terlambat ({{ $rc->input_delay_workdays }} HK)
                                                    </span>
                                                @else
                                                    <span class="inline-block mt-0.5 px-1.5 py-0.5 rounded bg-emerald-100 text-emerald-700 font-bold text-[10px]">
                                                        Tepat Waktu ({{ $rc->input_delay_workdays }} HK)
                                                    </span>
                                                @endif
                                            </td>
                                            <td class="py-2 px-3 text-center">
                                                <span class="px-2 py-0.5 rounded bg-blue-50 text-[#4e73df] font-mono font-bold text-[10.5px]">{{ $rc->standar_line }}</span>
                                                <div class="text-[10px] mt-0.5 {{ $rc->perlu_buffing ? 'text-amber-700 font-bold' : 'text-slate-500' }}">
                                                    {{ $rc->perlu_buffing ? 'Standar Buffing' : 'Langsung Line' }}
                                                </div>
                                            </td>
                                            <td class="py-2 px-3 text-right font-mono">
                                                <div>SJ: <b>{{ $rc->qty_sj }}</b> {{ $rc->satuan }}</div>
                                                <div class="text-emerald-700 font-bold">
                                                    Aktual: {{ $rc->qty_aktual !== null ? $rc->qty_aktual.' '.$rc->satuan : '-' }}
                                                </div>
                                            </td>
                                            <td class="py-2 px-3 text-center">
                                                <span class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-slate-100 text-slate-700">
                                                    {{ strtoupper(str_replace('_', ' ', $rc->status)) }}
                                                </span>
                                            </td>
                                            <td class="py-2 px-3">
                                                @if($rc->status === 'pending_verification')
                                                    <form method="POST" action="{{ route('incoming.verify', $rc) }}" class="space-y-1.5">
                                                        @csrf
                                                        <label class="flex items-center gap-1 text-[10.5px] font-semibold text-slate-700">
                                                            <input type="checkbox" name="verified_part_match" value="1" required>
                                                            <span>Nama part sesuai fisik</span>
                                                        </label>
                                                        <div class="flex items-center gap-1">
                                                            <input type="number" step="0.01" min="0" name="qty_aktual" value="{{ $rc->qty_sj }}" required class="w-20 px-1.5 py-1 border border-[#d1d3e2] rounded font-mono">
                                                            <button type="submit" class="px-2.5 py-1 btn-epindo-green rounded font-bold text-[10.5px]">Simpan Aktual</button>
                                                        </label>
                                                    </form>
                                                @else
                                                    <span class="text-[10.5px] text-emerald-700 font-bold">✓ Terverifikasi</span>
                                                @endif
                                            </td>
                                        </tr>
                                    @endforeach

                                    <tr class="bg-amber-50 border-t border-amber-200 font-bold text-amber-800 text-xs">
                                        <td colspan="4" class="py-2 px-3">Subtotal Customer: {{ $customerName }}</td>
                                        <td class="py-2 px-3 text-right font-mono">
                                            <div>SJ: <b>{{ number_format($custTotalSj, 0, ',', '.') }}</b></div>
                                            <div>Aktual: <b>{{ number_format($custTotalAktual, 0, ',', '.') }}</b></div>
                                        </td>
                                        <td colspan="2" class="py-2 px-3"></td>
                                    </tr>
                            @endforeach

                            <tr class="bg-slate-50 border-t-2 border-slate-300 font-bold text-slate-800 text-sm">
                                <td colspan="4" class="py-2 px-3">Subtotal Tanggal: {{ \Carbon\Carbon::parse($tglInput)->format('d/m/Y') }}</td>
                                <td class="py-2 px-3 text-right font-mono">
                                    <div>SJ: <b>{{ number_format($dateTotalSj, 0, ',', '.') }}</b></div>
                                    <div>Aktual: <b>{{ number_format($dateTotalAktual, 0, ',', '.') }}</b></div>
                                </td>
                                <td colspan="2" class="py-2 px-3"></td>
                            </tr>
                        @endforeach

                        <tr class="bg-emerald-100 border-t-2 border-emerald-400 font-bold text-emerald-900 text-sm">
                            <td colspan="4" class="py-2 px-3">Grand Total Semua Data</td>
                            <td class="py-2 px-3 text-right font-mono">
                                <div>SJ: <b>{{ number_format($grandTotalSj, 0, ',', '.') }}</b></div>
                                <div>Aktual: <b>{{ number_format($grandTotalAktual, 0, ',', '.') }}</b></div>
                            </td>
                            <td colspan="2" class="py-2 px-3"></td>
                        </tr>

                        @if($groupedReceipts->isEmpty())
                            <tr><td colspan="7" class="py-8 text-center text-slate-400">Belum ada data incoming. Klik <b>Input Surat Jalan (SJ)</b> untuk memulai.</td></tr>
                        @endif
                    </tbody>
                </table>
            </div>
        </div>

    {{-- TAB 2A: RAW MATERIAL LANGSUNG KE LOADING PRODUKSI (SELAIN PART BUFFING) --}}
    @elseif($tab === 'raw-loading')
        <div class="bg-white rounded-xl border border-[#e3e6f0] shadow-2xs overflow-hidden">
            <div class="px-4 py-3 border-b border-[#e3e6f0] flex flex-wrap items-center justify-between gap-2">
                <div>
                    <h2 class="text-sm font-extrabold text-slate-800">Raw Material Langsung Dikirim ke Loading Produksi (Non-Buffing)</h2>
                    <p class="text-[11px] text-slate-500">Part yang tidak memerlukan proses buffing langsung diteruskan dari Incoming ke Line Produksi sesuai standar line dan dibuatkan Check Card OK.</p>
                </div>
                <form method="GET" action="{{ route('incoming.index') }}" class="flex gap-1.5 text-xs">
                    <input type="hidden" name="tab" value="raw-loading">
                    <select name="line" onchange="this.form.submit()" class="px-2 py-1 border border-[#d1d3e2] rounded">
                        <option value="">Semua Line</option>
                        @foreach(['PZ6', 'PZIR', 'PN1', 'PBR', 'PHC', 'PEN'] as $ln)
                            <option value="{{ $ln }}" @selected($lineFilter === $ln)>{{ $ln }}</option>
                        @endforeach
                    </select>
                </form>
            </div>
            <div class="overflow-x-auto">
                <table class="w-full text-left border-collapse text-xs">
                    <thead>
                        <tr class="bg-[#f8f9fc] text-slate-600 font-bold border-b border-[#e3e6f0]">
                            <th class="py-2 px-3">No. Incoming / SJ</th>
                            <th class="py-2 px-3">Customer &amp; Nama Part</th>
                            <th class="py-2 px-3 text-center">Line Tujuan</th>
                            <th class="py-2 px-3 text-right">Qty Aktual</th>
                            <th class="py-2 px-3">Check Card OK</th>
                            <th class="py-2 px-3 text-center">Status &amp; Aksi Loading</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($rawLoadingReceipts as $rl)
                            @php
                                $okCard = $rl->checkCards->where('card_type', 'OK')->first();
                            @endphp
                            <tr class="border-b border-[#e3e6f0] hover:bg-slate-50/70">
                                <td class="py-2 px-3 font-mono">
                                    <div class="font-bold text-[#4e73df]">{{ $rl->incoming_number }}</div>
                                    <div class="text-[10.5px] text-slate-600">SJ: {{ $rl->no_sj_customer }} ({{ $rl->tgl_input?->format('d/m/Y') }})</div>
                                </td>
                                <td class="py-2 px-3">
                                    <div class="font-bold text-slate-800">{{ $rl->customer }}</div>
                                    <div class="text-slate-600">{{ $rl->nama_part }}</div>
                                </td>
                                <td class="py-2 px-3 text-center">
                                    <span class="px-2 py-0.5 rounded bg-blue-50 text-[#4e73df] font-mono font-extrabold">{{ $rl->standar_line }}</span>
                                </td>
                                <td class="py-2 px-3 text-right font-mono font-bold text-emerald-700">
                                    {{ $rl->qty_aktual !== null ? $rl->qty_aktual.' '.$rl->satuan : 'Belum Verifikasi (SJ: '.$rl->qty_sj.')' }}
                                </td>
                                <td class="py-2 px-3 font-mono">
                                    @if($okCard)
                                        <span class="px-2 py-0.5 rounded bg-emerald-100 text-emerald-800 font-bold text-[10.5px]">{{ $okCard->card_number }}</span>
                                    @else
                                        <span class="text-slate-400 text-[10.5px]">Menunggu Verifikasi</span>
                                    @endif
                                </td>
                                <td class="py-2 px-3 text-center">
                                    @if($okCard && $okCard->status === 'ready_loading')
                                        <div class="inline-flex items-center gap-1.5">
                                            <form method="POST" action="{{ route('incoming.cards.loaded', $okCard) }}">
                                                @csrf
                                                <button type="submit" class="px-2.5 py-1 btn-epindo-green rounded font-bold text-[10.5px]">Kirim ke Loading {{ $rl->standar_line }}</button>
                                            </form>
                                            <a href="{{ route('loading.shifts', ['line' => strtolower($rl->standar_line)]) }}" class="px-2 py-1 rounded bg-slate-100 hover:bg-slate-200 text-slate-700 font-bold text-[10.5px]">Shift</a>
                                        </div>
                                    @elseif($okCard && $okCard->status === 'loaded')
                                        <span class="px-2 py-0.5 rounded-full bg-emerald-100 text-emerald-700 font-bold text-[10px]">Sudah Masuk Loading</span>
                                    @else
                                        <a href="{{ route('incoming.index', ['tab' => 'receipts']) }}" class="text-[#4e73df] font-bold hover:underline text-[10.5px]">Verifikasi Qty →</a>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="6" class="py-8 text-center text-slate-400">Belum ada raw material non-buffing.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>

    {{-- TAB 2B: SUBCONT BUFFING & INSPEKSI KUALITAS BUFFING (LOOP) --}}
    @elseif($tab === 'buffing')
        <div class="bg-white rounded-xl border border-[#e3e6f0] shadow-2xs overflow-hidden">
            <div class="px-4 py-3 border-b border-[#e3e6f0]">
                <h2 class="text-sm font-extrabold text-slate-800">Alur Subcont Buffing Eksternal &amp; Inspeksi Kualitas Buffing (Berulang hingga OK / NG Material)</h2>
            </div>
            <div class="overflow-x-auto">
                <table class="w-full text-left border-collapse text-xs">
                    <thead>
                        <tr class="bg-[#f8f9fc] text-slate-600 font-bold border-b border-[#e3e6f0]">
                            <th class="py-2 px-3">No. Incoming / Part</th>
                            <th class="py-2 px-3 text-center">Siklus</th>
                            <th class="py-2 px-3 text-right">Qty Proses / OK / NG Mat</th>
                            <th class="py-2 px-3">Subcont / SJ</th>
                            <th class="py-2 px-3 text-center">Status</th>
                            <th class="py-2 px-3">Aksi Proses Buffing &amp; Inspeksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($buffingReceipts as $br)
                            <tr class="border-b border-[#e3e6f0] align-top">
                                <td class="py-2 px-3">
                                    <div class="font-mono font-bold text-[#4e73df]">{{ $br->incoming_number }} · {{ $br->standar_line }}</div>
                                    <div class="font-bold text-slate-800">{{ $br->nama_part }}</div>
                                    <div class="text-[10px] text-slate-400">{{ $br->customer }}</div>
                                </td>
                                <td class="py-2 px-3 text-center font-mono font-extrabold text-[#4e73df]">#{{ $br->buffing_cycle }}</td>
                                <td class="py-2 px-3 text-right font-mono">
                                    <div>Proses: <b>{{ $br->qty_in_buffing }}</b></div>
                                    <div class="text-emerald-700">OK Total: <b>{{ $br->qty_ok_total }}</b></div>
                                    <div class="text-rose-600">NG Mat: <b>{{ $br->qty_ng_material_total }}</b></div>
                                </td>
                                <td class="py-2 px-3 text-[11px]">
                                    <div>Subcont: <b>{{ $br->subcon_name ?: '-' }}</b></div>
                                    <div>SJ Kirim: {{ $br->no_sj_subcon_out ?: '-' }}</div>
                                    <div>SJ Kembali: {{ $br->no_sj_subcon_in ?: '-' }}</div>
                                </td>
                                <td class="py-2 px-3 text-center">
                                    <span class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-amber-100 text-amber-800">
                                        {{ strtoupper(str_replace('_', ' ', $br->status)) }}
                                    </span>
                                </td>
                                <td class="py-2 px-3 min-w-[280px]">
                                    @if($br->status === 'ready_for_subcon_buffing')
                                        <form method="POST" action="{{ route('incoming.send-buffing', $br) }}" class="grid grid-cols-2 gap-1.5 text-[11px]">
                                            @csrf
                                            <input type="text" name="subcon_name" value="{{ $br->subcon_name }}" required placeholder="Nama Subcont Buffing*" class="col-span-2 px-2 py-1 border border-[#d1d3e2] rounded">
                                            <input type="text" name="no_sj_subcon_out" required placeholder="No SJ Kirim*" class="px-2 py-1 border border-[#d1d3e2] rounded font-mono">
                                            <input type="date" name="tgl_kirim_subcon" value="{{ now()->toDateString() }}" required class="px-2 py-1 border border-[#d1d3e2] rounded">
                                            <button type="submit" class="col-span-2 py-1 bg-[#4e73df] hover:bg-[#3658c7] text-white rounded font-bold">
                                                Kirim ke Subcont Buffing (Siklus #{{ $br->buffing_cycle + 1 }})
                                            </button>
                                        </form>
                                    @elseif($br->status === 'at_subcon_buffing')
                                        <form method="POST" action="{{ route('incoming.return-buffing', $br) }}" class="grid grid-cols-2 gap-1.5 text-[11px]">
                                            @csrf
                                            <input type="text" name="no_sj_subcon_in" required placeholder="No SJ Kembali*" class="px-2 py-1 border border-[#d1d3e2] rounded font-mono">
                                            <input type="date" name="tgl_kembali_subcon" value="{{ now()->toDateString() }}" required class="px-2 py-1 border border-[#d1d3e2] rounded">
                                            <button type="submit" class="col-span-2 py-1 bg-amber-600 hover:bg-amber-700 text-white rounded font-bold">
                                                Terima Balik ke Incoming → Inspeksi Buffing
                                            </button>
                                        </form>
                                    @elseif($br->status === 'waiting_buffing_inspection')
                                        <form method="POST" action="{{ route('incoming.inspect-buffing', $br) }}" class="space-y-1.5 text-[11px]">
                                            @csrf
                                            <div class="grid grid-cols-3 gap-1">
                                                <div>
                                                    <label class="block text-[9.5px] font-bold text-emerald-700">OK (Card OK)</label>
                                                    <input type="number" step="0.01" min="0" name="qty_ok" value="{{ $br->qty_in_buffing }}" required class="w-full px-1.5 py-1 border border-emerald-300 rounded font-mono">
                                                </div>
                                                <div>
                                                    <label class="block text-[9.5px] font-bold text-amber-700">NG Rework</label>
                                                    <input type="number" step="0.01" min="0" name="qty_ng_rework" value="0" required class="w-full px-1.5 py-1 border border-amber-300 rounded font-mono">
                                                </div>
                                                <div>
                                                    <label class="block text-[9.5px] font-bold text-rose-700">NG Material</label>
                                                    <input type="number" step="0.01" min="0" name="qty_ng_material" value="0" required class="w-full px-1.5 py-1 border border-rose-300 rounded font-mono">
                                                </div>
                                            </div>
                                            <button type="submit" class="w-full py-1 btn-epindo-green rounded font-bold">Simpan Hasil Inspeksi Buffing</button>
                                        </form>
                                    @else
                                        <span class="text-[11px] font-bold text-emerald-700">Selesai ({{ strtoupper($br->status) }})</span>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="6" class="py-8 text-center text-slate-400">Belum ada part standar proses buffing.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>

    {{-- TAB 3: CHECK CARD OK / NG / NG MATERIAL --}}
    @elseif($tab === 'cards')
        <div class="bg-white rounded-xl border border-[#e3e6f0] shadow-2xs overflow-hidden">
            <div class="px-4 py-3 border-b border-[#e3e6f0]">
                <h2 class="text-sm font-extrabold text-slate-800">Check Card OK (Untuk Loading Produksi), Check Card NG (Retur Subcont), &amp; NG Material</h2>
            </div>
            <div class="overflow-x-auto">
                <table class="w-full text-left border-collapse text-xs">
                    <thead>
                        <tr class="bg-[#f8f9fc] text-slate-600 font-bold border-b border-[#e3e6f0]">
                            <th class="py-2 px-3">No. Check Card</th>
                            <th class="py-2 px-3 text-center">Jenis Card</th>
                            <th class="py-2 px-3">Part / Line</th>
                            <th class="py-2 px-3 text-right">Qty</th>
                            <th class="py-2 px-3">Inspector / Catatan</th>
                            <th class="py-2 px-3 text-center">Status / Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($checkCards as $cc)
                            <tr class="border-b border-[#e3e6f0]">
                                <td class="py-2 px-3 font-mono font-bold text-[#4e73df]">{{ $cc->card_number }}</td>
                                <td class="py-2 px-3 text-center">
                                    @if($cc->card_type === 'OK')
                                        <span class="px-2 py-0.5 rounded-full bg-emerald-100 text-emerald-700 font-extrabold text-[10px]">CHECK CARD OK</span>
                                    @elseif($cc->card_type === 'NG')
                                        <span class="px-2 py-0.5 rounded-full bg-amber-100 text-amber-800 font-extrabold text-[10px]">CHECK CARD NG</span>
                                    @else
                                        <span class="px-2 py-0.5 rounded-full bg-rose-100 text-rose-700 font-extrabold text-[10px]">NG MATERIAL</span>
                                    @endif
                                </td>
                                <td class="py-2 px-3">
                                    <div class="font-bold text-slate-800">{{ $cc->nama_part }}</div>
                                    <div class="text-[10px] text-slate-500">Line {{ $cc->line_code }} · Siklus Buffing #{{ $cc->buffing_cycle }}</div>
                                </td>
                                <td class="py-2 px-3 text-right font-mono font-bold">{{ $cc->qty }} {{ $cc->satuan }}</td>
                                <td class="py-2 px-3 text-slate-600">
                                    <div class="font-semibold">{{ $cc->inspector_name }}</div>
                                    <div class="text-[10.5px] text-slate-400">{{ $cc->notes }}</div>
                                </td>
                                <td class="py-2 px-3 text-center">
                                    @if($cc->card_type === 'OK' && $cc->status === 'ready_loading')
                                        <form method="POST" action="{{ route('incoming.cards.loaded', $cc) }}">
                                            @csrf
                                            <button type="submit" class="px-2.5 py-1 btn-epindo-green rounded font-bold text-[10.5px]">Proses Loading</button>
                                        </form>
                                    @else
                                        <span class="px-2 py-0.5 rounded bg-slate-100 text-slate-700 font-bold text-[10px]">{{ strtoupper(str_replace('_', ' ', $cc->status)) }}</span>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="6" class="py-8 text-center text-slate-400">Belum ada Check Card diterbitkan.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>

    {{-- TAB 4: REFERENSI INCOMING ERP LIVE --}}
    @else
        <div class="bg-white rounded-xl border border-[#e3e6f0] shadow-2xs overflow-hidden">
            <div class="px-4 py-3 border-b border-[#e3e6f0]">
                <h2 class="text-sm font-extrabold text-slate-800">Referensi Data Incoming ERP Existing (`epindo_master.incoming` — 80 Terbaru)</h2>
            </div>
            <div class="overflow-x-auto">
                <table class="w-full text-left border-collapse text-xs">
                    <thead>
                        <tr class="bg-[#f8f9fc] text-slate-600 font-bold border-b border-[#e3e6f0]">
                            <th class="py-2 px-3">Tgl SJ → Input</th>
                            <th class="py-2 px-3">No. SJ</th>
                            <th class="py-2 px-3">Customer</th>
                            <th class="py-2 px-3">Part</th>
                            <th class="py-2 px-3 text-right">Qty SJ / Aktual</th>
                            <th class="py-2 px-3">Jenis / PIC</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($erpIncoming as $ei)
                            <tr class="border-b border-[#e3e6f0]">
                                <td class="py-1.5 px-3 font-mono">{{ $ei->tgl_sj_customer }} → {{ $ei->tgl_input }}</td>
                                <td class="py-1.5 px-3 font-mono font-bold text-[#4e73df]">{{ $ei->no_sj_customer }}</td>
                                <td class="py-1.5 px-3 font-bold">{{ $ei->cus_code }}</td>
                                <td class="py-1.5 px-3">{{ $ei->partname }}</td>
                                <td class="py-1.5 px-3 text-right font-mono">{{ $ei->qty_sj }} / <b>{{ $ei->qty_aktual }}</b> {{ $ei->tipe_qty }}</td>
                                <td class="py-1.5 px-3">{{ $ei->jenis_part }} · {{ $ei->pic }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="6" class="py-8 text-center text-slate-400">Tidak ada data.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    @endif
</div>
@endsection
