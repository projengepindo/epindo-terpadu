@extends('layouts.erp')

@section('title', "Laporan OPAC {$selectedYear} — {$scopeLabel} — EPINDO")

@section('content')
@php
    $opacTab = request('tab') === 'ai' ? 'ai' : 'kpi';
    $opacTabQuery = request()->except('tab');
@endphp

<div class="mb-3 flex items-center gap-1 border-b border-[#e3e6f0] no-print">
    <a href="{{ route('opac.index', array_merge($opacTabQuery, ['tab' => 'kpi'])) }}"
        class="px-3.5 py-2 rounded-t-lg text-xs font-extrabold border-b-2 flex items-center gap-1.5 transition {{ $opacTab === 'kpi' ? 'border-[#4e73df] text-[#4e73df] bg-white' : 'border-transparent text-slate-500 hover:text-[#4e73df]' }}">
        <i data-lucide="table-2" class="w-3.5 h-3.5"></i> KPI OPAC
    </a>
    <a href="{{ route('opac.index', array_merge($opacTabQuery, ['tab' => 'ai'])) }}"
        class="px-3.5 py-2 rounded-t-lg text-xs font-extrabold border-b-2 flex items-center gap-1.5 transition {{ $opacTab === 'ai' ? 'border-[#4e73df] text-[#4e73df] bg-white' : 'border-transparent text-slate-500 hover:text-[#4e73df]' }}">
        <i data-lucide="bot" class="w-3.5 h-3.5"></i> Engineering AI
    </a>
</div>

@if($opacTab === 'ai')
    @include('partials.eng-ai-panel', [
        'eaKey' => 'opac',
        'eaTitle' => 'Engineering AI — OPAC '.$selectedYear,
        'eaLine' => null,
        'eaPeriod' => now()->format('Y-m'),
        'eaScope' => 'OPAC '.$selectedYear.' · '.$scopeLabel,
        'eaQuick' => [
            'KPI OPAC mana yang paling berisiko tidak tercapai tahun ini?',
            'Kenapa QCPC line tertentu turun dan apa akar penyebabnya?',
            'Parameter proses apa yang paling sering out of spec bulan ini?',
            'Rekomendasi perbaikan untuk NG loading dan defect berulang',
        ],
    ])
