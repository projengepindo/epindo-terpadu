@extends('layouts.erp')

@section('title', 'Tabel Mentah Preventive Maintenance — EPINDO')

@section('content')
<div class="space-y-4">
    <div class="bg-white rounded-xl border border-[#e3e6f0] p-4 flex flex-wrap items-center justify-between gap-3">
        <div>
            <h1 class="text-base font-extrabold text-[#4e73df] flex items-center gap-2">
                <i data-lucide="database" class="w-4 h-4"></i>
                Tabel Mentah Database — Preventive Maintenance
            </h1>
            <p class="text-xs text-slate-500">
                Menampilkan isi mentah tabel SQLite (<span class="font-mono">database/database.sqlite</span>) tanpa pengolahan tampilan.
            </p>
        </div>
        <div class="flex flex-wrap items-center gap-2">
            @if($rows !== null)
                <a href="{{ route('preventive-maintenance.raw.export', ['table' => $activeTable, 'q' => $search]) }}"
                    class="px-3 py-1.5 btn-epindo-green rounded-lg text-xs font-extrabold flex items-center gap-1.5">
                    <i data-lucide="download" class="w-3.5 h-3.5"></i> Download CSV ({{ $activeTable }})
                </a>
            @endif
            <a href="{{ route('preventive-maintenance.index') }}"
                class="px-3 py-1.5 bg-white hover:bg-slate-50 text-slate-700 border border-[#d1d3e2] rounded-lg text-xs font-bold flex items-center gap-1.5">
                <i data-lucide="arrow-left" class="w-3.5 h-3.5"></i> Kembali ke PM
            </a>
        </div>
    </div>

    {{-- Tab Pilih Tabel --}}
    <div class="flex flex-wrap gap-2">
        @foreach($tables as $tblKey => $tblLabel)
            @php $isActive = $activeTable === $tblKey; @endphp
            <a href="{{ route('preventive-maintenance.raw', ['table' => $tblKey, 'per_page' => $perPage]) }}"
                class="px-3 py-2 rounded-lg text-xs font-bold border transition flex items-center gap-2 {{ $isActive ? 'bg-[#4e73df] text-white border-[#4e73df]' : 'bg-white text-slate-700 border-[#d1d3e2] hover:bg-slate-50' }}">
                <span>{{ $tblLabel }}</span>
                <span class="px-1.5 py-0.5 rounded font-mono text-[10px] {{ $isActive ? 'bg-white/20 text-white' : 'bg-slate-100 text-slate-600' }}">
                    {{ $counts[$tblKey] === null ? 'belum ada' : number_format($counts[$tblKey]) }}
                </span>
            </a>
        @endforeach
    </div>

    {{-- Filter Pencarian & Jumlah Baris --}}
    <form method="GET" action="{{ route('preventive-maintenance.raw') }}"
        class="bg-white rounded-xl border border-[#e3e6f0] p-3 flex flex-wrap items-center gap-2 text-xs">
        <input type="hidden" name="table" value="{{ $activeTable }}">
        <input type="text" name="q" value="{{ $search }}" placeholder="Cari di semua kolom tabel {{ $activeTable }}..."
            class="flex-1 min-w-[220px] px-3 py-1.5 border border-[#d1d3e2] rounded-lg focus:outline-none focus:border-[#4e73df]">
        <select name="per_page" onchange="this.form.submit()"
            class="px-2.5 py-1.5 border border-[#d1d3e2] rounded-lg font-semibold text-slate-700">
            @foreach([25, 50, 100, 200] as $pp)
                <option value="{{ $pp }}" @selected($perPage === $pp)>{{ $pp }} baris/halaman</option>
            @endforeach
        </select>
        <button type="submit" class="px-3.5 py-1.5 btn-epindo-blue rounded-lg font-bold">Cari</button>
        @if($search !== '')
            <a href="{{ route('preventive-maintenance.raw', ['table' => $activeTable, 'per_page' => $perPage]) }}"
                class="px-3 py-1.5 bg-white border border-[#d1d3e2] text-slate-600 hover:bg-slate-50 rounded-lg font-semibold">Reset</a>
        @endif
    </form>

    {{-- Tabel Data Mentah --}}
    <div class="bg-white rounded-xl border border-[#e3e6f0] overflow-hidden">
        @if($rows === null)
            <div class="p-6 text-center text-xs text-rose-600 font-semibold">
                Tabel <span class="font-mono">{{ $activeTable }}</span> belum tersedia di database. Jalankan <span class="font-mono">php artisan migrate</span> terlebih dahulu.
            </div>
        @else
            <div class="px-4 py-2 bg-[#f8f9fc] border-b border-[#e3e6f0] flex flex-wrap items-center justify-between gap-2 text-[11px] text-slate-600">
                <div>
                    Tabel: <span class="font-mono font-bold text-slate-800">{{ $activeTable }}</span>
                    · Menampilkan <span class="font-mono font-bold">{{ $rows->firstItem() ?? 0 }}–{{ $rows->lastItem() ?? 0 }}</span> dari <span class="font-mono font-bold">{{ number_format($rows->total()) }}</span> baris
                </div>
                <div class="font-mono text-[10px] text-slate-400">{{ count($columns) }} kolom</div>
            </div>
            <div class="overflow-x-auto max-h-[65vh]">
                <table class="w-full text-left border-collapse text-[11px] font-mono">
                    <thead class="sticky top-0 bg-[#f8f9fc] z-10 border-b border-[#e3e6f0]">
                        <tr>
                            @foreach($columns as $col)
                                <th class="py-2 px-2.5 text-slate-700 font-bold whitespace-nowrap border-r border-[#eef0f6]">{{ $col }}</th>
                            @endforeach
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-[#eef0f6]">
                        @forelse($rows as $row)
                            <tr class="hover:bg-blue-50/40 align-top">
                                @foreach($columns as $col)
                                    @php
                                        $val = $row->{$col} ?? null;
                                        $display = $val === null ? 'NULL' : (is_scalar($val) ? (string) $val : json_encode($val, JSON_UNESCAPED_UNICODE));
                                    @endphp
                                    <td class="py-1.5 px-2.5 border-r border-[#eef0f6] max-w-[320px] whitespace-pre-wrap break-words {{ $val === null ? 'text-slate-300 italic' : 'text-slate-700' }}">{{ $display }}</td>
                                @endforeach
                            </tr>
                        @empty
                            <tr>
                                <td colspan="{{ max(1, count($columns)) }}" class="py-8 text-center text-slate-400 font-sans">
                                    Tidak ada data pada tabel {{ $activeTable }}.
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            @if($rows->hasPages())
                <div class="p-3 border-t border-[#e3e6f0] bg-[#f8f9fc]">
                    {{ $rows->links() }}
                </div>
            @endif
        @endif
    </div>
</div>
@endsection
