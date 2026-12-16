@php
    $ov = $oee['overall'];
    $daily = $oee['daily_analytics'];
    $dailySummary = $daily['summary'];
    $perfFactorSummary = $daily['performance_factor_summary'] ?? [];
    $weakestPlantFactor = $daily['weakest_performance_factor'] ?? null;
    $qcpcSummary = $daily['qcpc_quality_summary'] ?? [];
    $weakestQcpcParam = $daily['weakest_qcpc_parameter'] ?? null;
    $overallQcpcPct = $daily['overall_qcpc_compliance_pct'] ?? 95.0;
    $activeLine = $oee['line_filter'] ?? 'ALL';
    $monthsList = [
        1 => 'Januari', 2 => 'Februari', 3 => 'Maret', 4 => 'April',
        5 => 'Mei', 6 => 'Juni', 7 => 'Juli', 8 => 'Agustus',
        9 => 'September', 10 => 'Oktober', 11 => 'November', 12 => 'Desember',
    ];
    $standardLines = \App\Services\OeeCalculatorService::STANDARD_LINES;
    $tableApiList = [
        ['key' => 'customer-incoming', 'label' => 'Material Customer', 'pillar' => 'Performance', 'dot' => '#36b9cc', 'url' => route('api.v1.epindo.customer-incoming')],
        ['key' => 'forecast-hours', 'label' => 'Forecast & Jam Kerja', 'pillar' => 'Performance', 'dot' => '#4e73df', 'url' => route('api.v1.epindo.forecast-hours')],
        ['key' => 'production-capacity', 'label' => 'Kemampuan Produksi', 'pillar' => 'Performance', 'dot' => '#36b9cc', 'url' => route('api.v1.epindo.production-capacity')],
        ['key' => 'jig-availability', 'label' => 'Jig vs Part', 'pillar' => 'Performance', 'dot' => '#f97316', 'url' => route('api.v1.epindo.jig-availability')],
        ['key' => 'manpower', 'label' => 'Manpower', 'pillar' => 'Performance', 'dot' => '#14b8a6', 'url' => route('api.v1.epindo.manpower')],
        ['key' => 'maintenance-downtime', 'label' => 'Maintenance & SPP', 'pillar' => 'Availability', 'dot' => '#1cc88a', 'url' => route('api.v1.epindo.maintenance-downtime')],
        ['key' => 'quality-ng', 'label' => 'NG Internal', 'pillar' => 'Quality', 'dot' => '#f6c23e', 'url' => route('api.v1.epindo.quality-ng')],
        ['key' => 'qcpc-chemical', 'label' => 'QCPC Chemical (Lab)', 'pillar' => 'Quality', 'dot' => '#e74a3b', 'url' => route('api.v1.epindo.qcpc-chemical')],
        ['key' => 'qcpc-parameters', 'label' => 'QCPC Temp/pH/Amp', 'pillar' => 'Quality', 'dot' => '#d97706', 'url' => route('api.v1.epindo.qcpc-parameters')],
    ];
    $initialPayload = [
        'endpoint' => route('api.v1.epindo.oee-analytics'),
        'catalogUrl' => route('api.v1.epindo.catalog'),
        'tableApis' => $tableApiList,
        'registerUrl' => route('surat-perintaan-perbaikan.index'),
        'opacUrl' => route('opac.index'),
        'createSppUrl' => route('surat-perintaan-perbaikan.create'),
        'oee' => $oee,
    ];
@endphp

