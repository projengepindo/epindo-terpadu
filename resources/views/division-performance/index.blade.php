@extends('layouts.app')

@section('title', 'Performa Keuangan Divisi')
@section('subtitle', 'Pendapatan, Biaya, dan Laba/Rugi per Divisi — Satuan Rupiah')

@section('content')
    <div class="mb-6 flex flex-wrap items-center justify-between gap-3">
        <div>
            <h2 class="text-lg font-bold text-slate-900">Performa Keuangan Divisi</h2>
            <p class="text-xs text-slate-500">Pendapatan, biaya, dan laba/rugi per divisi dalam satuan Rupiah. Data dikumpulkan dari realisasi KPI keuangan dan target penjualan.</p>
        </div>

        <div class="flex items-center gap-2">
            <form method="GET" action="{{ route('division-performance') }}" class="flex items-center gap-2">
                <select name="period" id="period" onchange="this.form.submit()" class="text-sm bg-white border border-slate-200 rounded-lg px-3 py-1.5 focus:ring-2 focus:ring-blue-500 focus:border-blue-500 outline-none">
                    @foreach ($periods as $p)
                        <option value="{{ $p->id }}" {{ $period->id === $p->id ? 'selected' : '' }}>
                            {{ $p->monthName ?? \Carbon\Carbon::createFromDate($p->year, $p->month, 1)->locale('id')->translatedFormat('F Y') }}
                        </option>
                    @endforeach
                </select>
            </form>

            <a href="{{ route('division-performance') }}" class="text-xs bg-slate-100 hover:bg-slate-200 text-slate-700 px-3 py-1.5 rounded-lg font-medium transition">
                Reset
            </a>
        </div>
    </div>

    <!-- Keterbatasan data -->
    <div class="mb-6 rounded-xl border border-amber-100 bg-amber-50 p-4">
        <div class="flex items-start gap-3">
            <div class="mt-0.5 shrink-0">
                <svg class="h-5 w-5 text-amber-600/70" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z" />
                </svg>
            </div>
            <div class="text-sm text-amber-800">
                <p class="font-semibold">Catatan metodologi</p>
                <ul class="list-disc list-inside text-xs mt-1 space-y-1 text-amber-700">
                    <li>Pendapatan = total DPP invoice ERP pada bulan periode (Rp {{ number_format($invoiceDpp, 0, ',', '.') }}), dibagi ke departemen menurut porsi dm² bersih (Surat Jalan status sent/invoiced − Part Return)</li>
                    @unless ($invoiceAvailable)
                        <li class="font-semibold">Data invoice ERP tidak dapat dibaca. Pendapatan ditampilkan 0.</li>
                    @endunless
                    <li>Biaya = jumlah realisasi KPI keuangan (perspective "financial") per departemen, dikonversi ke Rupiah berdasarkan satuan</li>
                    <li>Biaya non-moneter (persen, unit fisik tanpa tarif) ditampilkan sebagai indikator saja dan tidak dihitung dalam total biaya</li>
                    <li>Tarif biaya utilitas (asumsi, belum dari data ERP): air Rp 15.000/m³, listrik Rp 1.400/kWh, kimia Rp 75.000/kg</li>
                </ul>
            </div>
        </div>
    </div>

    <!-- Grand Total Cards -->
    <div class="grid gap-4 md:grid-cols-4 mb-6">
        <div class="rounded-xl bg-white p-5 shadow-sm border border-slate-200">
            <p class="text-xs font-semibold text-slate-500 uppercase tracking-wider">Total Pendapatan</p>
            <div class="mt-1 flex items-baseline gap-1">
                <span class="text-2xl font-bold text-emerald-700">Rp </span>
                <span class="text-3xl font-extrabold text-emerald-700">{{ number_format($grandRevenue, 0, ',', '.') }}</span>
            </div>
            <p class="text-[10px] text-slate-400 mt-1">Periode {{ $period->monthName ?? '' }} {{ $period->year }}</p>
        </div>

        <div class="rounded-xl bg-white p-5 shadow-sm border border-slate-200">
            <p class="text-xs font-semibold text-slate-500 uppercase tracking-wider">Total Biaya</p>
            <div class="mt-1 flex items-baseline gap-1">
                <span class="text-2xl font-bold text-rose-600">Rp </span>
                <span class="text-3xl font-extrabold text-rose-600">{{ number_format($grandCost, 0, ',', '.') }}</span>
            </div>
            <p class="text-[10px] text-slate-400 mt-1">Seluruh divisi yang visible</p>
        </div>

        <div class="rounded-xl bg-white p-5 shadow-sm border border-slate-200">
            <p class="text-xs font-semibold text-slate-500 uppercase tracking-wider">Laba / Rugi</p>
            <div class="mt-1 flex items-baseline gap-1">
                <span class="text-2xl font-bold {{ $grandProfit >= 0 ? 'text-emerald-700' : 'text-rose-600' }}">Rp </span>
                <span class="text-3xl font-extrabold {{ $grandProfit >= 0 ? 'text-emerald-700' : 'text-rose-600' }}">{{ number_format(abs($grandProfit), 0, ',', '.') }}</span>
            </div>
            <span class="inline-block mt-1 px-2 py-0.5 rounded-full text-[10px] font-semibold {{ $grandProfit >= 0 ? 'bg-emerald-100 text-emerald-700' : 'bg-rose-100 text-rose-700' }}">
                {{ $grandProfit >= 0 ? 'LABA' : 'RUGI' }}
            </span>
        </div>

        <div class="rounded-xl bg-white p-5 shadow-sm border border-slate-200">
            <p class="text-xs font-semibold text-slate-500 uppercase tracking-wider">Margin Laba</p>
            <div class="mt-1 flex items-baseline gap-1">
                <span class="text-3xl font-extrabold text-slate-900">{{ number_format($grandMargin, 1) }}</span>
                <span class="text-xl font-bold text-slate-600">%</span>
            </div>
            <p class="text-[10px] text-slate-400 mt-1">Laba ÷ Pendapatan</p>
        </div>
    </div>

    <!-- Chart: Pendapatan vs Biaya per Divisi -->
    <div class="mb-6 rounded-xl bg-white p-5 shadow-sm border border-slate-200">
        <h3 class="text-sm font-bold text-slate-900 mb-4">Perbandingan Pendapatan vs Biaya per Divisi</h3>
        <div class="h-64">
            <canvas id="divisionChart"></canvas>
        </div>
    </div>

    <!-- Tabel detail per divisi -->
    <div class="mb-6">
        <h3 class="text-sm font-bold text-slate-900 mb-4">Detail per Divisi</h3>
        <div class="overflow-x-auto rounded-xl border border-slate-200 bg-white shadow-sm">
            <table class="w-full text-sm text-left border-collapse">
                <thead>
                <tr class="bg-slate-50 text-slate-600">
                    <th class="px-4 py-3 font-semibold border-b border-slate-200">Divisi</th>
                    <th class="px-4 py-3 font-semibold border-b border-slate-200 text-right">Departemen</th>
                    <th class="px-4 py-3 font-semibold border-b border-slate-200 text-right">Pendapatan (Rp)</th>
                    <th class="px-4 py-3 font-semibold border-b border-slate-200 text-right">Biaya (Rp)</th>
                    <th class="px-4 py-3 font-semibold border-b border-slate-200 text-right">Laba/Rugi (Rp)</th>
                    <th class="px-4 py-3 font-semibold border-b border-slate-200 text-right">Margin</th>
                    <th class="px-4 py-3 font-semibold border-b border-slate-200 text-center">Detail</th>
                </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                @foreach ($divisionPerformance as $dp)
                    @php
                        $deptCount = count($dp['departments']);
                        $bg = $loop->even ? 'bg-slate-50/50' : 'bg-white';
                    @endphp
                    <tr class="{{ $bg }} group hover:bg-slate-100/50 transition">
                        <td class="px-4 py-3 border-b border-slate-100 font-medium text-slate-900">
                            {{ $dp['division']->name }}
                            <span class="ml-2 inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[10px] font-semibold bg-blue-100 text-blue-700">
                                {{ $dp['division']->code }}
                            </span>
                        </td>
                        <td class="px-4 py-3 border-b border-slate-100 text-right text-slate-600">{{ $deptCount }}</td>
                        <td class="px-4 py-3 border-b border-slate-100 text-right font-mono text-slate-800">{{ number_format($dp['total_revenue'], 0, ',', '.') }}</td>
                        <td class="px-4 py-3 border-b border-slate-100 text-right font-mono text-slate-800">{{ number_format($dp['total_cost'], 0, ',', '.') }}</td>
                        <td class="px-4 py-3 border-b border-slate-100 text-right font-mono font-bold {{ $dp['total_profit'] >= 0 ? 'text-emerald-700' : 'text-rose-600' }}">
                            {{ number_format(abs($dp['total_profit']), 0, ',', '.') }}
                            {{ $dp['total_profit'] >= 0 ? '+' : '−' }}
                        </td>
                        <td class="px-4 py-3 border-b border-slate-100 text-right font-mono text-slate-800">{{ number_format($dp['profit_margin'], 1) }}%</td>
                        <td class="px-4 py-3 border-b border-slate-100 text-center">
                            <button type="button"
                                    onclick="toggleDeptDetail('div-{{ $dp['division']->id }}')"
                                    class="text-xs text-blue-600 hover:text-blue-800 font-medium underline decoration-blue-200 hover:decoration-blue-600">
                                Lihat rincian
                            </button>
                        </td>
                    </tr>

                    <!-- Departemen detail row -->
                    <tr id="div-{{ $dp['division']->id }}" class="hidden bg-slate-50">
                        <td colspan="7" class="px-4 py-3 border-b border-slate-100">
                            <div class="grid gap-4 md:grid-cols-{{ min(count($dp['departments']), 3) }} sm:grid-cols-2">
                                @foreach ($dp['departments'] as $d)
                                    <div class="rounded-xl border border-slate-200 p-4 bg-white">
                                        <div class="flex justify-between items-start mb-3">
                                            <div>
                                                <h4 class="font-bold text-slate-900">{{ $d['department']->name }}</h4>
                                                <p class="text-[10px] text-slate-500 uppercase tracking-wider">{{ $d['department']->code }}</p>
                                            </div>
                                            <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[10px] font-semibold
                                                            {{ $d['profit'] >= 0 ? 'bg-emerald-100 text-emerald-700' : 'bg-rose-100 text-rose-700' }}">
                                                {{ $d['profit'] >= 0 ? '+' : '−' }} {{ number_format(abs($d['profit']), 0, ',', '.') }}
                                            </span>
                                        </div>

                                        <div class="space-y-2">
                                            <div class="flex justify-between text-xs">
                                                <span class="text-slate-500">Pengiriman (dm²)</span>
                                                <span class="font-mono text-slate-800 text-right">{{ number_format($d['shipment_dm2'], 2) }}</span>
                                            </div>
                                            <div class="flex justify-between text-xs">
                                                <span class="text-slate-500">Retur (dm²)</span>
                                                <span class="font-mono text-slate-800 text-right">{{ number_format($d['return_dm2'], 2) }}</span>
                                            </div>
                                            <div class="flex justify-between text-xs">
                                                <span class="text-slate-500">Bersih (dm²)</span>
                                                <span class="font-mono text-slate-800 text-right">{{ number_format($d['revenue_dm2'], 2) }}</span>
                                            </div>
                                            <div class="flex justify-between text-xs">
                                                <span class="text-slate-500">Pendapatan</span>
                                                <span class="font-mono text-slate-800 text-right">{{ number_format($d['revenue'], 0, ',', '.') }}</span>
                                            </div>
                                            <div class="flex justify-between text-xs">
                                                <span class="text-slate-500">Biaya</span>
                                                <span class="font-mono text-slate-800 text-right">{{ number_format($d['cost'], 0, ',', '.') }}</span>
                                            </div>
                                            <div class="flex justify-between text-xs font-bold">
                                                <span class="text-slate-900">Laba/Rugi</span>
                                                <span class="font-mono {{ $d['profit'] >= 0 ? 'text-emerald-700' : 'text-rose-600' }} text-right">{{ number_format(abs($d['profit']), 0, ',', '.') }}</span>
                                            </div>
                                        </div>

                                        @if (count($d['cost_details']) > 0)
                                            <div class="mt-3">
                                                <p class="text-[10px] font-semibold text-slate-600 uppercase mb-1">Rincian Biaya</p>
                                                <ul class="space-y-1">
                                                    @foreach ($d['cost_details'] as $cd)
                                                        <li class="flex justify-between text-xs p-1.5 rounded {{ $cd['is_monetary'] ? 'bg-emerald-50 border border-emerald-100' : 'bg-slate-100 border border-slate-200' }}">
                                                            <span class="text-slate-600">{{ $cd['kpi_code'] }}</span>
                                                            <span class="text-slate-700">{{ number_format($cd['value'], 2) }} {{ $cd['unit'] }}</span>
                                                            @if ($cd['is_monetary'])
                                                                <span class="font-mono text-emerald-700">{{ number_format($cd['cost_rp'], 0, ',', '.') }}</span>
                                                            @else
                                                                <span class="text-slate-400 italic">non-moneter</span>
                                                            @endif
                                                        </li>
                                                    @endforeach
                                                </ul>
                                            </div>
                                        @endif
                                    </div>
                                @endforeach
                            </div>
                        </td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
    </div>

    <!-- Grand total row -->
    <div class="mt-6 rounded-xl bg-slate-900 p-5 shadow-sm">
        <div class="flex flex-wrap items-center justify-between gap-4 text-sm">
            <div>
                <p class="text-slate-400 text-xs uppercase tracking-wider font-semibold">Grand Total</p>
                <p class="text-base font-bold text-white">Pendapatan: <span class="text-emerald-400">Rp {{ number_format($grandRevenue, 0, ',', '.') }}</span> &nbsp;|&nbsp; Biaya: <span class="text-rose-400">Rp {{ number_format($grandCost, 0, ',', '.') }}</span></p>
            </div>
            <div class="flex items-baseline gap-1">
                <span class="text-2xl font-extrabold text-white">{{ $grandProfit >= 0 ? '+' : '−' }}</span>
                <span class="text-3xl font-bold {{ $grandProfit >= 0 ? 'text-emerald-400' : 'text-rose-400' }}">{{ number_format(abs($grandProfit), 0, ',', '.') }}</span>
                <span class="ml-2 text-slate-300 font-bold">{{ number_format($grandMargin, 1) }}% margin</span>
            </div>
        </div>
    </div>
