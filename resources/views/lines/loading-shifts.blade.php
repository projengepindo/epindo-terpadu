@extends('layouts.erp')

@section('title', ($uninspected ? 'Loading Belum Diinspeksi' : 'Data Shift Loading').' — Line '.$profile['display'].' | EPINDO')

@section('content')
@php
    $monthsList = [
        1 => 'January', 2 => 'February', 3 => 'March', 4 => 'April',
        5 => 'May', 6 => 'June', 7 => 'July', 8 => 'August',
        9 => 'September', 10 => 'October', 11 => 'November', 12 => 'December',
    ];
    $totLoadDm = (float) $shifts->sum('hasil_loading_dm');
    $totHgr = (float) $shifts->sum('hasil_loading_hanger');
    $totInspDm = (float) $shifts->sum('inspeksi_total_dm');
    $avgNg = $shifts->count() > 0 ? round((float) $shifts->avg('ng_pct'), 2) : 0.0;
@endphp

<div class="space-y-4">
    {{-- Top Navigation & 6-Line Switcher --}}
    <div class="bg-white rounded-xl border border-[#e3e6f0] shadow-2xs px-4 py-3 flex flex-wrap items-center justify-between gap-3">
        <div class="flex items-center gap-2 flex-wrap">
            <a href="{{ route('manager.home-spv', ['month' => $month]) }}"
                class="px-2.5 py-1.5 rounded-lg bg-[#f8f9fc] hover:bg-blue-50 text-[#4e73df] border border-[#d1d3e2] text-xs font-bold flex items-center gap-1 transition">
                <i data-lucide="arrow-left" class="w-3.5 h-3.5"></i> Portal Manager
            </a>
            <span class="text-slate-300">|</span>
            <span class="text-[11px] font-bold text-slate-500">Data Shift Loading Line:</span>
            @foreach($allLines as $lCode => $lProf)
                <a href="{{ route('loading.shifts', ['line' => $lProf['slug'], 'month' => $month, 'year' => $year, 'uninspected' => $uninspected ? 1 : 0]) }}"
                    class="px-2.5 py-1 rounded-md text-xs font-extrabold border transition {{ $lCode === $profile['code'] ? 'bg-[#4e73df] text-white border-[#4e73df] shadow-xs' : 'bg-white text-slate-600 border-[#d1d3e2] hover:border-[#4e73df] hover:text-[#4e73df]' }}">
                    {{ $lProf['display'] }}
                </a>
            @endforeach
        </div>

        <div class="inline-flex rounded-lg border border-[#d1d3e2] bg-[#f8f9fc] p-0.5 text-xs font-bold">
            <a href="{{ route('loading.shifts', ['line' => $profile['slug'], 'month' => $month, 'year' => $year]) }}"
                class="px-3 py-1 rounded-md transition {{ ! $uninspected ? 'bg-[#4e73df] text-white' : 'text-slate-600 hover:text-[#4e73df]' }}">
                Semua Shift
            </a>
            <a href="{{ route('loading.shifts', ['line' => $profile['slug'], 'month' => $month, 'year' => $year, 'uninspected' => 1]) }}"
                class="px-3 py-1 rounded-md transition {{ $uninspected ? 'bg-amber-500 text-white' : 'text-slate-600 hover:text-amber-600' }}">
                Belum Diinspeksi
            </a>
        </div>
    </div>

    <div class="flex flex-col sm:flex-row gap-4 items-start">
        @include('lines._sidebar', [
            'profile' => $profile,
            'modules' => $modules,
            'activeMenuKey' => $uninspected ? 'loading-uninspected' : 'loading',
            'month' => $month,
            'year' => $year,
        ])

        <div class="flex-1 min-w-0 w-full space-y-4">
            {{-- Filter Card (Matching Screenshot 2: Data bulan + Tahun + Green Tampilkan) --}}
            <form method="GET" action="{{ route('loading.shifts', ['line' => $profile['slug']]) }}" class="bg-white rounded-xl border border-[#e3e6f0] p-4 shadow-2xs space-y-3">
                @if($uninspected)
                    <input type="hidden" name="uninspected" value="1">
                @endif
                <div class="grid grid-cols-1 sm:grid-cols-12 gap-3 items-end">
                    <div class="sm:col-span-8">
                        <label class="block text-xs font-semibold text-slate-500 mb-1">Data bulan</label>
                        <select name="month" class="w-full px-3 py-2 bg-white border border-[#d1d3e2] rounded-lg text-xs font-semibold text-slate-700 focus:outline-none focus:border-[#4e73df]">
                            @foreach($monthsList as $mNum => $mLabel)
                                <option value="{{ $mNum }}" @selected($month === $mNum)>{{ $mLabel }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="sm:col-span-4">
                        <label class="block text-xs font-semibold text-slate-500 mb-1">Tahun</label>
                        <select name="year" class="w-full px-3 py-2 bg-white border border-[#d1d3e2] rounded-lg text-xs font-semibold text-slate-700 focus:outline-none focus:border-[#4e73df]">
                            @foreach([2025, 2026, 2027] as $yr)
                                <option value="{{ $yr }}" @selected($year === $yr)>{{ $yr }}</option>
                            @endforeach
                        </select>
                    </div>
                </div>
                <div>
                    <button type="submit" class="px-4 py-2 btn-epindo-green rounded-lg text-xs font-extrabold inline-flex items-center gap-1.5 shadow-xs">
                        <i data-lucide="search" class="w-3.5 h-3.5"></i> Tampilkan
                    </button>
                </div>
            </form>

            {{-- Summary KPI Strip --}}
            <div class="grid grid-cols-2 lg:grid-cols-4 gap-3">
                <div class="bg-white rounded-xl border border-[#e3e6f0] border-l-4 border-l-[#4e73df] p-3.5">
                    <div class="text-[10px] font-bold uppercase text-slate-400">Total Shift ({{ $monthsList[$month] }})</div>
                    <div class="text-xl font-extrabold font-mono text-slate-800 mt-0.5">{{ $shifts->count() }} Shift</div>
                </div>
                <div class="bg-white rounded-xl border border-[#e3e6f0] border-l-4 border-l-[#36b9cc] p-3.5">
                    <div class="text-[10px] font-bold uppercase text-slate-400">Total Loading (DM)</div>
                    <div class="text-xl font-extrabold font-mono text-slate-800 mt-0.5">{{ number_format($totLoadDm, 2, ',', '.') }}</div>
                </div>
                <div class="bg-white rounded-xl border border-[#e3e6f0] border-l-4 border-l-[#1cc88a] p-3.5">
                    <div class="text-[10px] font-bold uppercase text-slate-400">Total Loading (HGR)</div>
                    <div class="text-xl font-extrabold font-mono text-slate-800 mt-0.5">{{ number_format($totHgr, 2, ',', '.') }}</div>
                </div>
                <div class="bg-white rounded-xl border border-[#e3e6f0] border-l-4 border-l-[#f6c23e] p-3.5">
                    <div class="text-[10px] font-bold uppercase text-slate-400">Inspeksi (DM) / Avg NG</div>
                    <div class="text-xl font-extrabold font-mono text-slate-800 mt-0.5">{{ number_format($totInspDm, 0, ',', '.') }} <span class="text-xs text-rose-600">({{ number_format($avgNg, 2, ',', '.') }}%)</span></div>
                </div>
            </div>

            @if($uninspected)
                {{-- 2 Grafik Part Belum Diinspeksi (Target = 0): 12 Bulan Terakhir & Harian Bulan Berjalan --}}
                @php
                    $uninspected12Months = $uninspected12Months ?? [];
                    $uninspectedDaily = $uninspectedDaily ?? [];
                    $uninspectedDaysOverTarget = $uninspectedDaysOverTarget ?? 0;
                    $isBarrelLine = strtoupper($profile['code'] ?? ($profile['display'] ?? '')) === 'PBR';
                    $uninspUnit = $isBarrelLine ? 'Barel' : 'Item';
                    $uninspCarrierLabel = $isBarrelLine ? 'ID Barel' : 'ID Hanger';
                @endphp
                <div class="grid grid-cols-1 xl:grid-cols-2 gap-4">
                    {{-- Grafik 1: Part Belum Diinspeksi 12 Bulan Terakhir --}}
                    <div class="bg-white rounded-xl border border-[#e3e6f0] p-4 shadow-2xs space-y-3">
                        <div class="flex flex-wrap items-center justify-between gap-2">
                            <div>
                                <h3 class="text-xs font-extrabold text-[#4e73df]">1. Grafik Part Belum Diinspeksi 12 Bulan Terakhir ({{ $profile['display'] }})</h3>
                                <p class="text-[11px] text-slate-500">Jumlah {{ strtolower($uninspUnit) }} part yang sudah di-loading namun belum diinspeksi vs Garis Target (<b>0</b>).</p>
                            </div>
                            <span class="px-2 py-0.5 rounded text-[10px] font-bold bg-rose-50 text-rose-700 border border-rose-200">
                                Target: 0 {{ $uninspUnit }}
                            </span>
                        </div>
                        <div class="h-[220px] relative">
                            <canvas id="uninspected-12m-chart"></canvas>
                        </div>
                        <div class="overflow-x-auto border border-[#e3e6f0] rounded-lg">
                            <table class="w-full text-[10px] border-collapse">
                                <thead>
                                    <tr class="bg-[#f8f9fc] text-slate-600 font-bold border-b border-[#e3e6f0]">
                                        <th class="py-1 px-1.5 text-left">12 Bln</th>
                                        @foreach($uninspected12Months as $um)
                                            <th class="py-1 px-1 text-right">{{ $um['label'] }}</th>
                                        @endforeach
                                    </tr>
                                </thead>
                                <tbody>
                                    <tr class="border-b border-[#e3e6f0]">
                                        <td class="py-1 px-1.5 font-bold text-rose-600">Target</td>
                                        @foreach($uninspected12Months as $um)
                                            <td class="py-1 px-1 text-right font-mono text-rose-600">0</td>
                                        @endforeach
                                    </tr>
                                    <tr class="border-b border-[#e3e6f0]">
                                        <td class="py-1 px-1.5 font-bold text-slate-800">Belum Insp. ({{ $uninspUnit }})</td>
                                        @foreach($uninspected12Months as $um)
                                            <td class="py-1 px-1 text-right font-mono font-bold {{ $um['count'] > 0 ? 'text-amber-700' : 'text-emerald-700' }}">{{ number_format($um['count'], 0, ',', '.') }}</td>
                                        @endforeach
                                    </tr>
                                    <tr class="bg-amber-50/50">
                                        <td class="py-1 px-1.5 font-extrabold text-amber-900">Qty (Pcs)</td>
                                        @foreach($uninspected12Months as $um)
                                            <td class="py-1 px-1 text-right font-mono font-bold text-amber-900">{{ number_format($um['qty'], 0, ',', '.') }}</td>
                                        @endforeach
                                    </tr>
                                </tbody>
                            </table>
                        </div>
                    </div>

                    {{-- Grafik 2: Part Belum Diinspeksi Harian Bulan Berjalan --}}
                    <div class="bg-white rounded-xl border border-[#e3e6f0] p-4 shadow-2xs space-y-3">
                        <div class="flex flex-wrap items-center justify-between gap-2">
                            <div>
                                <h3 class="text-xs font-extrabold text-[#4e73df]">2. Grafik Part Belum Diinspeksi Harian — {{ $monthsList[$month] }} {{ $year }}</h3>
                                <p class="text-[11px] text-slate-500">Jumlah {{ strtolower($uninspUnit) }} part belum diinspeksi per tanggal loading vs Target (<b>0</b>).</p>
                            </div>
                            <span class="px-2 py-0.5 rounded text-[10px] font-bold {{ $uninspectedDaysOverTarget > 0 ? 'bg-rose-100 text-rose-700' : 'bg-emerald-100 text-emerald-700' }}">
                                {{ $uninspectedDaysOverTarget }} Hari &gt; Target (0)
                            </span>
                        </div>
                        <div class="h-[220px] relative">
                            <canvas id="uninspected-daily-chart"></canvas>
                        </div>
                        <div class="text-[11px] text-slate-500 flex items-center justify-between">
                            <span>Batang oranye: Part Belum Diinspeksi ({{ $uninspUnit }}) • Garis merah putus-putus: Target (0)</span>
                        </div>
                    </div>
                </div>

                <script>
                    document.addEventListener('DOMContentLoaded', () => {
                        if (typeof Chart === 'undefined') return;
                        const uninspUnit = @json($uninspUnit);

                        const umRows = @json($uninspected12Months);
                        const uc1 = document.getElementById('uninspected-12m-chart');
                        if (uc1) {
                            new Chart(uc1.getContext('2d'), {
                                type: 'bar',
                                data: {
                                    labels: umRows.map(r => r.label),
                                    datasets: [
                                        { label: `Belum Diinspeksi (${uninspUnit})`, data: umRows.map(r => r.count), backgroundColor: 'rgba(246,194,62,0.75)', borderColor: '#f6c23e', borderWidth: 1.5, borderRadius: 4 },
                                        { type: 'line', label: 'Target (0)', data: umRows.map(r => r.target), borderColor: '#e74a3b', borderDash: [6, 4], borderWidth: 2, pointRadius: 0, fill: false }
                                    ]
                                },
                                options: {
                                    responsive: true,
                                    maintainAspectRatio: false,
                                    interaction: { mode: 'index', intersect: false },
                                    plugins: { legend: { position: 'bottom', labels: { boxWidth: 11, font: { size: 10.5 } } } },
                                    scales: {
                                        y: { beginAtZero: true, ticks: { precision: 0 }, title: { display: true, text: `Jumlah ${uninspUnit}`, font: { size: 10 } } }
                                    }
                                }
                            });
                        }

                        const udRows = @json($uninspectedDaily);
                        const uc2 = document.getElementById('uninspected-daily-chart');
                        if (uc2) {
                            new Chart(uc2.getContext('2d'), {
                                type: 'bar',
                                data: {
                                    labels: udRows.map(r => r.day),
                                    datasets: [
                                        { label: `Belum Diinspeksi (${uninspUnit})`, data: udRows.map(r => r.count), backgroundColor: 'rgba(231,74,59,0.72)', borderColor: '#e74a3b', borderWidth: 1.5, borderRadius: 3 },
                                        { type: 'line', label: 'Target (0)', data: udRows.map(r => r.target), borderColor: '#e74a3b', borderDash: [6, 4], borderWidth: 2, pointRadius: 0, fill: false }
                                    ]
                                },
                                options: {
                                    responsive: true,
                                    maintainAspectRatio: false,
                                    interaction: { mode: 'index', intersect: false },
                                    plugins: { legend: { position: 'bottom', labels: { boxWidth: 11, font: { size: 10.5 } } } },
                                    scales: {
                                        y: { beginAtZero: true, ticks: { precision: 0 }, title: { display: true, text: `Jumlah ${uninspUnit}`, font: { size: 10 } } }
                                    }
                                }
                            });
                        }
                    });
                </script>
            @else
            {{-- 2 Grafik Productivity: 12 Bulan Terakhir & Harian Bulan Berjalan + Nilai KPI --}}
            <div class="grid grid-cols-1 xl:grid-cols-2 gap-4">
                {{-- Grafik 1: Productivity 12 Bulan Terakhir --}}
                <div class="bg-white rounded-xl border border-[#e3e6f0] p-4 shadow-2xs space-y-3">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <div>
                            <h3 class="text-xs font-extrabold text-[#4e73df]">1. Grafik Productivity 12 Bulan Terakhir ({{ $profile['display'] }})</h3>
                            <p class="text-[11px] text-slate-500">Productivity Aktual (dm²/MH) vs Garis Target &amp; Nilai KPI ({{ $prdKpi?->code ?? 'PRD' }}, Bobot {{ number_format((float) ($prdKpi?->weight ?? 0), 2, ',', '.') }}%).</p>
                        </div>
                    </div>
                    <div class="h-[220px] relative">
                        <canvas id="prod-12m-chart"></canvas>
                    </div>
                    <div class="overflow-x-auto border border-[#e3e6f0] rounded-lg">
                        <table class="w-full text-[10px] border-collapse">
                            <thead>
                                <tr class="bg-[#f8f9fc] text-slate-600 font-bold border-b border-[#e3e6f0]">
                                    <th class="py-1 px-1.5 text-left">12 Bln</th>
                                    @foreach($prod12Months as $pm)
                                        <th class="py-1 px-1 text-right">{{ $pm['label'] }}</th>
                                    @endforeach
                                </tr>
                            </thead>
                            <tbody>
                                <tr class="border-b border-[#e3e6f0]">
                                    <td class="py-1 px-1.5 font-bold text-rose-600">Target</td>
                                    @foreach($prod12Months as $pm)
                                        <td class="py-1 px-1 text-right font-mono text-rose-600">{{ $pm['target'] !== null ? number_format($pm['target'], 0, ',', '.') : '-' }}</td>
                                    @endforeach
                                </tr>
                                <tr class="border-b border-[#e3e6f0]">
                                    <td class="py-1 px-1.5 font-bold text-slate-800">Aktual</td>
                                    @foreach($prod12Months as $pm)
                                        <td class="py-1 px-1 text-right font-mono font-bold">{{ $pm['actual'] !== null ? number_format($pm['actual'], 1, ',', '.') : '-' }}</td>
                                    @endforeach
                                </tr>
                                <tr class="bg-indigo-50/50">
                                    <td class="py-1 px-1.5 font-extrabold text-indigo-800">Nilai KPI</td>
                                    @foreach($prod12Months as $pm)
                                        <td class="py-1 px-1 text-right font-mono font-extrabold text-indigo-800">{{ $pm['score'] !== null ? number_format($pm['score'], 2, ',', '.') : '-' }}</td>
                                    @endforeach
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>

                {{-- Grafik 2: Productivity Harian Bulan Berjalan --}}
                <div class="bg-white rounded-xl border border-[#e3e6f0] p-4 shadow-2xs space-y-3">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <div>
                            <h3 class="text-xs font-extrabold text-[#4e73df]">2. Grafik Productivity Harian — {{ $monthsList[$month] }} {{ $year }}</h3>
                            <p class="text-[11px] text-slate-500">Productivity harian (dm²/MH berdasarkan jumlah orang per jam produksi aktif), garis target, serta Nilai KPI.</p>
                        </div>
                        <span class="px-2 py-0.5 rounded text-[10px] font-bold {{ count($missedDays) > 0 ? 'bg-rose-100 text-rose-700' : 'bg-emerald-100 text-emerald-700' }}">
                            {{ count($missedDays) }} Hari Tidak Tercapai
                        </span>
                    </div>
                    <div class="h-[220px] relative">
                        <canvas id="prod-daily-chart"></canvas>
                    </div>
                    <div class="text-[11px] text-slate-500 flex items-center justify-between">
                        <span>Garis biru: Productivity Harian (dm²/MH) • Garis merah putus-putus: Target • Garis hijau: Nilai KPI</span>
                    </div>
                </div>
            </div>

            {{-- Catatan Penyebab & Saran Hari Tidak Tercapai KPI --}}
            <div class="bg-amber-50/70 border border-amber-200 rounded-xl p-4 space-y-2.5">
                <div class="flex items-center justify-between">
                    <h3 class="text-xs font-extrabold text-amber-900 flex items-center gap-1.5">
                        <i data-lucide="alert-circle" class="w-4 h-4 text-amber-600"></i>
                        Catatan Penyebab &amp; Saran — Hari Tidak Tercapai KPI Productivity ({{ $monthsList[$month] }} {{ $year }})
                    </h3>
                </div>
                @if(empty($missedDays))
                    <p class="text-xs text-emerald-800 font-semibold">Seluruh hari produksi pada bulan {{ $monthsList[$month] }} {{ $year }} mencapai target KPI Productivity.</p>
                @else
                    <div class="overflow-x-auto bg-white rounded-lg border border-amber-200">
                        <table class="w-full text-left border-collapse text-xs">
                            <thead>
                                <tr class="bg-amber-100/70 text-amber-950 font-bold border-b border-amber-200">
                                    <th class="py-2 px-3">Tanggal</th>
                                    <th class="py-2 px-3 text-right">Aktual / Target</th>
                                    <th class="py-2 px-3 text-right">Ach / Nilai KPI</th>
                                    <th class="py-2 px-3">Analisa Penyebab</th>
                                    <th class="py-2 px-3">Saran Perbaikan</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-amber-100">
                                @foreach($missedDays as $md)
                                    <tr class="align-top">
                                        <td class="py-2 px-3 font-mono font-bold text-slate-800 whitespace-nowrap">{{ $md['date'] }}</td>
                                        <td class="py-2 px-3 text-right font-mono whitespace-nowrap">
                                            <span class="font-bold text-rose-600">{{ number_format($md['actual'], 1, ',', '.') }}</span>
                                            / {{ number_format($md['target'], 0, ',', '.') }}
                                        </td>
                                        <td class="py-2 px-3 text-right font-mono whitespace-nowrap">
                                            <span class="font-bold text-amber-700">{{ $md['ach_pct'] }}%</span>
                                            <div class="text-[10.5px] font-extrabold text-indigo-700">Nilai: {{ $md['score'] !== null ? number_format($md['score'], 2, ',', '.') : '-' }}</div>
                                        </td>
                                        <td class="py-2 px-3 text-slate-700">{{ $md['penyebab'] }}</td>
                                        <td class="py-2 px-3 text-emerald-800 font-medium">{{ $md['saran'] }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </div>

            <script>
                document.addEventListener('DOMContentLoaded', () => {
                    if (typeof Chart === 'undefined') return;

                    const mRows = @json($prod12Months);
                    const c1 = document.getElementById('prod-12m-chart');
                    if (c1) {
                        new Chart(c1.getContext('2d'), {
                            type: 'line',
                            data: {
                                labels: mRows.map(r => r.label),
                                datasets: [
                                    { label: 'Productivity (dm²/MH)', data: mRows.map(r => r.actual), borderColor: '#4e73df', backgroundColor: 'rgba(78,115,223,0.12)', borderWidth: 2.5, pointRadius: 4, tension: 0.25, fill: true, spanGaps: true, yAxisID: 'y' },
                                    { label: 'Target', data: mRows.map(r => r.target), borderColor: '#e74a3b', borderDash: [6, 4], borderWidth: 2, pointRadius: 2, fill: false, spanGaps: true, yAxisID: 'y' },
                                    { label: 'Nilai KPI', data: mRows.map(r => r.score), borderColor: '#1cc88a', borderWidth: 2, pointRadius: 3.5, tension: 0.2, fill: false, spanGaps: true, yAxisID: 'y1' }
                                ]
                            },
                            options: {
                                responsive: true,
                                maintainAspectRatio: false,
                                interaction: { mode: 'index', intersect: false },
                                plugins: { legend: { position: 'bottom', labels: { boxWidth: 11, font: { size: 10.5 } } } },
                                scales: {
                                    y: { type: 'linear', position: 'left', beginAtZero: true, title: { display: true, text: 'dm²/MH', font: { size: 10 } } },
                                    y1: { type: 'linear', position: 'right', beginAtZero: true, grid: { drawOnChartArea: false }, title: { display: true, text: 'Nilai KPI', font: { size: 10 } } }
                                }
                            }
                        });
                    }

                    const dRows = @json($prodDaily);
                    const c2 = document.getElementById('prod-daily-chart');
                    if (c2) {
                        new Chart(c2.getContext('2d'), {
                            type: 'line',
                            data: {
                                labels: dRows.map(r => r.day),
                                datasets: [
                                    { label: 'Productivity Harian', data: dRows.map(r => r.actual), borderColor: '#36b9cc', backgroundColor: 'rgba(54,185,204,0.12)', borderWidth: 2.5, pointRadius: 3.5, tension: 0.2, fill: true, spanGaps: true, yAxisID: 'y' },
                                    { label: 'Target', data: dRows.map(r => r.target), borderColor: '#e74a3b', borderDash: [6, 4], borderWidth: 2, pointRadius: 0, fill: false, spanGaps: true, yAxisID: 'y' },
                                    { label: 'Nilai KPI', data: dRows.map(r => r.score), borderColor: '#1cc88a', borderWidth: 2, pointRadius: 3, tension: 0.2, fill: false, spanGaps: true, yAxisID: 'y1' }
                                ]
                            },
                            options: {
                                responsive: true,
                                maintainAspectRatio: false,
                                interaction: { mode: 'index', intersect: false },
                                plugins: { legend: { position: 'bottom', labels: { boxWidth: 11, font: { size: 10.5 } } } },
                                scales: {
                                    y: { type: 'linear', position: 'left', beginAtZero: true, title: { display: true, text: 'dm²/MH', font: { size: 10 } } },
                                    y1: { type: 'linear', position: 'right', beginAtZero: true, grid: { drawOnChartArea: false }, title: { display: true, text: 'Nilai KPI', font: { size: 10 } } }
                                }
                            }
                        });
                    }
                });
            </script>
            @endif

            {{-- Data Part Belum Diinspeksi (Tampil saat ?uninspected=1) --}}
            @if($uninspected)
                @php $uninspectedParts = $uninspectedParts ?? collect(); @endphp
                <div class="bg-white rounded-xl border border-[#e3e6f0] shadow-2xs overflow-hidden">
                    <div class="px-5 py-3.5 bg-[#f8f9fc] border-b border-[#e3e6f0] flex flex-wrap items-center justify-between gap-2">
                        <h2 class="text-sm font-bold text-[#4e73df]">
                            Data Part yang Sudah di Loading dan Belum Diinspeksi Bulan {{ $monthsList[$month] }} ({{ $profile['display'] }})
                            <span class="ml-2 px-2 py-0.5 rounded bg-amber-100 text-amber-800 border border-amber-300 text-[10px] font-extrabold">{{ $uninspectedParts->count() }} Item</span>
                        </h2>
                        <div class="flex items-center gap-1.5 text-xs">
                            <button type="button" onclick="exportUninspectedCsv()" class="px-2.5 py-1 rounded border border-[#d1d3e2] bg-white hover:bg-slate-50 font-bold text-slate-700">Excel / CSV</button>
                            <button type="button" onclick="window.print()" class="px-2.5 py-1 rounded border border-[#d1d3e2] bg-white hover:bg-slate-50 font-bold text-slate-700">Print</button>
                        </div>
                    </div>

                    <div class="p-4 space-y-3">
                        <div class="flex flex-wrap items-center justify-between gap-3 text-xs">
                            <div class="flex items-center gap-1.5 text-slate-600">
                                <span>Show</span>
                                <select id="uninspected-page-size" class="px-2 py-1 border border-[#d1d3e2] rounded bg-white">
                                    <option value="25">25</option><option value="50">50</option><option value="100">100</option><option value="9999">All</option>
                                </select>
                                <span>entries</span>
                            </div>
                            <div class="flex items-center gap-2">
                                <label class="text-slate-600 font-semibold">Search:</label>
                                <input type="text" id="uninspected-search" value="{{ $search }}" placeholder="Cari customer / partname..."
                                    class="px-3 py-1.5 border border-[#d1d3e2] rounded-md text-xs focus:outline-none focus:border-[#4e73df]">
                            </div>
                        </div>

                        <div class="overflow-x-auto">
                            <table class="w-full text-left border-collapse text-xs border border-[#e3e6f0]" id="uninspected-parts-table">
                                <thead>
                                    <tr class="bg-[#f8f9fc] text-slate-600 font-bold border-b border-[#e3e6f0]">
                                        <th class="py-2.5 px-3 border-r border-[#e3e6f0]">No</th>
                                        <th class="py-2.5 px-3 border-r border-[#e3e6f0]">Cus Code</th>
                                        <th class="py-2.5 px-3 border-r border-[#e3e6f0]">Partname</th>
                                        <th class="py-2.5 px-3 border-r border-[#e3e6f0]">{{ $uninspCarrierLabel }}</th>
                                        <th class="py-2.5 px-3 border-r border-[#e3e6f0]">Tanggal Loading</th>
                                        <th class="py-2.5 px-3 border-r border-[#e3e6f0] text-right">Qty</th>
                                        <th class="py-2.5 px-3 text-right">Luas (dm²)</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-[#e3e6f0]">
                                    @forelse($uninspectedParts as $idx => $pt)
                                        @php
                                            $tglFmt = $pt->tgl_input_loading ? \Carbon\Carbon::parse($pt->tgl_input_loading)->format('d-m-Y') : '';
                                            $tglFull = trim($tglFmt.' '.($pt->jam_input_loading ?? ''));
                                        @endphp
                                        <tr class="uninspected-row hover:bg-amber-50/40" data-search="{{ strtolower(($pt->cus_code ?? '').' '.($pt->partname ?? '').' '.($pt->id_hanger ?? '').' '.$tglFull) }}">
                                            <td class="py-2 px-3 border-r border-[#e3e6f0] font-mono text-slate-500">{{ $idx + 1 }}</td>
                                            <td class="py-2 px-3 border-r border-[#e3e6f0] font-bold text-slate-800">{{ $pt->cus_code ?: '-' }}</td>
                                            <td class="py-2 px-3 border-r border-[#e3e6f0] font-semibold text-slate-800">{{ $pt->partname ?: '-' }}</td>
                                            <td class="py-2 px-3 border-r border-[#e3e6f0] font-mono">{{ $pt->id_hanger ?: '-' }}</td>
                                            <td class="py-2 px-3 border-r border-[#e3e6f0] font-mono whitespace-nowrap">{{ $tglFull ?: '-' }}</td>
                                            <td class="py-2 px-3 border-r border-[#e3e6f0] text-right font-mono font-bold">{{ number_format((float) ($pt->qty ?? 0), 0, ',', '.') }}</td>
                                            <td class="py-2 px-3 text-right font-mono">{{ number_format((float) ($pt->total_luas_permukaan ?? 0), 2, ',', '.') }}</td>
                                        </tr>
                                    @empty
                                        <tr>
                                            <td colspan="7" class="py-6 text-center text-slate-400">Seluruh part yang di-loading pada bulan {{ $monthsList[$month] }} {{ $year }} sudah diinspeksi.</td>
                                        </tr>
                                    @endforelse
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>

                <script>
                    (function () {
                        const searchEl = document.getElementById('uninspected-search');
                        const sizeEl = document.getElementById('uninspected-page-size');
                        const rows = Array.from(document.querySelectorAll('#uninspected-parts-table .uninspected-row'));
                        function applyFilter() {
                            const q = (searchEl?.value || '').toLowerCase().trim();
                            const limit = parseInt(sizeEl?.value || '25', 10);
                            let shown = 0;
                            rows.forEach(tr => {
                                const match = !q || (tr.dataset.search || '').includes(q);
                                if (match && shown < limit) {
                                    tr.style.display = '';
                                    shown++;
                                } else {
                                    tr.style.display = 'none';
                                }
                            });
                        }
                        searchEl?.addEventListener('input', applyFilter);
                        sizeEl?.addEventListener('change', applyFilter);
                        applyFilter();
                    })();

                    function exportUninspectedCsv() {
                        const rows = Array.from(document.querySelectorAll('#uninspected-parts-table tr'))
                            .filter(tr => tr.style.display !== 'none')
                            .map(tr => Array.from(tr.children).map(td => '"' + td.innerText.replace(/"/g, '""') + '"').join(','));
                        const blob = new Blob([rows.join('\n')], { type: 'text/csv;charset=utf-8;' });
                        const a = document.createElement('a');
                        a.href = URL.createObjectURL(blob);
                        a.download = 'loading_belum_diinspeksi_{{ $profile['slug'] }}_{{ $year }}_{{ $month }}.csv';
                        a.click();
                    }
                </script>
            @endif

            {{-- Data Shift Card (Exact Columns from Screenshot 2) --}}
            <div class="bg-white rounded-xl border border-[#e3e6f0] shadow-2xs overflow-hidden">
                <div class="px-5 py-3.5 bg-[#f8f9fc] border-b border-[#e3e6f0] flex flex-wrap items-center justify-between gap-2">
                    <h2 class="text-sm font-bold text-[#4e73df]">
                        Data Shift — {{ $profile['name'] }} ({{ $profile['display'] }})
                        @if($uninspected)
                            <span class="ml-2 px-2 py-0.5 rounded bg-amber-100 text-amber-800 border border-amber-300 text-[10px] font-extrabold">Filter: Belum Diinspeksi</span>
                        @endif
                    </h2>
                    <span class="text-[11px] text-slate-500">Klik tombol mata (<b class="text-[#36b9cc]">👁</b>) untuk membuka detail Loading, Planning vs Realisasi &amp; per-Warna.</span>
                </div>

                <div class="p-4 space-y-3">
                    {{-- Show entries & Search --}}
                    <div class="flex flex-wrap items-center justify-between gap-3 text-xs">
                        <div class="flex items-center gap-1.5 text-slate-600">
                            <span>Show</span>
                            <select id="shift-page-size" class="px-2 py-1 border border-[#d1d3e2] rounded bg-white">
                                <option value="10">10</option><option value="25">25</option><option value="50">50</option>
                            </select>
                            <span>entries</span>
                        </div>
                        <div class="flex items-center gap-2">
                            <label class="text-slate-600 font-semibold">Search:</label>
                            <input type="text" id="shift-live-search" value="{{ $search }}" placeholder="Cari leader / tanggal..."
                                class="px-3 py-1.5 border border-[#d1d3e2] rounded-md text-xs focus:outline-none focus:border-[#4e73df]">
                        </div>
                    </div>

                    <div class="overflow-x-auto">
                        <table class="w-full text-left border-collapse text-xs border border-[#e3e6f0]" id="data-shift-table">
                            <thead>
                                <tr class="bg-[#f8f9fc] text-slate-600 font-bold border-b border-[#e3e6f0]">
                                    <th class="py-2.5 px-3 border-r border-[#e3e6f0]">No</th>
                                    <th class="py-2.5 px-3 border-r border-[#e3e6f0]">Tanggal</th>
                                    <th class="py-2.5 px-3 border-r border-[#e3e6f0]">Jam</th>
                                    <th class="py-2.5 px-3 border-r border-[#e3e6f0]">Leader</th>
                                    <th class="py-2.5 px-3 border-r border-[#e3e6f0] text-right">Loading (DM)</th>
                                    <th class="py-2.5 px-3 border-r border-[#e3e6f0] text-right">Loading (HGR)</th>
                                    <th class="py-2.5 px-3 border-r border-[#e3e6f0] text-right">Loading (Mikron)</th>
                                    <th class="py-2.5 px-3 border-r border-[#e3e6f0] text-right">Inspeksi (DM)</th>
                                    <th class="py-2.5 px-3 border-r border-[#e3e6f0] text-right">% NG (DM)</th>
                                    <th class="py-2.5 px-3 text-center">Aksi</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-[#e3e6f0] text-slate-700">
                                @forelse($shifts as $idx => $sh)
                                    <tr class="hover:bg-[#f8f9fc] transition shift-row" data-search="{{ strtolower($sh->leader_name.' '.$sh->shift_date->format('d M Y').' '.$sh->shift_code.' '.$sh->status) }}">
                                        <td class="py-2.5 px-3 border-r border-[#e3e6f0] font-mono">{{ $idx + 1 }}</td>
                                        <td class="py-2.5 px-3 border-r border-[#e3e6f0] font-semibold whitespace-nowrap">{{ $sh->shift_date->format('d M Y') }}</td>
                                        <td class="py-2.5 px-3 border-r border-[#e3e6f0] font-mono whitespace-nowrap">{{ $sh->shift_time }}</td>
                                        <td class="py-2.5 px-3 border-r border-[#e3e6f0]">
                                            <div class="font-bold text-slate-800">{{ $sh->leader_name }}</div>
                                            @if($sh->isUninspected())
                                                <span class="inline-block mt-0.5 px-1.5 py-0.5 rounded bg-amber-100 text-amber-800 text-[9.5px] font-bold">Belum Diinspeksi Penuh</span>
                                            @endif
                                        </td>
                                        <td class="py-2.5 px-3 border-r border-[#e3e6f0] text-right font-mono">{{ number_format($sh->hasil_loading_dm, 2, ',', '.') }}</td>
                                        <td class="py-2.5 px-3 border-r border-[#e3e6f0] text-right font-mono">{{ number_format($sh->hasil_loading_hanger, 2, ',', '.') }}</td>
                                        <td class="py-2.5 px-3 border-r border-[#e3e6f0] text-right font-mono">{{ number_format($sh->loading_mikron, 2, ',', '.') }}</td>
                                        <td class="py-2.5 px-3 border-r border-[#e3e6f0] text-right font-mono">{{ number_format($sh->inspeksi_total_dm, 2, ',', '.') }}</td>
                                        <td class="py-2.5 px-3 border-r border-[#e3e6f0] text-right font-mono font-bold {{ $sh->ng_pct > 1.0 ? 'text-rose-600' : 'text-emerald-700' }}">{{ number_format($sh->ng_pct, 2, ',', '.') }} %</td>
                                        <td class="py-2.5 px-3 text-center">
                                            <a href="{{ route('loading.shift.show', ['line' => $profile['slug'], 'shift' => $sh->id]) }}"
                                                class="inline-flex items-center justify-center w-8 h-8 rounded-md bg-[#36b9cc] hover:bg-[#2c9faf] text-white shadow-2xs transition"
                                                title="Lihat Detail Shift {{ $sh->leader_name }}">
                                                <i data-lucide="eye" class="w-4 h-4"></i>
                                            </a>
                                        </td>
                                    </tr>
                                @empty
                                    <tr>
                                        <td colspan="10" class="py-8 text-center text-slate-400">
                                            Belum ada data shift untuk Line {{ $profile['display'] }} pada {{ $monthsList[$month] }} {{ $year }}.
                                            <div class="mt-2">
                                                <a href="{{ route('loading.shifts', ['line' => $profile['slug'], 'month' => 12, 'year' => 2026]) }}" class="text-[#4e73df] font-bold hover:underline">Lihat Data Desember 2026 →</a>
                                            </div>
                                        </td>
                                    </tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', () => {
    const inp = document.getElementById('shift-live-search');
    inp?.addEventListener('input', () => {
        const q = inp.value.trim().toLowerCase();
        document.querySelectorAll('.shift-row').forEach(tr => {
            tr.classList.toggle('hidden', q !== '' && !(tr.dataset.search || '').includes(q));
        });
    });
});
</script>
@endpush
