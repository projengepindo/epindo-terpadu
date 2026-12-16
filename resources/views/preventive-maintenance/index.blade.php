@extends('layouts.erp')

@section('title', 'Preventive Maintenance — EPINDO')

@section('content')
@php
    $monthsList = [
        1 => 'Januari', 2 => 'Februari', 3 => 'Maret', 4 => 'April',
        5 => 'Mei', 6 => 'Juni', 7 => 'Juli', 8 => 'Agustus',
        9 => 'September', 10 => 'Oktober', 11 => 'November', 12 => 'Desember',
    ];
    $statusBadge = [
        'selesai' => 'bg-emerald-100 text-emerald-800',
        'sebagian' => 'bg-amber-100 text-amber-800',
        'terlambat' => 'bg-rose-100 text-rose-800',
        'tidak_dilakukan' => 'bg-slate-200 text-slate-700',
        'terjadwal' => 'bg-blue-50 text-[#4e73df]',
    ];
    $statusLabel = [
        'selesai' => 'Selesai',
        'sebagian' => 'Sebagian',
        'terlambat' => 'Terlambat',
        'tidak_dilakukan' => 'Tidak Dilakukan',
        'terjadwal' => 'Terjadwal',
    ];
    $canManagePm = in_array(auth()->user()?->role?->value, ['super_admin', 'management', 'division_head'], true);
    $canGeneratePm = in_array(auth()->user()?->role?->value, ['super_admin', 'division_head'], true);
    $defaultGenStart = old('start_date', $todayIso);
    $defaultGenEnd = old('end_date', \Carbon\Carbon::parse($todayIso)->endOfMonth()->format('Y-m-d'));
    $plansById = $plans->keyBy('id');
    $plansByMachine = $plans->groupBy('maintenance_machine_id');
    $planEditPayload = fn ($p) => json_encode([
        'action' => route('preventive-maintenance.plans.update', $p),
        'name' => $p->name,
        'frequency' => $p->frequency,
        'frequency_days' => $p->frequency_days,
        'pic_name' => $p->pic_name ?? 'Operator & Leader Maintenance Mesin',
        'estimated_hours' => $p->estimated_hours,
        'checklist' => is_array($p->checklist) ? implode("\n", $p->checklist) : '',
    ]);
@endphp

