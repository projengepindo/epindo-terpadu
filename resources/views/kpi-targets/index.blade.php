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
                @if($canEdit)
                    <a href="{{ route('kpi-target.import.template', ['year' => $selectedYear, 'division_id' => $selectedDivisionId, 'department_id' => $selectedDepartmentId, 'production_line_id' => $selectedLineId]) }}"
                       class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-md bg-white hover:bg-slate-50 text-emerald-700 border border-emerald-300 text-xs font-bold shadow-xs transition">
                        ↓ Template Excel
                    </a>
                    <button type="button" onclick="openKpiTargetImportModal()"
                            class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-md bg-indigo-600 hover:bg-indigo-700 text-white text-xs font-bold shadow-xs transition">
                        ↑ Import Excel Target
                    </button>
                @endif
            </form>
        </div>

        @if(session('success'))
            <div class="mt-3 px-3 py-2 rounded-lg bg-emerald-50 border border-emerald-200 text-xs font-semibold text-emerald-800">
                {{ session('success') }}
            </div>
        @endif
        @if(session('kpi_target_import_errors'))
            <div class="mt-3 px-3 py-2.5 rounded-lg bg-rose-50 border border-rose-200 text-xs text-rose-900">
                <div class="font-bold mb-1">Pemeriksaan format / data Excel Target KPI gagal — tidak ada data yang disimpan:</div>
                <ul class="list-disc list-inside space-y-0.5 max-h-48 overflow-y-auto">
                    @foreach(session('kpi_target_import_errors') as $err)
                        <li>{{ $err }}</li>
                    @endforeach
                </ul>
            </div>
        @elseif($errors->any())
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
                                <div class="mt-1">
                                    <button type="button"
                                            class="kpi-open-activity inline-flex items-center gap-1 px-2 py-0.5 rounded-md border border-[#4e73df]/30 bg-blue-50/70 hover:bg-[#4e73df] hover:text-white text-[#4e73df] text-[10px] font-bold transition"
                                            data-kpi-id="{{ $k->id }}"
                                            data-kpi-code="{{ $k->code }}"
                                            data-kpi-name="{{ $k->name }}"
                                            data-index-url="{{ route('kpi-target.activities.index', ['kpi' => $k->id, 'year' => $selectedYear]) }}"
                                            data-store-url="{{ route('kpi-target.activities.store', ['kpi' => $k->id]) }}">
                                        <i data-lucide="list-checks" class="w-3 h-3"></i>
                                        <span>Detail Activity</span>
                                        <span class="kpi-activity-badge inline-flex items-center justify-center min-w-[16px] h-4 px-1 rounded-full text-[9.5px] font-extrabold {{ ($row['activities_count'] ?? 0) > 0 ? 'bg-[#4e73df] text-white' : 'bg-slate-200 text-slate-600' }}"
                                              data-kpi-badge="{{ $k->id }}">{{ $row['activities_count'] ?? 0 }}</span>
                                    </button>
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