@else
<section class="space-y-4">
    {{-- Action Toolbar & Filter Bagian --}}
    <div class="epindo-card p-4 space-y-3 no-print">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <div>
                <h1 class="text-sm sm:text-base font-bold text-[#4e73df] flex items-center gap-2">
                    <i data-lucide="target" class="w-4 h-4"></i>
                    Laporan OPAC {{ $selectedYear }} — {{ $scopeLabel }}
                </h1>
                <p class="text-[11px] text-slate-500 mt-0.5">
                    Target diambil dari <b>Target KPI Bagian</b>, pencapaian diambil dari <b>Data ERP Sistem</b> &amp; input/upload manual.
                    <span class="ml-1 px-1.5 py-0.5 rounded bg-blue-50 text-blue-700 font-bold">ERP: {{ $report['erp_count'] }} item</span>
                    <span class="ml-1 px-1.5 py-0.5 rounded bg-amber-50 text-amber-700 font-bold">Manual/Upload: {{ $report['manual_count'] }} item</span>
                </p>
            </div>

            <div class="flex items-center gap-2 flex-wrap">
                <a href="{{ route('kpi-target.index', ['year' => $selectedYear, 'division_id' => $selectedDivisionId, 'department_id' => $selectedDepartmentId, 'production_line_id' => $selectedLineId]) }}"
                   class="px-3 py-1.5 bg-indigo-600 hover:bg-indigo-700 text-white rounded-md text-xs font-bold flex items-center gap-1.5 shadow-2xs">
                    <i data-lucide="table-2" class="w-3.5 h-3.5"></i> Atur Target KPI
                </a>
                @if($canEdit)
                    <button type="button" onclick="toggleOpacControlPanel()" class="px-3 py-1.5 btn-epindo-green rounded-md text-xs font-bold flex items-center gap-1.5 shadow-2xs">
                        <i data-lucide="upload-cloud" class="w-3.5 h-3.5"></i> Kontrol &amp; Upload Data
                    </button>
                    <button type="button" onclick="openOpacHeaderModal()" class="px-3 py-1.5 btn-epindo-blue rounded-md text-xs font-bold flex items-center gap-1.5 shadow-2xs">
                        <i data-lucide="settings" class="w-3.5 h-3.5"></i> Edit Header &amp; Policy
                    </button>
                @endif
                <button type="button" onclick="window.print()" class="px-3 py-1.5 bg-slate-700 hover:bg-slate-800 text-white rounded-md text-xs font-bold flex items-center gap-1.5">
                    <i data-lucide="printer" class="w-3.5 h-3.5"></i> Cetak A4
                </button>
            </div>
        </div>

        {{-- Filter Tahun, Divisi, Departemen / Line --}}
        <form method="GET" action="{{ route('opac.index') }}" id="opac-filter-form" class="flex flex-wrap items-center gap-2 pt-2 border-t border-[#e3e6f0]">
            <select name="year" onchange="this.form.submit()" class="px-2.5 py-1.5 bg-white border border-[#d1d3e2] rounded-md text-xs font-bold text-slate-700">
                @foreach($years as $y)
                    <option value="{{ $y }}" @selected($selectedYear === (int) $y)>Tahun {{ $y }}</option>
                @endforeach
            </select>

            <select name="division_id" id="opac-filter-div" class="px-2.5 py-1.5 bg-white border border-[#d1d3e2] rounded-md text-xs font-semibold text-slate-700">
                <option value="">Semua Divisi</option>
                @foreach($divisions as $div)
                    <option value="{{ $div->id }}" @selected($selectedDivisionId === $div->id)>{{ $div->name }}</option>
                @endforeach
            </select>

            <select name="unit_key" id="opac-filter-unit" class="px-2.5 py-1.5 bg-white border border-[#d1d3e2] rounded-md text-xs font-semibold text-slate-700">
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

            <span class="text-[11px] text-slate-400 ml-auto">Angka <b class="text-rose-600">merah</b> = Actual belum mencapai Target.</span>
        </form>

        @if(session('success'))
            <div class="px-3 py-2 rounded-lg bg-emerald-50 border border-emerald-200 text-xs font-semibold text-emerald-800">{{ session('success') }}</div>
        @endif
        @if(session('error'))
            <div class="px-3 py-2 rounded-lg bg-rose-50 border border-rose-200 text-xs font-semibold text-rose-800">{{ session('error') }}</div>
        @endif
    </div>

    {{-- Form Kontrol & Upload Data Item Manual / Override --}}
    @if($canEdit)
        <div id="opac-control-panel" class="hidden epindo-card p-4 space-y-4 no-print border-l-4 border-[#1cc88a]">
            <div class="flex flex-wrap items-center justify-between gap-3 border-b border-[#e3e6f0] pb-3">
                <div>
                    <h2 class="text-sm font-extrabold text-slate-800 flex items-center gap-2">
                        <i data-lucide="sliders-horizontal" class="w-4 h-4 text-[#1cc88a]"></i>
                        Kontrol &amp; Upload Data Pencapaian OPAC ({{ $selectedYear }}) — {{ $scopeLabel }}
                    </h2>
                    <p class="text-[11px] text-slate-500">
                        Item bertanda <span class="px-1 rounded bg-amber-100 text-amber-800 font-bold">Manual / Upload</span> membutuhkan input atau upload CSV. Item <span class="px-1 rounded bg-blue-100 text-blue-800 font-bold">ERP</span> otomatis terisi dari sistem (bisa ditimpa jika perlu koreksi).
                    </p>
                </div>

                {{-- Upload CSV --}}
                <form method="POST" action="{{ route('opac.actuals.upload') }}" enctype="multipart/form-data" class="flex flex-wrap items-center gap-2">
                    @csrf
                    <input type="hidden" name="year" value="{{ $selectedYear }}">
                    <a href="{{ route('opac.template.csv', ['year' => $selectedYear, 'division_id' => $selectedDivisionId, 'department_id' => $selectedDepartmentId, 'production_line_id' => $selectedLineId]) }}"
                       class="px-2.5 py-1.5 rounded bg-slate-100 hover:bg-slate-200 text-slate-700 text-xs font-bold border border-slate-300">
                        ⬇ Template CSV
                    </a>
                    <input type="file" name="file" accept=".csv,.txt" required class="text-[11px] text-slate-600 file:mr-2 file:py-1 file:px-2.5 file:rounded file:border-0 file:text-xs file:font-bold file:bg-blue-50 file:text-[#4e73df]">
                    <button type="submit" class="px-3 py-1.5 rounded bg-[#4e73df] hover:bg-[#3658c7] text-white text-xs font-bold">
                        Upload CSV
                    </button>
                </form>
            </div>

            {{-- Form Kontrol Input Manual 12 Bulan --}}
            <form method="POST" action="{{ route('opac.actuals.save') }}" class="space-y-3">
                @csrf
                <input type="hidden" name="year" value="{{ $selectedYear }}">
                <input type="hidden" name="division_id" value="{{ $selectedDivisionId }}">
                <input type="hidden" name="department_id" value="{{ $selectedDepartmentId }}">
                <input type="hidden" name="production_line_id" value="{{ $selectedLineId }}">

                <div class="flex flex-wrap items-center gap-4 bg-[#f8f9fc] border border-[#e3e6f0] rounded-lg px-3 py-2">
                    <span class="text-xs font-bold text-slate-700">Sumber Data Pencapaian:</span>
                    <label class="flex items-center gap-1.5 text-xs font-semibold text-blue-800 cursor-pointer">
                        <input type="radio" name="data_source" value="erp" checked class="accent-[#4e73df]">
                        ERP (prioritas — tarik otomatis dari server induk)
                    </label>
                    <label class="flex items-center gap-1.5 text-xs font-semibold text-amber-800 cursor-pointer">
                        <input type="radio" name="data_source" value="manual" class="accent-amber-600">
                        Manual (gunakan angka yang diketik)
                    </label>
                </div>
                <div class="overflow-x-auto border border-[#e3e6f0] rounded-lg">
                    <table class="w-full border-collapse text-[11px]">
                        <thead>
                            <tr class="bg-[#f8f9fc] text-slate-700 font-bold border-b border-[#e3e6f0]">
                                <th class="py-2 px-2 text-left w-20">Kode</th>
                                <th class="py-2 px-2 text-left min-w-[200px]">Item KPI</th>
                                <th class="py-2 px-2 text-center w-24">Sumber</th>
                                <th class="py-2 px-2 text-center w-24">Bobot (%)</th>
                                @for($m = 1; $m <= 12; $m++)
                                    <th class="py-2 px-1 text-center min-w-[66px]">Bln {{ $m }}</th>
                                @endfor
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($report['rows'] as $row)
                                @php $k = $row['kpi']; @endphp
                                <tr class="border-b border-[#e3e6f0] {{ $row['source_mode'] === 'manual' ? 'bg-amber-50/30' : '' }}">
                                    <td class="py-1 px-2 font-mono font-bold text-[#4e73df]">{{ $k->code }}</td>
                                    <td class="py-1 px-2">
                                        <div class="font-semibold text-slate-800">{{ $k->name }}</div>
                                        <div class="text-[9.5px] text-slate-400">Satuan: {{ $k->unit }}</div>
                                    </td>
                                    <td class="py-1 px-2 text-center">
                                        <span class="px-1.5 py-0.5 rounded text-[9.5px] font-bold {{ $row['source_mode'] === 'erp' ? 'bg-blue-100 text-blue-800' : 'bg-amber-100 text-amber-800' }}">
                                            {{ $row['source_label'] }}
                                        </span>
                                    </td>
                                    <td class="p-0.5 border-l border-[#e3e6f0]">
                                        <input type="number" step="0.01" min="0" max="100"
                                               name="weights[{{ $k->id }}]"
                                               value="{{ rtrim(rtrim(number_format((float) $k->weight, 2, '.', ''), '0'), '.') ?: '0' }}"
                                               title="Bobot mentah KPI (otomatis dinormalisasi ke 100% di OPAC)"
                                               class="w-full px-1.5 py-1 text-right font-mono font-bold text-[11px] bg-white border border-[#d1d3e2] rounded focus:border-[#4e73df]">
                                    </td>
                                    @for($m = 1; $m <= 12; $m++)
                                        @php
                                            $cell = $row['months'][$m];
                                            $val = $cell['manual_actual'] ?? $cell['actual'];
                                        @endphp
                                        <td class="p-0.5 border-l border-[#e3e6f0]">
                                            <input type="number" step="any"
                                                   name="actuals[{{ $k->id }}][{{ $m }}]"
                                                   value="{{ $val !== null ? rtrim(rtrim(number_format($val, 4, '.', ''), '0'), '.') : '' }}"
                                                   placeholder="{{ $cell['erp_actual'] !== null ? $cell['erp_actual'] : '—' }}"
                                                   class="w-full px-1 py-1 text-right font-mono text-[11px] bg-white border border-[#d1d3e2] rounded focus:border-[#4e73df]">
                                        </td>
                                    @endfor
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                <div class="flex justify-end gap-2">
                    <button type="button" onclick="toggleOpacControlPanel()" class="px-3 py-1.5 rounded bg-slate-100 text-slate-700 text-xs font-semibold">Tutup</button>
                    <button type="submit" class="px-4 py-1.5 rounded bg-[#1cc88a] hover:bg-emerald-600 text-white text-xs font-bold">Simpan Bobot &amp; Pencapaian</button>
                </div>
            </form>
        </div>
    @endif

    {{-- Official OPAC Form 5.6-1D Matrix --}}
    <div class="epindo-card p-3 sm:p-4 overflow-x-auto">
        <div id="iso-print-area" style="min-width: 1120px;">
            @include('opac.partials.kpi-opac-sheet')
        </div>
    </div>

    @include('partials.digital-signature-panel', [
        'docType' => 'opac',
        'docId' => $selectedYear.':'.($selectedUnitKey ?: ('div:'.($selectedDivisionId ?: 'all'))),
        'docLabel' => "OPAC {$selectedYear} — {$scopeLabel}",
    ])
