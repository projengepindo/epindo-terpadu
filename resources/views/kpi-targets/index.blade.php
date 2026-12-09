@extends('layouts.erp')

@section('title', "Target KPI Tahunan {$selectedYear} — EPINDO")

@section('content')
<section class="space-y-4">
    {{-- Header & Filter --}}
    <div class="epindo-card p-4">
        <div class="flex flex-col lg:flex-row lg:items-center lg:justify-between gap-3">
            <div>
                <h2 class="text-lg sm:text-xl font-extrabold text-[#4e73df] flex items-center gap-2">
                    <i data-lucide="table-2" class="w-5 h-5 text-[#1cc88a]"></i>
                    Input Target KPI Tahunan ({{ $selectedYear }})
                </h2>
                <p class="text-[11px] text-slate-500 mt-0.5">
                    Diisi sebelum awal tahun berjalan untuk 12 bulan sekaligus. Mendukung navigasi panah/Enter dan <b>Paste langsung dari Excel</b>.
                </p>
            </div>

            <form method="GET" action="{{ route('kpi-target.index') }}" id="kpi-filter-form" class="flex flex-wrap items-center gap-2">
                <select name="year" onchange="this.form.submit()" class="px-2.5 py-1.5 bg-white border border-[#d1d3e2] rounded-md text-xs font-bold text-slate-700">
                    @for($y = 2025; $y <= 2030; $y++)
                        <option value="{{ $y }}" @selected($selectedYear === $y)>Tahun {{ $y }}</option>
                    @endfor
                </select>

                <select name="division_id" id="filter-division" class="px-2.5 py-1.5 bg-white border border-[#d1d3e2] rounded-md text-xs font-semibold text-slate-700">
                    <option value="">Semua Divisi</option>
                    @foreach($divisions as $div)
                        <option value="{{ $div->id }}" @selected($selectedDivisionId === $div->id)>{{ $div->name }}</option>
                    @endforeach
                </select>

                <select name="unit_key" id="filter-department" class="px-2.5 py-1.5 bg-white border border-[#d1d3e2] rounded-md text-xs font-semibold text-slate-700">
                    <option value="">Semua Departemen / Line (dalam Divisi)</option>
                    @foreach($departments as $dept)
                        @if($dept->code === 'PRD')
                            @foreach($productionLines as $pl)
                                @php $uKey = "line:{$dept->id}:{$pl->id}"; @endphp
                                <option value="{{ $uKey }}" data-division="{{ $dept->division_id }}" @selected($selectedUnitKey === $uKey)>
                                    {{ $pl->name }}
                                </option>
                            @endforeach
                        @else
                            @php $uKey = "dept:{$dept->id}"; @endphp
                            <option value="{{ $uKey }}" data-division="{{ $dept->division_id }}" @selected($selectedUnitKey === $uKey)>
                                {{ $dept->code }} — {{ $dept->name }}
                            </option>
                        @endif
                    @endforeach
                </select>

                <a href="{{ route('kpi-target.print-opac', ['year' => $selectedYear, 'division_id' => $selectedDivisionId, 'department_id' => $selectedDepartmentId, 'production_line_id' => $selectedLineId]) }}"
                   target="_blank"
                   class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-md bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-bold shadow-xs transition">
                    <i data-lucide="printer" class="w-3.5 h-3.5"></i>
                    Print OPAC
                </a>
            </form>
        </div>

        @if(session('success'))
            <div class="mt-3 px-3 py-2 rounded-lg bg-emerald-50 border border-emerald-200 text-xs font-semibold text-emerald-800">
                {{ session('success') }}
            </div>
        @endif
        @if($errors->any())
            <div class="mt-3 px-3 py-2 rounded-lg bg-rose-50 border border-rose-200 text-xs text-rose-800">
                {{ $errors->first() }}
            </div>
        @endif
    </div>

    {{-- Excel-style 12-Month Target Grid --}}
    <form method="POST" action="{{ route('kpi-target.store') }}" id="kpi-target-form" class="epindo-card overflow-hidden">
        @csrf
        <input type="hidden" name="year" value="{{ $selectedYear }}">
        <input type="hidden" name="division_id" value="{{ $selectedDivisionId }}">
        <input type="hidden" name="department_id" value="{{ $selectedDepartmentId }}">
        <input type="hidden" name="production_line_id" value="{{ $selectedLineId }}">

        <div class="px-4 py-2.5 bg-[#f8f9fc] border-b border-[#e3e6f0] flex flex-wrap items-center justify-between gap-2">
            <div class="text-[11px] text-slate-600">
                Menampilkan <b>{{ $rows->count() }}</b> item KPI ·
                <span class="text-slate-400">Tip: Klik sel bulan lalu tekan <kbd class="px-1 py-0.5 bg-white border rounded text-[10px]">Ctrl+V</kbd> dari Excel untuk menempel angka 12 bulan sekaligus.</span>
            </div>
            @if($canEdit)
                <button type="submit" class="inline-flex items-center gap-1.5 px-4 py-1.5 rounded-md bg-[#4e73df] hover:bg-[#3658c7] text-white text-xs font-bold shadow-xs transition">
                    <i data-lucide="save" class="w-3.5 h-3.5"></i>
                    Simpan Target {{ $selectedYear }}
                </button>
            @endif
        </div>

        <div class="overflow-x-auto">
            <table class="w-full border-collapse text-[11px]" id="kpi-excel-grid">
                <thead>
                    <tr class="bg-[#eef2f9] text-slate-700 font-bold border-b border-[#d1d3e2]">
                        <th class="py-2 px-2 border-r border-[#d1d3e2] text-center w-8 sticky left-0 bg-[#eef2f9] z-20">No</th>
                        <th class="py-2 px-2 border-r border-[#d1d3e2] text-left w-20 sticky left-8 bg-[#eef2f9] z-20">Kode</th>
                        <th class="py-2 px-2 border-r border-[#d1d3e2] text-left min-w-[210px]">Item KPI</th>
                        <th class="py-2 px-2 border-r border-[#d1d3e2] text-left min-w-[140px]">Satuan</th>
                        <th class="py-2 px-1.5 border-r border-[#d1d3e2] text-center w-16" title="Samakan nilai bulan Jan ke seluruh 12 bulan">Isi 12 Bln</th>
                        @foreach($months as $mNum => $mLabel)
                            <th class="py-2 px-1 border-r border-[#d1d3e2] text-center min-w-[74px]">
                                <div>{{ $mNum }}</div>
                                <div class="text-[9.5px] font-normal text-slate-500">{{ $mLabel }}</div>
                            </th>
                        @endforeach
                        <th class="py-2 px-2 text-right min-w-[76px] bg-amber-50">Rata²</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($rows as $idx => $row)
                        @php $k = $row['kpi']; @endphp
                        <tr class="border-b border-[#e3e6f0] hover:bg-blue-50/30 kpi-grid-row" data-row="{{ $idx }}">
                            <td class="py-1 px-2 border-r border-[#e3e6f0] text-center text-slate-500 sticky left-0 bg-white z-10">{{ $idx + 1 }}</td>
                            <td class="py-1 px-2 border-r border-[#e3e6f0] font-mono font-bold text-[#4e73df] sticky left-8 bg-white z-10">{{ $k->code }}</td>
                            <td class="py-1 px-2 border-r border-[#e3e6f0]">
                                <div class="font-semibold text-slate-800 leading-tight">{{ $k->name }}</div>
                                <div class="text-[9.5px] text-slate-400">
                                    {{ $k->department?->code }} · Polaritas: <b>{{ strtoupper($k->polarity->value ?? 'MAX') }}</b> · Bobot {{ number_format((float) $k->weight, 0) }}%
                                </div>
                            </td>
                            <td class="py-1 px-1.5 border-r border-[#e3e6f0]">
                                <select name="units[{{ $k->id }}]"
                                        class="kpi-unit-select w-full px-1.5 py-1 border border-[#d1d3e2] rounded bg-white text-[11px] font-semibold text-slate-700"
                                        @disabled(! $canEdit)>
                                    @foreach($unitOptions as $u)
                                        <option value="{{ $u }}" @selected($k->unit === $u)>{{ $u }}</option>
                                    @endforeach
                                    <option value="__custom__">+ Tambah satuan baru...</option>
                                </select>
                                <input type="text"
                                       name="custom_units[{{ $k->id }}]"
                                       placeholder="Nama satuan baru"
                                       class="kpi-custom-unit hidden mt-1 w-full px-1.5 py-0.5 border border-amber-400 rounded bg-amber-50 text-[11px]">
                            </td>
                            <td class="py-1 px-1 border-r border-[#e3e6f0] text-center">
                                @if($canEdit)
                                    <button type="button"
                                            class="kpi-fill-row px-1.5 py-0.5 rounded bg-slate-100 hover:bg-blue-100 text-[#4e73df] border border-slate-200 text-[10px] font-bold"
                                            title="Salin angka bulan Januari ke semua bulan (Feb–Des)">
                                        Samakan →
                                    </button>
                                @endif
                            </td>
                            @foreach($months as $mNum => $mLabel)
                                @php $val = $row['monthly'][$mNum]; @endphp
                                <td class="p-0 border-r border-[#e3e6f0]">
                                    <input type="number"
                                           step="any"
                                           name="targets[{{ $k->id }}][{{ $mNum }}]"
                                           value="{{ $val !== null ? rtrim(rtrim(number_format($val, 4, '.', ''), '0'), '.') : '' }}"
                                           data-r="{{ $idx }}"
                                           data-c="{{ $mNum }}"
                                           @readonly(! $canEdit)
                                           class="kpi-cell w-full h-8 px-1.5 text-right font-mono text-[11px] bg-transparent focus:bg-blue-50 focus:outline-2 focus:outline-[#4e73df] border-0">
                                </td>
                            @endforeach
                            <td class="py-1 px-2 text-right font-mono font-bold text-slate-700 bg-amber-50/50 kpi-row-avg">—</td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="18" class="py-8 text-center text-slate-400">
                                Tidak ada item KPI aktif untuk filter divisi/departemen ini.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if($canEdit && $rows->isNotEmpty())
            <div class="px-4 py-3 bg-[#f8f9fc] border-t border-[#e3e6f0] flex justify-end">
                <button type="submit" class="inline-flex items-center gap-1.5 px-5 py-2 rounded-md bg-[#4e73df] hover:bg-[#3658c7] text-white text-xs font-bold shadow-xs transition">
                    <i data-lucide="save" class="w-4 h-4"></i>
                    Simpan Semua Target {{ $selectedYear }}
                </button>
            </div>
        @endif
    </form>

    @include('partials.digital-signature-panel', [
        'docType' => 'kpi_target',
        'docId' => $selectedYear.':'.($selectedUnitKey ?: ('div:'.($selectedDivisionId ?: 'all'))),
        'docLabel' => "Target KPI {$selectedYear}",
    ])