<div class="space-y-4">
    {{-- Filter Bar --}}
    <div class="bg-white rounded-xl border border-[#e3e6f0] shadow-2xs overflow-hidden">
        <form method="GET" action="{{ route('preventive-maintenance.index') }}" class="px-4 py-3 grid grid-cols-1 sm:grid-cols-12 gap-3 items-end">
            <div class="sm:col-span-2">
                <label class="block text-[11px] font-bold text-slate-600 mb-1">Line Produksi</label>
                <select name="line" class="w-full px-3 py-2 bg-white border border-[#d1d3e2] rounded-lg text-xs font-semibold text-slate-700 focus:outline-none focus:border-[#4e73df]">
                    <option value="">Semua Line</option>
                    @foreach($lineCodes as $lc)
                        <option value="{{ $lc }}" @selected($lineCode === $lc)>{{ $lc }}</option>
                    @endforeach
                </select>
            </div>
            <div class="sm:col-span-2">
                <label class="block text-[11px] font-bold text-slate-600 mb-1">Tugas Harian (Tgl)</label>
                <input type="date" name="task_date" value="{{ $taskDate }}"
                    class="w-full px-3 py-2 bg-white border border-[#d1d3e2] rounded-lg text-xs font-semibold text-slate-700 focus:outline-none focus:border-[#4e73df]">
            </div>
            <div class="sm:col-span-2">
                <label class="block text-[11px] font-bold text-slate-600 mb-1">Man Power / PIC</label>
                <select name="pic" class="w-full px-3 py-2 bg-white border border-[#d1d3e2] rounded-lg text-xs font-semibold text-slate-700 focus:outline-none focus:border-[#4e73df]">
                    <option value="">Semua PIC</option>
                    @foreach($dailyTasks['pics'] ?? [] as $picOpt)
                        <option value="{{ $picOpt }}" @selected($picFilter === $picOpt)>{{ $picOpt }}</option>
                    @endforeach
                </select>
            </div>
            <div class="sm:col-span-2">
                <label class="block text-[11px] font-bold text-slate-600 mb-1">Bulan Rekap</label>
                <select name="month" class="w-full px-3 py-2 bg-white border border-[#d1d3e2] rounded-lg text-xs font-semibold text-slate-700 focus:outline-none focus:border-[#4e73df]">
                    @foreach($monthsList as $mNum => $mLabel)
                        <option value="{{ $mNum }}" @selected($month === $mNum)>{{ $mLabel }}</option>
                    @endforeach
                </select>
            </div>
            <div class="sm:col-span-1">
                <label class="block text-[11px] font-bold text-slate-600 mb-1">Tahun</label>
                <select name="year" class="w-full px-2.5 py-2 bg-white border border-[#d1d3e2] rounded-lg text-xs font-semibold text-slate-700 focus:outline-none focus:border-[#4e73df]">
                    @foreach([2025, 2026, 2027] as $yr)
                        <option value="{{ $yr }}" @selected($year === $yr)>{{ $yr }}</option>
                    @endforeach
                </select>
            </div>
            <div class="sm:col-span-3 flex gap-2">
                <button type="submit" class="flex-1 px-4 py-2 btn-epindo-green rounded-lg text-xs font-extrabold flex items-center justify-center gap-1.5 shadow-xs transition">
                    <i data-lucide="search" class="w-3.5 h-3.5"></i> Tampilkan
                </button>
                <a href="{{ route('preventive-maintenance.print', ['line' => $lineCode, 'month' => $month, 'year' => $year, 'status' => 'pending']) }}" target="_blank"
                    title="Cetak Check Sheet Belum Diisi (Format Manual A4 Landscape)"
                    class="px-3 py-2 bg-white hover:bg-slate-50 text-slate-700 border border-[#d1d3e2] rounded-lg text-xs font-extrabold flex items-center justify-center gap-1.5 whitespace-nowrap">
                    <i data-lucide="printer" class="w-3.5 h-3.5 text-[#4e73df]"></i> Cetak Blanko
                </a>
                <a href="{{ route('preventive-maintenance.print', ['line' => $lineCode, 'month' => $month, 'year' => $year, 'status' => 'done']) }}" target="_blank"
                    title="Cetak Check Sheet yang Sudah Diisi / Selesai (PDF)"
                    class="px-3 py-2 bg-emerald-50 hover:bg-emerald-100 text-emerald-800 border border-emerald-300 rounded-lg text-xs font-extrabold flex items-center justify-center gap-1.5 whitespace-nowrap">
                    <i data-lucide="file-check" class="w-3.5 h-3.5 text-emerald-700"></i> Cetak Terisi
                </a>
                <a href="{{ route('preventive-maintenance.index', ['line' => $lineCode, 'month' => $month, 'year' => $year]) }}#form-pm"
                    class="px-3 py-2 btn-epindo-blue rounded-lg text-xs font-extrabold flex items-center justify-center gap-1.5">
                    <i data-lucide="plus" class="w-3.5 h-3.5"></i> Input PM
                </a>
                @if($canManagePm)
                    <button type="submit" form="pm-kpi-sync-form" title="Perbarui KPI MNT-01 dengan % PM Completion periode ini"
                        class="px-3 py-2 btn-epindo-green rounded-lg text-xs font-extrabold flex items-center justify-center gap-1.5 whitespace-nowrap">
                        <i data-lucide="refresh-cw" class="w-3.5 h-3.5"></i> Sync KPI
                    </button>
                @endif
            </div>
        </form>
        @if($canManagePm)
            <form id="pm-kpi-sync-form" method="POST" action="{{ route('preventive-maintenance.kpi-sync') }}" class="hidden">
                @csrf
                <input type="hidden" name="month" value="{{ $month }}">
                <input type="hidden" name="year" value="{{ $year }}">
            </form>
        @endif
    </div>

    {{-- KPI Cards --}}
    <div class="grid grid-cols-2 lg:grid-cols-5 gap-3">
        <div class="bg-white rounded-xl border border-[#e3e6f0] border-l-4 border-l-[#4e73df] p-3.5">
            <div class="text-[10px] font-bold uppercase text-slate-500">PM Terjadwal</div>
            <div class="text-xl font-extrabold font-mono text-slate-800 mt-0.5">{{ $summary['scheduled_total'] }}</div>
            <div class="text-[10px] text-slate-500 mt-0.5">{{ $summary['plan_total'] }} rencana • {{ $summary['machine_total'] }} mesin</div>
        </div>
        <div class="bg-white rounded-xl border border-[#e3e6f0] border-l-4 border-l-[#1cc88a] p-3.5">
            <div class="text-[10px] font-bold uppercase text-slate-500">PM Selesai</div>
            <div class="text-xl font-extrabold font-mono text-emerald-700 mt-0.5">{{ $summary['done_total'] }}</div>
            <div class="text-[10px] text-slate-500 mt-0.5">Target KPI MNT-01: {{ $summary['target_pct'] }}%</div>
        </div>
        <div class="bg-white rounded-xl border border-[#e3e6f0] border-l-4 border-l-[#e74a3b] p-3.5">
            <div class="text-[10px] font-bold uppercase text-slate-500">PM Terlambat</div>
            <div class="text-xl font-extrabold font-mono text-rose-700 mt-0.5">{{ $summary['notifications_enabled'] ? $summary['late_total'] : 0 }}</div>
            <div class="text-[10px] text-slate-500 mt-0.5">{{ $summary['notifications_enabled'] ? 'Belum ada eksekusi' : 'Aktif '.$dailyTasks['pm_start_label'].' s/d '.$dailyTasks['pm_end_label'] }}</div>
        </div>
        <div class="bg-white rounded-xl border border-[#e3e6f0] border-l-4 border-l-[#36b9cc] p-3.5">
            <div class="text-[10px] font-bold uppercase text-slate-500">% PM Completion</div>
            <div class="text-xl font-extrabold font-mono {{ $summary['completion_pct'] >= $summary['target_pct'] ? 'text-emerald-700' : 'text-amber-700' }} mt-0.5">{{ number_format($summary['completion_pct'], 2) }}%</div>
            <div class="text-[10px] text-slate-500 mt-0.5">{{ $summary['done_total'] }} / {{ $summary['scheduled_total'] }} PM</div>
        </div>
        <div class="bg-white rounded-xl border border-[#e3e6f0] border-l-4 border-l-[#f97316] p-3.5">
            <div class="text-[10px] font-bold uppercase text-slate-500">Downtime PM</div>
            <div class="text-xl font-extrabold font-mono text-orange-700 mt-0.5">{{ number_format($summary['downtime_hours'], 1) }}j</div>
            <div class="text-[10px] text-slate-500 mt-0.5">Pengerjaan {{ number_format($summary['actual_hours'], 1) }}j • {{ $summary['findings_count'] }} temuan</div>
        </div>
    </div>

    {{-- Generate Schedule Preventive Maintenance (Khusus Role Super Admin & Kepala Divisi) --}}
    <div id="generate-pm-schedule" class="bg-white rounded-xl border border-[#e3e6f0] shadow-2xs overflow-hidden">
        <div class="px-4 py-3 bg-[#f8f9fc] border-b border-[#e3e6f0] flex flex-wrap items-center justify-between gap-2">
            <div>
                <h2 class="text-sm font-extrabold text-[#4e73df] flex items-center gap-1.5">
                    <i data-lucide="calendar-plus" class="w-4 h-4"></i>
                    Generate Schedule Preventive Maintenance
                </h2>
                <p class="text-[11px] text-slate-500">
                    Penyusunan jadwal PM otomatis &amp; merata hanya untuk tanggal yang belum terlewati (mulai <span class="font-mono font-bold">{{ \Carbon\Carbon::parse($todayIso)->format('d-m-Y') }}</span>). Data hasil realisasi PM tidak terpengaruh.
                </p>
            </div>
            <div class="flex items-center gap-2 text-[10.5px]">
                <span class="px-2.5 py-1 rounded-full font-bold {{ $canGeneratePm ? 'bg-indigo-100 text-indigo-800' : 'bg-slate-100 text-slate-600' }}">
                    Akses: Super Admin &amp; Kepala Divisi
                </span>
                @if(!empty($latestGeneration))
                    <span class="px-2.5 py-1 rounded-full bg-emerald-50 text-emerald-800 border border-emerald-200 font-semibold">
                        Generate terakhir: {{ $latestGeneration['min_date'] }} s/d {{ $latestGeneration['max_date'] }} ({{ $latestGeneration['total'] }} jadwal · {{ $latestGeneration['generated_by'] }})
                    </span>
                @endif
            </div>
        </div>

        @if($canGeneratePm)
            @if($errors->has('start_date') || $errors->has('end_date') || $errors->has('line_code') || $errors->has('custom_rules'))
                <div class="mx-4 mt-3 p-2.5 rounded-lg bg-rose-50 border border-rose-200 text-xs text-rose-800 font-semibold">
                    {{ $errors->first('start_date') ?: ($errors->first('end_date') ?: ($errors->first('line_code') ?: $errors->first('custom_rules'))) }}
                </div>
            @endif
            <form method="POST" action="{{ route('preventive-maintenance.generate-schedule') }}"
                onsubmit="return confirm('Generate schedule Preventive Maintenance untuk rentang tanggal ini? Semua data hasil realisasi PM yang sudah ada TIDAK akan terpengaruh.');"
                class="p-4 space-y-3 text-xs">
                @csrf
                <div class="grid grid-cols-1 md:grid-cols-12 gap-3 items-start">
                    <div class="md:col-span-2">
                        <label class="block text-[11px] font-bold text-slate-700 mb-1">Tanggal Awal *</label>
                        <input type="date" name="start_date" value="{{ $defaultGenStart }}" min="{{ $todayIso }}" required
                            class="w-full px-3 py-2 bg-white border border-[#d1d3e2] rounded-lg font-mono text-xs focus:outline-none focus:border-[#4e73df]">
                        @error('start_date')
                            <p class="text-[10.5px] text-rose-600 mt-1 font-semibold">{{ $message }}</p>
                        @enderror
                    </div>
                    <div class="md:col-span-2">
                        <label class="block text-[11px] font-bold text-slate-700 mb-1">Tanggal Akhir *</label>
                        <input type="date" name="end_date" value="{{ $defaultGenEnd }}" min="{{ $todayIso }}" required
                            class="w-full px-3 py-2 bg-white border border-[#d1d3e2] rounded-lg font-mono text-xs focus:outline-none focus:border-[#4e73df]">
                        @error('end_date')
                            <p class="text-[10.5px] text-rose-600 mt-1 font-semibold">{{ $message }}</p>
                        @enderror
                    </div>
                    <div class="md:col-span-2">
                        <label class="block text-[11px] font-bold text-slate-700 mb-1">Line Produksi</label>
                        <select name="line_code" class="w-full px-3 py-2 bg-white border border-[#d1d3e2] rounded-lg text-xs font-semibold text-slate-700 focus:outline-none focus:border-[#4e73df]">
                            <option value="">Semua Line</option>
                            @foreach($lineCodes as $lc)
                                <option value="{{ $lc }}" @selected(old('line_code', $lineCode) === $lc)>{{ $lc }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="md:col-span-4">
                        <label class="block text-[11px] font-bold text-slate-700 mb-1">Aturan / Permintaan Tambahan User</label>
                        <textarea name="custom_rules" rows="2"
                            placeholder="Opsional: tulis aturan tambahan atau tanggal libur ekstra (format YYYY-MM-DD, mis. 2026-12-26)..."
                            class="w-full px-3 py-1.5 bg-white border border-[#d1d3e2] rounded-lg text-xs focus:outline-none focus:border-[#4e73df]">{{ old('custom_rules', $latestGeneration['rules'] ?? '') }}</textarea>
                    </div>
                    <div class="md:col-span-2 md:pt-5">
                        <button type="submit" class="w-full px-4 py-2.5 btn-epindo-blue rounded-lg text-xs font-extrabold flex items-center justify-center gap-1.5 shadow-xs">
                            <i data-lucide="sparkles" class="w-3.5 h-3.5"></i> Generate Schedule
                        </button>
                    </div>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-2 pt-2 border-t border-[#eef0f6] text-[10.5px] text-slate-600">
                    <div class="flex items-start gap-1.5"><span class="font-extrabold text-[#4e73df]">1.</span> Hari kerja <strong>Senin–Sabtu</strong> (Minggu libur).</div>
                    <div class="flex items-start gap-1.5"><span class="font-extrabold text-[#4e73df]">2.</span> PM <strong>pengukuran saat mesin hidup</strong> hanya <strong>Senin–Jumat</strong>.</div>
                    <div class="flex items-start gap-1.5"><span class="font-extrabold text-[#4e73df]">3.</span> Mengikuti <strong>Kalender Indonesia + Cuti Bersama HRD</strong>.</div>
                    <div class="flex items-start gap-1.5"><span class="font-extrabold text-[#4e73df]">4.</span> Pekerjaan disusun <strong>merata (balancing)</strong> tiap hari kerja.</div>
                    <div class="flex items-start gap-1.5"><span class="font-extrabold text-[#4e73df]">5.</span> Waktu pelaksanaan maks <strong>0,5 jam (30 menit)</strong> per mesin.</div>
                    <div class="flex items-start gap-1.5"><span class="font-extrabold text-[#4e73df]">6.</span> Hasil generate <strong>bisa diedit manual</strong> sesuai role &amp; <strong>realisasi PM tetap aman</strong>.</div>
                </div>
            </form>
        @else
            <div class="px-4 py-2.5 text-[11px] text-slate-600 flex items-center gap-2">
                <i data-lucide="lock" class="w-3.5 h-3.5 text-slate-400"></i>
                <span>Fitur <strong>Generate Schedule Preventive Maintenance</strong> hanya dapat dijalankan oleh pengguna dengan role <strong>Super Admin</strong> atau <strong>Kepala Divisi</strong>.</span>
            </div>
        @endif
    </div>

    {{-- Tugas Harian Man Power Preventive (Dikelompokkan per Line Proses + Carry-Over Terlewat) --}}
    <div id="schedule-harian" class="bg-white rounded-xl border border-[#e3e6f0] p-4 space-y-3">
        <div class="flex flex-wrap items-center justify-between gap-2">
            <div>
                <h2 class="text-sm font-extrabold text-[#4e73df] flex items-center gap-1.5">
                    <i data-lucide="clipboard-check" class="w-4 h-4"></i>
                    Schedule Harian Man Power Preventive — {{ $dailyTasks['date_label'] }}
                </h2>
                <p class="text-[11px] text-slate-500">
                    Dikelompokkan per <strong>Line Proses</strong>. Pekerjaan dari tanggal sebelumnya yang belum selesai (terlewat sejak {{ $dailyTasks['pm_start_label'] }}) otomatis masuk ke jadwal hari ini.
                </p>
            </div>
            <div class="flex flex-wrap items-center gap-1.5 text-[10px] font-bold">
                <span class="px-2.5 py-1 rounded bg-slate-100 text-slate-700">Total: {{ $dailyTasks['total'] }}</span>
                <span class="px-2.5 py-1 rounded bg-blue-50 text-[#4e73df]">Hari Ini: {{ $dailyTasks['today_count'] }}</span>
                @if($dailyTasks['notifications_enabled'] && $dailyTasks['overdue_count'] > 0)
                    <span class="px-2.5 py-1 rounded bg-rose-100 text-rose-800">Terlewat (Carry-Over): {{ $dailyTasks['overdue_count'] }}</span>
                @endif
                <span class="px-2.5 py-1 rounded bg-emerald-50 text-emerald-700">Selesai: {{ $dailyTasks['done_count'] }}</span>
                <span class="px-2.5 py-1 rounded bg-amber-50 text-amber-800">Est. {{ number_format($dailyTasks['estimated_hours'], 1) }} jam</span>
                @if($dailyTasks['is_active_period'] && $dailyTasks['total'] > 0)
                    <a href="{{ route('preventive-maintenance.print', ['line' => $dailyLine, 'month' => \Carbon\Carbon::parse($taskDate)->month, 'year' => \Carbon\Carbon::parse($taskDate)->year, 'task_date' => $taskDate]) }}" target="_blank"
                        class="px-2.5 py-1 rounded bg-[#4e73df] text-white hover:opacity-90">
                        Cetak Check Sheet Tgl Ini
                    </a>
                @endif
            </div>
        </div>

        {{-- Filter Khusus Schedule Harian (Tanggal, Line, PIC) --}}
        <form method="GET" action="{{ route('preventive-maintenance.index') }}#schedule-harian"
            class="grid grid-cols-1 sm:grid-cols-12 gap-2.5 items-end bg-[#f8f9fc] p-3 rounded-lg border border-[#e3e6f0] text-xs">
            <input type="hidden" name="line" value="{{ $lineCode }}">
            <input type="hidden" name="month" value="{{ $month }}">
            <input type="hidden" name="year" value="{{ $year }}">
            <input type="hidden" name="department" value="{{ $department }}">
            <div class="sm:col-span-3">
                <label class="block text-[10.5px] font-bold text-slate-600 mb-1">Tanggal Schedule Harian</label>
                <input type="date" name="task_date" value="{{ $taskDate }}"
                    class="w-full px-2.5 py-1.5 bg-white border border-[#d1d3e2] rounded-lg font-mono text-xs focus:outline-none focus:border-[#4e73df]">
            </div>
            <div class="sm:col-span-3">
                <label class="block text-[10.5px] font-bold text-slate-600 mb-1">Line Produksi</label>
                <select name="daily_line" class="w-full px-2.5 py-1.5 bg-white border border-[#d1d3e2] rounded-lg text-xs font-semibold text-slate-700 focus:outline-none focus:border-[#4e73df]">
                    <option value="">Semua Line</option>
                    @foreach($lineCodes as $lc)
                        <option value="{{ $lc }}" @selected($dailyLine === $lc)>{{ $lc }}</option>
                    @endforeach
                </select>
            </div>
            <div class="sm:col-span-3">
                <label class="block text-[10.5px] font-bold text-slate-600 mb-1">PIC / Man Power</label>
                <select name="pic" class="w-full px-2.5 py-1.5 bg-white border border-[#d1d3e2] rounded-lg text-xs font-semibold text-slate-700 focus:outline-none focus:border-[#4e73df]">
                    <option value="">Semua PIC</option>
                    @foreach($dailyTasks['pics'] ?? [] as $picOpt)
                        <option value="{{ $picOpt }}" @selected($picFilter === $picOpt)>{{ $picOpt }}</option>
                    @endforeach
                </select>
            </div>
            <div class="sm:col-span-3 flex gap-1.5">
                <button type="submit" class="flex-1 px-3 py-1.5 btn-epindo-green rounded-lg font-bold flex items-center justify-center gap-1">
                    <i data-lucide="filter" class="w-3.5 h-3.5"></i> Filter Harian
                </button>
                <a href="{{ route('preventive-maintenance.index', ['line' => $lineCode, 'month' => $month, 'year' => $year, 'daily_line' => '']) }}#schedule-harian"
                    class="px-3 py-1.5 bg-white border border-[#d1d3e2] text-slate-600 hover:bg-slate-50 rounded-lg font-semibold">
                    Reset
                </a>
            </div>
        </form>

        @if(! $dailyTasks['is_active_period'])
            <div class="p-3 rounded-lg bg-blue-50 border border-blue-200 text-xs text-blue-900">
                Penjadwalan dan notifikasi Preventive Maintenance berlaku tanggal <strong>{{ $dailyTasks['pm_start_label'] }}</strong> s/d <strong>{{ $dailyTasks['pm_end_label'] }}</strong>. Tidak ada tugas atau notifikasi pelaksanaan di luar periode tersebut.
            </div>
        @elseif($dailyTasks['groups'] === [])
            <div class="py-6 text-center text-slate-400 text-xs">
                Tidak ada jadwal PM untuk tanggal {{ $dailyTasks['date_label'] }} (hari Minggu / libur nasional atau filter tidak cocok).
            </div>
        @else
            <div class="space-y-2.5">
                @foreach($dailyTasks['groups'] as $idx => $group)
                    <details class="border border-[#e3e6f0] rounded-lg overflow-hidden" @if($idx === 0 || $group['overdue_count'] > 0) open @endif>
                        <summary class="px-3 py-2 bg-[#f8f9fc] cursor-pointer flex flex-wrap items-center justify-between gap-2 border-b border-[#e3e6f0]">
                            <div class="flex items-center gap-2">
                                <span class="px-2.5 py-0.5 rounded bg-[#4e73df] text-white text-[11px] font-extrabold font-mono">{{ $group['line_code'] }}</span>
                                <span class="text-xs font-bold text-slate-800">{{ $group['total'] }} Tugas</span>
                                <span class="text-[10px] text-slate-500">• Est. {{ number_format($group['estimated_hours'], 1) }} jam</span>
                            </div>
                            <div class="flex items-center gap-1.5 text-[10px] font-bold">
                                @if($group['overdue_count'] > 0)
                                    <span class="px-2 py-0.5 rounded bg-rose-100 text-rose-800">Terlewat: {{ $group['overdue_count'] }}</span>
                                @endif
                                <span class="px-2 py-0.5 rounded bg-blue-50 text-[#4e73df]">Hari Ini: {{ $group['today_count'] }}</span>
                                <span class="px-2 py-0.5 rounded bg-emerald-50 text-emerald-700">Selesai: {{ $group['done_count'] }}</span>
                            </div>
                        </summary>
                        <div class="overflow-x-auto">
                            <table class="w-full text-left border-collapse text-[11px]">
                                <thead>
                                    <tr class="text-slate-500 font-bold bg-white border-b border-[#e3e6f0]">
                                        <th class="py-1.5 px-3">Jadwal</th>
                                        <th class="py-1.5 px-3">Mesin</th>
                                        <th class="py-1.5 px-3">Kegiatan PM</th>
                                        <th class="py-1.5 px-3">Frekuensi</th>
                                        <th class="py-1.5 px-3">PIC</th>
                                        <th class="py-1.5 px-3 text-right">Est. Jam</th>
                                        <th class="py-1.5 px-3 text-right">Aksi</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-[#eef0f6]">
                                    @foreach($group['items'] as $task)
                                        <tr class="{{ $task['is_overdue'] ? 'bg-rose-50/40' : '' }} hover:bg-blue-25">
                                            <td class="py-1.5 px-3 whitespace-nowrap">
                                                @if($task['is_done'])
                                                    <span class="px-2 py-0.5 rounded bg-emerald-100 text-emerald-800 text-[10px] font-bold">Selesai</span>
                                                @elseif($task['is_overdue'])
                                                    <span class="px-2 py-0.5 rounded bg-rose-100 text-rose-800 text-[10px] font-bold">Terlewat ({{ $task['scheduled_date'] }})</span>
                                                @else
                                                    <span class="px-2 py-0.5 rounded bg-blue-50 text-[#4e73df] text-[10px] font-bold">Hari Ini</span>
                                                @endif
                                            </td>
                                            <td class="py-1.5 px-3">
                                                <div class="font-bold text-slate-800">{{ $task['machine_name'] }}</div>
                                                <div class="text-[10px] font-mono text-slate-500">{{ $task['machine_code'] }}</div>
                                            </td>
                                            <td class="py-1.5 px-3">
                                                <div class="font-semibold text-slate-800">{{ $task['plan_name'] }}</div>
                                                @if(count($task['checklist']) > 0)
                                                    <details class="mt-1">
                                                        <summary class="cursor-pointer text-[10px] font-bold text-[#4e73df] hover:underline">
                                                            Lihat {{ count($task['checklist']) }} Item Check
                                                        </summary>
                                                        <ul class="mt-1 space-y-0.5 pl-2 border-l-2 border-blue-200 text-[10px] text-slate-700">
                                                            @foreach($task['checklist'] as $chk)
                                                                <li>• {{ $chk }}</li>
                                                            @endforeach
                                                        </ul>
                                                    </details>
                                                @endif
                                            </td>
                                            <td class="py-1.5 px-3">{{ $task['frequency'] }}</td>
                                            <td class="py-1.5 px-3">{{ $task['pic_name'] }}</td>
                                            <td class="py-1.5 px-3 font-mono text-right">{{ number_format($task['estimated_hours'], 1) }}</td>
                                            <td class="py-1.5 px-3 text-right whitespace-nowrap">
                                                @if($canManagePm && isset($plansById[$task['plan_id']]))
                                                    <button type="button"
                                                        data-reschedule="{{ json_encode([
                                                            'action' => route('preventive-maintenance.plans.reschedule', $task['plan_id']),
                                                            'title' => $task['machine_name'].' — '.$task['plan_name'],
                                                            'from_date' => $task['scheduled_date_iso'],
                                                            'from_label' => $task['scheduled_date'],
                                                        ]) }}"
                                                        onclick="openReschedulePmModal(JSON.parse(this.dataset.reschedule))"
                                                        class="px-2 py-1 rounded bg-sky-100 text-sky-900 text-[10px] font-bold hover:bg-sky-200 mr-1" title="Pindahkan jadwal ke hari lain">
                                                        📅 Pindah Hari
                                                    </button>
                                                    <button type="button"
                                                        data-plan="{{ $planEditPayload($plansById[$task['plan_id']]) }}"
                                                        onclick="openEditPmPlanModal(JSON.parse(this.dataset.plan))"
                                                        class="px-2 py-1 rounded bg-amber-100 text-amber-900 text-[10px] font-bold hover:bg-amber-200 mr-1">
                                                        Edit
                                                    </button>
                                                @endif
                                                <a href="#form-pm"
                                                    onclick="const f=document.querySelector('#form-pm form'); if(f){ f.querySelector('[name=maintenance_pm_plan_id]').value='{{ $task['plan_id'] }}'; f.querySelector('[name=scheduled_date]').value='{{ $task['scheduled_date_iso'] }}'; }"
                                                    class="px-2 py-1 rounded bg-[#4e73df] text-white text-[10px] font-bold hover:opacity-90">
                                                    Input PM
                                                </a>
                                            </td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    </details>
                @endforeach
            </div>
        @endif
    </div>

    {{-- Master Schedule Preventive Maintenance 1 Tahun --}}
    @php
        $shortMonths = [1=>'Jan',2=>'Feb',3=>'Mar',4=>'Apr',5=>'Mei',6=>'Jun',7=>'Jul',8=>'Agu',9=>'Sep',10=>'Okt',11=>'Nov',12=>'Des'];
        $sigs = $masterSchedule['signatories'];
    @endphp
    <div id="master-schedule" class="bg-white rounded-xl border border-[#e3e6f0] p-4 space-y-3">
        <div class="flex flex-wrap items-center justify-between gap-2">
            <div>
                <h2 onclick="toggleMasterSchedule()" title="Klik untuk tampilkan / sembunyikan tabel" class="text-sm font-extrabold text-[#4e73df] flex items-center gap-1.5 cursor-pointer select-none hover:underline">
                    <i data-lucide="calendar-range" class="w-4 h-4"></i>
                    Master Schedule Preventive Maintenance — Tahun {{ $masterSchedule['year'] }}
                </h2>
                <p class="text-[11px] text-slate-500">
                    Rekap tahunan per mesin ({{ count($masterSchedule['rows']) }} mesin). Lingkaran terisi hitam sesuai persentase item PM yang sudah dikerjakan.
                </p>
            </div>
            <div class="flex flex-wrap items-center gap-2">
                <button type="button" id="master-schedule-toggle" onclick="toggleMasterSchedule()"
                    class="px-3 py-1.5 bg-[#4e73df] hover:opacity-90 text-white rounded-lg text-[11px] font-extrabold flex items-center gap-1.5 whitespace-nowrap">
                    <span id="master-schedule-toggle-label">Sembunyikan Tabel</span> <span id="master-schedule-toggle-icon">▲</span>
                </button>
                <form method="GET" action="{{ route('preventive-maintenance.index') }}#master-schedule" class="flex items-center gap-1.5">
                    <input type="hidden" name="line" value="{{ $lineCode }}">
                    <input type="hidden" name="month" value="{{ $month }}">
                    <input type="hidden" name="year" value="{{ $year }}">
                    <input type="hidden" name="task_date" value="{{ $taskDate }}">
                    <select name="department" onchange="this.form.submit()" class="px-2.5 py-1.5 bg-white border border-[#d1d3e2] rounded-lg text-[11px] font-semibold text-slate-700">
                        <option value="">Semua Departemen / Kategori</option>
                        @foreach($masterSchedule['departments'] as $dept)
                            <option value="{{ $dept }}" @selected($department === $dept)>{{ $dept }}</option>
                        @endforeach
                    </select>
                </form>
                <a href="{{ route('preventive-maintenance.master-schedule-print', ['year' => $year, 'line' => $lineCode, 'department' => $department]) }}" target="_blank"
                    class="px-3 py-1.5 btn-epindo-green rounded-lg text-[11px] font-extrabold flex items-center gap-1.5 whitespace-nowrap">
                    <i data-lucide="printer" class="w-3.5 h-3.5"></i> Print PDF Master Schedule
                </a>
                <a href="{{ route('preventive-maintenance.print', ['year' => $year, 'month' => $month, 'line' => $lineCode, 'department' => $department]) }}" target="_blank"
                    class="px-3 py-1.5 bg-white hover:bg-slate-50 text-slate-700 border border-[#d1d3e2] rounded-lg text-[11px] font-extrabold flex items-center gap-1.5 whitespace-nowrap">
                    <i data-lucide="file-text" class="w-3.5 h-3.5 text-[#4e73df]"></i> Print Checksheet per Mesin
                </a>
                @if($canManagePm)
                    <a href="{{ route('preventive-maintenance.raw') }}"
                        class="px-3 py-1.5 bg-slate-800 hover:bg-slate-700 text-white rounded-lg text-[11px] font-extrabold flex items-center gap-1.5 whitespace-nowrap">
                        <i data-lucide="database" class="w-3.5 h-3.5"></i> Tabel Mentah DB
                    </a>
                @endif
                @if($canManagePm)
                    <a href="#master-pm-plans"
                        class="px-3 py-1.5 bg-amber-100 hover:bg-amber-200 text-amber-900 border border-amber-300 rounded-lg text-[11px] font-extrabold flex items-center gap-1.5 whitespace-nowrap">
                        <i data-lucide="pencil" class="w-3.5 h-3.5"></i> Kelola / Edit Schedule
                    </a>
                @endif
            </div>
        </div>

        <div id="master-schedule-body" class="space-y-3">
        <div class="overflow-x-auto max-h-[420px]">
            <table class="w-full text-left border-collapse text-[11px]">
                <thead class="sticky top-0 bg-[#f8f9fc] z-10">
                    <tr class="text-slate-600 font-bold border-b border-[#e3e6f0]">
                        <th rowspan="2" class="py-2 px-2.5 border-r border-[#e3e6f0] text-center w-10">No</th>
                        <th rowspan="2" class="py-2 px-2.5 border-r border-[#e3e6f0] text-center w-16">Line</th>
                        <th rowspan="2" class="py-2 px-2.5 border-r border-[#e3e6f0] min-w-[200px]">Nama Mesin</th>
                        <th colspan="12" class="py-1.5 px-2 border-r border-[#e3e6f0] text-center">Bulan ({{ $masterSchedule['year'] }})</th>
                        <th rowspan="2" class="py-2 px-2.5 min-w-[160px] {{ $canManagePm ? 'border-r border-[#e3e6f0]' : '' }}">Keterangan</th>
                        @if($canManagePm)
                            <th rowspan="2" class="py-2 px-2.5 text-center min-w-[110px]">Edit Schedule</th>
                        @endif
                    </tr>
                    <tr class="text-slate-600 font-bold border-b border-[#e3e6f0]">
                        @foreach($shortMonths as $mLabel)
                            <th class="py-1.5 px-1.5 border-r border-[#e3e6f0] text-center w-9">{{ $mLabel }}</th>
                        @endforeach
                    </tr>
                </thead>
                <tbody class="divide-y divide-[#eef0f6]">
                    @forelse($masterSchedule['rows'] as $msRow)
                        <tr class="hover:bg-[#f8f9fc]">
                            <td class="py-2 px-2.5 border-r border-[#e3e6f0] text-center font-mono text-slate-500">{{ $msRow['no'] }}</td>
                            <td class="py-2 px-2.5 border-r border-[#e3e6f0] text-center font-mono font-bold text-[#4e73df]">{{ $msRow['line_code'] }}</td>
                            <td class="py-2 px-2.5 border-r border-[#e3e6f0]">
                                <div class="font-bold text-slate-700">{{ $msRow['machine_name'] }}</div>
                                <div class="text-[10px] font-mono text-slate-400">{{ $msRow['machine_code'] }} · {{ $msRow['category'] }}</div>
                            </td>
                            @for($m = 1; $m <= 12; $m++)
                                @php $mInfo = $msRow['months'][$m]; @endphp
                                <td class="py-2 px-1 border-r border-[#e3e6f0] text-center">
                                    @include('preventive-maintenance.partials.circle-progress', ['pct' => $mInfo['pct'], 'size' => 18])
                                </td>
                            @endfor
                            <td class="py-2 px-2.5 text-[10.5px] text-slate-600 {{ $canManagePm ? 'border-r border-[#e3e6f0]' : '' }}">{{ $msRow['keterangan'] }}</td>
                            @if($canManagePm)
                                <td class="py-2 px-2 text-center">
                                    <div class="flex flex-wrap justify-center gap-1">
                                        @foreach($plansByMachine->get($msRow['machine_id'], collect()) as $mPlan)
                                            <button type="button"
                                                data-plan="{{ $planEditPayload($mPlan) }}"
                                                onclick="openEditPmPlanModal(JSON.parse(this.dataset.plan))"
                                                title="Ubah jadwal & item cek: {{ $mPlan->name }}"
                                                class="px-2 py-0.5 rounded bg-amber-100 hover:bg-amber-200 text-amber-900 border border-amber-300 text-[10px] font-bold whitespace-nowrap">
                                                ✎ {{ $mPlan->frequency }}
                                            </button>
                                        @endforeach
                                    </div>
                                </td>
                            @endif
                        </tr>
                    @empty
                        <tr><td colspan="{{ $canManagePm ? 17 : 16 }}" class="py-6 text-center text-slate-400">Tidak ada jadwal mesin untuk filter ini.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        <div class="flex flex-wrap items-center justify-between gap-3 pt-2 border-t border-[#e3e6f0] text-[10.5px] text-slate-600">
            <div class="flex flex-wrap items-center gap-3">
                <span class="font-bold">Keterangan Simbol:</span>
                <span class="inline-flex items-center gap-1">@include('preventive-maintenance.partials.circle-progress', ['pct' => 0, 'size' => 14]) Planning (0%)</span>
                <span class="inline-flex items-center gap-1">@include('preventive-maintenance.partials.circle-progress', ['pct' => 25, 'size' => 14]) Sebagian (25%)</span>
                <span class="inline-flex items-center gap-1">@include('preventive-maintenance.partials.circle-progress', ['pct' => 50, 'size' => 14]) Sebagian (50%)</span>
                <span class="inline-flex items-center gap-1">@include('preventive-maintenance.partials.circle-progress', ['pct' => 75, 'size' => 14]) Sebagian (75%)</span>
                <span class="inline-flex items-center gap-1">@include('preventive-maintenance.partials.circle-progress', ['pct' => 100, 'size' => 14]) Selesai Semua (100%)</span>
            </div>
        </div>

        {{-- Kolom Tanda Tangan Digital MTC --}}
        <div class="grid grid-cols-1 sm:grid-cols-3 gap-3 pt-2">
            <div class="border border-[#d1d3e2] rounded-lg p-3 text-center bg-[#f8f9fc]">
                <div class="text-[10.5px] font-bold text-slate-500 uppercase">Dibuat Oleh</div>
                <div class="my-2.5 inline-flex items-center gap-1 px-2.5 py-1 rounded border border-dashed border-emerald-400 bg-emerald-50 text-emerald-700 text-[10px] font-bold">
                    <i data-lucide="shield-check" class="w-3.5 h-3.5"></i> Digitally Signed · NIK {{ $sigs['leader']['nik'] }}
                </div>
                <div class="text-xs font-extrabold text-slate-800">{{ $sigs['leader']['name'] }}</div>
                <div class="text-[10px] text-slate-500">{{ $sigs['leader']['title'] }}</div>
            </div>
            <div class="border border-[#d1d3e2] rounded-lg p-3 text-center bg-[#f8f9fc]">
                <div class="text-[10.5px] font-bold text-slate-500 uppercase">Diperiksa Oleh</div>
                <div class="my-2.5 inline-flex items-center gap-1 px-2.5 py-1 rounded border border-dashed border-emerald-400 bg-emerald-50 text-emerald-700 text-[10px] font-bold">
                    <i data-lucide="shield-check" class="w-3.5 h-3.5"></i> Digitally Signed · NIK {{ $sigs['supervisor']['nik'] }}
                </div>
                <div class="text-xs font-extrabold text-slate-800">{{ $sigs['supervisor']['name'] }}</div>
                <div class="text-[10px] text-slate-500">{{ $sigs['supervisor']['title'] }}</div>
            </div>
            <div class="border border-[#d1d3e2] rounded-lg p-3 text-center bg-[#f8f9fc]">
                <div class="text-[10.5px] font-bold text-slate-500 uppercase">Diapproval Oleh</div>
                <div class="my-2.5 inline-flex items-center gap-1 px-2.5 py-1 rounded border border-dashed border-emerald-400 bg-emerald-50 text-emerald-700 text-[10px] font-bold">
                    <i data-lucide="shield-check" class="w-3.5 h-3.5"></i> Digitally Signed · NIK {{ $sigs['manager']['nik'] }}
                </div>
                <div class="text-xs font-extrabold text-slate-800">{{ $sigs['manager']['name'] }}</div>
                <div class="text-[10px] text-slate-500">{{ $sigs['manager']['title'] }}</div>
            </div>
        </div>
        </div>{{-- /#master-schedule-body --}}
        <script>
            function toggleMasterSchedule(forceOpen) {
                var body = document.getElementById('master-schedule-body');
                if (!body) return;
                var open = (forceOpen === true) ? true : body.classList.contains('hidden');
                body.classList.toggle('hidden', !open);
                document.getElementById('master-schedule-toggle-label').textContent = open ? 'Sembunyikan Tabel' : 'Tampilkan Tabel';
                document.getElementById('master-schedule-toggle-icon').textContent = open ? '▲' : '▼';
            }
            document.addEventListener('DOMContentLoaded', function () {
                if (window.location.hash === '#master-schedule') toggleMasterSchedule(true);
            });
        </script>
    </div>

    {{-- History Mesin (Catatan Kerusakan, Perbaikan & Sparepart dari project_epindo) --}}
    <div id="history-mesin" class="bg-white rounded-xl border border-[#e3e6f0] p-4 space-y-3">
        <div class="flex flex-wrap items-center justify-between gap-2">
            <div>
                <h2 class="text-sm font-extrabold text-[#4e73df] flex items-center gap-1.5">
                    <i data-lucide="history" class="w-4 h-4"></i>
                    History Mesin — Kerusakan, Perbaikan &amp; Pemakaian Sparepart (project_epindo)
                </h2>
                <p class="text-[11px] text-slate-500">
                    Sumber: <span class="font-mono">mtc_mesin</span> + <span class="font-mono">listmesin_mtc</span> · Menampilkan maksimal 200 riwayat terbaru.
                </p>
            </div>
            <span class="text-xs font-mono text-slate-500">{{ count($machineHistory['records']) }} Riwayat</span>
        </div>

        <form method="GET" action="{{ route('preventive-maintenance.index') }}#history-mesin" class="grid grid-cols-1 sm:grid-cols-12 gap-2.5 items-end bg-[#f8f9fc] p-3 rounded-lg border border-[#e3e6f0] text-xs">
            <input type="hidden" name="line" value="{{ $lineCode }}">
            <input type="hidden" name="month" value="{{ $month }}">
            <input type="hidden" name="year" value="{{ $year }}">
            <input type="hidden" name="task_date" value="{{ $taskDate }}">
            <input type="hidden" name="department" value="{{ $department }}">
            <div class="sm:col-span-2">
                <label class="block text-[10.5px] font-bold text-slate-600 mb-1">Line</label>
                <select name="history_line" class="w-full px-2.5 py-1.5 bg-white border border-[#d1d3e2] rounded-lg">
                    <option value="">Semua Line</option>
                    @foreach($lineCodes as $lc)
                        <option value="{{ $lc }}" @selected($historyLine === $lc)>{{ $lc }}</option>
                    @endforeach
                </select>
            </div>
            <div class="sm:col-span-4">
                <label class="block text-[10.5px] font-bold text-slate-600 mb-1">Mesin</label>
                <select name="history_mesin" class="w-full px-2.5 py-1.5 bg-white border border-[#d1d3e2] rounded-lg">
                    <option value="">Semua Mesin</option>
                    @foreach($machineHistory['machines'] as $hm)
                        <option value="{{ $hm['id'] }}" @selected((int) $historyMachineId === (int) $hm['id'])>[{{ $hm['line'] }}] {{ $hm['nama_mesin'] }}</option>
                    @endforeach
                </select>
            </div>
            <div class="sm:col-span-2">
                <label class="block text-[10.5px] font-bold text-slate-600 mb-1">Dari Tanggal</label>
                <input type="date" name="history_from" value="{{ $historyFrom }}" class="w-full px-2.5 py-1.5 bg-white border border-[#d1d3e2] rounded-lg">
            </div>
            <div class="sm:col-span-2">
                <label class="block text-[10.5px] font-bold text-slate-600 mb-1">Sampai Tanggal</label>
                <input type="date" name="history_to" value="{{ $historyTo }}" class="w-full px-2.5 py-1.5 bg-white border border-[#d1d3e2] rounded-lg">
            </div>
            <div class="sm:col-span-2 flex gap-1.5">
                <button type="submit" class="flex-1 px-3 py-1.5 btn-epindo-green rounded-lg font-bold">Filter</button>
                <a href="{{ route('preventive-maintenance.index', ['line' => $lineCode, 'month' => $month, 'year' => $year, 'task_date' => $taskDate]) }}#history-mesin" class="px-2.5 py-1.5 bg-white border border-[#d1d3e2] text-slate-600 rounded-lg font-semibold">Reset</a>
            </div>
        </form>

        @if(!empty($machineHistory['error']))
            <div class="p-3 rounded-lg bg-rose-50 border border-rose-200 text-xs text-rose-700">{{ $machineHistory['error'] }}</div>
        @endif

        <div class="overflow-x-auto max-h-[420px]">
            <table class="w-full text-left border-collapse text-[11px]">
                <thead class="sticky top-0 bg-[#f8f9fc] z-10">
                    <tr class="text-slate-600 font-bold border-b border-[#e3e6f0]">
                        <th class="py-2 px-2.5 border-r border-[#e3e6f0]">Tanggal</th>
                        <th class="py-2 px-2.5 border-r border-[#e3e6f0]">Line</th>
                        <th class="py-2 px-2.5 border-r border-[#e3e6f0] min-w-[160px]">Nama Mesin</th>
                        <th class="py-2 px-2.5 border-r border-[#e3e6f0]">Tipe</th>
                        <th class="py-2 px-2.5 border-r border-[#e3e6f0] min-w-[180px]">Catatan Kerusakan &amp; Penyebab</th>
                        <th class="py-2 px-2.5 border-r border-[#e3e6f0] min-w-[180px]">Perbaikan &amp; Hasil</th>
                        <th class="py-2 px-2.5 border-r border-[#e3e6f0] min-w-[140px]">Sparepart Dipakai</th>
                        <th class="py-2 px-2.5 border-r border-[#e3e6f0] text-right">Durasi</th>
                        <th class="py-2 px-2.5">PIC</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-[#eef0f6]">
                    @forelse($machineHistory['records'] as $hr)
                        <tr class="hover:bg-[#f8f9fc] align-top">
                            <td class="py-2 px-2.5 border-r border-[#e3e6f0] font-mono whitespace-nowrap">{{ $hr['tgl'] !== '-' ? \Carbon\Carbon::parse($hr['tgl'])->format('d/m/Y') : '-' }}</td>
                            <td class="py-2 px-2.5 border-r border-[#e3e6f0] font-mono font-bold text-[#4e73df]">{{ $hr['line'] }}</td>
                            <td class="py-2 px-2.5 border-r border-[#e3e6f0]">
                                <div class="font-bold text-slate-700">{{ $hr['nama_mesin'] }}</div>
                                <div class="text-[10px] text-slate-400 font-mono">{{ $hr['type_mesin'] }}</div>
                            </td>
                            <td class="py-2 px-2.5 border-r border-[#e3e6f0] whitespace-nowrap">
                                <span class="px-2 py-0.5 rounded text-[10px] font-bold {{ $hr['tipe'] === 'Stop Line' ? 'bg-rose-100 text-rose-700' : 'bg-amber-100 text-amber-800' }}">
                                    {{ $hr['tipe'] }}
                                </span>
                            </td>
                            <td class="py-2 px-2.5 border-r border-[#e3e6f0]">
                                <div class="font-semibold text-slate-700">{{ $hr['masalah'] }}</div>
                                @if($hr['penyebab'] !== '-' && $hr['penyebab'] !== '')
                                    <div class="text-[10px] text-slate-500 mt-0.5">Penyebab: {{ $hr['penyebab'] }}</div>
                                @endif
                            </td>
                            <td class="py-2 px-2.5 border-r border-[#e3e6f0]">
                                <div class="text-slate-700">{{ $hr['perbaikan'] }}</div>
                                @if($hr['hasil_perbaikan'] !== '-' && $hr['hasil_perbaikan'] !== '')
                                    <div class="text-[10px] text-emerald-700 mt-0.5">Hasil: {{ $hr['hasil_perbaikan'] }}</div>
                                @endif
                            </td>
                            <td class="py-2 px-2.5 border-r border-[#e3e6f0]">
                                @if($hr['sparepart'] !== '-' && $hr['sparepart'] !== '' && stripos($hr['sparepart'], 'Non spearpart') === false && stripos($hr['sparepart'], 'Non sparepart') === false)
                                    <div class="font-semibold text-slate-700">{{ $hr['sparepart'] }}</div>
                                    <div class="text-[10px] font-mono text-slate-500">Qty: {{ $hr['jml_sparepart'] }}</div>
                                @else
                                    <span class="text-slate-400">-</span>
                                @endif
                            </td>
                            <td class="py-2 px-2.5 border-r border-[#e3e6f0] text-right font-mono whitespace-nowrap">
                                {{ $hr['duration_hours'] !== null ? number_format($hr['duration_hours'], 2).' j' : '-' }}
                            </td>
                            <td class="py-2 px-2.5 text-slate-600">{{ $hr['pic_name'] }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="9" class="py-8 text-center text-slate-400">Tidak ada riwayat kerusakan/perbaikan mesin pada filter ini.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <div class="grid grid-cols-1 xl:grid-cols-3 gap-4 items-start">
        {{-- Daftar PM per Mesin --}}
        <div class="xl:col-span-2 bg-white rounded-xl border border-[#e3e6f0] p-4 space-y-3">
            <div class="flex items-center justify-between">
                <h2 class="text-sm font-extrabold text-[#4e73df]">Daftar PM Terjadwal per Mesin ({{ $summary['period_start'] }} — {{ $summary['period_end'] }})</h2>
                <span class="text-[10px] text-slate-400">Grouping: Line → Mesin → Tanggal</span>
            </div>

            @forelse($summary['rows_by_machine'] as $machineGroup)
                <div class="border border-[#e3e6f0] rounded-lg overflow-hidden">
                    <div class="px-3 py-2 bg-[#f8f9fc] flex flex-wrap items-center justify-between gap-2 border-b border-[#e3e6f0]">
                        <div class="flex items-center gap-2 min-w-0">
                            <span class="px-2 py-0.5 rounded bg-blue-50 text-[#4e73df] text-[10px] font-bold font-mono">{{ $machineGroup['line_code'] }}</span>
                            <span class="font-bold text-slate-800 text-xs truncate">{{ $machineGroup['machine_name'] }}</span>
                            <span class="text-[10px] text-slate-500 font-mono">{{ $machineGroup['machine_code'] }}</span>
                            <span class="text-[10px] text-slate-400">{{ $machineGroup['category'] }}@if($machineGroup['location']) • {{ $machineGroup['location'] }}@endif</span>
                        </div>
                        <div class="flex items-center gap-1.5 text-[10px]">
                            @if($machineGroup['done_total'] > 0 && !empty($machineGroup['items'][0]['machine_id']))
                                <a href="{{ route('preventive-maintenance.print', ['status' => 'done', 'machine_id' => $machineGroup['items'][0]['machine_id'], 'line' => $machineGroup['line_code'], 'month' => $month, 'year' => $year]) }}"
                                    target="_blank"
                                    class="px-2 py-0.5 rounded bg-emerald-600 hover:bg-emerald-700 text-white font-bold inline-flex items-center gap-1">
                                    🖨 Cetak Checksheet Terisi
                                </a>
                            @endif
                            <span class="px-2 py-0.5 rounded bg-emerald-50 text-emerald-700 font-bold">Selesai {{ $machineGroup['done_total'] }}</span>
                            <span class="px-2 py-0.5 rounded bg-rose-50 text-rose-700 font-bold">Terlambat {{ $machineGroup['late_total'] }}</span>
                            <span class="px-2 py-0.5 rounded bg-blue-50 text-[#4e73df] font-bold">Terjadwal {{ $machineGroup['pending_total'] }}</span>
                        </div>
                    </div>
                    <div class="overflow-x-auto">
                        <table class="w-full text-left border-collapse text-[11px]">
                            <thead>
                                <tr class="text-slate-500 font-bold bg-white border-b border-[#e3e6f0]">
                                    <th class="py-1.5 px-3">Tanggal PM</th>
                                    <th class="py-1.5 px-3">Kegiatan PM</th>
                                    <th class="py-1.5 px-3">Frekuensi</th>
                                    <th class="py-1.5 px-3">PIC</th>
                                    <th class="py-1.5 px-3">Tgl Pelaksanaan</th>
                                    <th class="py-1.5 px-3 text-right">Jam</th>
                                    <th class="py-1.5 px-3">Status</th>
                                    <th class="py-1.5 px-3">Temuan</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-[#eef0f6]">
                                @foreach($machineGroup['items'] as $row)
                                    <tr class="{{ $row['status'] === 'terlambat' ? 'bg-rose-50/40' : '' }} hover:bg-blue-25">
                                        <td class="py-1.5 px-3 font-mono font-bold">{{ $row['scheduled_date'] }}</td>
                                        <td class="py-1.5 px-3">
                                            <div class="flex items-center gap-1.5 flex-wrap">
                                                <span class="font-semibold text-slate-800">{{ $row['plan_name'] }}</span>
                                                @if(!empty($row['schedule_id']))
                                                    <span class="px-1.5 py-0.5 rounded text-[9px] font-bold {{ ($row['schedule_source'] ?? '') === 'manual' ? 'bg-violet-100 text-violet-800' : 'bg-indigo-50 text-indigo-700' }}">
                                                        {{ ($row['schedule_source'] ?? '') === 'manual' ? 'Manual' : 'Generated' }}
                                                    </span>
                                                @endif
                                                @if(!empty($row['requires_running']))
                                                    <span class="px-1.5 py-0.5 rounded bg-teal-50 text-teal-700 text-[9px] font-bold" title="Pengukuran saat mesin hidup: Senin–Jumat">
                                                        Sen–Jum
                                                    </span>
                                                @endif
                                                @if($canManagePm && !empty($row['schedule_id']))
                                                    <button type="button"
                                                        data-schedule="{{ json_encode([
                                                            'action' => route('preventive-maintenance.schedules.update', $row['schedule_id']),
                                                            'delete_action' => route('preventive-maintenance.schedules.destroy', $row['schedule_id']),
                                                            'title' => $row['machine_name'].' — '.$row['plan_name'],
                                                            'scheduled_date' => $row['scheduled_date_iso'],
                                                            'estimated_hours' => $row['estimated_hours'],
                                                            'pic_name' => $row['pic_name'],
                                                            'notes' => $row['schedule_notes'] ?? '',
                                                            'requires_running' => !empty($row['requires_running']),
                                                            'has_execution' => !empty($row['execution_id']),
                                                        ]) }}"
                                                        onclick="openEditPmScheduleModal(JSON.parse(this.dataset.schedule))"
                                                        class="px-1.5 py-0.5 rounded bg-indigo-100 hover:bg-indigo-200 text-indigo-900 text-[9.5px] font-bold" title="Edit manual jadwal hasil generate">
                                                        ✎ Edit Jadwal
                                                    </button>
                                                @endif
                                                @if($canManagePm && isset($plansById[$row['plan_id']]))
                                                    <button type="button"
                                                        data-reschedule="{{ json_encode([
                                                            'action' => route('preventive-maintenance.plans.reschedule', $row['plan_id']),
                                                            'title' => $row['machine_name'].' — '.$row['plan_name'],
                                                            'from_date' => $row['scheduled_date_iso'],
                                                            'from_label' => $row['scheduled_date'],
                                                        ]) }}"
                                                        onclick="openReschedulePmModal(JSON.parse(this.dataset.reschedule))"
                                                        class="px-1.5 py-0.5 rounded bg-sky-100 hover:bg-sky-200 text-sky-900 text-[9.5px] font-bold" title="Pindahkan ke hari lain">
                                                        📅 Pindah Hari
                                                    </button>
                                                    <button type="button"
                                                        data-plan="{{ $planEditPayload($plansById[$row['plan_id']]) }}"
                                                        onclick="openEditPmPlanModal(JSON.parse(this.dataset.plan))"
                                                        class="px-1.5 py-0.5 rounded bg-amber-100 hover:bg-amber-200 text-amber-900 text-[9.5px] font-bold">
                                                        ✎ Edit Plan
                                                    </button>
                                                @endif
                                            </div>
                                            @if(!empty($row['checklist']))
                                                <details class="mt-1">
                                                    <summary class="cursor-pointer text-[10px] font-bold text-[#4e73df] hover:underline">
                                                        Lihat {{ count($row['checklist']) }} Item Check
                                                    </summary>
                                                    <ul class="mt-1 space-y-0.5 pl-2 border-l-2 border-blue-200 text-[10px] text-slate-700">
                                                        @foreach($row['checklist'] as $chk)
                                                            <li>• {{ $chk }}</li>
                                                        @endforeach
                                                    </ul>
                                                </details>
                                            @endif
                                        </td>
                                        <td class="py-1.5 px-3">{{ $row['frequency'] }}</td>
                                        <td class="py-1.5 px-3">{{ $row['pic_name'] }}</td>
                                        <td class="py-1.5 px-3 font-mono">{{ $row['execution_date'] ?? '-' }}</td>
                                        <td class="py-1.5 px-3 font-mono text-right">{{ number_format($row['actual_hours'], 1) }}</td>
                                        <td class="py-1.5 px-3">
                                            <div class="flex items-center gap-1.5 flex-wrap">
                                                <span class="px-2 py-0.5 rounded text-[10px] font-bold {{ $statusBadge[$row['status']] ?? 'bg-slate-100 text-slate-700' }}">
                                                    {{ $statusLabel[$row['status']] ?? $row['status'] }}
                                                </span>
                                                @if(!empty($row['execution_id']) && !empty($row['machine_id']))
                                                    <a href="{{ route('preventive-maintenance.print', ['status' => 'done', 'machine_id' => $row['machine_id'], 'line' => $row['line_code'], 'month' => $month, 'year' => $year]) }}"
                                                        target="_blank"
                                                        title="Print Checksheet Mesin Ini"
                                                        class="px-1.5 py-0.5 rounded bg-slate-100 hover:bg-emerald-100 text-slate-700 hover:text-emerald-800 border border-slate-200 text-[9.5px] font-bold">
                                                        🖨 Print
                                                    </a>
                                                @endif
                                            </div>
                                        </td>
                                        <td class="py-1.5 px-3 text-slate-600">{{ \Illuminate\Support\Str::limit($row['findings'] ?? '-', 45) }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </div>
            @empty
                <div class="py-8 text-center text-slate-400">
                    <i data-lucide="calendar-x" class="w-6 h-6 mx-auto mb-2 opacity-40"></i>
                    <div class="text-xs">Belum ada rencana PM aktif. Tambahkan master mesin dan rencana PM terlebih dahulu.</div>
                </div>
            @endforelse
        </div>

        {{-- Panel kanan: form input + rekap temuan --}}
        <div class="space-y-4">
            {{-- Form Input Hasil PM --}}
            <div id="form-pm" class="bg-white rounded-xl border border-[#e3e6f0] p-4 space-y-3">
                <h2 class="text-sm font-extrabold text-[#4e73df] flex items-center gap-1.5">
                    <i data-lucide="clipboard-check" class="w-4 h-4"></i> Input Hasil PM
                </h2>
                <form method="POST" action="{{ route('preventive-maintenance.executions.store') }}" class="space-y-2.5 text-xs">
                    @csrf
                    <div>
                        <label class="block font-bold text-slate-600 mb-1">Rencana PM *</label>
                        <select id="pm-exec-plan-select" name="maintenance_pm_plan_id" required class="w-full px-3 py-2 border border-[#d1d3e2] rounded-lg">
                            <option value="">— Pilih Rencana PM —</option>
                            @foreach($plans as $plan)
                                <option value="{{ $plan->id }}">{{ $plan->machine?->line_code }} · {{ $plan->machine?->name }} — {{ $plan->name }} ({{ $plan->frequency }})</option>
                            @endforeach
                        </select>
                    </div>
                    <div id="pm-dynamic-checklist-box" class="hidden p-2.5 rounded-lg bg-[#f8f9fc] border border-[#e3e6f0] space-y-1.5">
                        <div class="flex items-center justify-between">
                            <span class="text-[11px] font-bold text-[#4e73df]">Checklist Pengecekan Item</span>
                            <span id="pm-dynamic-checklist-count" class="text-[10px] font-mono text-slate-500"></span>
                        </div>
                        <div id="pm-dynamic-checklist-rows" class="space-y-1.5 max-h-56 overflow-y-auto pr-1"></div>
                    </div>
                    <div class="grid grid-cols-2 gap-2.5">
                        <div>
                            <label class="block font-bold text-slate-600 mb-1">Tanggal Terjadwal *</label>
                            <input type="date" name="scheduled_date" value="{{ now()->format('Y-m-d') }}" required class="w-full px-3 py-2 border border-[#d1d3e2] rounded-lg font-mono">
                        </div>
                        <div>
                            <label class="block font-bold text-slate-600 mb-1">Tanggal Pelaksanaan</label>
                            <input type="date" name="execution_date" value="{{ now()->format('Y-m-d') }}" class="w-full px-3 py-2 border border-[#d1d3e2] rounded-lg font-mono">
                        </div>
                    </div>
                    <div class="grid grid-cols-2 gap-2.5">
                        <div>
                            <label class="block font-bold text-slate-600 mb-1">Status *</label>
                            <select name="status" required class="w-full px-3 py-2 border border-[#d1d3e2] rounded-lg">
                                @foreach($statuses as $st)
                                    <option value="{{ $st }}">{{ $statusLabel[$st] ?? $st }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div>
                            <label class="block font-bold text-slate-600 mb-1">Pelaksana</label>
                            <input type="text" name="executor_name" value="{{ auth()->user()?->name }}" class="w-full px-3 py-2 border border-[#d1d3e2] rounded-lg">
                        </div>
                    </div>
                    <div class="grid grid-cols-2 gap-2.5">
                        <div>
                            <label class="block font-bold text-slate-600 mb-1">Jam Pengerjaan</label>
                            <input type="number" step="0.1" min="0" name="actual_hours" value="0" class="w-full px-3 py-2 border border-[#d1d3e2] rounded-lg font-mono">
                        </div>
                        <div>
                            <label class="block font-bold text-slate-600 mb-1">Downtime (Jam)</label>
                            <input type="number" step="0.1" min="0" name="downtime_hours" value="0" class="w-full px-3 py-2 border border-[#d1d3e2] rounded-lg font-mono">
                        </div>
                    </div>
                    <div>
                        <label class="block font-bold text-slate-600 mb-1">Temuan / Cacat</label>
                        <textarea name="findings" rows="2" placeholder="mis. Pelekatan baut longgar, level oli kurang..." class="w-full px-3 py-2 border border-[#d1d3e2] rounded-lg"></textarea>
                    </div>
                    <div>
                        <label class="block font-bold text-slate-600 mb-1">Tindakan yang Diambil</label>
                        <textarea name="action_taken" rows="2" placeholder="mis. Pengetatan baut, replenish oli..." class="w-full px-3 py-2 border border-[#d1d3e2] rounded-lg"></textarea>
                    </div>
                    @if(isset($spareparts) && $spareparts->isNotEmpty())
                        <div class="p-2.5 rounded-lg bg-[#f8f9fc] border border-[#e3e6f0] space-y-2">
                            <div class="text-[11px] font-bold text-slate-700">Pemakaian Sparepart (Opsional)</div>
                            <div class="grid grid-cols-3 gap-2">
                                <div class="col-span-2">
                                    <select name="sparepart_id" class="w-full px-2.5 py-1.5 border border-[#d1d3e2] rounded-lg bg-white">
                                        <option value="">— Tanpa Sparepart —</option>
                                        @foreach($spareparts as $sp)
                                            <option value="{{ $sp->id }}">{{ $sp->code }} — {{ $sp->nama_part }} (Stok: {{ $sp->stok_aktual }} {{ $sp->satuan }})</option>
                                        @endforeach
                                    </select>
                                </div>
                                <div>
                                    <input type="number" step="0.01" min="0.01" name="sparepart_qty" placeholder="Qty" class="w-full px-2.5 py-1.5 border border-[#d1d3e2] rounded-lg font-mono bg-white">
                                </div>
                            </div>
                        </div>
                    @endif
                    <div class="flex justify-end">
                        <button type="submit" class="px-5 py-2 btn-epindo-green rounded-lg text-xs font-extrabold flex items-center gap-1.5">
                            <i data-lucide="save" class="w-3.5 h-3.5"></i> Simpan Hasil PM
                        </button>
                    </div>
                </form>
            </div>

            {{-- KPI MNT-01 --}}
            <div class="bg-white rounded-xl border border-[#e3e6f0] p-4 space-y-2.5">
                <h2 class="text-sm font-extrabold text-[#4e73df] flex items-center gap-1.5">
                    <i data-lucide="gauge" class="w-4 h-4"></i> KPI MNT-01 — Preventive Maintenance Completion
                </h2>
                <div class="p-3 rounded-lg bg-[#f8f9fc] border border-[#e3e6f0] space-y-2">
                    <div class="flex items-center justify-between">
                        <span class="text-[10px] font-bold uppercase text-slate-500">Rekap Periode Ini</span>
                        <span class="text-[10px] font-mono text-slate-500">{{ $month }}/{{ $year }}</span>
                    </div>
                    <div class="text-2xl font-extrabold font-mono {{ $summary['completion_pct'] >= $summary['target_pct'] ? 'text-emerald-700' : 'text-amber-700' }}">
                        {{ number_format($summary['completion_pct'], 2) }}%
                    </div>
                    <div class="text-[10px] text-slate-500">
                        {{ $summary['done_total'] }} PM selesai dari {{ $summary['scheduled_total'] }} PM terjadwal
                        • Target {{ $summary['target_pct'] }}%
                    </div>
                    @if($kpiActual)
                        <div class="pt-2 border-t border-[#e3e6f0] space-y-1">
                            <div class="flex items-center justify-between text-[10px]">
                                <span class="font-bold text-slate-600">Realisasi KPI tersimpan</span>
                                <span class="font-mono font-extrabold text-slate-800">{{ number_format((float) $kpiActual->actual_value, 2) }}%</span>
                            </div>
                            <div class="flex items-center gap-2 text-[10px] text-slate-500">
                                <span class="px-1.5 py-0.5 rounded bg-slate-100 text-slate-600 font-bold uppercase">{{ strtoupper((string) $kpiActual->status->value) }}</span>
                                <span>Sumber: {{ strtoupper((string) $kpiActual->source) }}</span>
                            </div>
                            @if($kpiActual->note)
                                <div class="text-[10px] text-slate-500 leading-snug">{{ $kpiActual->note }}</div>
                            @endif
                        </div>
                    @else
                        <div class="pt-2 border-t border-[#e3e6f0] text-[10px] text-slate-500">
                            Belum ada realisasi KPI tersimpan untuk periode ini. Klik <strong>Sync KPI</strong> untuk memperbarui otomatis.
                        </div>
                    @endif
                </div>
            </div>

            {{-- Rekap Temuan --}}
            <div class="bg-white rounded-xl border border-[#e3e6f0] p-4 space-y-2.5">
                <h2 class="text-sm font-extrabold text-[#4e73df] flex items-center gap-1.5">
                    <i data-lucide="alert-triangle" class="w-4 h-4"></i> Rekap Temuan PM
                </h2>
                @forelse($findings as $f)
                    <div class="p-2.5 rounded-lg bg-amber-50 border border-amber-200">
                        <div class="flex items-center justify-between gap-2">
                            <span class="text-xs font-bold text-amber-900 truncate">{{ $f['machine_name'] }}</span>
                            <span class="px-2 py-0.5 rounded bg-amber-200 text-amber-900 text-[10px] font-bold">{{ $f['total_findings'] }} temuan</span>
                        </div>
                        <ul class="mt-1.5 space-y-1">
                            @foreach($f['items'] as $it)
                                <li class="text-[10px] text-slate-700 leading-snug flex items-start justify-between gap-2">
                                    <span>• {{ $it['scheduled_date'] }} — {{ \Illuminate\Support\Str::limit($it['findings'], 70) }}</span>
                                    @if(!empty($it['repair_order']))
                                        <a href="{{ route('surat-perintaan-perbaikan.edit', $it['repair_order']['id']) }}"
                                           class="shrink-0 px-1.5 py-0.5 rounded bg-blue-100 text-blue-800 hover:bg-blue-200 font-mono font-bold text-[9px]"
                                           title="Buka SPP tindak lanjut">
                                            {{ $it['repair_order']['nomor'] }}
                                        </a>
                                    @elseif(!empty($it['execution_id']) && auth()->user()?->can('create', \App\Models\RepairOrder::class))
                                        <a href="{{ route('surat-perintaan-perbaikan.create', ['pm_execution_id' => $it['execution_id']]) }}"
                                           class="shrink-0 px-1.5 py-0.5 rounded bg-white border border-amber-300 text-amber-900 hover:bg-amber-100 font-bold text-[9px]"
                                           title="Buat Surat Permintaan Perbaikan dari temuan PM ini">
                                            Buat SPP →
                                        </a>
                                    @endif
                                </li>
                            @endforeach
                        </ul>
                    </div>
                @empty
                    <div class="py-5 text-center text-slate-400 text-[11px]">Tidak ada temuan PM pada periode ini.</div>
                @endforelse
            </div>

            {{-- Analitik Checklist NG & Biaya Sparepart PM --}}
            @if(isset($pmAnalytics))
            <div class="bg-white rounded-xl border border-[#e3e6f0] p-4 space-y-2.5">
                <h2 class="text-sm font-extrabold text-[#4e73df] flex items-center gap-1.5">
                    <i data-lucide="activity" class="w-4 h-4"></i> Item Checklist NG &amp; Sparepart PM
                </h2>
                <div class="grid grid-cols-2 gap-2">
                    <div class="p-2.5 rounded-lg bg-rose-50 border border-rose-200">
                        <div class="text-[10px] font-bold uppercase text-rose-700">Item NG</div>
                        <div class="text-lg font-extrabold font-mono text-rose-800">{{ $pmAnalytics['ng_total'] }}</div>
                    </div>
                    <div class="p-2.5 rounded-lg bg-blue-50 border border-blue-200">
                        <div class="text-[10px] font-bold uppercase text-blue-700">Biaya Sparepart PM</div>
                        <div class="text-sm font-extrabold font-mono text-blue-900 mt-0.5">Rp {{ number_format($pmAnalytics['sparepart_total_cost'], 0, ',', '.') }}</div>
                        <div class="text-[10px] text-blue-700">{{ $pmAnalytics['sparepart_tx_count'] }} transaksi</div>
                    </div>
                </div>
                @if(!empty($pmAnalytics['ng_items']))
                    <div class="space-y-1">
                        <div class="text-[10px] font-bold uppercase text-slate-500">Daftar Item NG Terbaru</div>
                        <ul class="space-y-1">
                            @foreach($pmAnalytics['ng_items'] as $ng)
                                <li class="text-[10px] text-slate-700 bg-rose-50/60 border border-rose-100 rounded px-2 py-1 leading-snug">
                                    <span class="font-bold text-rose-800">{{ $ng['machine_name'] }}</span> · {{ $ng['item_name'] }}
                                    @if($ng['measured_value'])<span class="font-mono text-rose-700">({{ $ng['measured_value'] }})</span>@endif
                                    <span class="text-slate-400">— {{ $ng['scheduled_date'] }}</span>
                                </li>
                            @endforeach
                        </ul>
                    </div>
                @endif
                @if(!empty($pmAnalytics['sparepart_items']))
                    <div class="space-y-1 pt-1 border-t border-[#e3e6f0]">
                        <div class="text-[10px] font-bold uppercase text-slate-500">Pemakaian Sparepart PM</div>
                        <ul class="space-y-1">
                            @foreach($pmAnalytics['sparepart_items'] as $sp)
                                <li class="text-[10px] text-slate-700 flex items-center justify-between gap-2">
                                    <span class="truncate">• <span class="font-mono font-bold">{{ $sp['code'] }}</span> {{ $sp['nama_part'] }} ({{ $sp['qty'] }} {{ $sp['satuan'] }})</span>
                                    <span class="shrink-0 font-mono text-slate-600">Rp {{ number_format($sp['cost'], 0, ',', '.') }}</span>
                                </li>
                            @endforeach
                        </ul>
                    </div>
                @endif
            </div>
            @endif

            {{-- Master Mesin & Rencana PM --}}
            <div id="master-pm-plans" class="bg-white rounded-xl border border-[#e3e6f0] p-4 space-y-3">
                <div class="flex items-center justify-between gap-2">
                    <h2 class="text-sm font-extrabold text-[#4e73df] flex items-center gap-1.5">
                        <i data-lucide="settings" class="w-4 h-4"></i> Master Mesin & Rencana PM
                    </h2>
                    @if(! $canManagePm)
                        <span class="px-2 py-0.5 rounded bg-slate-100 text-slate-600 text-[10px] font-bold">Read-Only</span>
                    @endif
                </div>

                @if($canManagePm)
                <details class="border border-[#e3e6f0] rounded-lg">
                    <summary class="px-3 py-2 cursor-pointer text-xs font-bold text-slate-700 bg-[#f8f9fc]">+ Tambah Master Mesin</summary>
                    <form method="POST" action="{{ route('preventive-maintenance.machines.store') }}" class="p-3 space-y-2 text-xs">
                        @csrf
                        <div class="grid grid-cols-2 gap-2">
                            <div>
                                <label class="block font-bold text-slate-600 mb-1">Line *</label>
                                <select name="line_code" required class="w-full px-2.5 py-1.5 border border-[#d1d3e2] rounded-lg">
                                    @foreach($lineCodes as $lc)<option value="{{ $lc }}">{{ $lc }}</option>@endforeach
                                </select>
                            </div>
                            <div>
                                <label class="block font-bold text-slate-600 mb-1">Kode Mesin *</label>
                                <input type="text" name="code" required class="w-full px-2.5 py-1.5 border border-[#d1d3e2] rounded-lg font-mono">
                            </div>
                        </div>
                        <div>
                            <label class="block font-bold text-slate-600 mb-1">Nama Mesin *</label>
                            <input type="text" name="name" required class="w-full px-2.5 py-1.5 border border-[#d1d3e2] rounded-lg">
                        </div>
                        <div class="grid grid-cols-2 gap-2">
                            <div>
                                <label class="block font-bold text-slate-600 mb-1">Kategori</label>
                                <input type="text" name="category" placeholder="Produksi / Bak / Jig" class="w-full px-2.5 py-1.5 border border-[#d1d3e2] rounded-lg">
                            </div>
                            <div>
                                <label class="block font-bold text-slate-600 mb-1">Lokasi</label>
                                <input type="text" name="location" class="w-full px-2.5 py-1.5 border border-[#d1d3e2] rounded-lg">
                            </div>
                        </div>
                        <div class="flex justify-end">
                            <button type="submit" class="px-4 py-1.5 btn-epindo-blue rounded-lg text-[11px] font-extrabold">Simpan Mesin</button>
                        </div>
                    </form>
                </details>

                <details class="border border-[#e3e6f0] rounded-lg">
                    <summary class="px-3 py-2 cursor-pointer text-xs font-bold text-slate-700 bg-[#f8f9fc]">+ Tambah Rencana PM</summary>
                    <form method="POST" action="{{ route('preventive-maintenance.plans.store') }}" class="p-3 space-y-2 text-xs">
                        @csrf
                        <div>
                            <label class="block font-bold text-slate-600 mb-1">Mesin *</label>
                            <select name="maintenance_machine_id" required class="w-full px-2.5 py-1.5 border border-[#d1d3e2] rounded-lg">
                                <option value="">— Pilih Mesin —</option>
                                @foreach($machines as $m)
                                    <option value="{{ $m->id }}">{{ $m->line_code }} · {{ $m->code }} — {{ $m->name }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div>
                            <label class="block font-bold text-slate-600 mb-1">Nama Kegiatan PM *</label>
                            <input type="text" name="name" required class="w-full px-2.5 py-1.5 border border-[#d1d3e2] rounded-lg">
                        </div>
                        <div class="grid grid-cols-2 gap-2">
                            <div>
                                <label class="block font-bold text-slate-600 mb-1">Frekuensi *</label>
                                <select name="frequency" required class="w-full px-2.5 py-1.5 border border-[#d1d3e2] rounded-lg">
                                    @foreach(\App\Models\MaintenancePmPlan::FREQUENCIES as $f)<option value="{{ $f }}">{{ $f }}</option>@endforeach
                                </select>
                            </div>
                            <div>
                                <label class="block font-bold text-slate-600 mb-1">Interval (Hari) *</label>
                                <input type="number" name="frequency_days" value="7" min="1" max="365" required class="w-full px-2.5 py-1.5 border border-[#d1d3e2] rounded-lg font-mono">
                            </div>
                        </div>
                        <div class="grid grid-cols-2 gap-2">
                            <div>
                                <label class="block font-bold text-slate-600 mb-1">PIC</label>
                                <input type="text" name="pic_name" value="Operator & Leader Maintenance Mesin" class="w-full px-2.5 py-1.5 border border-[#d1d3e2] rounded-lg">
                            </div>
                            <div>
                                <label class="block font-bold text-slate-600 mb-1">Estimasi Jam</label>
                                <input type="number" step="0.5" min="0" name="estimated_hours" value="1" class="w-full px-2.5 py-1.5 border border-[#d1d3e2] rounded-lg font-mono">
                            </div>
                        </div>
                        <div>
                            <label class="block font-bold text-slate-600 mb-1">Checklist (1 item per baris)</label>
                            <textarea name="checklist" rows="3" class="w-full px-2.5 py-1.5 border border-[#d1d3e2] rounded-lg font-mono text-[11px]"></textarea>
                        </div>
                        <div class="flex justify-end">
                            <button type="submit" class="px-4 py-1.5 btn-epindo-blue rounded-lg text-[11px] font-extrabold">Simpan Rencana</button>
                        </div>
                    </form>
                </details>
                @endif

                <div class="overflow-x-auto max-h-[420px] overflow-y-auto">
                    <table class="w-full text-left border-collapse text-[11px]">
                        <thead>
                            <tr class="text-slate-500 font-bold bg-[#f8f9fc] border-b border-[#e3e6f0]">
                                <th class="py-1.5 px-2">Line</th>
                                <th class="py-1.5 px-2">Mesin</th>
                                <th class="py-1.5 px-2">Rencana PM</th>
                                <th class="py-1.5 px-2">Freq</th>
                                @if($canManagePm)
                                    <th class="py-1.5 px-2 text-right">Aksi</th>
                                @endif
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-[#eef0f6]">
                            @forelse($plans as $plan)
                                <tr class="hover:bg-blue-25">
                                    <td class="py-1.5 px-2 font-mono font-bold text-[#4e73df]">{{ $plan->machine?->line_code }}</td>
                                    <td class="py-1.5 px-2">{{ $plan->machine?->name }}</td>
                                    <td class="py-1.5 px-2">
                                        <div>{{ $plan->name }}</div>
                                        <div class="text-[10px] text-slate-400">PIC: {{ $plan->pic_name ?: '-' }}</div>
                                    </td>
                                    <td class="py-1.5 px-2 whitespace-nowrap">{{ $plan->frequency }}</td>
                                    @if($canManagePm)
                                        <td class="py-1.5 px-2 text-right whitespace-nowrap">
                                            <button type="button"
                                                data-plan="{{ json_encode([
                                                    'action' => route('preventive-maintenance.plans.update', $plan),
                                                    'name' => $plan->name,
                                                    'frequency' => $plan->frequency,
                                                    'frequency_days' => $plan->frequency_days,
                                                    'pic_name' => $plan->pic_name ?? 'Operator & Leader Maintenance Mesin',
                                                    'estimated_hours' => $plan->estimated_hours,
                                                    'checklist' => is_array($plan->checklist) ? implode("\n", $plan->checklist) : '',
                                                ]) }}"
                                                onclick="openEditPmPlanModal(JSON.parse(this.dataset.plan))"
                                                class="text-[#4e73df] font-bold hover:underline mr-2" title="Ubah Rencana PM">Edit</button>
                                            <form method="POST" action="{{ route('preventive-maintenance.plans.destroy', $plan) }}" class="inline" onsubmit="return confirm('Nonaktifkan rencana PM ini?')">
                                                @csrf
                                                @method('DELETE')
                                                <button type="submit" class="text-rose-600 font-bold hover:underline" title="Nonaktifkan">✕</button>
                                            </form>
                                        </td>
                                    @endif
                                </tr>
                            @empty
                                <tr><td colspan="{{ $canManagePm ? 5 : 4 }}" class="py-4 text-center text-slate-400">Belum ada rencana PM.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</div>

