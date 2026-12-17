@extends('layouts.erp')

@section('title', 'Detail Analisa Larutan #{{ $schedule->id }} — EPINDO')

@section('content')
@php
    $days = ['Mon' => 'Sen', 'Tue' => 'Sel', 'Wed' => 'Rab', 'Thu' => 'Kam', 'Fri' => 'Jum', 'Sat' => 'Sab'];
    $statusBadge = [
        'pending' => 'bg-blue-50 text-[#4e73df] border border-blue-100',
        'done' => 'bg-emerald-100 text-emerald-800 border border-emerald-100',
        'skipped' => 'bg-slate-200 text-slate-700 border border-slate-200',
        'overdue' => 'bg-rose-100 text-rose-800 border border-rose-100',
    ];
    $verdictBadge = [
        'pass' => 'bg-emerald-100 text-emerald-800',
        'warning' => 'bg-amber-100 text-amber-800',
        'fail' => 'bg-rose-100 text-rose-800',
    ];
    $canManage = (bool) (auth()->user()?->role?->canManageMaster());
    $canInput = (bool) (auth()->user()?->role?->canInput() || $canManage);
@endphp

<div class="space-y-4">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <div>
            <h2 class="text-sm font-extrabold text-[#4e73df] flex items-center gap-1.5">
                <i data-lucide="flask-round" class="w-4 h-4"></i>
                {{ $schedule->check_point }}
            </h2>
            <p class="text-[11px] text-slate-500">
                {{ $schedule->process_group }} · {{ $schedule->process_name }} ·
                <span class="font-mono font-bold">{{ $schedule->line_code }}</span>
            </p>
        </div>
        <div class="flex flex-wrap items-center gap-2">
            <a href="{{ route('solution-analysis.index', ['line' => $schedule->line_code]) }}"
               class="px-3 py-2 bg-white hover:bg-slate-50 text-slate-700 border border-[#d1d3e2] rounded-lg text-xs font-bold flex items-center gap-1.5 whitespace-nowrap">
                <i data-lucide="arrow-left" class="w-3.5 h-3.5"></i> Kembali
            </a>
            <a href="{{ route('solution-analysis.print', ['line' => $schedule->line_code]) }}"
               target="_blank"
               class="px-3 py-2 bg-[#4e73df] hover:bg-[#3c5fc2] text-white rounded-lg text-xs font-bold flex items-center gap-1.5 whitespace-nowrap">
                <i data-lucide="printer" class="w-3.5 h-3.5"></i> Cetak
            </a>
        </div>
    </div>

    @if(session('success'))
        <div class="px-4 py-3 rounded-lg bg-emerald-50 border-l-4 border-[#1cc88a] text-emerald-900 text-xs font-semibold flex items-center gap-2">
            <i data-lucide="check-circle-2" class="w-4 h-4 text-[#1cc88a] shrink-0"></i>
            <span>{{ session('success') }}</span>
        </div>
    @endif
    @if($errors->any())
        <div class="px-4 py-3 rounded-lg bg-rose-50 border-l-4 border-[#e74a3b] text-rose-900 text-xs">
            <ul class="list-disc list-inside space-y-0.5">
                @foreach($errors->all() as $err)<li>{{ $err }}</li>@endforeach
            </ul>
        </div>
    @endif

    <div class="grid grid-cols-2 lg:grid-cols-4 gap-3">
        <div class="bg-white rounded-xl border border-[#e3e6f0] p-3.5">
            <div class="text-[10px] font-bold uppercase text-slate-500">Line</div>
            <div class="mt-0.5">
                <span class="px-2 py-0.5 rounded bg-blue-50 text-[#4e73df] border border-blue-100 text-[10px] font-bold font-mono">{{ $schedule->line_code }}</span>
            </div>
        </div>
        <div class="bg-white rounded-xl border border-[#e3e6f0] p-3.5">
            <div class="text-[10px] font-bold uppercase text-slate-500">Frekuensi</div>
            <div class="text-xs font-extrabold text-slate-800 mt-1">{{ $schedule->frequency_label ?? $schedule->frequency_code ?? '-' }}</div>
        </div>
        <div class="bg-white rounded-xl border border-[#e3e6f0] p-3.5">
            <div class="text-[10px] font-bold uppercase text-slate-500">Standar</div>
            <div class="text-xs font-extrabold font-mono text-slate-800 mt-1">
                {{ $schedule->min_value ?? '-' }} – {{ $schedule->max_value ?? '-' }} {{ $schedule->unit }}
            </div>
        </div>
        <div class="bg-white rounded-xl border border-[#e3e6f0] p-3.5">
            <div class="text-[10px] font-bold uppercase text-slate-500">Total Item</div>
            <div class="text-xs font-extrabold font-mono text-slate-800 mt-1">{{ $schedule->items->count() }}</div>
        </div>
    </div>

    @php $standardParameters = collect($schedule->standard_parameters ?? []); @endphp
    <div class="bg-white rounded-xl border border-[#e3e6f0] overflow-hidden">
        <div class="border-b border-[#eef0f6] px-4 py-2.5 flex items-center justify-between">
            <span class="text-xs font-bold uppercase text-slate-500">Standar Parameter (Checksheet ERP)</span>
            <span class="text-[10px] font-mono text-slate-400">{{ $standardParameters->count() }} parameter</span>
        </div>
        @if($standardParameters->isEmpty())
            <div class="px-4 py-3 text-[11px] text-slate-500">
                Belum ada standar tersinkron. Jalankan "Sinkron Standar ERP" dari admin QA.
            </div>
        @else
            <div class="overflow-x-auto">
                <table class="w-full text-left border-collapse text-[11px]">
                    <thead>
                        <tr class="text-slate-500 font-bold bg-white border-b border-[#eef0f6]">
                            <th class="py-1.5 px-3">Parameter</th>
                            <th class="py-1.5 px-3 text-right">Min</th>
                            <th class="py-1.5 px-3 text-right">Max</th>
                            <th class="py-1.5 px-3">Satuan</th>
                            <th class="py-1.5 px-3 text-right">ERP</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-[#eef0f6]">
                        @foreach($standardParameters as $parameter)
                            <tr class="hover:bg-blue-25">
                                <td class="py-1.5 px-3 font-semibold text-slate-700">{{ $parameter['chemical'] ?? '-' }}</td>
                                <td class="py-1.5 px-3 text-right font-mono text-slate-600">{{ $parameter['min'] ?? '-' }}</td>
                                <td class="py-1.5 px-3 text-right font-mono text-slate-600">{{ $parameter['max'] ?? '-' }}</td>
                                <td class="py-1.5 px-3 text-slate-600">{{ $parameter['unit'] ?? '-' }}</td>
                                <td class="py-1.5 px-3 text-right font-mono text-slate-400">#{{ $parameter['analisa_id'] ?? '-' }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </div>

    <div class="bg-white rounded-xl border border-[#e3e6f0] p-4">
        <h3 class="text-xs font-extrabold uppercase text-slate-500 mb-3">Pola Hari</h3>
        <div class="flex flex-wrap gap-2">
            @foreach($days as $dayCode => $label)
                @php $mark = $schedule->schedule_days[$dayCode] ?? null; @endphp
                <div class="px-3 py-2 rounded-lg border {{ $mark ? 'border-[#4e73df] bg-blue-50' : 'border-[#e3e6f0] bg-white' }} text-center min-w-[64px]">
                    <div class="text-[10px] font-bold uppercase {{ $mark ? 'text-[#4e73df]' : 'text-slate-400' }}">{{ $label }}</div>
                    <div class="text-sm font-extrabold font-mono {{ $mark ? 'text-[#4e73df]' : 'text-slate-300' }}">{{ $mark ?: '·' }}</div>
                </div>
            @endforeach
        </div>
        @if($schedule->notes)
            <div class="mt-3 p-3 bg-amber-50 border border-amber-100 rounded-lg text-xs text-amber-900">{{ $schedule->notes }}</div>
        @endif
    </div>

    {{-- GRAFIK TREN RIWAYAT ANALISA LARUTAN DENGAN PILIHAN PERIODE --}}
    @php
        $periodPresets = [
            '7d' => '7 Hari',
            '30d' => '30 Hari',
            'month' => 'Bulan Ini',
            '3m' => '3 Bulan',
            'year' => '1 Tahun',
            'all' => 'Semua',
        ];
        $cs = $chartStats ?? ['measured' => 0, 'avg' => null, 'min' => null, 'max' => null, 'pass' => 0, 'warning' => 0, 'fail' => 0, 'compliance_pct' => null];
        $cp = $chartPayload ?? ['labels' => [], 'datasets' => [], 'refMin' => null, 'refMax' => null, 'unit' => ''];
    @endphp
    <div class="bg-white rounded-xl border border-[#e3e6f0] overflow-hidden shadow-2xs">
        <div class="border-b border-[#eef0f6] px-4 py-3 flex flex-wrap items-center justify-between gap-3">
            <div>
                <h3 class="text-xs font-extrabold uppercase text-[#1F3864] flex items-center gap-1.5">
                    <i data-lucide="line-chart" class="w-4 h-4 text-[#4e73df]"></i>
                    Grafik Tren Hasil Analisa — {{ $schedule->check_point }}
                </h3>
                <p class="text-[10px] text-slate-500 mt-0.5">
                    Periode aktif: <strong class="font-mono text-slate-700">{{ $periodLabel ?? '-' }}</strong>
                    @if($cp['refMin'] !== null || $cp['refMax'] !== null)
                        · Batas Standar: <strong class="font-mono text-rose-700">{{ $cp['refMin'] ?? '-' }} – {{ $cp['refMax'] ?? '-' }} {{ $cp['unit'] }}</strong>
                    @endif
                </p>
            </div>
            <div class="flex flex-wrap items-center gap-1.5">
                @foreach($periodPresets as $pKey => $pLbl)
                    <a href="{{ route('solution-analysis.show', array_filter(['schedule' => $schedule->id, 'period' => $pKey, 'parameter' => $paramFilter ?: null])) }}"
                       class="px-2.5 py-1 rounded-lg text-[11px] font-bold border transition {{ ($period ?? 'month') === $pKey ? 'bg-[#4e73df] text-white border-[#4e73df]' : 'bg-slate-50 text-slate-700 border-slate-300 hover:bg-blue-50' }}">
                        {{ $pLbl }}
                    </a>
                @endforeach
                <div class="inline-flex rounded-lg border border-slate-300 overflow-hidden ml-1">
                    <button type="button" id="btn-chart-line" onclick="setSolutionChartType('line')"
                            class="px-2 py-1 text-[10px] font-bold bg-slate-800 text-white">Garis</button>
                    <button type="button" id="btn-chart-bar" onclick="setSolutionChartType('bar')"
                            class="px-2 py-1 text-[10px] font-bold bg-white text-slate-700 hover:bg-slate-100">Batang</button>
                </div>
            </div>
        </div>

        {{-- FILTER RENTANG TANGGAL BEBAS & PARAMETER --}}
        <form method="GET" action="{{ route('solution-analysis.show', $schedule) }}"
              class="px-4 py-2.5 bg-[#f8f9fc] border-b border-[#eef0f6] flex flex-wrap items-end gap-2.5 text-xs">
            <input type="hidden" name="period" value="custom">
            <div>
                <label class="block text-[10px] font-bold text-slate-500 mb-0.5">Dari Tanggal</label>
                <input type="date" name="from" value="{{ $fromDate ?? '' }}"
                       class="px-2.5 py-1 bg-white border border-slate-300 rounded text-xs font-mono text-slate-700 focus:outline-none focus:border-[#4e73df]">
            </div>
            <div>
                <label class="block text-[10px] font-bold text-slate-500 mb-0.5">Sampai Tanggal</label>
                <input type="date" name="to" value="{{ $toDate ?? '' }}"
                       class="px-2.5 py-1 bg-white border border-slate-300 rounded text-xs font-mono text-slate-700 focus:outline-none focus:border-[#4e73df]">
            </div>
            @if(count($availableParameters ?? []) > 1)
                <div>
                    <label class="block text-[10px] font-bold text-slate-500 mb-0.5">Parameter</label>
                    <select name="parameter" class="px-2.5 py-1 bg-white border border-slate-300 rounded text-xs font-semibold text-slate-700 focus:outline-none focus:border-[#4e73df]">
                        <option value="">Semua Parameter ({{ count($availableParameters) }})</option>
                        @foreach($availableParameters as $ap)
                            <option value="{{ $ap }}" @selected(($paramFilter ?? '') === $ap)>{{ $ap }}</option>
                        @endforeach
                    </select>
                </div>
            @endif
            <button type="submit" class="px-3 py-1.5 bg-[#1F3864] hover:bg-slate-900 text-white rounded text-xs font-bold flex items-center gap-1">
                <i data-lucide="filter" class="w-3 h-3"></i> Terapkan Periode
            </button>
        </form>

        {{-- RINGKASAN STATISTIK PERIODE --}}
        <div class="grid grid-cols-3 lg:grid-cols-6 gap-2 px-4 py-2.5 border-b border-[#eef0f6] bg-white text-center">
            <div class="rounded-lg bg-slate-50 border border-slate-200 py-1.5 px-2">
                <div class="text-[9px] font-bold uppercase text-slate-500">Data Terukur</div>
                <div class="text-sm font-extrabold font-mono text-slate-800">{{ $cs['measured'] }}</div>
            </div>
            <div class="rounded-lg bg-slate-50 border border-slate-200 py-1.5 px-2">
                <div class="text-[9px] font-bold uppercase text-slate-500">Rata-rata</div>
                <div class="text-sm font-extrabold font-mono text-[#4e73df]">{{ $cs['avg'] !== null ? $cs['avg'] : '—' }}</div>
            </div>
            <div class="rounded-lg bg-slate-50 border border-slate-200 py-1.5 px-2">
                <div class="text-[9px] font-bold uppercase text-slate-500">Min / Max</div>
                <div class="text-xs font-extrabold font-mono text-slate-700 mt-0.5">
                    {{ $cs['min'] !== null ? $cs['min'].' / '.$cs['max'] : '—' }}
                </div>
            </div>
            <div class="rounded-lg bg-emerald-50 border border-emerald-200 py-1.5 px-2">
                <div class="text-[9px] font-bold uppercase text-emerald-700">PASS</div>
                <div class="text-sm font-extrabold font-mono text-emerald-800">{{ $cs['pass'] }}</div>
            </div>
            <div class="rounded-lg bg-amber-50 border border-amber-200 py-1.5 px-2">
                <div class="text-[9px] font-bold uppercase text-amber-700">WARNING</div>
                <div class="text-sm font-extrabold font-mono text-amber-800">{{ $cs['warning'] }}</div>
            </div>
            <div class="rounded-lg bg-rose-50 border border-rose-200 py-1.5 px-2">
                <div class="text-[9px] font-bold uppercase text-rose-700">FAIL (NG)</div>
                <div class="text-sm font-extrabold font-mono text-rose-800">
                    {{ $cs['fail'] }}
                    @if($cs['compliance_pct'] !== null)
                        <span class="text-[9px] font-normal text-slate-500">({{ $cs['compliance_pct'] }}% OK)</span>
                    @endif
                </div>
            </div>
        </div>

        {{-- CANVAS GRAFIK --}}
        <div class="p-4">
            @if(empty($cp['labels']))
                <div class="py-10 text-center text-xs text-slate-400">
                    <div class="font-bold text-slate-500">Belum ada data hasil pengukuran pada periode {{ $periodLabel ?? 'ini' }}.</div>
                    <div class="mt-1.5">
                        Input hasil analisa terlebih dahulu atau
                        <a href="{{ route('solution-analysis.show', ['schedule' => $schedule->id, 'period' => 'all']) }}" class="text-[#4e73df] font-bold hover:underline">tampilkan Semua Periode</a>.
                    </div>
                </div>
            @else
                <div class="relative w-full" style="height: 300px;">
                    <canvas id="solution-trend-chart"></canvas>
                </div>
                <div class="mt-2 flex flex-wrap items-center justify-between gap-2 text-[10px] text-slate-500">
                    <div class="flex flex-wrap items-center gap-3">
                        <span class="inline-flex items-center gap-1"><span class="inline-block w-2.5 h-2.5 rounded-full bg-emerald-600"></span> PASS</span>
                        <span class="inline-flex items-center gap-1"><span class="inline-block w-2.5 h-2.5 rounded-full bg-amber-600"></span> WARNING</span>
                        <span class="inline-flex items-center gap-1"><span class="inline-block w-2.5 h-2.5 rounded-full bg-rose-600"></span> FAIL (Out of Spec)</span>
                        @if($cp['refMin'] !== null || $cp['refMax'] !== null)
                            <span class="inline-flex items-center gap-1"><span class="inline-block w-4 border-t-2 border-dashed border-rose-500"></span> Batas Standar Min / Max</span>
                        @endif
                    </div>
                    <span>Arahkan kursor ke titik grafik untuk melihat detail tanggal, nilai, verdict &amp; catatan.</span>
                </div>
            @endif
        </div>
    </div>

    <div class="bg-white rounded-xl border border-[#e3e6f0] overflow-hidden">
        <div class="border-b border-[#eef0f6] px-4 py-2.5 flex items-center justify-between">
            <span class="text-xs font-bold uppercase text-slate-500">Riwayat &amp; Input Hasil ({{ $periodLabel ?? 'Terbaru' }} · {{ $schedule->items->count() }} item)</span>
            @if($canManage)
                <form method="POST" action="{{ route('solution-analysis.generate') }}" class="flex items-center gap-2">
                    @csrf
                    <input type="hidden" name="date" value="{{ now()->format('Y-m-d') }}">
                    <button type="submit" class="px-2 py-1 rounded bg-[#4e73df] text-white text-[10px] font-bold hover:opacity-90">Generate Hari Ini</button>
                </form>
            @endif
        </div>
        @if($schedule->items->isEmpty())
            <div class="px-6 py-8 text-center text-xs text-slate-500">Belum ada riwayat item.</div>
        @else
            <div class="overflow-x-auto">
                <table class="w-full text-left border-collapse text-[11px]">
                    <thead>
                        <tr class="text-slate-500 font-bold bg-white border-b border-[#eef0f6]">
                            <th class="py-1.5 px-3">Tanggal</th>
                            <th class="py-1.5 px-3">Sesi</th>
                            <th class="py-1.5 px-3">Parameter</th>
                            <th class="py-1.5 px-3 text-right">Hasil</th>
                            <th class="py-1.5 px-3 text-center">Verdict</th>
                            <th class="py-1.5 px-3 text-center">Status</th>
                            <th class="py-1.5 px-3">Catatan</th>
                            <th class="py-1.5 px-3 text-right">Aksi</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-[#eef0f6]">
                        @foreach($schedule->items as $item)
                            <tr class="hover:bg-blue-25">
                                <td class="py-1.5 px-3 font-mono whitespace-nowrap">{{ $item->test_date->format('d-m-Y') }}</td>
                                <td class="py-1.5 px-3">{{ $item->shift ?? '-' }}</td>
                                <td class="py-1.5 px-3 text-slate-700">{{ $item->parameter ?? $schedule->check_point }}</td>
                                <td class="py-1.5 px-3 text-right font-mono font-bold text-slate-800">
                                    {{ $item->actual_value !== null ? rtrim(rtrim(number_format((float) $item->actual_value, 4, ',', ''), '0'), ',') : '—' }}
                                </td>
                                <td class="py-1.5 px-3 text-center">
                                    @if($item->verdict)
                                        <span class="px-2 py-0.5 rounded {{ $verdictBadge[$item->verdict] ?? 'bg-slate-100 text-slate-600' }} text-[10px] font-bold">{{ strtoupper($item->verdict) }}</span>
                                    @else
                                        <span class="text-slate-400">—</span>
                                    @endif
                                </td>
                                <td class="py-1.5 px-3 text-center">
                                    <span class="px-2 py-0.5 rounded {{ $statusBadge[$item->status] ?? 'bg-slate-100 text-slate-600' }} text-[10px] font-bold">{{ ucfirst($item->status) }}</span>
                                </td>
                                <td class="py-1.5 px-3 text-slate-500 max-w-[240px] truncate" title="{{ $item->notes }}">{{ $item->notes ?? '' }}</td>
                                <td class="py-1.5 px-3 text-right">
                                    @if($item->status === 'pending' && $canInput)
                                        <form method="POST" action="{{ route('solution-analysis.items.result', $item) }}" class="flex items-center justify-end gap-1">
                                            @csrf
                                            <input type="number" name="actual_value" step="0.0001" required placeholder="Hasil"
                                                class="w-24 px-2 py-1 border border-[#d1d3e2] rounded text-[11px] font-mono focus:outline-none focus:border-[#4e73df]">
                                            <button type="submit" class="px-2 py-1 rounded bg-emerald-600 text-white text-[10px] font-bold hover:bg-emerald-700">Simpan</button>
                                        </form>
                                    @else
                                        <span class="text-[10px] text-slate-400">{{ $item->executed_at?->format('d-m-Y H:i') ?? '—' }}</span>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </div>
</div>

@push('scripts')
<script>
    const solutionChartPayload = {{ \Illuminate\Support\Js::from($chartPayload ?? ['labels' => [], 'datasets' => [], 'refMin' => null, 'refMax' => null, 'unit' => '']) }};
    let solutionChartInstance = null;
    let solutionChartType = 'line';

    function renderSolutionTrendChart(type = 'line') {
        const canvas = document.getElementById('solution-trend-chart');
        if (!canvas || typeof window.Chart === 'undefined') return;
        if (!solutionChartPayload.labels || !solutionChartPayload.labels.length) return;

        if (solutionChartInstance) {
            solutionChartInstance.destroy();
            solutionChartInstance = null;
        }

        const labels = solutionChartPayload.labels;
        const unit = solutionChartPayload.unit || '';
        const datasets = solutionChartPayload.datasets.map((ds) => ({
            type: type,
            label: ds.label,
            data: ds.data,
            borderColor: ds.color,
            backgroundColor: type === 'bar'
                ? ds.pointColors.map((c) => c + 'CC')
                : ds.color + '1A',
            borderWidth: type === 'bar' ? 1.5 : 2.5,
            tension: 0.25,
            fill: type === 'line' && solutionChartPayload.datasets.length === 1,
            spanGaps: true,
            pointRadius: 5,
            pointHoverRadius: 7,
            pointBackgroundColor: ds.pointColors,
            pointBorderColor: '#ffffff',
            pointBorderWidth: 1.5,
            _meta: ds.meta,
            _unit: ds.unit || unit,
            _stdMin: ds.stdMin,
            _stdMax: ds.stdMax,
        }));

        if (solutionChartPayload.refMax !== null && solutionChartPayload.refMax !== undefined) {
            datasets.push({
                type: 'line',
                label: `Standar Max (${solutionChartPayload.refMax}${unit ? ' ' + unit : ''})`,
                data: labels.map(() => solutionChartPayload.refMax),
                borderColor: '#e11d48',
                borderWidth: 1.5,
                borderDash: [6, 4],
                pointRadius: 0,
                pointHoverRadius: 0,
                fill: false,
                order: 0,
            });
        }
        if (solutionChartPayload.refMin !== null && solutionChartPayload.refMin !== undefined) {
            datasets.push({
                type: 'line',
                label: `Standar Min (${solutionChartPayload.refMin}${unit ? ' ' + unit : ''})`,
                data: labels.map(() => solutionChartPayload.refMin),
                borderColor: '#d97706',
                borderWidth: 1.5,
                borderDash: [6, 4],
                pointRadius: 0,
                pointHoverRadius: 0,
                fill: false,
                order: 0,
            });
        }

        solutionChartInstance = new window.Chart(canvas.getContext('2d'), {
            type: type,
            data: { labels, datasets },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                interaction: { mode: 'index', intersect: false },
                plugins: {
                    legend: {
                        position: 'top',
                        labels: { boxWidth: 14, font: { size: 11, weight: 'bold' } },
                    },
                    tooltip: {
                        callbacks: {
                            label: (ctx) => {
                                const ds = ctx.dataset;
                                const val = ctx.parsed.y;
                                if (val === null || val === undefined) return '';
                                if (!ds._meta) return `${ds.label}`;
                                const m = ds._meta[ctx.dataIndex];
                                const u = ds._unit ? ` ${ds._unit}` : '';
                                const vTxt = m && m.verdict && m.verdict !== '-' ? ` [${m.verdict}]` : '';
                                return `${ds.label}: ${val}${u}${vTxt}`;
                            },
                            afterBody: (items) => {
                                const lines = [];
                                items.forEach((it) => {
                                    const m = it.dataset._meta ? it.dataset._meta[it.dataIndex] : null;
                                    if (m && m.notes) {
                                        lines.push(`Catatan: ${m.notes}`);
                                    }
                                });
                                return lines;
                            },
                        },
                    },
                },
                scales: {
                    x: {
                        grid: { display: false },
                        ticks: { font: { size: 10 } },
                    },
                    y: {
                        beginAtZero: false,
                        grid: { color: '#eef0f6' },
                        ticks: { font: { size: 10 } },
                        title: unit ? { display: true, text: unit, font: { size: 10, weight: 'bold' } } : { display: false },
                    },
                },
            },
        });
    }

    function setSolutionChartType(type) {
        solutionChartType = type;
        const btnLine = document.getElementById('btn-chart-line');
        const btnBar = document.getElementById('btn-chart-bar');
        if (btnLine && btnBar) {
            const isLine = type === 'line';
            btnLine.className = isLine ? 'px-2 py-1 text-[10px] font-bold bg-slate-800 text-white' : 'px-2 py-1 text-[10px] font-bold bg-white text-slate-700 hover:bg-slate-100';
            btnBar.className = !isLine ? 'px-2 py-1 text-[10px] font-bold bg-slate-800 text-white' : 'px-2 py-1 text-[10px] font-bold bg-white text-slate-700 hover:bg-slate-100';
        }
        renderSolutionTrendChart(type);
    }

    document.addEventListener('DOMContentLoaded', () => {
        lucide.createIcons();
        renderSolutionTrendChart(solutionChartType);
    });
</script>
@endpush
@endsection