</section>

@if($canEdit)
    {{-- MODAL: EDIT HEADER, SIGNATORIES, POLICY, CURRENT CONDITION, CHALLENGE & PLANNED HOURS --}}
    <div id="opac-header-modal" class="fixed inset-0 bg-slate-900/60 z-50 hidden items-center justify-center p-4 overflow-y-auto no-print">
        <div class="bg-white rounded-xl max-w-3xl w-full p-6 shadow-2xl border border-[#e3e6f0] my-auto">
            <div class="flex items-center justify-between border-b border-[#e3e6f0] pb-3 mb-4">
                <h3 class="text-base font-bold text-[#4e73df]">Edit Header, Approval, Policy &amp; Parameter OEE ({{ $plan->year }})</h3>
                <button type="button" onclick="closeOpacHeaderModal()" class="w-8 h-8 rounded-lg bg-slate-100 hover:bg-slate-200 flex items-center justify-center">
                    <i data-lucide="x" class="w-4 h-4"></i>
                </button>
            </div>

            <form method="POST" action="{{ route('opac.plan.update', $plan) }}" class="space-y-4">
                @csrf
                @method('PATCH')

                <div class="grid grid-cols-2 sm:grid-cols-5 gap-3">
                    <div>
                        <label class="block text-[11px] font-bold text-slate-600 mb-1">Rev</label>
                        <input type="text" name="revision" value="{{ $plan->revision }}" required class="w-full px-2.5 py-1.5 border border-[#d1d3e2] rounded text-xs">
                    </div>
                    <div class="sm:col-span-2">
                        <label class="block text-[11px] font-bold text-slate-600 mb-1">Periode</label>
                        <input type="text" name="period_label" value="{{ $plan->period_label }}" required class="w-full px-2.5 py-1.5 border border-[#d1d3e2] rounded text-xs">
                    </div>
                    <div>
                        <label class="block text-[11px] font-bold text-slate-600 mb-1">Divisi</label>
                        <input type="text" name="division" value="{{ $plan->division }}" required class="w-full px-2.5 py-1.5 border border-[#d1d3e2] rounded text-xs">
                    </div>
                    <div>
                        <label class="block text-[11px] font-bold text-slate-600 mb-1">Planned Hours OEE/Bln</label>
                        <input type="number" step="0.5" name="planned_hours_per_month" value="{{ $plan->planned_hours_per_month }}" required class="w-full px-2.5 py-1.5 border border-[#4e73df] rounded text-xs font-mono font-bold">
                    </div>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-4 gap-3">
                    <div class="sm:col-span-3">
                        <label class="block text-[11px] font-bold text-slate-600 mb-1">VISI</label>
                        <input type="text" name="vision" value="{{ $plan->vision }}" required class="w-full px-2.5 py-1.5 border border-[#d1d3e2] rounded text-xs font-bold">
                    </div>
                    <div>
                        <label class="block text-[11px] font-bold text-slate-600 mb-1">Halaman</label>
                        <input type="text" name="page_label" value="{{ $plan->page_label }}" required class="w-full px-2.5 py-1.5 border border-[#d1d3e2] rounded text-xs">
                    </div>
                </div>

                <div class="grid grid-cols-2 sm:grid-cols-4 gap-2.5 bg-[#f8f9fc] p-3 rounded-lg border border-[#e3e6f0]">
                    <div>
                        <label class="block text-[10px] font-bold text-slate-500">Diketahui</label>
                        <input type="text" name="diketahui_name" value="{{ $plan->diketahui_name }}" required class="w-full px-2 py-1 border border-[#d1d3e2] rounded text-xs mb-1">
                        <input type="text" name="diketahui_title" value="{{ $plan->diketahui_title }}" required class="w-full px-2 py-1 border border-[#d1d3e2] rounded text-[11px]">
                    </div>
                    <div>
                        <label class="block text-[10px] font-bold text-slate-500">Disetujui</label>
                        <input type="text" name="disetujui_name" value="{{ $plan->disetujui_name }}" required class="w-full px-2 py-1 border border-[#d1d3e2] rounded text-xs mb-1">
                        <input type="text" name="disetujui_title" value="{{ $plan->disetujui_title }}" required class="w-full px-2 py-1 border border-[#d1d3e2] rounded text-[11px]">
                    </div>
                    <div>
                        <label class="block text-[10px] font-bold text-slate-500">Diperiksa</label>
                        <input type="text" name="diperiksa_name" value="{{ $plan->diperiksa_name }}" required class="w-full px-2 py-1 border border-[#d1d3e2] rounded text-xs mb-1">
                        <input type="text" name="diperiksa_title" value="{{ $plan->diperiksa_title }}" required class="w-full px-2 py-1 border border-[#d1d3e2] rounded text-[11px]">
                    </div>
                    <div>
                        <label class="block text-[10px] font-bold text-slate-500">Dibuat</label>
                        <input type="text" name="dibuat_name" value="{{ $plan->dibuat_name }}" required class="w-full px-2 py-1 border border-[#d1d3e2] rounded text-xs mb-1">
                        <input type="text" name="dibuat_title" value="{{ $plan->dibuat_title }}" required class="w-full px-2 py-1 border border-[#d1d3e2] rounded text-[11px]">
                    </div>
                </div>

                <div class="grid grid-cols-1 md:grid-cols-3 gap-3">
                    <div>
                        <label class="block text-[11px] font-bold text-slate-600 mb-1">POLICY</label>
                        <textarea name="policy_text" rows="5" class="w-full px-2.5 py-1.5 border border-[#d1d3e2] rounded text-xs">{{ $plan->policy_text }}</textarea>
                    </div>
                    <div>
                        <label class="block text-[11px] font-bold text-slate-600 mb-1">CURRENT CONDITION</label>
                        <textarea name="current_condition_text" rows="5" class="w-full px-2.5 py-1.5 border border-[#d1d3e2] rounded text-xs">{{ $plan->current_condition_text }}</textarea>
                    </div>
                    <div>
                        <label class="block text-[11px] font-bold text-slate-600 mb-1">CHALLENGE</label>
                        <textarea name="challenge_text" rows="5" class="w-full px-2.5 py-1.5 border border-[#d1d3e2] rounded text-xs">{{ $plan->challenge_text }}</textarea>
                    </div>
                </div>

                <div class="flex justify-end gap-2 pt-3 border-t border-[#e3e6f0]">
                    <button type="button" onclick="closeOpacHeaderModal()" class="px-4 py-2 bg-slate-100 hover:bg-slate-200 text-slate-700 rounded-md text-xs font-semibold">Batal</button>
                    <button type="submit" class="px-5 py-2 btn-epindo-blue rounded-md text-xs font-bold">Simpan Header &amp; Policy</button>
                </div>
            </form>
        </div>
    </div>
