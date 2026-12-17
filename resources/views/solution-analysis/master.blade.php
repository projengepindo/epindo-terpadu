@extends('layouts.erp')

@section('title', 'Master Jadwal Analisa Larutan — EPINDO')

@section('content')
@php
    $days = ['Mon' => 'Sen', 'Tue' => 'Sel', 'Wed' => 'Rab', 'Thu' => 'Kam', 'Fri' => 'Jum', 'Sat' => 'Sab'];
    $lineNames = [
        'PBR' => 'I. ALKALINE ZINC BARREL',
        'PEN' => 'II. ELECTROLESS NICKEL',
        'PN1' => 'III. NICKEL CHROME 1',
        'PHC' => 'IV. HARD CHROME 1',
        'PZ6' => 'V. ALKALINE ZINC RACK 6',
        'PZIR' => 'VI. ZINC IRON-ALKALI',
    ];
@endphp

<div class="space-y-4">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <div>
            <h2 class="text-sm font-extrabold text-[#4e73df] flex items-center gap-1.5">
                <i data-lucide="table" class="w-4 h-4"></i>
                Master Jadwal Analisa Larutan
            </h2>
            <p class="text-[11px] text-slate-500">
                Sumber: <em>Jadwal analisa harian.xlsx</em> (Sheet New 2026) · {{ $total }} check point · kode
                <span class="font-mono font-bold">O</span>/<span class="font-mono font-bold">OO</span>/<span class="font-mono font-bold">OOO</span>/<span class="font-mono font-bold">OOOO</span>
                = jumlah pengujian per hari.
            </p>
        </div>
        <div class="flex items-center gap-2">
            <a href="{{ route('qa-schedule.index', array_filter(['tab' => 'analisa', 'sub' => 'schedule', 'line' => $lineFilter])) }}"
               class="px-3 py-2 bg-[#4e73df] hover:bg-[#3c5fc2] text-white rounded-lg text-xs font-extrabold flex items-center gap-1.5 whitespace-nowrap">
                <i data-lucide="calendar-days" class="w-3.5 h-3.5"></i> Master Schedule Bulanan (Tgl 1–31)
            </a>
            <a href="{{ route('solution-analysis.index') }}"
               class="px-3 py-2 bg-white hover:bg-slate-50 text-slate-700 border border-[#d1d3e2] rounded-lg text-xs font-extrabold flex items-center gap-1.5 whitespace-nowrap">
                <i data-lucide="list-checks" class="w-3.5 h-3.5"></i> Checklist Harian
            </a>
            <form method="GET" action="{{ route('solution-analysis.master') }}" class="flex items-center gap-2">
                <select name="line" class="px-3 py-2 bg-white border border-[#d1d3e2] rounded-lg text-xs font-semibold text-slate-700 focus:outline-none focus:border-[#4e73df]">
                    <option value="">Semua Line</option>
                    @foreach($lines as $lc)
                        <option value="{{ $lc }}" @selected($lineFilter === $lc)>{{ $lc }} — {{ $lineNames[$lc] ?? $lc }}</option>
                    @endforeach
                </select>
                <button type="submit" class="px-3 py-2 btn-epindo-green rounded-lg text-xs font-extrabold whitespace-nowrap">Filter</button>
            </form>
        </div>
    </div>

    @foreach($schedules as $lineCode => $lineSchedules)
        <div class="bg-white rounded-xl border border-[#e3e6f0] overflow-hidden">
            <div class="border-b border-[#eef0f6] px-4 py-2.5 flex items-center justify-between">
                <div class="flex items-center gap-2">
                    <span class="px-2 py-0.5 rounded bg-blue-50 text-[#4e73df] text-[10px] font-bold font-mono">{{ $lineCode }}</span>
                    <span class="text-xs font-bold uppercase text-slate-500">{{ $lineNames[$lineCode] ?? $lineCode }}</span>
                </div>
                <span class="text-[10px] font-mono text-slate-400">{{ $lineSchedules->count() }} check point</span>
            </div>

            <div class="overflow-x-auto">
                <table class="w-full text-left border-collapse text-[11px]">
                    <thead>
                        <tr class="text-slate-500 font-bold bg-white border-b border-[#eef0f6]">
                            <th class="py-1.5 px-3">Proses</th>
                            <th class="py-1.5 px-3">Check Point</th>
                            <th class="py-1.5 px-3">Frekuensi</th>
                            @foreach($days as $label)
                                <th class="py-1.5 px-2 text-center w-10">{{ $label }}</th>
                            @endforeach
                            <th class="py-1.5 px-3 text-right">Standar</th>
                            <th class="py-1.5 px-3">Catatan</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-[#eef0f6]">
                        @foreach($lineSchedules->groupBy(fn ($s) => $s->process_group) as $group => $groupSchedules)
                            <tr class="bg-[#f8f9fc]">
                                <td colspan="{{ 5 + count($days) }}" class="py-1 px-3 text-[10px] font-extrabold uppercase tracking-wide text-slate-500">
                                    {{ $group }}
                                </td>
                            </tr>
                            @foreach($groupSchedules as $schedule)
                                <tr class="hover:bg-blue-25">
                                    <td class="py-1.5 px-3 font-semibold text-slate-700">{{ $schedule->process_name }}</td>
                                    <td class="py-1.5 px-3 font-mono text-slate-700">
                                        <a href="{{ route('solution-analysis.show', $schedule) }}" class="hover:text-[#4e73df] hover:underline">{{ $schedule->check_point }}</a>
                                    </td>
                                    <td class="py-1.5 px-3 text-slate-600">{{ $schedule->frequency_label ?? $schedule->frequency_code ?? '-' }}</td>
                                    @foreach(array_keys($days) as $dayCode)
                                        @php
                                            $mark = $schedule->schedule_days[$dayCode] ?? null;
                                            $testCount = is_string($mark) ? substr_count($mark, 'O') : 0;
                                        @endphp
                                        <td class="py-1.5 px-2 text-center">
                                            @if($mark)
                                                <span class="inline-flex items-center justify-center min-w-[24px] h-6 px-1.5 rounded-full bg-white border-2 border-[#4e73df] text-[#4e73df] font-mono text-[10px] font-extrabold"
                                                      title="Jadwal {{ $days[$dayCode] }}: {{ $testCount }}x pengujian ({{ $mark }})">{{ $mark }}</span>
                                            @else
                                                <span class="text-slate-300">·</span>
                                            @endif
                                        </td>
                                    @endforeach
                                    <td class="py-1.5 px-3 text-right font-mono text-slate-600">
                                        @if($schedule->min_value !== null || $schedule->max_value !== null)
                                            {{ $schedule->min_value ?? '-' }} – {{ $schedule->max_value ?? '-' }} {{ $schedule->unit }}
                                        @else
                                            —
                                        @endif
                                    </td>
                                    <td class="py-1.5 px-3 text-slate-500">{{ $schedule->notes ?? '' }}</td>
                                </tr>
                            @endforeach
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    @endforeach
</div>

@push('scripts')
<script>
    document.addEventListener('DOMContentLoaded', () => {
        lucide.createIcons();
    });
</script>
@endpush
@endsection