<div class="epindo-card overflow-hidden" id="oee-analytics-root">
    {{-- Card Header --}}
    <div class="epindo-card-header flex flex-wrap items-center justify-between gap-3">
        <div class="flex items-center gap-2.5 flex-wrap">
            <h2 class="text-sm font-bold text-[#4e73df] flex items-center gap-1.5">
                <i data-lucide="gauge" class="w-4 h-4"></i>
                Overall Equipment Effectiveness (OEE) — Plant EPINDO {{ $oee['year'] }}
            </h2>
            <span id="oee-header-grade" class="px-2 py-0.5 rounded border text-[10px] font-bold {{ $ov['grade']['badge'] }}">
                {{ $ov['grade']['label'] }} (Target World Class ≥ 85%)
            </span>
            <span id="oee-scope-pill" class="px-2 py-0.5 rounded bg-blue-50 text-[#4e73df] border border-blue-200 text-[10px] font-bold">
                Scope: {{ $activeLine === 'ALL' ? 'Semua 6 Line' : 'Line '.$activeLine }} • {{ $daily['date_label'] }}
            </span>
        </div>

        <div class="flex items-center gap-2 flex-wrap">
            <form method="GET" action="{{ route('surat-perintaan-perbaikan.index') }}" class="flex items-center gap-1.5">
                @foreach(['date_from', 'date_to', 'q', 'line', 'status', 'sla'] as $keepKey)
                    @if(!empty($filters[$keepKey]) && $filters[$keepKey] !== 'ALL')
                        <input type="hidden" name="{{ $keepKey }}" value="{{ $filters[$keepKey] }}">
                    @endif
                @endforeach
                <label class="text-[11px] font-semibold text-slate-500">Bulan OPAC:</label>
                <select id="oee-month-select" name="oee_month" onchange="this.form.submit()" class="px-2.5 py-1 bg-white border border-[#d1d3e2] rounded-md text-xs font-bold text-[#4e73df]">
                    @foreach($monthsList as $mNum => $mLabel)
                        <option value="{{ $mNum }}" @selected($oee['month'] === $mNum)>{{ $mLabel }} {{ $oee['year'] }}</option>
                    @endforeach
                </select>
            </form>
            <a href="{{ route('opac.index') }}" class="px-3 py-1.5 btn-epindo-blue rounded-md text-[11px] font-bold flex items-center gap-1">
                <i data-lucide="target" class="w-3.5 h-3.5"></i> Laporan OPAC Update →
            </a>
        </div>
    </div>

    <div class="p-5 space-y-6">
        {{-- ================================================================ --}}
        {{-- 0. GLOBAL FILTER LINE & TANGGAL (DI ATAS OEE KESELURUHAN)        --}}
        {{-- ================================================================ --}}
        <div id="oee-global-filter-bar" class="rounded-lg border border-[#d1d3e2] bg-[#f8f9fc] px-4 py-3 space-y-3 shadow-2xs">
            <div class="flex flex-wrap items-center justify-between gap-3">
                {{-- Line Filter Pills --}}
                <div class="flex items-center gap-1.5 flex-wrap">
                    <span class="text-[11px] font-bold text-slate-600 mr-1 flex items-center gap-1">
                        <i data-lucide="sliders-horizontal" class="w-3.5 h-3.5 text-[#4e73df]"></i>
                        Filter Line:
                    </span>
                    <button type="button" data-line="ALL"
                        class="oee-line-pill px-2.5 py-1 rounded-md text-[11px] font-bold border transition {{ $activeLine === 'ALL' ? 'bg-[#4e73df] text-white border-[#4e73df]' : 'bg-white text-slate-600 border-[#d1d3e2] hover:border-[#4e73df] hover:text-[#4e73df]' }}">
                        Semua Line
                    </button>
                    @foreach($standardLines as $stdLn)
                        <button type="button" data-line="{{ $stdLn }}"
                            class="oee-line-pill px-2.5 py-1 rounded-md text-[11px] font-bold border transition {{ $activeLine === $stdLn ? 'bg-[#4e73df] text-white border-[#4e73df]' : 'bg-white text-slate-600 border-[#d1d3e2] hover:border-[#4e73df] hover:text-[#4e73df]' }}">
                            {{ $stdLn }}
                        </button>
                    @endforeach
                </div>

                {{-- Quick Date Presets --}}
                <div class="flex items-center gap-1.5 flex-wrap">
                    <span class="text-[11px] font-bold text-slate-500">Preset:</span>
                    <button type="button" data-preset="7" class="oee-preset-btn px-2 py-1 rounded bg-white hover:bg-blue-50 text-slate-600 hover:text-[#4e73df] text-[10.5px] font-bold border border-[#d1d3e2] transition">7 Hari</button>
                    <button type="button" data-preset="14" class="oee-preset-btn px-2 py-1 rounded bg-white hover:bg-blue-50 text-slate-600 hover:text-[#4e73df] text-[10.5px] font-bold border border-[#d1d3e2] transition">14 Hari</button>
                    <button type="button" data-preset="30" class="oee-preset-btn px-2 py-1 rounded bg-white hover:bg-blue-50 text-slate-600 hover:text-[#4e73df] text-[10.5px] font-bold border border-[#d1d3e2] transition">30 Hari</button>
                    <button type="button" data-preset="month" class="oee-preset-btn px-2 py-1 rounded bg-white hover:bg-blue-50 text-slate-600 hover:text-[#4e73df] text-[10.5px] font-bold border border-[#d1d3e2] transition">Bulan Ini</button>
                </div>
            </div>

            {{-- Date Range Inputs + Apply + Sync Register --}}
            <div class="flex flex-wrap items-end gap-3">
                <div>
                    <label class="block text-[10.5px] font-bold text-slate-500 mb-1">Dari Tanggal</label>
                    <input type="date" id="oee-date-from" value="{{ $daily['date_from'] }}" class="px-2.5 py-1.5 bg-white border border-[#d1d3e2] rounded-md text-xs text-slate-700 font-mono focus:outline-none focus:border-[#4e73df]">
                </div>
                <div>
                    <label class="block text-[10.5px] font-bold text-slate-500 mb-1">Sampai Tanggal</label>
                    <input type="date" id="oee-date-to" value="{{ $daily['date_to'] }}" class="px-2.5 py-1.5 bg-white border border-[#d1d3e2] rounded-md text-xs text-slate-700 font-mono focus:outline-none focus:border-[#4e73df]">
                </div>
                <button type="button" id="oee-apply-daily-btn" class="px-3.5 py-1.5 btn-epindo-green rounded-md text-xs font-bold flex items-center gap-1.5 transition">
                    <i data-lucide="refresh-cw" class="w-3.5 h-3.5"></i> Terapkan Grafik &amp; Analisa
                </button>
                <button type="button" id="oee-sync-register-btn" class="px-3 py-1.5 bg-white hover:bg-slate-50 text-[#4e73df] border border-[#4e73df] rounded-md text-xs font-bold flex items-center gap-1.5 transition" title="Sinkronkan filter Line & Tanggal ini ke tabel Register SPP di bawah">
                    <i data-lucide="filter" class="w-3.5 h-3.5"></i> Filter Tabel SPP Juga
                </button>
                <div id="oee-daily-range-info" class="ml-auto text-[11px] text-slate-500 font-medium">
                    Periode: <b class="text-slate-700">{{ $daily['date_label'] }}</b> ({{ $daily['days_count'] }} hari)
                </div>
            </div>
        </div>

        {{-- ================================================================ --}}
        {{-- 1. TOP 4 OEE PILLAR CARDS                                        --}}
        {{-- ================================================================ --}}
        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
            <div class="p-4 rounded-lg bg-[#f8f9fc] border border-[#e3e6f0] border-l-4 border-l-[#4e73df]">
                <div class="flex items-center justify-between">
                    <span class="text-[11px] font-bold uppercase text-[#4e73df]">OEE Keseluruhan</span>
                    <span class="text-[10px] font-mono text-slate-400">A × P × Q</span>
                </div>
                <div id="oee-val-overall" class="text-2xl font-extrabold font-mono text-slate-800 mt-1">{{ number_format($ov['oee'], 1) }}%</div>
                <div class="w-full bg-slate-200 h-2 rounded-full overflow-hidden mt-2">
                    <div id="oee-bar-overall" class="h-full rounded-full transition-all duration-300" style="width: {{ min(100, $ov['oee']) }}%; background-color: {{ $ov['grade']['color'] }}"></div>
                </div>
                <div id="oee-sub-overall" class="text-[10px] text-slate-500 mt-1">
                    Rata-rata Harian: <b>{{ number_format($dailySummary['avg_oee'], 1) }}%</b> ({{ $daily['days_count'] }} hari)
                </div>
            </div>

            <div class="p-4 rounded-lg bg-[#f8f9fc] border border-[#e3e6f0] border-l-4 border-l-[#1cc88a]">
                <div class="flex items-center justify-between">
                    <span class="text-[11px] font-bold uppercase text-[#1cc88a]">Availability</span>
                    <span class="text-[10px] font-mono text-slate-400">Downtime SPP</span>
                </div>
                <div id="oee-val-avail" class="text-2xl font-extrabold font-mono text-slate-800 mt-1">{{ number_format($ov['availability'], 1) }}%</div>
                <div class="w-full bg-slate-200 h-2 rounded-full overflow-hidden mt-2">
                    <div id="oee-bar-avail" class="bg-[#1cc88a] h-full rounded-full transition-all duration-300" style="width: {{ min(100, $ov['availability']) }}%"></div>
                </div>
                <div id="oee-sub-avail" class="text-[10px] text-slate-500 mt-1">
                    Downtime Filter: <b>{{ $dailySummary['total_downtime_hours'] }} Jam</b> • {{ $dailySummary['total_spp'] }} SPP
                </div>
            </div>

            <div class="p-4 rounded-lg bg-[#f8f9fc] border border-[#e3e6f0] border-l-4 border-l-[#36b9cc]">
                <div class="flex items-center justify-between">
                    <span class="text-[11px] font-bold uppercase text-[#36b9cc]">Performance</span>
                    <span class="text-[10px] font-mono text-slate-400">6-Faktor &amp; Cust.</span>
                </div>
                <div id="oee-val-perf" class="text-2xl font-extrabold font-mono text-slate-800 mt-1">{{ number_format($ov['performance'], 1) }}%</div>
                <div class="w-full bg-slate-200 h-2 rounded-full overflow-hidden mt-2">
                    <div id="oee-bar-perf" class="bg-[#36b9cc] h-full rounded-full transition-all duration-300" style="width: {{ min(100, $ov['performance']) }}%"></div>
                </div>
                <div id="oee-sub-perf" class="text-[10px] text-slate-500 mt-1">
                    @if($weakestPlantFactor)
                        Faktor Terlemah: <b class="text-slate-700">{{ $weakestPlantFactor['short'] }} ({{ number_format($weakestPlantFactor['avg_score'], 1) }}%)</b>
                    @else
                        Rasio Actual vs Target Productivity ({{ $oee['month_name'] }})
                    @endif
                </div>
            </div>

            <div class="p-4 rounded-lg bg-[#f8f9fc] border border-[#e3e6f0] border-l-4 border-l-[#f6c23e]">
                <div class="flex items-center justify-between">
                    <span class="text-[11px] font-bold uppercase text-amber-600">Quality</span>
                    <span class="text-[10px] font-mono text-slate-400">NG% &amp; QCPC</span>
                </div>
                <div id="oee-val-qual" class="text-2xl font-extrabold font-mono text-slate-800 mt-1">{{ number_format($ov['quality'], 2) }}%</div>
                <div class="w-full bg-slate-200 h-2 rounded-full overflow-hidden mt-2">
                    <div id="oee-bar-qual" class="bg-[#f6c23e] h-full rounded-full transition-all duration-300" style="width: {{ min(100, $ov['quality']) }}%"></div>
                </div>
                <div id="oee-sub-qual" class="text-[10px] text-slate-500 mt-1">
                    Kepatuhan QCPC: <b class="text-slate-700">{{ number_format($overallQcpcPct, 1) }}%</b>
                    @if($weakestQcpcParam)
                        • Terlemah: <b class="text-rose-700">{{ $weakestQcpcParam['short'] }} ({{ number_format($weakestQcpcParam['avg_score'], 1) }}%)</b>
                    @endif
                </div>
            </div>
        </div>

        {{-- ================================================================ --}}
        {{-- 2. GRAFIK UTAMA PERBANDINGAN OEE SEMUA LINE & TABEL RINGKASAN    --}}
        {{-- ================================================================ --}}
        <div class="grid grid-cols-1 lg:grid-cols-12 gap-5 items-start">
            <div class="lg:col-span-5 bg-white border border-[#e3e6f0] rounded-lg p-4">
                <div class="flex items-center justify-between mb-2">
                    <span class="text-xs font-bold text-[#4e73df] flex items-center gap-1.5">
                        <i data-lucide="bar-chart-3" class="w-3.5 h-3.5"></i>
                        Grafik Utama: Perbandingan OEE Semua Line ({{ $oee['month_name'] }})
                    </span>
                    <span class="text-[10px] text-slate-400">Klik batang untuk filter line</span>
                </div>
                <div class="h-[235px] relative">
                    <canvas id="oee-line-chart"></canvas>
                </div>
            </div>

            <div class="lg:col-span-7 overflow-x-auto">
                <table class="w-full text-left border-collapse text-xs border border-[#e3e6f0]">
                    <thead>
                        <tr class="bg-[#f8f9fc] text-slate-600 font-bold border-b border-[#e3e6f0]">
                            <th class="py-2.5 px-2.5 border-r border-[#e3e6f0]">Line</th>
                            <th class="py-2.5 px-2 border-r border-[#e3e6f0] text-center">Avail</th>
                            <th class="py-2.5 px-2 border-r border-[#e3e6f0] text-center">Perf</th>
                            <th class="py-2.5 px-2 border-r border-[#e3e6f0] text-center">Qual</th>
                            <th class="py-2.5 px-2 border-r border-[#e3e6f0] text-center">OEE (%)</th>
                            <th class="py-2.5 px-2 border-r border-[#e3e6f0] text-center">Fokus Perf (6 Faktor)</th>
                            <th class="py-2.5 px-2 border-r border-[#e3e6f0] text-center">Kepatuhan QCPC</th>
                            <th class="py-2.5 px-2 border-r border-[#e3e6f0] text-center" title="Kedatangan Raw Material Customer vs Kapasitas Produksi (dm²)">Inc vs Kap</th>
                            <th class="py-2.5 px-2 border-r border-[#e3e6f0] text-center">Prioritas</th>
                            <th class="py-2.5 px-2 text-center">Status</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-[#e3e6f0] text-slate-700" id="oee-lines-summary-body">
                        @foreach($oee['lines'] as $ln)
                            @php
                                $weakF = $ln['performance_factors']['weakest_factor'] ?? null;
                                $qcpcLn = $ln['quality_qcpc'] ?? null;
                                $icLn = $ln['incoming_vs_capacity'] ?? null;
                            @endphp
                            <tr onclick="selectOeeLine('{{ $ln['line'] }}')" data-row-line="{{ $ln['line'] }}"
                                class="cursor-pointer transition {{ $activeLine === $ln['line'] ? 'bg-blue-50/80' : 'hover:bg-[#f8f9fc]' }}">
                                <td class="py-2 px-2.5 border-r border-[#e3e6f0] font-bold text-[#4e73df]">{{ $ln['line'] }}</td>
                                <td class="py-2 px-2 border-r border-[#e3e6f0] text-center font-mono" title="Downtime: {{ $ln['downtime_hours'] }} Jam">{{ number_format($ln['availability'], 1) }}%</td>
                                <td class="py-2 px-2 border-r border-[#e3e6f0] text-center font-mono" title="Actual: {{ $ln['prod_actual'] ?? '-' }} / Target: {{ $ln['prod_target'] ?? '-' }}">
                                    {{ number_format($ln['performance'], 1) }}%
                                </td>
                                <td class="py-2 px-2 border-r border-[#e3e6f0] text-center font-mono" title="NG Internal: {{ $ln['ng_actual'] !== null ? $ln['ng_actual'].'%' : '-' }}">
                                    {{ number_format($ln['quality'], 2) }}%
                                </td>
                                <td class="py-2 px-2 border-r border-[#e3e6f0] text-center font-mono font-extrabold text-slate-900">
                                    {{ number_format($ln['oee'], 1) }}%
                                </td>
                                <td class="py-2 px-2 border-r border-[#e3e6f0] text-center">
                                    @if($weakF)
                                        <span class="px-1.5 py-0.5 rounded border text-[9.5px] font-bold {{ $weakF['status']['badge'] }}" title="{{ $weakF['label'] }}: {{ $weakF['metric'] }}">
                                            {{ $weakF['short'] }} ({{ number_format($weakF['score'], 0) }}%)
                                        </span>
                                    @else
                                        <span class="text-slate-400">-</span>
                                    @endif
                                </td>
                                <td class="py-2 px-2 border-r border-[#e3e6f0] text-center">
                                    @if($qcpcLn)
                                        <span class="px-1.5 py-0.5 rounded border text-[9.5px] font-bold {{ $qcpcLn['status']['badge'] }}" title="Terlemah: {{ $qcpcLn['weakest_parameter']['label'] }} ({{ $qcpcLn['weakest_parameter']['score'] }}%)">
                                            {{ number_format($qcpcLn['overall_compliance_pct'], 1) }}%
                                        </span>
                                    @else
                                        <span class="text-slate-400">-</span>
                                    @endif
                                </td>
                                <td class="py-2 px-2 border-r border-[#e3e6f0] text-center font-mono"
                                    title="Incoming Raw Material: {{ number_format($icLn['incoming_dm2'] ?? 0, 0, ',', '.') }} dm² ({{ $icLn['incoming_lots'] ?? 0 }} lot) / Kapasitas: {{ number_format($icLn['capacity_dm2'] ?? 0, 0, ',', '.') }} dm²">
                                    <span class="font-bold {{ ($icLn['load_pct'] ?? 0) >= 90 ? 'text-rose-700' : (($icLn['load_pct'] ?? 0) >= 60 ? 'text-amber-700' : 'text-emerald-700') }}">
                                        {{ number_format($icLn['load_pct'] ?? 0, 1) }}%
                                    </span>
                                </td>
                                <td class="py-2 px-2 border-r border-[#e3e6f0] text-center">
                                    @if($icLn)
                                        <span class="px-1.5 py-0.5 rounded border text-[9.5px] font-bold {{ $icLn['priority_badge'] }}" title="{{ $icLn['priority_reason'] }}">
                                            {{ $icLn['priority_code'] }}
                                        </span>
                                    @else
                                        <span class="text-slate-400">-</span>
                                    @endif
                                </td>
                                <td class="py-2 px-2 text-center">
                                    <span class="px-2 py-0.5 rounded border text-[10px] font-bold {{ $ln['grade']['badge'] }}">
                                        {{ $ln['oee'] >= 85 ? 'World Class' : ($ln['oee'] >= 65 ? 'Moderate' : 'Low') }}
                                    </span>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>

        {{-- ================================================================ --}}
        {{-- 2B. ANALISA KEDATANGAN RAW MATERIAL CUSTOMER VS KAPASITAS &      --}}
        {{--     PRIORITAS PERBAIKAN PER LINE                                 --}}
        {{-- ================================================================ --}}
        @if(!empty($oee['repair_priority']))
            <div class="rounded-lg border border-[#d1d3e2] bg-white overflow-hidden shadow-2xs">
                <div class="px-4 py-2.5 bg-[#f8f9fc] border-b border-[#e3e6f0] flex flex-wrap items-center justify-between gap-2">
                    <div>
                        <h3 class="text-xs font-extrabold text-[#4e73df] flex items-center gap-1.5">
                            <i data-lucide="package-check" class="w-4 h-4 text-[#1cc88a]"></i>
                            Analisa Kedatangan Raw Material Customer vs Kapasitas &amp; Prioritas Perbaikan ({{ $oee['month_name'] }} {{ $oee['year'] }})
                        </h3>
                        <p class="text-[10.5px] text-slate-500 mt-0.5">
                            Sumber live: <span class="font-mono font-semibold">project_epindo.incoming</span> (Raw Material Customer) vs kapasitas <span class="font-mono font-semibold">kapasitas_dm_hanger × take_time</span> &amp; OEE/Downtime per line.
                        </p>
                    </div>
                    <div class="flex items-center gap-1.5 text-[10px] font-bold">
                        <span class="px-2 py-0.5 rounded border bg-rose-100 text-rose-800 border-rose-300">P1 Kritis</span>
                        <span class="px-2 py-0.5 rounded border bg-amber-100 text-amber-800 border-amber-300">P2 Tinggi</span>
                        <span class="px-2 py-0.5 rounded border bg-emerald-100 text-emerald-800 border-emerald-300">P3 Normal</span>
                    </div>
                </div>

                <div class="p-4 grid grid-cols-1 lg:grid-cols-12 gap-4 items-start">
                    <div class="lg:col-span-5">
                        <div class="text-[11px] font-bold text-slate-700 mb-1.5">Perbandingan Incoming Raw Material vs Kapasitas (dm²)</div>
                        <div class="h-[235px] relative">
                            <canvas id="oee-incoming-cap-chart"></canvas>
                        </div>
                    </div>

                    <div class="lg:col-span-7 space-y-2">
                        <div class="text-[11px] font-bold text-slate-700">Urutan Prioritas Perbaikan Berdasarkan Beban Material &amp; OEE:</div>
                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-2">
                            @foreach($oee['repair_priority'] as $rp)
                                <div onclick="selectOeeLine('{{ $rp['line'] }}')"
                                     class="cursor-pointer rounded-lg border border-[#e3e6f0] hover:border-[#4e73df] bg-[#f8f9fc]/70 p-2.5 transition">
                                    <div class="flex items-center justify-between gap-2">
                                        <div class="flex items-center gap-1.5">
                                            <span class="inline-flex items-center justify-center w-5 h-5 rounded-full bg-[#4e73df] text-white text-[10px] font-extrabold">#{{ $rp['rank'] }}</span>
                                            <span class="text-xs font-extrabold text-slate-800">Line {{ $rp['line'] }}</span>
                                        </div>
                                        <span class="px-2 py-0.5 rounded border text-[10px] font-bold {{ $rp['priority_badge'] }}">{{ $rp['priority_label'] }}</span>
                                    </div>
                                    <div class="mt-1.5 flex flex-wrap gap-x-3 gap-y-0.5 text-[10.5px] font-mono text-slate-600">
                                        <span>Incoming: <b>{{ number_format($rp['incoming_dm2'], 0, ',', '.') }} dm²</b> ({{ $rp['incoming_lots'] }} lot)</span>
                                        <span>Kap: <b>{{ number_format($rp['capacity_dm2'], 0, ',', '.') }} dm²</b></span>
                                        <span>Beban: <b class="{{ $rp['load_pct'] >= 90 ? 'text-rose-700' : ($rp['load_pct'] >= 60 ? 'text-amber-700' : 'text-emerald-700') }}">{{ number_format($rp['load_pct'], 1) }}%</b></span>
                                    </div>
                                    <p class="mt-1 text-[10.5px] text-slate-600 leading-snug">{{ $rp['priority_reason'] }}</p>
                                </div>
                            @endforeach
                        </div>
                    </div>
                </div>
            </div>

            <script>
            (function () {
                function drawIncCapChart() {
                    if (typeof Chart === 'undefined') return;
                    const el = document.getElementById('oee-incoming-cap-chart');
                    if (!el) return;
                    const rows = @json($oee['lines']);
                    new Chart(el.getContext('2d'), {
                        type: 'bar',
                        data: {
                            labels: rows.map(r => r.line),
                            datasets: [
                                {
                                    label: 'Incoming Raw Material (dm²)',
                                    data: rows.map(r => (r.incoming_vs_capacity && r.incoming_vs_capacity.incoming_dm2) || 0),
                                    backgroundColor: rows.map(r => {
                                        const pct = (r.incoming_vs_capacity && r.incoming_vs_capacity.load_pct) || 0;
                                        return pct >= 90 ? 'rgba(231,74,59,0.85)' : (pct >= 60 ? 'rgba(246,194,62,0.85)' : 'rgba(28,200,138,0.85)');
                                    }),
                                    borderRadius: 4,
                                },
                                {
                                    label: 'Kapasitas Produksi (dm²)',
                                    data: rows.map(r => (r.incoming_vs_capacity && r.incoming_vs_capacity.capacity_dm2) || 0),
                                    backgroundColor: 'rgba(78,115,223,0.35)',
                                    borderColor: '#4e73df',
                                    borderWidth: 1.5,
                                    borderRadius: 4,
                                }
                            ]
                        },
                        options: {
                            responsive: true,
                            maintainAspectRatio: false,
                            plugins: {
                                legend: { position: 'bottom', labels: { boxWidth: 10, font: { size: 10 } } },
                                tooltip: {
                                    callbacks: {
                                        label: (ctx) => `${ctx.dataset.label}: ${Math.round(ctx.raw).toLocaleString('id-ID')} dm²`
                                    }
                                }
                            },
                            scales: {
                                y: {
                                    beginAtZero: true,
                                    ticks: {
                                        font: { size: 9.5 },
                                        callback: (v) => v >= 1000 ? (v / 1000).toLocaleString('id-ID') + 'k' : v
                                    }
                                },
                                x: { ticks: { font: { size: 10, weight: 'bold' } } }
                            }
                        }
                    });
                }
                if (document.readyState === 'loading') {
                    document.addEventListener('DOMContentLoaded', drawIncCapChart);
                } else {
                    drawIncCapChart();
                }
            })();
            </script>
        @endif

        {{-- ================================================================ --}}
        {{-- 3. GRAFIK INTERAKTIF HARIAN OEE (DI BAWAH GRAFIK UTAMA SEMUA LINE)--}}
        {{-- ================================================================ --}}
        <div class="rounded-lg border border-[#d1d3e2] bg-white overflow-hidden shadow-2xs">
            <div class="px-4 py-3 bg-[#f8f9fc] border-b border-[#e3e6f0] flex flex-wrap items-center justify-between gap-3">
                <div>
                    <h3 class="text-xs font-bold text-[#4e73df] flex items-center gap-1.5">
                        <i data-lucide="activity" class="w-4 h-4"></i>
                        Grafik Interaktif Harian OEE &amp; Aktivitas SPP
                        <span id="daily-loading-badge" class="hidden ml-2 px-2 py-0.5 rounded bg-blue-100 text-[#4e73df] text-[10px] font-bold animate-pulse">Memuat...</span>
                    </h3>
                    <p class="text-[11px] text-slate-500 mt-0.5">Filter berdasarkan Line dan rentang Tanggal untuk melihat tren harian sekaligus memperbarui Analisa Performance (Forecast, Material Customer &amp; Kemampuan) dan Kualitas QCPC di bawah.</p>
                </div>

                {{-- Chart Mode Toggle --}}
                <div class="inline-flex rounded-md border border-[#d1d3e2] bg-white p-0.5 text-[11px] font-bold">
                    <button type="button" data-chart-mode="oee" class="daily-mode-btn px-3 py-1 rounded bg-[#4e73df] text-white transition">
                        Tren OEE (A×P×Q)
                    </button>
                    <button type="button" data-chart-mode="spp" class="daily-mode-btn px-3 py-1 rounded text-slate-600 hover:text-[#4e73df] transition">
                        Kasus SPP &amp; Downtime
                    </button>
                </div>
            </div>

            {{-- Main Interactive Daily Canvas --}}
            <div class="p-4">
                <div class="h-[280px] relative">
                    <canvas id="oee-daily-interactive-chart"></canvas>
                </div>
                <div class="mt-2 flex flex-wrap items-center justify-between gap-2 text-[10.5px] text-slate-500 border-t border-slate-100 pt-2">
                    <span>💡 <b>Tips Interaktif:</b> Arahkan kursor ke titik tanggal untuk detail OEE, A/P/Q, Downtime &amp; Kasus SPP. Klik legenda grafik untuk menyembunyikan/menampilkan seri data.</span>
                    <span id="daily-quick-stats" class="font-mono text-slate-600">
                        Total SPP: <b>{{ $dailySummary['total_spp'] }}</b> • Selesai: <b class="text-[#1cc88a]">{{ $dailySummary['completed_spp'] }}</b> • Overdue: <b class="text-[#e74a3b]">{{ $dailySummary['overdue_spp'] }}</b> • Downtime: <b>{{ $dailySummary['total_downtime_hours'] }} Jam</b>
                    </span>
                </div>
            </div>
        </div>

        {{-- ================================================================ --}}
        {{-- 4. ANALISA PERFORMANCE (JASA PELAPISAN) & KUALITAS QCPC PER LINE --}}
        {{-- ================================================================ --}}
        <div class="rounded-lg border border-[#d1d3e2] bg-[#f8f9fc] overflow-hidden">
            <div class="px-4 py-3 bg-white border-b border-[#e3e6f0] flex flex-wrap items-center justify-between gap-2">
                <div>
                    <h3 class="text-xs font-bold text-[#4e73df] flex items-center gap-1.5">
                        <i data-lucide="sparkles" class="w-4 h-4 text-amber-500"></i>
                        Analisa Root-Cause Performance (Jasa Pelapisan), Kepatuhan Kualitas QCPC &amp; Saran Perbaikan Per Line
                    </h3>
                    <p id="rec-subtitle" class="text-[11px] text-slate-500 mt-0.5">
                        Mengevaluasi <b>Forecast vs Kedatangan Material Customer vs Kemampuan Produksi</b> (6-Faktor Performance OEE) serta <b>Kepatuhan Parameter Proses QCPC</b> (Chemical, pH, Temperature, Ampere) untuk <b>{{ $activeLine === 'ALL' ? 'seluruh 6 line' : 'Line '.$activeLine }}</b> pada periode <b>{{ $daily['date_label'] }}</b>.
                    </p>
                </div>
                <div id="rec-summary-badges" class="flex items-center gap-2 flex-wrap text-[11px]">
                    @if($dailySummary['critical_line'])
                        <span class="px-2.5 py-1 rounded-md bg-rose-50 text-rose-700 border border-rose-200 font-bold">
                            Fokus Utama: Line {{ $dailySummary['critical_line']['line'] }} (OEE {{ number_format($dailySummary['critical_line']['oee'], 1) }}% • {{ $dailySummary['critical_line']['weakest'] }})
                        </span>
                    @endif
                    @if($weakestQcpcParam)
                        <span class="px-2.5 py-1 rounded-md bg-amber-50 text-amber-800 border border-amber-200 font-bold">
                            QCPC Terlemah: {{ $weakestQcpcParam['short'] }} ({{ number_format($weakestQcpcParam['avg_score'], 1) }}%)
                        </span>
                    @endif
                    <span class="px-2.5 py-1 rounded-md bg-emerald-50 text-emerald-700 border border-emerald-200 font-bold">
                        Potensi Kenaikan OEE: +{{ number_format($dailySummary['avg_uplift_potential'], 1) }}%
                    </span>
                </div>
            </div>

            {{-- Dual Summary Strip: 6-Factor Performance + 4-Category QCPC Quality Compliance --}}
            <div class="px-4 pt-4 grid grid-cols-1 xl:grid-cols-12 gap-3">
                {{-- Left: 6-Factor Performance Summary --}}
                <div class="xl:col-span-7 bg-white rounded-lg border border-[#e3e6f0] p-3">
                    <div class="flex flex-wrap items-center justify-between gap-2 mb-2.5">
                        <span class="text-[11px] font-bold uppercase tracking-wider text-slate-600 flex items-center gap-1.5">
                            <i data-lucide="layers" class="w-3.5 h-3.5 text-[#36b9cc]"></i>
                            Ringkasan 6-Faktor Performance OEE
                        </span>
                        <span class="text-[10px] text-slate-400">PT. EPINDO = Jasa Pelapisan (Material dari Customer)</span>
                    </div>
                    <div id="oee-perf-factor-summary" class="grid grid-cols-2 sm:grid-cols-3 gap-2">
                        @foreach($perfFactorSummary as $pfs)
                            <div class="p-2 rounded-md border border-[#e3e6f0] bg-[#f8f9fc]">
                                <div class="text-[9.5px] font-bold text-slate-700 leading-tight truncate mb-1" title="{{ $pfs['label'] }}">{{ $pfs['label'] }}</div>
                                <div class="flex items-center justify-between gap-1">
                                    <span class="text-sm font-extrabold font-mono text-slate-900">{{ number_format($pfs['avg_score'], 1) }}%</span>
                                    <span class="px-1.5 py-0.5 rounded border text-[9px] font-bold {{ $pfs['status']['badge'] }}">{{ $pfs['status']['label'] }}</span>
                                </div>
                                <div class="w-full bg-slate-200 h-1.5 rounded-full overflow-hidden mt-1.5">
                                    <div class="h-full rounded-full" style="width: {{ min(100, $pfs['avg_score']) }}%; background-color: {{ $pfs['status']['bar'] }}"></div>
                                </div>
                            </div>
                        @endforeach
                    </div>
                </div>

                {{-- Right: 4-Category QCPC Quality Parameter Compliance Summary --}}
                <div class="xl:col-span-5 bg-white rounded-lg border border-[#e3e6f0] p-3">
                    <div class="flex flex-wrap items-center justify-between gap-2 mb-2.5">
                        <span class="text-[11px] font-bold uppercase tracking-wider text-amber-700 flex items-center gap-1.5">
                            <i data-lucide="flask-conical" class="w-3.5 h-3.5 text-amber-500"></i>
                            Kepatuhan Parameter Kualitas QCPC (Form 4.2-1D-4)
                        </span>
                        <span id="qcpc-overall-pill" class="px-2 py-0.5 rounded bg-amber-50 text-amber-800 border border-amber-200 text-[10px] font-mono font-bold">
                            Total: {{ number_format($overallQcpcPct, 1) }}%
                        </span>
                    </div>
                    <div id="oee-qcpc-summary" class="grid grid-cols-2 gap-2">
                        @foreach($qcpcSummary as $qs)
                            <div class="p-2 rounded-md border border-[#e3e6f0] bg-[#f8f9fc]">
                                <div class="text-[9.5px] font-bold text-slate-700 leading-tight truncate mb-1" title="{{ $qs['label'] }}">{{ $qs['label'] }}</div>
                                <div class="flex items-center justify-between gap-1">
                                    <span class="text-sm font-extrabold font-mono text-slate-900">{{ number_format($qs['avg_score'], 1) }}%</span>
                                    <span class="px-1.5 py-0.5 rounded border text-[9px] font-bold {{ $qs['status']['badge'] }}">{{ $qs['oos'] }} OOS</span>
                                </div>
                                <div class="w-full bg-slate-200 h-1.5 rounded-full overflow-hidden mt-1.5">
                                    <div class="h-full rounded-full" style="width: {{ min(100, $qs['avg_score']) }}%; background-color: {{ $qs['status']['bar'] }}"></div>
                                </div>
                                <div class="text-[9px] text-slate-500 mt-1 font-mono">{{ $qs['ok'] }}/{{ $qs['total'] }} cek sesuai QCPC</div>
                            </div>
                        @endforeach
                    </div>
                </div>
            </div>

            {{-- Dynamic Per-Line Recommendations Cards Grid --}}
            <div id="oee-recommendations-grid" class="p-4 grid grid-cols-1 {{ count($daily['line_recommendations']) === 1 ? 'lg:grid-cols-1' : 'lg:grid-cols-2' }} gap-4">
                {{-- Server-rendered fallback + seamlessly re-rendered by JS on filter change --}}
                @foreach($daily['line_recommendations'] as $rec)
                    @php
                        $recPerfFactors = $rec['performance_factors']['factors'] ?? [];
                        $recWeakPerf = $rec['performance_factors']['weakest_factor'] ?? null;
                        $perfProb = $rec['performance_problem'] ?? null;
                        $tri = $perfProb['triangle'] ?? [];
                        $qcpcRec = $rec['quality_qcpc'] ?? null;
                        $qcpcParams = $qcpcRec['parameters'] ?? [];
                        $qcpcViols = $qcpcRec['top_violations'] ?? [];
                        $qcpcStds = $qcpcRec['qcpc_standards'] ?? [];
                    @endphp
                    <div class="bg-white rounded-lg border border-[#e3e6f0] border-l-4 {{ $rec['border_class'] }} p-4 shadow-2xs flex flex-col justify-between gap-3">
                        <div class="space-y-3">
                            {{-- Card Header --}}
                            <div class="flex flex-wrap items-center justify-between gap-2">
                                <div class="flex items-center gap-1.5 flex-wrap">
                                    <span class="px-2.5 py-1 rounded bg-[#4e73df] text-white text-xs font-extrabold tracking-wide">LINE {{ $rec['line'] }}</span>
                                    <span class="px-2 py-0.5 rounded border text-[10px] font-bold {{ $rec['priority_badge'] }}">{{ $rec['priority_label'] }}</span>
                                    <span class="px-2 py-0.5 rounded bg-slate-100 text-slate-700 border border-slate-200 text-[10px] font-bold">
                                        Bottleneck: {{ $rec['weakest_pillar'] }}
                                    </span>
                                    @if($qcpcRec)
                                        <span class="px-2 py-0.5 rounded border text-[10px] font-bold {{ $qcpcRec['status']['badge'] }}">
                                            QCPC: {{ number_format($qcpcRec['overall_compliance_pct'], 1) }}%
                                        </span>
                                    @endif
                                </div>
                                <div class="text-right">
                                    <span class="text-lg font-extrabold font-mono text-slate-800">{{ number_format($rec['oee'], 1) }}%</span>
                                    @if($rec['uplift_pct'] > 0)
                                        <span class="ml-1 px-1.5 py-0.5 rounded bg-emerald-100 text-emerald-800 text-[10px] font-mono font-bold" title="Proyeksi OEE jika saran dijalankan">
                                            → {{ number_format($rec['projected_oee'], 1) }}% (+{{ number_format($rec['uplift_pct'], 1) }}%)
                                        </span>
                                    @endif
                                </div>
                            </div>

                            {{-- 3-Pillar Mini Breakdown --}}
                            <div class="grid grid-cols-3 gap-2 text-[11px]">
                                <div class="p-2 rounded border {{ $rec['weakest_pillar'] === 'Availability' ? 'bg-rose-50/70 border-rose-200' : 'bg-[#f8f9fc] border-[#e3e6f0]' }}">
                                    <div class="text-[10px] font-semibold text-slate-500">Availability</div>
                                    <div class="font-mono font-extrabold text-slate-800">{{ number_format($rec['availability'], 1) }}%</div>
                                    <div class="text-[9.5px] text-slate-500">Down: {{ $rec['spp_stats']['total_downtime_hours'] }}j</div>
                                </div>
                                <div class="p-2 rounded border {{ $rec['weakest_pillar'] === 'Performance' ? 'bg-sky-50/70 border-sky-200' : 'bg-[#f8f9fc] border-[#e3e6f0]' }}">
                                    <div class="text-[10px] font-semibold text-slate-500">Performance</div>
                                    <div class="font-mono font-extrabold text-slate-800">{{ number_format($rec['performance'], 1) }}%</div>
                                    <div class="text-[9.5px] text-slate-500">{{ $rec['opac_stats']['prod_actual'] ?? '-' }}/{{ $rec['opac_stats']['prod_target'] ?? '-' }} DM2</div>
                                </div>
                                <div class="p-2 rounded border {{ $rec['weakest_pillar'] === 'Quality' ? 'bg-amber-50/70 border-amber-200' : 'bg-[#f8f9fc] border-[#e3e6f0]' }}">
                                    <div class="text-[10px] font-semibold text-slate-500">Quality</div>
                                    <div class="font-mono font-extrabold text-slate-800">{{ number_format($rec['quality'], 2) }}%</div>
                                    <div class="text-[9.5px] text-slate-500">NG: {{ $rec['opac_stats']['ng_actual'] !== null ? $rec['opac_stats']['ng_actual'].'%' : '-' }} (Tgt {{ $rec['opac_stats']['ng_target'] ?? '-' }}%)</div>
                                </div>
                            </div>

                            {{-- Job-Shop Performance Problem Triangle (Forecast vs Material Customer vs Kemampuan Produksi) --}}
                            @if($perfProb)
                                <div class="rounded-md border p-2.5 {{ $perfProb['code'] === 'CUSTOMER_MATERIAL_SLOW' ? 'bg-rose-50/60 border-rose-200' : 'bg-sky-50/50 border-sky-200' }}">
                                    <div class="flex flex-wrap items-center justify-between gap-1.5 mb-1.5">
                                        <span class="text-[10px] font-extrabold uppercase tracking-wider text-slate-700">Diagnosa Performance (Forecast • Material Customer • Kemampuan)</span>
                                        <span class="px-2 py-0.5 rounded border text-[9.5px] font-bold {{ $perfProb['badge'] }}">{{ $perfProb['label'] }}</span>
                                    </div>
                                    <div class="grid grid-cols-3 gap-1.5 text-[10px] mb-1.5">
                                        <div class="bg-white/90 rounded px-2 py-1 border border-slate-200">
                                            <div class="text-slate-400 font-semibold">Forecast</div>
                                            <div class="font-mono font-bold text-slate-800">{{ $tri['forecast_label'] ?? '-' }}</div>
                                        </div>
                                        <div class="bg-white/90 rounded px-2 py-1 border border-slate-200">
                                            <div class="text-slate-400 font-semibold">Material Customer</div>
                                            <div class="font-mono font-bold {{ ($tri['customer_incoming_pct'] ?? 100) < 90 ? 'text-rose-700' : 'text-emerald-700' }}">
                                                {{ number_format($tri['customer_incoming_pct'] ?? 0, 1) }}% ({{ $tri['customer_slow_days'] ?? 0 }}/{{ $tri['customer_days'] ?? 22 }} hr &lt;85%)
                                            </div>
                                        </div>
                                        <div class="bg-white/90 rounded px-2 py-1 border border-slate-200">
                                            <div class="text-slate-400 font-semibold">Kemampuan Line</div>
                                            <div class="font-mono font-bold text-slate-800">~{{ number_format($tri['capacity_dm_per_hour'] ?? 0, 0, ',', '.') }} DM/j (Eff {{ number_format($tri['capacity_eff_pct'] ?? 95, 0) }}%)</div>
                                        </div>
                                    </div>
                                    <p class="text-[11px] text-slate-700 leading-snug">{{ $perfProb['summary'] }}</p>
                                </div>
                            @endif

                            {{-- 6-Factor Performance OEE Detailed Breakdown --}}
                            <div class="space-y-1.5">
                                <div class="flex items-center justify-between text-[10px] font-bold uppercase tracking-wider text-slate-500">
                                    <span>Analisa 6 Faktor Performance OEE — Line {{ $rec['line'] }}</span>
                                    <span class="font-mono text-[#36b9cc]">Skor Komposit: {{ number_format($rec['performance_factors']['composite_score'] ?? 0, 1) }}%</span>
                                </div>
                                <div class="grid grid-cols-2 sm:grid-cols-3 gap-2">
                                    @foreach($recPerfFactors as $pfItem)
                                        <div class="p-2 rounded border {{ ($recWeakPerf && $recWeakPerf['key'] === $pfItem['key']) ? 'bg-rose-50/50 border-rose-200' : 'bg-[#f8f9fc] border-[#e3e6f0]' }}">
                                            <div class="flex items-center justify-between gap-1">
                                                <span class="text-[9.5px] font-bold text-slate-700 truncate" title="{{ $pfItem['label'] }}">{{ $pfItem['label'] }}</span>
                                                <span class="px-1 py-0.5 rounded border text-[8.5px] font-bold {{ $pfItem['status']['badge'] }}">{{ number_format($pfItem['score'], 0) }}%</span>
                                            </div>
                                            <div class="w-full bg-slate-200 h-1 rounded-full overflow-hidden my-1">
                                                <div class="h-full rounded-full" style="width: {{ min(100, $pfItem['score']) }}%; background-color: {{ $pfItem['status']['bar'] }}"></div>
                                            </div>
                                            <div class="text-[10.5px] font-mono font-bold text-slate-800 leading-tight">{{ $pfItem['metric'] }}</div>
                                            <div class="text-[9px] text-slate-500 leading-tight mt-0.5">{{ $pfItem['sub'] }}</div>
                                        </div>
                                    @endforeach
                                </div>
                            </div>

                            {{-- Quality OEE QCPC Process Parameter Compliance Breakdown --}}
                            @if($qcpcRec)
                                <div class="space-y-2 rounded-md border border-amber-200 bg-amber-50/30 p-2.5">
                                    <div class="flex flex-wrap items-center justify-between gap-1.5">
                                        <span class="text-[10px] font-extrabold uppercase tracking-wider text-amber-800">
                                            Analisa Kualitas — Kepatuhan Parameter QCPC ({{ $rec['line'] }})
                                        </span>
                                        <span class="px-2 py-0.5 rounded border text-[9.5px] font-mono font-bold {{ $qcpcRec['status']['badge'] }}">
                                            Kepatuhan Total: {{ number_format($qcpcRec['overall_compliance_pct'], 1) }}%
                                        </span>
                                    </div>
                                    <div class="text-[9.5px] text-slate-500">Acuan: <b>{{ $qcpcRec['qcpc_reference_doc'] }}</b></div>

                                    {{-- 4 QCPC Parameter Cards --}}
                                    <div class="grid grid-cols-2 sm:grid-cols-4 gap-1.5">
                                        @foreach($qcpcParams as $qp)
                                            <div class="p-1.5 rounded border bg-white {{ ($qcpcRec['weakest_parameter']['key'] ?? '') === $qp['key'] ? 'border-rose-300' : 'border-amber-200/70' }}">
                                                <div class="flex items-center justify-between gap-1">
                                                    <span class="text-[9px] font-bold text-slate-700 truncate">{{ $qp['short'] }}</span>
                                                    <span class="text-[9.5px] font-mono font-extrabold {{ $qp['score'] < 80 ? 'text-rose-700' : ($qp['score'] < 92 ? 'text-amber-700' : 'text-emerald-700') }}">{{ number_format($qp['score'], 1) }}%</span>
                                                </div>
                                                <div class="w-full bg-slate-200 h-1 rounded-full overflow-hidden my-1">
                                                    <div class="h-full rounded-full" style="width: {{ min(100, $qp['score']) }}%; background-color: {{ $qp['status']['bar'] }}"></div>
                                                </div>
                                                <div class="text-[9px] font-mono text-slate-600 leading-tight">{{ $qp['metric'] }}</div>
                                            </div>
                                        @endforeach
                                    </div>

                                    {{-- Top Out-of-Spec QCPC Violations Table --}}
                                    @if(!empty($qcpcViols))
                                        <div class="overflow-x-auto bg-white rounded border border-amber-200/80">
                                            <table class="w-full text-left border-collapse text-[10px]">
                                                <thead>
                                                    <tr class="bg-amber-50 text-amber-900 font-bold border-b border-amber-200/80">
                                                        <th class="py-1 px-2">Proses / Bak</th>
                                                        <th class="py-1 px-2">Parameter QCPC</th>
                                                        <th class="py-1 px-2">Standar</th>
                                                        <th class="py-1 px-2">Aktual / OOS</th>
                                                        <th class="py-1 px-2">Dampak Kualitas</th>
                                                    </tr>
                                                </thead>
                                                <tbody class="divide-y divide-slate-100 text-slate-700">
                                                    @foreach($qcpcViols as $viol)
                                                        <tr>
                                                            <td class="py-1 px-2 font-semibold">{{ $viol['process'] }}</td>
                                                            <td class="py-1 px-2 font-bold text-slate-800">{{ $viol['parameter'] }}</td>
                                                            <td class="py-1 px-2 font-mono text-slate-600">{{ $viol['standard'] }}</td>
                                                            <td class="py-1 px-2 font-mono font-bold text-rose-700">{{ $viol['actual'] }} ({{ $viol['oos'] }}/{{ $viol['total'] }})</td>
                                                            <td class="py-1 px-2 text-slate-600">{{ $viol['impact'] }}</td>
                                                        </tr>
                                                    @endforeach
                                                </tbody>
                                            </table>
                                        </div>
                                    @endif

                                    {{-- Collapsible QCPC PZ6 Standard Reference (from attached Form 4.2-1D-4) --}}
                                    @if(!empty($qcpcStds))
                                        <details class="bg-white rounded border border-slate-200 text-[10px]">
                                            <summary class="px-2.5 py-1.5 cursor-pointer font-bold text-[#4e73df] hover:bg-slate-50 select-none">
                                                📋 Lihat Referensi Standar Kritis QCPC PZ6 (Form 4.2-1D-4 — Blue / Yellow / Black Cr³⁺)
                                            </summary>
                                            <div class="overflow-x-auto border-t border-slate-200">
                                                <table class="w-full text-left border-collapse text-[9.5px]">
                                                    <thead>
                                                        <tr class="bg-[#f8f9fc] text-slate-600 font-bold border-b border-slate-200">
                                                            <th class="py-1 px-2">No</th>
                                                            <th class="py-1 px-2">Proses (Volume)</th>
                                                            <th class="py-1 px-2">Konsentrasi Chemical</th>
                                                            <th class="py-1 px-2">Temp</th>
                                                            <th class="py-1 px-2">pH / Arus / Waktu</th>
                                                            <th class="py-1 px-2">Frekuensi</th>
                                                        </tr>
                                                    </thead>
                                                    <tbody class="divide-y divide-slate-100 text-slate-700">
                                                        @foreach($qcpcStds as $st)
                                                            <tr>
                                                                <td class="py-1 px-2 font-mono font-bold">{{ $st['no'] }}</td>
                                                                <td class="py-1 px-2 font-semibold">{{ $st['process'] }}</td>
                                                                <td class="py-1 px-2">{{ $st['chem'] }}</td>
                                                                <td class="py-1 px-2 font-mono">{{ $st['temp'] }}</td>
                                                                <td class="py-1 px-2">{{ $st['ph_amp'] }}</td>
                                                                <td class="py-1 px-2 text-slate-500">{{ $st['freq'] }}</td>
                                                            </tr>
                                                        @endforeach
                                                    </tbody>
                                                </table>
                                            </div>
                                        </details>
                                    @endif
                                </div>
                            @endif

                            {{-- Executive Root-Cause Diagnosis --}}
                            <p class="text-[11.5px] text-slate-600 bg-slate-50 border border-slate-200 rounded p-2.5 leading-relaxed">
                                {{ $rec['diagnosis'] }}
                            </p>

                            {{-- Actionable Recommendations List --}}
                            <div class="space-y-2">
                                <div class="text-[10.5px] font-bold uppercase tracking-wider text-slate-500">Rekomendasi Aksi Perbaikan:</div>
                                @foreach($rec['actions'] as $act)
                                    <div class="p-2.5 rounded-md border border-slate-200 bg-white hover:bg-[#f8f9fc] transition">
                                        <div class="flex flex-wrap items-center justify-between gap-1.5 mb-1">
                                            <div class="flex items-center gap-1.5">
                                                <span class="px-1.5 py-0.5 rounded border text-[9.5px] font-bold {{ $act['badge'] }}">{{ $act['pillar'] }}</span>
                                                <span class="text-xs font-bold text-slate-800">{{ $act['title'] }}</span>
                                            </div>
                                            <span class="text-[10px] font-mono font-bold text-emerald-700 bg-emerald-50 px-1.5 py-0.5 rounded">{{ $act['impact'] }}</span>
                                        </div>
                                        <p class="text-[11px] text-slate-600 leading-snug">{{ $act['detail'] }}</p>
                                        <div class="text-[10px] text-slate-400 mt-1">PIC Rekomendasi: <b class="text-slate-600">{{ $act['owner'] }}</b></div>
                                    </div>
                                @endforeach
                            </div>
                        </div>

                        <div class="pt-2 border-t border-slate-100 flex items-center justify-between gap-2 text-[11px]">
                            <span class="text-slate-500">SPP Filter: <b>{{ $rec['spp_stats']['total'] }}</b> ({{ $rec['spp_stats']['overdue'] }} overdue)</span>
                            <div class="flex items-center gap-2">
                                <button type="button" onclick="selectOeeLine('{{ $rec['line'] }}')" class="text-[#4e73df] hover:underline font-bold">Fokus Grafik {{ $rec['line'] }}</button>
                                <span class="text-slate-300">|</span>
                                <a href="{{ route('surat-perintaan-perbaikan.index', ['line' => $rec['line'], 'date_from' => $daily['date_from'], 'date_to' => $daily['date_to']]) }}" class="text-[#1cc88a] hover:underline font-bold">Lihat SPP {{ $rec['line'] }} →</a>
                            </div>
                        </div>
                    </div>
                @endforeach
            </div>
        </div>

        {{-- ================================================================ --}}
        {{-- 5. PANEL VERIFIKASI & DRILL-DOWN API PER TABEL (9 SUMBER DATA)   --}}
        {{-- ================================================================ --}}
        <div class="rounded-lg border border-[#d1d3e2] bg-white overflow-hidden shadow-2xs" id="epindo-table-api-panel">
            <div class="px-4 py-3 bg-[#f8f9fc] border-b border-[#e3e6f0] flex flex-wrap items-center justify-between gap-2">
                <div>
                    <h3 class="text-xs font-bold text-[#4e73df] flex items-center gap-1.5">
                        <i data-lucide="database" class="w-4 h-4"></i>
                        Integrasi REST API Per Tabel — 9 Sumber Data Akurasi Analisa OEE &amp; QCPC
                        <span id="table-api-source-badge" class="ml-1 px-2 py-0.5 rounded bg-blue-50 text-[#4e73df] border border-blue-200 text-[10px] font-mono font-bold">API v1</span>
                    </h3>
                    <p class="text-[11px] text-slate-500 mt-0.5">Klik salah satu tabel operasional untuk memanggil endpoint REST API khusus tabel tersebut sesuai filter Line &amp; Bulan aktif.</p>
                </div>
                <div class="flex items-center gap-2">
                    <a id="table-api-raw-link" href="{{ route('api.v1.epindo.customer-incoming') }}" target="_blank" class="px-2.5 py-1 rounded bg-white hover:bg-slate-50 text-[#4e73df] border border-[#d1d3e2] text-[10.5px] font-mono font-bold transition">
                        Buka Raw JSON ↗
                    </a>
                    <a href="{{ route('api.v1.epindo.catalog') }}" target="_blank" class="px-2.5 py-1 rounded btn-epindo-blue text-[10.5px] font-bold transition">
                        Katalog 10 API ↗
                    </a>
                </div>
            </div>

            {{-- 9 Per-Table API Selector Tabs --}}
            <div class="px-4 py-2.5 bg-white border-b border-[#e3e6f0] flex flex-wrap items-center gap-1.5" id="table-api-tabs">
                @foreach($tableApiList as $idx => $tApi)
                    <button type="button" data-table-api="{{ $tApi['key'] }}"
                        class="table-api-tab-btn px-2.5 py-1.5 rounded-md text-[11px] font-bold border flex items-center gap-1.5 transition {{ $idx === 0 ? 'bg-[#4e73df] text-white border-[#4e73df]' : 'bg-[#f8f9fc] text-slate-600 border-[#d1d3e2] hover:border-[#4e73df] hover:text-[#4e73df]' }}">
                        <span class="w-2 h-2 rounded-full inline-block" style="background-color: {{ $tApi['dot'] }}"></span>
                        {{ $tApi['label'] }}
                    </button>
                @endforeach
            </div>

            {{-- Live API Output Container --}}
            <div class="p-4 space-y-3">
                <div class="flex flex-wrap items-center justify-between gap-2 text-[11px]">
                    <div class="flex items-center gap-2 flex-wrap">
                        <span id="table-api-title" class="font-bold text-slate-800">Memuat data API tabel...</span>
                        <span id="table-api-tables" class="text-[10px] font-mono text-slate-500"></span>
                    </div>
                    <span id="table-api-endpoint-path" class="text-[10px] font-mono text-slate-400"></span>
                </div>

                {{-- Dynamic KPI Summary Strip from Table API --}}
                <div id="table-api-summary" class="grid grid-cols-2 sm:grid-cols-4 lg:grid-cols-5 gap-2"></div>

                {{-- Dynamic Data Table from Table API --}}
                <div id="table-api-records" class="overflow-x-auto">
                    <div class="text-xs text-slate-400 py-4 text-center">Menghubungkan ke endpoint API tabel...</div>
                </div>

                {{-- Optional QCPC Violations Sub-Table from API --}}
                <div id="table-api-violations" class="hidden"></div>
            </div>
        </div>
    </div>
</div>

@push('scripts')
<script>
(function () {
    const boot = {{ \Illuminate\Support\Js::from($initialPayload) }};
    let currentOee = boot.oee;
    let currentLine = boot.oee.line_filter || 'ALL';
    let currentMode = 'oee';
    let dailyChart = null;
    let lineBarChart = null;

    function escHtml(str) {
        return String(str ?? '')
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;');
    }

    function fmt0(n) {
        return Math.round(Number(n || 0));
    }

    function fmt1(n) {
        return Number(n || 0).toFixed(1);
    }

    function fmt2(n) {
        return Number(n || 0).toFixed(2);
    }

    function fmtIntId(n) {
        return Math.round(Number(n || 0)).toLocaleString('id-ID');
    }

    function renderDailyChart(daily, mode) {
        const canvas = document.getElementById('oee-daily-interactive-chart');
        if (!canvas || !window.Chart) return;
        const series = daily.series || [];

        if (dailyChart) {
            dailyChart.destroy();
            dailyChart = null;
        }

        const labels = series.map(s => s.label);

        if (mode === 'oee') {
            dailyChart = new window.Chart(canvas.getContext('2d'), {
                type: 'line',
                data: {
                    labels,
                    datasets: [
                        {
                            label: 'OEE Harian (%)',
                            data: series.map(s => s.oee),
                            borderColor: '#4e73df',
                            backgroundColor: 'rgba(78, 115, 223, 0.12)',
                            borderWidth: 3,
                            pointRadius: 3.5,
                            pointHoverRadius: 6,
                            pointBackgroundColor: '#4e73df',
                            tension: 0.3,
                            fill: true,
                        },
                        {
                            label: 'Availability (%)',
                            data: series.map(s => s.availability),
                            borderColor: '#1cc88a',
                            borderWidth: 2,
                            pointRadius: 2.5,
                            tension: 0.3,
                            fill: false,
                        },
                        {
                            label: 'Performance (%)',
                            data: series.map(s => s.performance),
                            borderColor: '#36b9cc',
                            borderWidth: 2,
                            pointRadius: 2.5,
                            tension: 0.3,
                            fill: false,
                        },
                        {
                            label: 'Quality (%)',
                            data: series.map(s => s.quality),
                            borderColor: '#f6c23e',
                            borderWidth: 2,
                            pointRadius: 2,
                            tension: 0.3,
                            fill: false,
                        },
                        {
                            label: 'Target World Class (85%)',
                            data: series.map(s => s.target_oee),
                            borderColor: '#e74a3b',
                            borderDash: [6, 4],
                            borderWidth: 1.6,
                            pointRadius: 0,
                            fill: false,
                        },
                    ],
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    interaction: { mode: 'index', intersect: false },
                    plugins: {
                        legend: { position: 'bottom', labels: { boxWidth: 12, font: { size: 10.5 } } },
                        tooltip: {
                            callbacks: {
                                afterBody: (items) => {
                                    const idx = items[0]?.dataIndex;
                                    const row = series[idx];
                                    if (!row) return '';
                                    return [
                                        '────────────────────',
                                        `Tanggal: ${row.date}`,
                                        `Downtime: ${row.downtime_hours} Jam (SPP: ${row.spp_downtime_hours} Jam)`,
                                        `Kasus SPP: ${row.spp_created} masuk • ${row.spp_completed} selesai • ${row.spp_overdue} overdue`,
                                    ];
                                },
                            },
                        },
                    },
                    scales: {
                        y: { beginAtZero: false, suggestedMin: 40, max: 100, ticks: { callback: v => v + '%' } },
                        x: { grid: { display: false }, ticks: { maxRotation: 45, font: { size: 10 } } },
                    },
                },
            });
        } else {
            dailyChart = new window.Chart(canvas.getContext('2d'), {
                type: 'bar',
                data: {
                    labels,
                    datasets: [
                        {
                            label: 'SPP Baru Masuk',
                            data: series.map(s => s.spp_created),
                            backgroundColor: '#4e73df',
                            borderRadius: 4,
                            yAxisID: 'y',
                        },
                        {
                            label: 'SPP Selesai',
                            data: series.map(s => s.spp_completed),
                            backgroundColor: '#1cc88a',
                            borderRadius: 4,
                            yAxisID: 'y',
                        },
                        {
                            label: 'SPP Overdue Aktif',
                            data: series.map(s => s.spp_overdue),
                            backgroundColor: '#f6c23e',
                            borderRadius: 4,
                            yAxisID: 'y',
                        },
                        {
                            label: 'Downtime (Jam)',
                            type: 'line',
                            data: series.map(s => s.downtime_hours),
                            borderColor: '#e74a3b',
                            backgroundColor: 'rgba(231, 74, 59, 0.12)',
                            borderWidth: 2.5,
                            pointRadius: 3.5,
                            tension: 0.3,
                            yAxisID: 'y1',
                        },
                    ],
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    interaction: { mode: 'index', intersect: false },
                    plugins: {
                        legend: { position: 'bottom', labels: { boxWidth: 12, font: { size: 10.5 } } },
                        tooltip: {
                            callbacks: {
                                afterBody: (items) => {
                                    const idx = items[0]?.dataIndex;
                                    const row = series[idx];
                                    if (!row) return '';
                                    return [
                                        '────────────────────',
                                        `OEE Hari Ini: ${row.oee}% (A:${row.availability}% • P:${row.performance}% • Q:${row.quality}%)`,
                                    ];
                                },
                            },
                        },
                    },
                    scales: {
                        y: { beginAtZero: true, title: { display: true, text: 'Jumlah Kasus SPP', font: { size: 10 } }, ticks: { precision: 0 } },
                        y1: { beginAtZero: true, position: 'right', grid: { drawOnChartArea: false }, title: { display: true, text: 'Downtime (Jam)', font: { size: 10 } } },
                        x: { grid: { display: false }, ticks: { maxRotation: 45, font: { size: 10 } } },
                    },
                },
            });
        }
    }

    function renderLineBarChart(oee) {
        const el = document.getElementById('oee-line-chart');
        if (!el || !window.Chart) return;
        const lines = oee.lines || [];

        if (lineBarChart) {
            lineBarChart.destroy();
            lineBarChart = null;
        }

        lineBarChart = new window.Chart(el.getContext('2d'), {
            type: 'bar',
            data: {
                labels: lines.map(l => l.line),
                datasets: [
                    {
                        label: 'OEE (%)',
                        data: lines.map(l => l.oee),
                        backgroundColor: lines.map(l => (currentLine === 'ALL' || currentLine === l.line) ? l.grade.color : 'rgba(203, 213, 225, 0.55)'),
                        borderRadius: 5,
                    },
                    {
                        label: 'Target World Class (85%)',
                        type: 'line',
                        data: lines.map(() => 85),
                        borderColor: '#4e73df',
                        borderDash: [5, 5],
                        borderWidth: 2,
                        pointRadius: 0,
                        fill: false,
                    },
                ],
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                onClick: (_evt, elements) => {
                    if (elements.length > 0) {
                        const idx = elements[0].index;
                        const clickedLine = lines[idx]?.line;
                        if (clickedLine) {
                            window.selectOeeLine(currentLine === clickedLine ? 'ALL' : clickedLine);
                        }
                    }
                },
                plugins: { legend: { position: 'bottom', labels: { boxWidth: 12, font: { size: 10 } } } },
                scales: {
                    y: { beginAtZero: true, max: 100, ticks: { callback: v => v + '%' } },
                    x: { grid: { display: false } },
                },
            },
        });
    }

    function renderSummaries(daily) {
        const perfWrap = document.getElementById('oee-perf-factor-summary');
        if (perfWrap) {
            perfWrap.innerHTML = (daily.performance_factor_summary || []).map(pfs => `
                <div class="p-2 rounded-md border border-[#e3e6f0] bg-[#f8f9fc]">
                    <div class="text-[9.5px] font-bold text-slate-700 leading-tight truncate mb-1" title="${escHtml(pfs.label)}">${escHtml(pfs.label)}</div>
                    <div class="flex items-center justify-between gap-1">
                        <span class="text-sm font-extrabold font-mono text-slate-900">${fmt1(pfs.avg_score)}%</span>
                        <span class="px-1.5 py-0.5 rounded border text-[9px] font-bold ${escHtml(pfs.status.badge)}">${escHtml(pfs.status.label)}</span>
                    </div>
                    <div class="w-full bg-slate-200 h-1.5 rounded-full overflow-hidden mt-1.5">
                        <div class="h-full rounded-full" style="width: ${Math.min(100, pfs.avg_score)}%; background-color: ${escHtml(pfs.status.bar)}"></div>
                    </div>
                </div>
            `).join('');
        }

        const qcpcWrap = document.getElementById('oee-qcpc-summary');
        if (qcpcWrap) {
            qcpcWrap.innerHTML = (daily.qcpc_quality_summary || []).map(qs => `
                <div class="p-2 rounded-md border border-[#e3e6f0] bg-[#f8f9fc]">
                    <div class="text-[9.5px] font-bold text-slate-700 leading-tight truncate mb-1" title="${escHtml(qs.label)}">${escHtml(qs.label)}</div>
                    <div class="flex items-center justify-between gap-1">
                        <span class="text-sm font-extrabold font-mono text-slate-900">${fmt1(qs.avg_score)}%</span>
                        <span class="px-1.5 py-0.5 rounded border text-[9px] font-bold ${escHtml(qs.status.badge)}">${qs.oos} OOS</span>
                    </div>
                    <div class="w-full bg-slate-200 h-1.5 rounded-full overflow-hidden mt-1.5">
                        <div class="h-full rounded-full" style="width: ${Math.min(100, qs.avg_score)}%; background-color: ${escHtml(qs.status.bar)}"></div>
                    </div>
                    <div class="text-[9px] text-slate-500 mt-1 font-mono">${qs.ok}/${qs.total} cek sesuai QCPC</div>
                </div>
            `).join('');
        }

        const qcpcPill = document.getElementById('qcpc-overall-pill');
        if (qcpcPill) {
            qcpcPill.textContent = `Total: ${fmt1(daily.overall_qcpc_compliance_pct)}%`;
        }
    }

    function renderRecommendations(oee) {
        const daily = oee.daily_analytics;
        const sum = daily.summary;
        const weakQcpc = daily.weakest_qcpc_parameter;
        const recs = daily.line_recommendations || [];
        const grid = document.getElementById('oee-recommendations-grid');
        if (!grid) return;

        renderSummaries(daily);

        grid.className = 'p-4 grid grid-cols-1 ' + (recs.length === 1 ? 'lg:grid-cols-1' : 'lg:grid-cols-2') + ' gap-4';

        const sub = document.getElementById('rec-subtitle');
        if (sub) {
            sub.innerHTML = `Mengevaluasi <b>Forecast vs Kedatangan Material Customer vs Kemampuan Produksi</b> (6-Faktor Performance OEE) serta <b>Kepatuhan Parameter Proses QCPC</b> (Chemical, pH, Temperature, Ampere) untuk <b>${currentLine === 'ALL' ? 'seluruh 6 line' : 'Line ' + escHtml(currentLine)}</b> pada periode <b>${escHtml(daily.date_label)}</b>.`;
        }

        const badges = document.getElementById('rec-summary-badges');
        if (badges) {
            let bHtml = '';
            if (sum.critical_line) {
                bHtml += `<span class="px-2.5 py-1 rounded-md bg-rose-50 text-rose-700 border border-rose-200 font-bold">Fokus Utama: Line ${escHtml(sum.critical_line.line)} (OEE ${fmt1(sum.critical_line.oee)}% • ${escHtml(sum.critical_line.weakest)})</span>`;
            }
            if (weakQcpc) {
                bHtml += `<span class="px-2.5 py-1 rounded-md bg-amber-50 text-amber-800 border border-amber-200 font-bold">QCPC Terlemah: ${escHtml(weakQcpc.short)} (${fmt1(weakQcpc.avg_score)}%)</span>`;
            }
            bHtml += `<span class="px-2.5 py-1 rounded-md bg-emerald-50 text-emerald-700 border border-emerald-200 font-bold">Potensi Kenaikan OEE: +${fmt1(sum.avg_uplift_potential)}%</span>`;
            badges.innerHTML = bHtml;
        }

        grid.innerHTML = recs.map(rec => {
            const upliftBadge = rec.uplift_pct > 0
                ? `<span class="ml-1 px-1.5 py-0.5 rounded bg-emerald-100 text-emerald-800 text-[10px] font-mono font-bold" title="Proyeksi OEE jika saran dijalankan">→ ${fmt1(rec.projected_oee)}% (+${fmt1(rec.uplift_pct)}%)</span>`
                : '';

            const pfObj = rec.performance_factors || { factors: [], weakest_factor: null, composite_score: 0 };
            const weakPf = pfObj.weakest_factor;
            const perfProb = rec.performance_problem || pfObj.performance_problem || null;
            const tri = perfProb?.triangle || {};
            const qcpcRec = rec.quality_qcpc || null;

            const qcpcBadge = qcpcRec
                ? `<span class="px-2 py-0.5 rounded border text-[10px] font-bold ${escHtml(qcpcRec.status.badge)}">QCPC: ${fmt1(qcpcRec.overall_compliance_pct)}%</span>`
                : '';

            const perfProbHtml = perfProb ? `
                <div class="rounded-md border p-2.5 ${perfProb.code === 'CUSTOMER_MATERIAL_SLOW' ? 'bg-rose-50/60 border-rose-200' : 'bg-sky-50/50 border-sky-200'}">
                    <div class="flex flex-wrap items-center justify-between gap-1.5 mb-1.5">
                        <span class="text-[10px] font-extrabold uppercase tracking-wider text-slate-700">Diagnosa Performance (Forecast • Material Customer • Kemampuan)</span>
                        <span class="px-2 py-0.5 rounded border text-[9.5px] font-bold ${escHtml(perfProb.badge)}">${escHtml(perfProb.label)}</span>
                    </div>
                    <div class="grid grid-cols-3 gap-1.5 text-[10px] mb-1.5">
                        <div class="bg-white/90 rounded px-2 py-1 border border-slate-200">
                            <div class="text-slate-400 font-semibold">Forecast</div>
                            <div class="font-mono font-bold text-slate-800">${escHtml(tri.forecast_label || '-')}</div>
                        </div>
                        <div class="bg-white/90 rounded px-2 py-1 border border-slate-200">
                            <div class="text-slate-400 font-semibold">Material Customer</div>
                            <div class="font-mono font-bold ${(tri.customer_incoming_pct ?? 100) < 90 ? 'text-rose-700' : 'text-emerald-700'}">
                                ${fmt1(tri.customer_incoming_pct)}% (${tri.customer_slow_days ?? 0}/${tri.customer_days ?? 22} hr &lt;85%)
                            </div>
                        </div>
                        <div class="bg-white/90 rounded px-2 py-1 border border-slate-200">
                            <div class="text-slate-400 font-semibold">Kemampuan Line</div>
                            <div class="font-mono font-bold text-slate-800">~${fmtIntId(tri.capacity_dm_per_hour)} DM/j (Eff ${fmt0(tri.capacity_eff_pct)}%)</div>
                        </div>
                    </div>
                    <p class="text-[11px] text-slate-700 leading-snug">${escHtml(perfProb.summary)}</p>
                </div>
            ` : '';

            const factorsGridHtml = (pfObj.factors || []).map(pfItem => {
                const isWeak = weakPf && weakPf.key === pfItem.key;
                return `
                    <div class="p-2 rounded border ${isWeak ? 'bg-rose-50/50 border-rose-200' : 'bg-[#f8f9fc] border-[#e3e6f0]'}">
                        <div class="flex items-center justify-between gap-1">
                            <span class="text-[9.5px] font-bold text-slate-700 truncate" title="${escHtml(pfItem.label)}">${escHtml(pfItem.label)}</span>
                            <span class="px-1 py-0.5 rounded border text-[8.5px] font-bold ${escHtml(pfItem.status.badge)}">${fmt0(pfItem.score)}%</span>
                        </div>
                        <div class="w-full bg-slate-200 h-1 rounded-full overflow-hidden my-1">
                            <div class="h-full rounded-full" style="width: ${Math.min(100, pfItem.score)}%; background-color: ${escHtml(pfItem.status.bar)}"></div>
                        </div>
                        <div class="text-[10.5px] font-mono font-bold text-slate-800 leading-tight">${escHtml(pfItem.metric)}</div>
                        <div class="text-[9px] text-slate-500 leading-tight mt-0.5">${escHtml(pfItem.sub)}</div>
                    </div>
                `;
            }).join('');

            let qcpcHtml = '';
            if (qcpcRec) {
                const qParamsHtml = (qcpcRec.parameters || []).map(qp => {
                    const isWeakQ = qcpcRec.weakest_parameter && qcpcRec.weakest_parameter.key === qp.key;
                    const scoreColor = qp.score < 80 ? 'text-rose-700' : (qp.score < 92 ? 'text-amber-700' : 'text-emerald-700');
                    return `
                        <div class="p-1.5 rounded border bg-white ${isWeakQ ? 'border-rose-300' : 'border-amber-200/70'}">
                            <div class="flex items-center justify-between gap-1">
                                <span class="text-[9px] font-bold text-slate-700 truncate">${escHtml(qp.short)}</span>
                                <span class="text-[9.5px] font-mono font-extrabold ${scoreColor}">${fmt1(qp.score)}%</span>
                            </div>
                            <div class="w-full bg-slate-200 h-1 rounded-full overflow-hidden my-1">
                                <div class="h-full rounded-full" style="width: ${Math.min(100, qp.score)}%; background-color: ${escHtml(qp.status.bar)}"></div>
                            </div>
                            <div class="text-[9px] font-mono text-slate-600 leading-tight">${escHtml(qp.metric)}</div>
                        </div>
                    `;
                }).join('');

                const viols = qcpcRec.top_violations || [];
                const violTableHtml = viols.length > 0 ? `
                    <div class="overflow-x-auto bg-white rounded border border-amber-200/80">
                        <table class="w-full text-left border-collapse text-[10px]">
                            <thead>
                                <tr class="bg-amber-50 text-amber-900 font-bold border-b border-amber-200/80">
                                    <th class="py-1 px-2">Proses / Bak</th>
                                    <th class="py-1 px-2">Parameter QCPC</th>
                                    <th class="py-1 px-2">Standar</th>
                                    <th class="py-1 px-2">Aktual / OOS</th>
                                    <th class="py-1 px-2">Dampak Kualitas</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-slate-100 text-slate-700">
                                ${viols.map(v => `
                                    <tr>
                                        <td class="py-1 px-2 font-semibold">${escHtml(v.process)}</td>
                                        <td class="py-1 px-2 font-bold text-slate-800">${escHtml(v.parameter)}</td>
                                        <td class="py-1 px-2 font-mono text-slate-600">${escHtml(v.standard)}</td>
                                        <td class="py-1 px-2 font-mono font-bold text-rose-700">${escHtml(v.actual)} (${v.oos}/${v.total})</td>
                                        <td class="py-1 px-2 text-slate-600">${escHtml(v.impact)}</td>
                                    </tr>
                                `).join('')}
                            </tbody>
                        </table>
                    </div>
                ` : '';

                const stds = qcpcRec.qcpc_standards || [];
                const stdRefHtml = stds.length > 0 ? `
                    <details class="bg-white rounded border border-slate-200 text-[10px]">
                        <summary class="px-2.5 py-1.5 cursor-pointer font-bold text-[#4e73df] hover:bg-slate-50 select-none">
                            📋 Lihat Referensi Standar Kritis QCPC PZ6 (Form 4.2-1D-4 — Blue / Yellow / Black Cr³⁺)
                        </summary>
                        <div class="overflow-x-auto border-t border-slate-200">
                            <table class="w-full text-left border-collapse text-[9.5px]">
                                <thead>
                                    <tr class="bg-[#f8f9fc] text-slate-600 font-bold border-b border-slate-200">
                                        <th class="py-1 px-2">No</th>
                                        <th class="py-1 px-2">Proses (Volume)</th>
                                        <th class="py-1 px-2">Konsentrasi Chemical</th>
                                        <th class="py-1 px-2">Temp</th>
                                        <th class="py-1 px-2">pH / Arus / Waktu</th>
                                        <th class="py-1 px-2">Frekuensi</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-slate-100 text-slate-700">
                                    ${stds.map(st => `
                                        <tr>
                                            <td class="py-1 px-2 font-mono font-bold">${escHtml(st.no)}</td>
                                            <td class="py-1 px-2 font-semibold">${escHtml(st.process)}</td>
                                            <td class="py-1 px-2">${escHtml(st.chem)}</td>
                                            <td class="py-1 px-2 font-mono">${escHtml(st.temp)}</td>
                                            <td class="py-1 px-2">${escHtml(st.ph_amp)}</td>
                                            <td class="py-1 px-2 text-slate-500">${escHtml(st.freq)}</td>
                                        </tr>
                                    `).join('')}
                                </tbody>
                            </table>
                        </div>
                    </details>
                ` : '';

                qcpcHtml = `
                    <div class="space-y-2 rounded-md border border-amber-200 bg-amber-50/30 p-2.5">
                        <div class="flex flex-wrap items-center justify-between gap-1.5">
                            <span class="text-[10px] font-extrabold uppercase tracking-wider text-amber-800">Analisa Kualitas — Kepatuhan Parameter QCPC (${escHtml(rec.line)})</span>
                            <span class="px-2 py-0.5 rounded border text-[9.5px] font-mono font-bold ${escHtml(qcpcRec.status.badge)}">Kepatuhan Total: ${fmt1(qcpcRec.overall_compliance_pct)}%</span>
                        </div>
                        <div class="text-[9.5px] text-slate-500">Acuan: <b>${escHtml(qcpcRec.qcpc_reference_doc)}</b></div>
                        <div class="grid grid-cols-2 sm:grid-cols-4 gap-1.5">${qParamsHtml}</div>
                        ${violTableHtml}
                        ${stdRefHtml}
                    </div>
                `;
            }

            const actionsHtml = (rec.actions || []).map(act => `
                <div class="p-2.5 rounded-md border border-slate-200 bg-white hover:bg-[#f8f9fc] transition">
                    <div class="flex flex-wrap items-center justify-between gap-1.5 mb-1">
                        <div class="flex items-center gap-1.5">
                            <span class="px-1.5 py-0.5 rounded border text-[9.5px] font-bold ${escHtml(act.badge)}">${escHtml(act.pillar)}</span>
                            <span class="text-xs font-bold text-slate-800">${escHtml(act.title)}</span>
                        </div>
                        <span class="text-[10px] font-mono font-bold text-emerald-700 bg-emerald-50 px-1.5 py-0.5 rounded">${escHtml(act.impact)}</span>
                    </div>
                    <p class="text-[11px] text-slate-600 leading-snug">${escHtml(act.detail)}</p>
                    <div class="text-[10px] text-slate-400 mt-1">PIC Rekomendasi: <b class="text-slate-600">${escHtml(act.owner)}</b></div>
                </div>
            `).join('');

            const filterUrl = `${boot.registerUrl}?line=${encodeURIComponent(rec.line)}&date_from=${encodeURIComponent(daily.date_from)}&date_to=${encodeURIComponent(daily.date_to)}`;

            return `
                <div class="bg-white rounded-lg border border-[#e3e6f0] border-l-4 ${escHtml(rec.border_class)} p-4 shadow-2xs flex flex-col justify-between gap-3">
                    <div class="space-y-3">
                        <div class="flex flex-wrap items-center justify-between gap-2">
                            <div class="flex items-center gap-1.5 flex-wrap">
                                <span class="px-2.5 py-1 rounded bg-[#4e73df] text-white text-xs font-extrabold tracking-wide">LINE ${escHtml(rec.line)}</span>
                                <span class="px-2 py-0.5 rounded border text-[10px] font-bold ${escHtml(rec.priority_badge)}">${escHtml(rec.priority_label)}</span>
                                <span class="px-2 py-0.5 rounded bg-slate-100 text-slate-700 border border-slate-200 text-[10px] font-bold">Bottleneck: ${escHtml(rec.weakest_pillar)}</span>
                                ${qcpcBadge}
                            </div>
                            <div class="text-right">
                                <span class="text-lg font-extrabold font-mono text-slate-800">${fmt1(rec.oee)}%</span>
                                ${upliftBadge}
                            </div>
                        </div>

                        <div class="grid grid-cols-3 gap-2 text-[11px]">
                            <div class="p-2 rounded border ${rec.weakest_pillar === 'Availability' ? 'bg-rose-50/70 border-rose-200' : 'bg-[#f8f9fc] border-[#e3e6f0]'}">
                                <div class="text-[10px] font-semibold text-slate-500">Availability</div>
                                <div class="font-mono font-extrabold text-slate-800">${fmt1(rec.availability)}%</div>
                                <div class="text-[9.5px] text-slate-500">Down: ${rec.spp_stats.total_downtime_hours}j</div>
                            </div>
                            <div class="p-2 rounded border ${rec.weakest_pillar === 'Performance' ? 'bg-sky-50/70 border-sky-200' : 'bg-[#f8f9fc] border-[#e3e6f0]'}">
                                <div class="text-[10px] font-semibold text-slate-500">Performance</div>
                                <div class="font-mono font-extrabold text-slate-800">${fmt1(rec.performance)}%</div>
                                <div class="text-[9.5px] text-slate-500">${rec.opac_stats.prod_actual ?? '-'}/${rec.opac_stats.prod_target ?? '-'} DM2</div>
                            </div>
                            <div class="p-2 rounded border ${rec.weakest_pillar === 'Quality' ? 'bg-amber-50/70 border-amber-200' : 'bg-[#f8f9fc] border-[#e3e6f0]'}">
                                <div class="text-[10px] font-semibold text-slate-500">Quality</div>
                                <div class="font-mono font-extrabold text-slate-800">${fmt2(rec.quality)}%</div>
                                <div class="text-[9.5px] text-slate-500">NG: ${rec.opac_stats.ng_actual !== null ? rec.opac_stats.ng_actual + '%' : '-'} (Tgt ${rec.opac_stats.ng_target ?? '-'}%)</div>
                            </div>
                        </div>

                        ${perfProbHtml}

                        <div class="space-y-1.5">
                            <div class="flex items-center justify-between text-[10px] font-bold uppercase tracking-wider text-slate-500">
                                <span>Analisa 6 Faktor Performance OEE — Line ${escHtml(rec.line)}</span>
                                <span class="font-mono text-[#36b9cc]">Skor Komposit: ${fmt1(pfObj.composite_score)}%</span>
                            </div>
                            <div class="grid grid-cols-2 sm:grid-cols-3 gap-2">
                                ${factorsGridHtml}
                            </div>
                        </div>

                        ${qcpcHtml}

                        <p class="text-[11.5px] text-slate-600 bg-slate-50 border border-slate-200 rounded p-2.5 leading-relaxed">${escHtml(rec.diagnosis)}</p>

                        <div class="space-y-2">
                            <div class="text-[10.5px] font-bold uppercase tracking-wider text-slate-500">Rekomendasi Aksi Perbaikan:</div>
                            ${actionsHtml}
                        </div>
                    </div>

                    <div class="pt-2 border-t border-slate-100 flex items-center justify-between gap-2 text-[11px]">
                        <span class="text-slate-500">SPP Filter: <b>${rec.spp_stats.total}</b> (${rec.spp_stats.overdue} overdue)</span>
                        <div class="flex items-center gap-2">
                            <button type="button" onclick="selectOeeLine('${escHtml(rec.line)}')" class="text-[#4e73df] hover:underline font-bold">Fokus Grafik ${escHtml(rec.line)}</button>
                            <span class="text-slate-300">|</span>
                            <a href="${filterUrl}" class="text-[#1cc88a] hover:underline font-bold">Lihat SPP ${escHtml(rec.line)} →</a>
                        </div>
                    </div>
                </div>
            `;
        }).join('');
    }

    function updateUiState(oee) {
        currentOee = oee;
        currentLine = oee.line_filter || 'ALL';
        const ov = oee.overall;
        const daily = oee.daily_analytics;
        const sum = daily.summary;
        const weakPlant = daily.weakest_performance_factor;
        const weakQcpc = daily.weakest_qcpc_parameter;

        // Top KPI cards
        document.getElementById('oee-val-overall').textContent = fmt1(ov.oee) + '%';
        document.getElementById('oee-bar-overall').style.width = Math.min(100, ov.oee) + '%';
        document.getElementById('oee-bar-overall').style.backgroundColor = ov.grade.color;
        document.getElementById('oee-sub-overall').innerHTML = `Rata-rata Harian: <b>${fmt1(sum.avg_oee)}%</b> (${daily.days_count} hari)`;

        document.getElementById('oee-val-avail').textContent = fmt1(ov.availability) + '%';
        document.getElementById('oee-bar-avail').style.width = Math.min(100, ov.availability) + '%';
        document.getElementById('oee-sub-avail').innerHTML = `Downtime Filter: <b>${sum.total_downtime_hours} Jam</b> • ${sum.total_spp} SPP`;

        document.getElementById('oee-val-perf').textContent = fmt1(ov.performance) + '%';
        document.getElementById('oee-bar-perf').style.width = Math.min(100, ov.performance) + '%';
        const subPerf = document.getElementById('oee-sub-perf');
        if (subPerf && weakPlant) {
            subPerf.innerHTML = `Faktor Terlemah: <b class="text-slate-700">${escHtml(weakPlant.short)} (${fmt1(weakPlant.avg_score)}%)</b>`;
        }

        document.getElementById('oee-val-qual').textContent = fmt2(ov.quality) + '%';
        document.getElementById('oee-bar-qual').style.width = Math.min(100, ov.quality) + '%';
        const subQual = document.getElementById('oee-sub-qual');
        if (subQual) {
            subQual.innerHTML = `Kepatuhan QCPC: <b class="text-slate-700">${fmt1(daily.overall_qcpc_compliance_pct)}%</b>` +
                (weakQcpc ? ` • Terlemah: <b class="text-rose-700">${escHtml(weakQcpc.short)} (${fmt1(weakQcpc.avg_score)}%)</b>` : '');
        }

        const hdrGrade = document.getElementById('oee-header-grade');
        hdrGrade.className = 'px-2 py-0.5 rounded border text-[10px] font-bold ' + ov.grade.badge;
        hdrGrade.textContent = `${ov.grade.label} (Target World Class ≥ 85%)`;

        document.getElementById('oee-scope-pill').textContent = `Scope: ${currentLine === 'ALL' ? 'Semua 6 Line' : 'Line ' + currentLine} • ${daily.date_label}`;
        document.getElementById('oee-daily-range-info').innerHTML = `Periode: <b class="text-slate-700">${escHtml(daily.date_label)}</b> (${daily.days_count} hari)`;
        document.getElementById('daily-quick-stats').innerHTML = `Total SPP: <b>${sum.total_spp}</b> • Selesai: <b class="text-[#1cc88a]">${sum.completed_spp}</b> • Overdue: <b class="text-[#e74a3b]">${sum.overdue_spp}</b> • Downtime: <b>${sum.total_downtime_hours} Jam</b>`;

        document.getElementById('oee-date-from').value = daily.date_from;
        document.getElementById('oee-date-to').value = daily.date_to;

        // Update active line pills & table row highlight
        document.querySelectorAll('.oee-line-pill').forEach(btn => {
            const isActive = btn.dataset.line === currentLine;
            btn.className = 'oee-line-pill px-2.5 py-1 rounded-md text-[11px] font-bold border transition ' + (
                isActive
                    ? 'bg-[#4e73df] text-white border-[#4e73df]'
                    : 'bg-white text-slate-600 border-[#d1d3e2] hover:border-[#4e73df] hover:text-[#4e73df]'
            );
        });
        document.querySelectorAll('#oee-lines-summary-body tr').forEach(tr => {
            tr.className = 'cursor-pointer transition ' + (tr.dataset.rowLine === currentLine ? 'bg-blue-50/80' : 'hover:bg-[#f8f9fc]');
        });

        renderLineBarChart(oee);
        renderDailyChart(daily, currentMode);
        renderRecommendations(oee);
        loadTableApi(activeTableApiKey);
    }

    let activeTableApiKey = 'customer-incoming';

    function formatApiCell(val, fmt) {
        if (val === null || val === undefined || val === '') return '-';
        if (fmt === 'int') return fmtIntId(val);
        if (fmt === 'dec1') return fmt1(val);
        if (fmt === 'dec2') return fmt2(val);
        if (fmt === 'pct') return fmt1(val) + '%';
        if (fmt === 'pct2') return fmt2(val) + '%';
        return escHtml(val);
    }

    function formatSummaryLabel(key) {
        return String(key).replace(/_/g, ' ').replace(/\b\w/g, c => c.toUpperCase());
    }

    async function loadTableApi(apiKey) {
        activeTableApiKey = apiKey || 'customer-incoming';
        const meta = (boot.tableApis || []).find(t => t.key === activeTableApiKey);
        if (!meta) return;

        // Highlight active tab
        document.querySelectorAll('.table-api-tab-btn').forEach(btn => {
            const active = btn.dataset.tableApi === activeTableApiKey;
            btn.className = 'table-api-tab-btn px-2.5 py-1.5 rounded-md text-[11px] font-bold border flex items-center gap-1.5 transition ' + (
                active
                    ? 'bg-[#4e73df] text-white border-[#4e73df]'
                    : 'bg-[#f8f9fc] text-slate-600 border-[#d1d3e2] hover:border-[#4e73df] hover:text-[#4e73df]'
            );
        });

        const params = new URLSearchParams();
        params.set('year', currentOee.year || 2026);
        const monthSel = document.getElementById('oee-month-select');
        params.set('month', (monthSel && monthSel.value) ? monthSel.value : (currentOee.month || 11));
        params.set('line', currentLine || 'ALL');
        const df = document.getElementById('oee-date-from')?.value || '';
        const dt = document.getElementById('oee-date-to')?.value || '';
        if (df) params.set('date_from', df);
        if (dt) params.set('date_to', dt);

        const fullUrl = `${meta.url}?${params.toString()}`;
        const rawLink = document.getElementById('table-api-raw-link');
        if (rawLink) rawLink.href = fullUrl;

        const pathEl = document.getElementById('table-api-endpoint-path');
        if (pathEl) pathEl.textContent = `GET /api/v1/epindo/${activeTableApiKey}?${params.toString()}`;

        const recWrap = document.getElementById('table-api-records');
        if (recWrap) recWrap.innerHTML = '<div class="text-xs text-slate-400 py-4 text-center animate-pulse">Memuat data dari API tabel...</div>';

        try {
            const resp = await fetch(fullUrl, {
                headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
            });
            if (!resp.ok) throw new Error('HTTP ' + resp.status);
            const payload = await resp.json();
            if (!payload.ok) throw new Error('API Error');

            const titleEl = document.getElementById('table-api-title');
            if (titleEl) titleEl.textContent = payload.title || meta.label;

            const tblEl = document.getElementById('table-api-tables');
            if (tblEl) {
                tblEl.innerHTML = (payload.source_tables || []).map(t => `<span class="px-1.5 py-0.5 rounded bg-slate-100 border border-slate-200 text-slate-600 mr-1">${escHtml(t)}</span>`).join('');
            }

            const srcBadge = document.getElementById('table-api-source-badge');
            if (srcBadge) {
                const isLive = payload.data_source === 'epindo_master_live';
                srcBadge.className = 'ml-1 px-2 py-0.5 rounded border text-[10px] font-mono font-bold ' + (
                    isLive ? 'bg-emerald-50 text-emerald-700 border-emerald-200' : 'bg-blue-50 text-[#4e73df] border-blue-200'
                );
                srcBadge.textContent = isLive ? 'Live project_epindo' : 'Synced Local DB';
            }

            const sumWrap = document.getElementById('table-api-summary');
            if (sumWrap) {
                const entries = Object.entries(payload.summary || {});
                sumWrap.innerHTML = entries.map(([k, v]) => `
                    <div class="p-2 rounded bg-[#f8f9fc] border border-[#e3e6f0]">
                        <div class="text-[9.5px] font-semibold text-slate-500 truncate">${escHtml(formatSummaryLabel(k))}</div>
                        <div class="text-sm font-extrabold font-mono text-slate-800">${typeof v === 'number' ? (k.includes('pct') ? fmt1(v) + '%' : fmtIntId(v)) : escHtml(v)}</div>
                    </div>
                `).join('');
            }

            if (recWrap) {
                const cols = payload.columns || [];
                const rows = payload.records || [];
                if (rows.length === 0) {
                    recWrap.innerHTML = '<div class="text-xs text-slate-400 py-4 text-center">Belum ada record untuk filter ini.</div>';
                } else {
                    recWrap.innerHTML = `
                        <table class="w-full text-left border-collapse text-xs border border-[#e3e6f0]">
                            <thead>
                                <tr class="bg-[#f8f9fc] text-slate-600 font-bold border-b border-[#e3e6f0]">
                                    ${cols.map(c => `<th class="py-2 px-2.5 border-r border-[#e3e6f0] last:border-r-0">${escHtml(c.label)}</th>`).join('')}
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-[#e3e6f0] text-slate-700">
                                ${rows.map(r => `
                                    <tr class="hover:bg-[#f8f9fc]">
                                        ${cols.map((c, ci) => `<td class="py-1.5 px-2.5 border-r border-[#e3e6f0] last:border-r-0 ${ci === 0 ? 'font-bold text-[#4e73df]' : (c.format ? 'font-mono' : '')}">${formatApiCell(r[c.key], c.format)}</td>`).join('')}
                                    </tr>
                                `).join('')}
                            </tbody>
                        </table>
                    `;
                }
            }

            const violWrap = document.getElementById('table-api-violations');
            if (violWrap) {
                const viols = payload.violations || [];
                if (viols.length > 0) {
                    violWrap.classList.remove('hidden');
                    violWrap.innerHTML = `
                        <div class="text-[10.5px] font-bold uppercase tracking-wider text-rose-700 mb-1.5">Detail Parameter Out-of-Spec (OOS) dari API:</div>
                        <div class="overflow-x-auto">
                            <table class="w-full text-left border-collapse text-[11px] border border-rose-200">
                                <thead>
                                    <tr class="bg-rose-50 text-rose-900 font-bold border-b border-rose-200">
                                        <th class="py-1.5 px-2">Line</th>
                                        <th class="py-1.5 px-2">Proses</th>
                                        <th class="py-1.5 px-2">Parameter</th>
                                        <th class="py-1.5 px-2">Standar QCPC</th>
                                        <th class="py-1.5 px-2">Aktual / OOS</th>
                                        <th class="py-1.5 px-2">Dampak</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-rose-100 text-slate-700">
                                    ${viols.map(v => `
                                        <tr>
                                            <td class="py-1 px-2 font-bold text-[#4e73df]">${escHtml(v.line || '-')}</td>
                                            <td class="py-1 px-2">${escHtml(v.process || '-')}</td>
                                            <td class="py-1 px-2 font-bold">${escHtml(v.parameter || '-')}</td>
                                            <td class="py-1 px-2 font-mono">${escHtml(v.standard || '-')}</td>
                                            <td class="py-1 px-2 font-mono font-bold text-rose-700">${escHtml(v.actual || '-')} (${v.oos ?? 0}/${v.total ?? 0})</td>
                                            <td class="py-1 px-2 text-slate-600">${escHtml(v.impact || '-')}</td>
                                        </tr>
                                    `).join('')}
                                </tbody>
                            </table>
                        </div>
                    `;
                } else {
                    violWrap.classList.add('hidden');
                    violWrap.innerHTML = '';
                }
            }
        } catch (err) {
            if (recWrap) recWrap.innerHTML = `<div class="text-xs text-rose-600 py-3">Gagal memuat API tabel: ${escHtml(err.message)}</div>`;
        }
    }

    async function fetchFilteredAnalytics(line, dateFrom, dateTo) {
        const badge = document.getElementById('daily-loading-badge');
        if (badge) badge.classList.remove('hidden');

        try {
            const params = new URLSearchParams();
            params.set('line', line || 'ALL');
            if (dateFrom) params.set('date_from', dateFrom);
            if (dateTo) params.set('date_to', dateTo);
            const monthSel = document.getElementById('oee-month-select');
            if (monthSel && monthSel.value) params.set('oee_month', monthSel.value);

            const resp = await fetch(`${boot.endpoint}?${params.toString()}`, {
                headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
            });
            if (!resp.ok) throw new Error('HTTP ' + resp.status);
            const data = await resp.json();
            if (data.ok && data.oee) {
                updateUiState(data.oee);
            }
        } catch (err) {
            console.error('Gagal memuat analitik OEE harian:', err);
        } finally {
            if (badge) badge.classList.add('hidden');
        }
    }

    window.selectOeeLine = function (line) {
        const df = document.getElementById('oee-date-from')?.value || '';
        const dt = document.getElementById('oee-date-to')?.value || '';
        fetchFilteredAnalytics(line, df, dt);
    };

    window.getEpindoActiveContext = function () {
        const monthSel = document.getElementById('oee-month-select');
        return {
            year: currentOee?.year || 2026,
            month: (monthSel && monthSel.value) ? parseInt(monthSel.value, 10) : (currentOee?.month || 11),
            line: currentLine || 'ALL',
            date_from: document.getElementById('oee-date-from')?.value || currentOee?.daily_analytics?.date_from || '',
            date_to: document.getElementById('oee-date-to')?.value || currentOee?.daily_analytics?.date_to || '',
        };
    };

    document.addEventListener('DOMContentLoaded', () => {
        renderLineBarChart(currentOee);
        renderDailyChart(currentOee.daily_analytics, currentMode);
        loadTableApi(activeTableApiKey);

        document.querySelectorAll('.table-api-tab-btn').forEach(btn => {
            btn.addEventListener('click', () => loadTableApi(btn.dataset.tableApi));
        });

        document.querySelectorAll('.oee-line-pill').forEach(btn => {
            btn.addEventListener('click', () => window.selectOeeLine(btn.dataset.line));
        });

        document.querySelectorAll('.daily-mode-btn').forEach(btn => {
            btn.addEventListener('click', () => {
                currentMode = btn.dataset.chartMode;
                document.querySelectorAll('.daily-mode-btn').forEach(b => {
                    b.className = 'daily-mode-btn px-3 py-1 rounded transition ' + (
                        b.dataset.chartMode === currentMode
                            ? 'bg-[#4e73df] text-white'
                            : 'text-slate-600 hover:text-[#4e73df]'
                    );
                });
                renderDailyChart(currentOee.daily_analytics, currentMode);
            });
        });

        document.getElementById('oee-apply-daily-btn')?.addEventListener('click', () => {
            const df = document.getElementById('oee-date-from').value;
            const dt = document.getElementById('oee-date-to').value;
            fetchFilteredAnalytics(currentLine, df, dt);
        });

        document.getElementById('oee-sync-register-btn')?.addEventListener('click', () => {
            const df = document.getElementById('oee-date-from').value;
            const dt = document.getElementById('oee-date-to').value;
            const params = new URLSearchParams();
            if (currentLine && currentLine !== 'ALL') params.set('line', currentLine);
            if (df) params.set('date_from', df);
            if (dt) params.set('date_to', dt);
            const monthSel = document.getElementById('oee-month-select');
            if (monthSel && monthSel.value) params.set('oee_month', monthSel.value);
            window.location.href = `${boot.registerUrl}?${params.toString()}`;
        });

        document.querySelectorAll('.oee-preset-btn').forEach(btn => {
            btn.addEventListener('click', () => {
                const endInput = document.getElementById('oee-date-to');
                const endDate = endInput.value ? new Date(endInput.value + 'T00:00:00') : new Date();
                let startDate = new Date(endDate);
                const preset = btn.dataset.preset;
                if (preset === 'month') {
                    startDate = new Date(endDate.getFullYear(), endDate.getMonth(), 1);
                } else {
                    const days = parseInt(preset, 10) || 14;
                    startDate.setDate(endDate.getDate() - (days - 1));
                }
                const fmtIso = (d) => `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, '0')}-${String(d.getDate()).padStart(2, '0')}`;
                const df = fmtIso(startDate);
                const dt = fmtIso(endDate);
                document.getElementById('oee-date-from').value = df;
                document.getElementById('oee-date-to').value = dt;
                fetchFilteredAnalytics(currentLine, df, dt);
            });
        });
    });
})();
</script>
@endpush