@if($canManagePm)
<div id="edit-pm-plan-modal" class="fixed inset-0 bg-slate-900/60 z-50 hidden items-center justify-center p-4">
    <div class="bg-white rounded-xl max-w-lg w-full p-5 shadow-2xl border border-[#e3e6f0] space-y-3">
        <div class="flex items-center justify-between border-b border-[#e3e6f0] pb-2.5">
            <h3 class="text-sm font-extrabold text-[#4e73df]">Ubah Rencana Preventive Maintenance</h3>
            <button type="button" onclick="closeEditPmPlanModal()" class="text-slate-400 hover:text-slate-700 font-bold text-sm">✕</button>
        </div>
        <form id="edit-pm-plan-form" method="POST" action="" class="space-y-2.5 text-xs">
            @csrf
            @method('PUT')
            <div>
                <label class="block font-bold text-slate-600 mb-1">Nama Kegiatan PM *</label>
                <input type="text" name="name" required class="w-full px-2.5 py-1.5 border border-[#d1d3e2] rounded-lg">
            </div>
            <div class="grid grid-cols-2 gap-2">
                <div>
                    <label class="block font-bold text-slate-600 mb-1">Frekuensi *</label>
                    <select name="frequency" required class="w-full px-2.5 py-1.5 border border-[#d1d3e2] rounded-lg">
                        @foreach(\App\Models\MaintenancePmPlan::FREQUENCIES as $f)<option value="{{ $f }}">{{ $f }}</option>@endforeach
                    </select>
                </div>
                <div>
                    <label class="block font-bold text-slate-600 mb-1">Interval (Hari) *</label>
                    <input type="number" name="frequency_days" min="1" max="365" required class="w-full px-2.5 py-1.5 border border-[#d1d3e2] rounded-lg font-mono">
                </div>
            </div>
            <div class="grid grid-cols-2 gap-2">
                <div>
                    <label class="block font-bold text-slate-600 mb-1">PIC</label>
                    <input type="text" name="pic_name" class="w-full px-2.5 py-1.5 border border-[#d1d3e2] rounded-lg">
                </div>
                <div>
                    <label class="block font-bold text-slate-600 mb-1">Estimasi Jam</label>
                    <input type="number" step="0.5" min="0" name="estimated_hours" class="w-full px-2.5 py-1.5 border border-[#d1d3e2] rounded-lg font-mono">
                </div>
            </div>
            <div>
                <label class="block font-bold text-slate-600 mb-1">Checklist (1 item per baris)</label>
                <textarea name="checklist" rows="6" class="w-full px-2.5 py-1.5 border border-[#d1d3e2] rounded-lg font-mono text-[11px]"></textarea>
            </div>
            <div class="flex justify-end gap-2 pt-1">
                <button type="button" onclick="closeEditPmPlanModal()" class="px-3.5 py-1.5 rounded-lg border border-[#d1d3e2] text-slate-600 font-bold">Batal</button>
                <button type="submit" class="px-4 py-1.5 btn-epindo-blue rounded-lg font-extrabold">Simpan Perubahan</button>
            </div>
        </form>
    </div>
