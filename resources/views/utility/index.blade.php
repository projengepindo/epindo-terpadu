@extends('layouts.erp', [
    'title' => 'Dashboard Utility — EPINDO',
    'breadcrumbs' => [['label' => 'Operasional'], ['label' => 'Utility']],
])

@section('content')
<div class="space-y-4">
    {{-- Header --}}
    <div class="bg-white rounded-xl border border-[#e3e6f0] p-4 shadow-2xs space-y-3">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <div>
                <h1 class="text-lg font-extrabold text-slate-800 flex items-center gap-2">
                    <i data-lucide="zap" class="w-5 h-5 text-[#4e73df]"></i>
                    <span>Dashboard Utility</span>
                </h1>
                <p class="text-xs text-slate-500 mt-0.5">
                    Monitoring biaya utilitas: Air, Listrik, Solar, dan CNG per line produksi.
                </p>
            </div>
            <div class="flex flex-wrap items-center gap-2">
                @if($erpEnabled)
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

        {{-- Filter Bulan, Tahun, Line --}}
        <form method="GET" action="{{ route('utility.index') }}" class="grid grid-cols-1 sm:grid-cols-12 gap-2.5 items-end pt-2 border-t border-[#e3e6f0] text-xs">
            <div class="sm:col-span-2">
                <label class="block text-[10.5px] font-bold text-slate-500 mb-1">Bulan</label>
                <select name="bulan" class="w-full px-2.5 py-1.5 border border-[#d1d3e2] rounded-lg">
                    @for($m = 1; $m <= 12; $m++)
                        <option value="{{ $m }}" @selected($bulan === $m)>{{ \Carbon\Carbon::create()->month($m)->format('F') }}</option>
                    @endfor
                </select>
            </div>
            <div class="sm:col-span-2">
                <label class="block text-[10.5px] font-bold text-slate-500 mb-1">Tahun</label>
                <select name="tahun" class="w-full px-2.5 py-1.5 border border-[#d1d3e2] rounded-lg">
                    @for($y = 2024; $y <= 2030; $y++)
                        <option value="{{ $y }}" @selected($tahun === $y)>{{ $y }}</option>
                    @endfor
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
            <div class="sm:col-span-2 flex gap-1.5">
                <button type="submit" class="flex-1 px-3 py-1.5 bg-[#4e73df] hover:bg-[#3658c7] text-white rounded-lg font-bold">Tampilkan</button>
                <a href="{{ route('utility.index') }}" class="px-2.5 py-1.5 bg-slate-100 hover:bg-slate-200 text-slate-700 rounded-lg font-semibold">Reset</a>
            </div>
        </form>
    </div>

    {{-- KPI Cards --}}
    <div class="grid grid-cols-2 lg:grid-cols-5 gap-3">
        {{-- Air --}}
        <div class="bg-white rounded-xl border border-[#e3e6f0] border-l-4 border-l-[#36b9cc] p-3 shadow-2xs">
            <div class="text-[10px] font-bold uppercase text-slate-500">Air Bulanan (m³ / Rp)</div>
            <div class="text-2xl font-extrabold font-mono text-slate-800 mt-0.5">
                {{ number_format($totalAirMonthlyM3, 2) }} m³
            </div>
            <div class="text-[10px] text-slate-500">
                Rp {{ number_format($totalAirMonthlyRp, 0, ',', '.') }}
            </div>
            <div class="text-[10px] {{ $airPct >= 100 ? 'text-rose-600 font-bold' : 'text-emerald-600 font-bold' }} mt-1">
                Capaian Target: {{ $airPct }}%
            </div>
        </div>

        {{-- Listrik --}}
        <div class="bg-white rounded-xl border border-[#e3e6f0] border-l-4 border-l-[#f6c23e] p-3 shadow-2xs">
            <div class="text-[10px] font-bold uppercase text-slate-500">Listrik Bulanan (kWh / Rp)</div>
            <div class="text-2xl font-extrabold font-mono text-slate-800 mt-0.5">
                {{ number_format($totalListrikKwh, 2) }} kWh
            </div>
            <div class="text-[10px] text-slate-500">
                Rp {{ number_format($totalListrikRp, 0, ',', '.') }}
            </div>
            <div class="text-[10px] {{ $listrikPct >= 100 ? 'text-rose-600 font-bold' : 'text-emerald-600 font-bold' }} mt-1">
                Capaian Target: {{ $listrikPct }}%
            </div>
        </div>

        {{-- BBM (Solar & CNG) --}}
        <div class="bg-white rounded-xl border border-[#e3e6f0] border-l-4 border-l-[#1cc88a] p-3 shadow-2xs">
            <div class="text-[10px] font-bold uppercase text-slate-500">Solar Bulanan (Liter / Rp)</div>
            <div class="text-2xl font-extrabold font-mono text-slate-800 mt-0.5">
                {{ number_format($totalSolarLiter, 2) }} L
            </div>
            <div class="text-[10px] text-slate-500">
                Rp {{ number_format($totalSolarRp, 0, ',', '.') }}
            </div>
            <div class="text-[10px] text-slate-500 mt-1">
                CNG: {{ number_format($totalCng, 0, ',', '.') }} m³ / Rp {{ number_format($totalCngRp, 0, ',', '.') }}
            </div>
        </div>

        {{-- Total Biaya --}}
        <div class="bg-white rounded-xl border border-[#e3e6f0] border-l-4 border-l-[#e74a3b] p-3 shadow-2xs">
            <div class="text-[10px] font-bold uppercase text-slate-500">Total Biaya Utilitas</div>
            <div class="text-2xl font-extrabold font-mono text-slate-800 mt-0.5">
                Rp {{ number_format($totalAirRp + $totalListrikRp + $totalSolarRp + $totalCngRp, 0, ',', '.') }}
            </div>
            <div class="text-[10px] text-slate-500">
                Air + Listrik + Solar + CNG
            </div>
        </div>

        {{-- Target --}}
        <div class="bg-white rounded-xl border border-[#e3e6f0] border-l-4 border-l-[#4e73df] p-3 shadow-2xs">
            <div class="text-[10px] font-bold uppercase text-slate-500">Target Bulanan</div>
            <div class="text-2xl font-extrabold font-mono text-slate-800 mt-0.5">
                Rp {{ number_format($targetAirTotal + $targetListrikTotal, 0, ',', '.') }}
            </div>
            <div class="text-[10px] text-slate-500">
                Air + Listrik
            </div>
        </div>
    </div>

    {{-- Grafik Garis Pemakaian Air Harian per Line --}}
    <div class="bg-white rounded-xl border border-[#e3e6f0] shadow-2xs overflow-hidden">
        <div class="px-4 py-3 border-b border-[#e3e6f0] flex items-center justify-between gap-2">
            <h2 class="text-sm font-extrabold text-slate-800">
                <i data-lucide="line-chart" class="w-4 h-4 text-[#36b9cc] mr-2 inline"></i>
                Grafik Pemakaian Air Harian per Line (m³) — {{ \Carbon\Carbon::create()->month($bulan)->format('F') }} {{ $tahun }}
            </h2>
            <div class="text-right">
                <div class="text-[10px] text-slate-400">Sumber: air_&lt;line&gt;.airkawasan* + air50*</div>
                <div class="text-xs font-extrabold text-[#36b9cc] mt-0.5">
                    Total Bulan Ini: {{ number_format($totalAirMonthlyM3, 2) }} m³
                    <span class="text-slate-500 font-semibold">/ Rp {{ number_format($totalAirMonthlyRp, 0, ',', '.') }}</span>
                </div>
            </div>
        </div>
        <div class="p-4">
            @if(!empty($chartDates))
                <div class="relative w-full" style="height: 340px;">
                    <canvas id="airDailyChart"></canvas>
                </div>
            @else
                <p class="py-8 text-center text-slate-400 text-xs">Tidak ada data pemakaian air harian untuk periode ini.</p>
            @endif
        </div>

        {{-- Rekap pemakaian air sebulan per line --}}
        @if(!empty($airMonthly))
            <div class="border-t border-[#e3e6f0] overflow-x-auto">
                <table class="w-full text-left border-collapse text-xs">
                    <thead class="bg-[#f8f9fc]">
                        <tr class="text-slate-600 font-bold border-b border-[#e3e6f0]">
                            <th class="py-2 px-3">Line</th>
                            <th class="py-2 px-3 text-center">Hari Terisi</th>
                            <th class="py-2 px-3 text-center">Data Terakhir</th>
                            <th class="py-2 px-3 text-right">Total m³</th>
                            <th class="py-2 px-3 text-right">Rata-rata m³/Hari</th>
                            <th class="py-2 px-3 text-right">Total Biaya (Rp)</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($airMonthly as $line => $am)
                            <tr class="border-b border-[#e3e6f0]">
                                <td class="py-2 px-3 font-mono font-bold text-[#4e73df]">{{ $line }}</td>
                                <td class="py-2 px-3 text-center font-mono">{{ $am['days'] }}</td>
                                <td class="py-2 px-3 text-center font-mono">{{ $am['last_tgl'] ? \Illuminate\Support\Carbon::parse($am['last_tgl'])->format('d/m/Y') : '-' }}</td>
                                <td class="py-2 px-3 text-right font-mono">{{ number_format($am['total_m3'], 2) }}</td>
                                <td class="py-2 px-3 text-right font-mono">{{ $am['days'] > 0 ? number_format($am['total_m3'] / $am['days'], 2) : '0,00' }}</td>
                                <td class="py-2 px-3 text-right font-mono text-slate-700">Rp {{ number_format($am['total_rp'], 0, ',', '.') }}</td>
                            </tr>
                        @endforeach
                        <tr class="bg-slate-50 font-bold border-t border-slate-300">
                            <td class="py-2 px-3" colspan="3">Total Pemakaian Air Bulan Ini</td>
                            <td class="py-2 px-3 text-right font-mono">{{ number_format($totalAirMonthlyM3, 2) }}</td>
                            <td class="py-2 px-3"></td>
                            <td class="py-2 px-3 text-right font-mono text-slate-700">Rp {{ number_format($totalAirMonthlyRp, 0, ',', '.') }}</td>
                        </tr>
                    </tbody>
                </table>
            </div>
        @endif
    </div>

    {{-- Tabel Listrik per Line (rekap bulanan) --}}
    <div class="bg-white rounded-xl border border-[#e3e6f0] shadow-2xs overflow-hidden mt-4">
        <div class="px-4 py-3 border-b border-[#e3e6f0] flex flex-wrap items-center justify-between gap-2">
            <h2 class="text-sm font-extrabold text-slate-800">
                <i data-lucide="zap" class="w-4 h-4 text-[#f6c23e] mr-2"></i>
                Pemakaian Listrik per Line (kWh) — {{ \Carbon\Carbon::create()->month($bulan)->format('F') }} {{ $tahun }}
            </h2>
            <span class="text-[10px] text-slate-400">kWh = (selisih meter WBP + LWBP) × faktor kali line</span>
        </div>
        <div class="overflow-x-auto">
            <table class="w-full text-left border-collapse text-xs">
                <thead class="sticky top-0 bg-[#f8f9fc]">
                    <tr class="text-slate-600 font-bold border-b border-[#e3e6f0]">
                        <th class="py-2 px-3">Line</th>
                        <th class="py-2 px-3 text-center">Faktor Kali</th>
                        <th class="py-2 px-3 text-center">Hari Terisi</th>
                        <th class="py-2 px-3 text-right">Total kWh</th>
                        <th class="py-2 px-3 text-right">Rata-rata kWh/Hari</th>
                        <th class="py-2 px-3 text-right">Biaya (Rp)</th>
                        <th class="py-2 px-3 text-center">Target (Rp/DM)</th>
                        <th class="py-2 px-3 text-center">Capaian</th>
                    </tr>
                </thead>
                <tbody>
                    @if(!empty($listrikMonthly))
                        @foreach($listrikMonthly as $l)
                            @php
                                $targetLine = $l['line'] === 'PHC' ? 'PHC1' : $l['line'];
                                $targetRow = $targetListrik->firstWhere('line', $targetLine);
                                $targetRp = $targetRow?->rp_dm ?? 0;
                                $capaian = $targetRp > 0 ? round(($l['total_rp'] / $targetRp) * 100, 1) : 0;
                                $factorLabel = $l['factor'] < 1
                                    ? '1/'.number_format(1 / $l['factor'], 0, ',', '.')
                                    : number_format($l['factor'], 0, ',', '.');
                            @endphp
                            <tr class="border-b border-[#e3e6f0] align-top">
                                <td class="py-2 px-3 font-mono font-bold text-[#4e73df]">{{ $l['line'] }}</td>
                                <td class="py-2 px-3 text-center font-mono text-slate-500">{{ $factorLabel }}</td>
                                <td class="py-2 px-3 text-center font-mono">{{ $l['days'] }}</td>
                                <td class="py-2 px-3 text-right font-mono">{{ number_format($l['total_kwh'], 2) }}</td>
                                <td class="py-2 px-3 text-right font-mono">{{ $l['days'] > 0 ? number_format($l['total_kwh'] / $l['days'], 2) : '0,00' }}</td>
                                <td class="py-2 px-3 text-right font-mono text-slate-700">Rp {{ number_format($l['total_rp'], 0, ',', '.') }}</td>
                                <td class="py-2 px-3 text-center font-mono text-slate-500">Rp {{ number_format($targetRp, 0, ',', '.') }}</td>
                                <td class="py-2 px-3 text-center">
                                    <span class="px-2 py-0.5 rounded text-[10px] font-bold
                                        {{ $capaian >= 100 ? 'bg-rose-100 text-rose-700' : 'bg-emerald-100 text-emerald-700' }}">
                                        {{ $capaian }}%
                                    </span>
                                </td>
                            </tr>
                        @endforeach
                        <tr class="bg-slate-50 font-bold border-t border-slate-300">
                            <td class="py-2 px-3" colspan="3">Total Pemakaian Listrik Bulan Ini</td>
                            <td class="py-2 px-3 text-right font-mono">{{ number_format($totalListrikKwh, 2) }}</td>
                            <td class="py-2 px-3"></td>
                            <td class="py-2 px-3 text-right font-mono text-slate-700">Rp {{ number_format($totalListrikRp, 0, ',', '.') }}</td>
                            <td class="py-2 px-3 text-center font-mono text-slate-500">Rp {{ number_format($targetListrikTotal, 0, ',', '.') }}</td>
                            <td class="py-2 px-3 text-center">
                                <span class="px-2 py-0.5 rounded text-[10px] font-bold
                                    {{ $listrikPct >= 100 ? 'bg-rose-100 text-rose-700' : 'bg-emerald-100 text-emerald-700' }}">
                                    {{ $listrikPct }}%
                                </span>
                            </td>
                        </tr>
                    @else
                        <tr><td colspan="8" class="py-8 text-center text-slate-400">Tidak ada data listrik untuk periode ini.</td></tr>
                    @endif
                </tbody>
            </table>
        </div>
    </div>

    {{-- Grafik harian pemakaian Solar & CNG + rekap bulanan --}}
    <div class="bg-white rounded-xl border border-[#e3e6f0] shadow-2xs overflow-hidden mt-4">
        <div class="px-4 py-3 border-b border-[#e3e6f0] flex flex-wrap items-center justify-between gap-2">
            <h2 class="text-sm font-extrabold text-slate-800">
                <i data-lucide="fuel" class="w-4 h-4 text-[#1cc88a] mr-2 inline"></i>
                Pemakaian Solar & CNG Harian — {{ \Carbon\Carbon::create()->month($bulan)->format('F') }} {{ $tahun }}
            </h2>
            <span class="text-[10px] text-slate-400">Sumber: solar.solar_pakai & cng.cng</span>
        </div>
        @if(!empty($fuelDates))
            <div class="p-4">
                <div class="flex flex-wrap items-center gap-4 text-xs mb-3">
                    <div>
                        <span class="font-extrabold text-[#1cc88a]">Solar (Liter):</span>
                        <span class="text-slate-600 font-semibold">{{ number_format($totalSolarLiter, 2) }} L</span>
                    </div>
                    <div>
                        <span class="font-extrabold text-[#4e73df]">CNG (m³):</span>
                        <span class="text-slate-600 font-semibold">{{ number_format($totalCng, 0, ',', '.') }} m³</span>
                    </div>
                </div>
                <div class="relative w-full" style="height: 320px;">
                    <canvas id="fuelDailyChart"></canvas>
                </div>
            </div>
        @else
            <p class="py-8 text-center text-slate-400 text-xs">Tidak ada data pemakaian solar/CNG harian untuk periode ini.</p>
        @endif

        {{-- Rangkuman pemakaian solar & CNG sebulan --}}
        <div class="border-t border-[#e3e6f0] overflow-x-auto">
            <table class="w-full text-left border-collapse text-xs">
                <thead class="bg-[#f8f9fc]">
                    <tr class="text-slate-600 font-bold border-b border-[#e3e6f0]">
                        <th class="py-2 px-3">Bahan Bakar</th>
                        <th class="py-2 px-3 text-center">Hari Tercatat</th>
                        <th class="py-2 px-3 text-center">Data Terakhir</th>
                        <th class="py-2 px-3 text-right">Total Pemakaian</th>
                        <th class="py-2 px-3 text-right">Rata-rata/Hari</th>
                        <th class="py-2 px-3 text-right">Total Biaya (Rp)</th>
                    </tr>
                </thead>
                <tbody>
                    @if(!empty($fuelDates))
                        <tr class="border-b border-[#e3e6f0]">
                            <td class="py-2 px-3 font-mono font-bold text-[#1cc88a]">Solar</td>
                            <td class="py-2 px-3 text-center font-mono">{{ $solarDays }}</td>
                            <td class="py-2 px-3 text-center font-mono">{{ $lastSolarTgl ? \Illuminate\Support\Carbon::parse($lastSolarTgl)->format('d/m/Y') : '-' }}</td>
                            <td class="py-2 px-3 text-right font-mono">{{ number_format($totalSolarLiter, 2) }} L</td>
                            <td class="py-2 px-3 text-right font-mono">{{ $solarDays > 0 ? number_format($totalSolarLiter / $solarDays, 2) : '0,00' }} L</td>
                            <td class="py-2 px-3 text-right font-mono text-slate-700">Rp {{ number_format($totalSolarRp, 0, ',', '.') }}</td>
                        </tr>
                        <tr class="border-b border-[#e3e6f0]">
                            <td class="py-2 px-3 font-mono font-bold text-[#4e73df]">CNG</td>
                            <td class="py-2 px-3 text-center font-mono">{{ $cngDays }}</td>
                            <td class="py-2 px-3 text-center font-mono">{{ $lastCngTgl ? \Illuminate\Support\Carbon::parse($lastCngTgl)->format('d/m/Y') : '-' }}</td>
                            <td class="py-2 px-3 text-right font-mono">{{ number_format($totalCng, 0, ',', '.') }} m³</td>
                            <td class="py-2 px-3 text-right font-mono">{{ $cngDays > 0 ? number_format($totalCng / $cngDays, 2) : '0,00' }} m³</td>
                            <td class="py-2 px-3 text-right font-mono text-slate-700">Rp {{ number_format($totalCngRp, 0, ',', '.') }}</td>
                        </tr>
                        <tr class="bg-slate-50 font-bold border-t border-slate-300">
                            <td class="py-2 px-3" colspan="5">Total Biaya Solar + CNG Bulan Ini</td>
                            <td class="py-2 px-3 text-right font-mono text-slate-700">Rp {{ number_format($totalSolarRp + $totalCngRp, 0, ',', '.') }}</td>
                        </tr>
                    @else
                        <tr><td colspan="6" class="py-8 text-center text-slate-400">Tidak ada data solar/CNG untuk periode ini.</td></tr>
                    @endif
                </tbody>
            </table>
        </div>
    </div>

