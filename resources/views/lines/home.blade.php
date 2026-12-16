@extends('layouts.erp')

@section('title', 'Line '.$ws['profile']['display'].' — '.$ws['profile']['name'].' | EPINDO')

@section('content')
@php
    $prof = $ws['profile'];
    $mod = $ws['active_module'];
    $ln = $ws['line_oee'];
    $rec = $ws['recommendation'];
    $apis = $ws['apis'];
    $qcpc = $rec['quality_qcpc'] ?? null;
    $perfProb = $rec['performance_problem'] ?? null;
    $monthsList = [
        1 => 'Januari', 2 => 'Februari', 3 => 'Maret', 4 => 'April',
        5 => 'Mei', 6 => 'Juni', 7 => 'Juli', 8 => 'Agustus',
        9 => 'September', 10 => 'Oktober', 11 => 'November', 12 => 'Desember',
    ];
    $activeModMeta = collect($ws['modules'])->firstWhere('key', $mod) ?? $ws['modules'][0];
    $chartBoot = [
        'line' => $prof['code'],
        'display' => $prof['display'],
        'year' => $ws['year'],
        'month' => $ws['month'],
        'module' => $mod,
        'history' => $ws['history_12'],
        'material_hanger' => $ws['material_hanger_chart'] ?? null,
        'scorecard' => [
            ['label' => 'OEE', 'val' => (float) ($ln['oee'] ?? 0), 'color' => '#4e73df'],
            ['label' => 'Availability', 'val' => (float) ($ln['availability'] ?? 0), 'color' => '#1cc88a'],
            ['label' => 'Performance', 'val' => (float) ($ln['performance'] ?? 0), 'color' => '#36b9cc'],
            ['label' => 'Quality', 'val' => (float) ($ln['quality'] ?? 0), 'color' => '#f6c23e'],
            ['label' => 'Incoming Cust', 'val' => min(100, (float) ($apis['incoming']['incoming_pct'] ?? 0)), 'color' => '#0891b2'],
            ['label' => 'QCPC Total', 'val' => (float) ($qcpc['overall_compliance_pct'] ?? 0), 'color' => '#e74a3b'],
            ['label' => 'Jig Ready', 'val' => (float) ($apis['jig']['ready_pct'] ?? 100), 'color' => '#f97316'],
            ['label' => 'Manpower', 'val' => min(100, (float) ($apis['manpower']['attendance_ratio_pct'] ?? 100)), 'color' => '#14b8a6'],
        ],
    ];
@endphp