</div>
<div id="edit-pm-schedule-modal" class="fixed inset-0 bg-slate-900/60 z-50 hidden items-center justify-center p-4">
    <div class="bg-white rounded-xl max-w-md w-full p-5 shadow-2xl border border-[#e3e6f0] space-y-3">
        <div class="flex items-center justify-between border-b border-[#e3e6f0] pb-2.5">
            <h3 class="text-sm font-extrabold text-[#4e73df]">✎ Edit Manual Jadwal PM</h3>
            <button type="button" onclick="closeEditPmScheduleModal()" class="text-slate-400 hover:text-slate-700 font-bold text-sm">✕</button>
        </div>
        <div id="edit-pm-schedule-title" class="text-xs font-bold text-slate-700 bg-[#f8f9fc] border border-[#e3e6f0] rounded-lg px-3 py-2"></div>
        <form id="edit-pm-schedule-form" method="POST" action="" class="space-y-2.5 text-xs">
            @csrf
            @method('PUT')
            <div class="grid grid-cols-2 gap-2.5">
                <div>
                    <label class="block font-bold text-slate-600 mb-1">Tanggal Jadwal *</label>
                    <input type="date" name="scheduled_date" required class="w-full px-2.5 py-1.5 border border-[#d1d3e2] rounded-lg font-mono">
                </div>
                <div>
                    <label class="block font-bold text-slate-600 mb-1">Estimasi Jam (Maks 0.5) *</label>
                    <input type="number" step="0.05" min="0.1" max="0.5" name="estimated_hours" required class="w-full px-2.5 py-1.5 border border-[#d1d3e2] rounded-lg font-mono">
                </div>
            </div>
            <div>
                <label class="block font-bold text-slate-600 mb-1">PIC</label>
                <input type="text" name="pic_name" class="w-full px-2.5 py-1.5 border border-[#d1d3e2] rounded-lg">
            </div>
            <div>
                <label class="block font-bold text-slate-600 mb-1">Catatan Edit Manual</label>
                <input type="text" name="notes" placeholder="Opsional: alasan penyesuaian jadwal" class="w-full px-2.5 py-1.5 border border-[#d1d3e2] rounded-lg">
            </div>
            <p id="edit-pm-schedule-hint" class="text-[10.5px] text-slate-500"></p>
            <div class="flex items-center justify-between gap-2 pt-1">
                <button type="button" id="edit-pm-schedule-delete-btn" onclick="submitDeletePmSchedule()" class="px-3 py-1.5 rounded-lg bg-rose-50 hover:bg-rose-100 text-rose-700 border border-rose-200 font-bold text-[11px]">Hapus Jadwal</button>
                <div class="flex gap-2">
                    <button type="button" onclick="closeEditPmScheduleModal()" class="px-3.5 py-1.5 rounded-lg border border-[#d1d3e2] text-slate-600 font-bold">Batal</button>
                    <button type="submit" class="px-4 py-1.5 btn-epindo-blue rounded-lg font-extrabold">Simpan Jadwal</button>
                </div>
            </div>
        </form>
        <form id="delete-pm-schedule-form" method="POST" action="" class="hidden">
            @csrf
            @method('DELETE')
        </form>
    </div>
