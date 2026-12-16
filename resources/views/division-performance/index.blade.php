@extends('layouts.app')

@section('title', 'Performa Keuangan — Biaya vs Produksi vs Sales')
@section('subtitle', 'Biaya Produksi vs Hasil Produksi vs Sales vs Claim vs Balance (EAiSY Live)')

@section('content')
@php
    $totals = $eaisy['totals'];
    $perLine = $eaisy['per_line'];
    $lines = $eaisy['lines'];
    $costMeta = $eaisy['cost_meta'];
    $monthLabel = $months[$selectedMonth] ?? $selectedMonth;

    $fmtShort = function (float $val): string {
        $abs = abs($val);
        $sign = $val < 0 ? '-' : '';
        if ($abs >= 1_000_000_000) {
            return $sign.number_format($abs / 1_000_000_000, 3, ',', '.').' M';
        }
        if ($abs >= 1_000_000) {
            return $sign.number_format($abs / 1_000_000, 1, ',', '.').' jt';
        }
        return $sign.'Rp '.number_format($abs, 0, ',', '.');
    };
@endphp

    {{-- Header & Filter Periode --}}
    <div class="mb-5 flex flex-wrap items-center justify-between gap-3">
        <div>
            <h2 class="text-lg font-bold text-slate-900">Biaya Produksi vs Hasil Produksi vs Sales</h2>
            <p class="text-xs text-slate-500">
                Sumber live ERP <span class="font-mono font-semibold text-slate-700">project_epindo</span> · Periode <b>{{ $monthLabel }} {{ $selectedYear }}</b>
                @if(!empty($eaisy['mp_prorata']))
                    · <span class="font-semibold text-blue-700">Prorata MP: {{ $eaisy['mp_prorata']['elapsed_workdays'] }}/{{ $eaisy['mp_prorata']['total_workdays'] }} hari kerja ({{ number_format($eaisy['mp_prorata']['pct'], 1, ',', '.') }}%)</span>
                @endif
                @if(($eaisy['mp_month_used'] ?? $selectedMonth) !== $selectedMonth)
                    · <span class="text-amber-600">Basis tarif MP: {{ $months[$eaisy['mp_month_used']] ?? $eaisy['mp_month_used'] }} {{ $selectedYear }}</span>
                @endif
            </p>
        </div>

        <div class="flex flex-wrap items-center gap-2">
            <form method="GET" action="{{ route('division-performance') }}" class="flex items-center gap-2">
                <select name="month" onchange="this.form.submit()" class="text-xs font-semibold bg-white border border-slate-300 rounded-lg px-3 py-1.5 focus:ring-2 focus:ring-blue-500 outline-none">
                    @foreach($months as $mNum => $mName)
                        <option value="{{ $mNum }}" @selected($selectedMonth === $mNum)>{{ $mName }}</option>
                    @endforeach
                </select>
                <select name="year" onchange="this.form.submit()" class="text-xs font-semibold bg-white border border-slate-300 rounded-lg px-3 py-1.5 focus:ring-2 focus:ring-blue-500 outline-none">
                    @for($y = 2024; $y <= 2027; $y++)
                        <option value="{{ $y }}" @selected($selectedYear === $y)>{{ $y }}</option>
                    @endfor
                </select>
            </form>
            <a href="{{ route('division-performance', ['year' => $selectedYear, 'month' => $selectedMonth, 'fresh' => 1]) }}"
               class="text-xs bg-blue-600 hover:bg-blue-700 text-white px-3 py-1.5 rounded-lg font-semibold transition">
                ↻ Refresh Live
            </a>
        </div>
    </div>

    {{-- 5 Summary Cards (Sesuai 5 Kolom Utama EAiSY) --}}
    <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-5 mb-6">
        <div class="rounded-xl bg-white p-4 shadow-sm border border-slate-200">
            <p class="text-[11px] font-semibold text-slate-500 uppercase tracking-wider">Biaya Produksi</p>
            <p class="mt-1 text-2xl font-extrabold text-rose-600">{{ $fmtShort($totals['biaya_total']) }}</p>
            <p class="text-[10.5px] font-mono text-slate-400 mt-0.5">Rp {{ number_format($totals['biaya_total'], 0, ',', '.') }}</p>
        </div>

        <div class="rounded-xl bg-white p-4 shadow-sm border border-slate-200">
            <p class="text-[11px] font-semibold text-slate-500 uppercase tracking-wider">Hasil Produksi</p>
            <p class="mt-1 text-2xl font-extrabold text-sky-700">{{ $fmtShort($totals['hasil_produksi']) }}</p>
            <p class="text-[10.5px] font-mono text-slate-400 mt-0.5">Rp {{ number_format($totals['hasil_produksi'], 0, ',', '.') }}</p>
        </div>

        <div class="rounded-xl bg-white p-4 shadow-sm border border-slate-200">
            <p class="text-[11px] font-semibold text-slate-500 uppercase tracking-wider">Sales</p>
            <p class="mt-1 text-2xl font-extrabold text-emerald-700">{{ $fmtShort($totals['sales']) }}</p>
            <p class="text-[10.5px] font-mono text-slate-400 mt-0.5">Rp {{ number_format($totals['sales'], 0, ',', '.') }}</p>
        </div>

        <div class="rounded-xl bg-white p-4 shadow-sm border border-slate-200">
            <p class="text-[11px] font-semibold text-slate-500 uppercase tracking-wider">Claim</p>
            <p class="mt-1 text-2xl font-extrabold text-amber-600">{{ $fmtShort($totals['claim']) }}</p>
            <p class="text-[10.5px] font-mono text-slate-400 mt-0.5">Rp {{ number_format($totals['claim'], 0, ',', '.') }}</p>
        </div>

        <div class="rounded-xl bg-white p-4 shadow-sm border border-slate-200">
            <p class="text-[11px] font-semibold text-slate-500 uppercase tracking-wider">Balance (Margin {{ number_format($eaisy['margin_pct'], 1, ',', '.') }}%)</p>
            <p class="mt-1 text-2xl font-extrabold {{ $totals['balance'] >= 0 ? 'text-emerald-700' : 'text-rose-600' }}">{{ $fmtShort($totals['balance']) }}</p>
            <p class="text-[10.5px] font-mono text-slate-400 mt-0.5">Rp {{ number_format($totals['balance'], 0, ',', '.') }}</p>
        </div>
    </div>

    {{-- Chart 1: All Lines (Stacked Bar EAiSY) --}}
    <div class="mb-6 rounded-xl bg-white p-5 shadow-sm border border-slate-200">
        <div class="flex items-center justify-between mb-3">
            <h3 class="text-sm font-bold text-slate-800">All Lines</h3>
            <span class="text-[11px] text-slate-400">Biaya Produksi vs Hasil Produksi vs Sales vs Claim vs Balance</span>
        </div>
        <div class="h-[420px]">
            <canvas id="eaisyAllLinesChart"></canvas>
        </div>
    </div>

    {{-- Chart 2: Per Line (Grouped + Stacked Bar EAiSY) --}}
    <div class="mb-6 rounded-xl bg-white p-5 shadow-sm border border-slate-200">
        <div class="flex items-center justify-between mb-3">
            <h3 class="text-sm font-bold text-slate-800">Per Line</h3>
            <span class="text-[11px] text-slate-400">Komparasi Biaya (11 komponen) vs Hasil Produksi vs Sales vs Harga BF vs Claim vs Balance</span>
        </div>
        <div class="h-[420px]">
            <canvas id="eaisyPerLineChart"></canvas>
        </div>
    </div>

    {{-- Tabel Rincian per Line --}}
    <div class="mb-6 rounded-xl bg-white shadow-sm border border-slate-200 overflow-hidden">
        <div class="px-5 py-3.5 border-b border-slate-200 flex items-center justify-between">
            <h3 class="text-sm font-bold text-slate-800">Rincian Biaya, Produksi, Sales, Claim &amp; Balance per Line ({{ $monthLabel }} {{ $selectedYear }})</h3>
            <span class="text-[11px] text-slate-400">Satuan: Rupiah (Rp)</span>
        </div>
        <div class="overflow-x-auto">
            <table class="w-full text-xs text-left border-collapse">
                <thead>
                    <tr class="bg-slate-50 text-slate-600 font-bold border-b border-slate-200">
                        <th class="px-3 py-2.5 sticky left-0 bg-slate-50 z-10">Line</th>
                        <th class="px-3 py-2.5 text-right">Chemical</th>
                        <th class="px-3 py-2.5 text-right">Alat Bantu</th>
                        <th class="px-3 py-2.5 text-right">PP (Prod/Mtc/Umum)</th>
                        <th class="px-3 py-2.5 text-right">Utility (Listrik/Air/Boiler)</th>
                        <th class="px-3 py-2.5 text-right">MP (Lgs/Tdk Lgs/Adm)</th>
                        <th class="px-3 py-2.5 text-right text-rose-700 bg-rose-50/40">Total Biaya</th>
                        <th class="px-3 py-2.5 text-right text-sky-700 bg-sky-50/40">Hasil Produksi</th>
                        <th class="px-3 py-2.5 text-right text-emerald-700 bg-emerald-50/40">Sales</th>
                        <th class="px-3 py-2.5 text-right text-amber-700">Claim</th>
                        <th class="px-3 py-2.5 text-right font-extrabold bg-slate-100/70">Balance</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 font-mono">
                    @foreach($lines as $lCode)
                        @php
                            $r = $perLine[$lCode];
                            $ppSum = $r['biaya_pp_prod'] + $r['biaya_pp_mtc'] + $r['biaya_pp_umum'];
                            $utilSum = $r['biaya_utility_listrik'] + $r['biaya_utility_air'] + $r['biaya_utility_boiler'];
                            $mpSum = $r['biaya_mp_langsung'] + $r['biaya_mp_tidak_langsung'] + $r['biaya_mp_adm'];
                        @endphp
                        <tr class="hover:bg-blue-50/30">
                            <td class="px-3 py-2 font-sans font-extrabold text-slate-800 sticky left-0 bg-white z-10">{{ $lCode }}</td>
                            <td class="px-3 py-2 text-right">{{ number_format($r['biaya_chemical'], 0, ',', '.') }}</td>
                            <td class="px-3 py-2 text-right">{{ number_format($r['biaya_alat_bantu'], 0, ',', '.') }}</td>
                            <td class="px-3 py-2 text-right">{{ number_format($ppSum, 0, ',', '.') }}</td>
                            <td class="px-3 py-2 text-right">{{ number_format($utilSum, 0, ',', '.') }}</td>
                            <td class="px-3 py-2 text-right">{{ number_format($mpSum, 0, ',', '.') }}</td>
                            <td class="px-3 py-2 text-right font-bold text-rose-700 bg-rose-50/30">{{ number_format($r['biaya_total'], 0, ',', '.') }}</td>
                            <td class="px-3 py-2 text-right font-bold text-sky-700 bg-sky-50/30">{{ number_format($r['hasil_produksi'], 0, ',', '.') }}</td>
                            <td class="px-3 py-2 text-right font-bold text-emerald-700 bg-emerald-50/30">{{ number_format($r['sales'], 0, ',', '.') }}</td>
                            <td class="px-3 py-2 text-right text-amber-700">{{ number_format($r['claim'], 0, ',', '.') }}</td>
                            <td class="px-3 py-2 text-right font-extrabold bg-slate-50 {{ $r['balance'] >= 0 ? 'text-emerald-700' : 'text-rose-600' }}">{{ number_format($r['balance'], 0, ',', '.') }}</td>
                        </tr>
                    @endforeach
                </tbody>
                <tfoot>
                    @php
                        $totPp = $totals['costs']['biaya_pp_prod'] + $totals['costs']['biaya_pp_mtc'] + $totals['costs']['biaya_pp_umum'];
                        $totUtil = $totals['costs']['biaya_utility_listrik'] + $totals['costs']['biaya_utility_air'] + $totals['costs']['biaya_utility_boiler'];
                        $totMp = $totals['costs']['biaya_mp_langsung'] + $totals['costs']['biaya_mp_tidak_langsung'] + $totals['costs']['biaya_mp_adm'];
                    @endphp
                    <tr class="bg-slate-100 font-mono font-extrabold text-slate-900 border-t-2 border-slate-300">
                        <td class="px-3 py-2.5 font-sans sticky left-0 bg-slate-100 z-10">TOTAL</td>
                        <td class="px-3 py-2.5 text-right">{{ number_format($totals['costs']['biaya_chemical'], 0, ',', '.') }}</td>
                        <td class="px-3 py-2.5 text-right">{{ number_format($totals['costs']['biaya_alat_bantu'], 0, ',', '.') }}</td>
                        <td class="px-3 py-2.5 text-right">{{ number_format($totPp, 0, ',', '.') }}</td>
                        <td class="px-3 py-2.5 text-right">{{ number_format($totUtil, 0, ',', '.') }}</td>
                        <td class="px-3 py-2.5 text-right">{{ number_format($totMp, 0, ',', '.') }}</td>
                        <td class="px-3 py-2.5 text-right text-rose-700">{{ number_format($totals['biaya_total'], 0, ',', '.') }}</td>
                        <td class="px-3 py-2.5 text-right text-sky-700">{{ number_format($totals['hasil_produksi'], 0, ',', '.') }}</td>
                        <td class="px-3 py-2.5 text-right text-emerald-700">{{ number_format($totals['sales'], 0, ',', '.') }}</td>
                        <td class="px-3 py-2.5 text-right text-amber-700">{{ number_format($totals['claim'], 0, ',', '.') }}</td>
                        <td class="px-3 py-2.5 text-right {{ $totals['balance'] >= 0 ? 'text-emerald-700' : 'text-rose-600' }}">{{ number_format($totals['balance'], 0, ',', '.') }}</td>
                    </tr>
                </tfoot>
            </table>
        </div>
    </div>

    <script>
    (function () {
        if (typeof Chart === 'undefined') return;

        const eaisy = @json($eaisy);
        const lines = eaisy.lines;
        const perLine = eaisy.per_line;
        const costMeta = eaisy.cost_meta;
        const lineColors = eaisy.line_colors;
        const totals = eaisy.totals;

        function fmtAxis(val) {
            const abs = Math.abs(val);
            const sign = val < 0 ? '-' : '';
            if (abs >= 1e9) return sign + (abs / 1e9).toLocaleString('id-ID', { maximumFractionDigits: 2 }) + ' M';
            if (abs >= 1e6) return sign + (abs / 1e6).toLocaleString('id-ID', { maximumFractionDigits: 1 }) + ' jt';
            return sign + abs.toLocaleString('id-ID');
        }

        function fmtRp(val) {
            return 'Rp ' + Math.round(val).toLocaleString('id-ID');
        }

        // Plugin untuk mencetak label total di atas setiap kolom All Lines
        const topTotalPlugin = {
            id: 'topTotalPlugin',
            afterDatasetsDraw(chart) {
                const { ctx, scales: { x, y } } = chart;
                const barTotals = [
                    totals.biaya_total,
                    totals.hasil_produksi,
                    totals.sales,
                    totals.claim,
                    totals.balance,
                ];
                ctx.save();
                ctx.font = '700 11px ui-sans-serif, system-ui, sans-serif';
                ctx.fillStyle = '#0f172a';
                ctx.textAlign = 'center';
                barTotals.forEach((val, idx) => {
                    const xPos = x.getPixelForValue(idx);
                    const yPos = y.getPixelForValue(Math.max(0, val)) - 8;
                    ctx.fillText(fmtAxis(val), xPos, Math.max(14, yPos));
                });
                ctx.restore();
            }
        };

        // 1. ALL LINES CHART (5 stacked bars: Biaya Produksi, Hasil Produksi, Sales, Claim, Balance)
        const allDatasets = [];

        // 11 komponen biaya di bar index 0 (Biaya Produksi)
        Object.entries(costMeta).forEach(([key, meta]) => {
            allDatasets.push({
                label: meta.label,
                data: [totals.costs[key] || 0, 0, 0, 0, 0],
                backgroundColor: meta.color,
                stack: 'all',
            });
        });

        // 6 line untuk Hasil Produksi (bar 1), Sales (bar 2), Claim (bar 3), Balance (bar 4)
        lines.forEach(l => {
            allDatasets.push({
                label: 'Hasil ' + l,
                data: [0, perLine[l].hasil_produksi || 0, 0, 0, 0],
                backgroundColor: lineColors[l],
                stack: 'all',
            });
        });
        lines.forEach(l => {
            allDatasets.push({
                label: 'Sales ' + l,
                data: [0, 0, perLine[l].sales || 0, 0, 0],
                backgroundColor: lineColors[l],
                stack: 'all',
            });
        });
        lines.forEach(l => {
            allDatasets.push({
                label: 'Claim ' + l,
                data: [0, 0, 0, perLine[l].claim || 0, 0],
                backgroundColor: lineColors[l],
                stack: 'all',
            });
        });
        lines.forEach(l => {
            allDatasets.push({
                label: 'Balance ' + l,
                data: [0, 0, 0, 0, Math.max(0, perLine[l].balance || 0)],
                backgroundColor: lineColors[l],
                stack: 'all',
            });
        });

        const ctxAll = document.getElementById('eaisyAllLinesChart');
        if (ctxAll) {
            new Chart(ctxAll.getContext('2d'), {
                type: 'bar',
                data: {
                    labels: ['Biaya Produksi', 'Hasil Produksi', 'Sales', 'Claim', 'Balance'],
                    datasets: allDatasets,
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    plugins: {
                        legend: {
                            position: 'top',
                            labels: { boxWidth: 14, font: { size: 10 }, padding: 8 },
                        },
                        tooltip: {
                            callbacks: {
                                label: (ctx) => ctx.raw ? `${ctx.dataset.label}: ${fmtRp(ctx.raw)}` : null,
                            },
                        },
                    },
                    scales: {
                        x: { stacked: true, grid: { display: false } },
                        y: {
                            stacked: true,
                            beginAtZero: true,
                            ticks: { callback: (v) => fmtAxis(v), font: { size: 10 } },
                        },
                    },
                },
                plugins: [topTotalPlugin],
            });
        }

        // 2. PER LINE CHART (Biaya stacked + Hasil Produksi + Sales + Harga BF + Claim + Balance per line)
        const perLineDatasets = [];
        Object.entries(costMeta).forEach(([key, meta]) => {
            perLineDatasets.push({
                label: meta.label,
                data: lines.map(l => perLine[l][key] || 0),
                backgroundColor: meta.color,
                stack: 'biaya',
            });
        });

        perLineDatasets.push(
            { label: 'Hasil Produksi', data: lines.map(l => perLine[l].hasil_produksi || 0), backgroundColor: '#60a5fa', stack: 'hasil' },
            { label: 'Sales', data: lines.map(l => perLine[l].sales || 0), backgroundColor: '#2dd4bf', stack: 'sales' },
            { label: 'Harga BF', data: lines.map(l => perLine[l].harga_bf || 0), backgroundColor: '#facc15', stack: 'bf' },
            { label: 'Claim', data: lines.map(l => perLine[l].claim || 0), backgroundColor: '#14b8a6', stack: 'claim' },
            { label: 'Balance', data: lines.map(l => perLine[l].balance || 0), backgroundColor: '#e879f9', stack: 'balance' },
        );

        const ctxPer = document.getElementById('eaisyPerLineChart');
        if (ctxPer) {
            new Chart(ctxPer.getContext('2d'), {
                type: 'bar',
                data: {
                    labels: lines,
                    datasets: perLineDatasets,
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    plugins: {
                        legend: {
                            position: 'top',
                            labels: { boxWidth: 14, font: { size: 10 }, padding: 8 },
                        },
                        tooltip: {
                            callbacks: {
                                label: (ctx) => ctx.raw ? `${ctx.dataset.label}: ${fmtRp(ctx.raw)}` : null,
                            },
                        },
                    },
                    scales: {
                        x: { stacked: true, grid: { display: false } },
                        y: {
                            stacked: true,
                            ticks: { callback: (v) => fmtAxis(v), font: { size: 10 } },
                        },
                    },
                },
            });
        }
    })();
    </script>
@endsection
