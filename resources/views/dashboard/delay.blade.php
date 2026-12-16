@extends('layouts.erp')

@section('title', 'Machine Performance — EPINDO ISO 9001')

@section('content')
@php
    $mpSummary = $machineMetrics['summary'];
    $worst10 = $machineMetrics['worst10'];
    $kpiPeriods = $kpi6Months['periods'] ?? [];
    $kpiRows = $kpi6Months['kpis'] ?? [];
    $mntDept = $kpi6Months['department'] ?? null;

    $kpis = [
        ['label' => 'Total SPK Dimonitor', 'val' => $kpi['total'], 'sub' => 'Aktif & Selesai', 'border' => 'border-l-[#4e73df]', 'text' => 'text-[#4e73df]'],
        ['label' => 'SPK Terlambat (Overdue)', 'val' => $kpi['overdue'], 'sub' => 'Butuh Tindakan', 'border' => 'border-l-[#e74a3b]', 'text' => 'text-[#e74a3b]'],
        ['label' => 'Rata-rata Keterlambatan', 'val' => number_format($kpi['avg_delay'], 1).' Hr', 'sub' => 'SPK Overdue', 'border' => 'border-l-[#f6c23e]', 'text' => 'text-amber-600'],
        ['label' => 'Jatuh Tempo Hari Ini', 'val' => $kpi['due_today'], 'sub' => $today->format('d-m-Y'), 'border' => 'border-l-[#36b9cc]', 'text' => 'text-cyan-700'],
        ['label' => 'Status Reschedule', 'val' => $kpi['pending_reschedule'].' / '.$kpi['approved_reschedule'], 'sub' => 'Pending / Approved', 'border' => 'border-l-purple-500', 'text' => 'text-purple-700'],
        ['label' => 'Kepatuhan SLA', 'val' => $kpi['sla_pct'].'%', 'sub' => 'Sesuai Komitmen', 'border' => 'border-l-[#1cc88a]', 'text' => 'text-[#1cc88a]'],
    ];
@endphp