<div class="space-y-4" id="line-workspace-root">
    {{-- =================================================================== --}}
    {{-- TOP BAR: BACK TO PORTAL + 6-LINE SWITCHER + FILTER BULAN/TAHUN      --}}
    {{-- =================================================================== --}}
    <div class="bg-white rounded-xl border border-[#e3e6f0] shadow-2xs overflow-hidden">
        <div class="px-4 py-3 bg-[#f8f9fc] border-b border-[#e3e6f0] flex flex-wrap items-center justify-between gap-3">
            <div class="flex items-center gap-2 flex-wrap">
                <a href="{{ route('manager.home-spv', ['month' => $ws['month']]) }}"
                    class="px-2.5 py-1.5 rounded-lg bg-white hover:bg-blue-50 text-[#4e73df] border border-[#d1d3e2] text-xs font-bold flex items-center gap-1 transition">
                    <i data-lucide="arrow-left" class="w-3.5 h-3.5"></i> Portal Manager
                </a>
                <span class="text-slate-300">|</span>
                <span class="text-[11px] font-bold text-slate-500">Pilih Line:</span>
                @foreach($ws['all_lines'] as $lCode => $lProf)
                    <a href="{{ route('line.home', ['line' => $lProf['slug'], 'month' => $ws['month'], 'year' => $ws['year'], 'module' => $mod]) }}"
                        class="px-2.5 py-1 rounded-md text-xs font-extrabold border transition {{ $lCode === $prof['code'] ? 'bg-[#4e73df] text-white border-[#4e73df] shadow-xs' : 'bg-white text-slate-600 border-[#d1d3e2] hover:border-[#4e73df] hover:text-[#4e73df]' }}">
                        {{ $lProf['display'] }}
                    </a>
                @endforeach
            </div>

            <div class="flex items-center gap-2">
                <button type="button" onclick="askEpiAboutThisLine()"
                    class="px-3 py-1.5 rounded-lg bg-blue-50 hover:bg-blue-100 text-[#4e73df] border border-blue-200 text-xs font-extrabold flex items-center gap-1.5 transition">
                    <i data-lucide="mic" class="w-3.5 h-3.5"></i> Tanya EPI ({{ $prof['display'] }})
                </button>
                <a href="{{ route('surat-perintaan-perbaikan.index', ['line' => $prof['code'], 'oee_month' => $ws['month']]) }}"
                    class="px-3 py-1.5 rounded-lg btn-epindo-blue text-xs font-bold flex items-center gap-1">
                    Dashboard OEE &amp; SPP →
                </a>
            </div>
        </div>

        {{-- Exact Filter Bar matching /home/pz6: Bulan + Tahun + Green Tampilkan Button --}}
        <form method="GET" action="{{ route('line.home', ['line' => $prof['slug']]) }}" class="px-4 py-3 grid grid-cols-1 sm:grid-cols-12 gap-3 items-end">
            <input type="hidden" name="module" value="{{ $mod }}">
            <div class="sm:col-span-5">
                <label class="block text-[11px] font-bold text-slate-600 mb-1">Bulan</label>
                <select name="month" class="w-full px-3 py-2 bg-white border border-[#d1d3e2] rounded-lg text-xs font-semibold text-slate-700 focus:outline-none focus:border-[#4e73df]">
                    @foreach($monthsList as $mNum => $mLabel)
                        <option value="{{ $mNum }}" @selected($ws['month'] === $mNum)>{{ $mLabel }}</option>
                    @endforeach
                </select>
            </div>
            <div class="sm:col-span-5">
                <label class="block text-[11px] font-bold text-slate-600 mb-1">Tahun</label>
                <select name="year" class="w-full px-3 py-2 bg-white border border-[#d1d3e2] rounded-lg text-xs font-semibold text-slate-700 focus:outline-none focus:border-[#4e73df]">
                    @foreach([2025, 2026, 2027] as $yr)
                        <option value="{{ $yr }}" @selected($ws['year'] === $yr)>{{ $yr }}</option>
                    @endforeach
                </select>
            </div>
            <div class="sm:col-span-2">
                <button type="submit" class="w-full px-4 py-2 btn-epindo-green rounded-lg text-xs font-extrabold flex items-center justify-center gap-1.5 shadow-xs transition">
                    <i data-lucide="search" class="w-3.5 h-3.5"></i> Tampilkan
                </button>
            </div>
        </form>
    </div>

    {{-- =================================================================== --}}
    {{-- MAIN WORKSPACE: LEFT 19-MODULE LINE MENU + RIGHT LIVE CONTENT       --}}
    {{-- =================================================================== --}}
    <div class="flex flex-col sm:flex-row gap-4 items-start">
        {{-- LEFT: DEDICATED 19-MODULE ROYAL BLUE LINE SIDEBAR (with Expandable Loading Sub-Menu) --}}
        @include('lines._sidebar', [
            'profile' => $prof,
            'modules' => $ws['modules'],
            'activeMenuKey' => $mod,
            'month' => $ws['month'],
            'year' => $ws['year'],
        ])

        {{-- RIGHT: LINE HERO + ACTIVE MODULE WORKSPACE --}}
        <div class="flex-1 min-w-0 w-full space-y-4">
            {{-- Line Header Strip --}}
            <div class="rounded-xl bg-gradient-to-r {{ $prof['gradient'] }} text-white p-4 sm:p-5 shadow-sm">
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <div>
                        <div class="text-[10px] font-mono uppercase tracking-widest text-white/80 font-bold">
                            {{ $prof['qcpc_doc'] }} • {{ $ws['month_name'] }} {{ $ws['year'] }}
                        </div>
                        <h1 class="text-lg sm:text-xl font-extrabold flex items-center gap-2 mt-0.5">
                            <span>{{ $prof['name'] }} ({{ $prof['display'] }})</span>
                            <span class="px-2 py-0.5 rounded-md bg-white/20 text-[11px] font-bold">{{ $activeModMeta['label'] }}</span>
                        </h1>
                        <p class="text-xs text-white/85 mt-0.5">{{ $prof['process'] }}</p>
                    </div>

                    <div class="grid grid-cols-4 gap-2 text-center">
                        <div class="px-3 py-1.5 rounded-lg bg-white/15 backdrop-blur-xs">
                            <div class="text-[9px] uppercase text-white/80 font-bold">OEE</div>
                            <div class="text-base font-extrabold font-mono">{{ number_format((float) ($ln['oee'] ?? 0), 1) }}%</div>
                        </div>
                        <div class="px-3 py-1.5 rounded-lg bg-white/15 backdrop-blur-xs">
                            <div class="text-[9px] uppercase text-white/80 font-bold">Incoming</div>
                            <div class="text-base font-extrabold font-mono">{{ number_format((float) ($apis['incoming']['incoming_pct'] ?? 0), 0) }}%</div>
                        </div>
                        <div class="px-3 py-1.5 rounded-lg bg-white/15 backdrop-blur-xs">
                            <div class="text-[9px] uppercase text-white/80 font-bold">QCPC</div>
                            <div class="text-base font-extrabold font-mono">{{ number_format((float) ($qcpc['overall_compliance_pct'] ?? 0), 1) }}%</div>
                        </div>
                        <div class="px-3 py-1.5 rounded-lg bg-white/15 backdrop-blur-xs">
                            <div class="text-[9px] uppercase text-white/80 font-bold">NG %</div>
                            <div class="text-base font-extrabold font-mono">{{ $ln['ng_actual'] !== null ? number_format((float) $ln['ng_actual'], 2).'%' : '-' }}</div>
                        </div>
                    </div>
                </div>
            </div>

            {{-- =========================================================== --}}
            {{-- DYNAMIC MODULE PANELS (ALL 19 MODULES + OVERVIEW)           --}}
            {{-- =========================================================== --}}

            @if($mod === 'overview')
                {{-- 4 KPI Cards --}}
                <div class="grid grid-cols-2 lg:grid-cols-4 gap-3">
                    <div class="bg-white rounded-xl border border-[#e3e6f0] border-l-4 border-l-[#1cc88a] p-3.5">
                        <div class="text-[10px] font-bold uppercase text-slate-500">Availability</div>
                        <div class="text-xl font-extrabold font-mono text-slate-800 mt-0.5">{{ number_format((float) $ln['availability'], 1) }}%</div>
                        <div class="text-[10px] text-slate-500 mt-0.5">Downtime {{ $ln['downtime_hours'] }}j • {{ $ws['overdue_orders_count'] }} SPP Overdue</div>
                    </div>
                    <div class="bg-white rounded-xl border border-[#e3e6f0] border-l-4 border-l-[#36b9cc] p-3.5">
                        <div class="text-[10px] font-bold uppercase text-slate-500">Performance</div>
                        <div class="text-xl font-extrabold font-mono text-slate-800 mt-0.5">{{ number_format((float) $ln['performance'], 1) }}%</div>
                        <div class="text-[10px] text-slate-500 mt-0.5">Aktual {{ $ln['prod_actual'] ?? '-' }} / Tgt {{ $ln['prod_target'] ?? '-' }} DM2/MH</div>
                    </div>
                    <div class="bg-white rounded-xl border border-[#e3e6f0] border-l-4 border-l-[#f6c23e] p-3.5">
                        <div class="text-[10px] font-bold uppercase text-slate-500">Quality (QCPC)</div>
                        <div class="text-xl font-extrabold font-mono text-slate-800 mt-0.5">{{ number_format((float) $ln['quality'], 2) }}%</div>
                        <div class="text-[10px] text-slate-500 mt-0.5">Kepatuhan QCPC {{ number_format((float) ($qcpc['overall_compliance_pct'] ?? 0), 1) }}%</div>
                    </div>
                    <div class="bg-white rounded-xl border border-[#e3e6f0] border-l-4 border-l-[#4e73df] p-3.5">
                        <div class="text-[10px] font-bold uppercase text-slate-500">Jig &amp; Manpower</div>
                        <div class="text-xl font-extrabold font-mono text-slate-800 mt-0.5">{{ $apis['jig']['jig_ready'] ?? 0 }}/{{ $apis['jig']['jig_total'] ?? 0 }}</div>
                        <div class="text-[10px] text-slate-500 mt-0.5">MP {{ $apis['manpower']['mp_actual_avg'] ?? '-' }}/{{ $apis['manpower']['mp_standard'] ?? '-' }} Org • {{ $apis['jig']['parts_mapped'] ?? 0 }} Part</div>
                    </div>
                </div>

                {{-- Communicative Performance & QCPC Box --}}
                @if($perfProb)
                    <div class="bg-white rounded-xl border border-[#e3e6f0] p-4 space-y-2">
                        <div class="flex flex-wrap items-center justify-between gap-2">
                            <span class="text-xs font-extrabold text-slate-800">Diagnosa Komunikatif Line {{ $prof['display'] }}</span>
                            <span class="px-2.5 py-0.5 rounded border text-[10.5px] font-bold {{ $perfProb['badge'] }}">{{ $perfProb['label'] }}</span>
                        </div>
                        <p class="text-xs text-slate-600 leading-relaxed">{{ $rec['diagnosis'] ?? '' }}</p>
                        @if(!empty($rec['actions'][0]))
                            <div class="p-2.5 rounded-lg bg-emerald-50 border border-emerald-200 text-xs">
                                <b class="text-emerald-800">Aksi Prioritas:</b> {{ $rec['actions'][0]['title'] }} — <span class="text-slate-600">{{ $rec['actions'][0]['detail'] }}</span>
                            </div>
                        @endif
                    </div>
                @endif

                {{-- 12-Month Trend Chart --}}
                <div class="bg-white rounded-xl border border-[#e3e6f0] p-4">
                    <div class="flex items-center justify-between mb-2">
                        <h3 class="text-xs font-extrabold text-[#4e73df]">Tren 12 Bulan Line {{ $prof['display'] }} ({{ $ws['year'] }}) — Produktivitas, Incoming Customer &amp; QCPC</h3>
                        <a href="{{ route('line.home', ['line' => $prof['slug'], 'month' => $ws['month'], 'year' => $ws['year'], 'module' => 'history-forecast']) }}" class="text-[11px] font-bold text-[#4e73df] hover:underline">Lihat Tabel 12 Bulan →</a>
                    </div>
                    <div class="h-[250px] relative"><canvas id="line-12m-chart"></canvas></div>
                </div>

                {{-- Grafik Material (Hanger) Harian --}}
                @php $mhc = $ws['material_hanger_chart'] ?? null; @endphp
                <div class="bg-white rounded-xl border border-[#e3e6f0] p-4">
                    <div class="flex flex-wrap items-center justify-between gap-2 mb-3">
                        <h3 class="text-sm font-bold text-slate-600">Grafik Material (Hanger)</h3>
                        <div class="text-xs font-semibold text-slate-500">
                            Stok Bulan Lalu : <span class="font-extrabold text-slate-700 font-mono">{{ number_format((int) ($mhc['prev_month_stock_hanger'] ?? 0), 0, ',', '.') }}</span> (Hanger)
                        </div>
                    </div>
                    <div class="h-[250px] relative"><canvas id="line-material-hanger-chart"></canvas></div>
                </div>

                {{-- Quick Shortcut Cards to Key Line Modules --}}
                <div class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-5 gap-2.5">
                    @foreach(array_slice($ws['modules'], 1) as $qm)
                        <a href="{{ $qm['key'] === 'loading' ? route('loading.shifts', ['line' => $prof['slug'], 'month' => $ws['month'], 'year' => $ws['year']]) : route('line.home', ['line' => $prof['slug'], 'month' => $ws['month'], 'year' => $ws['year'], 'module' => $qm['key']]) }}"
                            class="p-3 rounded-xl bg-white border border-[#e3e6f0] hover:border-[#4e73df] hover:shadow-sm flex items-center gap-2.5 transition">
                            <div class="w-8 h-8 rounded-lg bg-blue-50 text-[#4e73df] flex items-center justify-center shrink-0">
                                <i data-lucide="{{ $qm['icon'] }}" class="w-4 h-4"></i>
                            </div>
                            <span class="text-xs font-bold text-slate-700 truncate">{{ $qm['label'] }}</span>
                        </a>
                    @endforeach
                </div>

            @elseif(in_array($mod, ['chemical', 'lab'], true))
                <div class="bg-white rounded-xl border border-[#e3e6f0] p-4 space-y-4">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <div>
                            <h2 class="text-sm font-extrabold text-[#4e73df]">{{ $mod === 'chemical' ? 'Kontrol Chemical & Dosing' : 'Hasil Analisa Laboratorium (Titrasi)' }} — Line {{ $prof['display'] }}</h2>
                            <p class="text-xs text-slate-500">Data kepatuhan konsentrasi larutan terhadap batas QCPC {{ $prof['qcpc_doc'] }} ({{ $ws['month_name'] }} {{ $ws['year'] }}).</p>
                        </div>
                        <a href="{{ route('api.v1.epindo.qcpc-chemical', ['line' => $prof['code'], 'month' => $ws['month'], 'year' => $ws['year']]) }}" target="_blank" class="px-2.5 py-1 rounded bg-slate-100 text-xs font-mono font-bold text-[#4e73df]">JSON API Chemical ↗</a>
                    </div>

                    <div class="grid grid-cols-2 sm:grid-cols-4 gap-3">
                        <div class="p-3 rounded-lg bg-[#f8f9fc] border border-[#e3e6f0]"><div class="text-[10px] text-slate-500 font-bold">Total Titrasi Lab</div><div class="text-xl font-extrabold font-mono">{{ $apis['qcpc_chemical']['chem_checks'] ?? 0 }}</div></div>
                        <div class="p-3 rounded-lg bg-emerald-50 border border-emerald-200"><div class="text-[10px] text-emerald-700 font-bold">Sesuai Standar QCPC</div><div class="text-xl font-extrabold font-mono text-emerald-800">{{ $apis['qcpc_chemical']['chem_ok'] ?? 0 }}</div></div>
                        <div class="p-3 rounded-lg bg-rose-50 border border-rose-200"><div class="text-[10px] text-rose-700 font-bold">Out-of-Spec (OOS)</div><div class="text-xl font-extrabold font-mono text-rose-800">{{ $apis['qcpc_chemical']['chem_oos'] ?? 0 }}</div></div>
                        <div class="p-3 rounded-lg bg-blue-50 border border-blue-200"><div class="text-[10px] text-[#4e73df] font-bold">Kepatuhan Chemical</div><div class="text-xl font-extrabold font-mono text-[#4e73df]">{{ number_format((float) ($apis['qcpc_chemical']['compliance_pct'] ?? 0), 1) }}%</div></div>
                    </div>

                    @if(!empty($qcpc['top_violations']))
                        <div class="overflow-x-auto">
                            <table class="w-full text-left border-collapse text-xs border border-[#e3e6f0]">
                                <thead><tr class="bg-[#f8f9fc] text-slate-600 font-bold border-b border-[#e3e6f0]"><th class="py-2 px-3">Kategori</th><th class="py-2 px-3">Proses / Bak</th><th class="py-2 px-3">Parameter Chemical / pH</th><th class="py-2 px-3">Standar QCPC</th><th class="py-2 px-3">Aktual / OOS</th><th class="py-2 px-3">Dampak Kualitas</th></tr></thead>
                                <tbody class="divide-y divide-[#e3e6f0]">
                                    @foreach($qcpc['top_violations'] as $v)
                                        <tr>
                                            <td class="py-2 px-3 font-bold">{{ $v['category'] }}</td>
                                            <td class="py-2 px-3">{{ $v['process'] }}</td>
                                            <td class="py-2 px-3 font-bold text-slate-800">{{ $v['parameter'] }}</td>
                                            <td class="py-2 px-3 font-mono">{{ $v['standard'] }}</td>
                                            <td class="py-2 px-3 font-mono font-bold text-rose-700">{{ $v['actual'] }} ({{ $v['oos'] }}/{{ $v['total'] }})</td>
                                            <td class="py-2 px-3 text-slate-600">{{ $v['impact'] }}</td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    @endif

                    @if($mod === 'chemical' && ! empty($ws['chemical_data']))
                        @php $cd = $ws['chemical_data']; $an = $cd['analysis'] ?? []; @endphp
                        {{-- Analisa & Saran --}}
                        @if(! empty($an['suggestions']))
                            <div class="p-3 rounded-xl border {{ ($an['over_usage_count'] ?? 0) > 0 || ($an['oos_count'] ?? 0) > 0 ? 'bg-amber-50 border-amber-300' : 'bg-emerald-50 border-emerald-200' }} space-y-1.5">
                                <div class="text-xs font-extrabold text-slate-800">Analisa &amp; Saran Pengendalian Chemical — Line {{ $prof['display'] }}</div>
                                <ul class="list-disc list-inside text-[11px] text-slate-700 space-y-0.5">
                                    @foreach($an['suggestions'] as $sug)
                                        <li>{{ $sug }}</li>
                                    @endforeach
                                </ul>
                            </div>
                        @endif

                        {{-- Tabs Control Harian: Standar | Aktual | Ekstra | Maintenance | Summary --}}
                        <div class="pt-2 border-t border-[#e3e6f0] space-y-3">
                            <div class="flex flex-wrap items-center justify-between gap-2">
                                <div class="flex flex-wrap gap-1.5" id="chem-tabs">
                                    @foreach(['standar' => 'Standar', 'aktual' => 'Aktual', 'ekstra' => 'Ekstra', 'mtc' => 'Maintenance', 'summary' => 'Summary'] as $tk => $tl)
                                        <button type="button" onclick="showChemTab('{{ $tk }}')" data-chem-tab="{{ $tk }}"
                                            class="chem-tab-btn px-3 py-1 rounded-full text-xs font-bold transition {{ $tk === 'standar' ? 'bg-[#4e73df] text-white' : 'bg-slate-100 text-slate-700 hover:bg-slate-200' }}">
                                            {{ $tl }}
                                        </button>
                                    @endforeach
                                </div>
                                <input type="search" id="chem-search" placeholder="Cari proses / nama chemical..." class="w-full sm:w-60 px-3 py-1 border border-[#d1d3e2] rounded-md text-xs">
                            </div>

                            @foreach(['standar', 'aktual', 'ekstra', 'mtc'] as $tk)
                                <div id="chem-pane-{{ $tk }}" class="chem-pane {{ $tk === 'standar' ? '' : 'hidden' }} overflow-x-auto max-h-[460px] border border-[#e3e6f0] rounded-lg">
                                    <table class="w-full text-[10.5px]">
                                        <thead class="sticky top-0 bg-[#f8f9fc] z-10">
                                            <tr class="text-slate-600 font-bold border-b border-[#e3e6f0]">
                                                <th class="py-2 px-2 text-left min-w-[110px]">Proses</th>
                                                <th class="py-2 px-2 text-left min-w-[150px]">Chemical</th>
                                                @for($d = 1; $d <= ($cd['days'] ?? 31); $d++)
                                                    <th class="py-2 px-1 text-right min-w-[42px]">{{ sprintf('%02d', $d) }}</th>
                                                @endfor
                                                <th class="py-2 px-2 text-right bg-blue-50 min-w-[80px]">Akumulasi</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            @forelse($cd[$tk] as $cr)
                                                <tr class="border-b border-[#e3e6f0] hover:bg-slate-50 chem-row">
                                                    <td class="py-1.5 px-2 font-semibold">{{ $cr['proses'] }}</td>
                                                    <td class="py-1.5 px-2 font-bold text-slate-800">{{ $cr['chemical'] }}</td>
                                                    @for($d = 1; $d <= ($cd['days'] ?? 31); $d++)
                                                        <td class="py-1.5 px-1 text-right font-mono {{ ($cr['days'][$d] ?? 0) > 0 ? 'text-slate-800' : 'text-slate-300' }}">
                                                            {{ ($cr['days'][$d] ?? 0) > 0 ? number_format($cr['days'][$d], 2, ',', '.') : '0' }}
                                                        </td>
                                                    @endfor
                                                    <td class="py-1.5 px-2 text-right font-mono font-bold bg-blue-50/50 text-[#4e73df]">{{ number_format($cr['total'], 2, ',', '.') }} {{ $cr['unit'] }}</td>
                                                </tr>
                                            @empty
                                                <tr><td colspan="{{ ($cd['days'] ?? 31) + 3 }}" class="py-6 text-center text-slate-400">Tidak ada data {{ $tk }} untuk bulan ini.</td></tr>
                                            @endforelse
                                        </tbody>
                                    </table>
                                </div>
                            @endforeach

                            <div id="chem-pane-summary" class="chem-pane hidden overflow-x-auto max-h-[460px] border border-[#e3e6f0] rounded-lg">
                                <table class="w-full text-[11px]">
                                    <thead class="sticky top-0 bg-[#f8f9fc]">
                                        <tr class="text-slate-600 font-bold border-b border-[#e3e6f0]">
                                            <th class="py-2 px-2 text-left">Proses</th>
                                            <th class="py-2 px-2 text-left">Chemical</th>
                                            <th class="py-2 px-2 text-right">Standar</th>
                                            <th class="py-2 px-2 text-right">Aktual</th>
                                            <th class="py-2 px-2 text-right">Ekstra</th>
                                            <th class="py-2 px-2 text-right">Maintenance</th>
                                            <th class="py-2 px-2 text-right">Selisih (Akt+Eks - Std)</th>
                                            <th class="py-2 px-2 text-center">% vs Standar</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        @forelse($cd['summary'] as $sr)
                                            <tr class="border-b border-[#e3e6f0] hover:bg-slate-50 chem-row font-mono">
                                                <td class="py-1.5 px-2 font-sans">{{ $sr['proses'] }}</td>
                                                <td class="py-1.5 px-2 font-sans font-bold">{{ $sr['chemical'] }}</td>
                                                <td class="py-1.5 px-2 text-right">{{ number_format($sr['standar'], 2, ',', '.') }}</td>
                                                <td class="py-1.5 px-2 text-right">{{ number_format($sr['aktual'], 2, ',', '.') }}</td>
                                                <td class="py-1.5 px-2 text-right">{{ number_format($sr['ekstra'], 2, ',', '.') }}</td>
                                                <td class="py-1.5 px-2 text-right">{{ number_format($sr['mtc'], 2, ',', '.') }}</td>
                                                <td class="py-1.5 px-2 text-right font-bold {{ $sr['selisih'] > 0 ? 'text-rose-700' : 'text-emerald-700' }}">{{ number_format($sr['selisih'], 2, ',', '.') }} {{ $sr['unit'] }}</td>
                                                <td class="py-1.5 px-2 text-center font-bold {{ ($sr['ratio_pct'] ?? 0) > 110 ? 'text-rose-700' : 'text-emerald-700' }}">{{ $sr['ratio_pct'] !== null ? $sr['ratio_pct'].'%' : '—' }}</td>
                                            </tr>
                                        @empty
                                            <tr><td colspan="8" class="py-6 text-center text-slate-400">Tidak ada summary chemical.</td></tr>
                                        @endforelse
                                    </tbody>
                                </table>
                            </div>
                        </div>
                        <script>
                            function showChemTab(key) {
                                document.querySelectorAll('.chem-pane').forEach(el => el.classList.add('hidden'));
                                document.getElementById('chem-pane-' + key)?.classList.remove('hidden');
                                document.querySelectorAll('.chem-tab-btn').forEach(b => {
                                    const active = b.dataset.chemTab === key;
                                    b.className = 'chem-tab-btn px-3 py-1 rounded-full text-xs font-bold transition ' + (active ? 'bg-[#4e73df] text-white' : 'bg-slate-100 text-slate-700 hover:bg-slate-200');
                                });
                            }
                            document.getElementById('chem-search')?.addEventListener('input', function () {
                                const q = this.value.trim().toLowerCase();
                                document.querySelectorAll('.chem-row').forEach(tr => {
                                    tr.style.display = !q || tr.textContent.toLowerCase().includes(q) ? '' : 'none';
                                });
                            });
                        </script>
                    @endif
                    @if($mod === 'lab' && ! empty($ws['lab_data']))
                        @php $ld = $ws['lab_data']; $lan = $ld['analysis'] ?? []; @endphp
                        @if(! empty($lan['suggestions']))
                            <div class="p-3 rounded-xl border {{ ($lan['total_oos'] ?? 0) > 0 ? 'bg-amber-50 border-amber-300' : 'bg-emerald-50 border-emerald-200' }} space-y-1">
                                <div class="text-xs font-extrabold text-slate-800">Analisa &amp; Saran Lab — Line {{ $prof['display'] }}</div>
                                <ul class="list-disc list-inside text-[11px] text-slate-700 space-y-0.5">
                                    @foreach($lan['suggestions'] as $sug)
                                        <li>{{ $sug }}</li>
                                    @endforeach
                                </ul>
                            </div>
                        @endif

                        @if(! empty($ld['detail']))
                            @php $detSess = $ld['detail']['session']; @endphp
                            <div class="pt-2 border-t border-[#e3e6f0] space-y-3">
                                <div class="flex flex-wrap items-center justify-between gap-2">
                                    <div class="text-xs font-extrabold text-slate-800">
                                        Detail Hasil Analisa Tanggal <span class="font-mono text-[#4e73df]">{{ $detSess->tgl }}</span> — PIC: {{ $detSess->pic_lab ?: '-' }}
                                    </div>
                                    <a href="{{ route('line.home', ['line' => $prof['slug'], 'month' => $ws['month'], 'year' => $ws['year'], 'module' => 'lab']) }}" class="px-3 py-1 rounded bg-slate-100 hover:bg-slate-200 text-slate-700 text-xs font-bold">← Kembali ke Daftar Tanggal</a>
                                </div>
                                <div class="overflow-x-auto border border-[#e3e6f0] rounded-lg">
                                    <table class="w-full text-[11px]">
                                        <thead>
                                            <tr class="bg-[#f8f9fc] text-slate-600 font-bold border-b border-[#e3e6f0]">
                                                <th class="py-2 px-2 text-left">Proses</th>
                                                <th class="py-2 px-2 text-left">Chemical</th>
                                                <th class="py-2 px-2 text-center">Standar</th>
                                                <th class="py-2 px-2 text-right">Hasil Analisa</th>
                                                <th class="py-2 px-2 text-center">Status</th>
                                                <th class="py-2 px-2 text-right">Rekomendasi Extra</th>
                                                <th class="py-2 px-2 text-right">Hasil Akhir</th>
                                                <th class="py-2 px-2 text-left">Keterangan</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            @foreach($ld['detail']['items'] as $it)
                                                <tr class="border-b border-[#e3e6f0] hover:bg-slate-50">
                                                    <td class="py-1.5 px-2 font-semibold">{{ $it['proses'] }}</td>
                                                    <td class="py-1.5 px-2 font-bold">{{ $it['chemical'] }}</td>
                                                    <td class="py-1.5 px-2 text-center font-mono">{{ $it['std_min'] ?? '-' }} – {{ $it['std_max'] ?? '-' }} {{ $it['satuan'] }}</td>
                                                    <td class="py-1.5 px-2 text-right font-mono font-bold {{ $it['oos'] ? 'text-rose-700' : 'text-emerald-700' }}">{{ $it['hasil'] ?? '-' }}</td>
                                                    <td class="py-1.5 px-2 text-center">
                                                        <span class="px-1.5 py-0.5 rounded text-[9.5px] font-bold {{ $it['oos'] ? 'bg-rose-100 text-rose-700' : 'bg-emerald-100 text-emerald-700' }}">{{ $it['dir'] }}</span>
                                                    </td>
                                                    <td class="py-1.5 px-2 text-right font-mono">{{ $it['rekomendasi_extra'] ?: '-' }}</td>
                                                    <td class="py-1.5 px-2 text-right font-mono">{{ $it['hasil_akhir'] ?: '-' }}</td>
                                                    <td class="py-1.5 px-2 text-[10.5px]">{{ $it['keterangan'] ?: '-' }}</td>
                                                </tr>
                                            @endforeach
                                        </tbody>
                                    </table>
                                </div>
                            </div>
                        @else
                            <div class="pt-2 border-t border-[#e3e6f0] space-y-2">
                                <div class="text-xs font-extrabold text-slate-700">Data Hasil Analisa — Line {{ $prof['display'] }} ({{ count($ld['sessions']) }} entri)</div>
                                <div class="overflow-x-auto border border-[#e3e6f0] rounded-lg">
                                    <table class="w-full text-[11px]">
                                        <thead>
                                            <tr class="bg-[#f8f9fc] text-slate-600 font-bold border-b border-[#e3e6f0]">
                                                <th class="py-2 px-2 text-center w-10">No</th>
                                                <th class="py-2 px-2 text-left">Tanggal</th>
                                                <th class="py-2 px-2 text-left">PIC Lab</th>
                                                <th class="py-2 px-2 text-left">KA Lab</th>
                                                <th class="py-2 px-2 text-center">Accept KA Lab</th>
                                                <th class="py-2 px-2 text-left">KA Line</th>
                                                <th class="py-2 px-2 text-center">Accept KA Line</th>
                                                <th class="py-2 px-2 text-center">OOS</th>
                                                <th class="py-2 px-2 text-center">Aksi</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            @forelse($ld['sessions'] as $i => $ls)
                                                <tr class="border-b border-[#e3e6f0] hover:bg-slate-50">
                                                    <td class="py-1.5 px-2 text-center text-slate-400">{{ $i + 1 }}</td>
                                                    <td class="py-1.5 px-2 font-mono font-bold">{{ $ls['tgl'] }}</td>
                                                    <td class="py-1.5 px-2 font-semibold">{{ $ls['pic_lab'] }}</td>
                                                    <td class="py-1.5 px-2">{{ $ls['ka_lab'] ?: '-' }}</td>
                                                    <td class="py-1.5 px-2 text-center"><span class="px-1.5 py-0.5 rounded bg-emerald-50 text-emerald-700 border border-emerald-200 font-bold">✓</span></td>
                                                    <td class="py-1.5 px-2">{{ $ls['ka_line'] ?: '-' }}</td>
                                                    <td class="py-1.5 px-2 text-center"><span class="px-1.5 py-0.5 rounded bg-emerald-50 text-emerald-700 border border-emerald-200 font-bold">✓</span></td>
                                                    <td class="py-1.5 px-2 text-center font-mono font-bold {{ $ls['oos_count'] > 0 ? 'text-rose-700' : 'text-emerald-700' }}">{{ $ls['oos_count'] }}/{{ $ls['item_count'] }}</td>
                                                    <td class="py-1.5 px-2 text-center">
                                                        <a href="{{ route('line.home', ['line' => $prof['slug'], 'month' => $ws['month'], 'year' => $ws['year'], 'module' => 'lab', 'lab_id' => $ls['id']]) }}" class="inline-flex px-2.5 py-1 rounded bg-[#4e73df] text-white text-[10.5px] font-bold">👁 Detail</a>
                                                    </td>
                                                </tr>
                                            @empty
                                                <tr><td colspan="9" class="py-6 text-center text-slate-400">Belum ada data hasil analisa lab bulan ini.</td></tr>
                                            @endforelse
                                        </tbody>
                                    </table>
                                </div>
                            </div>
                        @endif
                    @endif
                </div>

            @elseif($mod === 'lab-summary')
                @php $ld = $ws['lab_data'] ?? ['summary' => [], 'analysis' => ['suggestions' => []]]; $lan = $ld['analysis'] ?? []; @endphp
                <div class="bg-white rounded-xl border border-[#e3e6f0] p-4 space-y-4">
                    <div>
                        <h2 class="text-sm font-extrabold text-[#4e73df]">Summary Analisa Lab — Line {{ $prof['display'] }} ({{ $ws['month_name'] }} {{ $ws['year'] }})</h2>
                        <p class="text-xs text-slate-500">Rekapitulasi kepatuhan parameter titrasi lab per bak proses beserta analisa &amp; saran perbaikan.</p>
                    </div>

                    @if(! empty($lan['suggestions']))
                        <div class="p-3 rounded-xl border {{ ($lan['total_oos'] ?? 0) > 0 ? 'bg-amber-50 border-amber-300' : 'bg-emerald-50 border-emerald-200' }} space-y-1">
                            <div class="text-xs font-extrabold text-slate-800">Analisa &amp; Saran</div>
                            <ul class="list-disc list-inside text-[11px] text-slate-700 space-y-0.5">
                                @foreach($lan['suggestions'] as $sug)
                                    <li>{{ $sug }}</li>
                                @endforeach
                            </ul>
                        </div>
                    @endif

                    <div class="overflow-x-auto max-h-[540px] border border-[#e3e6f0] rounded-lg">
                        <table class="w-full text-[11px]">
                            <thead class="sticky top-0 bg-[#f8f9fc]">
                                <tr class="text-slate-600 font-bold border-b border-[#e3e6f0]">
                                    <th class="py-2 px-2 text-left">Proses</th>
                                    <th class="py-2 px-2 text-left">Chemical</th>
                                    <th class="py-2 px-2 text-center">Standar</th>
                                    <th class="py-2 px-2 text-right">Min</th>
                                    <th class="py-2 px-2 text-right">Rata²</th>
                                    <th class="py-2 px-2 text-right">Max</th>
                                    <th class="py-2 px-2 text-center">OK / OOS</th>
                                    <th class="py-2 px-2 text-center">Kepatuhan</th>
                                    <th class="py-2 px-2 text-left">Saran Tindakan</th>
                                    <th class="py-2 px-2 text-center">Grafik &amp; Dosing</th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse($ld['summary'] as $ls)
                                    <tr class="border-b border-[#e3e6f0] hover:bg-slate-50">
                                        <td class="py-1.5 px-2 font-semibold">{{ $ls['proses'] }}</td>
                                        <td class="py-1.5 px-2 font-bold">{{ $ls['chemical'] }}</td>
                                        <td class="py-1.5 px-2 text-center font-mono">{{ $ls['std_min'] ?? '-' }} – {{ $ls['std_max'] ?? '-' }} {{ $ls['satuan'] }}</td>
                                        <td class="py-1.5 px-2 text-right font-mono">{{ $ls['min_val'] ?? '-' }}</td>
                                        <td class="py-1.5 px-2 text-right font-mono font-bold">{{ $ls['avg_val'] ?? '-' }}</td>
                                        <td class="py-1.5 px-2 text-right font-mono">{{ $ls['max_val'] ?? '-' }}</td>
                                        <td class="py-1.5 px-2 text-center font-mono">{{ $ls['ok'] }} / <span class="{{ $ls['oos'] > 0 ? 'text-rose-700 font-bold' : '' }}">{{ $ls['oos'] }}</span></td>
                                        <td class="py-1.5 px-2 text-center font-mono font-bold {{ $ls['pct'] < 90 ? 'text-rose-700' : 'text-emerald-700' }}">{{ $ls['pct'] }}%</td>
                                        <td class="py-1.5 px-2 text-[10.5px] text-slate-600">{{ $ls['advice'] }}</td>
                                        <td class="py-1.5 px-2 text-center">
                                            <button type="button"
                                                    onclick="openLabChemChart({{ (int) ($ls['id_proses'] ?? 0) }}, @js($ls['chemical']))"
                                                    class="px-2 py-1 rounded bg-blue-50 hover:bg-blue-100 text-[#4e73df] border border-blue-200 text-[10px] font-bold whitespace-nowrap">
                                                📈 Grafik
                                            </button>
                                        </td>
                                    </tr>
                                @empty
                                    <tr><td colspan="10" class="py-6 text-center text-slate-400">Belum ada summary analisa lab untuk bulan ini.</td></tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </div>

                {{-- Modal Grafik Konsentrasi Harian & Penambahan Chemical (Rutin, Extra, Maintenance) --}}
                <div id="lab-chem-modal" class="fixed inset-0 bg-slate-900/60 z-50 hidden items-center justify-center p-4">
                    <div class="bg-white rounded-xl max-w-5xl w-full max-h-[90vh] overflow-y-auto p-5 shadow-2xl border border-[#e3e6f0] space-y-4">
                        <div class="flex items-start justify-between border-b border-[#e3e6f0] pb-2">
                            <div>
                                <div class="text-[10px] font-extrabold uppercase text-[#4e73df]">Grafik Konsentrasi &amp; Penambahan Chemical Harian</div>
                                <h3 id="lcm-title" class="text-sm font-extrabold text-slate-800">Memuat...</h3>
                            </div>
                            <button type="button" onclick="closeLabChemModal()" class="text-slate-400 hover:text-slate-700 text-xl leading-none">&times;</button>
                        </div>

                        <div class="h-[250px] relative">
                            <canvas id="lcm-canvas"></canvas>
                        </div>

                        <div class="space-y-1.5">
                            <div class="text-xs font-extrabold text-slate-700">Penambahan Chemical per Hari (Terpisah per Jenis)</div>
                            <div class="overflow-x-auto border border-[#e3e6f0] rounded-lg">
                                <table class="w-full text-[10.5px]" id="lcm-table"></table>
                            </div>
                        </div>
                    </div>
                </div>
                <script>
                (function () {
                    let lcmChart = null;
                    const chartEndpoint = @json(route('line.lab.chart', ['line' => $prof['slug']]));
                    const qsYear = {{ $ws['year'] }};
                    const qsMonth = {{ $ws['month'] }};

                    window.closeLabChemModal = () => {
                        const m = document.getElementById('lab-chem-modal');
                        m?.classList.add('hidden');
                        m?.classList.remove('flex');
                    };

                    window.openLabChemChart = async (prosesId, chemical) => {
                        const m = document.getElementById('lab-chem-modal');
                        m.classList.remove('hidden');
                        m.classList.add('flex');
                        document.getElementById('lcm-title').textContent = `${chemical} — Memuat grafik...`;

                        const url = `${chartEndpoint}?year=${qsYear}&month=${qsMonth}&proses_id=${encodeURIComponent(prosesId)}&chemical=${encodeURIComponent(chemical)}`;
                        const resp = await fetch(url, { headers: { Accept: 'application/json' } });
                        const d = await resp.json();

                        document.getElementById('lcm-title').textContent = `${d.proses} — ${d.chemical} (${d.satuan || '-'}) · Penambahan dalam ${d.unit}`;

                        const labels = d.days.map(x => String(x).padStart(2, '0'));
                        const datasets = [{
                            label: `Konsentrasi Harian (${d.satuan || 'nilai'})`,
                            data: d.conc,
                            borderColor: '#4e73df',
                            backgroundColor: 'rgba(78,115,223,0.12)',
                            borderWidth: 2.5,
                            tension: 0.25,
                            spanGaps: true,
                            pointRadius: 4,
                            fill: true,
                        }];
                        if (d.std_min !== null) {
                            datasets.push({ label: `Std Min (${d.std_min})`, data: d.days.map(() => d.std_min), borderColor: '#1cc88a', borderDash: [5, 5], borderWidth: 1.5, pointRadius: 0 });
                        }
                        if (d.std_max !== null) {
                            datasets.push({ label: `Std Max (${d.std_max})`, data: d.days.map(() => d.std_max), borderColor: '#e74a3b', borderDash: [5, 5], borderWidth: 1.5, pointRadius: 0 });
                        }

                        if (lcmChart) lcmChart.destroy();
                        const ctx = document.getElementById('lcm-canvas').getContext('2d');
                        lcmChart = new Chart(ctx, {
                            type: 'line',
                            data: { labels, datasets },
                            options: { responsive: true, maintainAspectRatio: false, plugins: { legend: { position: 'bottom' } } },
                        });

                        const fmt = v => Number(v || 0) > 0 ? new Intl.NumberFormat('id-ID', { maximumFractionDigits: 2 }).format(v) : '<span class="text-slate-300">0</span>';
                        const sum = arr => arr.reduce((a, b) => a + Number(b || 0), 0);
                        const makeRow = (label, cls, arr) =>
                            `<tr class="border-b border-[#e3e6f0] ${cls}"><td class="py-1.5 px-2 font-bold whitespace-nowrap">${label}</td>` +
                            arr.map(v => `<td class="py-1.5 px-1 text-right font-mono">${fmt(v)}</td>`).join('') +
                            `<td class="py-1.5 px-2 text-right font-mono font-extrabold bg-slate-50">${new Intl.NumberFormat('id-ID', { maximumFractionDigits: 2 }).format(sum(arr))} ${d.unit}</td></tr>`;

                        document.getElementById('lcm-table').innerHTML =
                            `<thead><tr class="bg-[#f8f9fc] text-slate-600 font-bold border-b border-[#e3e6f0]"><th class="py-2 px-2 text-left">Jenis Penambahan</th>` +
                            labels.map(l => `<th class="py-2 px-1 text-right">${l}</th>`).join('') +
                            `<th class="py-2 px-2 text-right bg-slate-100">Total</th></tr></thead>` +
                            `<tbody>` +
                            makeRow('Standar (Kontrol Harian)', 'bg-slate-50', d.standar || d.days.map(() => 0)) +
                            makeRow('1. Penambahan Rutin', 'bg-blue-50/30', d.rutin) +
                            makeRow('2. Penambahan Extra', 'bg-amber-50/40', d.extra) +
                            makeRow('3. Maintenance (Make-up)', 'bg-emerald-50/40', d.mtc) +
                            `</tbody>`;
                    };
                })();
                </script>

            @elseif(in_array($mod, ['chemical-jadwal-kuras', 'chemical-umur-larutan', 'chemical-aktual-mtc', 'chemical-data-kuras'], true))
                @php $cd = $ws['chemical_data'] ?? ['kuras_schedule' => [], 'mtc_detail' => [], 'analysis' => ['suggestions' => []]]; @endphp
                <div class="bg-white rounded-xl border border-[#e3e6f0] p-4 space-y-4">
                    <div>
                        <h2 class="text-sm font-extrabold text-[#4e73df]">
                            {{ match($mod) {
                                'chemical-jadwal-kuras' => 'Jadwal Kuras Larutan',
                                'chemical-aktual-mtc' => 'Aktual Maintenance (MTC) Chemical',
                                'chemical-data-kuras' => 'Data Kuras Chemical',
                                default => 'Umur Larutan Bak Proses',
                            } }} — Line {{ $prof['display'] }}
                        </h2>
                        <p class="text-xs text-slate-500">Data live dari `proses_chemical` &amp; `mtc_chemical` server ERP ({{ $ws['month_name'] }} {{ $ws['year'] }}).</p>
                    </div>

                    @if(! empty($cd['analysis']['suggestions']))
                        <div class="p-3 rounded-xl border bg-amber-50 border-amber-200 space-y-1">
                            <div class="text-xs font-extrabold text-amber-900">Analisa &amp; Saran</div>
                            <ul class="list-disc list-inside text-[11px] text-amber-900 space-y-0.5">
                                @foreach($cd['analysis']['suggestions'] as $sug)
                                    <li>{{ $sug }}</li>
                                @endforeach
                            </ul>
                        </div>
                    @endif

                    @if(in_array($mod, ['chemical-jadwal-kuras', 'chemical-umur-larutan'], true))
                        <div class="overflow-x-auto max-h-[520px] border border-[#e3e6f0] rounded-lg">
                            <table class="w-full text-[11px]">
                                <thead class="sticky top-0 bg-[#f8f9fc]">
                                    <tr class="text-slate-600 font-bold border-b border-[#e3e6f0]">
                                        <th class="py-2 px-2 text-center w-10">No</th>
                                        <th class="py-2 px-2 text-left">Proses / Bak</th>
                                        <th class="py-2 px-2 text-right">Volume Bak (L)</th>
                                        <th class="py-2 px-2 text-center">Standar Kuras</th>
                                        <th class="py-2 px-2 text-center">MTC / Kuras Terakhir</th>
                                        <th class="py-2 px-2 text-center">Umur Larutan</th>
                                        <th class="py-2 px-2 text-center">Status</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @forelse($cd['kuras_schedule'] as $i => $kr)
                                        <tr class="border-b border-[#e3e6f0] hover:bg-slate-50">
                                            <td class="py-1.5 px-2 text-center text-slate-400">{{ $i + 1 }}</td>
                                            <td class="py-1.5 px-2 font-bold">{{ $kr['nama_proses'] }}</td>
                                            <td class="py-1.5 px-2 text-right font-mono">{{ number_format((float) $kr['volume_bak'], 0, ',', '.') }}</td>
                                            <td class="py-1.5 px-2 text-center font-mono">{{ $kr['std_kuras'] ? $kr['std_kuras'].' '.$kr['satuan_kuras'] : '-' }}</td>
                                            <td class="py-1.5 px-2 text-center font-mono">{{ $kr['last_mtc_date'] }}</td>
                                            <td class="py-1.5 px-2 text-center font-mono font-bold">{{ $kr['age_days'] !== null ? $kr['age_days'].' hari' : '-' }}</td>
                                            <td class="py-1.5 px-2 text-center">
                                                <span class="px-2 py-0.5 rounded text-[10px] font-bold {{ $kr['need_kuras'] ? 'bg-rose-100 text-rose-700' : 'bg-emerald-100 text-emerald-700' }}">
                                                    {{ $kr['need_kuras'] ? 'Perlu Kuras' : 'Aman' }}
                                                </span>
                                            </td>
                                        </tr>
                                    @empty
                                        <tr><td colspan="7" class="py-6 text-center text-slate-400">Tidak ada data proses chemical.</td></tr>
                                    @endforelse
                                </tbody>
                            </table>
                        </div>
                    @else
                        <div class="overflow-x-auto max-h-[520px] border border-[#e3e6f0] rounded-lg">
                            <table class="w-full text-[11px]">
                                <thead class="sticky top-0 bg-[#f8f9fc]">
                                    <tr class="text-slate-600 font-bold border-b border-[#e3e6f0]">
                                        <th class="py-2 px-2 text-center w-10">No</th>
                                        <th class="py-2 px-2 text-center">Tanggal</th>
                                        <th class="py-2 px-2 text-left">Proses</th>
                                        <th class="py-2 px-2 text-left">Chemical</th>
                                        <th class="py-2 px-2 text-right">Pemakaian</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @forelse($cd['mtc_detail'] as $i => $mr)
                                        <tr class="border-b border-[#e3e6f0] hover:bg-slate-50">
                                            <td class="py-1.5 px-2 text-center text-slate-400">{{ $i + 1 }}</td>
                                            <td class="py-1.5 px-2 text-center font-mono">{{ $mr['tgl'] }}</td>
                                            <td class="py-1.5 px-2">{{ $mr['proses'] }}</td>
                                            <td class="py-1.5 px-2 font-bold">{{ $mr['chemical'] }}</td>
                                            <td class="py-1.5 px-2 text-right font-mono font-bold">{{ number_format($mr['qty'], 2, ',', '.') }} {{ $mr['satuan'] }}</td>
                                        </tr>
                                    @empty
                                        <tr><td colspan="5" class="py-6 text-center text-slate-400">Tidak ada transaksi MTC / kuras pada bulan ini.</td></tr>
                                    @endforelse
                                </tbody>
                            </table>
                        </div>
                    @endif
                </div>

            @elseif(in_array($mod, ['loading', 'standar-loading', 'part-all'], true))
                <div class="bg-white rounded-xl border border-[#e3e6f0] p-4 space-y-4">
                    <h2 class="text-sm font-extrabold text-[#4e73df]">
                        {{ $mod === 'loading' ? 'Realisasi Loading & Produktivitas' : ($mod === 'standar-loading' ? 'Standar Loading & Kemampuan Mesin' : 'Part All & Kesiapan Jig') }} — Line {{ $prof['display'] }}
                    </h2>
                    <div class="grid grid-cols-2 sm:grid-cols-4 gap-3">
                        <div class="p-3 rounded-lg bg-[#f8f9fc] border border-[#e3e6f0]"><div class="text-[10px] text-slate-500 font-bold">Take-Time Standar</div><div class="text-xl font-extrabold font-mono">{{ number_format((float) ($apis['capacity']['take_time_min'] ?? 0), 2) }} mnt</div></div>
                        <div class="p-3 rounded-lg bg-[#f8f9fc] border border-[#e3e6f0]"><div class="text-[10px] text-slate-500 font-bold">DM / Hanger</div><div class="text-xl font-extrabold font-mono">{{ number_format((float) ($apis['capacity']['dm_per_hanger'] ?? 0), 1) }} DM</div></div>
                        <div class="p-3 rounded-lg bg-blue-50 border border-blue-200"><div class="text-[10px] text-[#4e73df] font-bold">Kapasitas Line</div><div class="text-xl font-extrabold font-mono text-[#4e73df]">{{ number_format((float) ($apis['capacity']['capacity_dm_per_hour'] ?? 0), 0, ',', '.') }} DM/j</div></div>
                        <div class="p-3 rounded-lg bg-emerald-50 border border-emerald-200"><div class="text-[10px] text-emerald-700 font-bold">Efisiensi Standar</div><div class="text-xl font-extrabold font-mono text-emerald-800">{{ number_format((float) ($apis['capacity']['efficiency_pct'] ?? 95), 0) }}%</div></div>
                    </div>

                    <div class="grid grid-cols-2 sm:grid-cols-4 gap-3">
                        <div class="p-3 rounded-lg bg-[#f8f9fc] border border-[#e3e6f0]"><div class="text-[10px] text-slate-500 font-bold">Part Aktif Termapping</div><div class="text-xl font-extrabold font-mono">{{ $apis['jig']['parts_mapped'] ?? 0 }} Part</div></div>
                        <div class="p-3 rounded-lg bg-[#f8f9fc] border border-[#e3e6f0]"><div class="text-[10px] text-slate-500 font-bold">Jig Ready / Total</div><div class="text-xl font-extrabold font-mono">{{ $apis['jig']['jig_ready'] ?? 0 }}/{{ $apis['jig']['jig_total'] ?? 0 }}</div></div>
                        <div class="p-3 rounded-lg bg-amber-50 border border-amber-200"><div class="text-[10px] text-amber-800 font-bold">Rasio Jig / Part</div><div class="text-xl font-extrabold font-mono text-amber-900">{{ number_format((float) ($apis['jig']['jig_per_part'] ?? 0), 1) }}x</div></div>
                        <div class="p-3 rounded-lg bg-rose-50 border border-rose-200"><div class="text-[10px] text-rose-700 font-bold">Kasus Repair Jig ({{ $ws['year'] }})</div><div class="text-xl font-extrabold font-mono text-rose-800">{{ $apis['jig']['repair_cases_year'] ?? 0 }} Kasus</div></div>
                    </div>

                    @if(in_array($mod, ['standar-loading', 'part-all'], true))
                        @php $slRows = $ws['standar_loading'] ?? []; @endphp
                        <div class="pt-3 border-t border-[#e3e6f0] space-y-2">
                            <div class="flex flex-wrap items-center justify-between gap-2">
                                <div class="text-xs font-extrabold text-slate-700">
                                    Daftar Standar Loading Part — Line {{ $prof['display'] }}
                                    <span class="ml-1 px-2 py-0.5 rounded bg-emerald-100 text-emerald-800 font-mono text-[10px]">{{ count($slRows) }} Part (Live ERP)</span>
                                </div>
                                <input type="search" id="sl-search" placeholder="Cari customer, nama part, tipe JIG, warna, PIC..." class="w-full sm:w-72 px-3 py-1.5 border border-[#d1d3e2] rounded-md text-xs">
                            </div>
                            <div class="overflow-x-auto max-h-[520px] border border-[#e3e6f0] rounded-lg">
                                <table class="w-full text-[11px]" id="sl-table">
                                    <thead class="sticky top-0 bg-[#f8f9fc] z-10">
                                        <tr class="text-slate-600 font-bold border-b border-[#e3e6f0]">
                                            <th class="py-2 px-2 text-center w-10">No</th>
                                            <th class="py-2 px-2 text-left">Customer</th>
                                            <th class="py-2 px-2 text-left min-w-[210px]">Nama Part</th>
                                            <th class="py-2 px-2 text-left">End Customer</th>
                                            <th class="py-2 px-2 text-left">Warna</th>
                                            <th class="py-2 px-2 text-left">Tipe JIG</th>
                                            <th class="py-2 px-2 text-right">Mikron</th>
                                            <th class="py-2 px-2 text-right">Wide (dm²)</th>
                                            <th class="py-2 px-2 text-right">Pcs/Jig</th>
                                            <th class="py-2 px-2 text-right">Jig/Hgr</th>
                                            <th class="py-2 px-2 text-right">Pcs/Hgr</th>
                                            <th class="py-2 px-2 text-center">Status</th>
                                            <th class="py-2 px-2 text-left">PIC</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        @forelse($slRows as $i => $sr)
                                            <tr class="border-b border-[#e3e6f0] hover:bg-slate-50 sl-row">
                                                <td class="py-1.5 px-2 text-center text-slate-400">{{ $i + 1 }}</td>
                                                <td class="py-1.5 px-2 font-bold" title="{{ $sr['customer_name'] }}">{{ $sr['customer'] }}</td>
                                                <td class="py-1.5 px-2 font-semibold text-slate-800">{{ $sr['partname'] }}</td>
                                                <td class="py-1.5 px-2">{{ $sr['end_customer'] }}</td>
                                                <td class="py-1.5 px-2">{{ $sr['warna'] }}</td>
                                                <td class="py-1.5 px-2 font-mono">{{ $sr['tipe_jig'] }}</td>
                                                <td class="py-1.5 px-2 text-right font-mono">{{ number_format($sr['mikron'], 2) }}</td>
                                                <td class="py-1.5 px-2 text-right font-mono">{{ number_format($sr['wide'], 4) }}</td>
                                                <td class="py-1.5 px-2 text-right font-mono">{{ $sr['pcs_jig'] }}</td>
                                                <td class="py-1.5 px-2 text-right font-mono">{{ $sr['jig_hanger'] }}</td>
                                                <td class="py-1.5 px-2 text-right font-mono font-bold">{{ $sr['pcs_hanger'] }}</td>
                                                <td class="py-1.5 px-2 text-center"><span class="px-1.5 py-0.5 rounded text-[9.5px] font-bold {{ $sr['status'] === 'Continue' ? 'bg-emerald-100 text-emerald-700' : 'bg-amber-100 text-amber-800' }}">{{ $sr['status'] }}</span></td>
                                                <td class="py-1.5 px-2 text-[10.5px]">{{ $sr['pic'] }}</td>
                                            </tr>
                                        @empty
                                            <tr><td colspan="13" class="py-6 text-center text-slate-400">Tidak ada data standar loading.</td></tr>
                                        @endforelse
                                    </tbody>
                                </table>
                            </div>
                        </div>
                        <script>
                            document.getElementById('sl-search')?.addEventListener('input', function () {
                                const q = this.value.trim().toLowerCase();
                                document.querySelectorAll('#sl-table .sl-row').forEach(tr => {
                                    tr.style.display = !q || tr.textContent.toLowerCase().includes(q) ? '' : 'none';
                                });
                            });
                        </script>
                    @endif


                    @if($mod === 'chemical' && ! empty($ws['chemical_data']))
                        @php $cd = $ws['chemical_data']; $an = $cd['analysis'] ?? []; @endphp
                        {{-- Analisa & Saran --}}
                        @if(! empty($an['suggestions']))
                            <div class="p-3 rounded-xl border {{ ($an['over_usage_count'] ?? 0) > 0 || ($an['oos_count'] ?? 0) > 0 ? 'bg-amber-50 border-amber-300' : 'bg-emerald-50 border-emerald-200' }} space-y-1.5">
                                <div class="text-xs font-extrabold text-slate-800">Analisa &amp; Saran Pengendalian Chemical — Line {{ $prof['display'] }}</div>
                                <ul class="list-disc list-inside text-[11px] text-slate-700 space-y-0.5">
                                    @foreach($an['suggestions'] as $sug)
                                        <li>{{ $sug }}</li>
                                    @endforeach
                                </ul>
                            </div>
                        @endif

                        {{-- Tabs Control Harian: Standar | Aktual | Ekstra | Maintenance | Summary --}}
                        <div class="pt-2 border-t border-[#e3e6f0] space-y-3">
                            <div class="flex flex-wrap items-center justify-between gap-2">
                                <div class="flex flex-wrap gap-1.5" id="chem-tabs">
                                    @foreach(['standar' => 'Standar', 'aktual' => 'Aktual', 'ekstra' => 'Ekstra', 'mtc' => 'Maintenance', 'summary' => 'Summary'] as $tk => $tl)
                                        <button type="button" onclick="showChemTab('{{ $tk }}')" data-chem-tab="{{ $tk }}"
                                            class="chem-tab-btn px-3 py-1 rounded-full text-xs font-bold transition {{ $tk === 'standar' ? 'bg-[#4e73df] text-white' : 'bg-slate-100 text-slate-700 hover:bg-slate-200' }}">
                                            {{ $tl }}
                                        </button>
                                    @endforeach
                                </div>
                                <input type="search" id="chem-search" placeholder="Cari proses / nama chemical..." class="w-full sm:w-60 px-3 py-1 border border-[#d1d3e2] rounded-md text-xs">
                            </div>

                            @foreach(['standar', 'aktual', 'ekstra', 'mtc'] as $tk)
                                <div id="chem-pane-{{ $tk }}" class="chem-pane {{ $tk === 'standar' ? '' : 'hidden' }} overflow-x-auto max-h-[460px] border border-[#e3e6f0] rounded-lg">
                                    <table class="w-full text-[10.5px]">
                                        <thead class="sticky top-0 bg-[#f8f9fc] z-10">
                                            <tr class="text-slate-600 font-bold border-b border-[#e3e6f0]">
                                                <th class="py-2 px-2 text-left min-w-[110px]">Proses</th>
                                                <th class="py-2 px-2 text-left min-w-[150px]">Chemical</th>
                                                @for($d = 1; $d <= ($cd['days'] ?? 31); $d++)
                                                    <th class="py-2 px-1 text-right min-w-[42px]">{{ sprintf('%02d', $d) }}</th>
                                                @endfor
                                                <th class="py-2 px-2 text-right bg-blue-50 min-w-[80px]">Akumulasi</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            @forelse($cd[$tk] as $cr)
                                                <tr class="border-b border-[#e3e6f0] hover:bg-slate-50 chem-row">
                                                    <td class="py-1.5 px-2 font-semibold">{{ $cr['proses'] }}</td>
                                                    <td class="py-1.5 px-2 font-bold text-slate-800">{{ $cr['chemical'] }}</td>
                                                    @for($d = 1; $d <= ($cd['days'] ?? 31); $d++)
                                                        <td class="py-1.5 px-1 text-right font-mono {{ ($cr['days'][$d] ?? 0) > 0 ? 'text-slate-800' : 'text-slate-300' }}">
                                                            {{ ($cr['days'][$d] ?? 0) > 0 ? number_format($cr['days'][$d], 2, ',', '.') : '0' }}
                                                        </td>
                                                    @endfor
                                                    <td class="py-1.5 px-2 text-right font-mono font-bold bg-blue-50/50 text-[#4e73df]">{{ number_format($cr['total'], 2, ',', '.') }} {{ $cr['unit'] }}</td>
                                                </tr>
                                            @empty
                                                <tr><td colspan="{{ ($cd['days'] ?? 31) + 3 }}" class="py-6 text-center text-slate-400">Tidak ada data {{ $tk }} untuk bulan ini.</td></tr>
                                            @endforelse
                                        </tbody>
                                    </table>
                                </div>
                            @endforeach

                            <div id="chem-pane-summary" class="chem-pane hidden overflow-x-auto max-h-[460px] border border-[#e3e6f0] rounded-lg">
                                <table class="w-full text-[11px]">
                                    <thead class="sticky top-0 bg-[#f8f9fc]">
                                        <tr class="text-slate-600 font-bold border-b border-[#e3e6f0]">
                                            <th class="py-2 px-2 text-left">Proses</th>
                                            <th class="py-2 px-2 text-left">Chemical</th>
                                            <th class="py-2 px-2 text-right">Standar</th>
                                            <th class="py-2 px-2 text-right">Aktual</th>
                                            <th class="py-2 px-2 text-right">Ekstra</th>
                                            <th class="py-2 px-2 text-right">Maintenance</th>
                                            <th class="py-2 px-2 text-right">Selisih (Akt+Eks - Std)</th>
                                            <th class="py-2 px-2 text-center">% vs Standar</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        @forelse($cd['summary'] as $sr)
                                            <tr class="border-b border-[#e3e6f0] hover:bg-slate-50 chem-row font-mono">
                                                <td class="py-1.5 px-2 font-sans">{{ $sr['proses'] }}</td>
                                                <td class="py-1.5 px-2 font-sans font-bold">{{ $sr['chemical'] }}</td>
                                                <td class="py-1.5 px-2 text-right">{{ number_format($sr['standar'], 2, ',', '.') }}</td>
                                                <td class="py-1.5 px-2 text-right">{{ number_format($sr['aktual'], 2, ',', '.') }}</td>
                                                <td class="py-1.5 px-2 text-right">{{ number_format($sr['ekstra'], 2, ',', '.') }}</td>
                                                <td class="py-1.5 px-2 text-right">{{ number_format($sr['mtc'], 2, ',', '.') }}</td>
                                                <td class="py-1.5 px-2 text-right font-bold {{ $sr['selisih'] > 0 ? 'text-rose-700' : 'text-emerald-700' }}">{{ number_format($sr['selisih'], 2, ',', '.') }} {{ $sr['unit'] }}</td>
                                                <td class="py-1.5 px-2 text-center font-bold {{ ($sr['ratio_pct'] ?? 0) > 110 ? 'text-rose-700' : 'text-emerald-700' }}">{{ $sr['ratio_pct'] !== null ? $sr['ratio_pct'].'%' : '—' }}</td>
                                            </tr>
                                        @empty
                                            <tr><td colspan="8" class="py-6 text-center text-slate-400">Tidak ada summary chemical.</td></tr>
                                        @endforelse
                                    </tbody>
                                </table>
                            </div>
                        </div>
                        <script>
                            function showChemTab(key) {
                                document.querySelectorAll('.chem-pane').forEach(el => el.classList.add('hidden'));
                                document.getElementById('chem-pane-' + key)?.classList.remove('hidden');
                                document.querySelectorAll('.chem-tab-btn').forEach(b => {
                                    const active = b.dataset.chemTab === key;
                                    b.className = 'chem-tab-btn px-3 py-1 rounded-full text-xs font-bold transition ' + (active ? 'bg-[#4e73df] text-white' : 'bg-slate-100 text-slate-700 hover:bg-slate-200');
                                });
                            }
                            document.getElementById('chem-search')?.addEventListener('input', function () {
                                const q = this.value.trim().toLowerCase();
                                document.querySelectorAll('.chem-row').forEach(tr => {
                                    tr.style.display = !q || tr.textContent.toLowerCase().includes(q) ? '' : 'none';
                                });
                            });
                        </script>
                    @endif
                    @if($mod === 'lab' && ! empty($ws['lab_data']))
                        @php $ld = $ws['lab_data']; $lan = $ld['analysis'] ?? []; @endphp
                        @if(! empty($lan['suggestions']))
                            <div class="p-3 rounded-xl border {{ ($lan['total_oos'] ?? 0) > 0 ? 'bg-amber-50 border-amber-300' : 'bg-emerald-50 border-emerald-200' }} space-y-1">
                                <div class="text-xs font-extrabold text-slate-800">Analisa &amp; Saran Lab — Line {{ $prof['display'] }}</div>
                                <ul class="list-disc list-inside text-[11px] text-slate-700 space-y-0.5">
                                    @foreach($lan['suggestions'] as $sug)
                                        <li>{{ $sug }}</li>
                                    @endforeach
                                </ul>
                            </div>
                        @endif

                        @if(! empty($ld['detail']))
                            @php $detSess = $ld['detail']['session']; @endphp
                            <div class="pt-2 border-t border-[#e3e6f0] space-y-3">
                                <div class="flex flex-wrap items-center justify-between gap-2">
                                    <div class="text-xs font-extrabold text-slate-800">
                                        Detail Hasil Analisa Tanggal <span class="font-mono text-[#4e73df]">{{ $detSess->tgl }}</span> — PIC: {{ $detSess->pic_lab ?: '-' }}
                                    </div>
                                    <a href="{{ route('line.home', ['line' => $prof['slug'], 'month' => $ws['month'], 'year' => $ws['year'], 'module' => 'lab']) }}" class="px-3 py-1 rounded bg-slate-100 hover:bg-slate-200 text-slate-700 text-xs font-bold">← Kembali ke Daftar Tanggal</a>
                                </div>
                                <div class="overflow-x-auto border border-[#e3e6f0] rounded-lg">
                                    <table class="w-full text-[11px]">
                                        <thead>
                                            <tr class="bg-[#f8f9fc] text-slate-600 font-bold border-b border-[#e3e6f0]">
                                                <th class="py-2 px-2 text-left">Proses</th>
                                                <th class="py-2 px-2 text-left">Chemical</th>
                                                <th class="py-2 px-2 text-center">Standar</th>
                                                <th class="py-2 px-2 text-right">Hasil Analisa</th>
                                                <th class="py-2 px-2 text-center">Status</th>
                                                <th class="py-2 px-2 text-right">Rekomendasi Extra</th>
                                                <th class="py-2 px-2 text-right">Hasil Akhir</th>
                                                <th class="py-2 px-2 text-left">Keterangan</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            @foreach($ld['detail']['items'] as $it)
                                                <tr class="border-b border-[#e3e6f0] hover:bg-slate-50">
                                                    <td class="py-1.5 px-2 font-semibold">{{ $it['proses'] }}</td>
                                                    <td class="py-1.5 px-2 font-bold">{{ $it['chemical'] }}</td>
                                                    <td class="py-1.5 px-2 text-center font-mono">{{ $it['std_min'] ?? '-' }} – {{ $it['std_max'] ?? '-' }} {{ $it['satuan'] }}</td>
                                                    <td class="py-1.5 px-2 text-right font-mono font-bold {{ $it['oos'] ? 'text-rose-700' : 'text-emerald-700' }}">{{ $it['hasil'] ?? '-' }}</td>
                                                    <td class="py-1.5 px-2 text-center">
                                                        <span class="px-1.5 py-0.5 rounded text-[9.5px] font-bold {{ $it['oos'] ? 'bg-rose-100 text-rose-700' : 'bg-emerald-100 text-emerald-700' }}">{{ $it['dir'] }}</span>
                                                    </td>
                                                    <td class="py-1.5 px-2 text-right font-mono">{{ $it['rekomendasi_extra'] ?: '-' }}</td>
                                                    <td class="py-1.5 px-2 text-right font-mono">{{ $it['hasil_akhir'] ?: '-' }}</td>
                                                    <td class="py-1.5 px-2 text-[10.5px]">{{ $it['keterangan'] ?: '-' }}</td>
                                                </tr>
                                            @endforeach
                                        </tbody>
                                    </table>
                                </div>
                            </div>
                        @else
                            <div class="pt-2 border-t border-[#e3e6f0] space-y-2">
                                <div class="text-xs font-extrabold text-slate-700">Data Hasil Analisa — Line {{ $prof['display'] }} ({{ count($ld['sessions']) }} entri)</div>
                                <div class="overflow-x-auto border border-[#e3e6f0] rounded-lg">
                                    <table class="w-full text-[11px]">
                                        <thead>
                                            <tr class="bg-[#f8f9fc] text-slate-600 font-bold border-b border-[#e3e6f0]">
                                                <th class="py-2 px-2 text-center w-10">No</th>
                                                <th class="py-2 px-2 text-left">Tanggal</th>
                                                <th class="py-2 px-2 text-left">PIC Lab</th>
                                                <th class="py-2 px-2 text-left">KA Lab</th>
                                                <th class="py-2 px-2 text-center">Accept KA Lab</th>
                                                <th class="py-2 px-2 text-left">KA Line</th>
                                                <th class="py-2 px-2 text-center">Accept KA Line</th>
                                                <th class="py-2 px-2 text-center">OOS</th>
                                                <th class="py-2 px-2 text-center">Aksi</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            @forelse($ld['sessions'] as $i => $ls)
                                                <tr class="border-b border-[#e3e6f0] hover:bg-slate-50">
                                                    <td class="py-1.5 px-2 text-center text-slate-400">{{ $i + 1 }}</td>
                                                    <td class="py-1.5 px-2 font-mono font-bold">{{ $ls['tgl'] }}</td>
                                                    <td class="py-1.5 px-2 font-semibold">{{ $ls['pic_lab'] }}</td>
                                                    <td class="py-1.5 px-2">{{ $ls['ka_lab'] ?: '-' }}</td>
                                                    <td class="py-1.5 px-2 text-center"><span class="px-1.5 py-0.5 rounded bg-emerald-50 text-emerald-700 border border-emerald-200 font-bold">✓</span></td>
                                                    <td class="py-1.5 px-2">{{ $ls['ka_line'] ?: '-' }}</td>
                                                    <td class="py-1.5 px-2 text-center"><span class="px-1.5 py-0.5 rounded bg-emerald-50 text-emerald-700 border border-emerald-200 font-bold">✓</span></td>
                                                    <td class="py-1.5 px-2 text-center font-mono font-bold {{ $ls['oos_count'] > 0 ? 'text-rose-700' : 'text-emerald-700' }}">{{ $ls['oos_count'] }}/{{ $ls['item_count'] }}</td>
                                                    <td class="py-1.5 px-2 text-center">
                                                        <a href="{{ route('line.home', ['line' => $prof['slug'], 'month' => $ws['month'], 'year' => $ws['year'], 'module' => 'lab', 'lab_id' => $ls['id']]) }}" class="inline-flex px-2.5 py-1 rounded bg-[#4e73df] text-white text-[10.5px] font-bold">👁 Detail</a>
                                                    </td>
                                                </tr>
                                            @empty
                                                <tr><td colspan="9" class="py-6 text-center text-slate-400">Belum ada data hasil analisa lab bulan ini.</td></tr>
                                            @endforelse
                                        </tbody>
                                    </table>
                                </div>
                            </div>
                        @endif
                    @endif

            @elseif($mod === 'lab-summary')
                @php $ld = $ws['lab_data'] ?? ['summary' => [], 'analysis' => ['suggestions' => []]]; $lan = $ld['analysis'] ?? []; @endphp
                <div class="bg-white rounded-xl border border-[#e3e6f0] p-4 space-y-4">
                    <div>
                        <h2 class="text-sm font-extrabold text-[#4e73df]">Summary Analisa Lab — Line {{ $prof['display'] }} ({{ $ws['month_name'] }} {{ $ws['year'] }})</h2>
                        <p class="text-xs text-slate-500">Rekapitulasi kepatuhan parameter titrasi lab per bak proses beserta analisa &amp; saran perbaikan.</p>
                    </div>

                    @if(! empty($lan['suggestions']))
                        <div class="p-3 rounded-xl border {{ ($lan['total_oos'] ?? 0) > 0 ? 'bg-amber-50 border-amber-300' : 'bg-emerald-50 border-emerald-200' }} space-y-1">
                            <div class="text-xs font-extrabold text-slate-800">Analisa &amp; Saran</div>
                            <ul class="list-disc list-inside text-[11px] text-slate-700 space-y-0.5">
                                @foreach($lan['suggestions'] as $sug)
                                    <li>{{ $sug }}</li>
                                @endforeach
                            </ul>
                        </div>
                    @endif

                    <div class="overflow-x-auto max-h-[540px] border border-[#e3e6f0] rounded-lg">
                        <table class="w-full text-[11px]">
                            <thead class="sticky top-0 bg-[#f8f9fc]">
                                <tr class="text-slate-600 font-bold border-b border-[#e3e6f0]">
                                    <th class="py-2 px-2 text-left">Proses</th>
                                    <th class="py-2 px-2 text-left">Chemical</th>
                                    <th class="py-2 px-2 text-center">Standar</th>
                                    <th class="py-2 px-2 text-right">Min</th>
                                    <th class="py-2 px-2 text-right">Rata²</th>
                                    <th class="py-2 px-2 text-right">Max</th>
                                    <th class="py-2 px-2 text-center">OK / OOS</th>
                                    <th class="py-2 px-2 text-center">Kepatuhan</th>
                                    <th class="py-2 px-2 text-left">Saran Tindakan</th>
                                    <th class="py-2 px-2 text-center">Grafik &amp; Dosing</th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse($ld['summary'] as $ls)
                                    <tr class="border-b border-[#e3e6f0] hover:bg-slate-50">
                                        <td class="py-1.5 px-2 font-semibold">{{ $ls['proses'] }}</td>
                                        <td class="py-1.5 px-2 font-bold">{{ $ls['chemical'] }}</td>
                                        <td class="py-1.5 px-2 text-center font-mono">{{ $ls['std_min'] ?? '-' }} – {{ $ls['std_max'] ?? '-' }} {{ $ls['satuan'] }}</td>
                                        <td class="py-1.5 px-2 text-right font-mono">{{ $ls['min_val'] ?? '-' }}</td>
                                        <td class="py-1.5 px-2 text-right font-mono font-bold">{{ $ls['avg_val'] ?? '-' }}</td>
                                        <td class="py-1.5 px-2 text-right font-mono">{{ $ls['max_val'] ?? '-' }}</td>
                                        <td class="py-1.5 px-2 text-center font-mono">{{ $ls['ok'] }} / <span class="{{ $ls['oos'] > 0 ? 'text-rose-700 font-bold' : '' }}">{{ $ls['oos'] }}</span></td>
                                        <td class="py-1.5 px-2 text-center font-mono font-bold {{ $ls['pct'] < 90 ? 'text-rose-700' : 'text-emerald-700' }}">{{ $ls['pct'] }}%</td>
                                        <td class="py-1.5 px-2 text-[10.5px] text-slate-600">{{ $ls['advice'] }}</td>
                                        <td class="py-1.5 px-2 text-center">
                                            <button type="button"
                                                    onclick="openLabChemChart({{ (int) ($ls['id_proses'] ?? 0) }}, @js($ls['chemical']))"
                                                    class="px-2 py-1 rounded bg-blue-50 hover:bg-blue-100 text-[#4e73df] border border-blue-200 text-[10px] font-bold whitespace-nowrap">
                                                📈 Grafik
                                            </button>
                                        </td>
                                    </tr>
                                @empty
                                    <tr><td colspan="10" class="py-6 text-center text-slate-400">Belum ada summary analisa lab untuk bulan ini.</td></tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </div>


                {{-- Modal Grafik Konsentrasi Harian & Penambahan Chemical (Rutin, Extra, Maintenance) --}}
                <div id="lab-chem-modal" class="fixed inset-0 bg-slate-900/60 z-50 hidden items-center justify-center p-4">
                    <div class="bg-white rounded-xl max-w-5xl w-full max-h-[90vh] overflow-y-auto p-5 shadow-2xl border border-[#e3e6f0] space-y-4">
                        <div class="flex items-start justify-between border-b border-[#e3e6f0] pb-2">
                            <div>
                                <div class="text-[10px] font-extrabold uppercase text-[#4e73df]">Grafik Konsentrasi &amp; Penambahan Chemical Harian</div>
                                <h3 id="lcm-title" class="text-sm font-extrabold text-slate-800">Memuat...</h3>
                            </div>
                            <button type="button" onclick="closeLabChemModal()" class="text-slate-400 hover:text-slate-700 text-xl leading-none">&times;</button>
                        </div>

                        <div class="h-[250px] relative">
                            <canvas id="lcm-canvas"></canvas>
                        </div>

                        <div class="space-y-1.5">
                            <div class="text-xs font-extrabold text-slate-700">Penambahan Chemical per Hari (Terpisah per Jenis)</div>
                            <div class="overflow-x-auto border border-[#e3e6f0] rounded-lg">
                                <table class="w-full text-[10.5px]" id="lcm-table"></table>
                            </div>
                        </div>
                    </div>
                </div>

            @elseif(in_array($mod, ['chemical-jadwal-kuras', 'chemical-umur-larutan', 'chemical-aktual-mtc', 'chemical-data-kuras'], true))
                @php $cd = $ws['chemical_data'] ?? ['kuras_schedule' => [], 'mtc_detail' => [], 'analysis' => ['suggestions' => []]]; @endphp
                <div class="bg-white rounded-xl border border-[#e3e6f0] p-4 space-y-4">
                    <div>
                        <h2 class="text-sm font-extrabold text-[#4e73df]">
                            {{ match($mod) {
                                'chemical-jadwal-kuras' => 'Jadwal Kuras Larutan',
                                'chemical-aktual-mtc' => 'Aktual Maintenance (MTC) Chemical',
                                'chemical-data-kuras' => 'Data Kuras Chemical',
                                default => 'Umur Larutan Bak Proses',
                            } }} — Line {{ $prof['display'] }}
                        </h2>
                        <p class="text-xs text-slate-500">Data live dari `proses_chemical` &amp; `mtc_chemical` server ERP ({{ $ws['month_name'] }} {{ $ws['year'] }}).</p>
                    </div>

                    @if(! empty($cd['analysis']['suggestions']))
                        <div class="p-3 rounded-xl border bg-amber-50 border-amber-200 space-y-1">
                            <div class="text-xs font-extrabold text-amber-900">Analisa &amp; Saran</div>
                            <ul class="list-disc list-inside text-[11px] text-amber-900 space-y-0.5">
                                @foreach($cd['analysis']['suggestions'] as $sug)
                                    <li>{{ $sug }}</li>
                                @endforeach
                            </ul>
                        </div>
                    @endif

                    @if(in_array($mod, ['chemical-jadwal-kuras', 'chemical-umur-larutan'], true))
                        <div class="overflow-x-auto max-h-[520px] border border-[#e3e6f0] rounded-lg">
                            <table class="w-full text-[11px]">
                                <thead class="sticky top-0 bg-[#f8f9fc]">
                                    <tr class="text-slate-600 font-bold border-b border-[#e3e6f0]">
                                        <th class="py-2 px-2 text-center w-10">No</th>
                                        <th class="py-2 px-2 text-left">Proses / Bak</th>
                                        <th class="py-2 px-2 text-right">Volume Bak (L)</th>
                                        <th class="py-2 px-2 text-center">Standar Kuras</th>
                                        <th class="py-2 px-2 text-center">MTC / Kuras Terakhir</th>
                                        <th class="py-2 px-2 text-center">Umur Larutan</th>
                                        <th class="py-2 px-2 text-center">Status</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @forelse($cd['kuras_schedule'] as $i => $kr)
                                        <tr class="border-b border-[#e3e6f0] hover:bg-slate-50">
                                            <td class="py-1.5 px-2 text-center text-slate-400">{{ $i + 1 }}</td>
                                            <td class="py-1.5 px-2 font-bold">{{ $kr['nama_proses'] }}</td>
                                            <td class="py-1.5 px-2 text-right font-mono">{{ number_format((float) $kr['volume_bak'], 0, ',', '.') }}</td>
                                            <td class="py-1.5 px-2 text-center font-mono">{{ $kr['std_kuras'] ? $kr['std_kuras'].' '.$kr['satuan_kuras'] : '-' }}</td>
                                            <td class="py-1.5 px-2 text-center font-mono">{{ $kr['last_mtc_date'] }}</td>
                                            <td class="py-1.5 px-2 text-center font-mono font-bold">{{ $kr['age_days'] !== null ? $kr['age_days'].' hari' : '-' }}</td>
                                            <td class="py-1.5 px-2 text-center">
                                                <span class="px-2 py-0.5 rounded text-[10px] font-bold {{ $kr['need_kuras'] ? 'bg-rose-100 text-rose-700' : 'bg-emerald-100 text-emerald-700' }}">
                                                    {{ $kr['need_kuras'] ? 'Perlu Kuras' : 'Aman' }}
                                                </span>
                                            </td>
                                        </tr>
                                    @empty
                                        <tr><td colspan="7" class="py-6 text-center text-slate-400">Tidak ada data proses chemical.</td></tr>
                                    @endforelse
                                </tbody>
                            </table>
                        </div>
                    @else
                        <div class="overflow-x-auto max-h-[520px] border border-[#e3e6f0] rounded-lg">
                            <table class="w-full text-[11px]">
                                <thead class="sticky top-0 bg-[#f8f9fc]">
                                    <tr class="text-slate-600 font-bold border-b border-[#e3e6f0]">
                                        <th class="py-2 px-2 text-center w-10">No</th>
                                        <th class="py-2 px-2 text-center">Tanggal</th>
                                        <th class="py-2 px-2 text-left">Proses</th>
                                        <th class="py-2 px-2 text-left">Chemical</th>
                                        <th class="py-2 px-2 text-right">Pemakaian</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @forelse($cd['mtc_detail'] as $i => $mr)
                                        <tr class="border-b border-[#e3e6f0] hover:bg-slate-50">
                                            <td class="py-1.5 px-2 text-center text-slate-400">{{ $i + 1 }}</td>
                                            <td class="py-1.5 px-2 text-center font-mono">{{ $mr['tgl'] }}</td>
                                            <td class="py-1.5 px-2">{{ $mr['proses'] }}</td>
                                            <td class="py-1.5 px-2 font-bold">{{ $mr['chemical'] }}</td>
                                            <td class="py-1.5 px-2 text-right font-mono font-bold">{{ number_format($mr['qty'], 2, ',', '.') }} {{ $mr['satuan'] }}</td>
                                        </tr>
                                    @empty
                                        <tr><td colspan="5" class="py-6 text-center text-slate-400">Tidak ada transaksi MTC / kuras pada bulan ini.</td></tr>
                                    @endforelse
                                </tbody>
                            </table>
                        </div>
                    @endif
                </div>

            @elseif($mod === 'tipe-jig')
                @php $tj = $ws['tipe_jig'] ?? ['ada' => [], 'belum' => []]; @endphp
                <div class="bg-white rounded-xl border border-[#e3e6f0] p-4 space-y-4">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <div>
                            <h2 class="text-sm font-extrabold text-[#4e73df]">Data Tipe JIG — Line {{ $prof['display'] }}</h2>
                            <p class="text-xs text-slate-500">Daftar tipe JIG, jumlah unit, kondisi OK/NG, dan list part yang menggunakan JIG tersebut (Live ERP).</p>
                        </div>
                        <div class="flex items-center gap-1.5">
                            <button type="button" onclick="document.getElementById('tj-ada').classList.remove('hidden');document.getElementById('tj-belum').classList.add('hidden');" class="px-3 py-1 rounded-full bg-[#4e73df] text-white text-xs font-bold">Ada Tipe JIG ({{ count($tj['ada']) }})</button>
                            <button type="button" onclick="document.getElementById('tj-belum').classList.remove('hidden');document.getElementById('tj-ada').classList.add('hidden');" class="px-3 py-1 rounded-full bg-slate-100 text-slate-700 text-xs font-bold">Belum Ada Tipe JIG ({{ count($tj['belum']) }})</button>
                        </div>
                    </div>

                    <div id="tj-ada" class="overflow-x-auto max-h-[540px] border border-[#e3e6f0] rounded-lg">
                        <table class="w-full text-[11px]">
                            <thead class="sticky top-0 bg-[#f8f9fc]">
                                <tr class="text-slate-600 font-bold border-b border-[#e3e6f0]">
                                    <th class="py-2 px-2 text-center w-10">No</th>
                                    <th class="py-2 px-2 text-left">Type JIG</th>
                                    <th class="py-2 px-2 text-right">Jumlah JIG</th>
                                    <th class="py-2 px-2 text-left">OK / NG</th>
                                    <th class="py-2 px-2 text-left">List Part</th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse($tj['ada'] as $i => $j)
                                    <tr class="border-b border-[#e3e6f0] align-top hover:bg-slate-50">
                                        <td class="py-1.5 px-2 text-center text-slate-400">{{ $i + 1 }}</td>
                                        <td class="py-1.5 px-2 font-bold text-slate-800">{{ $j['tipe_jig'] }}</td>
                                        <td class="py-1.5 px-2 text-right font-mono font-bold">{{ $j['jml_jig'] }}</td>
                                        <td class="py-1.5 px-2 font-mono">
                                            <div class="text-emerald-700 font-bold">OKE {{ $j['oke'] }}</div>
                                            <div class="text-rose-700">NG {{ $j['ng'] }}</div>
                                        </td>
                                        <td class="py-1.5 px-2 text-[10.5px] text-slate-700">
                                            @forelse($j['parts'] as $pn)
                                                <div>- {{ $pn }}</div>
                                            @empty
                                                <span class="text-slate-400 italic">Belum ada part termapping</span>
                                            @endforelse
                                        </td>
                                    </tr>
                                @empty
                                    <tr><td colspan="5" class="py-6 text-center text-slate-400">Tidak ada data Tipe JIG.</td></tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>

                    <div id="tj-belum" class="hidden overflow-x-auto max-h-[540px] border border-[#e3e6f0] rounded-lg">
                        <table class="w-full text-[11px]">
                            <thead class="sticky top-0 bg-[#f8f9fc]">
                                <tr class="text-slate-600 font-bold border-b border-[#e3e6f0]">
                                    <th class="py-2 px-2 text-center w-10">No</th>
                                    <th class="py-2 px-2 text-left">Customer</th>
                                    <th class="py-2 px-2 text-left">Nama Part</th>
                                    <th class="py-2 px-2 text-left">Warna</th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse($tj['belum'] as $i => $b)
                                    <tr class="border-b border-[#e3e6f0] hover:bg-slate-50">
                                        <td class="py-1.5 px-2 text-center text-slate-400">{{ $i + 1 }}</td>
                                        <td class="py-1.5 px-2 font-bold">{{ $b['customer'] }}</td>
                                        <td class="py-1.5 px-2">{{ $b['partname'] }}</td>
                                        <td class="py-1.5 px-2">{{ $b['warna'] }}</td>
                                    </tr>
                                @empty
                                    <tr><td colspan="4" class="py-6 text-center text-slate-400">Semua part aktif sudah memiliki Tipe JIG.</td></tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </div>


                {{-- Modal Grafik Konsentrasi Harian & Penambahan Chemical (Rutin, Extra, Maintenance) --}}
                <div id="lab-chem-modal" class="fixed inset-0 bg-slate-900/60 z-50 hidden items-center justify-center p-4">
                    <div class="bg-white rounded-xl max-w-5xl w-full max-h-[90vh] overflow-y-auto p-5 shadow-2xl border border-[#e3e6f0] space-y-4">
                        <div class="flex items-start justify-between border-b border-[#e3e6f0] pb-2">
                            <div>
                                <div class="text-[10px] font-extrabold uppercase text-[#4e73df]">Grafik Konsentrasi &amp; Penambahan Chemical Harian</div>
                                <h3 id="lcm-title" class="text-sm font-extrabold text-slate-800">Memuat...</h3>
                            </div>
                            <button type="button" onclick="closeLabChemModal()" class="text-slate-400 hover:text-slate-700 text-xl leading-none">&times;</button>
                        </div>

                        <div class="h-[250px] relative">
                            <canvas id="lcm-canvas"></canvas>
                        </div>

                        <div class="space-y-1.5">
                            <div class="text-xs font-extrabold text-slate-700">Penambahan Chemical per Hari (Terpisah per Jenis)</div>
                            <div class="overflow-x-auto border border-[#e3e6f0] rounded-lg">
                                <table class="w-full text-[10.5px]" id="lcm-table"></table>
                            </div>
                        </div>
                    </div>
                </div>

            @elseif(in_array($mod, ['repair-jig', 'history-jig'], true))
                @php $jRows = $mod === 'repair-jig' ? ($ws['repair_jig'] ?? []) : ($ws['history_jig'] ?? []); @endphp
                <div class="bg-white rounded-xl border border-[#e3e6f0] p-4 space-y-4">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <div>
                            <h2 class="text-sm font-extrabold text-[#4e73df]">
                                {{ $mod === 'repair-jig' ? 'Repair JIG Aktif' : 'History Perbaikan JIG ('.$ws['year'].')' }} — Line {{ $prof['display'] }}
                            </h2>
                            <p class="text-xs text-slate-500">Data langsung dari `repair_jig` &amp; `tipe_jig` server ERP ({{ count($jRows) }} data).</p>
                        </div>
                    </div>
                    <div class="overflow-x-auto max-h-[520px] border border-[#e3e6f0] rounded-lg">
                        <table class="w-full text-[11px]">
                            <thead class="sticky top-0 bg-[#f8f9fc]">
                                <tr class="text-slate-600 font-bold border-b border-[#e3e6f0]">
                                    <th class="py-2 px-2 text-center w-10">No</th>
                                    <th class="py-2 px-2 text-left">Tipe JIG</th>
                                    <th class="py-2 px-2 text-center">ID JIG</th>
                                    <th class="py-2 px-2 text-center">Tgl Reject</th>
                                    <th class="py-2 px-2 text-center">Tgl Selesai</th>
                                    <th class="py-2 px-2 text-left">Masalah</th>
                                    <th class="py-2 px-2 text-left">Penyebab</th>
                                    <th class="py-2 px-2 text-left">Tindakan / Keterangan</th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse($jRows as $i => $jr)
                                    <tr class="border-b border-[#e3e6f0] hover:bg-slate-50">
                                        <td class="py-1.5 px-2 text-center text-slate-400">{{ $i + 1 }}</td>
                                        <td class="py-1.5 px-2 font-bold">{{ $jr['tipe_jig'] }}</td>
                                        <td class="py-1.5 px-2 text-center font-mono">#{{ $jr['id_jig'] }}</td>
                                        <td class="py-1.5 px-2 text-center font-mono">{{ $jr['tgl_riject'] }}</td>
                                        <td class="py-1.5 px-2 text-center font-mono">{{ $jr['tgl_selesai'] ?: 'Belum Selesai' }}</td>
                                        <td class="py-1.5 px-2">{{ $jr['masalah'] }}</td>
                                        <td class="py-1.5 px-2">{{ $jr['penyebab'] }}</td>
                                        <td class="py-1.5 px-2">{{ $jr['keterangan'] }}</td>
                                    </tr>
                                @empty
                                    <tr><td colspan="8" class="py-6 text-center text-slate-400">Tidak ada data repair JIG untuk periode ini.</td></tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </div>


                {{-- Modal Grafik Konsentrasi Harian & Penambahan Chemical (Rutin, Extra, Maintenance) --}}
                <div id="lab-chem-modal" class="fixed inset-0 bg-slate-900/60 z-50 hidden items-center justify-center p-4">
                    <div class="bg-white rounded-xl max-w-5xl w-full max-h-[90vh] overflow-y-auto p-5 shadow-2xl border border-[#e3e6f0] space-y-4">
                        <div class="flex items-start justify-between border-b border-[#e3e6f0] pb-2">
                            <div>
                                <div class="text-[10px] font-extrabold uppercase text-[#4e73df]">Grafik Konsentrasi &amp; Penambahan Chemical Harian</div>
                                <h3 id="lcm-title" class="text-sm font-extrabold text-slate-800">Memuat...</h3>
                            </div>
                            <button type="button" onclick="closeLabChemModal()" class="text-slate-400 hover:text-slate-700 text-xl leading-none">&times;</button>
                        </div>

                        <div class="h-[250px] relative">
                            <canvas id="lcm-canvas"></canvas>
                        </div>

                        <div class="space-y-1.5">
                            <div class="text-xs font-extrabold text-slate-700">Penambahan Chemical per Hari (Terpisah per Jenis)</div>
                            <div class="overflow-x-auto border border-[#e3e6f0] rounded-lg">
                                <table class="w-full text-[10.5px]" id="lcm-table"></table>
                            </div>
                        </div>
                    </div>
                </div>

            @elseif($mod === 'stok-material')
                @php $sm = $ws['stok_material'] ?? null; $smRows = $sm['rows'] ?? []; @endphp
                <div class="bg-white rounded-xl border border-[#e3e6f0] p-4 space-y-4">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <div>
                            <h2 class="text-sm font-extrabold text-[#4e73df]">Stok Material &amp; Finish Good — Line {{ $prof['display'] }}</h2>
                            <p class="text-xs text-slate-500">Rekap Incoming, Produksi, Inspeksi OK, Delivery, dan Stok Finish Good per part ({{ count($smRows) }} part).</p>
                        </div>
                    </div>
                    <div class="overflow-x-auto max-h-[520px] border border-[#e3e6f0] rounded-lg">
                        <table class="w-full text-[11px]">
                            <thead class="sticky top-0 bg-[#f8f9fc]">
                                <tr class="text-slate-600 font-bold border-b border-[#e3e6f0]">
                                    <th class="py-2 px-2 text-center w-10">No</th>
                                    <th class="py-2 px-2 text-left">Customer</th>
                                    <th class="py-2 px-2 text-left">Nama Part</th>
                                    <th class="py-2 px-2 text-right">Incoming</th>
                                    <th class="py-2 px-2 text-right">Produksi</th>
                                    <th class="py-2 px-2 text-right">Inspeksi OK</th>
                                    <th class="py-2 px-2 text-right">Delivery</th>
                                    <th class="py-2 px-2 text-right">Stok FG</th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse($smRows as $r)
                                    <tr class="border-b border-[#e3e6f0] hover:bg-slate-50">
                                        <td class="py-1.5 px-2 text-center text-slate-400">{{ $r['no'] }}</td>
                                        <td class="py-1.5 px-2 font-mono">{{ $r['customer_id'] }}</td>
                                        <td class="py-1.5 px-2 font-semibold">{{ $r['part_name'] }}</td>
                                        <td class="py-1.5 px-2 text-right font-mono">{{ number_format($r['incoming'], 0, ',', '.') }}</td>
                                        <td class="py-1.5 px-2 text-right font-mono">{{ number_format($r['production'], 0, ',', '.') }}</td>
                                        <td class="py-1.5 px-2 text-right font-mono text-emerald-700">{{ number_format($r['ok'], 0, ',', '.') }}</td>
                                        <td class="py-1.5 px-2 text-right font-mono">{{ number_format($r['delivery'], 0, ',', '.') }}</td>
                                        <td class="py-1.5 px-2 text-right font-mono font-bold">{{ number_format($r['stock_fg'], 0, ',', '.') }}</td>
                                    </tr>
                                @empty
                                    <tr><td colspan="8" class="py-6 text-center text-slate-400">Tidak ada data stok material.</td></tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </div>


                {{-- Modal Grafik Konsentrasi Harian & Penambahan Chemical (Rutin, Extra, Maintenance) --}}
                <div id="lab-chem-modal" class="fixed inset-0 bg-slate-900/60 z-50 hidden items-center justify-center p-4">
                    <div class="bg-white rounded-xl max-w-5xl w-full max-h-[90vh] overflow-y-auto p-5 shadow-2xl border border-[#e3e6f0] space-y-4">
                        <div class="flex items-start justify-between border-b border-[#e3e6f0] pb-2">
                            <div>
                                <div class="text-[10px] font-extrabold uppercase text-[#4e73df]">Grafik Konsentrasi &amp; Penambahan Chemical Harian</div>
                                <h3 id="lcm-title" class="text-sm font-extrabold text-slate-800">Memuat...</h3>
                            </div>
                            <button type="button" onclick="closeLabChemModal()" class="text-slate-400 hover:text-slate-700 text-xl leading-none">&times;</button>
                        </div>

                        <div class="h-[250px] relative">
                            <canvas id="lcm-canvas"></canvas>
                        </div>

                        <div class="space-y-1.5">
                            <div class="text-xs font-extrabold text-slate-700">Penambahan Chemical per Hari (Terpisah per Jenis)</div>
                            <div class="overflow-x-auto border border-[#e3e6f0] rounded-lg">
                                <table class="w-full text-[10.5px]" id="lcm-table"></table>
                            </div>
                        </div>
                    </div>
                </div>

            @elseif($mod === 'balikan')
                <div class="bg-white rounded-xl border border-[#e3e6f0] p-4 space-y-4">
                    <div class="flex flex-wrap items-center justify-between gap-3">
                        <div>
                            <h2 class="text-sm font-extrabold text-[#4e73df]">
                                Balikan Customer / Part Claim — Line {{ $prof['display'] }}
                            </h2>
                            <p class="text-xs text-slate-500">
                                Daftar part claim (retur NG) dari customer sesuai line produksi, dikelompokkan berdasarkan
                                <b>Tanggal → Nama Part → Customer</b>. Setiap part menampilkan nomor surat jalan asal dan jumlah claim dalam satuan PCS.
                            </p>
                        </div>
                        <div class="flex items-center gap-2">
                            <span class="px-2.5 py-0.5 rounded text-[10px] font-bold bg-blue-50 text-[#4e73df]">{{ count($ws['customer_returns']) }} Tanggal Claim</span>
                            <span class="px-2.5 py-0.5 rounded text-[10px] font-bold bg-rose-50 text-rose-700">{{ number_format((float) array_sum(array_column($ws['customer_returns'], 'total_pcs')), 0, ',', '.') }} PCS Claim</span>
                        </div>
                    </div>

                    {{-- Rangkuman total claim --}}
                    @php
                        $crTotalPcs = (float) array_sum(array_column($ws['customer_returns'], 'total_pcs'));
                        $crTotalDm2 = (float) array_sum(array_column($ws['customer_returns'], 'total_dm2'));
                        $crTotalClaim = (int) array_sum(array_column($ws['customer_returns'], 'claim_count'));
                        $crPartNames = [];
                        foreach ($ws['customer_returns'] as $crDate) {
                            foreach ($crDate['part_groups'] as $crPart) {
                                $crPartNames[$crPart['nama_part']] = $crPart['part_code'];
                            }
                        }
                    @endphp
                    <div class="grid grid-cols-2 sm:grid-cols-4 gap-3">
                        <div class="p-3 rounded-lg bg-rose-50 border border-rose-200">
                            <div class="text-[10px] text-rose-700 font-bold">Total Claim (PCS)</div>
                            <div class="text-xl font-extrabold font-mono text-rose-800">{{ number_format($crTotalPcs, 0, ',', '.') }}</div>
                        </div>
                        <div class="p-3 rounded-lg bg-[#f8f9fc] border border-[#e3e6f0]">
                            <div class="text-[10px] text-slate-500 font-bold">Total Claim (dm²)</div>
                            <div class="text-xl font-extrabold font-mono">{{ number_format($crTotalDm2, 1, ',', '.') }}</div>
                        </div>
                        <div class="p-3 rounded-lg bg-blue-50 border border-blue-200">
                            <div class="text-[10px] text-[#4e73df] font-bold">Jumlah Part Claim</div>
                            <div class="text-xl font-extrabold font-mono text-[#4e73df]">{{ count($crPartNames) }}</div>
                        </div>
                        <div class="p-3 rounded-lg bg-amber-50 border border-amber-200">
                            <div class="text-[10px] text-amber-800 font-bold">Total Dokumen Claim</div>
                            <div class="text-xl font-extrabold font-mono text-amber-900">{{ $crTotalClaim }}</div>
                        </div>
                    </div>

                    {{-- Daftar Part Claim: Tanggal → Nama Part → Customer --}}
                    <div class="overflow-x-auto border border-[#e3e6f0] rounded-xl">
                        <table class="w-full text-left border-collapse text-xs">
                            <thead>
                                <tr class="bg-[#f8f9fc] text-slate-600 font-bold border-b border-[#e3e6f0]">
                                    <th class="py-2.5 px-3">Tanggal Claim</th>
                                    <th class="py-2.5 px-3">Nama Part</th>
                                    <th class="py-2.5 px-3">Customer</th>
                                    <th class="py-2.5 px-3">No. Surat Jalan</th>
                                    <th class="py-2.5 px-3">Jenis NG</th>
                                    <th class="py-2.5 px-3 text-right">Jumlah (PCS)</th>
                                    <th class="py-2.5 px-3 text-right">Luas (dm²)</th>
                                    <th class="py-2.5 px-3">Status</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-[#e3e6f0]">
                                @forelse($ws['customer_returns'] as $crDate)
                                    {{-- Baris ringkasan per tanggal --}}
                                    <tr class="bg-blue-50 font-bold text-[#4e73df] border-b border-blue-200">
                                        <td class="py-2 px-3" colspan="8">
                                            <i data-lucide="calendar" class="w-3.5 h-3.5 inline mr-1.5 opacity-70"></i>
                                            {{ $crDate['return_date'] }}
                                            <span class="float-right text-xs text-slate-400 font-normal">
                                                {{ $crDate['claim_count'] }} claim • {{ number_format($crDate['total_pcs'], 0, ',', '.') }} PCS • {{ number_format($crDate['total_dm2'], 1, ',', '.') }} dm²
                                            </span>
                                        </td>
                                    </tr>

                                    @foreach($crDate['part_groups'] as $crPart)
                                        @php
                                            $crPartRows = 0;
                                            foreach ($crPart['customers'] as $crCust) {
                                                $crPartRows += count($crCust['items']);
                                            }
                                        @endphp
                                        @foreach($crPart['customers'] as $crCust)
                                            @php
                                                $crCustRows = count($crCust['items']);
                                            @endphp
                                            @foreach($crCust['items'] as $crIdx => $crItem)
                                                <tr class="{{ $crIdx % 2 === 0 ? 'bg-white' : 'bg-slate-50/50' }} hover:bg-blue-25">
                                                    {{-- Tanggal (rowspan per tanggal) --}}
                                                    @if($crIdx === 0 && $crCustRows === $crPartRows)
                                                        <td class="py-2 px-3 font-mono font-bold text-slate-700 align-top" rowspan="{{ $crPartRows }}">
                                                            {{ $crDate['return_date'] }}
                                                        </td>
                                                    @endif

                                                    {{-- Nama Part (rowspan per part) --}}
                                                    @if($crIdx === 0)
                                                        <td class="py-2 px-3 font-bold text-slate-800 align-top" rowspan="{{ $crCustRows }}">
                                                            <div>{{ $crPart['nama_part'] }}</div>
                                                            <div class="text-[10px] text-slate-500 font-mono mt-0.5">{{ $crPart['part_code'] }}</div>
                                                        </td>

                                                        {{-- Customer (rowspan per customer) --}}
                                                        <td class="py-2 px-3 align-top" rowspan="{{ $crCustRows }}">
                                                            <span class="inline-flex items-center gap-1.5 px-2 py-0.5 rounded-full bg-slate-100 text-slate-700 text-[10px] font-bold border border-[#d1d3e2]">
                                                                {{ $crCust['customer_name'] }}
                                                            </span>
                                                        </td>
                                                    @endif

                                                    {{-- Nomor Surat Jalan --}}
                                                    <td class="py-2 px-3 font-mono font-bold text-[#4e73df]">{{ $crItem['nomor_surat_jalan'] }}</td>

                                                    {{-- Jenis NG --}}
                                                    <td class="py-2 px-3">
                                                        <div class="font-semibold uppercase text-[10px] text-rose-700">{{ $crItem['ng_type'] }}</div>
                                                        <div class="text-[10px] text-slate-500 mt-0.5">{{ \Illuminate\Support\Str::limit($crItem['ng_description'], 40) }}</div>
                                                    </td>

                                                    {{-- Jumlah PCS --}}
                                                    <td class="py-2 px-3 font-mono text-right font-bold">{{ number_format($crItem['qty_pcs'], 0, ',', '.') }}</td>

                                                    {{-- Luas dm² --}}
                                                    <td class="py-2 px-3 font-mono text-right">{{ number_format($crItem['qty_dm2'], 1, ',', '.') }}</td>

                                                    {{-- Status --}}
                                                    <td class="py-2 px-3">
                                                        <span class="px-2 py-0.5 rounded text-[10px] font-bold {{ $crItem['status'] === 'credited' ? 'bg-emerald-100 text-emerald-800' : ($crItem['status'] === 'scrapped' ? 'bg-rose-100 text-rose-800' : ($crItem['status'] === 'reworked' ? 'bg-blue-100 text-blue-800' : 'bg-amber-100 text-amber-800')) }}">
                                                            {{ $crItem['status'] }}
                                                        </span>
                                                    </td>
                                                </tr>
                                            @endforeach
                                        @endforeach

                                        {{-- Subtotal per nama part --}}
                                        <tr class="bg-amber-50 font-bold border-t border-amber-200">
                                            <td class="py-1.5 px-3" colspan="3">Subtotal {{ $crPart['nama_part'] }} ({{ $crPart['part_code'] }})</td>
                                            <td class="py-1.5 px-3 font-mono text-[10px]">{{ $crPart['sj_numbers']->implode(', ') }}</td>
                                            <td class="py-1.5 px-3"></td>
                                            <td class="py-1.5 px-3 font-mono text-right">{{ number_format($crPart['total_pcs'], 0, ',', '.') }}</td>
                                            <td class="py-1.5 px-3 font-mono text-right">{{ number_format($crPart['total_dm2'], 1, ',', '.') }}</td>
                                            <td class="py-1.5 px-3"></td>
                                        </tr>
                                    @endforeach
                                @empty
                                    <tr>
                                        <td colspan="8" class="py-6 text-center text-slate-400">
                                            <i data-lucide="undo-2" class="w-5 h-5 mx-auto mb-1 opacity-40"></i>
                                            <div>Belum ada part claim / balikan customer untuk Line {{ $prof['display'] }} bulan ini.</div>
                                            <div class="text-[10px] text-slate-400 mt-1">Data muncul dari tabel part_returns yang terhubung ke surat jalan customer.</div>
                                        </td>
                                    </tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>

                    <div class="mt-3 text-[10px] text-slate-400">
                        <i data-lucide="info" class="w-3 h-3 inline mr-1 opacity-50"></i>
                        Sumber data: <b>part_returns</b> (Part Claim customer) → <b>surat_jalans</b> (No. Surat Jalan) → <b>parts</b> (Nama Part) → <b>production_trials</b> → <b>production_lines</b> (Line Produksi). Jumlah claim dinyatakan dalam PCS dan luas dm².
                    </div>
                </div>

            @elseif(in_array($mod, ['inspeksi', 'quality-inspeksi'], true))
                <div class="bg-white rounded-xl border border-[#e3e6f0] p-4 space-y-4">
                    <div class="flex flex-wrap items-center justify-between gap-3">
                        <div>
                            <h2 class="text-sm font-extrabold text-[#4e73df]">
                                Inspeksi Kualitas, NG Internal & Kepatuhan QCPC — Line {{ $prof['display'] }}
                            </h2>
                            <p class="text-xs text-slate-500">
                                Detail inspeksi per hanger/lot proses loading per shift, dikelompokkan berdasarkan Shift/Tanggal → ID Part dan Warna.
                                Jam loading dari waktu input loading, jam inspeksi dari shift waktu.
                            </p>
                        </div>
                        <div class="flex items-center gap-2">
                            <span class="px-2.5 py-0.5 rounded text-[10px] font-bold {{ count($ws['inspection_details']) > 0 ? 'bg-emerald-100 text-emerald-800' : 'bg-slate-100 text-slate-600' }}">{{ count($ws['inspection_details']) }}</span>
                            <span class="px-2.5 py-0.5 rounded text-[10px] font-bold bg-blue-50 text-[#4e73df]">{{ array_sum(array_column($ws['inspection_details'], 'shift_count')) }} Hanger/Lot</span>
                        </div>
                    </div>

                    @php
                        $ngKpiModel = \App\Models\Kpi::where('code', 'NG-'.$prof['slug'])->orWhere('code', 'NG-'.strtoupper($prof['slug']))->first();
                        $scoringSvc = app(\App\Services\KpiScoringService::class);
                        $ng12Rows = collect($ws['history_12'] ?? [])->map(function ($h) use ($ngKpiModel, $scoringSvc) {
                            $tgt = $h['ng_target'] !== null ? (float) $h['ng_target'] : ($ngKpiModel?->default_target !== null ? (float) $ngKpiModel->default_target : null);
                            $act = $h['ng_actual'] !== null ? (float) $h['ng_actual'] : null;
                            $ach = ($ngKpiModel && $tgt !== null && $act !== null) ? $scoringSvc->achievement($ngKpiModel, $tgt, $act) : null;
                            $achPct = $ach !== null ? round($ach * 100, 1) : null;
                            $score = ($ngKpiModel && $ach !== null) ? $scoringSvc->score($ngKpiModel, $ach) : null;
                            return [
                                'month' => (int) $h['month'],
                                'label' => $h['label'],
                                'target' => $tgt,
                                'actual' => $act,
                                'ach_pct' => $achPct,
                                'score' => $score,
                            ];
                        });
                        $curNgKpi = $ng12Rows->firstWhere('month', (int) $ws['month']);
                    @endphp

                    <div class="grid grid-cols-2 sm:grid-cols-5 gap-3">
                        <div class="p-3 rounded-lg bg-amber-50 border border-amber-200"><div class="text-[10px] text-amber-800 font-bold">NG Aktual ({{ $ws['month_name'] }})</div><div class="text-xl font-extrabold font-mono">{{ $apis['quality_ng']['ng_actual_pct'] ?? '-' }}%</div></div>
                        <div class="p-3 rounded-lg bg-[#f8f9fc] border border-[#e3e6f0]"><div class="text-[10px] text-slate-500 font-bold">Target NG OPAC</div><div class="text-xl font-extrabold font-mono">{{ $apis['quality_ng']['ng_target_pct'] ?? '-' }}%</div></div>
                        <div class="p-3 rounded-lg bg-emerald-50 border border-emerald-200"><div class="text-[10px] text-emerald-700 font-bold">Quality OEE</div><div class="text-xl font-extrabold font-mono text-emerald-800">{{ number_format((float) ($apis['quality_ng']['quality_oee_pct'] ?? 99), 2) }}%</div></div>
                        <div class="p-3 rounded-lg bg-blue-50 border border-blue-200"><div class="text-[10px] text-[#4e73df] font-bold">Kepatuhan QCPC</div><div class="text-xl font-extrabold font-mono text-[#4e73df]">{{ number_format((float) ($qcpc['overall_compliance_pct'] ?? 0), 1) }}%</div></div>
                        <div class="p-3 rounded-lg bg-indigo-50 border border-indigo-200">
                            <div class="text-[10px] text-indigo-800 font-bold">Nilai KPI NG ({{ $ngKpiModel?->code ?? 'NG' }})</div>
                            <div class="text-xl font-extrabold font-mono text-indigo-900">
                                {{ $curNgKpi && $curNgKpi['score'] !== null ? number_format((float) $curNgKpi['score'], 2, ',', '.') : '-' }}
                                <span class="text-xs font-bold text-indigo-600">({{ $curNgKpi && $curNgKpi['ach_pct'] !== null ? $curNgKpi['ach_pct'].'%' : '-' }})</span>
                            </div>
                            <div class="text-[9.5px] text-indigo-600 font-mono">Bobot: {{ number_format((float) ($ngKpiModel?->weight ?? 0), 2, ',', '.') }}%</div>
                        </div>
                    </div>

                    {{-- Grafik Garis 12 Bulan: NG Aktual (%) vs Garis Target NG (%) & Nilai KPI --}}
                    <div class="rounded-xl border border-[#e3e6f0] bg-[#f8f9fc]/60 p-4 space-y-3">
                        <div class="flex flex-wrap items-center justify-between gap-2">
                            <div>
                                <h3 class="text-xs font-extrabold text-[#4e73df]">Grafik Garis Tren NG Internal &amp; Nilai KPI — 12 Bulan ({{ $ws['year'] }})</h3>
                                <p class="text-[11px] text-slate-500">Perbandingan NG Aktual (%) vs Garis Target NG OPAC (%) dan pencapaian nilai KPI tiap bulan.</p>
                            </div>
                            <span class="px-2 py-0.5 rounded bg-indigo-50 text-indigo-700 border border-indigo-200 text-[10px] font-bold">
                                Polaritas: Min (Makin Rendah Makin Baik)
                            </span>
                        </div>
                        <div class="h-[240px] relative bg-white rounded-lg border border-[#e3e6f0] p-2">
                            <canvas id="inspeksi-12m-chart"></canvas>
                        </div>
                        <div class="overflow-x-auto bg-white rounded-lg border border-[#e3e6f0]">
                            <table class="w-full text-[10.5px] border-collapse">
                                <thead>
                                    <tr class="bg-[#f8f9fc] text-slate-600 font-bold border-b border-[#e3e6f0]">
                                        <th class="py-1.5 px-2 text-left">Indikator ({{ $ws['year'] }})</th>
                                        @foreach($ng12Rows as $nr)
                                            <th class="py-1.5 px-1.5 text-right {{ $nr['month'] === (int) $ws['month'] ? 'bg-blue-50 text-[#4e73df]' : '' }}">{{ $nr['label'] }}</th>
                                        @endforeach
                                    </tr>
                                </thead>
                                <tbody>
                                    <tr class="border-b border-[#e3e6f0]">
                                        <td class="py-1 px-2 font-bold text-rose-700">Target NG (%)</td>
                                        @foreach($ng12Rows as $nr)
                                            <td class="py-1 px-1.5 text-right font-mono text-rose-600">{{ $nr['target'] !== null ? number_format($nr['target'], 2, ',', '.') : '-' }}</td>
                                        @endforeach
                                    </tr>
                                    <tr class="border-b border-[#e3e6f0]">
                                        <td class="py-1 px-2 font-bold text-slate-800">NG Aktual (%)</td>
                                        @foreach($ng12Rows as $nr)
                                            <td class="py-1 px-1.5 text-right font-mono font-bold {{ $nr['actual'] !== null && $nr['target'] !== null && $nr['actual'] > $nr['target'] ? 'text-rose-600' : 'text-slate-800' }}">{{ $nr['actual'] !== null ? number_format($nr['actual'], 2, ',', '.') : '-' }}</td>
                                        @endforeach
                                    </tr>
                                    <tr class="border-b border-[#e3e6f0] bg-slate-50/70">
                                        <td class="py-1 px-2 font-semibold text-slate-600">Pencapaian KPI (%)</td>
                                        @foreach($ng12Rows as $nr)
                                            <td class="py-1 px-1.5 text-right font-mono {{ $nr['ach_pct'] !== null && $nr['ach_pct'] >= 100 ? 'text-emerald-700 font-bold' : 'text-amber-700' }}">{{ $nr['ach_pct'] !== null ? number_format($nr['ach_pct'], 1, ',', '.').'%' : '-' }}</td>
                                        @endforeach
                                    </tr>
                                    <tr class="bg-indigo-50/50">
                                        <td class="py-1 px-2 font-extrabold text-indigo-800">Nilai KPI</td>
                                        @foreach($ng12Rows as $nr)
                                            <td class="py-1 px-1.5 text-right font-mono font-extrabold text-indigo-800">{{ $nr['score'] !== null ? number_format($nr['score'], 2, ',', '.') : '-' }}</td>
                                        @endforeach
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                    </div>

                    <script>
                        document.addEventListener('DOMContentLoaded', () => {
                            const canvas = document.getElementById('inspeksi-12m-chart');
                            if (!canvas || typeof Chart === 'undefined') return;
                            const rows = @json($ng12Rows->values());
                            new Chart(canvas.getContext('2d'), {
                                type: 'line',
                                data: {
                                    labels: rows.map(r => r.label),
                                    datasets: [
                                        {
                                            label: 'NG Aktual (%)',
                                            data: rows.map(r => r.actual),
                                            borderColor: '#4e73df',
                                            backgroundColor: 'rgba(78, 115, 223, 0.12)',
                                            borderWidth: 2.5,
                                            pointRadius: 4,
                                            tension: 0.25,
                                            fill: true,
                                            spanGaps: true,
                                            yAxisID: 'y',
                                        },
                                        {
                                            label: 'Garis Target NG (%)',
                                            data: rows.map(r => r.target),
                                            borderColor: '#e74a3b',
                                            borderDash: [6, 4],
                                            borderWidth: 2,
                                            pointRadius: 2,
                                            fill: false,
                                            spanGaps: true,
                                            yAxisID: 'y',
                                        },
                                        {
                                            label: 'Nilai KPI',
                                            data: rows.map(r => r.score),
                                            borderColor: '#1cc88a',
                                            backgroundColor: 'rgba(28, 200, 138, 0.1)',
                                            borderWidth: 2,
                                            pointRadius: 3.5,
                                            tension: 0.2,
                                            fill: false,
                                            spanGaps: true,
                                            yAxisID: 'y1',
                                        }
                                    ]
                                },
                                options: {
                                    responsive: true,
                                    maintainAspectRatio: false,
                                    interaction: { mode: 'index', intersect: false },
                                    plugins: { legend: { position: 'bottom', labels: { boxWidth: 12, font: { size: 11 } } } },
                                    scales: {
                                        y: { type: 'linear', position: 'left', beginAtZero: true, title: { display: true, text: 'NG (%)', font: { size: 10 } } },
                                        y1: { type: 'linear', position: 'right', beginAtZero: true, grid: { drawOnChartArea: false }, title: { display: true, text: 'Nilai KPI', font: { size: 10 } } }
                                    }
                                }
                            });
                        });
                    </script>

                    @if($qcpc)
                        <div class="grid grid-cols-2 sm:grid-cols-4 gap-2.5">
                            @foreach($qcpc['parameters'] as $qp)
                                <div class="p-3 rounded-lg border border-[#e3e6f0] bg-[#f8f9fc]">
                                    <div class="text-[10px] font-bold text-slate-600">{{ $qp['label'] }}</div>
                                    <div class="text-lg font-extrabold font-mono text-slate-900 mt-0.5">{{ number_format((float) $qp['score'], 1) }}%</div>
                                    <div class="text-[10px] text-slate-500 font-mono">{{ $qp['metric'] }}</div>
                                </div>
                            @endforeach
                        </div>
                    @endif

                    {{-- Detail Inspeksi per Hanger/Lot, grouped by Shift/Tanggal → Part ID + Warna --}}
                    <div class="overflow-x-auto border border-[#e3e6f0] rounded-xl">
                        <table class="w-full text-left border-collapse text-xs">
                            <thead>
                                <tr class="bg-[#f8f9fc] text-slate-600 font-bold border-b border-[#e3e6f0]">
                                    <th class="py-2.5 px-3">Shift / Tanggal</th>
                                    <th class="py-2.5 px-3">Part ID / Nama Part</th>
                                    <th class="py-2.5 px-3">Warna</th>
                                    <th class="py-2.5 px-3">Hanger / Lot</th>
                                    <th class="py-2.5 px-3 text-center">Jam Loading</th>
                                    <th class="py-2.5 px-3 text-center">Jam Inspeksi</th>
                                    <th class="py-2.5 px-3 text-right">Qty (PCS)</th>
                                    <th class="py-2.5 px-3 text-right">Luas (dm²)</th>
                                    <th class="py-2.5 px-3 text-right">OK (PCS)</th>
                                    <th class="py-2.5 px-3 text-right">OK (dm²)</th>
                                    <th class="py-2.5 px-3 text-right">NG (PCS)</th>
                                    <th class="py-2.5 px-3 text-right">NG (dm²)</th>
                                    <th class="py-2.5 px-3">Status</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-[#e3e6f0]">
                                @forelse($ws['inspection_details'] as $shiftGroup)
                                    {{-- Shift / Tanggal header row --}}
                                    <tr class="bg-blue-50 font-bold text-[#4e73df] border-b border-blue-200">
                                        <td class="py-2 px-3" colspan="13">
                                            <i data-lucide="clock" class="w-3.5 h-3.5 inline mr-1.5 opacity-70"></i>
                                            {{ $shiftGroup['shift_code'] }} · {{ $shiftGroup['shift_date'] }}
                                            <span class="text-[10px] text-slate-500 font-normal ml-2">({{ $shiftGroup['shift_time'] }})</span>
                                            <span class="float-right text-xs text-slate-400 font-normal">
                                                {{ $shiftGroup['shift_count'] }} item • {{ number_format($shiftGroup['shift_total_qty'], 0, ',', '.') }} PCS • {{ number_format($shiftGroup['shift_total_dm'], 1, ',', '.') }} dm²
                                                • <span class="text-emerald-700 font-bold">OK {{ number_format($shiftGroup['shift_total_ok_pcs'], 0, ',', '.') }} PCS / {{ number_format($shiftGroup['shift_total_ok_dm'], 1, ',', '.') }} dm²</span>
                                                • <span class="text-rose-700 font-bold">NG {{ number_format($shiftGroup['shift_total_ng_pcs'], 0, ',', '.') }} PCS / {{ number_format($shiftGroup['shift_total_ng_dm'], 1, ',', '.') }} dm²</span>
                                            </span>
                                        </td>
                                    </tr>

                                    @forelse($shiftGroup['groups'] as $partGroup)
                                        @php
                                            $partRowspan = $partGroup['hangers_lots']->count();
                                        @endphp
                                        @foreach($partGroup['hangers_lots'] as $idx => $item)
                                            <tr class="{{ $cycle = $idx % 2 === 0 ? 'bg-white' : 'bg-slate-50/50' }} hover:bg-blue-25">
                                                {{-- Part ID / Nama Part (rowspan on first row of part group) --}}
                                                @if($idx === 0)
                                                    <td class="py-2 px-3 font-bold text-slate-800" rowspan="{{ $partRowspan }}">
                                                        <div class="font-mono">{{ $partGroup['part_id'] }}</div>
                                                        <div class="text-[10px] text-slate-500 mt-0.5">{{ $partGroup['nama_part'] }}</div>
                                                    </td>
                                                    {{-- Warna (rowspan on first row of part group) --}}
                                                    <td class="py-2 px-3 font-semibold" rowspan="{{ $partRowspan }}">
                                                        <span class="inline-flex items-center gap-1.5 px-2 py-0.5 rounded-full bg-slate-100 text-slate-700 text-[10px] font-bold border border-[#d1d3e2]">
                                                            {{ $partGroup['warna'] }}
                                                        </span>
                                                    </td>
                                                @endif

                                                {{-- Hanger / Lot --}}
                                                <td class="py-2 px-3 font-mono">{{ $item['id_hanger'] }} / {{ $item['no_lot'] }}</td>

                                                {{-- Jam Loading --}}
                                                <td class="py-2 px-3 font-mono text-center">{{ $item['jam_loading'] !== '-' ? \Carbon\Carbon::parse($item['jam_loading'])->format('d-m-Y H:i') : $item['shift_date'].' '.$item['shift_time'] }}</td>

                                                {{-- Jam Inspeksi --}}
                                                <td class="py-2 px-3 font-mono text-center">{{ $item['jam_inspeksi'] }}</td>

                                                {{-- Qty --}}
                                                <td class="py-2 px-3 font-mono text-right">{{ number_format($item['qty_pcs'], 0, ',', '.') }}</td>

                                                {{-- Luas dm² --}}
                                                <td class="py-2 px-3 font-mono text-right">{{ number_format($item['luas_dm'], 1, ',', '.') }}</td>

                                                {{-- OK (PCS) --}}
                                                <td class="py-2 px-3 font-mono text-right text-emerald-700 font-bold">{{ number_format($item['ok_pcs'], 0, ',', '.') }}</td>

                                                {{-- OK (dm²) --}}
                                                <td class="py-2 px-3 font-mono text-right text-emerald-700">{{ number_format($item['ok_dm'], 1, ',', '.') }}</td>

                                                {{-- NG (PCS) --}}
                                                <td class="py-2 px-3 font-mono text-right text-rose-700 font-bold">{{ number_format($item['ng_pcs'], 0, ',', '.') }}</td>

                                                {{-- NG (dm²) --}}
                                                <td class="py-2 px-3 font-mono text-right text-rose-700">{{ number_format($item['ng_dm'], 1, ',', '.') }}</td>

                                                {{-- Status --}}
                                                <td class="py-2 px-3">
                                                    <span class="px-2 py-0.5 rounded text-[10px] font-bold {{ $item['status'] === 'Selesai Diinspeksi' ? 'bg-emerald-100 text-emerald-800' : ($item['status'] === 'Belum Diinspeksi' ? 'bg-rose-100 text-rose-800' : 'bg-slate-100 text-slate-700') }}">
                                                        {{ $item['status'] }}
                                                    </span>
                                                </td>
                                            </tr>
                                        @endforeach
                                        {{-- Part total row --}}
                                        <tr class="bg-amber-50 font-bold border-t border-amber-200">
                                            <td class="py-2 px-3" colspan="2">Total {{ $partGroup['nama_part'] }} ({{ $partGroup['warna'] }})</td>
                                            <td class="py-2 px-3 text-center">{{ $partGroup['count'] }} item</td>
                                            <td class="py-2 px-3"></td>
                                            <td class="py-2 px-3"></td>
                                            <td class="py-2 px-3"></td>
                                            <td class="py-2 px-3 font-mono text-right">{{ number_format($partGroup['total_qty'], 0, ',', '.') }}</td>
                                            <td class="py-2 px-3 font-mono text-right">{{ number_format($partGroup['total_dm'], 1, ',', '.') }}</td>
                                            <td class="py-2 px-3 font-mono text-right text-emerald-700">{{ number_format($partGroup['total_ok_pcs'], 0, ',', '.') }}</td>
                                            <td class="py-2 px-3 font-mono text-right text-emerald-700">{{ number_format($partGroup['total_ok_dm'], 1, ',', '.') }}</td>
                                            <td class="py-2 px-3 font-mono text-right text-rose-700">{{ number_format($partGroup['total_ng_pcs'], 0, ',', '.') }}</td>
                                            <td class="py-2 px-3 font-mono text-right text-rose-700">{{ number_format($partGroup['total_ng_dm'], 1, ',', '.') }}</td>
                                            <td class="py-2 px-3"></td>
                                        </tr>
                                    @empty
                                        <tr>
                                            <td colspan="13" class="py-4 text-center text-slate-400">Belum ada part dalam shift {{ $shiftGroup['shift_code'] }}.</td>
                                        </tr>
                                    @endforelse

                                    {{-- Shift total row + % NG --}}
                                    <tr class="bg-emerald-50 font-bold border-t-2 border-emerald-400">
                                        <td class="py-2 px-3" colspan="3">Total Shift {{ $shiftGroup['shift_code'] }} · {{ $shiftGroup['shift_date'] }}</td>
                                        <td class="py-2 px-3 text-center">{{ $shiftGroup['shift_count'] }} item</td>
                                        <td class="py-2 px-3"></td>
                                        <td class="py-2 px-3"></td>
                                        <td class="py-2 px-3 font-mono text-right">{{ number_format($shiftGroup['shift_total_qty'], 0, ',', '.') }}</td>
                                        <td class="py-2 px-3 font-mono text-right">{{ number_format($shiftGroup['shift_total_dm'], 1, ',', '.') }}</td>
                                        <td class="py-2 px-3 font-mono text-right text-emerald-700">{{ number_format($shiftGroup['shift_total_ok_pcs'], 0, ',', '.') }}</td>
                                        <td class="py-2 px-3 font-mono text-right text-emerald-700">{{ number_format($shiftGroup['shift_total_ok_dm'], 1, ',', '.') }}</td>
                                        <td class="py-2 px-3 font-mono text-right text-rose-700">{{ number_format($shiftGroup['shift_total_ng_pcs'], 0, ',', '.') }}</td>
                                        <td class="py-2 px-3 font-mono text-right text-rose-700">{{ number_format($shiftGroup['shift_total_ng_dm'], 1, ',', '.') }}</td>
                                        <td class="py-2 px-3"></td>
                                    </tr>
                                    {{-- Baris rangkuman % NG per shift --}}
                                    <tr class="bg-slate-100 text-[10px] font-bold text-slate-700">
                                        <td class="py-1.5 px-3" colspan="12">
                                            Rangkuman NG Shift {{ $shiftGroup['shift_code'] }} ({{ $shiftGroup['shift_date'] }}):
                                            % NG (PCS) = <span class="text-rose-700 font-extrabold">{{ number_format((float) $shiftGroup['shift_ng_pct_pcs'], 2) }}%</span>
                                            ({{ number_format($shiftGroup['shift_total_ng_pcs'], 0, ',', '.') }} / {{ number_format($shiftGroup['shift_total_qty'], 0, ',', '.') }} PCS)
                                            &nbsp;|&nbsp;
                                            % NG (dm²) = <span class="text-rose-700 font-extrabold">{{ number_format((float) $shiftGroup['shift_ng_pct_dm'], 2) }}%</span>
                                            ({{ number_format($shiftGroup['shift_total_ng_dm'], 1, ',', '.') }} / {{ number_format($shiftGroup['shift_total_dm'], 1, ',', '.') }} dm²)
                                        </td>
                                        <td class="py-1.5 px-3"></td>
                                    </tr>
                                @empty
                                    <tr>
                                        <td colspan="13" class="py-6 text-center text-slate-400">
                                            <i data-lucide="search" class="w-5 h-5 mx-auto mb-1 opacity-40"></i>
                                            <div>Belum ada data inspeksi hanger/lot untuk Line {{ $prof['display'] }} bulan ini.</div>
                                            <div class="text-[10px] text-slate-400 mt-1">Data akan muncul setelah input loading item tersimpan.</div>
                                        </td>
                                    </tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>

                    <div class="mt-3 text-[10px] text-slate-400">
                        <i data-lucide="info" class="w-3 h-3 inline mr-1 opacity-50"></i>
                        Grouping: Shift + Tanggal → ID Part (nama_part) + Warna. Jam loading diambil dari <b>waktu_input_loading</b> loading_items. Jam inspeksi diambil dari <b>shift_time</b> loading_shift (referensi). % NG dihitung per shift dari total NG (PCS & dm²) terhadap total inspeksi. Untuk data inspeksi asli, silakan tambahkan field waktu inspeksi & OK/NG ke tabel loading_items.
                    </div>
                </div>

            @elseif($mod === 'monitoring-material')
                <div class="bg-white rounded-xl border border-[#e3e6f0] p-4 space-y-4">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <div>
                            <h2 class="text-sm font-extrabold text-[#4e73df]">Monitoring Material Customer (Incoming CSO) — Line {{ $prof['display'] }}</h2>
                            <p class="text-xs text-slate-500">Sebagai perusahaan jasa pelapisan logam, keterlambatan material customer secara langsung membuat laju produksi melambat (*slow*).</p>
                        </div>
                        <a href="{{ route('api.v1.epindo.customer-incoming', ['line' => $prof['code'], 'month' => $ws['month'], 'year' => $ws['year']]) }}" target="_blank" class="px-2.5 py-1 rounded bg-slate-100 text-xs font-mono font-bold text-[#4e73df]">JSON API Incoming ↗</a>
                    </div>
                    <div class="grid grid-cols-2 sm:grid-cols-4 gap-3">
                        <div class="p-3 rounded-lg bg-blue-50 border border-blue-200"><div class="text-[10px] text-[#4e73df] font-bold">Pencapaian Incoming</div><div class="text-xl font-extrabold font-mono">{{ number_format((float) ($apis['incoming']['incoming_pct'] ?? 0), 1) }}%</div></div>
                        <div class="p-3 rounded-lg bg-[#f8f9fc] border border-[#e3e6f0]"><div class="text-[10px] text-slate-500 font-bold">Plan Customer (DM)</div><div class="text-xl font-extrabold font-mono">{{ number_format((float) ($apis['incoming']['plan_dm'] ?? 0), 0, ',', '.') }}</div></div>
                        <div class="p-3 rounded-lg bg-[#f8f9fc] border border-[#e3e6f0]"><div class="text-[10px] text-slate-500 font-bold">Aktual Customer (DM)</div><div class="text-xl font-extrabold font-mono">{{ number_format((float) ($apis['incoming']['actual_dm'] ?? 0), 0, ',', '.') }}</div></div>
                        <div class="p-3 rounded-lg bg-rose-50 border border-rose-200"><div class="text-[10px] text-rose-700 font-bold">Hari Lambat (&lt;85%)</div><div class="text-xl font-extrabold font-mono text-rose-800">{{ $apis['incoming']['slow_days_label'] ?? '0/22 hr' }}</div></div>
                    </div>
                    @if($perfProb)
                        <div class="p-3 rounded-lg border {{ $perfProb['code'] === 'CUSTOMER_MATERIAL_SLOW' ? 'bg-rose-50 border-rose-200' : 'bg-emerald-50 border-emerald-200' }} text-xs text-slate-700">
                            <b>{{ $perfProb['label'] }}:</b> {{ $perfProb['summary'] }}
                        </div>
                    @endif

                    @php $mat = $ws['material'] ?? null; $nf = fn ($v) => number_format((float) $v, 0, ',', '.'); @endphp
                    @if($mat)
                        <div class="space-y-3" id="mat-monitor">
                            <div class="flex flex-wrap items-center justify-between gap-2">
                                <h3 class="text-xs font-extrabold text-[#4e73df]">Monitoring Material per Part — Line {{ $prof['display'] }}</h3>
                                <span class="text-[10px] text-slate-500">Per {{ \Carbon\Carbon::parse($mat['as_of'])->format('d/m/Y') }} · hari kerja {{ $mat['elapsed_workdays'] }}/{{ $mat['workdays'] }} · satuan pcs</span>
                            </div>

                            <form method="GET" action="{{ url()->current() }}" class="grid grid-cols-2 md:grid-cols-6 gap-2 items-end">
                                <input type="hidden" name="module" value="monitoring-material">
                                <input type="hidden" name="month" value="{{ $ws['month'] }}">
                                <input type="hidden" name="year" value="{{ $ws['year'] }}">
                                <label class="md:col-span-2 text-[10px] font-bold text-slate-500">Cari
                                    <input type="search" name="q" value="{{ $mat['filters']['q'] }}" placeholder="ID, customer, nama part, no. surat jalan" class="mt-0.5 w-full border border-[#e3e6f0] rounded px-2 py-1.5 text-xs">
                                </label>
                                <label class="text-[10px] font-bold text-slate-500">Customer
                                    <select name="customer" class="mt-0.5 w-full border border-[#e3e6f0] rounded px-2 py-1.5 text-xs">
                                        <option value="">Semua customer</option>
                                        @foreach($mat['customers'] as $c)
                                            <option value="{{ $c['id'] }}" @selected($mat['filters']['customer'] === $c['id'])>{{ $c['id'] }} — {{ $c['name'] }}</option>
                                        @endforeach
                                    </select>
                                </label>
                                <label class="text-[10px] font-bold text-slate-500">Urutkan
                                    <select name="sort" class="mt-0.5 w-full border border-[#e3e6f0] rounded px-2 py-1.5 text-xs">
                                        <option value="customer" @selected($mat['filters']['sort'] === 'customer')>Customer</option>
                                        <option value="part_name" @selected($mat['filters']['sort'] === 'part_name')>Nama barang</option>
                                        <option value="delivery_pct" @selected($mat['filters']['sort'] === 'delivery_pct')>% Delivery</option>
                                        <option value="incoming" @selected($mat['filters']['sort'] === 'incoming')>Incoming</option>
                                    </select>
                                </label>
                                <label class="text-[10px] font-bold text-slate-500">Arah
                                    <select name="dir" class="mt-0.5 w-full border border-[#e3e6f0] rounded px-2 py-1.5 text-xs">
                                        <option value="asc" @selected($mat['filters']['dir'] === 'asc')>A → Z / kecil → besar</option>
                                        <option value="desc" @selected($mat['filters']['dir'] === 'desc')>Z → A / besar → kecil</option>
                                    </select>
                                </label>
                                <div class="flex gap-1">
                                    <button class="flex-1 px-3 py-1.5 rounded bg-[#4e73df] text-white text-xs font-bold">Terapkan</button>
                                    <a href="{{ url()->current() }}?module=monitoring-material&month={{ $ws['month'] }}&year={{ $ws['year'] }}" class="px-3 py-1.5 rounded bg-slate-100 text-xs font-bold text-slate-600">Reset</a>
                                </div>
                            </form>

                            <div class="overflow-x-auto border border-[#e3e6f0] rounded-lg">
                                <table class="w-full text-[11px]">
                                    <thead>
                                        <tr class="bg-[#f8f9fc] text-slate-600 font-bold border-b border-[#e3e6f0]">
                                            <th class="py-2 px-2 text-left">No</th>
                                            <th class="py-2 px-2 text-left">ID Customer</th>
                                            <th class="py-2 px-2 text-left">Nama Part</th>
                                            <th class="py-2 px-2 text-right">Forecast / Bulan</th>
                                            <th class="py-2 px-2 text-right">Target s/d Hari Ini</th>
                                            <th class="py-2 px-2 text-right">Incoming</th>
                                            <th class="py-2 px-2 text-right">Hasil Produksi</th>
                                            <th class="py-2 px-2 text-right">Inspeksi OK</th>
                                            <th class="py-2 px-2 text-right">Inspeksi NG</th>
                                            <th class="py-2 px-2 text-right">Delivery</th>
                                            <th class="py-2 px-2 text-right">Stok FG</th>
                                            <th class="py-2 px-2 text-center">% Delivery vs Target</th>
                                            <th class="py-2 px-2 text-center">Trace</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        @forelse($mat['rows'] as $r)
                                            @php $pct = $r['delivery_pct']; $pc = $pct === null ? 'text-slate-400' : ($pct >= 100 ? 'text-emerald-700' : ($pct >= 85 ? 'text-amber-700' : 'text-rose-700')); @endphp
                                            <tr class="border-b border-[#e3e6f0] hover:bg-slate-50">
                                                <td class="py-1.5 px-2">{{ $r['no'] }}</td>
                                                <td class="py-1.5 px-2 font-mono" title="{{ $r['customer_name'] }}">{{ $r['customer_id'] }}</td>
                                                <td class="py-1.5 px-2 font-semibold">{{ $r['part_name'] }}@unless($r['has_forecast']) <span class="ml-1 px-1 rounded bg-slate-100 text-slate-500 text-[9px]">tanpa forecast</span>@endunless</td>
                                                <td class="py-1.5 px-2 text-right font-mono">{{ $r['has_forecast'] ? $nf($r['forecast']) : '—' }}</td>
                                                <td class="py-1.5 px-2 text-right font-mono">{{ $r['has_forecast'] ? $nf($r['target_to_date']) : '—' }}</td>
                                                <td class="py-1.5 px-2 text-right font-mono">{{ $nf($r['incoming']) }}</td>
                                                <td class="py-1.5 px-2 text-right font-mono">{{ $nf($r['production']) }}</td>
                                                <td class="py-1.5 px-2 text-right font-mono text-emerald-700">{{ $nf($r['ok']) }}</td>
                                                <td class="py-1.5 px-2 text-right font-mono text-rose-700">{{ $nf($r['ng']) }}</td>
                                                <td class="py-1.5 px-2 text-right font-mono">{{ $nf($r['delivery']) }}</td>
                                                <td class="py-1.5 px-2 text-right font-mono font-bold">{{ $nf($r['stok_fg'] ?? $r['stock_fg']) }}</td>
                                                <td class="py-1.5 px-2 text-center font-mono font-bold {{ $pc }}">{{ $pct === null ? '—' : number_format($pct, 1).'%' }}</td>
                                                <td class="py-1.5 px-2 text-center"><button type="button" class="mat-trace px-2 py-0.5 rounded bg-blue-50 text-[#4e73df] font-bold border border-blue-200" data-part="{{ $r['id'] }}">Lacak</button></td>
                                            </tr>
                                        @empty
                                            <tr><td colspan="13" class="py-6 text-center text-slate-400">{{ count($mat['customers']) ? 'Tidak ada part yang cocok dengan filter.' : 'Data tidak tersedia.' }}</td></tr>
                                        @endforelse
                                    </tbody>
                                    @if(count($mat['rows']))
                                        @php $t = $mat['totals']; @endphp
                                        <tfoot>
                                            <tr class="bg-[#f8f9fc] font-extrabold border-t border-[#e3e6f0]">
                                                <td colspan="3" class="py-2 px-2">Total ({{ $t['parts'] }} part)</td>
                                                <td class="py-2 px-2 text-right font-mono">{{ $nf($t['forecast']) }}</td>
                                                <td class="py-2 px-2 text-right font-mono">{{ $nf($t['target_to_date']) }}</td>
                                                <td class="py-2 px-2 text-right font-mono">{{ $nf($t['incoming']) }}</td>
                                                <td class="py-2 px-2 text-right font-mono">{{ $nf($t['production']) }}</td>
                                                <td class="py-2 px-2 text-right font-mono">{{ $nf($t['ok']) }}</td>
                                                <td class="py-2 px-2 text-right font-mono">{{ $nf($t['ng']) }}</td>
                                                <td class="py-2 px-2 text-right font-mono">{{ $nf($t['delivery']) }}</td>
                                                <td class="py-2 px-2 text-right font-mono">{{ $nf($t['stock_fg']) }}</td>
                                                <td class="py-2 px-2 text-center font-mono">{{ $t['delivery_pct'] === null ? '—' : number_format($t['delivery_pct'], 1).'%' }}</td>
                                                <td></td>
                                            </tr>
                                        </tfoot>
                                    @endif
                                </table>
                            </div>
                            <p class="text-[10px] text-slate-400">Target s/d hari ini = forecast ÷ hari kerja bulan × hari kerja berjalan. Stok FG = inspeksi OK − delivery. Klik <b>Lacak</b> untuk menelusuri part sampai nomor surat jalan masuk lewat ID part.</p>
                        </div>

                        <div id="mat-trace-modal" class="hidden fixed inset-0 z-50 bg-black/40 items-center justify-center p-4">
                            <div class="bg-white rounded-xl shadow-xl w-full max-w-2xl max-h-[85vh] overflow-y-auto p-4">
                                <div class="flex items-start justify-between mb-2">
                                    <h4 class="text-sm font-extrabold text-[#4e73df]">Trace Part</h4>
                                    <button type="button" id="mat-trace-close" class="text-slate-500 text-lg leading-none">&times;</button>
                                </div>
                                <div id="mat-trace-body" class="text-xs text-slate-700">Memuat…</div>
                            </div>
                        </div>
                        <script>
                            (function () {
                                const base = @json(route('line.material.trace', ['line' => $prof['slug'], 'part' => '__PART__']));
                                const qs = '?month={{ $ws['month'] }}&year={{ $ws['year'] }}';
                                const modal = document.getElementById('mat-trace-modal');
                                const body = document.getElementById('mat-trace-body');
                                const n = v => new Intl.NumberFormat('id-ID').format(v);
                                const esc = s => String(s).replace(/[&<>"]/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;'}[c]));
                                const open = () => { modal.classList.remove('hidden'); modal.classList.add('flex'); };
                                const close = () => { modal.classList.add('hidden'); modal.classList.remove('flex'); };
                                document.getElementById('mat-trace-close').onclick = close;
                                modal.addEventListener('click', e => { if (e.target === modal) close(); });
                                const rows = (list, cols) => list.map(x => '<tr class="border-b">' + cols.map(c => '<td class="py-1 px-2' + (c.r ? ' text-right font-mono' : '') + '">' + (c.f ? c.f(x) : esc(x[c.k])) + '</td>').join('') + '</tr>').join('');
                                document.querySelectorAll('.mat-trace').forEach(btn => btn.addEventListener('click', async () => {
                                    body.textContent = 'Memuat…'; open();
                                    try {
                                        const res = await fetch(base.replace('__PART__', encodeURIComponent(btn.dataset.part)) + qs, { headers: { Accept: 'application/json' } });
                                        if (!res.ok) throw new Error(res.status);
                                        const d = await res.json(), s = d.summary;
                                        body.innerHTML =
                                            '<div class="mb-2"><div class="font-mono font-bold">' + esc(d.part_id) + '</div><div>' + esc(d.part_name) + ' — ' + esc(d.customer_id) + ' ' + esc(d.customer_name) + ' (Line ' + esc(d.line) + ')</div></div>' +
                                            '<div class="grid grid-cols-3 gap-2 mb-3">' + [['Incoming', s.incoming], ['Produksi', s.production], ['OK', s.ok], ['NG', s.ng], ['Delivery', s.delivery], ['Stok FG', s.stock_fg]].map(a => '<div class="p-2 rounded bg-[#f8f9fc] border"><div class="text-[10px] text-slate-500 font-bold">' + a[0] + '</div><div class="font-mono font-extrabold">' + n(a[1]) + '</div></div>').join('') + '</div>' +
                                            '<div class="font-bold mb-1">1. Surat Jalan Masuk (Incoming)</div><table class="w-full mb-3"><thead><tr class="bg-slate-50 font-bold"><th class="py-1 px-2 text-left">ID Incoming</th><th class="py-1 px-2 text-left">No. Surat Jalan Masuk</th><th class="py-1 px-2 text-left">Tanggal</th><th class="py-1 px-2 text-right">Qty</th></tr></thead><tbody>' + rows(d.surat_jalan_masuk, [{k:'id'},{k:'number'},{k:'date'},{k:'qty',r:1,f:x=>n(x.qty)}]) + '</tbody></table>' +
                                            '<div class="font-bold mb-1">2. Produksi → Inspeksi</div><div class="mb-3">Produksi ' + n(s.production) + ' → inspeksi ' + n(s.inspected) + ' (OK ' + n(s.ok) + ', NG ' + n(s.ng) + ')</div>' +
                                            '<div class="font-bold mb-1">3. Delivery</div><table class="w-full"><thead><tr class="bg-slate-50 font-bold"><th class="py-1 px-2 text-left">No. Surat Jalan Keluar</th><th class="py-1 px-2 text-left">Tanggal</th><th class="py-1 px-2 text-right">Qty</th></tr></thead><tbody>' + rows(d.deliveries, [{k:'number'},{k:'date'},{k:'qty',r:1,f:x=>n(x.qty)}]) + '</tbody></table>';
                                    } catch (e) { body.textContent = 'Gagal memuat trace (' + e.message + ').'; }
                                }));
                            })();
                        </script>
                    @endif


                    @if($mod === 'chemical' && ! empty($ws['chemical_data']))
                        @php $cd = $ws['chemical_data']; $an = $cd['analysis'] ?? []; @endphp
                        {{-- Analisa & Saran --}}
                        @if(! empty($an['suggestions']))
                            <div class="p-3 rounded-xl border {{ ($an['over_usage_count'] ?? 0) > 0 || ($an['oos_count'] ?? 0) > 0 ? 'bg-amber-50 border-amber-300' : 'bg-emerald-50 border-emerald-200' }} space-y-1.5">
                                <div class="text-xs font-extrabold text-slate-800">Analisa &amp; Saran Pengendalian Chemical — Line {{ $prof['display'] }}</div>
                                <ul class="list-disc list-inside text-[11px] text-slate-700 space-y-0.5">
                                    @foreach($an['suggestions'] as $sug)
                                        <li>{{ $sug }}</li>
                                    @endforeach
                                </ul>
                            </div>
                        @endif

                        {{-- Tabs Control Harian: Standar | Aktual | Ekstra | Maintenance | Summary --}}
                        <div class="pt-2 border-t border-[#e3e6f0] space-y-3">
                            <div class="flex flex-wrap items-center justify-between gap-2">
                                <div class="flex flex-wrap gap-1.5" id="chem-tabs">
                                    @foreach(['standar' => 'Standar', 'aktual' => 'Aktual', 'ekstra' => 'Ekstra', 'mtc' => 'Maintenance', 'summary' => 'Summary'] as $tk => $tl)
                                        <button type="button" onclick="showChemTab('{{ $tk }}')" data-chem-tab="{{ $tk }}"
                                            class="chem-tab-btn px-3 py-1 rounded-full text-xs font-bold transition {{ $tk === 'standar' ? 'bg-[#4e73df] text-white' : 'bg-slate-100 text-slate-700 hover:bg-slate-200' }}">
                                            {{ $tl }}
                                        </button>
                                    @endforeach
                                </div>
                                <input type="search" id="chem-search" placeholder="Cari proses / nama chemical..." class="w-full sm:w-60 px-3 py-1 border border-[#d1d3e2] rounded-md text-xs">
                            </div>

                            @foreach(['standar', 'aktual', 'ekstra', 'mtc'] as $tk)
                                <div id="chem-pane-{{ $tk }}" class="chem-pane {{ $tk === 'standar' ? '' : 'hidden' }} overflow-x-auto max-h-[460px] border border-[#e3e6f0] rounded-lg">
                                    <table class="w-full text-[10.5px]">
                                        <thead class="sticky top-0 bg-[#f8f9fc] z-10">
                                            <tr class="text-slate-600 font-bold border-b border-[#e3e6f0]">
                                                <th class="py-2 px-2 text-left min-w-[110px]">Proses</th>
                                                <th class="py-2 px-2 text-left min-w-[150px]">Chemical</th>
                                                @for($d = 1; $d <= ($cd['days'] ?? 31); $d++)
                                                    <th class="py-2 px-1 text-right min-w-[42px]">{{ sprintf('%02d', $d) }}</th>
                                                @endfor
                                                <th class="py-2 px-2 text-right bg-blue-50 min-w-[80px]">Akumulasi</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            @forelse($cd[$tk] as $cr)
                                                <tr class="border-b border-[#e3e6f0] hover:bg-slate-50 chem-row">
                                                    <td class="py-1.5 px-2 font-semibold">{{ $cr['proses'] }}</td>
                                                    <td class="py-1.5 px-2 font-bold text-slate-800">{{ $cr['chemical'] }}</td>
                                                    @for($d = 1; $d <= ($cd['days'] ?? 31); $d++)
                                                        <td class="py-1.5 px-1 text-right font-mono {{ ($cr['days'][$d] ?? 0) > 0 ? 'text-slate-800' : 'text-slate-300' }}">
                                                            {{ ($cr['days'][$d] ?? 0) > 0 ? number_format($cr['days'][$d], 2, ',', '.') : '0' }}
                                                        </td>
                                                    @endfor
                                                    <td class="py-1.5 px-2 text-right font-mono font-bold bg-blue-50/50 text-[#4e73df]">{{ number_format($cr['total'], 2, ',', '.') }} {{ $cr['unit'] }}</td>
                                                </tr>
                                            @empty
                                                <tr><td colspan="{{ ($cd['days'] ?? 31) + 3 }}" class="py-6 text-center text-slate-400">Tidak ada data {{ $tk }} untuk bulan ini.</td></tr>
                                            @endforelse
                                        </tbody>
                                    </table>
                                </div>
                            @endforeach

                            <div id="chem-pane-summary" class="chem-pane hidden overflow-x-auto max-h-[460px] border border-[#e3e6f0] rounded-lg">
                                <table class="w-full text-[11px]">
                                    <thead class="sticky top-0 bg-[#f8f9fc]">
                                        <tr class="text-slate-600 font-bold border-b border-[#e3e6f0]">
                                            <th class="py-2 px-2 text-left">Proses</th>
                                            <th class="py-2 px-2 text-left">Chemical</th>
                                            <th class="py-2 px-2 text-right">Standar</th>
                                            <th class="py-2 px-2 text-right">Aktual</th>
                                            <th class="py-2 px-2 text-right">Ekstra</th>
                                            <th class="py-2 px-2 text-right">Maintenance</th>
                                            <th class="py-2 px-2 text-right">Selisih (Akt+Eks - Std)</th>
                                            <th class="py-2 px-2 text-center">% vs Standar</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        @forelse($cd['summary'] as $sr)
                                            <tr class="border-b border-[#e3e6f0] hover:bg-slate-50 chem-row font-mono">
                                                <td class="py-1.5 px-2 font-sans">{{ $sr['proses'] }}</td>
                                                <td class="py-1.5 px-2 font-sans font-bold">{{ $sr['chemical'] }}</td>
                                                <td class="py-1.5 px-2 text-right">{{ number_format($sr['standar'], 2, ',', '.') }}</td>
                                                <td class="py-1.5 px-2 text-right">{{ number_format($sr['aktual'], 2, ',', '.') }}</td>
                                                <td class="py-1.5 px-2 text-right">{{ number_format($sr['ekstra'], 2, ',', '.') }}</td>
                                                <td class="py-1.5 px-2 text-right">{{ number_format($sr['mtc'], 2, ',', '.') }}</td>
                                                <td class="py-1.5 px-2 text-right font-bold {{ $sr['selisih'] > 0 ? 'text-rose-700' : 'text-emerald-700' }}">{{ number_format($sr['selisih'], 2, ',', '.') }} {{ $sr['unit'] }}</td>
                                                <td class="py-1.5 px-2 text-center font-bold {{ ($sr['ratio_pct'] ?? 0) > 110 ? 'text-rose-700' : 'text-emerald-700' }}">{{ $sr['ratio_pct'] !== null ? $sr['ratio_pct'].'%' : '—' }}</td>
                                            </tr>
                                        @empty
                                            <tr><td colspan="8" class="py-6 text-center text-slate-400">Tidak ada summary chemical.</td></tr>
                                        @endforelse
                                    </tbody>
                                </table>
                            </div>
                        </div>
                        <script>
                            function showChemTab(key) {
                                document.querySelectorAll('.chem-pane').forEach(el => el.classList.add('hidden'));
                                document.getElementById('chem-pane-' + key)?.classList.remove('hidden');
                                document.querySelectorAll('.chem-tab-btn').forEach(b => {
                                    const active = b.dataset.chemTab === key;
                                    b.className = 'chem-tab-btn px-3 py-1 rounded-full text-xs font-bold transition ' + (active ? 'bg-[#4e73df] text-white' : 'bg-slate-100 text-slate-700 hover:bg-slate-200');
                                });
                            }
                            document.getElementById('chem-search')?.addEventListener('input', function () {
                                const q = this.value.trim().toLowerCase();
                                document.querySelectorAll('.chem-row').forEach(tr => {
                                    tr.style.display = !q || tr.textContent.toLowerCase().includes(q) ? '' : 'none';
                                });
                            });
                        </script>
                    @endif
                    @if($mod === 'lab' && ! empty($ws['lab_data']))
                        @php $ld = $ws['lab_data']; $lan = $ld['analysis'] ?? []; @endphp
                        @if(! empty($lan['suggestions']))
                            <div class="p-3 rounded-xl border {{ ($lan['total_oos'] ?? 0) > 0 ? 'bg-amber-50 border-amber-300' : 'bg-emerald-50 border-emerald-200' }} space-y-1">
                                <div class="text-xs font-extrabold text-slate-800">Analisa &amp; Saran Lab — Line {{ $prof['display'] }}</div>
                                <ul class="list-disc list-inside text-[11px] text-slate-700 space-y-0.5">
                                    @foreach($lan['suggestions'] as $sug)
                                        <li>{{ $sug }}</li>
                                    @endforeach
                                </ul>
                            </div>
                        @endif

                        @if(! empty($ld['detail']))
                            @php $detSess = $ld['detail']['session']; @endphp
                            <div class="pt-2 border-t border-[#e3e6f0] space-y-3">
                                <div class="flex flex-wrap items-center justify-between gap-2">
                                    <div class="text-xs font-extrabold text-slate-800">
                                        Detail Hasil Analisa Tanggal <span class="font-mono text-[#4e73df]">{{ $detSess->tgl }}</span> — PIC: {{ $detSess->pic_lab ?: '-' }}
                                    </div>
                                    <a href="{{ route('line.home', ['line' => $prof['slug'], 'month' => $ws['month'], 'year' => $ws['year'], 'module' => 'lab']) }}" class="px-3 py-1 rounded bg-slate-100 hover:bg-slate-200 text-slate-700 text-xs font-bold">← Kembali ke Daftar Tanggal</a>
                                </div>
                                <div class="overflow-x-auto border border-[#e3e6f0] rounded-lg">
                                    <table class="w-full text-[11px]">
                                        <thead>
                                            <tr class="bg-[#f8f9fc] text-slate-600 font-bold border-b border-[#e3e6f0]">
                                                <th class="py-2 px-2 text-left">Proses</th>
                                                <th class="py-2 px-2 text-left">Chemical</th>
                                                <th class="py-2 px-2 text-center">Standar</th>
                                                <th class="py-2 px-2 text-right">Hasil Analisa</th>
                                                <th class="py-2 px-2 text-center">Status</th>
                                                <th class="py-2 px-2 text-right">Rekomendasi Extra</th>
                                                <th class="py-2 px-2 text-right">Hasil Akhir</th>
                                                <th class="py-2 px-2 text-left">Keterangan</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            @foreach($ld['detail']['items'] as $it)
                                                <tr class="border-b border-[#e3e6f0] hover:bg-slate-50">
                                                    <td class="py-1.5 px-2 font-semibold">{{ $it['proses'] }}</td>
                                                    <td class="py-1.5 px-2 font-bold">{{ $it['chemical'] }}</td>
                                                    <td class="py-1.5 px-2 text-center font-mono">{{ $it['std_min'] ?? '-' }} – {{ $it['std_max'] ?? '-' }} {{ $it['satuan'] }}</td>
                                                    <td class="py-1.5 px-2 text-right font-mono font-bold {{ $it['oos'] ? 'text-rose-700' : 'text-emerald-700' }}">{{ $it['hasil'] ?? '-' }}</td>
                                                    <td class="py-1.5 px-2 text-center">
                                                        <span class="px-1.5 py-0.5 rounded text-[9.5px] font-bold {{ $it['oos'] ? 'bg-rose-100 text-rose-700' : 'bg-emerald-100 text-emerald-700' }}">{{ $it['dir'] }}</span>
                                                    </td>
                                                    <td class="py-1.5 px-2 text-right font-mono">{{ $it['rekomendasi_extra'] ?: '-' }}</td>
                                                    <td class="py-1.5 px-2 text-right font-mono">{{ $it['hasil_akhir'] ?: '-' }}</td>
                                                    <td class="py-1.5 px-2 text-[10.5px]">{{ $it['keterangan'] ?: '-' }}</td>
                                                </tr>
                                            @endforeach
                                        </tbody>
                                    </table>
                                </div>
                            </div>
                        @else
                            <div class="pt-2 border-t border-[#e3e6f0] space-y-2">
                                <div class="text-xs font-extrabold text-slate-700">Data Hasil Analisa — Line {{ $prof['display'] }} ({{ count($ld['sessions']) }} entri)</div>
                                <div class="overflow-x-auto border border-[#e3e6f0] rounded-lg">
                                    <table class="w-full text-[11px]">
                                        <thead>
                                            <tr class="bg-[#f8f9fc] text-slate-600 font-bold border-b border-[#e3e6f0]">
                                                <th class="py-2 px-2 text-center w-10">No</th>
                                                <th class="py-2 px-2 text-left">Tanggal</th>
                                                <th class="py-2 px-2 text-left">PIC Lab</th>
                                                <th class="py-2 px-2 text-left">KA Lab</th>
                                                <th class="py-2 px-2 text-center">Accept KA Lab</th>
                                                <th class="py-2 px-2 text-left">KA Line</th>
                                                <th class="py-2 px-2 text-center">Accept KA Line</th>
                                                <th class="py-2 px-2 text-center">OOS</th>
                                                <th class="py-2 px-2 text-center">Aksi</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            @forelse($ld['sessions'] as $i => $ls)
                                                <tr class="border-b border-[#e3e6f0] hover:bg-slate-50">
                                                    <td class="py-1.5 px-2 text-center text-slate-400">{{ $i + 1 }}</td>
                                                    <td class="py-1.5 px-2 font-mono font-bold">{{ $ls['tgl'] }}</td>
                                                    <td class="py-1.5 px-2 font-semibold">{{ $ls['pic_lab'] }}</td>
                                                    <td class="py-1.5 px-2">{{ $ls['ka_lab'] ?: '-' }}</td>
                                                    <td class="py-1.5 px-2 text-center"><span class="px-1.5 py-0.5 rounded bg-emerald-50 text-emerald-700 border border-emerald-200 font-bold">✓</span></td>
                                                    <td class="py-1.5 px-2">{{ $ls['ka_line'] ?: '-' }}</td>
                                                    <td class="py-1.5 px-2 text-center"><span class="px-1.5 py-0.5 rounded bg-emerald-50 text-emerald-700 border border-emerald-200 font-bold">✓</span></td>
                                                    <td class="py-1.5 px-2 text-center font-mono font-bold {{ $ls['oos_count'] > 0 ? 'text-rose-700' : 'text-emerald-700' }}">{{ $ls['oos_count'] }}/{{ $ls['item_count'] }}</td>
                                                    <td class="py-1.5 px-2 text-center">
                                                        <a href="{{ route('line.home', ['line' => $prof['slug'], 'month' => $ws['month'], 'year' => $ws['year'], 'module' => 'lab', 'lab_id' => $ls['id']]) }}" class="inline-flex px-2.5 py-1 rounded bg-[#4e73df] text-white text-[10.5px] font-bold">👁 Detail</a>
                                                    </td>
                                                </tr>
                                            @empty
                                                <tr><td colspan="9" class="py-6 text-center text-slate-400">Belum ada data hasil analisa lab bulan ini.</td></tr>
                                            @endforelse
                                        </tbody>
                                    </table>
                                </div>
                            </div>
                        @endif
                    @endif

            @elseif($mod === 'lab-summary')
                @php $ld = $ws['lab_data'] ?? ['summary' => [], 'analysis' => ['suggestions' => []]]; $lan = $ld['analysis'] ?? []; @endphp
                <div class="bg-white rounded-xl border border-[#e3e6f0] p-4 space-y-4">
                    <div>
                        <h2 class="text-sm font-extrabold text-[#4e73df]">Summary Analisa Lab — Line {{ $prof['display'] }} ({{ $ws['month_name'] }} {{ $ws['year'] }})</h2>
                        <p class="text-xs text-slate-500">Rekapitulasi kepatuhan parameter titrasi lab per bak proses beserta analisa &amp; saran perbaikan.</p>
                    </div>

                    @if(! empty($lan['suggestions']))
                        <div class="p-3 rounded-xl border {{ ($lan['total_oos'] ?? 0) > 0 ? 'bg-amber-50 border-amber-300' : 'bg-emerald-50 border-emerald-200' }} space-y-1">
                            <div class="text-xs font-extrabold text-slate-800">Analisa &amp; Saran</div>
                            <ul class="list-disc list-inside text-[11px] text-slate-700 space-y-0.5">
                                @foreach($lan['suggestions'] as $sug)
                                    <li>{{ $sug }}</li>
                                @endforeach
                            </ul>
                        </div>
                    @endif

                    <div class="overflow-x-auto max-h-[540px] border border-[#e3e6f0] rounded-lg">
                        <table class="w-full text-[11px]">
                            <thead class="sticky top-0 bg-[#f8f9fc]">
                                <tr class="text-slate-600 font-bold border-b border-[#e3e6f0]">
                                    <th class="py-2 px-2 text-left">Proses</th>
                                    <th class="py-2 px-2 text-left">Chemical</th>
                                    <th class="py-2 px-2 text-center">Standar</th>
                                    <th class="py-2 px-2 text-right">Min</th>
                                    <th class="py-2 px-2 text-right">Rata²</th>
                                    <th class="py-2 px-2 text-right">Max</th>
                                    <th class="py-2 px-2 text-center">OK / OOS</th>
                                    <th class="py-2 px-2 text-center">Kepatuhan</th>
                                    <th class="py-2 px-2 text-left">Saran Tindakan</th>
                                    <th class="py-2 px-2 text-center">Grafik &amp; Dosing</th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse($ld['summary'] as $ls)
                                    <tr class="border-b border-[#e3e6f0] hover:bg-slate-50">
                                        <td class="py-1.5 px-2 font-semibold">{{ $ls['proses'] }}</td>
                                        <td class="py-1.5 px-2 font-bold">{{ $ls['chemical'] }}</td>
                                        <td class="py-1.5 px-2 text-center font-mono">{{ $ls['std_min'] ?? '-' }} – {{ $ls['std_max'] ?? '-' }} {{ $ls['satuan'] }}</td>
                                        <td class="py-1.5 px-2 text-right font-mono">{{ $ls['min_val'] ?? '-' }}</td>
                                        <td class="py-1.5 px-2 text-right font-mono font-bold">{{ $ls['avg_val'] ?? '-' }}</td>
                                        <td class="py-1.5 px-2 text-right font-mono">{{ $ls['max_val'] ?? '-' }}</td>
                                        <td class="py-1.5 px-2 text-center font-mono">{{ $ls['ok'] }} / <span class="{{ $ls['oos'] > 0 ? 'text-rose-700 font-bold' : '' }}">{{ $ls['oos'] }}</span></td>
                                        <td class="py-1.5 px-2 text-center font-mono font-bold {{ $ls['pct'] < 90 ? 'text-rose-700' : 'text-emerald-700' }}">{{ $ls['pct'] }}%</td>
                                        <td class="py-1.5 px-2 text-[10.5px] text-slate-600">{{ $ls['advice'] }}</td>
                                        <td class="py-1.5 px-2 text-center">
                                            <button type="button"
                                                    onclick="openLabChemChart({{ (int) ($ls['id_proses'] ?? 0) }}, @js($ls['chemical']))"
                                                    class="px-2 py-1 rounded bg-blue-50 hover:bg-blue-100 text-[#4e73df] border border-blue-200 text-[10px] font-bold whitespace-nowrap">
                                                📈 Grafik
                                            </button>
                                        </td>
                                    </tr>
                                @empty
                                    <tr><td colspan="10" class="py-6 text-center text-slate-400">Belum ada summary analisa lab untuk bulan ini.</td></tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </div>


                {{-- Modal Grafik Konsentrasi Harian & Penambahan Chemical (Rutin, Extra, Maintenance) --}}
                <div id="lab-chem-modal" class="fixed inset-0 bg-slate-900/60 z-50 hidden items-center justify-center p-4">
                    <div class="bg-white rounded-xl max-w-5xl w-full max-h-[90vh] overflow-y-auto p-5 shadow-2xl border border-[#e3e6f0] space-y-4">
                        <div class="flex items-start justify-between border-b border-[#e3e6f0] pb-2">
                            <div>
                                <div class="text-[10px] font-extrabold uppercase text-[#4e73df]">Grafik Konsentrasi &amp; Penambahan Chemical Harian</div>
                                <h3 id="lcm-title" class="text-sm font-extrabold text-slate-800">Memuat...</h3>
                            </div>
                            <button type="button" onclick="closeLabChemModal()" class="text-slate-400 hover:text-slate-700 text-xl leading-none">&times;</button>
                        </div>

                        <div class="h-[250px] relative">
                            <canvas id="lcm-canvas"></canvas>
                        </div>

                        <div class="space-y-1.5">
                            <div class="text-xs font-extrabold text-slate-700">Penambahan Chemical per Hari (Terpisah per Jenis)</div>
                            <div class="overflow-x-auto border border-[#e3e6f0] rounded-lg">
                                <table class="w-full text-[10.5px]" id="lcm-table"></table>
                            </div>
                        </div>
                    </div>
                </div>

            @elseif(in_array($mod, ['chemical-jadwal-kuras', 'chemical-umur-larutan', 'chemical-aktual-mtc', 'chemical-data-kuras'], true))
                @php $cd = $ws['chemical_data'] ?? ['kuras_schedule' => [], 'mtc_detail' => [], 'analysis' => ['suggestions' => []]]; @endphp
                <div class="bg-white rounded-xl border border-[#e3e6f0] p-4 space-y-4">
                    <div>
                        <h2 class="text-sm font-extrabold text-[#4e73df]">
                            {{ match($mod) {
                                'chemical-jadwal-kuras' => 'Jadwal Kuras Larutan',
                                'chemical-aktual-mtc' => 'Aktual Maintenance (MTC) Chemical',
                                'chemical-data-kuras' => 'Data Kuras Chemical',
                                default => 'Umur Larutan Bak Proses',
                            } }} — Line {{ $prof['display'] }}
                        </h2>
                        <p class="text-xs text-slate-500">Data live dari `proses_chemical` &amp; `mtc_chemical` server ERP ({{ $ws['month_name'] }} {{ $ws['year'] }}).</p>
                    </div>

                    @if(! empty($cd['analysis']['suggestions']))
                        <div class="p-3 rounded-xl border bg-amber-50 border-amber-200 space-y-1">
                            <div class="text-xs font-extrabold text-amber-900">Analisa &amp; Saran</div>
                            <ul class="list-disc list-inside text-[11px] text-amber-900 space-y-0.5">
                                @foreach($cd['analysis']['suggestions'] as $sug)
                                    <li>{{ $sug }}</li>
                                @endforeach
                            </ul>
                        </div>
                    @endif

                    @if(in_array($mod, ['chemical-jadwal-kuras', 'chemical-umur-larutan'], true))
                        <div class="overflow-x-auto max-h-[520px] border border-[#e3e6f0] rounded-lg">
                            <table class="w-full text-[11px]">
                                <thead class="sticky top-0 bg-[#f8f9fc]">
                                    <tr class="text-slate-600 font-bold border-b border-[#e3e6f0]">
                                        <th class="py-2 px-2 text-center w-10">No</th>
                                        <th class="py-2 px-2 text-left">Proses / Bak</th>
                                        <th class="py-2 px-2 text-right">Volume Bak (L)</th>
                                        <th class="py-2 px-2 text-center">Standar Kuras</th>
                                        <th class="py-2 px-2 text-center">MTC / Kuras Terakhir</th>
                                        <th class="py-2 px-2 text-center">Umur Larutan</th>
                                        <th class="py-2 px-2 text-center">Status</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @forelse($cd['kuras_schedule'] as $i => $kr)
                                        <tr class="border-b border-[#e3e6f0] hover:bg-slate-50">
                                            <td class="py-1.5 px-2 text-center text-slate-400">{{ $i + 1 }}</td>
                                            <td class="py-1.5 px-2 font-bold">{{ $kr['nama_proses'] }}</td>
                                            <td class="py-1.5 px-2 text-right font-mono">{{ number_format((float) $kr['volume_bak'], 0, ',', '.') }}</td>
                                            <td class="py-1.5 px-2 text-center font-mono">{{ $kr['std_kuras'] ? $kr['std_kuras'].' '.$kr['satuan_kuras'] : '-' }}</td>
                                            <td class="py-1.5 px-2 text-center font-mono">{{ $kr['last_mtc_date'] }}</td>
                                            <td class="py-1.5 px-2 text-center font-mono font-bold">{{ $kr['age_days'] !== null ? $kr['age_days'].' hari' : '-' }}</td>
                                            <td class="py-1.5 px-2 text-center">
                                                <span class="px-2 py-0.5 rounded text-[10px] font-bold {{ $kr['need_kuras'] ? 'bg-rose-100 text-rose-700' : 'bg-emerald-100 text-emerald-700' }}">
                                                    {{ $kr['need_kuras'] ? 'Perlu Kuras' : 'Aman' }}
                                                </span>
                                            </td>
                                        </tr>
                                    @empty
                                        <tr><td colspan="7" class="py-6 text-center text-slate-400">Tidak ada data proses chemical.</td></tr>
                                    @endforelse
                                </tbody>
                            </table>
                        </div>
                    @else
                        <div class="overflow-x-auto max-h-[520px] border border-[#e3e6f0] rounded-lg">
                            <table class="w-full text-[11px]">
                                <thead class="sticky top-0 bg-[#f8f9fc]">
                                    <tr class="text-slate-600 font-bold border-b border-[#e3e6f0]">
                                        <th class="py-2 px-2 text-center w-10">No</th>
                                        <th class="py-2 px-2 text-center">Tanggal</th>
                                        <th class="py-2 px-2 text-left">Proses</th>
                                        <th class="py-2 px-2 text-left">Chemical</th>
                                        <th class="py-2 px-2 text-right">Pemakaian</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @forelse($cd['mtc_detail'] as $i => $mr)
                                        <tr class="border-b border-[#e3e6f0] hover:bg-slate-50">
                                            <td class="py-1.5 px-2 text-center text-slate-400">{{ $i + 1 }}</td>
                                            <td class="py-1.5 px-2 text-center font-mono">{{ $mr['tgl'] }}</td>
                                            <td class="py-1.5 px-2">{{ $mr['proses'] }}</td>
                                            <td class="py-1.5 px-2 font-bold">{{ $mr['chemical'] }}</td>
                                            <td class="py-1.5 px-2 text-right font-mono font-bold">{{ number_format($mr['qty'], 2, ',', '.') }} {{ $mr['satuan'] }}</td>
                                        </tr>
                                    @empty
                                        <tr><td colspan="5" class="py-6 text-center text-slate-400">Tidak ada transaksi MTC / kuras pada bulan ini.</td></tr>
                                    @endforelse
                                </tbody>
                            </table>
                        </div>
                    @endif
                </div>

            @elseif($mod === 'upload-checksheet')
                <div class="bg-white rounded-xl border border-[#e3e6f0] p-4 space-y-4">
                    <div>
                        <h2 class="text-sm font-extrabold text-[#4e73df]">Upload &amp; Input Check Sheet Harian — Line {{ $prof['display'] }}</h2>
                        <p class="text-xs text-slate-500">Catat hasil pengukuran Temperature, pH, Ampere, Chemical, atau Jig sesuai QCPC {{ $prof['qcpc_doc'] }}. Status OK/OOS dihitung otomatis.</p>
                    </div>
                    <form method="POST" action="{{ route('line.checksheet.store', ['line' => $prof['slug']]) }}" enctype="multipart/form-data" class="grid grid-cols-1 sm:grid-cols-3 gap-3 text-xs">
                        @csrf
                        <div>
                            <label class="block font-bold text-slate-600 mb-1">Tanggal</label>
                            <input type="date" name="check_date" value="{{ now()->format('Y-m-d') }}" required class="w-full px-3 py-2 border border-[#d1d3e2] rounded-lg">
                        </div>
                        <div>
                            <label class="block font-bold text-slate-600 mb-1">Shift</label>
                            <select name="shift" class="w-full px-3 py-2 border border-[#d1d3e2] rounded-lg">
                                <option>Shift 1</option><option>Shift 2</option><option>Shift 3</option>
                            </select>
                        </div>
                        <div>
                            <label class="block font-bold text-slate-600 mb-1">Kategori Check Sheet</label>
                            <select name="category" class="w-full px-3 py-2 border border-[#d1d3e2] rounded-lg">
                                <option value="Temperature">Temperature</option>
                                <option value="pH">pH</option>
                                <option value="Ampere">Ampere / Current Density</option>
                                <option value="Chemical">Konsentrasi Chemical</option>
                                <option value="Jig">Inspeksi Jig</option>
                            </select>
                        </div>
                        <div>
                            <label class="block font-bold text-slate-600 mb-1">Nama Proses / Bak</label>
                            <input type="text" name="process_name" placeholder="mis. Zinc Plating (19.0) / Sealing (30.0)" required class="w-full px-3 py-2 border border-[#d1d3e2] rounded-lg">
                        </div>
                        <div>
                            <label class="block font-bold text-slate-600 mb-1">Parameter Check</label>
                            <input type="text" name="parameter_name" placeholder="mis. Suhu Bak / pH Sealing / Zn2+" required class="w-full px-3 py-2 border border-[#d1d3e2] rounded-lg">
                        </div>
                        <div>
                            <label class="block font-bold text-slate-600 mb-1">Satuan</label>
                            <input type="text" name="unit" placeholder="°C / pH / A/Hgr / g/L" class="w-full px-3 py-2 border border-[#d1d3e2] rounded-lg">
                        </div>
                        <div>
                            <label class="block font-bold text-slate-600 mb-1">Standar Min (QCPC)</label>
                            <input type="number" step="0.01" name="std_min" placeholder="mis. 26" class="w-full px-3 py-2 border border-[#d1d3e2] rounded-lg font-mono">
                        </div>
                        <div>
                            <label class="block font-bold text-slate-600 mb-1">Standar Max (QCPC)</label>
                            <input type="number" step="0.01" name="std_max" placeholder="mis. 32" class="w-full px-3 py-2 border border-[#d1d3e2] rounded-lg font-mono">
                        </div>
                        <div>
                            <label class="block font-bold text-slate-600 mb-1">Hasil Aktual</label>
                            <input type="number" step="0.01" name="actual_value" required placeholder="mis. 29.5" class="w-full px-3 py-2 border border-[#d1d3e2] rounded-lg font-mono font-bold">
                        </div>
                        <div class="sm:col-span-2">
                            <label class="block font-bold text-slate-600 mb-1">Catatan / Tindakan Adjustment</label>
                            <input type="text" name="notes" placeholder="Catatan pemeriksaan atau adjustment..." class="w-full px-3 py-2 border border-[#d1d3e2] rounded-lg">
                        </div>
                        <div>
                            <label class="block font-bold text-slate-600 mb-1">Lampiran File Check Sheet (Opsional)</label>
                            <input type="file" name="attachment" class="w-full px-2 py-1.5 border border-[#d1d3e2] rounded-lg text-[11px]">
                        </div>
                        <div class="sm:col-span-3 flex justify-end">
                            <button type="submit" class="px-5 py-2 btn-epindo-green rounded-lg text-xs font-extrabold">
                                Simpan &amp; Validasi QCPC
                            </button>
                        </div>
                    </form>
                </div>

            @elseif($mod === 'checksheet')
                <div class="space-y-4">
                    @include('lines._checksheet_live')

                    <div class="bg-white rounded-xl border border-[#e3e6f0] p-4 space-y-2">
                        <div class="flex flex-wrap items-center justify-between gap-2">
                            <h3 class="text-xs font-bold text-slate-700">Riwayat Input Check Sheet Lokal ({{ $ws['checksheet_entries']->count() }} entri)</h3>
                            <a href="{{ route('line.home', ['line' => $prof['slug'], 'month' => $ws['month'], 'year' => $ws['year'], 'module' => 'upload-checksheet']) }}" class="text-xs font-bold text-[#4e73df] hover:underline">+ Input / Upload Check Sheet</a>
                        </div>
                        <div class="overflow-x-auto">
                                <table class="w-full text-left border-collapse text-xs border border-[#e3e6f0]">
                                    <thead><tr class="bg-[#f8f9fc] text-slate-600 font-bold border-b border-[#e3e6f0]"><th class="py-2 px-2.5">Tanggal / Shift</th><th class="py-2 px-2.5">Kategori</th><th class="py-2 px-2.5">Proses &amp; Parameter</th><th class="py-2 px-2.5">Standar</th><th class="py-2 px-2.5">Aktual</th><th class="py-2 px-2.5">Status</th><th class="py-2 px-2.5">PIC</th></tr></thead>
                                    <tbody class="divide-y divide-[#e3e6f0]">
                                        @forelse($ws['checksheet_entries'] as $ce)
                                            <tr>
                                                <td class="py-1.5 px-2.5 font-mono">{{ $ce->check_date->format('d-m-Y') }} ({{ $ce->shift }})</td>
                                                <td class="py-1.5 px-2.5 font-bold">{{ $ce->category }}</td>
                                                <td class="py-1.5 px-2.5"><b>{{ $ce->parameter_name }}</b> — {{ $ce->process_name }}</td>
                                                <td class="py-1.5 px-2.5 font-mono">{{ $ce->std_min ?? '-' }} – {{ $ce->std_max ?? '-' }} {{ $ce->unit }}</td>
                                                <td class="py-1.5 px-2.5 font-mono font-bold">{{ $ce->actual_value }} {{ $ce->unit }}</td>
                                                <td class="py-1.5 px-2.5"><span class="px-2 py-0.5 rounded text-[10px] font-bold {{ $ce->status === 'OK' ? 'bg-emerald-100 text-emerald-800' : 'bg-rose-100 text-rose-800' }}">{{ $ce->status }}</span></td>
                                                <td class="py-1.5 px-2.5">{{ $ce->inspector_name }}</td>
                                            </tr>
                                        @empty
                                            <tr><td colspan="7" class="py-4 text-center text-slate-400">Belum ada input Check Sheet baru di bulan ini. Klik "+ Input / Upload Check Sheet" di atas untuk menambahkan.</td></tr>
                                        @endforelse
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </div>

            @elseif($mod === 'persentase')
                <div class="bg-white rounded-xl border border-[#e3e6f0] p-4 space-y-4">
                    <h2 class="text-sm font-extrabold text-[#4e73df]">Scorecard Persentase Kinerja Lengkap — Line {{ $prof['display'] }} ({{ $ws['month_name'] }} {{ $ws['year'] }})</h2>
                    <div class="h-[260px] relative"><canvas id="line-scorecard-chart"></canvas></div>
                </div>

            @elseif($mod === 'maintenance-mesin')
                <div class="bg-white rounded-xl border border-[#e3e6f0] p-4 space-y-4">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <div>
                            <h2 class="text-sm font-extrabold text-[#4e73df]">Maintenance Mesin &amp; Register SPP — Line {{ $prof['display'] }}</h2>
                            <p class="text-xs text-slate-500">Downtime {{ $ln['downtime_hours'] }} Jam • Availability {{ number_format((float) $ln['availability'], 1) }}% • {{ $ws['overdue_orders_count'] }} SPP Overdue.</p>
                        </div>
                        <a href="{{ route('surat-perintaan-perbaikan.create') }}" class="px-3 py-1.5 btn-epindo-green rounded-lg text-xs font-bold">+ Buat SPP Baru</a>
                    </div>
                    <div class="overflow-x-auto">
                        <table class="w-full text-left border-collapse text-xs border border-[#e3e6f0]">
                            <thead><tr class="bg-[#f8f9fc] text-slate-600 font-bold border-b border-[#e3e6f0]"><th class="py-2 px-3">Nomor SPP</th><th class="py-2 px-3">Tanggal</th><th class="py-2 px-3">Mesin / Alat</th><th class="py-2 px-3">Downtime</th><th class="py-2 px-3">Status</th><th class="py-2 px-3 text-right">Aksi</th></tr></thead>
                            <tbody class="divide-y divide-[#e3e6f0]">
                                @forelse($ws['line_orders'] as $ord)
                                    <tr>
                                        <td class="py-2 px-3 font-mono font-bold text-[#4e73df]">{{ $ord->nomor }}</td>
                                        <td class="py-2 px-3 font-mono">{{ $ord->tanggal_request?->format('d-m-Y') }}</td>
                                        <td class="py-2 px-3 font-semibold">{{ $ord->nama_alat ?: '-' }}</td>
                                        <td class="py-2 px-3 font-mono">
                                            @if($ord->isStopDowntime())
                                                <span class="text-rose-700 font-bold">{{ $ord->effectiveOeeDowntimeHours() }} Jam</span>
                                            @else
                                                <span class="text-slate-500">0 Jam <span class="text-[10px]">(Repair {{ $ord->effectiveRepairHours() }}j)</span></span>
                                            @endif
                                        </td>
                                        <td class="py-2 px-3"><span class="px-2 py-0.5 rounded bg-slate-100 text-slate-700 font-bold text-[10px]">{{ $ord->status->value }}</span></td>
                                        <td class="py-2 px-3 text-right"><a href="{{ route('surat-perintaan-perbaikan.edit', $ord) }}" class="text-[#4e73df] font-bold hover:underline">Detail →</a></td>
                                    </tr>
                                @empty
                                    <tr><td colspan="6" class="py-4 text-center text-slate-400">Belum ada SPP terdaftar untuk Line {{ $prof['display'] }}.</td></tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>

                    @if(!empty($ws['autonomous_mtc']))
                        <div class="pt-3 border-t border-[#e3e6f0] space-y-2">
                            <div class="text-xs font-extrabold text-slate-700">Checklist Autonomous Maintenance Line {{ $prof['display'] }} ({{ count($ws['autonomous_mtc']) }} Item — ERP Existing)</div>
                            <div class="overflow-x-auto max-h-72 overflow-y-auto border border-[#e3e6f0] rounded-lg">
                                <table class="w-full text-left border-collapse text-xs">
                                    <thead>
                                        <tr class="bg-[#f8f9fc] text-slate-600 font-bold border-b border-[#e3e6f0]">
                                            <th class="py-1.5 px-3">Item Check</th>
                                            <th class="py-1.5 px-3">Metode</th>
                                            <th class="py-1.5 px-3">Frekuensi</th>
                                            <th class="py-1.5 px-3">Standar</th>
                                        </tr>
                                    </thead>
                                    <tbody class="divide-y divide-[#e3e6f0]">
                                        @foreach($ws['autonomous_mtc'] as $am)
                                            <tr>
                                                <td class="py-1.5 px-3 font-semibold text-slate-800">{{ $am['item_check'] }}</td>
                                                <td class="py-1.5 px-3 text-slate-600">{{ $am['metode'] }}</td>
                                                <td class="py-1.5 px-3 text-slate-600">{{ $am['frekuensi'] }}</td>
                                                <td class="py-1.5 px-3 text-emerald-700 font-semibold">{{ $am['standar'] }}</td>
                                            </tr>
                                        @endforeach
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    @endif
                </div>


                {{-- Modal Grafik Konsentrasi Harian & Penambahan Chemical (Rutin, Extra, Maintenance) --}}
                <div id="lab-chem-modal" class="fixed inset-0 bg-slate-900/60 z-50 hidden items-center justify-center p-4">
                    <div class="bg-white rounded-xl max-w-5xl w-full max-h-[90vh] overflow-y-auto p-5 shadow-2xl border border-[#e3e6f0] space-y-4">
                        <div class="flex items-start justify-between border-b border-[#e3e6f0] pb-2">
                            <div>
                                <div class="text-[10px] font-extrabold uppercase text-[#4e73df]">Grafik Konsentrasi &amp; Penambahan Chemical Harian</div>
                                <h3 id="lcm-title" class="text-sm font-extrabold text-slate-800">Memuat...</h3>
                            </div>
                            <button type="button" onclick="closeLabChemModal()" class="text-slate-400 hover:text-slate-700 text-xl leading-none">&times;</button>
                        </div>

                        <div class="h-[250px] relative">
                            <canvas id="lcm-canvas"></canvas>
                        </div>

                        <div class="space-y-1.5">
                            <div class="text-xs font-extrabold text-slate-700">Penambahan Chemical per Hari (Terpisah per Jenis)</div>
                            <div class="overflow-x-auto border border-[#e3e6f0] rounded-lg">
                                <table class="w-full text-[10.5px]" id="lcm-table"></table>
                            </div>
                        </div>
                    </div>
                </div>

            @elseif($mod === 'preventive-maintenance')
                @php
                    $pm = $ws['pm_summary'];
                    $pmBadge = [
                        'selesai' => 'bg-emerald-100 text-emerald-800',
                        'sebagian' => 'bg-amber-100 text-amber-800',
                        'terlambat' => 'bg-rose-100 text-rose-800',
                        'tidak_dilakukan' => 'bg-slate-200 text-slate-700',
                        'terjadwal' => 'bg-blue-50 text-[#4e73df]',
                    ];
                    $pmLabel = [
                        'selesai' => 'Selesai', 'sebagian' => 'Sebagian', 'terlambat' => 'Terlambat',
                        'tidak_dilakukan' => 'Tidak Dilakukan', 'terjadwal' => 'Terjadwal',
                    ];
                @endphp
                <div class="bg-white rounded-xl border border-[#e3e6f0] p-4 space-y-4">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <div>
                            <h2 class="text-sm font-extrabold text-[#4e73df]">Preventive Maintenance — Line {{ $prof['display'] }}</h2>
                            <p class="text-xs text-slate-500">Rencana PM terjadwal per mesin, rekap temuan, dan % PM completion (KPI MNT-01) periode {{ $pm['period_start'] }} — {{ $pm['period_end'] }}.</p>
                        </div>
                        <a href="{{ route('preventive-maintenance.index', ['line' => $prof['code'], 'month' => $ws['month'], 'year' => $ws['year']]) }}" class="px-3 py-1.5 btn-epindo-blue rounded-lg text-xs font-bold">Buka Modul PM →</a>
                    </div>

                    <div class="grid grid-cols-2 sm:grid-cols-5 gap-3">
                        <div class="p-3 rounded-lg bg-[#f8f9fc] border border-[#e3e6f0]"><div class="text-[10px] text-slate-500 font-bold">PM Terjadwal</div><div class="text-xl font-extrabold font-mono">{{ $pm['scheduled_total'] }}</div></div>
                        <div class="p-3 rounded-lg bg-emerald-50 border border-emerald-200"><div class="text-[10px] text-emerald-700 font-bold">PM Selesai</div><div class="text-xl font-extrabold font-mono text-emerald-800">{{ $pm['done_total'] }}</div></div>
                        <div class="p-3 rounded-lg bg-rose-50 border border-rose-200"><div class="text-[10px] text-rose-700 font-bold">PM Terlambat</div><div class="text-xl font-extrabold font-mono text-rose-800">{{ $pm['late_total'] }}</div></div>
                        <div class="p-3 rounded-lg bg-blue-50 border border-blue-200"><div class="text-[10px] text-[#4e73df] font-bold">% PM Completion</div><div class="text-xl font-extrabold font-mono text-[#4e73df]">{{ number_format($pm['completion_pct'], 2) }}%</div></div>
                        <div class="p-3 rounded-lg bg-amber-50 border border-amber-200"><div class="text-[10px] text-amber-800 font-bold">Downtime PM</div><div class="text-xl font-extrabold font-mono text-amber-900">{{ number_format($pm['downtime_hours'], 1) }}j</div></div>
                    </div>

                    <div class="space-y-2">
                        <h3 class="text-xs font-extrabold text-slate-700">Rekap per Mesin ({{ count($pm['rows_by_machine']) }} mesin)</h3>
                        <div class="overflow-x-auto border border-[#e3e6f0] rounded-xl">
                            <table class="w-full text-left border-collapse text-xs">
                                <thead>
                                    <tr class="bg-[#f8f9fc] text-slate-600 font-bold border-b border-[#e3e6f0]">
                                        <th class="py-2 px-3">Mesin</th>
                                        <th class="py-2 px-3">Kategori</th>
                                        <th class="py-2 px-3 text-center">Terjadwal</th>
                                        <th class="py-2 px-3 text-center">Selesai</th>
                                        <th class="py-2 px-3 text-center">Terlambat</th>
                                        <th class="py-2 px-3 text-center">Temuan</th>
                                        <th class="py-2 px-3 text-right">Jam</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-[#e3e6f0]">
                                    @forelse($pm['rows_by_machine'] as $mg)
                                        <tr class="hover:bg-blue-25">
                                            <td class="py-2 px-3 font-bold text-slate-800">{{ $mg['machine_name'] }} <span class="text-[10px] text-slate-400 font-mono">{{ $mg['machine_code'] }}</span></td>
                                            <td class="py-2 px-3">{{ $mg['category'] }}</td>
                                            <td class="py-2 px-3 font-mono text-center">{{ $mg['scheduled_total'] }}</td>
                                            <td class="py-2 px-3 font-mono text-center text-emerald-700 font-bold">{{ $mg['done_total'] }}</td>
                                            <td class="py-2 px-3 font-mono text-center text-rose-700 font-bold">{{ $mg['late_total'] }}</td>
                                            <td class="py-2 px-3 font-mono text-center text-amber-700">{{ $mg['findings_count'] }}</td>
                                            <td class="py-2 px-3 font-mono text-right">{{ number_format($mg['actual_hours'], 1) }}</td>
                                        </tr>
                                    @empty
                                        <tr><td colspan="7" class="py-4 text-center text-slate-400">Belum ada rencana PM aktif untuk Line {{ $prof['display'] }}.</td></tr>
                                    @endforelse
                                </tbody>
                            </table>
                        </div>
                    </div>

                    <div class="space-y-2">
                        <h3 class="text-xs font-extrabold text-slate-700">Jadwal PM Terdekat</h3>
                        <div class="overflow-x-auto border border-[#e3e6f0] rounded-xl">
                            <table class="w-full text-left border-collapse text-xs">
                                <thead>
                                    <tr class="bg-[#f8f9fc] text-slate-600 font-bold border-b border-[#e3e6f0]">
                                        <th class="py-2 px-3">Tanggal PM</th>
                                        <th class="py-2 px-3">Mesin</th>
                                        <th class="py-2 px-3">Kegiatan</th>
                                        <th class="py-2 px-3">Frekuensi</th>
                                        <th class="py-2 px-3">PIC</th>
                                        <th class="py-2 px-3">Status</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-[#e3e6f0]">
                                    @forelse(collect($pm['rows'])->sortByDesc('scheduled_date_iso')->take(25) as $pmRow)
                                        <tr class="{{ $pmRow['status'] === 'terlambat' ? 'bg-rose-50/40' : '' }} hover:bg-blue-25">
                                            <td class="py-1.5 px-3 font-mono font-bold">{{ $pmRow['scheduled_date'] }}</td>
                                            <td class="py-1.5 px-3">{{ $pmRow['machine_name'] }}</td>
                                            <td class="py-1.5 px-3">{{ $pmRow['plan_name'] }}</td>
                                            <td class="py-1.5 px-3">{{ $pmRow['frequency'] }}</td>
                                            <td class="py-1.5 px-3">{{ $pmRow['pic_name'] }}</td>
                                            <td class="py-1.5 px-3"><span class="px-2 py-0.5 rounded text-[10px] font-bold {{ $pmBadge[$pmRow['status']] ?? 'bg-slate-100 text-slate-700' }}">{{ $pmLabel[$pmRow['status']] ?? $pmRow['status'] }}</span></td>
                                        </tr>
                                    @empty
                                        <tr><td colspan="6" class="py-4 text-center text-slate-400">Belum ada jadwal PM.</td></tr>
                                    @endforelse
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>

            @elseif($mod === 'wi-opl')
                <div class="bg-white rounded-xl border border-[#e3e6f0] p-4 space-y-4">
                    <h2 class="text-sm font-extrabold text-[#4e73df]">Work Instruction (WI), OPL &amp; Standar Kritis QCPC — Line {{ $prof['display'] }}</h2>
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-2.5">
                        @foreach($ws['wi_docs'] as $doc)
                            <div class="p-3 rounded-lg border border-[#e3e6f0] bg-[#f8f9fc] flex items-start justify-between gap-2">
                                <div>
                                    <span class="px-1.5 py-0.5 rounded text-[9.5px] font-mono font-bold {{ $doc['type'] === 'WI' ? 'bg-blue-100 text-[#4e73df]' : 'bg-amber-100 text-amber-800' }}">{{ $doc['code'] }}</span>
                                    <div class="text-xs font-bold text-slate-800 mt-1">{{ $doc['title'] }}</div>
                                    <div class="text-[10px] text-slate-500 mt-0.5">PIC: {{ $doc['owner'] }} • Frekuensi: {{ $doc['freq'] }}</div>
                                </div>
                            </div>
                        @endforeach
                    </div>

                    <div class="space-y-1.5">
                        <h3 class="text-xs font-extrabold text-amber-800 uppercase">Standar Parameter Proses Kritis QCPC ({{ $prof['qcpc_doc'] }})</h3>
                        <div class="overflow-x-auto">
                            <table class="w-full text-left border-collapse text-xs border border-[#e3e6f0]">
                                <thead><tr class="bg-amber-50 text-amber-900 font-bold border-b border-amber-200"><th class="py-2 px-2.5">No</th><th class="py-2 px-2.5">Proses</th><th class="py-2 px-2.5">Konsentrasi Chemical</th><th class="py-2 px-2.5">Temperature</th><th class="py-2 px-2.5">pH / Arus / Waktu</th><th class="py-2 px-2.5">Frekuensi</th></tr></thead>
                                <tbody class="divide-y divide-[#e3e6f0]">
                                    @foreach($ws['qcpc_standards'] as $st)
                                        <tr>
                                            <td class="py-1.5 px-2.5 font-mono font-bold">{{ $st['no'] }}</td>
                                            <td class="py-1.5 px-2.5 font-semibold">{{ $st['process'] }}</td>
                                            <td class="py-1.5 px-2.5">{{ $st['chem'] }}</td>
                                            <td class="py-1.5 px-2.5 font-mono">{{ $st['temp'] }}</td>
                                            <td class="py-1.5 px-2.5">{{ $st['ph_amp'] }}</td>
                                            <td class="py-1.5 px-2.5 text-slate-500">{{ $st['freq'] }}</td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>

            @elseif(in_array($mod, ['budget', 'permintaan-pembelian'], true))
                <div class="bg-white rounded-xl border border-[#e3e6f0] p-4 space-y-4">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <h2 class="text-sm font-extrabold text-[#4e73df]">
                            {{ $mod === 'budget' ? 'Budgeting & Cost Down OPAC' : 'Permintaan Pembelian (Sparepart SPP)' }} — Line {{ $prof['display'] }}
                        </h2>
                        <a href="{{ route('opac.index') }}" class="px-3 py-1.5 btn-epindo-blue rounded-lg text-xs font-bold">Buka Laporan OPAC →</a>
                    </div>
                    @if($mod === 'permintaan-pembelian')
                        <div class="overflow-x-auto">
                            <table class="w-full text-left border-collapse text-xs border border-[#e3e6f0]">
                                <thead><tr class="bg-[#f8f9fc] text-slate-600 font-bold border-b border-[#e3e6f0]"><th class="py-2 px-3">No. SPP</th><th class="py-2 px-3">Tanggal</th><th class="py-2 px-3">Alat</th><th class="py-2 px-3">Nama Sparepart</th><th class="py-2 px-3">Qty</th><th class="py-2 px-3">Status</th></tr></thead>
                                <tbody class="divide-y divide-[#e3e6f0]">
                                    @forelse($ws['line_spareparts'] as $sp)
                                        <tr>
                                            <td class="py-2 px-3 font-mono font-bold text-[#4e73df]">{{ $sp['nomor_spp'] }}</td>
                                            <td class="py-2 px-3 font-mono">{{ $sp['tanggal'] }}</td>
                                            <td class="py-2 px-3">{{ $sp['nama_alat'] }}</td>
                                            <td class="py-2 px-3 font-bold">{{ $sp['part_name'] }} <span class="text-slate-400 font-normal">{{ $sp['spec'] }}</span></td>
                                            <td class="py-2 px-3 font-mono">{{ $sp['qty'] }} {{ $sp['unit'] }}</td>
                                            <td class="py-2 px-3">{{ $sp['status'] }}</td>
                                        </tr>
                                    @empty
                                        <tr><td colspan="6" class="py-4 text-center text-slate-400">Belum ada permintaan sparepart pada SPP Line {{ $prof['display'] }}.</td></tr>
                                    @endforelse
                                </tbody>
                            </table>
                        </div>
                    @else
                        <div class="overflow-x-auto">
                            <table class="w-full text-left border-collapse text-xs border border-[#e3e6f0]">
                                <thead><tr class="bg-[#f8f9fc] text-slate-600 font-bold border-b border-[#e3e6f0]"><th class="py-2 px-2.5">Bulan</th><th class="py-2 px-2.5 text-right">Target Budget (Jt)</th><th class="py-2 px-2.5 text-right">Aktual Total (Jt)</th><th class="py-2 px-2.5 text-right">Regular (Jt)</th><th class="py-2 px-2.5 text-right">Irregular (Jt)</th><th class="py-2 px-2.5 text-right">Cost Down (Jt)</th></tr></thead>
                                <tbody class="divide-y divide-[#e3e6f0] font-mono">
                                    @foreach($ws['history_12'] as $h)
                                        <tr class="{{ $h['month'] === $ws['month'] ? 'bg-blue-50/70 font-bold' : '' }}">
                                            <td class="py-1.5 px-2.5 font-sans font-bold">{{ $h['label'] }} {{ $ws['year'] }}</td>
                                            <td class="py-1.5 px-2.5 text-right">{{ $h['budget_target'] ?? '-' }}</td>
                                            <td class="py-1.5 px-2.5 text-right text-[#4e73df] font-bold">{{ $h['budget_actual'] ?? '-' }}</td>
                                            <td class="py-1.5 px-2.5 text-right">{{ $h['budget_regular'] ?? '-' }}</td>
                                            <td class="py-1.5 px-2.5 text-right text-rose-700">{{ $h['budget_irregular'] ?? '-' }}</td>
                                            <td class="py-1.5 px-2.5 text-right text-emerald-700">{{ $h['cost_down_actual'] ?? '-' }}</td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    @endif


                    @if($mod === 'chemical' && ! empty($ws['chemical_data']))
                        @php $cd = $ws['chemical_data']; $an = $cd['analysis'] ?? []; @endphp
                        {{-- Analisa & Saran --}}
                        @if(! empty($an['suggestions']))
                            <div class="p-3 rounded-xl border {{ ($an['over_usage_count'] ?? 0) > 0 || ($an['oos_count'] ?? 0) > 0 ? 'bg-amber-50 border-amber-300' : 'bg-emerald-50 border-emerald-200' }} space-y-1.5">
                                <div class="text-xs font-extrabold text-slate-800">Analisa &amp; Saran Pengendalian Chemical — Line {{ $prof['display'] }}</div>
                                <ul class="list-disc list-inside text-[11px] text-slate-700 space-y-0.5">
                                    @foreach($an['suggestions'] as $sug)
                                        <li>{{ $sug }}</li>
                                    @endforeach
                                </ul>
                            </div>
                        @endif

                        {{-- Tabs Control Harian: Standar | Aktual | Ekstra | Maintenance | Summary --}}
                        <div class="pt-2 border-t border-[#e3e6f0] space-y-3">
                            <div class="flex flex-wrap items-center justify-between gap-2">
                                <div class="flex flex-wrap gap-1.5" id="chem-tabs">
                                    @foreach(['standar' => 'Standar', 'aktual' => 'Aktual', 'ekstra' => 'Ekstra', 'mtc' => 'Maintenance', 'summary' => 'Summary'] as $tk => $tl)
                                        <button type="button" onclick="showChemTab('{{ $tk }}')" data-chem-tab="{{ $tk }}"
                                            class="chem-tab-btn px-3 py-1 rounded-full text-xs font-bold transition {{ $tk === 'standar' ? 'bg-[#4e73df] text-white' : 'bg-slate-100 text-slate-700 hover:bg-slate-200' }}">
                                            {{ $tl }}
                                        </button>
                                    @endforeach
                                </div>
                                <input type="search" id="chem-search" placeholder="Cari proses / nama chemical..." class="w-full sm:w-60 px-3 py-1 border border-[#d1d3e2] rounded-md text-xs">
                            </div>

                            @foreach(['standar', 'aktual', 'ekstra', 'mtc'] as $tk)
                                <div id="chem-pane-{{ $tk }}" class="chem-pane {{ $tk === 'standar' ? '' : 'hidden' }} overflow-x-auto max-h-[460px] border border-[#e3e6f0] rounded-lg">
                                    <table class="w-full text-[10.5px]">
                                        <thead class="sticky top-0 bg-[#f8f9fc] z-10">
                                            <tr class="text-slate-600 font-bold border-b border-[#e3e6f0]">
                                                <th class="py-2 px-2 text-left min-w-[110px]">Proses</th>
                                                <th class="py-2 px-2 text-left min-w-[150px]">Chemical</th>
                                                @for($d = 1; $d <= ($cd['days'] ?? 31); $d++)
                                                    <th class="py-2 px-1 text-right min-w-[42px]">{{ sprintf('%02d', $d) }}</th>
                                                @endfor
                                                <th class="py-2 px-2 text-right bg-blue-50 min-w-[80px]">Akumulasi</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            @forelse($cd[$tk] as $cr)
                                                <tr class="border-b border-[#e3e6f0] hover:bg-slate-50 chem-row">
                                                    <td class="py-1.5 px-2 font-semibold">{{ $cr['proses'] }}</td>
                                                    <td class="py-1.5 px-2 font-bold text-slate-800">{{ $cr['chemical'] }}</td>
                                                    @for($d = 1; $d <= ($cd['days'] ?? 31); $d++)
                                                        <td class="py-1.5 px-1 text-right font-mono {{ ($cr['days'][$d] ?? 0) > 0 ? 'text-slate-800' : 'text-slate-300' }}">
                                                            {{ ($cr['days'][$d] ?? 0) > 0 ? number_format($cr['days'][$d], 2, ',', '.') : '0' }}
                                                        </td>
                                                    @endfor
                                                    <td class="py-1.5 px-2 text-right font-mono font-bold bg-blue-50/50 text-[#4e73df]">{{ number_format($cr['total'], 2, ',', '.') }} {{ $cr['unit'] }}</td>
                                                </tr>
                                            @empty
                                                <tr><td colspan="{{ ($cd['days'] ?? 31) + 3 }}" class="py-6 text-center text-slate-400">Tidak ada data {{ $tk }} untuk bulan ini.</td></tr>
                                            @endforelse
                                        </tbody>
                                    </table>
                                </div>
                            @endforeach

                            <div id="chem-pane-summary" class="chem-pane hidden overflow-x-auto max-h-[460px] border border-[#e3e6f0] rounded-lg">
                                <table class="w-full text-[11px]">
                                    <thead class="sticky top-0 bg-[#f8f9fc]">
                                        <tr class="text-slate-600 font-bold border-b border-[#e3e6f0]">
                                            <th class="py-2 px-2 text-left">Proses</th>
                                            <th class="py-2 px-2 text-left">Chemical</th>
                                            <th class="py-2 px-2 text-right">Standar</th>
                                            <th class="py-2 px-2 text-right">Aktual</th>
                                            <th class="py-2 px-2 text-right">Ekstra</th>
                                            <th class="py-2 px-2 text-right">Maintenance</th>
                                            <th class="py-2 px-2 text-right">Selisih (Akt+Eks - Std)</th>
                                            <th class="py-2 px-2 text-center">% vs Standar</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        @forelse($cd['summary'] as $sr)
                                            <tr class="border-b border-[#e3e6f0] hover:bg-slate-50 chem-row font-mono">
                                                <td class="py-1.5 px-2 font-sans">{{ $sr['proses'] }}</td>
                                                <td class="py-1.5 px-2 font-sans font-bold">{{ $sr['chemical'] }}</td>
                                                <td class="py-1.5 px-2 text-right">{{ number_format($sr['standar'], 2, ',', '.') }}</td>
                                                <td class="py-1.5 px-2 text-right">{{ number_format($sr['aktual'], 2, ',', '.') }}</td>
                                                <td class="py-1.5 px-2 text-right">{{ number_format($sr['ekstra'], 2, ',', '.') }}</td>
                                                <td class="py-1.5 px-2 text-right">{{ number_format($sr['mtc'], 2, ',', '.') }}</td>
                                                <td class="py-1.5 px-2 text-right font-bold {{ $sr['selisih'] > 0 ? 'text-rose-700' : 'text-emerald-700' }}">{{ number_format($sr['selisih'], 2, ',', '.') }} {{ $sr['unit'] }}</td>
                                                <td class="py-1.5 px-2 text-center font-bold {{ ($sr['ratio_pct'] ?? 0) > 110 ? 'text-rose-700' : 'text-emerald-700' }}">{{ $sr['ratio_pct'] !== null ? $sr['ratio_pct'].'%' : '—' }}</td>
                                            </tr>
                                        @empty
                                            <tr><td colspan="8" class="py-6 text-center text-slate-400">Tidak ada summary chemical.</td></tr>
                                        @endforelse
                                    </tbody>
                                </table>
                            </div>
                        </div>
                        <script>
                            function showChemTab(key) {
                                document.querySelectorAll('.chem-pane').forEach(el => el.classList.add('hidden'));
                                document.getElementById('chem-pane-' + key)?.classList.remove('hidden');
                                document.querySelectorAll('.chem-tab-btn').forEach(b => {
                                    const active = b.dataset.chemTab === key;
                                    b.className = 'chem-tab-btn px-3 py-1 rounded-full text-xs font-bold transition ' + (active ? 'bg-[#4e73df] text-white' : 'bg-slate-100 text-slate-700 hover:bg-slate-200');
                                });
                            }
                            document.getElementById('chem-search')?.addEventListener('input', function () {
                                const q = this.value.trim().toLowerCase();
                                document.querySelectorAll('.chem-row').forEach(tr => {
                                    tr.style.display = !q || tr.textContent.toLowerCase().includes(q) ? '' : 'none';
                                });
                            });
                        </script>
                    @endif
                    @if($mod === 'lab' && ! empty($ws['lab_data']))
                        @php $ld = $ws['lab_data']; $lan = $ld['analysis'] ?? []; @endphp
                        @if(! empty($lan['suggestions']))
                            <div class="p-3 rounded-xl border {{ ($lan['total_oos'] ?? 0) > 0 ? 'bg-amber-50 border-amber-300' : 'bg-emerald-50 border-emerald-200' }} space-y-1">
                                <div class="text-xs font-extrabold text-slate-800">Analisa &amp; Saran Lab — Line {{ $prof['display'] }}</div>
                                <ul class="list-disc list-inside text-[11px] text-slate-700 space-y-0.5">
                                    @foreach($lan['suggestions'] as $sug)
                                        <li>{{ $sug }}</li>
                                    @endforeach
                                </ul>
                            </div>
                        @endif

                        @if(! empty($ld['detail']))
                            @php $detSess = $ld['detail']['session']; @endphp
                            <div class="pt-2 border-t border-[#e3e6f0] space-y-3">
                                <div class="flex flex-wrap items-center justify-between gap-2">
                                    <div class="text-xs font-extrabold text-slate-800">
                                        Detail Hasil Analisa Tanggal <span class="font-mono text-[#4e73df]">{{ $detSess->tgl }}</span> — PIC: {{ $detSess->pic_lab ?: '-' }}
                                    </div>
                                    <a href="{{ route('line.home', ['line' => $prof['slug'], 'month' => $ws['month'], 'year' => $ws['year'], 'module' => 'lab']) }}" class="px-3 py-1 rounded bg-slate-100 hover:bg-slate-200 text-slate-700 text-xs font-bold">← Kembali ke Daftar Tanggal</a>
                                </div>
                                <div class="overflow-x-auto border border-[#e3e6f0] rounded-lg">
                                    <table class="w-full text-[11px]">
                                        <thead>
                                            <tr class="bg-[#f8f9fc] text-slate-600 font-bold border-b border-[#e3e6f0]">
                                                <th class="py-2 px-2 text-left">Proses</th>
                                                <th class="py-2 px-2 text-left">Chemical</th>
                                                <th class="py-2 px-2 text-center">Standar</th>
                                                <th class="py-2 px-2 text-right">Hasil Analisa</th>
                                                <th class="py-2 px-2 text-center">Status</th>
                                                <th class="py-2 px-2 text-right">Rekomendasi Extra</th>
                                                <th class="py-2 px-2 text-right">Hasil Akhir</th>
                                                <th class="py-2 px-2 text-left">Keterangan</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            @foreach($ld['detail']['items'] as $it)
                                                <tr class="border-b border-[#e3e6f0] hover:bg-slate-50">
                                                    <td class="py-1.5 px-2 font-semibold">{{ $it['proses'] }}</td>
                                                    <td class="py-1.5 px-2 font-bold">{{ $it['chemical'] }}</td>
                                                    <td class="py-1.5 px-2 text-center font-mono">{{ $it['std_min'] ?? '-' }} – {{ $it['std_max'] ?? '-' }} {{ $it['satuan'] }}</td>
                                                    <td class="py-1.5 px-2 text-right font-mono font-bold {{ $it['oos'] ? 'text-rose-700' : 'text-emerald-700' }}">{{ $it['hasil'] ?? '-' }}</td>
                                                    <td class="py-1.5 px-2 text-center">
                                                        <span class="px-1.5 py-0.5 rounded text-[9.5px] font-bold {{ $it['oos'] ? 'bg-rose-100 text-rose-700' : 'bg-emerald-100 text-emerald-700' }}">{{ $it['dir'] }}</span>
                                                    </td>
                                                    <td class="py-1.5 px-2 text-right font-mono">{{ $it['rekomendasi_extra'] ?: '-' }}</td>
                                                    <td class="py-1.5 px-2 text-right font-mono">{{ $it['hasil_akhir'] ?: '-' }}</td>
                                                    <td class="py-1.5 px-2 text-[10.5px]">{{ $it['keterangan'] ?: '-' }}</td>
                                                </tr>
                                            @endforeach
                                        </tbody>
                                    </table>
                                </div>
                            </div>
                        @else
                            <div class="pt-2 border-t border-[#e3e6f0] space-y-2">
                                <div class="text-xs font-extrabold text-slate-700">Data Hasil Analisa — Line {{ $prof['display'] }} ({{ count($ld['sessions']) }} entri)</div>
                                <div class="overflow-x-auto border border-[#e3e6f0] rounded-lg">
                                    <table class="w-full text-[11px]">
                                        <thead>
                                            <tr class="bg-[#f8f9fc] text-slate-600 font-bold border-b border-[#e3e6f0]">
                                                <th class="py-2 px-2 text-center w-10">No</th>
                                                <th class="py-2 px-2 text-left">Tanggal</th>
                                                <th class="py-2 px-2 text-left">PIC Lab</th>
                                                <th class="py-2 px-2 text-left">KA Lab</th>
                                                <th class="py-2 px-2 text-center">Accept KA Lab</th>
                                                <th class="py-2 px-2 text-left">KA Line</th>
                                                <th class="py-2 px-2 text-center">Accept KA Line</th>
                                                <th class="py-2 px-2 text-center">OOS</th>
                                                <th class="py-2 px-2 text-center">Aksi</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            @forelse($ld['sessions'] as $i => $ls)
                                                <tr class="border-b border-[#e3e6f0] hover:bg-slate-50">
                                                    <td class="py-1.5 px-2 text-center text-slate-400">{{ $i + 1 }}</td>
                                                    <td class="py-1.5 px-2 font-mono font-bold">{{ $ls['tgl'] }}</td>
                                                    <td class="py-1.5 px-2 font-semibold">{{ $ls['pic_lab'] }}</td>
                                                    <td class="py-1.5 px-2">{{ $ls['ka_lab'] ?: '-' }}</td>
                                                    <td class="py-1.5 px-2 text-center"><span class="px-1.5 py-0.5 rounded bg-emerald-50 text-emerald-700 border border-emerald-200 font-bold">✓</span></td>
                                                    <td class="py-1.5 px-2">{{ $ls['ka_line'] ?: '-' }}</td>
                                                    <td class="py-1.5 px-2 text-center"><span class="px-1.5 py-0.5 rounded bg-emerald-50 text-emerald-700 border border-emerald-200 font-bold">✓</span></td>
                                                    <td class="py-1.5 px-2 text-center font-mono font-bold {{ $ls['oos_count'] > 0 ? 'text-rose-700' : 'text-emerald-700' }}">{{ $ls['oos_count'] }}/{{ $ls['item_count'] }}</td>
                                                    <td class="py-1.5 px-2 text-center">
                                                        <a href="{{ route('line.home', ['line' => $prof['slug'], 'month' => $ws['month'], 'year' => $ws['year'], 'module' => 'lab', 'lab_id' => $ls['id']]) }}" class="inline-flex px-2.5 py-1 rounded bg-[#4e73df] text-white text-[10.5px] font-bold">👁 Detail</a>
                                                    </td>
                                                </tr>
                                            @empty
                                                <tr><td colspan="9" class="py-6 text-center text-slate-400">Belum ada data hasil analisa lab bulan ini.</td></tr>
                                            @endforelse
                                        </tbody>
                                    </table>
                                </div>
                            </div>
                        @endif
                    @endif

            @elseif($mod === 'lab-summary')
                @php $ld = $ws['lab_data'] ?? ['summary' => [], 'analysis' => ['suggestions' => []]]; $lan = $ld['analysis'] ?? []; @endphp
                <div class="bg-white rounded-xl border border-[#e3e6f0] p-4 space-y-4">
                    <div>
                        <h2 class="text-sm font-extrabold text-[#4e73df]">Summary Analisa Lab — Line {{ $prof['display'] }} ({{ $ws['month_name'] }} {{ $ws['year'] }})</h2>
                        <p class="text-xs text-slate-500">Rekapitulasi kepatuhan parameter titrasi lab per bak proses beserta analisa &amp; saran perbaikan.</p>
                    </div>

                    @if(! empty($lan['suggestions']))
                        <div class="p-3 rounded-xl border {{ ($lan['total_oos'] ?? 0) > 0 ? 'bg-amber-50 border-amber-300' : 'bg-emerald-50 border-emerald-200' }} space-y-1">
                            <div class="text-xs font-extrabold text-slate-800">Analisa &amp; Saran</div>
                            <ul class="list-disc list-inside text-[11px] text-slate-700 space-y-0.5">
                                @foreach($lan['suggestions'] as $sug)
                                    <li>{{ $sug }}</li>
                                @endforeach
                            </ul>
                        </div>
                    @endif

                    <div class="overflow-x-auto max-h-[540px] border border-[#e3e6f0] rounded-lg">
                        <table class="w-full text-[11px]">
                            <thead class="sticky top-0 bg-[#f8f9fc]">
                                <tr class="text-slate-600 font-bold border-b border-[#e3e6f0]">
                                    <th class="py-2 px-2 text-left">Proses</th>
                                    <th class="py-2 px-2 text-left">Chemical</th>
                                    <th class="py-2 px-2 text-center">Standar</th>
                                    <th class="py-2 px-2 text-right">Min</th>
                                    <th class="py-2 px-2 text-right">Rata²</th>
                                    <th class="py-2 px-2 text-right">Max</th>
                                    <th class="py-2 px-2 text-center">OK / OOS</th>
                                    <th class="py-2 px-2 text-center">Kepatuhan</th>
                                    <th class="py-2 px-2 text-left">Saran Tindakan</th>
                                    <th class="py-2 px-2 text-center">Grafik &amp; Dosing</th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse($ld['summary'] as $ls)
                                    <tr class="border-b border-[#e3e6f0] hover:bg-slate-50">
                                        <td class="py-1.5 px-2 font-semibold">{{ $ls['proses'] }}</td>
                                        <td class="py-1.5 px-2 font-bold">{{ $ls['chemical'] }}</td>
                                        <td class="py-1.5 px-2 text-center font-mono">{{ $ls['std_min'] ?? '-' }} – {{ $ls['std_max'] ?? '-' }} {{ $ls['satuan'] }}</td>
                                        <td class="py-1.5 px-2 text-right font-mono">{{ $ls['min_val'] ?? '-' }}</td>
                                        <td class="py-1.5 px-2 text-right font-mono font-bold">{{ $ls['avg_val'] ?? '-' }}</td>
                                        <td class="py-1.5 px-2 text-right font-mono">{{ $ls['max_val'] ?? '-' }}</td>
                                        <td class="py-1.5 px-2 text-center font-mono">{{ $ls['ok'] }} / <span class="{{ $ls['oos'] > 0 ? 'text-rose-700 font-bold' : '' }}">{{ $ls['oos'] }}</span></td>
                                        <td class="py-1.5 px-2 text-center font-mono font-bold {{ $ls['pct'] < 90 ? 'text-rose-700' : 'text-emerald-700' }}">{{ $ls['pct'] }}%</td>
                                        <td class="py-1.5 px-2 text-[10.5px] text-slate-600">{{ $ls['advice'] }}</td>
                                        <td class="py-1.5 px-2 text-center">
                                            <button type="button"
                                                    onclick="openLabChemChart({{ (int) ($ls['id_proses'] ?? 0) }}, @js($ls['chemical']))"
                                                    class="px-2 py-1 rounded bg-blue-50 hover:bg-blue-100 text-[#4e73df] border border-blue-200 text-[10px] font-bold whitespace-nowrap">
                                                📈 Grafik
                                            </button>
                                        </td>
                                    </tr>
                                @empty
                                    <tr><td colspan="10" class="py-6 text-center text-slate-400">Belum ada summary analisa lab untuk bulan ini.</td></tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </div>


                {{-- Modal Grafik Konsentrasi Harian & Penambahan Chemical (Rutin, Extra, Maintenance) --}}
                <div id="lab-chem-modal" class="fixed inset-0 bg-slate-900/60 z-50 hidden items-center justify-center p-4">
                    <div class="bg-white rounded-xl max-w-5xl w-full max-h-[90vh] overflow-y-auto p-5 shadow-2xl border border-[#e3e6f0] space-y-4">
                        <div class="flex items-start justify-between border-b border-[#e3e6f0] pb-2">
                            <div>
                                <div class="text-[10px] font-extrabold uppercase text-[#4e73df]">Grafik Konsentrasi &amp; Penambahan Chemical Harian</div>
                                <h3 id="lcm-title" class="text-sm font-extrabold text-slate-800">Memuat...</h3>
                            </div>
                            <button type="button" onclick="closeLabChemModal()" class="text-slate-400 hover:text-slate-700 text-xl leading-none">&times;</button>
                        </div>

                        <div class="h-[250px] relative">
                            <canvas id="lcm-canvas"></canvas>
                        </div>

                        <div class="space-y-1.5">
                            <div class="text-xs font-extrabold text-slate-700">Penambahan Chemical per Hari (Terpisah per Jenis)</div>
                            <div class="overflow-x-auto border border-[#e3e6f0] rounded-lg">
                                <table class="w-full text-[10.5px]" id="lcm-table"></table>
                            </div>
                        </div>
                    </div>
                </div>

            @elseif(in_array($mod, ['chemical-jadwal-kuras', 'chemical-umur-larutan', 'chemical-aktual-mtc', 'chemical-data-kuras'], true))
                @php $cd = $ws['chemical_data'] ?? ['kuras_schedule' => [], 'mtc_detail' => [], 'analysis' => ['suggestions' => []]]; @endphp
                <div class="bg-white rounded-xl border border-[#e3e6f0] p-4 space-y-4">
                    <div>
                        <h2 class="text-sm font-extrabold text-[#4e73df]">
                            {{ match($mod) {
                                'chemical-jadwal-kuras' => 'Jadwal Kuras Larutan',
                                'chemical-aktual-mtc' => 'Aktual Maintenance (MTC) Chemical',
                                'chemical-data-kuras' => 'Data Kuras Chemical',
                                default => 'Umur Larutan Bak Proses',
                            } }} — Line {{ $prof['display'] }}
                        </h2>
                        <p class="text-xs text-slate-500">Data live dari `proses_chemical` &amp; `mtc_chemical` server ERP ({{ $ws['month_name'] }} {{ $ws['year'] }}).</p>
                    </div>

                    @if(! empty($cd['analysis']['suggestions']))
                        <div class="p-3 rounded-xl border bg-amber-50 border-amber-200 space-y-1">
                            <div class="text-xs font-extrabold text-amber-900">Analisa &amp; Saran</div>
                            <ul class="list-disc list-inside text-[11px] text-amber-900 space-y-0.5">
                                @foreach($cd['analysis']['suggestions'] as $sug)
                                    <li>{{ $sug }}</li>
                                @endforeach
                            </ul>
                        </div>
                    @endif

                    @if(in_array($mod, ['chemical-jadwal-kuras', 'chemical-umur-larutan'], true))
                        <div class="overflow-x-auto max-h-[520px] border border-[#e3e6f0] rounded-lg">
                            <table class="w-full text-[11px]">
                                <thead class="sticky top-0 bg-[#f8f9fc]">
                                    <tr class="text-slate-600 font-bold border-b border-[#e3e6f0]">
                                        <th class="py-2 px-2 text-center w-10">No</th>
                                        <th class="py-2 px-2 text-left">Proses / Bak</th>
                                        <th class="py-2 px-2 text-right">Volume Bak (L)</th>
                                        <th class="py-2 px-2 text-center">Standar Kuras</th>
                                        <th class="py-2 px-2 text-center">MTC / Kuras Terakhir</th>
                                        <th class="py-2 px-2 text-center">Umur Larutan</th>
                                        <th class="py-2 px-2 text-center">Status</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @forelse($cd['kuras_schedule'] as $i => $kr)
                                        <tr class="border-b border-[#e3e6f0] hover:bg-slate-50">
                                            <td class="py-1.5 px-2 text-center text-slate-400">{{ $i + 1 }}</td>
                                            <td class="py-1.5 px-2 font-bold">{{ $kr['nama_proses'] }}</td>
                                            <td class="py-1.5 px-2 text-right font-mono">{{ number_format((float) $kr['volume_bak'], 0, ',', '.') }}</td>
                                            <td class="py-1.5 px-2 text-center font-mono">{{ $kr['std_kuras'] ? $kr['std_kuras'].' '.$kr['satuan_kuras'] : '-' }}</td>
                                            <td class="py-1.5 px-2 text-center font-mono">{{ $kr['last_mtc_date'] }}</td>
                                            <td class="py-1.5 px-2 text-center font-mono font-bold">{{ $kr['age_days'] !== null ? $kr['age_days'].' hari' : '-' }}</td>
                                            <td class="py-1.5 px-2 text-center">
                                                <span class="px-2 py-0.5 rounded text-[10px] font-bold {{ $kr['need_kuras'] ? 'bg-rose-100 text-rose-700' : 'bg-emerald-100 text-emerald-700' }}">
                                                    {{ $kr['need_kuras'] ? 'Perlu Kuras' : 'Aman' }}
                                                </span>
                                            </td>
                                        </tr>
                                    @empty
                                        <tr><td colspan="7" class="py-6 text-center text-slate-400">Tidak ada data proses chemical.</td></tr>
                                    @endforelse
                                </tbody>
                            </table>
                        </div>
                    @else
                        <div class="overflow-x-auto max-h-[520px] border border-[#e3e6f0] rounded-lg">
                            <table class="w-full text-[11px]">
                                <thead class="sticky top-0 bg-[#f8f9fc]">
                                    <tr class="text-slate-600 font-bold border-b border-[#e3e6f0]">
                                        <th class="py-2 px-2 text-center w-10">No</th>
                                        <th class="py-2 px-2 text-center">Tanggal</th>
                                        <th class="py-2 px-2 text-left">Proses</th>
                                        <th class="py-2 px-2 text-left">Chemical</th>
                                        <th class="py-2 px-2 text-right">Pemakaian</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @forelse($cd['mtc_detail'] as $i => $mr)
                                        <tr class="border-b border-[#e3e6f0] hover:bg-slate-50">
                                            <td class="py-1.5 px-2 text-center text-slate-400">{{ $i + 1 }}</td>
                                            <td class="py-1.5 px-2 text-center font-mono">{{ $mr['tgl'] }}</td>
                                            <td class="py-1.5 px-2">{{ $mr['proses'] }}</td>
                                            <td class="py-1.5 px-2 font-bold">{{ $mr['chemical'] }}</td>
                                            <td class="py-1.5 px-2 text-right font-mono font-bold">{{ number_format($mr['qty'], 2, ',', '.') }} {{ $mr['satuan'] }}</td>
                                        </tr>
                                    @empty
                                        <tr><td colspan="5" class="py-6 text-center text-slate-400">Tidak ada transaksi MTC / kuras pada bulan ini.</td></tr>
                                    @endforelse
                                </tbody>
                            </table>
                        </div>
                    @endif
                </div>

            @elseif($mod === 'planning')
                @php
                    $plRows = $ws['planning_list'] ?? [];
                    $pd = $ws['planning_detail'] ?? null;
                @endphp
                @if($pd)
                    @php $an = $pd['analysis']; @endphp
                    <div class="bg-white rounded-xl border border-[#e3e6f0] p-4 space-y-4">
                        <div class="flex flex-wrap items-center justify-between gap-2 border-b border-[#e3e6f0] pb-3">
                            <div>
                                <h2 class="text-sm font-extrabold text-[#4e73df]">Detail Planning Produksi &amp; Analisa Potensi — Line {{ $prof['display'] }}</h2>
                                <p class="text-xs text-slate-500">
                                    Shift: <b>{{ $pd['tgl_shift'] }}</b> ({{ $pd['jam_shift'] }}) · Leader: <b>{{ $pd['leader'] }}</b> · Dibuat oleh: <b>{{ $pd['created_by'] }}</b>
                                </p>
                            </div>
                            <a href="{{ route('line.home', ['line' => $prof['slug'], 'month' => $ws['month'], 'year' => $ws['year'], 'module' => 'planning']) }}" class="px-3 py-1.5 rounded bg-slate-100 hover:bg-slate-200 text-slate-700 text-xs font-bold">← Kembali ke Daftar Planning</a>
                        </div>

                        {{-- Analisa Potensi Tercapai / Tidak Tercapai --}}
                        <div class="p-3.5 rounded-xl border {{ $an['achievable'] ? 'bg-emerald-50 border-emerald-300' : 'bg-rose-50 border-rose-300' }} space-y-3">
                            <div class="flex flex-wrap items-center justify-between gap-2">
                                <div class="text-sm font-extrabold {{ $an['achievable'] ? 'text-emerald-800' : 'text-rose-800' }}">
                                    {{ $an['achievable'] ? '✅ POTENSI PLANNING DAPAT TERCAPAI' : '⚠ POTENSI PLANNING BERISIKO TIDAK TERCAPAI' }}
                                </div>
                                <span class="text-[11px] font-mono font-bold text-slate-600">
                                    {{ $an['total_items'] }} Item · {{ number_format($an['total_pcs'], 0, ',', '.') }} PCS · {{ $an['total_hanger'] }} Hanger
                                </span>
                            </div>

                            <div class="grid grid-cols-1 md:grid-cols-3 gap-3 text-xs">
                                <div class="p-3 rounded-lg bg-white border {{ $an['material_short_count'] === 0 ? 'border-emerald-200' : 'border-rose-300' }}">
                                    <div class="text-[10px] font-bold uppercase text-slate-500">1. Ketersediaan Barang</div>
                                    <div class="text-sm font-extrabold mt-0.5 {{ $an['material_short_count'] === 0 ? 'text-emerald-700' : 'text-rose-700' }}">
                                        {{ $an['material_short_count'] === 0 ? 'Stok Barang Mencukupi' : $an['material_short_count'].' Part Kurang Stok' }}
                                    </div>
                                    <div class="text-[10.5px] text-slate-500 mt-0.5">Perbandingan qty planning vs stok incoming siap proses.</div>
                                </div>

                                <div class="p-3 rounded-lg bg-white border {{ $an['jig_short_count'] === 0 ? 'border-emerald-200' : 'border-rose-300' }}">
                                    <div class="text-[10px] font-bold uppercase text-slate-500">2. Ketersediaan JIG</div>
                                    <div class="text-sm font-extrabold mt-0.5 {{ $an['jig_short_count'] === 0 ? 'text-emerald-700' : 'text-rose-700' }}">
                                        {{ $an['jig_short_count'] === 0 ? 'Semua JIG Ready' : $an['jig_short_count'].' Part JIG Kurang / Belum Mapping' }}
                                    </div>
                                    <div class="text-[10.5px] text-slate-500 mt-0.5">Cek mapping tipe JIG &amp; unit ready (non-repair).</div>
                                </div>

                                <div class="p-3 rounded-lg bg-white border {{ $an['overtime_vs_sched'] <= 0 ? 'border-emerald-200' : 'border-amber-300' }}">
                                    <div class="text-[10px] font-bold uppercase text-slate-500">3. Kebutuhan Jam Kerja &amp; Potensi Lembur</div>
                                    <div class="text-sm font-extrabold mt-0.5 {{ $an['overtime_vs_sched'] > 0 ? 'text-rose-700' : ($an['overtime_vs_std'] > 0 ? 'text-amber-700' : 'text-emerald-700') }}">
                                        @if($an['overtime_vs_sched'] > 0)
                                            Tambah Lembur +{{ $an['overtime_vs_sched'] }} jam (Melebihi Jadwal)
                                        @elseif($an['overtime_vs_std'] > 0)
                                            Potensi Lembur +{{ $an['overtime_vs_std'] }} jam (vs Shift Normal {{ $an['std_hours'] }}j)
                                        @else
                                            Sesuai Shift Normal ({{ $an['required_hours'] }}j / {{ $an['std_hours'] }}j)
                                        @endif
                                    </div>
                                    <div class="text-[10.5px] text-slate-500 mt-0.5">
                                        Kebutuhan: <b>{{ $an['required_hours'] }} jam</b> (Take-time {{ $an['take_time_min'] }} mnt, Eff {{ $an['efficiency_pct'] ?? 95 }}%) · Shift normal: <b>{{ $an['std_hours'] }}j</b> · Terjadwal: <b>{{ $an['scheduled_hours'] }}j</b>.
                                    </div>
                                </div>
                            </div>
                        </div>

                        <div class="overflow-x-auto border border-[#e3e6f0] rounded-lg">
                            <table class="w-full text-[11px]">
                                <thead>
                                    <tr class="bg-[#f8f9fc] text-slate-600 font-bold border-b border-[#e3e6f0]">
                                        <th class="py-2 px-2 text-center w-10">No</th>
                                        <th class="py-2 px-2 text-left">Customer</th>
                                        <th class="py-2 px-2 text-left">Nama Part</th>
                                        <th class="py-2 px-2 text-right">Planning (PCS)</th>
                                        <th class="py-2 px-2 text-right">Hanger</th>
                                        <th class="py-2 px-2 text-right">Stok Tersedia</th>
                                        <th class="py-2 px-2 text-center">Status Barang</th>
                                        <th class="py-2 px-2 text-left">Tipe JIG</th>
                                        <th class="py-2 px-2 text-center">JIG Ready / Butuh</th>
                                        <th class="py-2 px-2 text-center">Status JIG</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @forelse($pd['items'] as $i => $it)
                                        <tr class="border-b border-[#e3e6f0] hover:bg-slate-50">
                                            <td class="py-1.5 px-2 text-center text-slate-400">{{ $i + 1 }}</td>
                                            <td class="py-1.5 px-2 font-bold">{{ $it['customer'] }}</td>
                                            <td class="py-1.5 px-2 font-semibold">{{ $it['partname'] }}</td>
                                            <td class="py-1.5 px-2 text-right font-mono font-bold">{{ number_format($it['planning_pcs'], 0, ',', '.') }}</td>
                                            <td class="py-1.5 px-2 text-right font-mono">{{ $it['hanger_needed'] }}</td>
                                            <td class="py-1.5 px-2 text-right font-mono">{{ number_format($it['avail_stock'], 0, ',', '.') }}</td>
                                            <td class="py-1.5 px-2 text-center">
                                                @if($it['material_ok'])
                                                    <span class="px-1.5 py-0.5 rounded bg-emerald-100 text-emerald-700 text-[9.5px] font-bold">Cukup</span>
                                                @else
                                                    <span class="px-1.5 py-0.5 rounded bg-rose-100 text-rose-700 text-[9.5px] font-bold">Kurang {{ number_format($it['material_gap'], 0, ',', '.') }}</span>
                                                @endif
                                            </td>
                                            <td class="py-1.5 px-2 font-mono text-[10.5px]">{{ $it['tipe_jig'] }}</td>
                                            <td class="py-1.5 px-2 text-center font-mono">{{ $it['jig_ready'] }} / {{ $it['jig_needed'] }}</td>
                                            <td class="py-1.5 px-2 text-center">
                                                <span class="px-1.5 py-0.5 rounded text-[9.5px] font-bold {{ $it['jig_ok'] ? 'bg-emerald-100 text-emerald-700' : 'bg-rose-100 text-rose-700' }}">
                                                    {{ $it['jig_ok'] ? 'Ready' : 'Kurang' }}
                                                </span>
                                            </td>
                                        </tr>
                                    @empty
                                        <tr><td colspan="10" class="py-6 text-center text-slate-400">Belum ada item part pada planning shift ini.</td></tr>
                                    @endforelse
                                </tbody>
                            </table>
                        </div>
                    </div>
                @else
                    <div class="bg-white rounded-xl border border-[#e3e6f0] p-4 space-y-4">
                        <div class="flex flex-wrap items-center justify-between gap-2">
                            <div>
                                <h2 class="text-sm font-extrabold text-[#4e73df]">Planning Produksi — Line {{ $prof['display'] }}</h2>
                                <p class="text-xs text-slate-500">Daftar planning per shift dari `planning_all` server ERP. Klik ikon 👁 untuk melihat detail &amp; analisa potensi pencapaian shift.</p>
                            </div>
                            <input type="search" id="pl-search" placeholder="Cari leader, tanggal, pembuat..." class="w-full sm:w-64 px-3 py-1.5 border border-[#d1d3e2] rounded-md text-xs">
                        </div>
                        <div class="overflow-x-auto max-h-[520px] border border-[#e3e6f0] rounded-lg">
                            <table class="w-full text-[11px]" id="pl-table">
                                <thead class="sticky top-0 bg-[#f8f9fc]">
                                    <tr class="text-slate-600 font-bold border-b border-[#e3e6f0]">
                                        <th class="py-2 px-2 text-center w-10">No</th>
                                        <th class="py-2 px-2 text-left">Leader</th>
                                        <th class="py-2 px-2 text-center">Tanggal Shift</th>
                                        <th class="py-2 px-2 text-center">Jam Shift</th>
                                        <th class="py-2 px-2 text-left">Created By</th>
                                        <th class="py-2 px-2 text-center">Aksi</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @forelse($plRows as $i => $pr)
                                        <tr class="border-b border-[#e3e6f0] hover:bg-slate-50 pl-row">
                                            <td class="py-1.5 px-2 text-center text-slate-400">{{ $i + 1 }}</td>
                                            <td class="py-1.5 px-2 font-bold text-slate-800">{{ $pr['leader'] }}</td>
                                            <td class="py-1.5 px-2 text-center font-mono">{{ $pr['tgl_shift'] }}</td>
                                            <td class="py-1.5 px-2 text-center font-mono">{{ $pr['jam_shift'] }}</td>
                                            <td class="py-1.5 px-2">{{ $pr['created_by'] }}</td>
                                            <td class="py-1.5 px-2 text-center">
                                                <a href="{{ route('line.home', ['line' => $prof['slug'], 'month' => $ws['month'], 'year' => $ws['year'], 'module' => 'planning', 'plan_id' => $pr['id']]) }}"
                                                   class="inline-flex items-center px-2.5 py-1 rounded bg-[#4e73df] hover:bg-[#3658c7] text-white text-[10.5px] font-bold"
                                                   title="Lihat Detail & Analisa Potensi Planning">
                                                    👁 Detail
                                                </a>
                                            </td>
                                        </tr>
                                    @empty
                                        <tr><td colspan="6" class="py-6 text-center text-slate-400">Tidak ada planning produksi untuk line ini.</td></tr>
                                    @endforelse
                                </tbody>
                            </table>
                        </div>
                    </div>
                    <script>
                        document.getElementById('pl-search')?.addEventListener('input', function () {
                            const q = this.value.trim().toLowerCase();
                            document.querySelectorAll('#pl-table .pl-row').forEach(tr => {
                                tr.style.display = !q || tr.textContent.toLowerCase().includes(q) ? '' : 'none';
                            });
                        });
                    </script>
                @endif

            @elseif($mod === 'incoming')
                @php $inRows = $ws['incoming_list'] ?? []; @endphp
                <div class="bg-white rounded-xl border border-[#e3e6f0] p-4 space-y-4">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <div>
                            <h2 class="text-sm font-extrabold text-[#4e73df]">Incoming Material Customer — Line {{ $prof['display'] }} ({{ $ws['month_name'] }} {{ $ws['year'] }})</h2>
                            <p class="text-xs text-slate-500">Data penerimaan surat jalan customer dari `incoming` server ERP ({{ count($inRows) }} transaksi).</p>
                        </div>
                    </div>
                    <div class="overflow-x-auto max-h-[520px] border border-[#e3e6f0] rounded-lg">
                        <table class="w-full text-[11px]">
                            <thead class="sticky top-0 bg-[#f8f9fc]">
                                <tr class="text-slate-600 font-bold border-b border-[#e3e6f0]">
                                    <th class="py-2 px-2 text-center w-10">No</th>
                                    <th class="py-2 px-2 text-center">Tanggal</th>
                                    <th class="py-2 px-2 text-left">No. Surat Jalan</th>
                                    <th class="py-2 px-2 text-left">Customer</th>
                                    <th class="py-2 px-2 text-left">Nama Part</th>
                                    <th class="py-2 px-2 text-right">Qty SJ</th>
                                    <th class="py-2 px-2 text-right">Qty Aktual</th>
                                    <th class="py-2 px-2 text-right">DM Aktual</th>
                                    <th class="py-2 px-2 text-left">Jenis</th>
                                    <th class="py-2 px-2 text-left">PIC</th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse($inRows as $i => $ir)
                                    <tr class="border-b border-[#e3e6f0] hover:bg-slate-50">
                                        <td class="py-1.5 px-2 text-center text-slate-400">{{ $i + 1 }}</td>
                                        <td class="py-1.5 px-2 text-center font-mono">{{ $ir['tgl_input'] }}</td>
                                        <td class="py-1.5 px-2 font-mono font-bold text-[#4e73df]">{{ $ir['no_sj'] }}</td>
                                        <td class="py-1.5 px-2 font-bold">{{ $ir['customer'] }}</td>
                                        <td class="py-1.5 px-2 font-semibold">{{ $ir['partname'] }}</td>
                                        <td class="py-1.5 px-2 text-right font-mono">{{ number_format($ir['qty_sj'], 0, ',', '.') }}</td>
                                        <td class="py-1.5 px-2 text-right font-mono font-bold">{{ number_format($ir['qty_aktual'], 0, ',', '.') }}</td>
                                        <td class="py-1.5 px-2 text-right font-mono">{{ number_format($ir['dm_aktual'], 2, ',', '.') }}</td>
                                        <td class="py-1.5 px-2">{{ $ir['jenis'] }}</td>
                                        <td class="py-1.5 px-2">{{ $ir['pic'] }}</td>
                                    </tr>
                                @empty
                                    <tr><td colspan="10" class="py-6 text-center text-slate-400">Tidak ada incoming untuk bulan ini.</td></tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </div>


                {{-- Modal Grafik Konsentrasi Harian & Penambahan Chemical (Rutin, Extra, Maintenance) --}}
                <div id="lab-chem-modal" class="fixed inset-0 bg-slate-900/60 z-50 hidden items-center justify-center p-4">
                    <div class="bg-white rounded-xl max-w-5xl w-full max-h-[90vh] overflow-y-auto p-5 shadow-2xl border border-[#e3e6f0] space-y-4">
                        <div class="flex items-start justify-between border-b border-[#e3e6f0] pb-2">
                            <div>
                                <div class="text-[10px] font-extrabold uppercase text-[#4e73df]">Grafik Konsentrasi &amp; Penambahan Chemical Harian</div>
                                <h3 id="lcm-title" class="text-sm font-extrabold text-slate-800">Memuat...</h3>
                            </div>
                            <button type="button" onclick="closeLabChemModal()" class="text-slate-400 hover:text-slate-700 text-xl leading-none">&times;</button>
                        </div>

                        <div class="h-[250px] relative">
                            <canvas id="lcm-canvas"></canvas>
                        </div>

                        <div class="space-y-1.5">
                            <div class="text-xs font-extrabold text-slate-700">Penambahan Chemical per Hari (Terpisah per Jenis)</div>
                            <div class="overflow-x-auto border border-[#e3e6f0] rounded-lg">
                                <table class="w-full text-[10.5px]" id="lcm-table"></table>
                            </div>
                        </div>
                    </div>
                </div>

            @elseif($mod === 'eng-ai')
                @include('partials.eng-ai-panel', [
                    'eaKey' => 'line-'.$prof['code'],
                    'eaTitle' => 'Engineering AI — Line '.$prof['display'],
                    'eaLine' => $prof['code'],
                    'eaPeriod' => sprintf('%04d-%02d', $ws['year'], $ws['month']),
                    'eaScope' => $prof['display'].' · '.($monthsList[$ws['month']] ?? $ws['month']).' '.$ws['year'],
                    'eaQuick' => [
                        'Ringkas masalah QCPC terbesar di line '.$prof['display'].' bulan ini',
                        'Parameter proses apa yang paling sering out of spec di '.$prof['display'].'?',
                        'Kenapa NG loading line '.$prof['display'].' meningkat?',
                        'Rekomendasi perbaikan defect white rust untuk '.$prof['display'],
                    ],
                ])

            @else
                {{-- laporan, forecast-planning, history-forecast --}}
                <div class="bg-white rounded-xl border border-[#e3e6f0] p-4 space-y-4">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <h2 class="text-sm font-extrabold text-[#4e73df]">{{ $activeModMeta['label'] }} — Line {{ $prof['display'] }} ({{ $ws['year'] }})</h2>
                        <a href="{{ route('opac.index') }}" class="px-3 py-1.5 btn-epindo-blue rounded-lg text-xs font-bold">Export Laporan OPAC →</a>
                    </div>
                    @if($mod === 'forecast-planning' && ! empty($ws['forecast_list']))
                        <div class="space-y-2">
                            <div class="text-xs font-extrabold text-slate-700">Forecast per Bulan — Line {{ $prof['display'] }} (Live ERP)</div>
                            <div class="overflow-x-auto max-h-[460px] border border-[#e3e6f0] rounded-lg">
                                <table class="w-full text-[11px]">
                                    <thead class="sticky top-0 bg-[#f8f9fc]">
                                        <tr class="text-slate-600 font-bold border-b border-[#e3e6f0]">
                                            <th class="py-2 px-2 text-center w-10">No</th>
                                            <th class="py-2 px-2 text-left">Forecast Bulan</th>
                                            <th class="py-2 px-2 text-right">Total PCS</th>
                                            <th class="py-2 px-2 text-right">Total DM</th>
                                            <th class="py-2 px-2 text-right">Total Hanger</th>
                                            <th class="py-2 px-2 text-right">Kapasitas Line</th>
                                            <th class="py-2 px-2 text-center">% Kapasitas</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        @foreach($ws['forecast_list'] as $i => $fc)
                                            <tr class="border-b border-[#e3e6f0] hover:bg-slate-50 font-mono">
                                                <td class="py-1.5 px-2 text-center text-slate-400">{{ $i + 1 }}</td>
                                                <td class="py-1.5 px-2 font-sans font-bold text-slate-800">{{ $fc['label'] }}</td>
                                                <td class="py-1.5 px-2 text-right">{{ number_format($fc['total_pcs'], 0, ',', '.') }}</td>
                                                <td class="py-1.5 px-2 text-right">{{ number_format($fc['total_dm'], 2, ',', '.') }}</td>
                                                <td class="py-1.5 px-2 text-right">{{ number_format($fc['total_hanger'], 0, ',', '.') }}</td>
                                                <td class="py-1.5 px-2 text-right">{{ number_format($fc['kapasitas_hanger'], 2, ',', '.') }}</td>
                                                <td class="py-1.5 px-2 text-center font-bold {{ $fc['pct_kapasitas'] > 100 ? 'text-rose-700' : 'text-emerald-700' }}">{{ number_format($fc['pct_kapasitas'], 2) }}%</td>
                                            </tr>
                                        @endforeach
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    @endif
                    <div class="h-[240px] relative"><canvas id="line-12m-chart"></canvas></div>
                    <div class="overflow-x-auto">
                        <table class="w-full text-left border-collapse text-xs border border-[#e3e6f0]">
                            <thead><tr class="bg-[#f8f9fc] text-slate-600 font-bold border-b border-[#e3e6f0]"><th class="py-2 px-2">Bulan</th><th class="py-2 px-2 text-right">Forecast (DM)</th><th class="py-2 px-2 text-center">Incoming %</th><th class="py-2 px-2 text-center">Jam Kerja</th><th class="py-2 px-2 text-center">Abnormality</th><th class="py-2 px-2 text-center">Prod Akt/Tgt</th><th class="py-2 px-2 text-center">NG Akt/Tgt</th><th class="py-2 px-2 text-center">QCPC %</th></tr></thead>
                            <tbody class="divide-y divide-[#e3e6f0] font-mono">
                                @foreach($ws['history_12_table'] ?? $ws['history_12'] as $h)
                                    <tr class="{{ $h['month'] === $ws['month'] ? 'bg-blue-50/80 font-bold' : '' }}">
                                        <td class="py-1.5 px-2 font-sans font-bold text-[#4e73df]">{{ $h['label'] }}</td>
                                        <td class="py-1.5 px-2 text-right">{{ number_format($h['forecast_dm'], 0, ',', '.') }}</td>
                                        <td class="py-1.5 px-2 text-center {{ $h['incoming_pct'] < 90 ? 'text-rose-700 font-bold' : 'text-emerald-700' }}">{{ number_format($h['incoming_pct'], 1) }}%</td>
                                        <td class="py-1.5 px-2 text-center">{{ number_format($h['jam_kerja'], 1) }}j</td>
                                        <td class="py-1.5 px-2 text-center">{{ number_format($h['abnormality_hours'], 1) }}j</td>
                                        <td class="py-1.5 px-2 text-center">{{ $h['prod_actual'] ?? '-' }} / {{ $h['prod_target'] ?? '-' }}</td>
                                        <td class="py-1.5 px-2 text-center">{{ $h['ng_actual'] ?? '-' }}% / {{ $h['ng_target'] ?? '-' }}%</td>
                                        <td class="py-1.5 px-2 text-center">{{ number_format($h['qcpc_overall_pct'], 1) }}%</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </div>
            @endif
        </div>
    </div>
</div>
    <div class="mt-4">
        @include('partials.digital-signature-panel', [
            'docType' => 'checksheet',
            'docId' => $prof['code'].'-'.$ws['year'].'-'.$ws['month'].'-'.$mod,
            'docLabel' => "Line {$prof['display']} ({$mod}) — {$ws['month']}/{$ws['year']}",
        ])
    </div>
@endsection

@push('scripts')
<script>
(function () {
    const boot = {{ \Illuminate\Support\Js::from($chartBoot) }};

    window.getEpindoActiveContext = function () {
        return {
            year: boot.year,
            month: boot.month,
            line: boot.line,
            date_from: '',
            date_to: '',
        };
    };

    window.askEpiAboutThisLine = function () {
        if (typeof window.toggleEpiChat === 'function') window.toggleEpiChat(true);
        if (typeof window.askEpiQuick === 'function') {
            window.askEpiQuick(`Berikan analisa lengkap OEE, kedatangan material customer, dan kepatuhan QCPC untuk Line ${boot.display} bulan ${boot.month}`);
        }
    };

    document.addEventListener('DOMContentLoaded', () => {
        if (!window.Chart) return;

        const c12 = document.getElementById('line-12m-chart');
        if (c12) {
            const h = boot.history || [];
            new window.Chart(c12.getContext('2d'), {
                type: 'line',
                data: {
                    labels: h.map(x => x.label),
                    datasets: [
                        { label: 'Incoming Customer (%)', data: h.map(x => Math.min(130, x.incoming_pct)), borderColor: '#36b9cc', backgroundColor: 'rgba(54,185,204,0.1)', borderWidth: 2.5, tension: 0.3, fill: true },
                        { label: 'Kepatuhan QCPC (%)', data: h.map(x => x.qcpc_overall_pct), borderColor: '#f6c23e', borderWidth: 2.5, tension: 0.3, fill: false },
                        { label: 'Produktivitas Aktual (DM2/MH)', data: h.map(x => x.prod_actual), borderColor: '#4e73df', borderWidth: 2, tension: 0.3, yAxisID: 'y1', fill: false },
                    ],
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    interaction: { mode: 'index', intersect: false },
                    plugins: { legend: { position: 'bottom', labels: { boxWidth: 12, font: { size: 10.5 } } } },
                    scales: {
                        y: { beginAtZero: false, suggestedMin: 40, max: 130, ticks: { callback: v => v + '%' } },
                        y1: { position: 'right', grid: { drawOnChartArea: false }, title: { display: true, text: 'DM2/MH', font: { size: 10 } } },
                        x: { grid: { display: false } },
                    },
                },
            });
        }

        const cMh = document.getElementById('line-material-hanger-chart');
        if (cMh && boot.material_hanger) {
            const mh = boot.material_hanger;
            new window.Chart(cMh.getContext('2d'), {
                type: 'line',
                data: {
                    labels: mh.labels || [],
                    datasets: [
                        { label: 'Target Kapasitas', data: mh.target_kapasitas || [], borderColor: '#263238', backgroundColor: '#263238', borderWidth: 2, pointRadius: 2.8, pointHoverRadius: 5, tension: 0, fill: false },
                        { label: 'Target Forecast', data: mh.target_forecast || [], borderColor: '#d81b4b', backgroundColor: '#d81b4b', borderWidth: 2, pointRadius: 2.8, pointHoverRadius: 5, tension: 0, fill: false },
                        { label: 'Incoming', data: mh.incoming || [], borderColor: '#0f8a4b', backgroundColor: '#0f8a4b', borderWidth: 2, pointRadius: 2.8, pointHoverRadius: 5, tension: 0, fill: false },
                        { label: 'Inspeksi Incoming', data: mh.inspeksi_incoming || [], borderColor: '#5677c4', backgroundColor: '#5677c4', borderWidth: 2, pointRadius: 2.8, pointHoverRadius: 5, tension: 0, fill: false },
                        { label: 'Loading', data: mh.loading || [], borderColor: '#6bd3b4', backgroundColor: '#6bd3b4', borderWidth: 2, pointRadius: 2.8, pointHoverRadius: 5, tension: 0, fill: false },
                        { label: 'Inspeksi', data: mh.inspeksi || [], borderColor: '#f7a86b', backgroundColor: '#f7a86b', borderWidth: 2, pointRadius: 2.8, pointHoverRadius: 5, tension: 0, fill: false },
                        { label: 'Delivery', data: mh.delivery || [], borderColor: '#9b5978', backgroundColor: '#9b5978', borderWidth: 2, pointRadius: 2.8, pointHoverRadius: 5, tension: 0, fill: false },
                    ],
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    interaction: { mode: 'index', intersect: false },
                    plugins: {
                        legend: {
                            position: 'bottom',
                            labels: {
                                boxWidth: 28,
                                boxHeight: 10,
                                padding: 14,
                                font: { size: 11 },
                            },
                        },
                        tooltip: {
                            callbacks: {
                                title: items => items.length ? `Tanggal ${items[0].label}` : '',
                                label: ctx => `${ctx.dataset.label}: ${ctx.parsed.y} Hanger`,
                            },
                        },
                    },
                    scales: {
                        y: {
                            beginAtZero: true,
                            grid: { color: '#e5e7eb' },
                            ticks: { precision: 0, font: { size: 10.5 } },
                        },
                        x: {
                            grid: { color: '#f1f5f9' },
                            ticks: { font: { size: 10.5 } },
                        },
                    },
                },
            });
        }

        const cSc = document.getElementById('line-scorecard-chart');
        if (cSc) {
            const sc = boot.scorecard || [];
            new window.Chart(cSc.getContext('2d'), {
                type: 'bar',
                data: {
                    labels: sc.map(x => x.label),
                    datasets: [{
                        label: `Persentase Kinerja ${boot.display} (%)`,
                        data: sc.map(x => x.val),
                        backgroundColor: sc.map(x => x.color),
                        borderRadius: 6,
                    }],
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    plugins: { legend: { display: false } },
                    scales: {
                        y: { beginAtZero: true, max: 100, ticks: { callback: v => v + '%' } },
                        x: { grid: { display: false } },
                    },
                },
            });
        }
    });
})();
</script>
@endpush