@endsection

@push('scripts')
    <script>
        document.addEventListener('DOMContentLoaded', function () {
            const ctx = document.getElementById('divisionChart');
            if (!ctx) return;

            const labels = @json(array_column(array_map(fn($d) => $d['division']->name, $divisionPerformance), 0));
            const revenue = @json(array_column(array_map(fn($d) => (float) $d['total_revenue'], $divisionPerformance), 0));
            const cost = @json(array_column(array_map(fn($d) => (float) $d['total_cost'], $divisionPerformance), 0));

            new Chart(ctx, {
                type: 'bar',
                data: {
                    labels: labels,
                    datasets: [
                        {
                            label: 'Pendapatan (Rp)',
                            data: revenue,
                            backgroundColor: '#10b981',
                            borderColor: '#059669',
                            borderWidth: 1,
                        },
                        {
                            label: 'Biaya (Rp)',
                            data: cost,
                            backgroundColor: '#ef4444',
                            borderColor: '#dc2626',
                            borderWidth: 1,
                        },
                    ],
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    plugins: {
                        legend: { position: 'top' },
                        title: {
                            display: false,
                        },
                        tooltip: {
                            callbacks: {
                                label: function (context) {
                                    let value = context.parsed.y.toLocaleString('id-ID', { minimumFractionDigits: 0, maximumFractionDigits: 0 });
                                    return context.dataset.label + ': Rp ' + value;
                                },
                            },
                        },
                    },
                    scales: {
                        y: {
                            beginAtZero: true,
                            ticks: {
                                callback: function (value) {
                                    return 'Rp ' + value.toLocaleString('id-ID');
                                },
                            },
                            title: {
                                display: true,
                                text: 'Rupiah',
                            },
                        },
                        x: {
                            title: {
                                display: true,
                                text: 'Divisi',
                            },
                        },
                    },
                },
            });
        });

        function toggleDeptDetail(id) {
            const el = document.getElementById(id);
            if (el) {
                el.classList.toggle('hidden');
            }
        }
    </script>
@endpush
