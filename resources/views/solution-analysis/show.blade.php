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

    <div class="bg-white rounded-xl border border-[#e3e6f0] overflow-hidden">
        <div class="border-b border-[#eef0f6] px-4 py-2.5 flex items-center justify-between">
            <span class="text-xs font-bold uppercase text-slate-500">Riwayat &amp; Input Hasil (120 terakhir)</span>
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
    document.addEventListener('DOMContentLoaded', () => {
        lucide.createIcons();
    });
</script>
@endpush
@endsection