@endif
@endif
@endsection

@push('scripts')
<script>
(function () {
    const divSel = document.getElementById('opac-filter-div');
    const unitSel = document.getElementById('opac-filter-unit');
    const form = document.getElementById('opac-filter-form');

    function syncUnitOptions() {
        const divId = divSel?.value || '';
        Array.from(unitSel?.options || []).forEach(opt => {
            if (!opt.value) return;
            opt.hidden = divId !== '' && opt.dataset.division !== divId;
        });
    }
    syncUnitOptions();

    divSel?.addEventListener('change', () => {
        if (unitSel) unitSel.value = '';
        form?.submit();
    });
    unitSel?.addEventListener('change', () => form?.submit());
})();

window.toggleOpacControlPanel = () => {
    const el = document.getElementById('opac-control-panel');
    if (el) el.classList.toggle('hidden');
};
window.openOpacHeaderModal = () => {
    const modal = document.getElementById('opac-header-modal');
    if (!modal) return;
    modal.classList.remove('hidden');
    modal.classList.add('flex');
    window.refreshIcons?.();
};
window.closeOpacHeaderModal = () => {
    const modal = document.getElementById('opac-header-modal');
    if (modal) { modal.classList.add('hidden'); modal.classList.remove('flex'); }
};
</script>
@endpush