<section class="space-y-5">
    {{-- Modern Hero Banner with Maintenance Illustration --}}
    <div class="relative overflow-hidden rounded-2xl border border-slate-800/20 bg-slate-900 text-white shadow-md">
        <img src="{{ asset('images/maintenance-hero.jpg') }}" alt="Machine Performance Banner"
             class="absolute inset-0 h-full w-full object-cover opacity-35 mix-blend-luminosity">
        <div class="absolute inset-0 bg-gradient-to-r from-slate-950/90 via-slate-900/80 to-indigo-950/75"></div>

        <div class="relative z-10 p-5 sm:p-6 flex flex-col lg:flex-row lg:items-center lg:justify-between gap-4">
            <div class="space-y-2 max-w-2xl">
                <div class="inline-flex items-center gap-2 rounded-full bg-white/10 px-3 py-1 text-[11px] font-semibold text-cyan-200 backdrop-blur">
                    <span class="h-2 w-2 rounded-full bg-emerald-400 animate-pulse"></span>
                    Dashboard Maintenance &amp; Keandalan Mesin · Live ERP
                </div>
                <h1 class="text-xl sm:text-2xl font-extrabold tracking-tight text-white">Machine Performance &amp; Maintenance Analytics</h1>
                <p class="text-xs text-slate-300 leading-relaxed">
                    Pemantauan real-time keandalan mesin (<span class="font-mono text-cyan-300">MTBF</span> &amp; <span class="font-mono text-amber-300">MTTR</span>) dari <span class="font-mono">project_epindo</span>, kepatuhan SLA SPK, serta tren pencapaian KPI Maintenance 6 bulan terakhir.
                </p>
                <div class="flex flex-wrap gap-2 pt-1 text-[11px]">
                    <span class="rounded-lg bg-white/10 px-2.5 py-1 font-mono">SLA: <strong class="text-emerald-300">{{ $kpi['sla_pct'] }}%</strong></span>
                    <span class="rounded-lg bg-white/10 px-2.5 py-1 font-mono">Avg MTBF: <strong class="text-cyan-300">{{ number_format($mpSummary['avg_mtbf_hours'], 1) }} j</strong></span>
                    <span class="rounded-lg bg-white/10 px-2.5 py-1 font-mono">Avg MTTR: <strong class="text-amber-300">{{ number_format($mpSummary['avg_mttr_hours'], 1) }} j</strong></span>
                    <span class="rounded-lg bg-white/10 px-2.5 py-1 font-mono">Downtime: <strong class="text-rose-300">{{ number_format($mpSummary['total_downtime_hours'], 1) }} j</strong></span>
                </div>
            </div>

            {{-- Action Buttons to Open Tables on Separate Pages --}}
            <div class="flex flex-wrap lg:flex-col gap-2 shrink-0">
                <a href="{{ route('dashboard.mtbf-table', request()->query()) }}"
                   class="px-4 py-2.5 rounded-xl bg-cyan-500 hover:bg-cyan-400 text-slate-950 text-xs font-extrabold flex items-center justify-between gap-3 shadow-sm transition">
                    <span class="flex items-center gap-2">
                        <i data-lucide="activity" class="w-4 h-4"></i>
                        Buka Tabel MTBF &amp; MTTR
                    </span>
                    <span class="rounded-md bg-slate-950/15 px-2 py-0.5 font-mono text-[10px]">{{ $mpSummary['total_machines'] }} Mesin</span>
                </a>
                <a href="{{ route('dashboard.sla-table', request()->query()) }}"
                   class="px-4 py-2.5 rounded-xl bg-white/15 hover:bg-white/25 text-white border border-white/20 text-xs font-extrabold flex items-center justify-between gap-3 backdrop-blur transition">
                    <span class="flex items-center gap-2">
                        <i data-lucide="clipboard-list" class="w-4 h-4"></i>
                        Buka Tabel Keterlambatan &amp; SLA
                    </span>
                    <span class="rounded-md bg-white/20 px-2 py-0.5 font-mono text-[10px]">{{ $rows->count() }} SPK</span>
                </a>
                <a href="{{ route('export.excel') }}"
                   class="px-4 py-2 rounded-xl bg-emerald-500/90 hover:bg-emerald-400 text-slate-950 text-xs font-extrabold flex items-center justify-center gap-2 transition">
                    <i data-lucide="file-spreadsheet" class="w-4 h-4"></i>
                    Export Rekap Excel
                </a>
            </div>
        </div>
    </div>

    {{-- Interactive Filter Bar with Quick Date Presets --}}
    <div class="epindo-card overflow-hidden">
        <div class="epindo-card-header flex flex-wrap items-center justify-between gap-2">
            <h2 class="text-sm font-bold text-[#5a5c69] flex items-center gap-1.5">
                <i data-lucide="sliders-horizontal" class="w-4 h-4 text-[#4e73df]"></i>
                Filter Interaktif
            </h2>
            <div class="flex flex-wrap items-center gap-1.5 text-[11px]">
                <span class="text-slate-400 mr-1">Cepat:</span>
                <button type="button" onclick="applyQuickRange('today')" class="px-2.5 py-1 rounded-md bg-slate-100 hover:bg-[#4e73df] hover:text-white font-semibold transition">Hari Ini</button>
                <button type="button" onclick="applyQuickRange('7d')" class="px-2.5 py-1 rounded-md bg-slate-100 hover:bg-[#4e73df] hover:text-white font-semibold transition">7 Hari</button>
                <button type="button" onclick="applyQuickRange('month')" class="px-2.5 py-1 rounded-md bg-slate-100 hover:bg-[#4e73df] hover:text-white font-semibold transition">Bulan Ini</button>
                <button type="button" onclick="applyQuickRange('prev_month')" class="px-2.5 py-1 rounded-md bg-slate-100 hover:bg-[#4e73df] hover:text-white font-semibold transition">Bulan Lalu</button>
                <button type="button" onclick="applyQuickRange('all')" class="px-2.5 py-1 rounded-md bg-slate-100 hover:bg-[#4e73df] hover:text-white font-semibold transition">Semua</button>
            </div>
        </div>
        <form method="GET" action="{{ route('dashboard.delay') }}" id="delay-filter-form" class="p-4 grid grid-cols-1 sm:grid-cols-12 gap-3 items-end text-xs">
            <div class="sm:col-span-2">
                <label class="block text-[11px] font-semibold text-slate-600 mb-1">Dari Tanggal</label>
                <input type="date" name="date_from" id="filter-date-from" value="{{ $filters['date_from'] }}" class="w-full px-3 py-2 bg-white border border-[#d1d3e2] rounded-lg text-xs text-slate-700 focus:outline-none focus:border-[#4e73df]">
            </div>
            <div class="sm:col-span-2">
                <label class="block text-[11px] font-semibold text-slate-600 mb-1">Sampai Tanggal</label>
                <input type="date" name="date_to" id="filter-date-to" value="{{ $filters['date_to'] }}" class="w-full px-3 py-2 bg-white border border-[#d1d3e2] rounded-lg text-xs text-slate-700 focus:outline-none focus:border-[#4e73df]">
            </div>
            <div class="sm:col-span-2">
                <label class="block text-[11px] font-semibold text-slate-600 mb-1">Line / Departemen</label>
                <select name="line" id="delay-filter-line" class="w-full px-3 py-2 bg-white border border-[#d1d3e2] rounded-lg text-xs text-slate-700">
                    <option value="ALL">Semua Line</option>
                    @foreach($lines as $ln)
                        <option value="{{ $ln }}" @selected($filters['line'] === $ln)>Line {{ $ln }}</option>
                    @endforeach
                </select>
            </div>
            <div class="sm:col-span-2">
                <label class="block text-[11px] font-semibold text-slate-600 mb-1">Status SLA</label>
                <select name="sla_status" class="w-full px-3 py-2 bg-white border border-[#d1d3e2] rounded-lg text-xs text-slate-700">
                    <option value="ALL" @selected($filters['sla_status'] === 'ALL')>Semua Status</option>
                    <option value="OVERDUE" @selected($filters['sla_status'] === 'OVERDUE')>Terlambat / Overdue</option>
                    <option value="DUE_TODAY" @selected($filters['sla_status'] === 'DUE_TODAY')>Jatuh Tempo Hari Ini</option>
                    <option value="IN_RESCHEDULE" @selected($filters['sla_status'] === 'IN_RESCHEDULE')>Dalam Reschedule</option>
                    <option value="ON_TRACK" @selected($filters['sla_status'] === 'ON_TRACK')>On-Track</option>
                    <option value="COMPLETED" @selected($filters['sla_status'] === 'COMPLETED')>Finish / Selesai</option>
                </select>
            </div>
            <div class="sm:col-span-2">
                <label class="block text-[11px] font-semibold text-slate-600 mb-1">Pencarian</label>
                <input type="text" name="q" value="{{ $filters['q'] }}" placeholder="No SPK / mesin..." class="w-full px-3 py-2 bg-white border border-[#d1d3e2] rounded-lg text-xs text-slate-700">
            </div>
            <div class="sm:col-span-2 flex gap-1.5">
                <button type="submit" class="flex-1 px-3 py-2 btn-epindo-green rounded-lg font-bold flex items-center justify-center gap-1 shadow-2xs">
                    <i data-lucide="search" class="w-3.5 h-3.5"></i> Tampilkan
                </button>
                <a href="{{ route('dashboard.delay') }}" class="px-3 py-2 bg-slate-100 hover:bg-slate-200 text-slate-600 rounded-lg font-semibold">Reset</a>
            </div>
        </form>
    </div>

    {{-- SLA KPI Cards --}}
    <div class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-6 gap-3">
        @foreach($kpis as $k)
            <div class="epindo-card border-l-4 {{ $k['border'] }} p-3.5 transition hover:-translate-y-0.5 hover:shadow-md">
                <div class="text-[10px] font-bold uppercase {{ $k['text'] }}">{{ $k['label'] }}</div>
                <div class="text-xl font-extrabold font-mono text-slate-700 mt-1">{{ $k['val'] }}</div>
                <div class="text-[10px] text-slate-400 mt-0.5">{{ $k['sub'] }}</div>
            </div>
        @endforeach
    </div>

    {{-- Machine Performance Summary Cards (MTBF & MTTR) --}}
    <div class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-5 gap-3">
        <div class="epindo-card border-l-4 border-l-[#4e73df] p-3.5 transition hover:-translate-y-0.5 hover:shadow-md">
            <div class="text-[10px] font-bold uppercase text-[#4e73df]">Mesin Tercatat</div>
            <div class="text-xl font-extrabold font-mono text-slate-700 mt-1">{{ $mpSummary['total_machines'] }}</div>
            <div class="text-[10px] text-slate-400 mt-0.5">Memiliki histori MTC</div>
        </div>
        <div class="epindo-card border-l-4 border-l-[#e74a3b] p-3.5 transition hover:-translate-y-0.5 hover:shadow-md">
            <div class="text-[10px] font-bold uppercase text-[#e74a3b]">Total Kejadian</div>
            <div class="text-xl font-extrabold font-mono text-slate-700 mt-1">{{ number_format($mpSummary['total_failures'], 0, ',', '.') }}</div>
            <div class="text-[10px] text-slate-400 mt-0.5">Stop Line &amp; Repair</div>
        </div>
        <div class="epindo-card border-l-4 border-l-[#f6c23e] p-3.5 transition hover:-translate-y-0.5 hover:shadow-md">
            <div class="text-[10px] font-bold uppercase text-amber-600">Total Downtime (Stop)</div>
            <div class="text-xl font-extrabold font-mono text-slate-700 mt-1">{{ number_format($mpSummary['total_downtime_hours'], 2) }} Jam</div>
            <div class="text-[10px] text-slate-400 mt-0.5">Hanya status Stop · Repair: {{ number_format($mpSummary['total_repair_hours'] ?? 0, 2) }} Jam</div>
        </div>
        <div class="epindo-card border-l-4 border-l-[#1cc88a] p-3.5 transition hover:-translate-y-0.5 hover:shadow-md">
            <div class="text-[10px] font-bold uppercase text-[#1cc88a]">Rata-rata MTBF</div>
            <div class="text-xl font-extrabold font-mono text-slate-700 mt-1">{{ number_format($mpSummary['avg_mtbf_hours'], 2) }} Jam</div>
            <div class="text-[10px] text-slate-400 mt-0.5">Mean Time Between Failures</div>
        </div>
        <div class="epindo-card border-l-4 border-l-[#36b9cc] p-3.5 transition hover:-translate-y-0.5 hover:shadow-md">
            <div class="text-[10px] font-bold uppercase text-cyan-700">Rata-rata MTTR</div>
            <div class="text-xl font-extrabold font-mono text-slate-700 mt-1">{{ number_format($mpSummary['avg_mttr_hours'], 2) }} Jam</div>
            <div class="text-[10px] text-slate-400 mt-0.5">Mean Time To Repair</div>
        </div>
    </div>

    {{-- Interactive Chart: 10 Mesin Paling Tidak Bagus --}}
    <div class="epindo-card overflow-hidden">
        <div class="epindo-card-header flex flex-wrap items-center justify-between gap-2">
            <div>
                <h3 class="text-sm font-bold text-[#e74a3b]">10 Mesin Paling Tidak Bagus (Frekuensi Kerusakan Tertinggi — MTBF vs MTTR)</h3>
                <p class="text-[11px] text-slate-400">Klik tombol mode di kanan untuk memfokuskan metrik pada grafik</p>
            </div>
            <div class="flex flex-wrap items-center gap-1.5 text-[11px]">
                <button type="button" onclick="setWorstMode('all', this)" class="worst-mode-btn px-2.5 py-1 rounded-md bg-[#4e73df] text-white font-bold">Semua Metrik</button>
                <button type="button" onclick="setWorstMode('mttr', this)" class="worst-mode-btn px-2.5 py-1 rounded-md bg-slate-100 text-slate-700 font-semibold">Fokus MTTR</button>
                <button type="button" onclick="setWorstMode('mtbf', this)" class="worst-mode-btn px-2.5 py-1 rounded-md bg-slate-100 text-slate-700 font-semibold">Fokus MTBF</button>
                <a href="{{ route('dashboard.mtbf-table', request()->query()) }}" class="ml-1 px-3 py-1 rounded-md bg-cyan-50 text-cyan-700 border border-cyan-200 font-bold hover:bg-cyan-100">
                    Buka Tabel Lengkap &rarr;
                </a>
            </div>
        </div>
        <div class="p-5">
            @if($worst10->isNotEmpty())
                <div class="h-[340px] relative">
                    <canvas id="chart-worst-machines"></canvas>
                </div>
            @else
                <p class="py-8 text-center text-slate-400 text-xs">Tidak ada data kerusakan mesin pada filter ini.</p>
            @endif
        </div>
    </div>

    {{-- Interactive Charts: Line Performance & Aging --}}
    <div class="grid grid-cols-1 lg:grid-cols-12 gap-5">
        <div class="lg:col-span-7 epindo-card overflow-hidden">
            <div class="epindo-card-header flex items-center justify-between">
                <h3 class="text-sm font-bold text-[#4e73df]">Kinerja &amp; Keterlambatan per Line Produksi (Klik Bar untuk Filter)</h3>
                <div class="flex items-center gap-2">
                    @if($filters['line'] !== 'ALL')
                        <span class="px-2 py-0.5 bg-blue-100 text-[#4e73df] rounded text-[11px] font-bold">Line {{ $filters['line'] }}</span>
                    @endif
                    <a href="{{ route('dashboard.sla-table', request()->query()) }}" class="text-[11px] font-bold text-[#4e73df] hover:underline">Buka Tabel SLA &rarr;</a>
                </div>
            </div>
            <div class="p-5 h-[270px] relative">
                <canvas id="chart-line-performance"></canvas>
            </div>
        </div>

        <div class="lg:col-span-5 epindo-card overflow-hidden">
            <div class="epindo-card-header">
                <h3 class="text-sm font-bold text-[#4e73df]">Aging Keterlambatan Pekerjaan</h3>
            </div>
            <div class="p-5 h-[270px] relative flex items-center justify-center">
                <canvas id="chart-aging-doughnut"></canvas>
            </div>
        </div>
    </div>

    {{-- Pencapaian KPI Maintenance 6 Bulan Ke Belakang --}}
    <div class="epindo-card overflow-hidden">
        <div class="epindo-card-header flex flex-wrap items-center justify-between gap-2">
            <div>
                <h3 class="text-sm font-bold text-[#4e73df] flex items-center gap-1.5">
                    <i data-lucide="trending-up" class="w-4 h-4 text-[#1cc88a]"></i>
                    Pencapaian KPI Departemen Maintenance — 6 Bulan Terakhir
                </h3>
                <p class="text-[11px] text-slate-400">Tren skor total bulanan dan rincian capaian per indikator KPI Maintenance</p>
            </div>
            @if($mntDept)
                <a href="{{ route('actuals.index', ['department' => $mntDept->id]) }}" class="px-3 py-1.5 rounded-lg bg-[#4e73df] text-white text-xs font-bold hover:opacity-90">
                    Input / Update Realisasi KPI &rarr;
                </a>
            @endif
        </div>

        @if(!empty($kpiPeriods))
            <div class="p-5 grid grid-cols-1 lg:grid-cols-12 gap-5 items-start">
                <div class="lg:col-span-4">
                    <div class="text-xs font-bold text-slate-600 mb-2">Tren Skor Total Maintenance (%)</div>
                    <div class="h-[240px] relative">
                        <canvas id="chart-kpi-6months"></canvas>
                    </div>
                </div>
                <div class="lg:col-span-8 overflow-x-auto">
                    <table class="w-full text-left border-collapse text-xs">
                        <thead>
                            <tr class="bg-[#f8f9fc] text-slate-600 border-b border-[#e3e6f0] font-bold text-[11px]">
                                <th class="py-2 px-2.5 border-r border-[#e3e6f0]">Kode</th>
                                <th class="py-2 px-2.5 border-r border-[#e3e6f0] min-w-[180px]">Indikator KPI</th>
                                <th class="py-2 px-2.5 border-r border-[#e3e6f0] text-right">Bobot</th>
                                @foreach($kpiPeriods as $kp)
                                    <th class="py-2 px-2 border-r border-[#e3e6f0] text-center whitespace-nowrap">{{ $kp['short'] }}</th>
                                @endforeach
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-[#e3e6f0]">
                            @foreach($kpiRows as $kr)
                                @php $mk = $kr['kpi']; @endphp
                                <tr class="hover:bg-[#f8f9fc]">
                                    <td class="py-2 px-2.5 border-r border-[#e3e6f0] font-mono font-bold text-[#4e73df]">{{ $mk->code }}</td>
                                    <td class="py-2 px-2.5 border-r border-[#e3e6f0] font-medium text-slate-700">{{ $mk->name }}</td>
                                    <td class="py-2 px-2.5 border-r border-[#e3e6f0] text-right font-mono">{{ number_format((float) $mk->weight, 0) }}%</td>
                                    @foreach($kpiPeriods as $kp)
                                        @php
                                            $cell = $kr['cells'][$kp['id']] ?? null;
                                            $ach = $cell['achievement_pct'] ?? null;
                                        @endphp
                                        <td class="py-2 px-2 border-r border-[#e3e6f0] text-center font-mono">
                                            @if($ach !== null)
                                                <span class="px-1.5 py-0.5 rounded text-[10px] font-bold {{ $ach >= 100 ? 'bg-emerald-100 text-emerald-700' : ($ach >= 80 ? 'bg-amber-100 text-amber-700' : 'bg-rose-100 text-rose-700') }}">
                                                    {{ number_format($ach, 0) }}%
                                                </span>
                                            @else
                                                <span class="text-slate-300">-</span>
                                            @endif
                                        </td>
                                    @endforeach
                                </tr>
                            @endforeach
                            <tr class="bg-slate-50 font-bold border-t border-slate-300">
                                <td class="py-2 px-2.5 border-r border-[#e3e6f0]" colspan="2">Total Skor KPI Maintenance</td>
                                <td class="py-2 px-2.5 border-r border-[#e3e6f0] text-right font-mono">100%</td>
                                @foreach($kpiPeriods as $kp)
                                    <td class="py-2 px-2 border-r border-[#e3e6f0] text-center font-mono text-[#4e73df]">
                                        {{ $kp['filled_count'] > 0 ? number_format($kp['total_score'], 1) : '-' }}
                                    </td>
                                @endforeach
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>
        @else
            <p class="p-6 text-center text-xs text-slate-400">Belum ada data periode KPI Maintenance untuk 6 bulan terakhir.</p>
        @endif
    </div>
</section>
@endsection

@push('scripts')
<script>
function applyQuickRange(preset) {
    const fromEl = document.getElementById('filter-date-from');
    const toEl = document.getElementById('filter-date-to');
    const form = document.getElementById('delay-filter-form');
    if (!fromEl || !toEl || !form) return;

    const now = new Date();
    const fmt = (d) => d.toISOString().slice(0, 10);

    if (preset === 'today') {
        fromEl.value = fmt(now);
        toEl.value = fmt(now);
    } else if (preset === '7d') {
        const s = new Date(now);
        s.setDate(s.getDate() - 6);
        fromEl.value = fmt(s);
        toEl.value = fmt(now);
    } else if (preset === 'month') {
        const s = new Date(now.getFullYear(), now.getMonth(), 1);
        const e = new Date(now.getFullYear(), now.getMonth() + 1, 0);
        fromEl.value = fmt(s);
        toEl.value = fmt(e);
    } else if (preset === 'prev_month') {
        const s = new Date(now.getFullYear(), now.getMonth() - 1, 1);
        const e = new Date(now.getFullYear(), now.getMonth(), 0);
        fromEl.value = fmt(s);
        toEl.value = fmt(e);
    } else {
        fromEl.value = '';
        toEl.value = '';
    }
    form.submit();
}

let worstChartInstance = null;
function setWorstMode(mode, btn) {
    document.querySelectorAll('.worst-mode-btn').forEach(b => {
        b.classList.remove('bg-[#4e73df]', 'text-white', 'font-bold');
        b.classList.add('bg-slate-100', 'text-slate-700', 'font-semibold');
    });
    if (btn) {
        btn.classList.remove('bg-slate-100', 'text-slate-700', 'font-semibold');
        btn.classList.add('bg-[#4e73df]', 'text-white', 'font-bold');
    }
    if (!worstChartInstance) return;

    worstChartInstance.data.datasets[0].hidden = (mode === 'mtbf');
    worstChartInstance.data.datasets[1].hidden = (mode === 'mtbf');
    worstChartInstance.data.datasets[2].hidden = (mode === 'mttr');
    worstChartInstance.update();
}

document.addEventListener('DOMContentLoaded', () => {
    const worstMachines = @json($machineMetrics['worst10']->values());
    const worstEl = document.getElementById('chart-worst-machines');
    if (worstEl && window.Chart && worstMachines.length > 0) {
        const worstLabels = worstMachines.map(m => `[${m.line}] ${m.nama_mesin}`);
        worstChartInstance = new window.Chart(worstEl.getContext('2d'), {
            type: 'bar',
            data: {
                labels: worstLabels,
                datasets: [
                    {
                        label: 'Total Kejadian (x)',
                        data: worstMachines.map(m => m.total_failures),
                        yAxisID: 'yCount',
                        backgroundColor: '#e74a3bcc',
                        borderColor: '#e74a3b',
                        borderWidth: 1,
                        borderRadius: 4,
                    },
                    {
                        label: 'MTTR (Jam)',
                        data: worstMachines.map(m => m.mttr_hours),
                        yAxisID: 'yCount',
                        backgroundColor: '#f6c23ecc',
                        borderColor: '#f6c23e',
                        borderWidth: 1,
                        borderRadius: 4,
                    },
                    {
                        label: 'MTBF (Jam)',
                        data: worstMachines.map(m => m.mtbf_hours),
                        yAxisID: 'yMtbf',
                        type: 'line',
                        borderColor: '#4e73df',
                        backgroundColor: '#4e73df22',
                        borderWidth: 2,
                        pointRadius: 3,
                        tension: 0.25,
                    }
                ]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                interaction: { mode: 'index', intersect: false },
                plugins: {
                    legend: { position: 'bottom' },
                    tooltip: {
                        callbacks: {
                            afterBody: (items) => {
                                const idx = items[0]?.dataIndex ?? 0;
                                const m = worstMachines[idx];
                                if (!m) return [];
                                return [
                                    `Downtime (Stop): ${Number(m.total_downtime_hours).toLocaleString('id-ID')} Jam`,
                                    `Repair (Non-Stop): ${Number(m.total_repair_hours).toLocaleString('id-ID')} Jam`,
                                    `Availability: ${m.availability_pct}%`
                                ];
                            }
                        }
                    }
                },
                scales: {
                    x: {
                        grid: { display: false },
                        ticks: {
                            font: { size: 10 },
                            callback: function (val) {
                                const lbl = this.getLabelForValue(val);
                                return lbl.length > 26 ? lbl.slice(0, 24) + '…' : lbl;
                            }
                        }
                    },
                    yCount: {
                        type: 'linear',
                        position: 'left',
                        beginAtZero: true,
                        title: { display: true, text: 'Kejadian (x) / MTTR (Jam)', color: '#e74a3b' },
                        ticks: { font: { size: 10 } }
                    },
                    yMtbf: {
                        type: 'linear',
                        position: 'right',
                        beginAtZero: true,
                        grid: { drawOnChartArea: false },
                        title: { display: true, text: 'MTBF (Jam)', color: '#4e73df' },
                        ticks: { font: { size: 10 } }
                    }
                }
            }
        });
    }

    const lineData = @json($charts['by_line']);
    const agingData = @json($charts['aging']);
    const currentLine = @json($filters['line']);

    const barEl = document.getElementById('chart-line-performance');
    if (barEl && window.Chart) {
        new window.Chart(barEl.getContext('2d'), {
            type: 'bar',
            data: {
                labels: lineData.labels,
                datasets: [
                    { label: 'On-Track / Finish', data: lineData.on_time, backgroundColor: '#1cc88a', borderRadius: 4 },
                    { label: 'Jatuh Tempo Hari Ini', data: lineData.due_today, backgroundColor: '#f6c23e', borderRadius: 4 },
                    { label: 'Terlambat (Overdue)', data: lineData.overdue, backgroundColor: '#e74a3b', borderRadius: 4 }
                ]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                onClick: (_, elements) => {
                    if (elements.length > 0) {
                        const clicked = lineData.labels[elements[0].index];
                        const select = document.getElementById('delay-filter-line');
                        select.value = (currentLine === clicked) ? 'ALL' : clicked;
                        document.getElementById('delay-filter-form').submit();
                    }
                },
                plugins: { legend: { position: 'bottom' } },
                scales: {
                    x: { stacked: true, grid: { display: false } },
                    y: { stacked: true, beginAtZero: true, ticks: { stepSize: 1 } }
                }
            }
        });
    }

    const doughEl = document.getElementById('chart-aging-doughnut');
    if (doughEl && window.Chart) {
        new window.Chart(doughEl.getContext('2d'), {
            type: 'doughnut',
            data: {
                labels: ['On-Track / Finish', 'Terlambat 1–3 Hari', 'Terlambat 4–7 Hari', 'Terlambat > 7 Hari'],
                datasets: [{
                    data: [agingData.on_track, agingData.days_1_3, agingData.days_4_7, agingData.days_over_7],
                    backgroundColor: ['#1cc88a', '#f6c23e', '#fd7e14', '#e74a3b'],
                    borderWidth: 2,
                    borderColor: '#FFFFFF'
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                cutout: '62%',
                plugins: { legend: { position: 'bottom' } }
            }
        });
    }

    const kpiPeriods = @json($kpiPeriods);
    const kpiChartEl = document.getElementById('chart-kpi-6months');
    if (kpiChartEl && window.Chart && kpiPeriods.length > 0) {
        new window.Chart(kpiChartEl.getContext('2d'), {
            type: 'line',
            data: {
                labels: kpiPeriods.map(p => p.short),
                datasets: [{
                    label: 'Skor Total KPI (%)',
                    data: kpiPeriods.map(p => p.filled_count > 0 ? p.total_score : null),
                    borderColor: '#1cc88a',
                    backgroundColor: '#1cc88a22',
                    borderWidth: 2.5,
                    pointRadius: 4,
                    pointHoverRadius: 6,
                    tension: 0.3,
                    fill: true,
                    spanGaps: true,
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: { legend: { display: false } },
                scales: {
                    y: { beginAtZero: true, suggestedMax: 110, ticks: { font: { size: 10 } } },
                    x: { grid: { display: false }, ticks: { font: { size: 10 } } }
                }
            }
        });
    }
});
</script>
@endpush