{{-- Modal Detail Activity per Item KPI --}}
<div id="kpi-activity-modal" class="fixed inset-0 z-50 hidden items-center justify-center bg-slate-900/50 p-4 backdrop-blur-[1px]">
    <div class="relative flex max-h-[92vh] w-full max-w-5xl flex-col overflow-hidden rounded-2xl bg-white shadow-2xl border border-[#e3e6f0]">
        {{-- Modal Header --}}
        <div class="flex items-center justify-between gap-3 border-b border-[#e3e6f0] bg-[#f8f9fc] px-5 py-3.5">
            <div class="min-w-0">
                <div class="flex items-center gap-2">
                    <span id="act-modal-code" class="rounded bg-[#4e73df] px-2 py-0.5 font-mono text-[11px] font-bold text-white">KPI</span>
                    <span class="rounded bg-emerald-100 px-2 py-0.5 text-[10px] font-bold text-emerald-700">Tahun {{ $selectedYear }}</span>
                </div>
                <h3 id="act-modal-title" class="mt-1 truncate text-sm sm:text-base font-extrabold text-slate-800">Detail Activity KPI</h3>
            </div>
            <button type="button" id="act-modal-close"
                    class="rounded-lg border border-slate-200 bg-white p-1.5 text-slate-500 hover:bg-slate-100 hover:text-slate-700 transition"
                    title="Tutup">
                <i data-lucide="x" class="w-4 h-4"></i>
            </button>
        </div>

        {{-- Modal Body --}}
        <div class="flex-1 overflow-y-auto p-5 space-y-5">
            <div id="act-alert" class="hidden rounded-lg px-3 py-2 text-xs font-semibold"></div>

            @if($canEdit)
                <form id="kpi-activity-form" class="rounded-xl border border-[#d1d3e2] bg-[#f8f9fc] p-4 space-y-3">
                    <input type="hidden" id="act-editing-id" value="">
                    <div class="flex items-center justify-between">
                        <h4 id="act-form-heading" class="text-xs font-extrabold uppercase tracking-wide text-[#4e73df]">
                            Tambah Detail Activity
                        </h4>
                        <button type="button" id="act-cancel-edit" class="hidden text-xs font-semibold text-slate-500 hover:text-slate-800">
                            Batal Edit
                        </button>
                    </div>

                    <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
                        <div>
                            <label class="block text-[11px] font-bold text-slate-700">Item Activity <span class="text-rose-600">*</span></label>
                            <input type="text" id="act-item" required maxlength="255"
                                   placeholder="Contoh: Review jadwal produksi mingguan"
                                   class="mt-1 w-full rounded-lg border border-[#d1d3e2] bg-white px-3 py-1.5 text-xs text-slate-800 focus:border-[#4e73df] focus:outline-none focus:ring-2 focus:ring-[#4e73df]/20">
                        </div>
                        <div>
                            <label class="block text-[11px] font-bold text-slate-700">Target Aktivitas</label>
                            <input type="text" id="act-target" maxlength="255"
                                   placeholder="Contoh: 100% jadwal tercapai setiap minggu"
                                   class="mt-1 w-full rounded-lg border border-[#d1d3e2] bg-white px-3 py-1.5 text-xs text-slate-800 focus:border-[#4e73df] focus:outline-none focus:ring-2 focus:ring-[#4e73df]/20">
                        </div>
                        <div>
                            <label class="block text-[11px] font-bold text-slate-700">PIC</label>
                            <input type="text" id="act-pic" maxlength="150"
                                   placeholder="Nama penanggung jawab"
                                   class="mt-1 w-full rounded-lg border border-[#d1d3e2] bg-white px-3 py-1.5 text-xs text-slate-800 focus:border-[#4e73df] focus:outline-none focus:ring-2 focus:ring-[#4e73df]/20">
                        </div>
                        <div>
                            <label class="block text-[11px] font-bold text-slate-700">Due Date</label>
                            <input type="date" id="act-due-date"
                                   class="mt-1 w-full rounded-lg border border-[#d1d3e2] bg-white px-3 py-1.5 text-xs text-slate-800 focus:border-[#4e73df] focus:outline-none focus:ring-2 focus:ring-[#4e73df]/20">
                        </div>
                        <div class="md:col-span-2">
                            <label class="block text-[11px] font-bold text-slate-700">Detail Activity</label>
                            <textarea id="act-detail" rows="2" maxlength="3000"
                                      placeholder="Uraian langkah kerja / detail pelaksanaan aktivitas"
                                      class="mt-1 w-full rounded-lg border border-[#d1d3e2] bg-white px-3 py-1.5 text-xs text-slate-800 focus:border-[#4e73df] focus:outline-none focus:ring-2 focus:ring-[#4e73df]/20"></textarea>
                        </div>
                        <div class="md:col-span-2">
                            <label class="block text-[11px] font-bold text-slate-700">Keterangan / Catatan</label>
                            <textarea id="act-notes" rows="2" maxlength="3000"
                                      placeholder="Tulis catatan tambahan, kendala, atau tindak lanjut"
                                      class="mt-1 w-full rounded-lg border border-[#d1d3e2] bg-white px-3 py-1.5 text-xs text-slate-800 focus:border-[#4e73df] focus:outline-none focus:ring-2 focus:ring-[#4e73df]/20"></textarea>
                        </div>
                    </div>

                    <div class="flex justify-end gap-2 pt-1">
                        <button type="submit" id="act-submit-btn"
                                class="inline-flex items-center gap-1.5 rounded-lg bg-[#4e73df] hover:bg-[#3658c7] px-4 py-1.5 text-xs font-bold text-white shadow-xs transition">
                            <i data-lucide="save" class="w-3.5 h-3.5"></i>
                            <span id="act-submit-label">Simpan Activity</span>
                        </button>
                    </div>
                </form>
            @endif

            {{-- Daftar Activity --}}
            <div>
                <div class="mb-2 flex items-center justify-between">
                    <h4 class="text-xs font-extrabold uppercase tracking-wide text-slate-700">Daftar Detail Activity</h4>
                    <span id="act-count-label" class="text-[11px] font-semibold text-slate-500">0 item</span>
                </div>
                <div class="overflow-x-auto rounded-xl border border-[#e3e6f0]">
                    <table class="w-full border-collapse text-xs">
                        <thead>
                            <tr class="bg-[#eef2f9] text-left text-[11px] font-bold text-slate-700 border-b border-[#d1d3e2]">
                                <th class="px-3 py-2 w-8 text-center">No</th>
                                <th class="px-3 py-2 min-w-[150px]">Item Activity</th>
                                <th class="px-3 py-2 min-w-[180px]">Detail Activity</th>
                                <th class="px-3 py-2 min-w-[140px]">Target Aktivitas</th>
                                <th class="px-3 py-2 min-w-[100px]">PIC</th>
                                <th class="px-3 py-2 min-w-[100px]">Due Date</th>
                                <th class="px-3 py-2 min-w-[160px]">Keterangan / Catatan</th>
                                @if($canEdit)
                                    <th class="px-3 py-2 w-24 text-center">Aksi</th>
                                @endif
                            </tr>
                        </thead>
                        <tbody id="act-table-body" class="divide-y divide-[#e3e6f0] bg-white">
                            <tr>
                                <td colspan="{{ $canEdit ? 8 : 7 }}" class="px-4 py-6 text-center text-slate-400">
                                    Memuat data...
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</div>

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

    // === MODAL DETAIL ACTIVITY PER ITEM KPI ===
    const csrfToken = @json(csrf_token());
    const selectedYear = @json($selectedYear);
    const canEditActivity = @json($canEdit);
    const updateUrlTemplate = @json(route('kpi-target.activities.update', ['activity' => '__ID__']));
    const deleteUrlTemplate = @json(route('kpi-target.activities.destroy', ['activity' => '__ID__']));

    const modal = document.getElementById('kpi-activity-modal');
    const closeBtn = document.getElementById('act-modal-close');
    const codeEl = document.getElementById('act-modal-code');
    const titleEl = document.getElementById('act-modal-title');
    const alertEl = document.getElementById('act-alert');
    const countLabel = document.getElementById('act-count-label');
    const tableBody = document.getElementById('act-table-body');

    const form = document.getElementById('kpi-activity-form');
    const formHeading = document.getElementById('act-form-heading');
    const cancelEditBtn = document.getElementById('act-cancel-edit');
    const submitLabel = document.getElementById('act-submit-label');
    const editIdInput = document.getElementById('act-editing-id');
    const itemInput = document.getElementById('act-item');
    const detailInput = document.getElementById('act-detail');
    const targetInput = document.getElementById('act-target');
    const picInput = document.getElementById('act-pic');
    const dueDateInput = document.getElementById('act-due-date');
    const notesInput = document.getElementById('act-notes');

    let currentKpi = null;
    let currentActivities = [];

    function escapeHtml(str) {
        return String(str ?? '').replace(/[&<>"']/g, s => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[s]));
    }

    function showAlert(msg, isError = false) {
        if (!alertEl) return;
        alertEl.textContent = msg;
        alertEl.className = 'rounded-lg px-3 py-2 text-xs font-semibold ' + (isError
            ? 'bg-rose-50 border border-rose-200 text-rose-700'
            : 'bg-emerald-50 border border-emerald-200 text-emerald-700');
        alertEl.classList.remove('hidden');
    }

    function hideAlert() {
        alertEl?.classList.add('hidden');
    }

    function resetForm() {
        if (!form) return;
        form.reset();
        editIdInput.value = '';
        if (formHeading) formHeading.textContent = 'Tambah Detail Activity';
        if (submitLabel) submitLabel.textContent = 'Simpan Activity';
        cancelEditBtn?.classList.add('hidden');
    }

    function updateRowBadge(kpiId, count) {
        const badge = document.querySelector(`[data-kpi-badge="${kpiId}"]`);
        if (!badge) return;
        badge.textContent = count;
        badge.className = 'kpi-activity-badge inline-flex items-center justify-center min-w-[16px] h-4 px-1 rounded-full text-[9.5px] font-extrabold ' +
            (count > 0 ? 'bg-[#4e73df] text-white' : 'bg-slate-200 text-slate-600');
    }

    function renderActivities() {
        const colSpan = canEditActivity ? 8 : 7;
        if (countLabel) countLabel.textContent = `${currentActivities.length} item`;
        if (!currentActivities.length) {
            tableBody.innerHTML = `<tr><td colspan="${colSpan}" class="px-4 py-6 text-center text-slate-400">Belum ada detail activity untuk KPI ini pada tahun ${selectedYear}.</td></tr>`;
            return;
        }
        tableBody.innerHTML = currentActivities.map((a, i) => `
            <tr class="hover:bg-blue-50/30 align-top">
                <td class="px-3 py-2 text-center text-slate-500">${i + 1}</td>
                <td class="px-3 py-2 font-semibold text-slate-800">${escapeHtml(a.item_activity)}</td>
                <td class="px-3 py-2 text-slate-600 whitespace-pre-line">${escapeHtml(a.detail_activity) || '<span class="text-slate-300">—</span>'}</td>
                <td class="px-3 py-2 text-slate-700">${escapeHtml(a.target_activity) || '<span class="text-slate-300">—</span>'}</td>
                <td class="px-3 py-2 font-medium text-slate-700">${escapeHtml(a.pic) || '<span class="text-slate-300">—</span>'}</td>
                <td class="px-3 py-2 font-mono text-[11px] text-slate-600 whitespace-nowrap">${escapeHtml(a.due_date_label)}</td>
                <td class="px-3 py-2 text-slate-600 whitespace-pre-line">${escapeHtml(a.notes) || '<span class="text-slate-300">—</span>'}</td>
                ${canEditActivity ? `
                    <td class="px-3 py-2 text-center whitespace-nowrap">
                        <button type="button" data-edit-act="${a.id}" class="px-2 py-0.5 rounded border border-blue-200 bg-blue-50 text-[#4e73df] hover:bg-[#4e73df] hover:text-white text-[10px] font-bold transition">Edit</button>
                        <button type="button" data-del-act="${a.id}" class="ml-1 px-2 py-0.5 rounded border border-rose-200 bg-rose-50 text-rose-600 hover:bg-rose-600 hover:text-white text-[10px] font-bold transition">Hapus</button>
                    </td>
                ` : ''}
            </tr>
        `).join('');
    }

    async function loadActivities() {
        if (!currentKpi) return;
        const colSpan = canEditActivity ? 8 : 7;
        tableBody.innerHTML = `<tr><td colspan="${colSpan}" class="px-4 py-6 text-center text-slate-400">Memuat data...</td></tr>`;
        try {
            const res = await fetch(currentKpi.indexUrl, { headers: { 'Accept': 'application/json' } });
            const json = await res.json();
            currentActivities = json.activities || [];
            renderActivities();
            updateRowBadge(currentKpi.id, currentActivities.length);
        } catch (err) {
            showAlert('Gagal memuat daftar activity.', true);
        }
    }

    function openModal(btn) {
        currentKpi = {
            id: btn.dataset.kpiId,
            code: btn.dataset.kpiCode,
            name: btn.dataset.kpiName,
            indexUrl: btn.dataset.indexUrl,
            storeUrl: btn.dataset.storeUrl,
        };
        codeEl.textContent = currentKpi.code;
        titleEl.textContent = currentKpi.name;
        hideAlert();
        resetForm();
        modal.classList.remove('hidden');
        modal.classList.add('flex');
        loadActivities();
    }

    function closeModal() {
        modal.classList.add('hidden');
        modal.classList.remove('flex');
        resetForm();
        hideAlert();
    }

    document.querySelectorAll('.kpi-open-activity').forEach(btn => {
        btn.addEventListener('click', () => openModal(btn));
    });
    closeBtn?.addEventListener('click', closeModal);
    modal?.addEventListener('click', (e) => { if (e.target === modal) closeModal(); });
    document.addEventListener('keydown', (e) => { if (e.key === 'Escape' && !modal.classList.contains('hidden')) closeModal(); });
    cancelEditBtn?.addEventListener('click', () => { resetForm(); hideAlert(); });

    form?.addEventListener('submit', async (e) => {
        e.preventDefault();
        if (!currentKpi) return;
        hideAlert();

        const editingId = editIdInput.value;
        const isEdit = editingId !== '';
        const url = isEdit ? updateUrlTemplate.replace('__ID__', editingId) : currentKpi.storeUrl;
        const payload = {
            year: selectedYear,
            item_activity: itemInput.value,
            detail_activity: detailInput.value,
            target_activity: targetInput.value,
            pic: picInput.value,
            due_date: dueDateInput.value || null,
            notes: notesInput.value,
        };

        try {
            const res = await fetch(url, {
                method: isEdit ? 'PUT' : 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': csrfToken,
                },
                body: JSON.stringify(payload),
            });
            const json = await res.json();
            if (!res.ok) {
                const firstErr = json.errors ? Object.values(json.errors)[0][0] : (json.message || 'Gagal menyimpan activity.');
                showAlert(firstErr, true);
                return;
            }
            if (isEdit) {
                currentActivities = currentActivities.map(a => String(a.id) === String(editingId) ? json.activity : a);
                showAlert('Detail activity berhasil diperbarui.');
            } else {
                currentActivities.push(json.activity);
                showAlert('Detail activity berhasil ditambahkan.');
            }
            resetForm();
            renderActivities();
            updateRowBadge(currentKpi.id, json.count ?? currentActivities.length);
        } catch (err) {
            showAlert('Terjadi kesalahan jaringan saat menyimpan.', true);
        }
    });

    tableBody?.addEventListener('click', async (e) => {
        const editBtn = e.target.closest('[data-edit-act]');
        if (editBtn) {
            const act = currentActivities.find(a => String(a.id) === String(editBtn.dataset.editAct));
            if (!act || !form) return;
            editIdInput.value = act.id;
            itemInput.value = act.item_activity;
            detailInput.value = act.detail_activity;
            targetInput.value = act.target_activity;
            picInput.value = act.pic;
            dueDateInput.value = act.due_date;
            notesInput.value = act.notes;
            if (formHeading) formHeading.textContent = 'Edit Detail Activity';
            if (submitLabel) submitLabel.textContent = 'Update Activity';
            cancelEditBtn?.classList.remove('hidden');
            hideAlert();
            itemInput.focus();
            return;
        }

        const delBtn = e.target.closest('[data-del-act]');
        if (delBtn) {
            const actId = delBtn.dataset.delAct;
            if (!confirm('Hapus detail activity ini?')) return;
            try {
                const res = await fetch(deleteUrlTemplate.replace('__ID__', actId), {
                    method: 'DELETE',
                    headers: {
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': csrfToken,
                    },
                });
                const json = await res.json();
                if (!res.ok) {
                    showAlert(json.message || 'Gagal menghapus activity.', true);
                    return;
                }
                currentActivities = currentActivities.filter(a => String(a.id) !== String(actId));
                if (editIdInput && String(editIdInput.value) === String(actId)) resetForm();
                renderActivities();
                updateRowBadge(currentKpi.id, json.count ?? currentActivities.length);
                showAlert('Detail activity berhasil dihapus.');
            } catch (err) {
                showAlert('Terjadi kesalahan jaringan saat menghapus.', true);
            }
        }
    });
})();
</script>
@if($canEdit)
<div id="kpi-target-import-modal" class="fixed inset-0 z-50 hidden items-center justify-center bg-slate-900/60 p-4">
    <div class="w-full max-w-lg rounded-xl bg-white p-5 shadow-2xl border border-[#e3e6f0] space-y-4">
        <div class="flex items-center justify-between border-b border-[#e3e6f0] pb-2.5">
            <div>
                <h3 class="text-sm font-extrabold text-[#4e73df]">Import Target KPI Tahunan ({{ $selectedYear }}) dari Excel</h3>
                <p class="text-[11px] text-slate-500">Format &amp; isi data diperiksa penuh sebelum masuk database.</p>
            </div>
            <button type="button" onclick="closeKpiTargetImportModal()" class="text-slate-400 hover:text-slate-700 font-bold text-sm">✕</button>
        </div>

        <div class="rounded-lg border border-slate-200 bg-[#f8f9fc] p-3 text-[11px] text-slate-600 space-y-1">
            <div class="font-bold text-slate-800">Format Excel yang Didukung:</div>
            <ul class="list-disc list-inside space-y-0.5">
                <li><strong>Template Target KPI</strong> (tombol <em>Template Excel</em>: 16 kolom <code class="font-mono">department_code, kpi_code, kpi_name, unit, jan..des</code>).</li>
                <li><strong>File Export Excel OPAC (Form 5.6-1D)</strong> — langsung membaca sel Target (termasuk rumus <code class="font-mono">=E7</code>).</li>
                <li>Bila ada 1 baris/format yang tidak sesuai, seluruh impor ditolak (0 baris disimpan).</li>
            </ul>
        </div>

        <form method="POST" action="{{ route('kpi-target.import') }}" enctype="multipart/form-data" class="space-y-3 text-xs">
            @csrf
            <input type="hidden" name="year" value="{{ $selectedYear }}">
            <input type="hidden" name="division_id" value="{{ $selectedDivisionId }}">
            <input type="hidden" name="department_id" value="{{ $selectedDepartmentId }}">
            <input type="hidden" name="production_line_id" value="{{ $selectedLineId }}">

            <div>
                <label class="block font-bold text-slate-700 mb-1">File Excel Target KPI (.xlsx / .xls) *</label>
                <input type="file" name="file" accept=".xlsx,.xls" required
                       class="w-full rounded-lg border border-[#d1d3e2] bg-white px-3 py-2 text-xs">
            </div>

            <label class="flex items-center gap-2 text-slate-700">
                <input type="checkbox" name="dry_run" value="1" class="rounded border-slate-300 text-indigo-600">
                <span>Cek kesesuaian format &amp; data saja (dry-run, belum simpan ke database)</span>
            </label>

            <div class="flex items-center justify-between pt-2 border-t border-[#e3e6f0]">
                <a href="{{ route('kpi-target.import.template', ['year' => $selectedYear, 'division_id' => $selectedDivisionId, 'department_id' => $selectedDepartmentId, 'production_line_id' => $selectedLineId]) }}"
                   class="font-bold text-emerald-700 hover:underline">↓ Unduh Template {{ $selectedYear }}</a>
                <div class="flex gap-2">
                    <button type="button" onclick="closeKpiTargetImportModal()" class="px-3.5 py-1.5 rounded-lg border border-[#d1d3e2] text-slate-600 font-bold">Batal</button>
                    <button type="submit" class="px-4 py-1.5 rounded-lg bg-indigo-600 hover:bg-indigo-700 text-white font-extrabold">Periksa &amp; Import</button>
                </div>
            </div>
        </form>
    </div>
</div>
<script>
    function openKpiTargetImportModal() {
        const m = document.getElementById('kpi-target-import-modal');
        if (!m) return;
        m.classList.remove('hidden');
        m.classList.add('flex');
    }
    function closeKpiTargetImportModal() {
        const m = document.getElementById('kpi-target-import-modal');
        if (!m) return;
        m.classList.add('hidden');
        m.classList.remove('flex');
    }
</script>
@endif
@endsection
