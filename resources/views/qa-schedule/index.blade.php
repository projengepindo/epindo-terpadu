@extends('layouts.erp')

@section('title', 'Penjadwalan Uji QA — EPINDO')

@section('content')
@php
    $statusBadge = [
        'scheduled' => 'bg-blue-50 text-[#4e73df] border border-blue-100',
        'done' => 'bg-emerald-100 text-emerald-800 border border-emerald-100',
        'skipped' => 'bg-slate-200 text-slate-700 border border-slate-200',
    ];
    $statusLabel = [
        'scheduled' => 'Terjadwal',
        'done' => 'Selesai',
        'skipped' => 'Dilewati',
    ];
    $programLabel = [
        'sst' => 'SST',
        'cass' => 'CASS',
        'thickness' => 'Thickness',
        'kalibrasi_internal' => 'Kalibrasi Internal',
        'kalibrasi_eksternal' => 'Kalibrasi Eksternal',
    ];
    $programColor = [
        'sst' => 'text-blue-700',
        'cass' => 'text-amber-700',
        'thickness' => 'text-emerald-700',
        'kalibrasi_internal' => 'text-indigo-700',
        'kalibrasi_eksternal' => 'text-purple-700',
    ];
@endphp

<div class="space-y-4">
    {{-- Page Header --}}
    <div class="flex flex-wrap items-center justify-between gap-3">
        <div>
            <h2 class="text-sm font-extrabold text-[#4e73df] flex items-center gap-1.5">
                <i data-lucide="calendar-search" class="w-4 h-4"></i>
                Penjadwalan Uji QA
            </h2>
            <p class="text-[11px] text-slate-500">
                SST (harian per grup warna), CASS (bulanan minggu terakhir), Thickness (harian per line),
                dan Kalibrasi Internal / Eksternal.
            </p>
        </div>
        <div class="flex flex-wrap items-center gap-2">
            <form method="POST" action="{{ route('qa-schedule.generate') }}" class="flex items-center gap-2">
                @csrf
                <input type="hidden" name="date" value="{{ $from }}">
                <button type="submit" name="cass" value="1" class="px-3 py-2 bg-amber-600 hover:bg-amber-700 text-white rounded-lg text-xs font-extrabold flex items-center gap-1.5 whitespace-nowrap">
                    <i data-lucide="calendar" class="w-3.5 h-3.5"></i> Generate CASS Bulanan
                </button>
                <button type="submit" class="px-3.5 py-2 bg-[#4e73df] hover:bg-[#3c5fc2] text-white rounded-lg text-xs font-extrabold flex items-center gap-1.5 whitespace-nowrap">
                    <i data-lucide="refresh-cw" class="w-3.5 h-3.5"></i> Generate Harian
                </button>
            </form>
            <a href="{{ route('qa-schedule.index', array_merge(request()->only(['from','to','line','program','status']), ['from' => now()->format('Y-m-d'), 'to' => now()->format('Y-m-d')])) }}"
               class="px-3 py-2 bg-white hover:bg-slate-50 text-slate-700 border border-[#d1d3e2] rounded-lg text-xs font-extrabold flex items-center gap-1.5 whitespace-nowrap">
                <i data-lucide="today" class="w-3.5 h-3.5"></i> Hari Ini
            </a>
        </div>
    </div>

    {{-- Flash Messages --}}
    @if(session('success'))
        <div class="mb-2 px-4 py-3 rounded-lg bg-emerald-50 border-l-4 border-[#1cc88a] text-emerald-900 text-xs font-semibold flex items-center justify-between gap-2 shadow-2xs">
            <div class="flex items-center gap-2">
                <i data-lucide="check-circle-2" class="w-4 h-4 text-[#1cc88a] shrink-0"></i>
                <span>{{ session('success') }}</span>
            </div>
            <button type="button" onclick="this.parentElement.remove()" class="text-emerald-600 hover:text-emerald-900"><i data-lucide="x" class="w-4 h-4"></i></button>
        </div>
    @endif

    {{-- KPI Cards --}}
    <div class="grid grid-cols-2 lg:grid-cols-4 gap-3">
        <div class="bg-white rounded-xl border border-[#e3e6f0] border-l-4 border-l-[#4e73df] p-3.5">
            <div class="text-[10px] font-bold uppercase text-slate-500">Total Jadwal</div>
            <div class="text-xl font-extrabold font-mono text-slate-800 mt-0.5">{{ $stats['total'] }}</div>
            <div class="text-[10px] text-slate-500 mt-0.5">{{ $from }} s.d. {{ $to }}</div>
        </div>
        <div class="bg-white rounded-xl border border-[#e3e6f0] border-l-4 border-l-[#1cc88a] p-3.5">
            <div class="text-[10px] font-bold uppercase text-slate-500">Selesai</div>
            <div class="text-xl font-extrabold font-mono text-emerald-700 mt-0.5">{{ $stats['done'] }}</div>
            <div class="text-[10px] text-slate-500 mt-0.5">{{ $stats['total'] > 0 ? round(($stats['done'] / $stats['total']) * 100) : 0 }}% tercapai</div>
        </div>
        <div class="bg-white rounded-xl border border-[#e3e6f0] border-l-4 border-l-[#4e73df] p-3.5">
            <div class="text-[10px] font-bold uppercase text-slate-500">Terjadwal</div>
            <div class="text-xl font-extrabold font-mono text-[#4e73df] mt-0.5">{{ $stats['scheduled'] }}</div>
            <div class="text-[10px] text-slate-500 mt-0.5">Menunggu eksekusi</div>
        </div>
        <div class="bg-white rounded-xl border border-[#e3e6f0] border-l-4 border-l-[#e74a3b] p-3.5">
            <div class="text-[10px] font-bold uppercase text-slate-500">Overdue</div>
            <div class="text-xl font-extrabold font-mono text-rose-700 mt-0.5">{{ $stats['overdue'] }}</div>
            <div class="text-[10px] text-slate-500 mt-0.5">Melewati due_date</div>
        </div>
    </div>

    {{-- Filter Bar --}}
    <div class="bg-white rounded-xl border border-[#e3e6f0] shadow-2xs overflow-hidden">
        <form method="GET" action="{{ route('qa-schedule.index') }}" class="px-4 py-3 grid grid-cols-1 sm:grid-cols-12 gap-3 items-end">
            <div class="sm:col-span-2">
                <label class="block text-[11px] font-bold text-slate-600 mb-1">Dari Tanggal</label>
                <input type="date" name="from" value="{{ $from }}"
                    class="w-full px-3 py-2 bg-white border border-[#d1d3e2] rounded-lg text-xs font-semibold text-slate-700 focus:outline-none focus:border-[#4e73df]">
            </div>
            <div class="sm:col-span-2">
                <label class="block text-[11px] font-bold text-slate-600 mb-1">Sampai Tanggal</label>
                <input type="date" name="to" value="{{ $to }}"
                    class="w-full px-3 py-2 bg-white border border-[#d1d3e2] rounded-lg text-xs font-semibold text-slate-700 focus:outline-none focus:border-[#4e73df]">
            </div>
            <div class="sm:col-span-2">
                <label class="block text-[11px] font-bold text-slate-600 mb-1">Line Produksi</label>
                <select name="line" class="w-full px-3 py-2 bg-white border border-[#d1d3e2] rounded-lg text-xs font-semibold text-slate-700 focus:outline-none focus:border-[#4e73df]">
                    <option value="">Semua Line</option>
                    @foreach($lines as $lc)
                        <option value="{{ $lc }}" @selected($lineFilter === $lc)>{{ $lc }}</option>
                    @endforeach
                </select>
            </div>
            <div class="sm:col-span-2">
                <label class="block text-[11px] font-bold text-slate-600 mb-1">Program Uji</label>
                <select name="program" class="w-full px-3 py-2 bg-white border border-[#d1d3e2] rounded-lg text-xs font-semibold text-slate-700 focus:outline-none focus:border-[#4e73df]">
                    <option value="">Semua Program</option>
                    @foreach($programs as $prog)
                        <option value="{{ $prog->code }}" @selected($programFilter === $prog->code)>
                            {{ $programLabel[$prog->code] ?? $prog->name }}
                        </option>
                    @endforeach
                </select>
            </div>
            <div class="sm:col-span-2">
                <label class="block text-[11px] font-bold text-slate-600 mb-1">Status</label>
                <select name="status" class="w-full px-3 py-2 bg-white border border-[#d1d3e2] rounded-lg text-xs font-semibold text-slate-700 focus:outline-none focus:border-[#4e73df]">
                    <option value="">Semua Status</option>
                    <option value="scheduled" @selected($statusFilter === 'scheduled')>Terjadwal</option>
                    <option value="done" @selected($statusFilter === 'done')>Selesai</option>
                    <option value="skipped" @selected($statusFilter === 'skipped')>Dilewati</option>
                </select>
            </div>
            <div class="sm:col-span-2 flex gap-2">
                <button type="submit" class="flex-1 px-4 py-2 btn-epindo-green rounded-lg text-xs font-extrabold flex items-center justify-center gap-1.5 shadow-xs transition">
                    <i data-lucide="search" class="w-3.5 h-3.5"></i> Tampilkan
                </button>
                <a href="{{ route('qa-schedule.index') }}"
                    class="px-3 py-2 bg-white hover:bg-slate-50 text-slate-700 border border-[#d1d3e2] rounded-lg text-xs font-extrabold flex items-center justify-center gap-1.5 whitespace-nowrap">
                    <i data-lucide="rotate-ccw" class="w-3.5 h-3.5"></i> Reset
                </a>
            </div>
        </form>
    </div>

    {{-- Jadwal Uji Table --}}
    <div class="bg-white rounded-xl border border-[#e3e6f0] overflow-hidden">
        <div class="border-b border-[#eef0f6] px-4 py-2.5 flex items-center justify-between">
            <span class="text-xs font-bold uppercase text-slate-500">Daftar Jadwal Uji</span>
            <span class="text-[10px] font-mono text-slate-400">{{ $schedules->count() }} data</span>
        </div>
        @if($schedules->isNotEmpty())
            <div class="overflow-x-auto">
                <table class="w-full text-left border-collapse text-[11px]">
                    <thead>
                        <tr class="text-slate-500 font-bold bg-white border-b border-[#eef0f6]">
                            <th class="py-1.5 px-3">Tgl Uji</th>
                            <th class="py-1.5 px-3">Line</th>
                            <th class="py-1.5 px-3">Program</th>
                            <th class="py-1.5 px-3">Grup Warna</th>
                            <th class="py-1.5 px-3">Part</th>
                            <th class="py-1.5 px-3">Due Date</th>
                            <th class="py-1.5 px-3 text-center">Status</th>
                            <th class="py-1.5 px-3 text-right">Verdict</th>
                            <th class="py-1.5 px-3 text-right">Aksi</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-[#eef0f6]">
                        @foreach($schedules as $s)
                            @php
                                $overdue = $s->status === 'scheduled' && $s->due_date && $s->due_date->isPast();
                                $progCode = $s->program->code ?? 'sst';
                                $badgeClass = $statusBadge[$s->status] ?? 'bg-slate-100 text-slate-600';
                            @endphp
                            <tr class="{{ $overdue ? 'bg-rose-50/40' : '' }} hover:bg-blue-25 group">
                                <td class="py-1.5 px-3 whitespace-nowrap font-mono">{{ $s->test_date->format('d-m-Y') }}</td>
                                <td class="py-1.5 px-3">
                                    <span class="px-2 py-0.5 rounded bg-blue-50 text-[#4e73df] text-[10px] font-bold font-mono">{{ $s->line_code }}</span>
                                </td>
                                <td class="py-1.5 px-3">
                                    <span class="{{ $programColor[$progCode] ?? 'text-slate-700' }} font-semibold">{{ $programLabel[$progCode] ?? $s->program->name }}</span>
                                </td>
                                <td class="py-1.5 px-3">
                                    {{ $s->colorGroup ? $s->colorGroup->group_name : '-' }}
                                </td>
                                <td class="py-1.5 px-3">
                                    <div class="font-mono text-slate-700">{{ $s->part_id ?? '-' }}</div>
                                    @if($s->part_name)
                                        <div class="text-[10px] text-slate-500 truncate max-w-[200px]">{{ $s->part_name }}</div>
                                    @endif
                                </td>
                                <td class="py-1.5 px-3 whitespace-nowrap">
                                    @if($s->due_date)
                                        <span class="{{ $overdue ? 'text-rose-700 font-bold' : 'text-slate-700 font-mono' }}">
                                            {{ $s->due_date->format('d-m-Y') }}
                                        </span>
                                        @if($overdue)
                                            <div class="text-[10px] text-rose-600 font-bold">Overdue</div>
                                        @endif
                                    @else
                                        <span class="text-slate-400">—</span>
                                    @endif
                                </td>
                                <td class="py-1.5 px-3 text-center">
                                    <span class="px-2 py-0.5 rounded {{ $badgeClass }} text-[10px] font-bold">
                                        {{ $statusLabel[$s->status] ?? $s->status }}
                                    </span>
                                </td>
                                <td class="py-1.5 px-3 text-right">
                                    @if($s->result)
                                        <span class="{{ $s->result->verdict === 'pass' ? 'text-emerald-700' : 'text-rose-700' }} font-bold text-xs">
                                            {{ strtoupper($s->result->verdict) }}
                                        </span>
                                    @else
                                        <span class="text-slate-400">—</span>
                                    @endif
                                </td>
                                <td class="py-1.5 px-3 text-right">
                                    <div class="flex items-center justify-end gap-1.5">
                                        <a href="{{ route('qa-schedule.show', $s) }}"
                                           class="px-2 py-1 rounded bg-[#4e73df] text-white text-[10px] font-bold hover:opacity-90 shrink-0">
                                            Detail
                                        </a>
                                        @if($s->status === 'scheduled')
                                            <form method="POST" action="{{ route('qa-schedule.execute', $s) }}" class="inline">
                                                @csrf
                                                <button type="submit" class="px-2 py-1 rounded bg-emerald-600 text-white text-[10px] font-bold hover:bg-emerald-700 shrink-0" onclick="return confirm('Tandai jadwal ini sebagai selesai dieksekusi?')">
                                                    Selesai
                                                </button>
                                            </form>
                                        @endif
                                        @if($s->status === 'scheduled')
                                            <form method="POST" action="{{ route('qa-schedule.skip', $s) }}" class="inline">
                                                @csrf
                                                <button type="submit" class="px-2 py-1 rounded bg-slate-200 text-slate-700 text-[10px] font-bold hover:bg-slate-300 shrink-0" onclick="return confirm('Lewati jadwal ini?')">
                                                    Skip
                                                </button>
                                            </form>
                                        @endif
                                    </div>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @else
            <div class="px-6 py-8 text-center">
                <div class="w-12 h-12 rounded-full bg-slate-100 flex items-center justify-center mx-auto mb-3">
                    <i data-lucide="calendar-x" class="w-6 h-6 text-slate-400"></i>
                </div>
                <p class="text-xs font-bold text-slate-500">Tidak ada jadwal uji</p>
                <p class="text-[10px] text-slate-400 mt-1">Coba generate jadwal harian atau CASS bulanan di atas.</p>
            </div>
        @endif
    </div>

    {{-- Empty State / Quick Actions when no data --}}
    @if($schedules->isEmpty())
        <div class="grid grid-cols-2 lg:grid-cols-3 gap-3">
            <form method="POST" action="{{ route('qa-schedule.generate') }}" class="bg-white rounded-xl border border-[#e3e6f0] p-4">
                @csrf
                <input type="hidden" name="date" value="{{ now()->format('Y-m-d') }}">
                <div class="flex items-center justify-between">
                    <div>
                        <div class="text-[10px] font-bold uppercase text-slate-400">Generate Harian</div>
                        <div class="text-lg font-extrabold text-[#4e73df]">SST + Thickness</div>
                    </div>
                    <button type="submit" class="mt-3 px-3 py-2 bg-[#4e73df] text-white rounded-lg text-xs font-bold flex items-center gap-1.5">
                        <i data-lucide="play" class="w-3.5 h-3.5"></i> Jalankan
                    </button>
                </div>
                <p class="text-[10px] text-slate-500 mt-3">1 sample per grup warna aktif per line (SST) dan 1 uji per line (Thickness).</p>
            </form>

            <form method="POST" action="{{ route('qa-schedule.generate') }}" class="bg-white rounded-xl border border-[#e3e6f0] p-4">
                @csrf
                <input type="hidden" name="cass" value="1">
                <input type="hidden" name="cass_month" value="{{ now()->format('Y-m') }}">
                <div class="flex items-center justify-between">
                    <div>
                        <div class="text-[10px] font-bold uppercase text-slate-400">Generate Bulanan</div>
                        <div class="text-lg font-extrabold text-amber-600">CASS</div>
                    </div>
                    <button type="submit" class="mt-3 px-3 py-2 bg-amber-600 text-white rounded-lg text-xs font-bold flex items-center gap-1.5">
                        <i data-lucide="play" class="w-3.5 h-3.5"></i> Jalankan
                    </button>
                </div>
                <p class="text-[10px] text-slate-500 mt-3">Dijadwalkan minggu terakhir bulan; due_date = hari kerja terakhir.</p>
            </form>
        </div>
    @endif
</div>

@push('scripts')
<script>
    document.addEventListener('DOMContentLoaded', () => {
        lucide.createIcons();
    });
</script>
@endpush