</section>

<script>
(function () {
    const divSel = document.getElementById('filter-division');
    const deptSel = document.getElementById('filter-department');
    const filterForm = document.getElementById('kpi-filter-form');

    // Filter opsi departemen saat divisi berubah
    function syncDeptOptions() {
        const divId = divSel?.value || '';
        Array.from(deptSel?.options || []).forEach(opt => {
            if (!opt.value) return;
            opt.hidden = divId !== '' && opt.dataset.division !== divId;
        });
    }
    syncDeptOptions();

    divSel?.addEventListener('change', () => {
        if (deptSel) deptSel.value = '';
        filterForm?.submit();
    });
    deptSel?.addEventListener('change', () => filterForm?.submit());

    // Toggle input satuan baru
    document.querySelectorAll('.kpi-unit-select').forEach(sel => {
        sel.addEventListener('change', () => {
            const custom = sel.parentElement.querySelector('.kpi-custom-unit');
            if (!custom) return;
            const isCustom = sel.value === '__custom__';
            custom.classList.toggle('hidden', !isCustom);
            if (isCustom) custom.focus();
        });
    });

    // Hitung rata-rata baris
    function updateRowAvg(row) {
        const cells = Array.from(row.querySelectorAll('.kpi-cell'));
        const nums = cells.map(c => parseFloat(c.value)).filter(n => !Number.isNaN(n));
        const avgEl = row.querySelector('.kpi-row-avg');
        if (!avgEl) return;
        if (!nums.length) { avgEl.textContent = '—'; return; }
        const avg = nums.reduce((a, b) => a + b, 0) / nums.length;
        avgEl.textContent = new Intl.NumberFormat('id-ID', { maximumFractionDigits: 2 }).format(avg);
    }

    document.querySelectorAll('.kpi-grid-row').forEach(row => {
        updateRowAvg(row);
        row.querySelectorAll('.kpi-cell').forEach(c => c.addEventListener('input', () => updateRowAvg(row)));

        // Tombol "Samakan ->" menyalin nilai Jan (atau sel pertama yg terisi) ke 12 bulan
        row.querySelector('.kpi-fill-row')?.addEventListener('click', () => {
            const cells = Array.from(row.querySelectorAll('.kpi-cell'));
            const first = cells.find(c => c.value.trim() !== '');
            if (!first) return;
            cells.forEach(c => { c.value = first.value; });
            updateRowAvg(row);
        });
    });

    // Navigasi ala Excel (Panah + Enter) & Paste langsung dari Excel (tab/newline)
    const grid = document.getElementById('kpi-excel-grid');
    grid?.addEventListener('keydown', (e) => {
        const cell = e.target.closest('.kpi-cell');
        if (!cell) return;
        let r = parseInt(cell.dataset.r, 10);
        let c = parseInt(cell.dataset.c, 10);
        if (e.key === 'ArrowRight') c++;
        else if (e.key === 'ArrowLeft') c--;
        else if (e.key === 'ArrowDown' || e.key === 'Enter') { e.preventDefault(); r++; }
        else if (e.key === 'ArrowUp') { e.preventDefault(); r--; }
        else return;
        const next = grid.querySelector(`.kpi-cell[data-r="${r}"][data-c="${c}"]`);
        if (next) { next.focus(); next.select(); }
    });

    grid?.addEventListener('paste', (e) => {
        const start = e.target.closest('.kpi-cell');
        if (!start) return;
        const text = (e.clipboardData || window.clipboardData)?.getData('text') || '';
        if (!text.includes('\t') && !text.includes('\n')) return;
        e.preventDefault();

        const r0 = parseInt(start.dataset.r, 10);
        const c0 = parseInt(start.dataset.c, 10);
        const lines = text.replace(/\r/g, '').trimEnd().split('\n');
        lines.forEach((line, dr) => {
            line.split('\t').forEach((rawVal, dc) => {
                const target = grid.querySelector(`.kpi-cell[data-r="${r0 + dr}"][data-c="${c0 + dc}"]`);
                if (target) {
                    const num = rawVal.replace(/\s+/g, '').replace(',', '.');
                    if (num !== '' && !Number.isNaN(Number(num))) target.value = num;
                }
            });
            const row = grid.querySelector(`.kpi-grid-row[data-row="${r0 + dr}"]`);
            if (row) updateRowAvg(row);
        });
    });
})();
</script>
@endsection
