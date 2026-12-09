@extends('layouts.erp')

@section('title', 'Tabel Keterlambatan & Kepatuhan SLA — EPINDO ISO 9001')

@section('content')
@php $user = auth()->user(); @endphp

<section class="space-y-5">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <div>
            <h1 class="text-lg font-extrabold text-slate-800">Tabel Monitoring Keterlambatan &amp; Kepatuhan SLA</h1>
            <p class="text-xs text-slate-500">{{ $rows->count() }} SPK ditampilkan · Kepatuhan SLA: <strong>{{ $kpi['sla_pct'] }}%</strong></p>
        </div>
        <div class="flex items-center gap-2">
            <a href="{{ route('export.excel') }}" class="px-3.5 py-2 btn-epindo-green rounded-lg text-xs font-bold flex items-center gap-1.5 shadow-2xs">
                <i data-lucide="file-spreadsheet" class="w-3.5 h-3.5"></i> Export Rekap Excel
            </a>
            <a href="{{ route('dashboard.mtbf-table', request()->query()) }}" class="px-3.5 py-2 bg-white hover:bg-slate-50 text-slate-700 border border-[#d1d3e2] rounded-lg text-xs font-bold flex items-center gap-1.5">
                <i data-lucide="activity" class="w-3.5 h-3.5 text-[#4e73df]"></i> Lihat Tabel MTBF/MTTR
            </a>
            <a href="{{ route('dashboard.delay', request()->query()) }}" class="px-3.5 py-2 btn-epindo-blue rounded-lg text-xs font-bold flex items-center gap-1.5 shadow-2xs">
                <i data-lucide="arrow-left" class="w-3.5 h-3.5"></i> Kembali ke Dashboard
            </a>
        </div>
    </div>

    {{-- Filter --}}
    <div class="epindo-card p-4">
        <form method="GET" action="{{ route('dashboard.sla-table') }}" class="grid grid-cols-1 sm:grid-cols-12 gap-3 items-end text-xs">
            <div class="sm:col-span-2">
                <label class="block font-semibold text-slate-600 mb-1">Dari Tanggal</label>
                <input type="date" name="date_from" value="{{ $filters['date_from'] }}" class="w-full px-3 py-2 border border-[#d1d3e2] rounded-md">
            </div>
            <div class="sm:col-span-2">
                <label class="block font-semibold text-slate-600 mb-1">Sampai Tanggal</label>
                <input type="date" name="date_to" value="{{ $filters['date_to'] }}" class="w-full px-3 py-2 border border-[#d1d3e2] rounded-md">
            </div>
            <div class="sm:col-span-2">
                <label class="block font-semibold text-slate-600 mb-1">Line</label>
                <select name="line" class="w-full px-3 py-2 border border-[#d1d3e2] rounded-md">
                    <option value="ALL">Semua Line</option>
                    @foreach($lines as $ln)
                        <option value="{{ $ln }}" @selected($filters['line'] === $ln)>Line {{ $ln }}</option>
                    @endforeach
                </select>
            </div>
            <div class="sm:col-span-2">
                <label class="block font-semibold text-slate-600 mb-1">Status SLA</label>
                <select name="sla_status" class="w-full px-3 py-2 border border-[#d1d3e2] rounded-md">
                    <option value="ALL" @selected($filters['sla_status'] === 'ALL')>Semua Status</option>
                    <option value="OVERDUE" @selected($filters['sla_status'] === 'OVERDUE')>Terlambat / Overdue</option>
                    <option value="DUE_TODAY" @selected($filters['sla_status'] === 'DUE_TODAY')>Jatuh Tempo Hari Ini</option>
                    <option value="IN_RESCHEDULE" @selected($filters['sla_status'] === 'IN_RESCHEDULE')>Dalam Reschedule</option>
                    <option value="ON_TRACK" @selected($filters['sla_status'] === 'ON_TRACK')>On-Track</option>
                    <option value="COMPLETED" @selected($filters['sla_status'] === 'COMPLETED')>Finish / Selesai</option>
                </select>
            </div>
            <div class="sm:col-span-2">
                <label class="block font-semibold text-slate-600 mb-1">Cari SPK</label>
                <input type="text" name="q" value="{{ $filters['q'] }}" placeholder="No SPK / uraian..." class="w-full px-3 py-2 border border-[#d1d3e2] rounded-md">
            </div>
            <div class="sm:col-span-2 flex gap-1.5">
                <button type="submit" class="flex-1 px-3 py-2 btn-epindo-green rounded-md font-bold">Tampilkan</button>
                <a href="{{ route('dashboard.sla-table') }}" class="px-3 py-2 bg-slate-100 hover:bg-slate-200 text-slate-600 rounded-md font-semibold">Reset</a>
            </div>
        </form>
    </div>

    {{-- SLA Monitoring Table --}}
    <div class="epindo-card overflow-hidden">
        <div class="epindo-card-header flex flex-wrap items-center justify-between gap-2">
            <h2 class="text-sm font-bold text-[#4e73df]">Daftar SPK &amp; Status Keterlambatan SLA</h2>
            <span class="text-xs font-mono text-slate-500">{{ $rows->count() }} SPK Ditampilkan</span>
        </div>
        <div class="overflow-x-auto">
            <table class="w-full text-left border-collapse text-xs">
                <thead>
                    <tr class="bg-[#f8f9fc] text-slate-600 border-b border-[#e3e6f0] font-bold text-[11px]">
                        <th class="py-3 px-3.5 border-r border-[#e3e6f0]">No. SPP</th>
                        <th class="py-3 px-3 border-r border-[#e3e6f0]">Line</th>
                        <th class="py-3 px-3 border-r border-[#e3e6f0] min-w-[200px]">Uraian Pekerjaan</th>
                        <th class="py-3 px-3 border-r border-[#e3e6f0]">Tgl Request</th>
                        <th class="py-3 px-3 border-r border-[#e3e6f0]">Kesanggupan Awal</th>
                        <th class="py-3 px-3 border-r border-[#e3e6f0]">Target Aktif</th>
                        <th class="py-3 px-3 border-r border-[#e3e6f0]">Status SLA</th>
                        <th class="py-3 px-3 border-r border-[#e3e6f0] w-28">Progress</th>
                        <th class="py-3 px-3 border-r border-[#e3e6f0]">Reschedule</th>
                        <th class="py-3 px-3.5 text-right">Aksi Cepat</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-[#e3e6f0]">
                    @forelse($rows as $item)
                        @php
                            $order = $item['order'];
                            $sla = $item['sla'];
                            $pct = $order->progress_percent;
                            $pendingRs = $order->pendingReschedule();
                        @endphp
                        <tr class="{{ $sla['code'] === 'OVERDUE' ? 'bg-rose-50/40' : 'bg-white' }} hover:bg-[#f8f9fc]">
                            <td class="py-3 px-3.5 font-mono font-bold text-[#4e73df] border-r border-[#e3e6f0]">{{ $order->nomor }}</td>
                            <td class="py-3 px-3 border-r border-[#e3e6f0]"><span class="px-2 py-0.5 bg-[#4e73df] text-white rounded font-bold text-[10px]">{{ $order->dari_line }}</span></td>
                            <td class="py-3 px-3 font-medium text-slate-700 border-r border-[#e3e6f0]">{{ $order->jobs->pluck('jenis_pekerjaan')->implode('; ') }}</td>
                            <td class="py-3 px-3 font-mono text-slate-600 border-r border-[#e3e6f0]">{{ $order->tanggal_request->format('d-m-Y') }}</td>
                            <td class="py-3 px-3 font-mono text-slate-600 border-r border-[#e3e6f0]">{{ $order->initial_commitment_date->format('d-m-Y') }}</td>
                            <td class="py-3 px-3 font-mono font-bold text-slate-800 border-r border-[#e3e6f0]">{{ $sla['target_date']->format('d-m-Y') }}</td>
                            <td class="py-3 px-3 border-r border-[#e3e6f0]"><span class="px-2 py-0.5 rounded border text-[10px] font-bold {{ $sla['badge_class'] }}">{{ $sla['label'] }}</span></td>
                            <td class="py-3 px-3 border-r border-[#e3e6f0]">
                                <div class="flex items-center gap-1.5">
                                    <div class="flex-1 bg-slate-200 h-2 rounded-full overflow-hidden"><div class="bg-[#4e73df] h-full" style="width: {{ $pct }}%"></div></div>
                                    <span class="font-mono font-bold text-[10px]">{{ $pct }}%</span>
                                </div>
                            </td>
                            <td class="py-3 px-3 border-r border-[#e3e6f0]">
                                @if($pendingRs)
                                    <span class="px-2 py-0.5 bg-purple-100 text-purple-800 border border-purple-300 rounded text-[10px] font-bold">Pending → {{ $pendingRs->new_date->format('d-m-Y') }}</span>
                                @elseif($sla['approved_count'] > 0)
                                    <span class="px-2 py-0.5 bg-emerald-50 text-emerald-700 border border-emerald-200 rounded text-[10px] font-bold">Approved ({{ $sla['approved_count'] }}x)</span>
                                @else
                                    <span class="text-slate-400 text-[11px]">-</span>
                                @endif
                            </td>
                            <td class="py-3 px-3.5 text-right">
                                <a href="{{ route('surat-perintaan-perbaikan.edit', $order) }}" class="px-2.5 py-1 bg-slate-100 hover:bg-[#4e73df] hover:text-white rounded text-[11px] font-bold">Detail</a>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="10" class="py-8 text-center text-slate-400">Tidak ada data SPK pada filter ini.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</section>
@endsection
