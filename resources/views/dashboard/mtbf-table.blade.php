@extends('layouts.erp')

@section('title', 'Tabel MTBF & MTTR Mesin — EPINDO ISO 9001')

@section('content')
@php
    $mpSummary = $machineMetrics['summary'];
    $allMachines = $machineMetrics['machines'];
@endphp

<section class="space-y-5">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <div>
            <h1 class="text-lg font-extrabold text-slate-800">Tabel Perhitungan MTBF &amp; MTTR per Mesin</h1>
            <p class="text-xs text-slate-500">
                Sumber: <span class="font-mono">project_epindo.mtc_mesin</span> + <span class="font-mono">listmesin_mtc</span>
                @if($mpSummary['period_days'] > 0)
                    · Periode pengamatan: {{ $mpSummary['period_days'] }} hari ({{ number_format($mpSummary['period_hours'], 0, ',', '.') }} jam)
                @endif
            </p>
        </div>
        <div class="flex items-center gap-2">
            <a href="{{ route('dashboard.sla-table', request()->query()) }}" class="px-3.5 py-2 bg-white hover:bg-slate-50 text-slate-700 border border-[#d1d3e2] rounded-lg text-xs font-bold flex items-center gap-1.5">
                <i data-lucide="clock" class="w-3.5 h-3.5 text-[#4e73df]"></i> Lihat Tabel SLA
            </a>
            <a href="{{ route('dashboard.delay', request()->query()) }}" class="px-3.5 py-2 btn-epindo-blue rounded-lg text-xs font-bold flex items-center gap-1.5 shadow-2xs">
                <i data-lucide="arrow-left" class="w-3.5 h-3.5"></i> Kembali ke Dashboard
            </a>
        </div>
    </div>

    {{-- Filter --}}
    <div class="epindo-card p-4">
        <form method="GET" action="{{ route('dashboard.mtbf-table') }}" class="grid grid-cols-1 sm:grid-cols-12 gap-3 items-end text-xs">
            <div class="sm:col-span-2">
                <label class="block font-semibold text-slate-600 mb-1">Dari Tanggal</label>
                <input type="date" name="date_from" value="{{ $filters['date_from'] }}" class="w-full px-3 py-2 border border-[#d1d3e2] rounded-md">
            </div>
            <div class="sm:col-span-2">
                <label class="block font-semibold text-slate-600 mb-1">Sampai Tanggal</label>
                <input type="date" name="date_to" value="{{ $filters['date_to'] }}" class="w-full px-3 py-2 border border-[#d1d3e2] rounded-md">
            </div>
            <div class="sm:col-span-3">
                <label class="block font-semibold text-slate-600 mb-1">Line</label>
                <select name="line" class="w-full px-3 py-2 border border-[#d1d3e2] rounded-md">
                    <option value="ALL">Semua Line / Departemen</option>
                    @foreach($lines as $ln)
                        <option value="{{ $ln }}" @selected($filters['line'] === $ln)>Line {{ $ln }}</option>
                    @endforeach
                </select>
            </div>
            <div class="sm:col-span-3">
                <label class="block font-semibold text-slate-600 mb-1">Cari Mesin</label>
                <input type="text" name="q" value="{{ $filters['q'] }}" placeholder="Nama atau tipe mesin..." class="w-full px-3 py-2 border border-[#d1d3e2] rounded-md">
            </div>
            <div class="sm:col-span-2 flex gap-1.5">
                <button type="submit" class="flex-1 px-3 py-2 btn-epindo-green rounded-md font-bold">Tampilkan</button>
                <a href="{{ route('dashboard.mtbf-table') }}" class="px-3 py-2 bg-slate-100 hover:bg-slate-200 text-slate-600 rounded-md font-semibold">Reset</a>
            </div>
        </form>
    </div>

    {{-- Ringkasan --}}
    <div class="grid grid-cols-2 sm:grid-cols-5 gap-3">
        <div class="epindo-card border-l-4 border-l-[#4e73df] p-3">
            <div class="text-[10px] font-bold uppercase text-[#4e73df]">Mesin Tercatat</div>
            <div class="text-xl font-extrabold font-mono text-slate-700 mt-0.5">{{ $mpSummary['total_machines'] }}</div>
        </div>
        <div class="epindo-card border-l-4 border-l-[#e74a3b] p-3">
            <div class="text-[10px] font-bold uppercase text-[#e74a3b]">Total Kejadian</div>
            <div class="text-xl font-extrabold font-mono text-slate-700 mt-0.5">{{ number_format($mpSummary['total_failures'], 0, ',', '.') }}</div>
        </div>
        <div class="epindo-card border-l-4 border-l-[#f6c23e] p-3">
            <div class="text-[10px] font-bold uppercase text-amber-600">Total Downtime (Stop)</div>
            <div class="text-xl font-extrabold font-mono text-slate-700 mt-0.5">{{ number_format($mpSummary['total_downtime_hours'], 2) }} Jam</div>
            <div class="text-[10px] text-slate-400">Repair non-stop: {{ number_format($mpSummary['total_repair_hours'] ?? 0, 2) }} Jam</div>
        </div>
        <div class="epindo-card border-l-4 border-l-[#1cc88a] p-3">
            <div class="text-[10px] font-bold uppercase text-[#1cc88a]">Rata-rata MTBF</div>
            <div class="text-xl font-extrabold font-mono text-slate-700 mt-0.5">{{ number_format($mpSummary['avg_mtbf_hours'], 2) }} Jam</div>
        </div>
        <div class="epindo-card border-l-4 border-l-[#36b9cc] p-3">
            <div class="text-[10px] font-bold uppercase text-cyan-700">Rata-rata MTTR</div>
            <div class="text-xl font-extrabold font-mono text-slate-700 mt-0.5">{{ number_format($mpSummary['avg_mttr_hours'], 2) }} Jam</div>
        </div>
    </div>

    {{-- Tabel Lengkap --}}
    <div class="epindo-card overflow-hidden">
        <div class="epindo-card-header flex flex-wrap items-center justify-between gap-2">
            <div>
                <h2 class="text-sm font-bold text-[#4e73df]">Daftar Perhitungan MTBF &amp; MTTR per Mesin</h2>
                <p class="text-[10.5px] text-slate-400 mt-0.5">
                    MTBF = (Jam Periode − Downtime Stop) / Kejadian Stop · MTTR = Downtime Stop / Stop Selesai · Selain status Stop dihitung sebagai Repair.
                </p>
            </div>
            <span class="text-xs font-mono text-slate-500">{{ $allMachines->count() }} Mesin</span>
        </div>
        <div class="overflow-x-auto">
            <table class="w-full text-left border-collapse text-xs">
                <thead class="bg-[#f8f9fc]">
                    <tr class="text-slate-600 border-b border-[#e3e6f0] font-bold text-[11px]">
                        <th class="py-2.5 px-3 border-r border-[#e3e6f0] text-center">#</th>
                        <th class="py-2.5 px-3 border-r border-[#e3e6f0]">Line</th>
                        <th class="py-2.5 px-3 border-r border-[#e3e6f0] min-w-[200px]">Nama Mesin</th>
                        <th class="py-2.5 px-3 border-r border-[#e3e6f0]">Tipe</th>
                        <th class="py-2.5 px-3 border-r border-[#e3e6f0] text-right">Kejadian</th>
                        <th class="py-2.5 px-3 border-r border-[#e3e6f0] text-center">Stop Line / Repair</th>
                        <th class="py-2.5 px-3 border-r border-[#e3e6f0] text-right">Selesai</th>
                        <th class="py-2.5 px-3 border-r border-[#e3e6f0] text-right">Downtime Stop (Jam)</th>
                        <th class="py-2.5 px-3 border-r border-[#e3e6f0] text-right">Repair (Jam)</th>
                        <th class="py-2.5 px-3 border-r border-[#e3e6f0] text-right">MTBF (Jam)</th>
                        <th class="py-2.5 px-3 border-r border-[#e3e6f0] text-right">MTTR (Jam)</th>
                        <th class="py-2.5 px-3 border-r border-[#e3e6f0] text-right">Availability</th>
                        <th class="py-2.5 px-3 text-center">Terakhir</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-[#e3e6f0]">
                    @forelse($allMachines as $idx => $mc)
                        <tr class="hover:bg-[#f8f9fc]">
                            <td class="py-2 px-3 border-r border-[#e3e6f0] text-center font-mono text-slate-500">{{ $idx + 1 }}</td>
                            <td class="py-2 px-3 border-r border-[#e3e6f0] font-mono font-bold text-[#4e73df]">{{ $mc['line'] }}</td>
                            <td class="py-2 px-3 border-r border-[#e3e6f0] font-semibold text-slate-700">{{ $mc['nama_mesin'] }}</td>
                            <td class="py-2 px-3 border-r border-[#e3e6f0] text-slate-500 font-mono text-[11px]">{{ $mc['type_mesin'] }}</td>
                            <td class="py-2 px-3 border-r border-[#e3e6f0] text-right font-mono font-bold {{ $mc['total_failures'] >= 10 ? 'text-[#e74a3b]' : 'text-slate-700' }}">{{ $mc['total_failures'] }}</td>
                            <td class="py-2 px-3 border-r border-[#e3e6f0] text-center font-mono text-[11px] text-slate-500">{{ $mc['stop_line_count'] }} / {{ $mc['repair_count'] }}</td>
                            <td class="py-2 px-3 border-r border-[#e3e6f0] text-right font-mono">{{ $mc['completed_repairs'] }}</td>
                            <td class="py-2 px-3 border-r border-[#e3e6f0] text-right font-mono text-rose-700 font-semibold">{{ number_format($mc['total_downtime_hours'], 2) }}</td>
                            <td class="py-2 px-3 border-r border-[#e3e6f0] text-right font-mono text-slate-500">{{ number_format($mc['total_repair_hours'], 2) }}</td>
                            <td class="py-2 px-3 border-r border-[#e3e6f0] text-right font-mono font-bold text-[#4e73df]">{{ number_format($mc['mtbf_hours'], 2) }}</td>
                            <td class="py-2 px-3 border-r border-[#e3e6f0] text-right font-mono font-bold text-amber-600">{{ number_format($mc['mttr_hours'], 2) }}</td>
                            <td class="py-2 px-3 border-r border-[#e3e6f0] text-right font-mono">
                                <span class="px-2 py-0.5 rounded text-[10px] font-bold {{ $mc['availability_pct'] >= 95 ? 'bg-emerald-100 text-emerald-700' : ($mc['availability_pct'] >= 85 ? 'bg-amber-100 text-amber-700' : 'bg-rose-100 text-rose-700') }}">
                                    {{ number_format($mc['availability_pct'], 1) }}%
                                </span>
                            </td>
                            <td class="py-2 px-3 text-center font-mono text-[11px] text-slate-500">
                                {{ $mc['last_failure'] ? \Carbon\Carbon::parse($mc['last_failure'])->format('d/m/Y') : '-' }}
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="13" class="py-8 text-center text-slate-400">Tidak ada data mesin pada filter ini.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</section>
@endsection