</div>
<div id="reschedule-pm-modal" class="fixed inset-0 bg-slate-900/60 z-50 hidden items-center justify-center p-4">
    <div class="bg-white rounded-xl max-w-md w-full p-5 shadow-2xl border border-[#e3e6f0] space-y-3">
        <div class="flex items-center justify-between border-b border-[#e3e6f0] pb-2.5">
            <h3 class="text-sm font-extrabold text-[#4e73df]">📅 Pindahkan Hari Jadwal PM</h3>
            <button type="button" onclick="closeReschedulePmModal()" class="text-slate-400 hover:text-slate-700 font-bold text-sm">✕</button>
        </div>
        <div id="reschedule-pm-title" class="text-xs font-bold text-slate-700 bg-[#f8f9fc] border border-[#e3e6f0] rounded-lg px-3 py-2"></div>
        <form id="reschedule-pm-form" method="POST" action="" class="space-y-2.5 text-xs">
            @csrf
            <input type="hidden" name="from_date" value="">
            <div class="grid grid-cols-2 gap-2.5">
                <div>
                    <label class="block font-bold text-slate-600 mb-1">Tanggal Semula</label>
                    <input type="text" id="reschedule-from-label" readonly class="w-full px-2.5 py-1.5 border border-[#d1d3e2] bg-slate-100 rounded-lg font-mono text-slate-600">
                </div>
                <div>
                    <label class="block font-bold text-slate-600 mb-1">Pindah ke Tanggal *</label>
                    <input type="date" name="to_date" min="{{ $pmStartDate }}" max="{{ $pmEndDate }}" required class="w-full px-2.5 py-1.5 border border-[#d1d3e2] rounded-lg font-mono">
                </div>
            </div>
            <div>
                <label class="block font-bold text-slate-600 mb-1">Alasan Pemindahan (Opsional)</label>
                <input type="text" name="reason" placeholder="mis. Line produksi penuh / mesin sedang overhaul" class="w-full px-2.5 py-1.5 border border-[#d1d3e2] rounded-lg">
            </div>
            <p class="text-[10.5px] text-slate-500">Pilih hari kerja (Senin–Sabtu, bukan libur nasional) dalam periode {{ $pmStartDate }} s/d {{ $pmEndDate }}.</p>
            <div class="flex justify-end gap-2 pt-1">
                <button type="button" onclick="closeReschedulePmModal()" class="px-3.5 py-1.5 rounded-lg border border-[#d1d3e2] text-slate-600 font-bold">Batal</button>
                <button type="submit" class="px-4 py-1.5 btn-epindo-blue rounded-lg font-extrabold">Pindahkan Jadwal</button>
            </div>
        </form>
    </div>