</div>
@endsection
@push('scripts')
<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.4/dist/chart.umd.min.js"></script>
<script>
    (function () {
        const canvas = document.getElementById('airDailyChart');
        if (!canvas || typeof Chart === 'undefined') return;

        const rawDates = @json($chartDates);
        const series = @json($chartSeries);
        const labels = rawDates.map(function (d) {
            const parts = String(d).split('-');
            return parts.length === 3 ? parts[2] + '/' + parts[1] : d;
        });

        const palette = ['#4e73df', '#36b9cc', '#1cc88a', '#f6c23e', '#e74a3b', '#858796', '#6f42c1'];
        const datasets = Object.keys(series).map(function (line, i) {
            const color = palette[i % palette.length];
            return {
                label: line,
                data: rawDates.map(function (d) { return series[line][d] ?? null; }),
                borderColor: color,
                backgroundColor: color + '22',
                borderWidth: 2,
                pointRadius: 2,
                pointHoverRadius: 4,
                tension: 0.3,
                spanGaps: true,
                fill: false,
            };
        });

        new Chart(canvas.getContext('2d'), {
            type: 'line',
            data: { labels: labels, datasets: datasets },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                interaction: { mode: 'index', intersect: false },
                plugins: {
                    legend: { position: 'bottom', labels: { boxWidth: 12, font: { size: 11 } } },
                    tooltip: {
                        callbacks: {
                            label: function (ctx) {
                                const v = ctx.parsed.y;
                                return ctx.dataset.label + ': ' + (v === null ? '-' : v.toLocaleString('id-ID')) + ' m³';
                            }
                        }
                    }
                },
                scales: {
                    y: {
                        title: { display: true, text: 'm³' },
                        ticks: { font: { size: 10 } }
                    },
                    x: {
                        grid: { display: false },
                        ticks: { font: { size: 10 } }
                    }
                }
            }
        });
    })();

    (function () {
        const canvas = document.getElementById('fuelDailyChart');
        if (!canvas || typeof Chart === 'undefined') return;

        const fuelDates = @json($fuelDates);
        const solarDaily = @json($solarDaily);
        const cngDaily = @json($cngDaily);
        if (!fuelDates.length) return;

        const labels = fuelDates.map(function (d) {
            const parts = String(d).split('-');
            return parts.length === 3 ? parts[2] + '/' + parts[1] : d;
        });

        const solarValues = fuelDates.map(function (d) {
            return solarDaily[d] ? solarDaily[d].liter : null;
        });
        const cngValues = fuelDates.map(function (d) {
            return cngDaily[d] ? cngDaily[d].pemakaian : null;
        });

        new Chart(canvas.getContext('2d'), {
            type: 'line',
            data: {
                labels: labels,
                datasets: [
                    {
                        label: 'Solar (L)',
                        data: solarValues,
                        yAxisID: 'ySolar',
                        borderColor: '#1cc88a',
                        backgroundColor: '#1cc88a22',
                        borderWidth: 2,
                        pointRadius: 3,
                        pointHoverRadius: 5,
                        tension: 0.3,
                        spanGaps: true,
                        fill: false,
                    },
                    {
                        label: 'CNG (m³)',
                        data: cngValues,
                        yAxisID: 'yCng',
                        borderColor: '#4e73df',
                        backgroundColor: '#4e73df22',
                        borderWidth: 2,
                        pointRadius: 3,
                        pointHoverRadius: 5,
                        tension: 0.3,
                        spanGaps: true,
                        fill: false,
                    }
                ]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                interaction: { mode: 'index', intersect: false },
                plugins: {
                    legend: { position: 'bottom', labels: { boxWidth: 12, font: { size: 11 } } },
                    tooltip: {
                        callbacks: {
                            label: function (ctx) {
                                const v = ctx.parsed.y;
                                const unit = ctx.dataset.yAxisID === 'ySolar' ? 'L' : 'm³';
                                return ctx.dataset.label + ': ' + (v === null ? '-' : v.toLocaleString('id-ID')) + ' ' + unit;
                            }
                        }
                    }
                },
                scales: {
                    ySolar: {
                        type: 'linear',
                        position: 'left',
                        beginAtZero: true,
                        title: { display: true, text: 'Solar (L)', color: '#1cc88a' },
                        ticks: { font: { size: 10 } }
                    },
                    yCng: {
                        type: 'linear',
                        position: 'right',
                        beginAtZero: true,
                        grid: { drawOnChartArea: false },
                        title: { display: true, text: 'CNG (m³)', color: '#4e73df' },
                        ticks: { font: { size: 10 } }
                    },
                    x: {
                        grid: { display: false },
                        ticks: { font: { size: 10 } }
                    }
                }
            }
        });
    })();
</script>
@endpush
