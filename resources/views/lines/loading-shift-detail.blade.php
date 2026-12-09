@extends('layouts.erp')

@section('title', 'Data Loading '.$shift->leader_name.' ('.$shift->shift_date->format('Y-m-d').') — '.$profile['display'])

@section('content')
@php
    $slug = $profile['slug'];
@endphp

<div class="space-y-4">
    {{-- Top Breadcrumb & 6-Line Switcher --}}
    <div class="bg-white rounded-xl border border-[#e3e6f0] shadow-2xs px-4 py-3 flex flex-wrap items-center justify-between gap-2 text-xs">
        <div class="flex items-center gap-1.5 flex-wrap text-slate-500">
            <a href="{{ route('line.home', ['line' => $slug, 'month' => $shift->shift_date->month, 'year' => $shift->shift_date->year]) }}" class="text-[#4e73df] font-bold hover:underline">Home</a>
            <span>/</span>
            <a href="{{ route('loading.shifts', ['line' => $slug, 'month' => $shift->shift_date->month, 'year' => $shift->shift_date->year]) }}" class="text-[#4e73df] font-bold hover:underline">Data Shift</a>
            <span>/</span>
            <span class="font-extrabold text-slate-800">Data Loading "{{ $shift->leader_name }}" pada {{ $shift->shift_date->format('Y-m-d') }}</span>
            <span class="ml-1 px-2 py-0.5 rounded bg-blue-50 text-[#4e73df] border border-blue-200 font-mono text-[10px] font-bold">{{ $profile['display'] }} • {{ $shift->shift_code }}</span>
        </div>

        <a href="{{ route('loading.shifts', ['line' => $slug, 'month' => $shift->shift_date->month, 'year' => $shift->shift_date->year]) }}"
            class="px-3 py-1.5 rounded-lg bg-[#f8f9fc] hover:bg-blue-50 text-[#4e73df] border border-[#d1d3e2] font-bold flex items-center gap-1">
            <i data-lucide="arrow-left" class="w-3.5 h-3.5"></i> Kembali ke Data Shift
        </a>
    </div>

    <div class="flex flex-col sm:flex-row gap-4 items-start">
        @include('lines._sidebar', [
            'profile' => $profile,
            'modules' => $modules,
            'activeMenuKey' => 'loading-detail',
            'month' => $shift->shift_date->month,
            'year' => $shift->shift_date->year,
        ])

        <div class="flex-1 min-w-0 w-full space-y-4">
            {{-- 5 Material Category Tabs (Exact Match: Raw, Trial, Replatting, Striping, Striping Buffing) --}}
            <div class="flex flex-wrap items-center gap-2">
                @foreach($materialTypes as $mType)
                    <a href="{{ route('loading.shift.show', ['line' => $slug, 'shift' => $shift->id, 'type' => $mType]) }}"
                        class="px-4 py-1.5 rounded-full text-xs font-extrabold border transition {{ $activeType === $mType ? 'bg-[#1d4ed8] text-white border-[#1d4ed8] shadow-xs' : 'bg-white text-slate-600 border-[#d1d3e2] hover:border-[#4e73df] hover:text-[#4e73df]' }}">
                        {{ $mType }}
                    </a>
                @endforeach
            </div>

            {{-- Summary Matrix Card (Exact Structure from Screenshot 3) --}}
            <div class="bg-white rounded-xl border border-[#e3e6f0] shadow-2xs p-4 overflow-x-auto">
                <table class="w-full text-left border-collapse text-xs border border-[#e3e6f0]">
                    <thead>
                        <tr class="bg-[#f8f9fc] text-slate-600 font-bold border-b border-[#e3e6f0]">
                            <th rowspan="2" colspan="2" class="py-2 px-3 border-r border-[#e3e6f0]"></th>
                            <th rowspan="2" class="py-2 px-3 border-r border-[#e3e6f0] text-center">Target</th>
                            <th rowspan="2" class="py-2 px-3 border-r border-[#e3e6f0] text-center">Hasil Loading</th>
                            <th rowspan="2" class="py-2 px-3 border-r border-[#e3e6f0] text-center">Hasil Unloading</th>
                            <th rowspan="2" class="py-2 px-3 border-r border-[#e3e6f0] text-center">Hasil Loading (%)</th>
                            <th colspan="2" class="py-2 px-3 text-center border-b border-[#e3e6f0]">Rata-rata DM/Hanger</th>
                        </tr>
                        <tr class="bg-[#f8f9fc] text-slate-600 font-bold border-b border-[#e3e6f0]">
                            <th class="py-1.5 px-3 border-r border-[#e3e6f0] text-center">Target</th>
                            <th class="py-1.5 px-3 text-center">Hasil Loading</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-[#e3e6f0] text-slate-700 font-mono">
                        <tr>
                            <td rowspan="2" class="py-2 px-3 border-r border-[#e3e6f0] font-sans font-bold text-slate-600">Total</td>
                            <td class="py-2 px-3 border-r border-[#e3e6f0] font-sans font-bold text-slate-700">HANGER</td>
                            <td class="py-2 px-3 border-r border-[#e3e6f0] text-right">{{ number_format($matrix['target_hgr'], 0, ',', '.') }}</td>
                            <td class="py-2 px-3 border-r border-[#e3e6f0] text-right font-bold text-[#4e73df]">{{ number_format($matrix['load_hgr'], 0, ',', '.') }}</td>
                            <td class="py-2 px-3 border-r border-[#e3e6f0] text-right">{{ number_format($matrix['unload_hgr'], 0, ',', '.') }}</td>
                            <td class="py-2 px-3 border-r border-[#e3e6f0] text-right font-bold {{ $matrix['load_hgr_pct'] >= 100 ? 'text-emerald-700' : 'text-amber-700' }}">{{ number_format($matrix['load_hgr_pct'], 1, ',', '.') }} %</td>
                            <td rowspan="2" class="py-2 px-3 border-r border-[#e3e6f0] text-center">{{ number_format($matrix['avg_dm_hgr_target'], 2, ',', '.') }}</td>
                            <td rowspan="2" class="py-2 px-3 text-center font-bold text-slate-900">{{ number_format($matrix['avg_dm_hgr_actual'], 0, ',', '.') }}</td>
                        </tr>
                        <tr>
                            <td class="py-2 px-3 border-r border-[#e3e6f0] font-sans font-bold text-slate-700">DM</td>
                            <td class="py-2 px-3 border-r border-[#e3e6f0] text-right">{{ number_format($matrix['target_dm'], 2, ',', '.') }}</td>
                            <td class="py-2 px-3 border-r border-[#e3e6f0] text-right font-bold text-[#4e73df]">{{ number_format($matrix['load_dm'], 2, ',', '.') }}</td>
                            <td class="py-2 px-3 border-r border-[#e3e6f0] text-right">{{ number_format($matrix['unload_dm'], 2, ',', '.') }}</td>
                            <td class="py-2 px-3 border-r border-[#e3e6f0] text-right font-bold {{ $matrix['load_dm_pct'] >= 100 ? 'text-emerald-700' : 'text-amber-700' }}">{{ number_format($matrix['load_dm_pct'], 1, ',', '.') }} %</td>
                        </tr>
                        <tr class="bg-[#f8f9fc]">
                            <td colspan="8" class="py-1.5 px-3 text-center font-sans font-bold text-slate-600">Hasil Inspeksi (DM)</td>
                        </tr>
                        <tr class="bg-slate-50/70 font-sans font-semibold text-slate-600">
                            <td colspan="2" class="py-1.5 px-3 border-r border-[#e3e6f0]">Total Inspeksi</td>
                            <td colspan="2" class="py-1.5 px-3 border-r border-[#e3e6f0]">Inspeksi OKE</td>
                            <td colspan="2" class="py-1.5 px-3 border-r border-[#e3e6f0]">Inspeksi NG</td>
                            <td colspan="2" class="py-1.5 px-3">% NG</td>
                        </tr>
                        <tr>
                            <td colspan="2" class="py-2 px-3 border-r border-[#e3e6f0] font-bold">{{ number_format($matrix['insp_total'], 2, ',', '.') }}</td>
                            <td colspan="2" class="py-2 px-3 border-r border-[#e3e6f0] text-emerald-700 font-bold">{{ number_format($matrix['insp_ok'], 2, ',', '.') }}</td>
                            <td colspan="2" class="py-2 px-3 border-r border-[#e3e6f0] text-rose-700 font-bold">{{ number_format($matrix['insp_ng'], 2, ',', '.') }}</td>
                            <td colspan="2" class="py-2 px-3 font-extrabold {{ $matrix['ng_pct'] > 1.0 ? 'text-rose-700' : 'text-emerald-700' }}">{{ number_format($matrix['ng_pct'], 2, ',', '.') }} %</td>
                        </tr>
                    </tbody>
                </table>
            </div>

            {{-- % Planning VS Realisasi Dual Bar (Exact Match: Green 72% vs Red 28%) --}}
            <div class="bg-white rounded-xl border border-[#e3e6f0] shadow-2xs p-4 space-y-2">
                <div class="text-center text-xs font-extrabold text-slate-700">% Planning VS Realisasi</div>
                <div class="w-full h-6 rounded-md overflow-hidden flex font-mono text-[11px] font-extrabold text-white shadow-inner">
                    <div class="bg-[#1cc88a] flex items-center justify-center transition-all" style="width: {{ min(100, max(0, $shift->planning_match_pct)) }}%" title="Sesuai Planning">
                        {{ number_format($shift->planning_match_pct, 0) }} %
                    </div>
                    <div class="bg-[#e74a3b] flex items-center justify-center transition-all" style="width: {{ min(100, max(0, $shift->unplanned_pct)) }}%" title="Loading Tidak Diplanning">
                        {{ number_format($shift->unplanned_pct, 0) }} %
                    </div>
                </div>
                <div class="flex items-center justify-between text-[10.5px] text-slate-500">
                    <span><b class="text-[#1cc88a]">■</b> Sesuai Planning CSO ({{ number_format($shift->planning_match_pct, 0) }}%)</span>
                    <span><b class="text-[#e74a3b]">■</b> Tidak Diplanning / Penyesuaian Customer ({{ number_format($shift->unplanned_pct, 0) }}%)</span>
                </div>
            </div>

            {{-- Breakdown By Warna Table (Exact Match to Screenshot 3) --}}
            <div class="bg-white rounded-xl border border-[#e3e6f0] shadow-2xs p-4 space-y-3">
                <div class="overflow-x-auto">
                    <table class="w-full text-left border-collapse text-xs border border-[#e3e6f0]">
                        <thead>
                            <tr class="bg-[#f8f9fc] text-slate-600 font-bold border-b border-[#e3e6f0]">
                                <th class="py-2.5 px-3 border-r border-[#e3e6f0]">No</th>
                                <th class="py-2.5 px-3 border-r border-[#e3e6f0]">Warna</th>
                                <th class="py-2.5 px-3 border-r border-[#e3e6f0] text-right">Jumlah Hanger</th>
                                <th class="py-2.5 px-3 border-r border-[#e3e6f0] text-right">Qty (Pcs)</th>
                                <th class="py-2.5 px-3 border-r border-[#e3e6f0] text-right">Luas (dm)</th>
                                <th class="py-2.5 px-3 border-r border-[#e3e6f0] text-right">Mikron</th>
                                <th class="py-2.5 px-3 text-center">Aksi</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-[#e3e6f0] text-slate-700">
                            @forelse($colorRows as $cIdx => $cr)
                                <tr class="hover:bg-[#f8f9fc]">
                                    <td class="py-2.5 px-3 border-r border-[#e3e6f0] font-mono">{{ $cIdx + 1 }}</td>
                                    <td class="py-2.5 px-3 border-r border-[#e3e6f0] font-bold text-slate-800">{{ $cr['warna'] }}</td>
                                    <td class="py-2.5 px-3 border-r border-[#e3e6f0] text-right font-mono">{{ number_format($cr['hanger'], 0, ',', '.') }}</td>
                                    <td class="py-2.5 px-3 border-r border-[#e3e6f0] text-right font-mono">{{ number_format($cr['qty'], 0, ',', '.') }}</td>
                                    <td class="py-2.5 px-3 border-r border-[#e3e6f0] text-right font-mono">{{ number_format($cr['luas'], 2, ',', '.') }}</td>
                                    <td class="py-2.5 px-3 border-r border-[#e3e6f0] text-right font-mono">{{ number_format($cr['mikron'], 2, ',', '.') }}</td>
                                    <td class="py-2.5 px-3 text-center">
                                        <a href="{{ route('loading.shift.items', ['line' => $slug, 'shift_id' => $shift->id, 'type' => $activeType, 'warna' => $cr['warna']]) }}"
                                            class="inline-flex items-center gap-1 px-2.5 py-1 rounded-md border border-[#4e73df] text-[#4e73df] hover:bg-blue-50 text-[11px] font-bold transition">
                                            <i data-lucide="eye" class="w-3.5 h-3.5"></i> Selengkapnya
                                        </a>
                                    </td>
                                </tr>
                            @empty
                                <tr><td colspan="7" class="py-5 text-center text-slate-400">Belum ada item untuk kategori {{ $activeType }} pada shift ini.</td></tr>
                            @endforelse
                        </tbody>
                        <tfoot>
                            <tr class="bg-[#f8f9fc] font-extrabold text-slate-900 border-t-2 border-[#d1d3e2]">
                                <td colspan="2" class="py-2.5 px-3 border-r border-[#e3e6f0]">Total</td>
                                <td class="py-2.5 px-3 border-r border-[#e3e6f0] text-right font-mono">{{ number_format($totals['hanger'], 0, ',', '.') }}</td>
                                <td class="py-2.5 px-3 border-r border-[#e3e6f0] text-right font-mono">{{ number_format($totals['qty'], 0, ',', '.') }}</td>
                                <td class="py-2.5 px-3 border-r border-[#e3e6f0] text-right font-mono">{{ number_format($totals['luas'], 2, ',', '.') }}</td>
                                <td class="py-2.5 px-3 border-r border-[#e3e6f0] text-right font-mono">{{ number_format($totals['mikron'], 2, ',', '.') }}</td>
                                <td class="py-2.5 px-3"></td>
                            </tr>
                        </tfoot>
                    </table>
                </div>

                <div>
                    <a href="{{ route('loading.shift.items', ['line' => $slug, 'shift_id' => $shift->id]) }}"
                        class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-lg border border-[#4e73df] text-[#4e73df] hover:bg-[#4e73df] hover:text-white text-xs font-extrabold transition">
                        <i data-lucide="eye" class="w-4 h-4"></i> Lihat Semua Hasil Loading
                    </a>
                </div>
            </div>

            {{-- Catatan Loading & Catatan Inspeksi (Editable!) --}}
            <form method="POST" action="{{ route('loading.shift.notes', ['line' => $slug, 'shift' => $shift->id]) }}" class="grid grid-cols-1 md:grid-cols-2 gap-4">
                @csrf
                <div class="bg-white rounded-xl border border-[#e3e6f0] shadow-2xs overflow-hidden">
                    <div class="px-4 py-2.5 bg-[#f8f9fc] border-b border-[#e3e6f0] text-xs font-bold text-slate-700">Catatan Loading</div>
                    <div class="p-3.5">
                        <textarea name="catatan_loading" rows="2" placeholder="Tidak Ada Catatan" class="w-full px-3 py-2 border border-[#d1d3e2] rounded-lg text-xs text-slate-700 focus:outline-none focus:border-[#4e73df]">{{ $shift->catatan_loading }}</textarea>
                    </div>
                </div>
                <div class="bg-white rounded-xl border border-[#e3e6f0] shadow-2xs overflow-hidden">
                    <div class="px-4 py-2.5 bg-[#f8f9fc] border-b border-[#e3e6f0] flex items-center justify-between">
                        <span class="text-xs font-bold text-slate-700">Catatan Inspeksi</span>
                        <button type="submit" class="px-2.5 py-1 rounded btn-epindo-green text-[10.5px] font-bold">Simpan Catatan</button>
                    </div>
                    <div class="p-3.5">
                        <textarea name="catatan_inspeksi" rows="2" placeholder="Tidak Ada Catatan" class="w-full px-3 py-2 border border-[#d1d3e2] rounded-lg text-xs text-slate-700 focus:outline-none focus:border-[#4e73df]">{{ $shift->catatan_inspeksi }}</textarea>
                    </div>
                </div>
            </form>
        </div>
    </div>
</div>
@endsection