</div>
<script>
    function openEditPmScheduleModal(data) {
        const modal = document.getElementById('edit-pm-schedule-modal');
        const form = document.getElementById('edit-pm-schedule-form');
        const delForm = document.getElementById('delete-pm-schedule-form');
        const delBtn = document.getElementById('edit-pm-schedule-delete-btn');
        const hint = document.getElementById('edit-pm-schedule-hint');
        if (!modal || !form) return;
        form.action = data.action;
        if (delForm) delForm.action = data.delete_action || '';
        document.getElementById('edit-pm-schedule-title').textContent = data.title || '';
        const dateInput = form.querySelector('[name=scheduled_date]');
        dateInput.value = data.scheduled_date || '';
        dateInput.readOnly = !!data.has_execution;
        form.querySelector('[name=estimated_hours]').value = Math.min(0.5, Number(data.estimated_hours || 0.5));
        form.querySelector('[name=pic_name]').value = data.pic_name || '';
        form.querySelector('[name=notes]').value = data.notes || '';
        if (delBtn) delBtn.style.display = data.has_execution ? 'none' : '';
        if (hint) {
            let msg = data.requires_running
                ? 'PM ini memerlukan pengukuran saat mesin hidup: jadwal wajib Senin–Jumat (bukan libur nasional/cuti bersama HRD).'
                : 'Pilih hari kerja Senin–Sabtu (bukan libur nasional/cuti bersama HRD).';
            if (data.has_execution) {
                msg += ' Jadwal ini sudah memiliki realisasi PM sehingga tanggal tidak dapat diubah.';
            }
            hint.textContent = msg;
        }
        modal.classList.remove('hidden');
        modal.classList.add('flex');
    }
    function closeEditPmScheduleModal() {
        const modal = document.getElementById('edit-pm-schedule-modal');
        if (!modal) return;
        modal.classList.add('hidden');
        modal.classList.remove('flex');
    }
    function submitDeletePmSchedule() {
        const delForm = document.getElementById('delete-pm-schedule-form');
        if (!delForm || !delForm.action) return;
        if (confirm('Hapus jadwal PM ini?')) {
            delForm.submit();
        }
    }
    function openReschedulePmModal(data) {
        const modal = document.getElementById('reschedule-pm-modal');
        const form = document.getElementById('reschedule-pm-form');
        if (!modal || !form) return;
        form.action = data.action;
        document.getElementById('reschedule-pm-title').textContent = data.title || '';
        form.querySelector('[name=from_date]').value = data.from_date || '';
        document.getElementById('reschedule-from-label').value = data.from_label || data.from_date || '';
        form.querySelector('[name=to_date]').value = data.from_date || '';
        form.querySelector('[name=reason]').value = '';
        modal.classList.remove('hidden');
        modal.classList.add('flex');
    }
    function closeReschedulePmModal() {
        const modal = document.getElementById('reschedule-pm-modal');
        if (!modal) return;
        modal.classList.add('hidden');
        modal.classList.remove('flex');
    }
    function openEditPmPlanModal(data) {
        const modal = document.getElementById('edit-pm-plan-modal');
        const form = document.getElementById('edit-pm-plan-form');
        if (!modal || !form) return;
        form.action = data.action;
        form.querySelector('[name=name]').value = data.name || '';
        form.querySelector('[name=frequency]').value = data.frequency || 'Bulanan';
        form.querySelector('[name=frequency_days]').value = data.frequency_days || 30;
        form.querySelector('[name=pic_name]').value = data.pic_name || '';
        form.querySelector('[name=estimated_hours]').value = data.estimated_hours ?? 1;
        form.querySelector('[name=checklist]').value = data.checklist || '';
        modal.classList.remove('hidden');
        modal.classList.add('flex');
    }
    function closeEditPmPlanModal() {
        const modal = document.getElementById('edit-pm-plan-modal');
        if (!modal) return;
        modal.classList.add('hidden');
        modal.classList.remove('flex');
    }
