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
                <a href="{{ route('preventive-maintenance.print', ['line' => $lineCode, 'month' => $month, 'year' => $year]) }}" target="_blank"
                    title="Cetak Check Sheet Preventive per Mesin (Format Manual A4 Landscape)"
                    class="px-3 py-2 bg-white hover:bg-slate-50 text-slate-700 border border-[#d1d3e2] rounded-lg text-xs font-extrabold flex items-center justify-center gap-1.5 whitespace-nowrap">
                    <i data-lucide="printer" class="w-3.5 h-3.5 text-[#4e73df]"></i> Cetak PDF
                </a>
                <a href="{{ route('preventive-maintenance.index', ['line' => $lineCode, 'month' => $month, 'year' => $year]) }}#form-pm"
                    class="px-3 py-2 btn-epindo-blue rounded-lg text-xs font-extrabold flex items-center justify-center gap-1.5">
                    <i data-lucide="plus" class="w-3.5 h-3.5"></i> Input PM
                </a>
                <form method="POST" action="{{ route('preventive-maintenance.kpi-sync') }}" class="shrink-0">
                    @csrf
                    <input type="hidden" name="month" value="{{ $month }}">
                    <input type="hidden" name="year" value="{{ $year }}">
                    <button type="submit" title="Perbarui KPI MNT-01 dengan % PM Completion periode ini"
                        class="px-3 py-2 btn-epindo-green rounded-lg text-xs font-extrabold flex items-center justify-center gap-1.5 whitespace-nowrap">
                        <i data-lucide="refresh-cw" class="w-3.5 h-3.5"></i> Sync KPI
                    </button>
                </form>
                <form method="POST" action="{{ route('preventive-maintenance.sync-erp') }}" class="shrink-0">
                    @csrf
                    <button type="submit" title="Sinkronisasi Master Mesin (listmesin_mtc) & Breakdown (mtc_mesin) dari ERP Existing"
                        class="px-3 py-2 bg-slate-100 hover:bg-slate-200 text-slate-700 border border-[#d1d3e2] rounded-lg text-xs font-extrabold flex items-center justify-center gap-1.5 whitespace-nowrap">
                        <i data-lucide="database" class="w-3.5 h-3.5 text-[#4e73df]"></i> Sync ERP
                    </button>
                </form>
            </div>
        </form>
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
            <div class="text-[10px] text-slate-500 mt-0.5">{{ $summary['notifications_enabled'] ? 'Belum ada eksekusi' : 'Aktif mulai 15 Des 2026' }}</div>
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

    {{-- Tugas Harian Man Power Preventive (Dikelompokkan per Line Proses + Carry-Over Terlewat) --}}
    <div class="bg-white rounded-xl border border-[#e3e6f0] p-4 space-y-3">
        <div class="flex flex-wrap items-center justify-between gap-2">
            <div>
                <h2 class="text-sm font-extrabold text-[#4e73df] flex items-center gap-1.5">
                    <i data-lucide="clipboard-check" class="w-4 h-4"></i>
                    Tugas Harian Man Power Preventive — {{ $dailyTasks['date_label'] }}
                </h2>
                <p class="text-[11px] text-slate-500">
                    Dikelompokkan per <strong>Line Proses</strong>. Pekerjaan dari tanggal sebelumnya yang belum selesai (terlewat sejak 15 Des 2026) otomatis masuk ke jadwal hari ini.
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
                    <a href="{{ route('preventive-maintenance.print', ['line' => $lineCode, 'month' => \Carbon\Carbon::parse($taskDate)->month, 'year' => \Carbon\Carbon::parse($taskDate)->year, 'task_date' => $taskDate]) }}" target="_blank"
                        class="px-2.5 py-1 rounded bg-[#4e73df] text-white hover:opacity-90">
                        Cetak Check Sheet Tgl Ini
                    </a>
                @endif
            </div>
        </div>

        @if(! $dailyTasks['is_active_period'])
            <div class="p-3 rounded-lg bg-blue-50 border border-blue-200 text-xs text-blue-900">
                Penjadwalan dan notifikasi Preventive Maintenance dimulai tanggal <strong>{{ $dailyTasks['pm_start_label'] }}</strong>. Tidak ada tugas atau notifikasi pelaksanaan sebelum tanggal tersebut.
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
                                            <td class="py-1.5 px-3 text-right">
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
                    <span id="master-schedule-toggle-label">Tampilkan Tabel</span> <span id="master-schedule-toggle-icon">▼</span>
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
            </div>
        </div>

        <div id="master-schedule-body" class="hidden space-y-3">
        <div class="overflow-x-auto max-h-[420px]">
            <table class="w-full text-left border-collapse text-[11px]">
                <thead class="sticky top-0 bg-[#f8f9fc] z-10">
                    <tr class="text-slate-600 font-bold border-b border-[#e3e6f0]">
                        <th rowspan="2" class="py-2 px-2.5 border-r border-[#e3e6f0] text-center w-10">No</th>
                        <th rowspan="2" class="py-2 px-2.5 border-r border-[#e3e6f0] text-center w-16">Line</th>
                        <th rowspan="2" class="py-2 px-2.5 border-r border-[#e3e6f0] min-w-[200px]">Nama Mesin</th>
                        <th colspan="12" class="py-1.5 px-2 border-r border-[#e3e6f0] text-center">Bulan ({{ $masterSchedule['year'] }})</th>
                        <th rowspan="2" class="py-2 px-2.5 min-w-[160px]">Keterangan</th>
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
                            <td class="py-2 px-2.5 text-[10.5px] text-slate-600">{{ $msRow['keterangan'] }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="16" class="py-6 text-center text-slate-400">Tidak ada jadwal mesin untuk filter ini.</td></tr>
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
                                            <div class="font-semibold text-slate-800">{{ $row['plan_name'] }}</div>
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
                                            <span class="px-2 py-0.5 rounded text-[10px] font-bold {{ $statusBadge[$row['status']] ?? 'bg-slate-100 text-slate-700' }}">
                                                {{ $statusLabel[$row['status']] ?? $row['status'] }}
                                            </span>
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
                        <select name="maintenance_pm_plan_id" required class="w-full px-3 py-2 border border-[#d1d3e2] rounded-lg">
                            <option value="">— Pilih Rencana PM —</option>
                            @foreach($plans as $plan)
                                <option value="{{ $plan->id }}">{{ $plan->machine?->line_code }} · {{ $plan->machine?->name }} — {{ $plan->name }} ({{ $plan->frequency }})</option>
                            @endforeach
                        </select>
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
                        <ul class="mt-1.5 space-y-0.5">
                            @foreach($f['items'] as $it)
                                <li class="text-[10px] text-slate-700 leading-snug">• {{ $it['scheduled_date'] }} — {{ \Illuminate\Support\Str::limit($it['findings'], 70) }}</li>
                            @endforeach
                        </ul>
                    </div>
                @empty
                    <div class="py-5 text-center text-slate-400 text-[11px]">Tidak ada temuan PM pada periode ini.</div>
                @endforelse
            </div>

            {{-- Master Mesin & Rencana PM --}}
            <div class="bg-white rounded-xl border border-[#e3e6f0] p-4 space-y-3">
                <h2 class="text-sm font-extrabold text-[#4e73df] flex items-center gap-1.5">
                    <i data-lucide="settings" class="w-4 h-4"></i> Master Mesin & Rencana PM
                </h2>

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
                                <input type="text" name="pic_name" class="w-full px-2.5 py-1.5 border border-[#d1d3e2] rounded-lg">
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

                <div class="overflow-x-auto">
                    <table class="w-full text-left border-collapse text-[11px]">
                        <thead>
                            <tr class="text-slate-500 font-bold bg-[#f8f9fc] border-b border-[#e3e6f0]">
                                <th class="py-1.5 px-2">Line</th>
                                <th class="py-1.5 px-2">Mesin</th>
                                <th class="py-1.5 px-2">Rencana PM</th>
                                <th class="py-1.5 px-2">Freq</th>
                                <th class="py-1.5 px-2 text-right">Aksi</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-[#eef0f6]">
                            @forelse($plans as $plan)
                                <tr class="hover:bg-blue-25">
                                    <td class="py-1.5 px-2 font-mono font-bold text-[#4e73df]">{{ $plan->machine?->line_code }}</td>
                                    <td class="py-1.5 px-2">{{ $plan->machine?->name }}</td>
                                    <td class="py-1.5 px-2">{{ $plan->name }}</td>
                                    <td class="py-1.5 px-2">{{ $plan->frequency }}</td>
                                    <td class="py-1.5 px-2 text-right">
                                        <form method="POST" action="{{ route('preventive-maintenance.plans.destroy', $plan) }}" onsubmit="return confirm('Nonaktifkan rencana PM ini?')">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" class="text-rose-600 font-bold hover:underline" title="Nonaktifkan">✕</button>
                                        </form>
                                    </td>
                                </tr>
                            @empty
                                <tr><td colspan="5" class="py-4 text-center text-slate-400">Belum ada rencana PM.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</div>
@endsection
