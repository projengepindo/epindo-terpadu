@extends('layouts.erp')

@section('title', 'Detail Semua Item Loading '.$shift->leader_name.' — '.$profile['display'])

@section('content')
@php
    $slug = $profile['slug'];
@endphp

<div class="space-y-4">
    {{-- Top Header matching Screenshot 4 --}}
    <div class="bg-white rounded-xl border border-[#e3e6f0] shadow-2xs px-4 py-3 flex flex-wrap items-center justify-between gap-2">
        <div class="flex items-center gap-2">
            <a href="{{ route('loading.shift.show', ['line' => $slug, 'shift' => $shift->id]) }}"
                class="p-1.5 rounded-lg bg-[#f8f9fc] hover:bg-blue-50 text-[#4e73df] border border-[#d1d3e2] transition" title="Kembali ke Ringkasan Shift">
                <i data-lucide="arrow-left" class="w-4 h-4"></i>
            </a>
            <h1 class="text-sm sm:text-base font-extrabold text-slate-800">
                Data Loading shift "{{ $shift->leader_name }}" tanggal {{ $shift->shift_date->format('d-m-Y') }}
                @if($warnaFilter)
                    <span class="ml-1.5 px-2 py-0.5 rounded bg-blue-50 text-[#4e73df] border border-blue-200 text-xs font-bold">Warna: {{ $warnaFilter }}</span>
                @endif
            </h1>
        </div>

        <button type="button" onclick="document.getElementById('add-loading-item-modal')?.classList.remove('hidden')"
            class="px-3 py-1.5 btn-epindo-green rounded-lg text-xs font-extrabold flex items-center gap-1.5">
            <i data-lucide="plus" class="w-3.5 h-3.5"></i> Tambah Item Loading
        </button>
    </div>

    <div class="flex flex-col sm:flex-row gap-4 items-start">
        @include('lines._sidebar', [
            'profile' => $profile,
            'modules' => $modules,
            'activeMenuKey' => 'loading-all-items',
            'month' => $shift->shift_date->month,
            'year' => $shift->shift_date->year,
        ])

        <div class="flex-1 min-w-0 w-full space-y-4">
            {{-- 4 Tabs (Exact Match: All Loading, Planning vs Loading, Loading Tidak Diplanning, Catatan Planning) --}}
            <div class="flex flex-wrap items-center gap-2">
                <a href="{{ route('loading.shift.items', ['line' => $slug, 'shift_id' => $shift->id, 'tab' => 'all']) }}"
                    class="px-4 py-1.5 rounded-full text-xs font-extrabold border transition {{ $tab === 'all' ? 'bg-[#1d4ed8] text-white border-[#1d4ed8]' : 'bg-white text-slate-600 border-[#d1d3e2] hover:border-[#4e73df]' }}">
                    All Loading ({{ $allItemsCount }})
                </a>
                <a href="{{ route('loading.shift.items', ['line' => $slug, 'shift_id' => $shift->id, 'tab' => 'planned']) }}"
                    class="px-4 py-1.5 rounded-full text-xs font-extrabold border transition {{ $tab === 'planned' ? 'bg-[#1cc88a] text-white border-[#1cc88a]' : 'bg-white text-slate-600 border-[#d1d3e2] hover:border-[#1cc88a]' }}">
                    Planning vs Loading ({{ $plannedCount }})
                </a>
                <a href="{{ route('loading.shift.items', ['line' => $slug, 'shift_id' => $shift->id, 'tab' => 'unplanned']) }}"
                    class="px-4 py-1.5 rounded-full text-xs font-extrabold border transition {{ $tab === 'unplanned' ? 'bg-[#e74a3b] text-white border-[#e74a3b]' : 'bg-white text-slate-600 border-[#d1d3e2] hover:border-[#e74a3b]' }}">
                    Loading Tidak Diplanning ({{ $unplannedCount }})
                </a>
                <a href="{{ route('loading.shift.items', ['line' => $slug, 'shift_id' => $shift->id, 'tab' => 'notes']) }}"
                    class="px-4 py-1.5 rounded-full text-xs font-extrabold border transition {{ $tab === 'notes' ? 'bg-[#4e73df] text-white border-[#4e73df]' : 'bg-white text-slate-600 border-[#d1d3e2] hover:border-[#4e73df]' }}">
                    Catatan Planning
                </a>
            </div>

            @if($tab === 'notes')
                <div class="bg-white rounded-xl border border-[#e3e6f0] shadow-2xs p-5 space-y-3">
                    <h2 class="text-sm font-extrabold text-[#4e73df]">Catatan Planning — Shift {{ $shift->shift_code }} ({{ $shift->leader_name }})</h2>
                    <form method="POST" action="{{ route('loading.shift.notes', ['line' => $slug, 'shift' => $shift->id]) }}" class="space-y-3">
                        @csrf
                        <input type="hidden" name="catatan_loading" value="{{ $shift->catatan_loading }}">
                        <input type="hidden" name="catatan_inspeksi" value="{{ $shift->catatan_inspeksi }}">
                        <textarea name="catatan_planning" rows="4" placeholder="Tulis catatan penyesuaian planning CSO vs realisasi loading..." class="w-full px-3 py-2 border border-[#d1d3e2] rounded-lg text-xs text-slate-700">{{ $shift->catatan_planning }}</textarea>
                        <button type="submit" class="px-4 py-2 btn-epindo-green rounded-lg text-xs font-extrabold">Simpan Catatan Planning</button>
                    </form>
                </div>
            @else
                <div class="bg-white rounded-xl border border-[#e3e6f0] shadow-2xs p-4 space-y-3">
                    {{-- Export Buttons (Copy, CSV, Excel, PDF) + Live Search --}}
                    <div class="flex flex-wrap items-center justify-between gap-3">
                        <div class="inline-flex rounded-md border border-[#d1d3e2] overflow-hidden text-xs font-bold">
                            <button type="button" onclick="copyLoadingTable()" class="px-3 py-1.5 bg-[#f8f9fc] hover:bg-slate-100 text-slate-700 border-r border-[#d1d3e2]">Copy</button>
                            <a href="{{ route('loading.shift.export', ['line' => $slug, 'shift_id' => $shift->id]) }}" class="px-3 py-1.5 bg-[#f8f9fc] hover:bg-slate-100 text-slate-700 border-r border-[#d1d3e2]">CSV</a>
                            <a href="{{ route('loading.shift.export', ['line' => $slug, 'shift_id' => $shift->id]) }}" class="px-3 py-1.5 bg-[#f8f9fc] hover:bg-slate-100 text-slate-700 border-r border-[#d1d3e2]">Excel</a>
                            <button type="button" onclick="window.print()" class="px-3 py-1.5 bg-[#f8f9fc] hover:bg-slate-100 text-slate-700">PDF</button>
                        </div>

                        <div class="flex items-center gap-2 text-xs">
                            <label class="font-semibold text-slate-600">Search:</label>
                            <input type="text" id="all-item-search" placeholder="Cari part / cus / lot..." class="px-3 py-1.5 border border-[#d1d3e2] rounded-md text-xs focus:outline-none focus:border-[#4e73df]">
                        </div>
                    </div>

                    {{-- 12-Column Table with Per-Column Dropdown Filters (Exact Match to ERP Existing) --}}
                    <div class="overflow-x-auto">
                        <table class="w-full text-left border-collapse text-[11px] border border-[#e3e6f0]" id="all-loading-items-table">
                            <thead>
                                <tr class="bg-[#f8f9fc] text-slate-600 font-bold border-b border-[#e3e6f0]">
                                    <th class="py-1.5 px-1.5 border-r border-[#e3e6f0]">
                                        <div>ID Hanger</div>
                                        <select data-col-filter="hanger" class="col-filter mt-1 w-full px-1 py-0.5 border border-[#d1d3e2] rounded bg-white text-[10px]">
                                            <option value="">All</option>
                                            @foreach($distinctHangers as $dh)<option value="{{ $dh }}">{{ $dh }}</option>@endforeach
                                        </select>
                                    </th>
                                    <th class="py-1.5 px-1.5 border-r border-[#e3e6f0]">
                                        <div>Cus Code</div>
                                        <select data-col-filter="cus" class="col-filter mt-1 w-full px-1 py-0.5 border border-[#d1d3e2] rounded bg-white text-[10px]">
                                            <option value="">All</option>
                                            @foreach($distinctCus as $dc)<option value="{{ $dc }}">{{ $dc }}</option>@endforeach
                                        </select>
                                    </th>
                                    <th class="py-1.5 px-1.5 border-r border-[#e3e6f0] min-w-[160px]">
                                        <div>Nama Part</div>
                                        <select data-col-filter="part" class="col-filter mt-1 w-full px-1 py-0.5 border border-[#d1d3e2] rounded bg-white text-[10px]">
                                            <option value="">All</option>
                                            @foreach($distinctParts as $dp)<option value="{{ $dp }}">{{ \Illuminate\Support\Str::limit($dp, 32) }}</option>@endforeach
                                        </select>
                                    </th>
                                    <th class="py-1.5 px-1.5 border-r border-[#e3e6f0]">
                                        <div>Warna</div>
                                        <select data-col-filter="warna" class="col-filter mt-1 w-full px-1 py-0.5 border border-[#d1d3e2] rounded bg-white text-[10px]">
                                            <option value="">All</option>
                                            @foreach($distinctColors as $dcl)<option value="{{ $dcl }}">{{ $dcl }}</option>@endforeach
                                        </select>
                                    </th>
                                    <th class="py-1.5 px-1.5 border-r border-[#e3e6f0]">
                                        <div>Mikron</div>
                                        <select data-col-filter="mikron" class="col-filter mt-1 w-full px-1 py-0.5 border border-[#d1d3e2] rounded bg-white text-[10px]">
                                            <option value="">All</option>
                                            @foreach($distinctMikron as $dm)<option value="{{ $dm }}">{{ rtrim(rtrim(number_format((float) $dm, 2, '.', ''), '0'), '.') ?: '0' }}</option>@endforeach
                                        </select>
                                    </th>
                                    <th class="py-1.5 px-1.5 border-r border-[#e3e6f0]">Tipe Jig</th>
                                    <th class="py-1.5 px-1.5 border-r border-[#e3e6f0]">ID Tipe Jig</th>
                                    <th class="py-1.5 px-1.5 border-r border-[#e3e6f0]">No LOT</th>
                                    <th class="py-1.5 px-1.5 border-r border-[#e3e6f0]">
                                        <div>Waktu Input Loading</div>
                                        <select data-col-filter="waktu" class="col-filter mt-1 w-full px-1 py-0.5 border border-[#d1d3e2] rounded bg-white text-[10px]">
                                            <option value="">All</option>
                                            @foreach(($distinctTimes ?? []) as $dt)<option value="{{ $dt }}">{{ $dt }}</option>@endforeach
                                        </select>
                                    </th>
                                    <th class="py-1.5 px-1.5 border-r border-[#e3e6f0] text-right">Qty (pcs)</th>
                                    <th class="py-1.5 px-1.5 border-r border-[#e3e6f0] text-right">Luas (dm)</th>
                                    <th class="py-1.5 px-1.5">Subcon</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-[#e3e6f0] text-slate-700">
                                @forelse($items as $it)
                                    <tr class="hover:bg-[#f8f9fc] item-row"
                                        data-hanger="{{ $it->id_hanger }}"
                                        data-cus="{{ $it->cus_code }}"
                                        data-part="{{ $it->nama_part }}"
                                        data-warna="{{ $it->warna }}"
                                        data-mikron="{{ $it->mikron }}"
                                        data-waktu="{{ $it->waktu_input_loading }}"
                                        data-search="{{ strtolower($it->cus_code.' '.$it->nama_part.' '.$it->warna.' '.$it->no_lot.' '.$it->tipe_jig.' '.$it->waktu_input_loading) }}">
                                        <td class="py-1.5 px-1.5 border-r border-[#e3e6f0] font-mono font-bold text-center">{{ $it->id_hanger }}</td>
                                        <td class="py-1.5 px-1.5 border-r border-[#e3e6f0] font-bold text-[#4e73df]">{{ $it->cus_code }}</td>
                                        <td class="py-1.5 px-1.5 border-r border-[#e3e6f0] font-semibold text-slate-800">
                                            {{ $it->nama_part }}
                                            @if(! $it->is_planned)
                                                <span class="ml-1 px-1.5 py-0.5 rounded bg-rose-50 text-rose-700 border border-rose-200 text-[9px] font-bold">Unplanned</span>
                                            @endif
                                        </td>
                                        <td class="py-1.5 px-1.5 border-r border-[#e3e6f0]">{{ $it->warna }}</td>
                                        <td class="py-1.5 px-1.5 border-r border-[#e3e6f0] font-mono text-center">{{ rtrim(rtrim(number_format((float) $it->mikron, 2, '.', ''), '0'), '.') ?: '0' }}</td>
                                        <td class="py-1.5 px-1.5 border-r border-[#e3e6f0] font-mono">{{ $it->tipe_jig ?: '-' }}</td>
                                        <td class="py-1.5 px-1.5 border-r border-[#e3e6f0] font-mono">{{ $it->id_tipe_jig ?: '-' }}</td>
                                        <td class="py-1.5 px-1.5 border-r border-[#e3e6f0] font-mono text-[10px]">{{ $it->no_lot ?: '-' }}</td>
                                        <td class="py-1.5 px-1.5 border-r border-[#e3e6f0] font-mono">{{ $it->waktu_input_loading }}</td>
                                        <td class="py-1.5 px-1.5 border-r border-[#e3e6f0] font-mono text-right font-bold">{{ number_format($it->qty_pcs, 0, ',', '.') }}</td>
                                        <td class="py-1.5 px-1.5 border-r border-[#e3e6f0] font-mono text-right font-bold text-[#4e73df]">{{ rtrim(rtrim(number_format((float) $it->luas_dm, 2, '.', ''), '0'), '.') ?: '0' }}</td>
                                        <td class="py-1.5 px-1.5">{{ $it->subcon ?: '-' }}</td>
                                    </tr>
                                @empty
                                    <tr><td colspan="12" class="py-6 text-center text-slate-400">Tidak ada item loading untuk filter ini.</td></tr>
                                @endforelse
                            </tbody>
                            <tfoot>
                                <tr class="bg-[#f8f9fc] font-extrabold text-slate-900 border-t-2 border-[#d1d3e2]">
                                    <td colspan="9" class="py-2 px-2 border-r border-[#e3e6f0] text-right">Total ({{ $items->count() }} item)</td>
                                    <td class="py-2 px-2 border-r border-[#e3e6f0] font-mono text-right">{{ number_format((float) $items->sum('qty_pcs'), 0, ',', '.') }}</td>
                                    <td class="py-2 px-2 border-r border-[#e3e6f0] font-mono text-right text-[#4e73df]">{{ number_format((float) $items->sum('luas_dm'), 2, ',', '.') }}</td>
                                    <td class="py-2 px-2"></td>
                                </tr>
                            </tfoot>
                        </table>
                    </div>
                </div>
            @endif
        </div>
    </div>
</div>

{{-- Modal Tambah Item Loading --}}
<div id="add-loading-item-modal" class="hidden fixed inset-0 z-50 bg-slate-900/50 flex items-center justify-center p-4 no-print">
    <div class="bg-white rounded-xl shadow-2xl border border-[#e3e6f0] w-full max-w-xl overflow-hidden">
        <div class="px-5 py-3.5 bg-[#4e73df] text-white flex items-center justify-between">
            <h3 class="text-sm font-extrabold">Tambah Item Loading — Line {{ $profile['display'] }} ({{ $shift->shift_code }})</h3>
            <button type="button" onclick="document.getElementById('add-loading-item-modal').classList.add('hidden')" class="text-white/80 hover:text-white"><i data-lucide="x" class="w-4 h-4"></i></button>
        </div>
        <form method="POST" action="{{ route('loading.shift.items.store', ['line' => $slug, 'shift' => $shift->id]) }}" class="p-4 grid grid-cols-2 sm:grid-cols-3 gap-3 text-xs">
            @csrf
            <div><label class="block font-bold text-slate-600 mb-1">ID Hanger</label><input type="number" name="id_hanger" value="{{ ($items->max('id_hanger') ?? 0) + 1 }}" required class="w-full px-2.5 py-1.5 border border-[#d1d3e2] rounded"></div>
            <div><label class="block font-bold text-slate-600 mb-1">Cus Code</label><input type="text" name="cus_code" placeholder="CNC / YSI / IMM" required class="w-full px-2.5 py-1.5 border border-[#d1d3e2] rounded"></div>
            <div><label class="block font-bold text-slate-600 mb-1">Tipe Material</label>
                <select name="material_type" class="w-full px-2.5 py-1.5 border border-[#d1d3e2] rounded">
                    @foreach(\App\Models\LoadingShift::MATERIAL_TYPES as $mt)<option value="{{ $mt }}">{{ $mt }}</option>@endforeach
                </select>
            </div>
            <div class="col-span-2 sm:col-span-3"><label class="block font-bold text-slate-600 mb-1">Nama Part</label><input type="text" name="nama_part" placeholder="mis. HINGE SEAT B65-F4726-000" required class="w-full px-2.5 py-1.5 border border-[#d1d3e2] rounded"></div>
            <div><label class="block font-bold text-slate-600 mb-1">Warna</label><input type="text" name="warna" value="{{ $distinctColors->first() ?? 'Black' }}" required class="w-full px-2.5 py-1.5 border border-[#d1d3e2] rounded"></div>
            <div><label class="block font-bold text-slate-600 mb-1">Mikron</label><input type="number" step="0.1" name="mikron" value="8" required class="w-full px-2.5 py-1.5 border border-[#d1d3e2] rounded"></div>
            <div><label class="block font-bold text-slate-600 mb-1">Status Planning</label>
                <select name="is_planned" class="w-full px-2.5 py-1.5 border border-[#d1d3e2] rounded"><option value="1">Sesuai Planning</option><option value="0">Tidak Diplanning</option></select>
            </div>
            <div><label class="block font-bold text-slate-600 mb-1">Qty (Pcs)</label><input type="number" step="1" name="qty_pcs" value="144" required class="w-full px-2.5 py-1.5 border border-[#d1d3e2] rounded"></div>
            <div><label class="block font-bold text-slate-600 mb-1">Luas (dm)</label><input type="number" step="0.01" name="luas_dm" value="102.24" required class="w-full px-2.5 py-1.5 border border-[#d1d3e2] rounded"></div>
            <div><label class="block font-bold text-slate-600 mb-1">No LOT</label><input type="text" name="no_lot" placeholder="LOT-..." class="w-full px-2.5 py-1.5 border border-[#d1d3e2] rounded"></div>
            <div><label class="block font-bold text-slate-600 mb-1">Tipe Jig</label><input type="text" name="tipe_jig" placeholder="JG-..." class="w-full px-2.5 py-1.5 border border-[#d1d3e2] rounded"></div>
            <div><label class="block font-bold text-slate-600 mb-1">ID Tipe Jig</label><input type="text" name="id_tipe_jig" placeholder="Z6-..." class="w-full px-2.5 py-1.5 border border-[#d1d3e2] rounded"></div>
            <div><label class="block font-bold text-slate-600 mb-1">Subcon</label><input type="text" name="subcon" value="-" class="w-full px-2.5 py-1.5 border border-[#d1d3e2] rounded"></div>
            <div class="col-span-2 sm:col-span-3 flex justify-end gap-2 pt-2 border-t border-slate-100">
                <button type="button" onclick="document.getElementById('add-loading-item-modal').classList.add('hidden')" class="px-3 py-1.5 rounded border border-slate-300 text-slate-600 font-bold">Batal</button>
                <button type="submit" class="px-4 py-1.5 btn-epindo-green rounded font-extrabold">Simpan Item</button>
            </div>
        </form>
    </div>
</div>
@endsection

@push('scripts')
<script>
function copyLoadingTable() {
    const table = document.getElementById('all-loading-items-table');
    if (!table) return;
    const rows = Array.from(table.querySelectorAll('tbody tr:not(.hidden)'))
        .map(tr => Array.from(tr.querySelectorAll('td')).map(td => td.innerText.trim()).join('\t'))
        .join('\n');
    navigator.clipboard?.writeText(rows);
    alert('Data item loading berhasil disalin ke clipboard!');
}

document.addEventListener('DOMContentLoaded', () => {
    const searchInput = document.getElementById('all-item-search');
    const colSelects = document.querySelectorAll('.col-filter');

    function filterRows() {
        const q = (searchInput?.value || '').trim().toLowerCase();
        const activeCols = {};
        colSelects.forEach(sel => {
            if (sel.value !== '') activeCols[sel.dataset.colFilter] = sel.value;
        });

        document.querySelectorAll('.item-row').forEach(tr => {
            let show = !q || (tr.dataset.search || '').includes(q);
            if (show) {
                for (const [k, val] of Object.entries(activeCols)) {
                    if (String(tr.dataset[k] || '') !== String(val)) {
                        show = false;
                        break;
                    }
                }
            }
            tr.classList.toggle('hidden', !show);
        });
    }

    searchInput?.addEventListener('input', filterRows);
    colSelects.forEach(sel => sel.addEventListener('change', filterRows));
});
</script>
@endpush