</script>
@endif
@php
    $pmPlanChecklistsMap = [];
    foreach ($plans as $pl) {
        $itemsPayload = [];
        if ($pl->relationLoaded('items') && $pl->items->isNotEmpty()) {
            foreach ($pl->items as $pi) {
                $itemsPayload[] = [
                    'id' => $pi->id,
                    'item_name' => $pi->item_name,
                    'method' => $pi->method,
                    'standard' => $pi->standard,
                    'input_type' => $pi->input_type,
                ];
            }
        } elseif (is_array($pl->checklist)) {
            foreach ($pl->checklist as $rawLine) {
                $parsed = \App\Models\MaintenancePmPlanItem::parseRawLine((string) $rawLine);
                if ($parsed['item_name'] !== '') {
                    $itemsPayload[] = [
                        'id' => null,
                        'item_name' => $parsed['item_name'],
                        'method' => $parsed['method'],
                        'standard' => $parsed['standard'],
                        'input_type' => $parsed['input_type'],
                    ];
                }
            }
        }
        $pmPlanChecklistsMap[$pl->id] = $itemsPayload;
    }
@endphp
<script>
    (function () {
        const planSelect = document.getElementById('pm-exec-plan-select');
        const box = document.getElementById('pm-dynamic-checklist-box');
        const rowsEl = document.getElementById('pm-dynamic-checklist-rows');
        const countEl = document.getElementById('pm-dynamic-checklist-count');
        if (!planSelect || !box || !rowsEl) return;

        const checklistMap = @json($pmPlanChecklistsMap);

        function escapeHtml(str) {
            return String(str ?? '')
                .replace(/&/g, '&amp;')
                .replace(/</g, '&lt;')
                .replace(/>/g, '&gt;')
                .replace(/"/g, '&quot;');
        }

        function renderChecklist(planId) {
            const items = checklistMap[planId] || [];
            if (!items.length) {
                box.classList.add('hidden');
                rowsEl.innerHTML = '';
                if (countEl) countEl.textContent = '';
                return;
            }
            box.classList.remove('hidden');
            if (countEl) countEl.textContent = items.length + ' item';
            rowsEl.innerHTML = items.map((it, idx) => {
                const meta = [it.method ? 'Metode: ' + it.method : '', it.standard ? 'Std: ' + it.standard : '']
                    .filter(Boolean).join(' · ');
                const planItemHidden = it.id
                    ? `<input type="hidden" name="checklist_result[${idx}][plan_item_id]" value="${it.id}">`
                    : '';
                return `
                    <div class="p-2 rounded bg-white border border-[#e3e6f0] space-y-1">
                        ${planItemHidden}
                        <input type="hidden" name="checklist_result[${idx}][item_name]" value="${escapeHtml(it.item_name)}">
                        <div class="text-[11px] font-semibold text-slate-700 leading-snug">${idx + 1}. ${escapeHtml(it.item_name)}</div>
                        ${meta ? `<div class="text-[10px] text-slate-400 leading-tight">${escapeHtml(meta)}</div>` : ''}
                        <div class="grid grid-cols-3 gap-1.5 pt-0.5">
                            <select name="checklist_result[${idx}][status]" class="px-2 py-1 border border-[#d1d3e2] rounded text-[11px] font-bold bg-white">
                                <option value="ok">OK</option>
                                <option value="ng">NG</option>
                                <option value="na">N/A</option>
                            </select>
                            <input type="text" name="checklist_result[${idx}][measured_value]" placeholder="${escapeHtml(it.input_type || 'Nilai/Catatan')}" class="col-span-2 px-2 py-1 border border-[#d1d3e2] rounded text-[11px] bg-white">
                        </div>
                    </div>
                `;
            }).join('');
        }

        planSelect.addEventListener('change', () => renderChecklist(planSelect.value));
        if (planSelect.value) {
            renderChecklist(planSelect.value);
        }
    })();
</script>
@endsection
