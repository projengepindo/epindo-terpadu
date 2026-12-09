@extends('layouts.erp')

@section('title', 'Sistem KPI OPAC & Sinkronisasi Server Induk — EPINDO')

@section('content')
@php
    $months = [
        1 => 'Januari', 2 => 'Februari', 3 => 'Maret', 4 => 'April',
        5 => 'Mei', 6 => 'Juni', 7 => 'Juli', 8 => 'Agustus',
        9 => 'September', 10 => 'Oktober', 11 => 'November', 12 => 'Desember',
    ];
    $lines = ['PZ6', 'PZIR', 'PN1', 'PBR', 'PHC', 'PEN'];
    $tabBtn = fn (string $k) => $activeTab === $k
        ? 'px-4 py-2.5 text-xs font-bold text-white bg-[#4e73df] rounded-md shadow-2xs flex items-center gap-1.5'
        : 'px-4 py-2.5 text-xs font-semibold text-slate-600 bg-white hover:bg-slate-50 border border-[#e3e6f0] rounded-md flex items-center gap-1.5';
@endphp

<section class="space-y-5">
    {{-- Header --}}
    <div class="epindo-card p-4 flex flex-wrap items-center justify-between gap-3">
        <div>
            <h1 class="text-base font-bold text-[#4e73df] flex items-center gap-2">
                <i data-lucide="database" class="w-4 h-4"></i>
                Sistem Input KPI OPAC &amp; Sinkronisasi Server Induk (project_epindo)
            </h1>
            <p class="text-xs text-slate-500 mt-0.5">
                Data Productivity, NG Internal, Budgeting &amp; Downtime ditarik otomatis dari server induk <b>{{ $masterConfig['host'] }}/{{ $masterConfig['database'] }}</b>.
                Data Cost Down, Audit 5S, Safety K3 &amp; Suggestion System diinput melalui modul di bawah dan otomatis memperbarui OPAC {{ $plan->year }}.
            </p>
        </div>
        <a href="{{ route('opac.index') }}" class="px-3.5 py-2 btn-epindo-green rounded-md text-xs font-bold flex items-center gap-1.5">
            <i data-lucide="target" class="w-3.5 h-3.5"></i> Lihat Laporan OPAC {{ $plan->year }} →
        </a>
    </div>

    {{-- 5 Navigation Sub-Tabs --}}
    <div class="flex flex-wrap gap-2">
        <a href="{{ route('opac.kpi.index', ['tab' => 'sync']) }}" class="{{ $tabBtn('sync') }}">
            <i data-lucide="refresh-cw" class="w-3.5 h-3.5"></i> 1. Sync Server Induk
        </a>
        <a href="{{ route('opac.kpi.index', ['tab' => 'cost-down']) }}" class="{{ $tabBtn('cost-down') }}">
            <i data-lucide="trending-down" class="w-3.5 h-3.5"></i> 2. Cost Down (Row 3)
        </a>
        <a href="{{ route('opac.kpi.index', ['tab' => '5s']) }}" class="{{ $tabBtn('5s') }}">
            <i data-lucide="sparkles" class="w-3.5 h-3.5"></i> 3. Audit 5S (Row 4)
        </a>
        <a href="{{ route('opac.kpi.index', ['tab' => 'safety']) }}" class="{{ $tabBtn('safety') }}">
            <i data-lucide="shield-check" class="w-3.5 h-3.5"></i> 4. Safety K3 (Row 5)
        </a>
        <a href="{{ route('opac.kpi.index', ['tab' => 'ss']) }}" class="{{ $tabBtn('ss') }}">
            <i data-lucide="lightbulb" class="w-3.5 h-3.5"></i> 5. Suggestion System (Row 6)
        </a>
    </div>

    {{-- TAB 1: SYNC SERVER INDUK (project_epindo) --}}
    @if($activeTab === 'sync')
        <div class="grid grid-cols-1 lg:grid-cols-12 gap-5">
            <div class="lg:col-span-7 epindo-card overflow-hidden">
                <div class="epindo-card-header flex flex-wrap items-center justify-between gap-2">
                    <h2 class="text-sm font-bold text-[#4e73df]">Pemetaan Sumber Database OPAC {{ $plan->year }}</h2>
                    @if($canEdit)
                        <form method="POST" action="{{ route('opac.kpi.sync-master', $plan) }}">
                            @csrf
                            <button type="submit" class="px-3.5 py-1.5 btn-epindo-green rounded-md text-xs font-bold flex items-center gap-1.5">
                                <i data-lucide="refresh-cw" class="w-3.5 h-3.5"></i> Sinkronisasi Sekarang
                            </button>
                        </form>
                    @endif
                </div>
                <div class="p-4 space-y-4">
                    <div class="p-3 rounded-lg border {{ $masterConfigured ? 'bg-emerald-50 border-emerald-200 text-emerald-900' : 'bg-amber-50 border-amber-200 text-amber-900' }} text-xs flex flex-wrap items-center justify-between gap-2">
                        <div>
                            <b>Server Induk:</b> <code class="font-mono">{{ $masterConfig['host'] }}:{{ $masterConfig['port'] }} / {{ $masterConfig['database'] }}</code>
                            <div class="text-[11px] mt-0.5">
                                @if($masterConfigured)
                                    Kredensial `.env` terkonfigurasi — siap sinkronisasi live &amp; terjadwal tiap jam (`php artisan epindo:sync`).
                                @else
                                    Isi `EPINDO_MASTER_USERNAME` &amp; `EPINDO_MASTER_PASSWORD` di `.env` saat deploy untuk mengaktifkan koneksi live ke server induk (saat ini menggunakan snapshot real 2026 + input KPI lokal).
                                @endif
                            </div>
                        </div>
                        <div class="text-right text-[11px] font-mono">
                            <div>Karyawan Aktif: <b>{{ $plan->active_headcount }}</b></div>
                            <div>Last Sync: <b>{{ $plan->last_synced_at?->format('d-m-Y H:i') ?? '-' }}</b></div>
                        </div>
                    </div>

                    <table class="w-full text-left border-collapse text-xs border border-[#e3e6f0]">
                        <thead>
                            <tr class="bg-[#f8f9fc] font-bold text-slate-600 border-b border-[#e3e6f0]">
                                <th class="p-2.5 border-r border-[#e3e6f0]">KPI OPAC (Form 5.6-1D)</th>
                                <th class="p-2.5 border-r border-[#e3e6f0]">Sumber Database</th>
                                <th class="p-2.5">Status Integrasi</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-[#e3e6f0]">
                            <tr>
                                <td class="p-2.5 border-r border-[#e3e6f0] font-bold">1. Productivity (DM2/MH)</td>
                                <td class="p-2.5 border-r border-[#e3e6f0] font-mono text-[11px]">project_epindo.laporan_spv, isi_laporan_spv, kapasitas_target_productivity</td>
                                <td class="p-2.5"><span class="px-2 py-0.5 bg-emerald-100 text-emerald-800 rounded text-[10px] font-bold">Auto-Sync Server Induk</span></td>
                            </tr>
                            <tr>
                                <td class="p-2.5 border-r border-[#e3e6f0] font-bold">2. NG Internal (%)</td>
                                <td class="p-2.5 border-r border-[#e3e6f0] font-mono text-[11px]">project_epindo.inspeksi_{pz6,pzir,nikel,barrel,phc,pen}, kapasitas_target_ng</td>
                                <td class="p-2.5"><span class="px-2 py-0.5 bg-emerald-100 text-emerald-800 rounded text-[10px] font-bold">Auto-Sync Server Induk</span></td>
                            </tr>
                            <tr>
                                <td class="p-2.5 border-r border-[#e3e6f0] font-bold">3. Cost Down (Rp. Juta)</td>
                                <td class="p-2.5 border-r border-[#e3e6f0] font-mono text-[11px]">Sistem Lokal: opac_cost_downs (Tab 2)</td>
                                <td class="p-2.5"><span class="px-2 py-0.5 bg-blue-100 text-[#4e73df] rounded text-[10px] font-bold">Modul Baru (Auto-OPAC)</span></td>
                            </tr>
                            <tr>
                                <td class="p-2.5 border-r border-[#e3e6f0] font-bold">4. 5S (Skor 1.0–5.0)</td>
                                <td class="p-2.5 border-r border-[#e3e6f0] font-mono text-[11px]">Sistem Lokal: opac_five_s_audits (Tab 3)</td>
                                <td class="p-2.5"><span class="px-2 py-0.5 bg-blue-100 text-[#4e73df] rounded text-[10px] font-bold">Modul Baru (Auto-OPAC)</span></td>
                            </tr>
                            <tr>
                                <td class="p-2.5 border-r border-[#e3e6f0] font-bold">5. Safety (%)</td>
                                <td class="p-2.5 border-r border-[#e3e6f0] font-mono text-[11px]">Sistem Lokal: opac_safety_records (Tab 4)</td>
                                <td class="p-2.5"><span class="px-2 py-0.5 bg-blue-100 text-[#4e73df] rounded text-[10px] font-bold">Modul Baru (Auto-OPAC)</span></td>
                            </tr>
                            <tr>
                                <td class="p-2.5 border-r border-[#e3e6f0] font-bold">6. Suggestion System</td>
                                <td class="p-2.5 border-r border-[#e3e6f0] font-mono text-[11px]">opac_suggestions ÷ project_epindo.karyawan_all ({{ $plan->active_headcount }} org)</td>
                                <td class="p-2.5"><span class="px-2 py-0.5 bg-blue-100 text-[#4e73df] rounded text-[10px] font-bold">Hybrid (Lokal + Induk)</span></td>
                            </tr>
                            <tr>
                                <td class="p-2.5 border-r border-[#e3e6f0] font-bold">7. Budgeting (Reg/Irreg)</td>
                                <td class="p-2.5 border-r border-[#e3e6f0] font-mono text-[11px]">project_epindo.budget_purch, item_budget_purch</td>
                                <td class="p-2.5"><span class="px-2 py-0.5 bg-emerald-100 text-emerald-800 rounded text-[10px] font-bold">Auto-Sync Server Induk</span></td>
                            </tr>
                            <tr>
                                <td class="p-2.5 border-r border-[#e3e6f0] font-bold">OEE Availability &amp; MTC</td>
                                <td class="p-2.5 border-r border-[#e3e6f0] font-mono text-[11px]">project_epindo.laporan_spv, mtc_mesin + SPP repair_orders</td>
                                <td class="p-2.5"><span class="px-2 py-0.5 bg-emerald-100 text-emerald-800 rounded text-[10px] font-bold">Auto-Sync Server Induk</span></td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>

            <div class="lg:col-span-5 epindo-card overflow-hidden">
                <div class="epindo-card-header">
                    <h2 class="text-sm font-bold text-[#4e73df]">Riwayat Sinkronisasi Server Induk</h2>
                </div>
                <div class="p-4 space-y-2.5 max-h-[460px] overflow-y-auto">
                    @forelse($syncLogs as $lg)
                        <div class="p-3 bg-[#f8f9fc] rounded-lg border border-[#e3e6f0] text-xs">
                            <div class="flex items-center justify-between mb-1">
                                <span class="px-2 py-0.5 rounded text-[10px] font-bold {{ $lg->status === 'success' ? 'bg-emerald-100 text-emerald-800' : ($lg->status === 'partial' ? 'bg-amber-100 text-amber-800' : 'bg-rose-100 text-rose-800') }}">
                                    {{ strtoupper($lg->status) }}
                                </span>
                                <span class="text-[10px] font-mono text-slate-400">{{ $lg->synced_at?->format('d-m-Y H:i') }}</span>
                            </div>
                            <div class="text-slate-700 leading-snug">{{ $lg->message }}</div>
                        </div>
                    @empty
                        <div class="text-center text-xs text-slate-400 py-8">Belum ada riwayat sinkronisasi.</div>
                    @endforelse
                </div>
            </div>
        </div>
    @endif

    {{-- TAB 2: COST DOWN PROGRAM (OPAC ROW 3) --}}
    @if($activeTab === 'cost-down')
        <div class="epindo-card overflow-hidden">
            <div class="epindo-card-header flex items-center justify-between">
                <h2 class="text-sm font-bold text-[#4e73df]">Program Cost Down (Rp. Juta) — Otomatis Mengisi OPAC Row 3</h2>
                <span class="text-xs font-mono font-bold text-[#1cc88a]">Total YTD: Rp {{ number_format($plan->costDowns->sum('saving_juta'), 2, ',', '.') }} Juta</span>
            </div>
            @if($canEdit)
                <form method="POST" action="{{ route('opac.kpi.cost-down.store', $plan) }}" class="p-4 bg-[#f8f9fc] border-b border-[#e3e6f0] grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-6 gap-2.5">
                    @csrf
                    <select name="month" required class="px-2.5 py-2 bg-white border border-[#d1d3e2] rounded text-xs font-bold">
                        @foreach($months as $mNum => $mLbl)
                            <option value="{{ $mNum }}" @selected($mNum === (int) now()->format('n'))>{{ $mNum }}. {{ $mLbl }}</option>
                        @endforeach
                    </select>
                    <select name="line" required class="px-2.5 py-2 bg-white border border-[#d1d3e2] rounded text-xs">
                        <option value="ALL">Semua Line</option>
                        @foreach($lines as $ln) <option value="{{ $ln }}">{{ $ln }}</option> @endforeach
                    </select>
                    <select name="category" required class="px-2.5 py-2 bg-white border border-[#d1d3e2] rounded text-xs">
                        <option value="Chemical">Chemical</option>
                        <option value="Pemakaian Air (DM2/Liter)">Pemakaian Air (DM2/Liter)</option>
                        <option value="Listrik/Utility">Listrik / Utility</option>
                        <option value="Material/Proses">Material / Proses</option>
                    </select>
                    <input type="text" name="title" required placeholder="Judul program efisiensi..." class="lg:col-span-2 px-3 py-2 bg-white border border-[#d1d3e2] rounded text-xs">
                    <div class="flex gap-2">
                        <input type="number" step="0.01" min="0" name="saving_juta" required placeholder="Rp Juta" class="w-24 px-2.5 py-2 bg-white border border-[#d1d3e2] rounded text-xs font-mono font-bold">
                        <button type="submit" class="flex-1 btn-epindo-green rounded text-xs font-bold">+ Simpan</button>
                    </div>
                </form>
            @endif
            <div class="overflow-x-auto">
                <table class="w-full text-left border-collapse text-xs">
                    <thead>
                        <tr class="bg-white border-b border-[#e3e6f0] font-bold text-slate-600">
                            <th class="p-3">Bulan</th><th class="p-3">Line</th><th class="p-3">Kategori</th><th class="p-3">Program Efisiensi</th><th class="p-3 text-right">Saving (Rp Juta)</th><th class="p-3">PIC</th><th class="p-3 text-center">Aksi</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-[#e3e6f0]">
                        @foreach($plan->costDowns as $cd)
                            <tr class="hover:bg-[#f8f9fc]">
                                <td class="p-3 font-bold">{{ $months[$cd->month] ?? $cd->month }}</td>
                                <td class="p-3"><span class="px-2 py-0.5 bg-slate-100 rounded font-bold">{{ $cd->line }}</span></td>
                                <td class="p-3">{{ $cd->category }}</td>
                                <td class="p-3 font-medium text-slate-800">{{ $cd->title }}</td>
                                <td class="p-3 text-right font-mono font-bold text-[#1cc88a]">{{ number_format($cd->saving_juta, 2, ',', '.') }}</td>
                                <td class="p-3 text-slate-500">{{ $cd->pic_name ?? '-' }}</td>
                                <td class="p-3 text-center">
                                    @if($canEdit)
                                        <form method="POST" action="{{ route('opac.kpi.cost-down.destroy', [$plan, $cd]) }}">
                                            @csrf @method('DELETE')
                                            <button type="submit" class="text-[#e74a3b] hover:underline font-bold">Hapus</button>
                                        </form>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    @endif

    {{-- TAB 3: AUDIT 5S BULANAN (OPAC ROW 4) --}}
    @if($activeTab === '5s')
        <div class="epindo-card overflow-hidden">
            <div class="epindo-card-header flex items-center justify-between">
                <h2 class="text-sm font-bold text-[#4e73df]">Audit 5S Bulanan (Skala 1.0–5.0) — Otomatis Mengisi OPAC Row 4</h2>
                <span class="text-xs text-slate-500">Target Standar EPINDO: <b>≥ 4,0</b></span>
            </div>
            @if($canEdit)
                <form method="POST" action="{{ route('opac.kpi.five-s.store', $plan) }}" class="p-4 bg-[#f8f9fc] border-b border-[#e3e6f0] grid grid-cols-2 sm:grid-cols-4 lg:grid-cols-9 gap-2">
                    @csrf
                    <select name="month" required class="px-2 py-2 bg-white border border-[#d1d3e2] rounded text-xs font-bold">
                        @foreach($months as $mNum => $mLbl)
                            <option value="{{ $mNum }}" @selected($mNum === (int) now()->format('n'))>{{ $mNum }}. {{ $mLbl }}</option>
                        @endforeach
                    </select>
                    <select name="line" required class="px-2 py-2 bg-white border border-[#d1d3e2] rounded text-xs font-bold">
                        @foreach($lines as $ln) <option value="{{ $ln }}">{{ $ln }}</option> @endforeach
                    </select>
                    <input type="number" step="0.1" min="0" max="5" name="seiri" value="4.0" required placeholder="Seiri" title="Seiri (Ringkas)" class="px-2 py-2 bg-white border border-[#d1d3e2] rounded text-xs font-mono">
                    <input type="number" step="0.1" min="0" max="5" name="seiton" value="4.0" required placeholder="Seiton" title="Seiton (Rapi)" class="px-2 py-2 bg-white border border-[#d1d3e2] rounded text-xs font-mono">
                    <input type="number" step="0.1" min="0" max="5" name="seiso" value="4.0" required placeholder="Seiso" title="Seiso (Resik)" class="px-2 py-2 bg-white border border-[#d1d3e2] rounded text-xs font-mono">
                    <input type="number" step="0.1" min="0" max="5" name="seiketsu" value="4.0" required placeholder="Seiketsu" title="Seiketsu (Rawat)" class="px-2 py-2 bg-white border border-[#d1d3e2] rounded text-xs font-mono">
                    <input type="number" step="0.1" min="0" max="5" name="shitsuke" value="4.0" required placeholder="Shitsuke" title="Shitsuke (Rajin)" class="px-2 py-2 bg-white border border-[#d1d3e2] rounded text-xs font-mono">
                    <input type="text" name="auditor_name" value="{{ auth()->user()->name }}" placeholder="Auditor" class="px-2 py-2 bg-white border border-[#d1d3e2] rounded text-xs">
                    <button type="submit" class="btn-epindo-green rounded text-xs font-bold py-2">+ Simpan</button>
                </form>
            @endif
            <div class="overflow-x-auto max-h-[420px] overflow-y-auto">
                <table class="w-full text-left border-collapse text-xs">
                    <thead class="sticky top-0 bg-white border-b border-[#e3e6f0]">
                        <tr class="font-bold text-slate-600">
                            <th class="p-2.5">Bulan</th><th class="p-2.5">Line</th><th class="p-2.5 text-center">Seiri</th><th class="p-2.5 text-center">Seiton</th><th class="p-2.5 text-center">Seiso</th><th class="p-2.5 text-center">Seiketsu</th><th class="p-2.5 text-center">Shitsuke</th><th class="p-2.5 text-center">Rata-rata</th><th class="p-2.5">Auditor</th><th class="p-2.5 text-center">Aksi</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-[#e3e6f0]">
                        @foreach($plan->fiveSAudits->sortByDesc('month') as $fs)
                            <tr class="hover:bg-[#f8f9fc]">
                                <td class="p-2.5 font-bold">{{ $months[$fs->month] ?? $fs->month }}</td>
                                <td class="p-2.5 font-bold text-[#4e73df]">{{ $fs->line }}</td>
                                <td class="p-2.5 text-center font-mono">{{ number_format($fs->seiri, 1) }}</td>
                                <td class="p-2.5 text-center font-mono">{{ number_format($fs->seiton, 1) }}</td>
                                <td class="p-2.5 text-center font-mono">{{ number_format($fs->seiso, 1) }}</td>
                                <td class="p-2.5 text-center font-mono">{{ number_format($fs->seiketsu, 1) }}</td>
                                <td class="p-2.5 text-center font-mono">{{ number_format($fs->shitsuke, 1) }}</td>
                                <td class="p-2.5 text-center font-mono font-extrabold {{ $fs->avg_score >= 4.0 ? 'text-[#1cc88a]' : 'text-[#e74a3b]' }}">{{ number_format($fs->avg_score, 2) }}</td>
                                <td class="p-2.5 text-slate-500">{{ $fs->auditor_name }}</td>
                                <td class="p-2.5 text-center">
                                    @if($canEdit)
                                        <form method="POST" action="{{ route('opac.kpi.five-s.destroy', [$plan, $fs]) }}">
                                            @csrf @method('DELETE')
                                            <button type="submit" class="text-[#e74a3b] hover:underline font-bold">Hapus</button>
                                        </form>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    @endif

    {{-- TAB 4: SAFETY K3 MONITORING (OPAC ROW 5) --}}
    @if($activeTab === 'safety')
        <div class="epindo-card overflow-hidden">
            <div class="epindo-card-header flex items-center justify-between">
                <h2 class="text-sm font-bold text-[#4e73df]">Monitoring Safety / K3 Area Produksi — Otomatis Mengisi OPAC Row 5</h2>
                <span class="text-xs text-slate-500">Target Zero Accident: <b>100%</b></span>
            </div>
            @if($canEdit)
                <form method="POST" action="{{ route('opac.kpi.safety.store', $plan) }}" class="p-4 bg-[#f8f9fc] border-b border-[#e3e6f0] grid grid-cols-2 sm:grid-cols-4 lg:grid-cols-8 gap-2">
                    @csrf
                    <select name="month" required class="px-2 py-2 bg-white border border-[#d1d3e2] rounded text-xs font-bold">
                        @foreach($months as $mNum => $mLbl)
                            <option value="{{ $mNum }}" @selected($mNum === (int) now()->format('n'))>{{ $mNum }}. {{ $mLbl }}</option>
                        @endforeach
                    </select>
                    <select name="line" required class="px-2 py-2 bg-white border border-[#d1d3e2] rounded text-xs font-bold">
                        @foreach($lines as $ln) <option value="{{ $ln }}">{{ $ln }}</option> @endforeach
                    </select>
                    <input type="number" name="work_days" value="22" min="1" max="31" required placeholder="Hari Kerja" title="Hari Kerja" class="px-2 py-2 bg-white border border-[#d1d3e2] rounded text-xs font-mono">
                    <input type="number" name="incidents_count" value="0" min="0" required placeholder="Insiden" title="Jumlah Kecelakaan Kerja" class="px-2 py-2 bg-white border border-[#d1d3e2] rounded text-xs font-mono">
                    <input type="number" name="near_miss_count" value="0" min="0" required placeholder="Near Miss" title="Jumlah Near Miss" class="px-2 py-2 bg-white border border-[#d1d3e2] rounded text-xs font-mono">
                    <input type="number" step="0.5" name="apd_compliance_pct" value="100" min="0" max="100" required placeholder="APD %" title="Kepatuhan APD (%)" class="px-2 py-2 bg-white border border-[#d1d3e2] rounded text-xs font-mono">
                    <input type="text" name="pic_name" value="{{ auth()->user()->name }}" placeholder="PIC K3" class="px-2 py-2 bg-white border border-[#d1d3e2] rounded text-xs">
                    <button type="submit" class="btn-epindo-green rounded text-xs font-bold py-2">+ Simpan</button>
                </form>
            @endif
            <div class="overflow-x-auto max-h-[420px] overflow-y-auto">
                <table class="w-full text-left border-collapse text-xs">
                    <thead class="sticky top-0 bg-white border-b border-[#e3e6f0]">
                        <tr class="font-bold text-slate-600">
                            <th class="p-2.5">Bulan</th><th class="p-2.5">Line</th><th class="p-2.5 text-center">Hari Kerja</th><th class="p-2.5 text-center">Insiden</th><th class="p-2.5 text-center">Near Miss</th><th class="p-2.5 text-center">Kepatuhan APD</th><th class="p-2.5 text-center">Skor Safety</th><th class="p-2.5 text-center">Aksi</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-[#e3e6f0]">
                        @foreach($plan->safetyRecords->sortByDesc('month') as $sf)
                            <tr class="hover:bg-[#f8f9fc]">
                                <td class="p-2.5 font-bold">{{ $months[$sf->month] ?? $sf->month }}</td>
                                <td class="p-2.5 font-bold text-[#4e73df]">{{ $sf->line }}</td>
                                <td class="p-2.5 text-center font-mono">{{ $sf->work_days }}</td>
                                <td class="p-2.5 text-center font-mono {{ $sf->incidents_count > 0 ? 'font-bold text-[#e74a3b]' : '' }}">{{ $sf->incidents_count }}</td>
                                <td class="p-2.5 text-center font-mono">{{ $sf->near_miss_count }}</td>
                                <td class="p-2.5 text-center font-mono">{{ number_format($sf->apd_compliance_pct, 1) }}%</td>
                                <td class="p-2.5 text-center font-mono font-extrabold {{ $sf->safety_score_pct >= 100 ? 'text-[#1cc88a]' : 'text-[#e74a3b]' }}">{{ number_format($sf->safety_score_pct, 1) }}%</td>
                                <td class="p-2.5 text-center">
                                    @if($canEdit)
                                        <form method="POST" action="{{ route('opac.kpi.safety.destroy', [$plan, $sf]) }}">
                                            @csrf @method('DELETE')
                                            <button type="submit" class="text-[#e74a3b] hover:underline font-bold">Hapus</button>
                                        </form>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    @endif

    {{-- TAB 5: SUGGESTION SYSTEM (OPAC ROW 6) --}}
    @if($activeTab === 'ss')
        <div class="epindo-card overflow-hidden">
            <div class="epindo-card-header flex flex-wrap items-center justify-between gap-2">
                <h2 class="text-sm font-bold text-[#4e73df]">Suggestion System (Ide/org/thn) — Otomatis Mengisi OPAC Row 6</h2>
                <span class="text-xs text-slate-600">Basis Karyawan Aktif (`karyawan_all`): <b class="font-mono text-[#4e73df]">{{ $plan->active_headcount }} Orang</b></span>
            </div>
            <form method="POST" action="{{ route('opac.kpi.suggestions.store', $plan) }}" class="p-4 bg-[#f8f9fc] border-b border-[#e3e6f0] grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-7 gap-2">
                @csrf
                <select name="month" required class="px-2 py-2 bg-white border border-[#d1d3e2] rounded text-xs font-bold">
                    @foreach($months as $mNum => $mLbl)
                        <option value="{{ $mNum }}" @selected($mNum === (int) now()->format('n'))>{{ $mNum }}. {{ $mLbl }}</option>
                    @endforeach
                </select>
                <select name="line" required class="px-2 py-2 bg-white border border-[#d1d3e2] rounded text-xs">
                    <option value="ALL">Semua Line</option>
                    @foreach($lines as $ln) <option value="{{ $ln }}">{{ $ln }}</option> @endforeach
                </select>
                <input type="text" name="employee_name" value="{{ auth()->user()->name }}" required placeholder="Nama Pengusul" class="px-2.5 py-2 bg-white border border-[#d1d3e2] rounded text-xs">
                <input type="text" name="title" required placeholder="Judul Ide Perbaikan..." class="lg:col-span-2 px-2.5 py-2 bg-white border border-[#d1d3e2] rounded text-xs">
                <div class="flex gap-1.5">
                    <input type="number" name="idea_count" value="1" min="1" required title="Jumlah Ide" class="w-16 px-2 py-2 bg-white border border-[#d1d3e2] rounded text-xs font-mono font-bold">
                    <select name="status" class="flex-1 px-2 py-2 bg-white border border-[#d1d3e2] rounded text-xs">
                        <option value="Implemented">Implemented</option>
                        <option value="Approved">Approved</option>
                        <option value="Submitted">Submitted</option>
                    </select>
                </div>
                <input type="hidden" name="category" value="Produktivitas">
                <button type="submit" class="btn-epindo-green rounded text-xs font-bold py-2">+ Kirim Ide</button>
            </form>

            <div class="overflow-x-auto">
                <table class="w-full text-left border-collapse text-xs">
                    <thead>
                        <tr class="bg-white border-b border-[#e3e6f0] font-bold text-slate-600">
                            <th class="p-3">Bulan</th><th class="p-3">Line</th><th class="p-3">Pengusul</th><th class="p-3">Judul Ide Perbaikan</th><th class="p-3 text-center">Jml Ide</th><th class="p-3 text-center">Status</th><th class="p-3 text-center">Aksi</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-[#e3e6f0]">
                        @foreach($plan->suggestions->sortByDesc('month') as $sg)
                            <tr class="hover:bg-[#f8f9fc]">
                                <td class="p-3 font-bold">{{ $months[$sg->month] ?? $sg->month }}</td>
                                <td class="p-3 font-bold text-[#4e73df]">{{ $sg->line }}</td>
                                <td class="p-3">{{ $sg->employee_name }}</td>
                                <td class="p-3 font-medium text-slate-800">{{ $sg->title }}</td>
                                <td class="p-3 text-center font-mono font-bold">{{ $sg->idea_count }}</td>
                                <td class="p-3 text-center">
                                    <span class="px-2 py-0.5 rounded text-[10px] font-bold {{ $sg->status === 'Implemented' ? 'bg-emerald-100 text-emerald-800' : ($sg->status === 'Approved' ? 'bg-blue-100 text-blue-800' : 'bg-slate-100 text-slate-600') }}">
                                        {{ $sg->status }}
                                    </span>
                                </td>
                                <td class="p-3 text-center">
                                    @if($canEdit)
                                        <form method="POST" action="{{ route('opac.kpi.suggestions.destroy', [$plan, $sg]) }}">
                                            @csrf @method('DELETE')
                                            <button type="submit" class="text-[#e74a3b] hover:underline font-bold">Hapus</button>
                                        </form>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    @endif
</section>
@endsection
