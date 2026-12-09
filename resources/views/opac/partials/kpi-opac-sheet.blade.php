@php
    $rows = $report['rows'];
    $totalSubRows = max(4, $rows->count() * 4);
    $fmt = fn (?float $v) => $v === null ? '' : rtrim(rtrim(number_format($v, 2, ',', '.'), '0'), ',');
    $opacDocId = $selectedYear.':'.($selectedUnitKey ?: ('div:'.($selectedDivisionId ?: 'all')));
    $opacDocLabel = "OPAC {$selectedYear} — {$scopeLabel}";
    $opacSigs = app(\App\Services\DigitalSignatureService::class)->forDocument('opac', $opacDocId);
@endphp

<div class="bg-white border border-slate-700 p-2 text-[10px] text-slate-900">
    {{-- Header Form 5.6-1D --}}
    <table class="w-full border-collapse table-fixed mb-1">
        <colgroup>
            <col style="width: 7%">
            <col style="width: 29%">
            <col style="width: 18%">
            <col style="width: 11.5%">
            <col style="width: 11.5%">
            <col style="width: 11.5%">
            <col style="width: 11.5%">
        </colgroup>
        <tr>
            <td rowspan="3" class="border border-slate-700 text-center font-extrabold text-[#1d4ed8] p-1">
                EPINDO
                <div class="text-[7px] font-normal text-slate-500">ISO 9001 &amp; 14001</div>
            </td>
            <td rowspan="3" class="border border-slate-700 text-center font-extrabold text-sm tracking-wide">
                OBJECT PLAN ACTIVITY {{ $selectedYear }}
            </td>
            <td class="border border-slate-700 px-1.5 py-0.5 text-[8.5px]"><b>Rev :</b> {{ $plan->revision }} · <b>Hal :</b> {{ $plan->page_label }}</td>
            <td class="border border-slate-700 text-center font-bold py-0.5">Diketahui</td>
            <td class="border border-slate-700 text-center font-bold py-0.5">Disetujui</td>
            <td class="border border-slate-700 text-center font-bold py-0.5">Diperiksa</td>
            <td class="border border-slate-700 text-center font-bold py-0.5">Dibuat</td>
        </tr>
        <tr>
            <td class="border border-slate-700 px-1.5 py-0.5 text-[8.5px]"><b>Per :</b> Januari s.d. Desember {{ $selectedYear }}</td>
            @foreach(['diketahui' => 'Diketahui', 'disetujui' => 'Disetujui', 'diperiksa' => 'Diperiksa', 'dibuat' => 'Dibuat'] as $sKey => $sLbl)
                @php $sig = $opacSigs->get($sKey); @endphp
                <td class="border border-slate-700 h-9 text-center align-middle p-0.5">
                    @if($sig)
                        @if($sig->signature_image)
                            <img src="{{ $sig->signature_image }}" alt="TTD" class="h-6 mx-auto object-contain">
                        @endif
                        <a href="{{ route('signatures.verify', $sig->signature_hash) }}" target="_blank" class="block text-[6.5px] font-mono text-emerald-700 font-bold">#{{ $sig->shortHash() }}</a>
                    @elseif(auth()->check())
                        <button type="button" onclick="window.openDigitalSignModal('opac', @js($opacDocId), @js($opacDocLabel), @js($sKey), @js($sLbl))" class="no-print px-1.5 py-0.5 rounded bg-blue-50 hover:bg-blue-100 text-[#4e73df] border border-blue-200 text-[7.5px] font-bold">✍ TTD</button>
                    @endif
                </td>
            @endforeach
        </tr>
        <tr>
            <td class="border border-slate-700 px-1.5 py-0.5 text-[8.5px]"><b>Bagian :</b> {{ $scopeLabel }}</td>
            @foreach(['diketahui', 'disetujui', 'diperiksa', 'dibuat'] as $sKey)
                @php $sig = $opacSigs->get($sKey); @endphp
                <td class="border border-slate-700 text-center text-[8px] py-0.5">
                    <b>{{ $sig?->signer_name ?? $signatories[$sKey]['name'] }}</b><br>
                    <span class="text-slate-500">{{ $sig?->signer_title ?? $signatories[$sKey]['title'] }}</span>
                </td>
            @endforeach
        </tr>
    </table>

    {{-- Visi Banner --}}
    <div class="border border-slate-700 bg-[#c4d79b] text-center font-extrabold py-1 text-[10.5px] mb-0.5">
        VISI : {{ $plan->vision }}
    </div>

    {{-- Matriks OPAC sesuai KPI Bagian --}}
    <table class="w-full border-collapse table-fixed">
        <colgroup>
            <col style="width: 13.5%">
            <col style="width: 17%">
            <col style="width: 4.5%">
            <col style="width: 4.5%">
            <col style="width: 4.5%">
            <col style="width: 5%">
            @for($m = 1; $m <= 12; $m++)
                <col style="width: 4.25%">
            @endfor
        </colgroup>
        <thead>
            <tr class="bg-[#c4d79b] font-bold text-center">
                <th rowspan="2" class="border border-slate-700 p-1">POLICY / CONDITION / CHALLENGE</th>
                <th rowspan="2" class="border border-slate-700 p-1">THEME (TARGET KPI BAGIAN)</th>
                <th rowspan="2" class="border border-slate-700 p-1">BOBOT</th>
                <th colspan="2" class="border border-slate-700 p-1">LEVEL ACHIEVEMENT</th>
                <th rowspan="2" class="border border-slate-700 p-1">Target /<br>Actual</th>
                <th colspan="12" class="border border-slate-700 p-1">SCHEDULE (MONTH)</th>
            </tr>
            <tr class="bg-[#fff2cc] font-bold text-center">
                <th class="border border-slate-700 py-0.5">{{ $selectedYear - 1 }}</th>
                <th class="border border-slate-700 py-0.5">{{ $selectedYear }}</th>
                @for($m = 1; $m <= 12; $m++)
                    <th class="border border-slate-700 py-0.5">{{ $m }}</th>
                @endfor
            </tr>
        </thead>
        <tbody>
            @if($rows->isNotEmpty())
                <tr class="bg-[#e2efda]">
                    <td colspan="2" class="border border-slate-700 px-2 py-1 font-extrabold text-slate-900">NILAI TOTAL</td>
                    <td class="border border-slate-700 text-center font-mono font-extrabold text-slate-900">{{ $fmt($report['total_weight'] ?? 0) }}%</td>
                    <td class="border border-slate-700 text-center font-mono"></td>
                    <td class="border border-slate-700 text-center font-mono font-extrabold text-[#1d4ed8]">{{ $fmt($report['avg_total_score'] ?? null) }}</td>
                    <td class="border border-slate-700 text-center font-bold text-[8.5px] text-slate-800">Nilai Total</td>
                    @for($m = 1; $m <= 12; $m++)
                        <td class="border border-slate-700 text-right font-mono font-extrabold px-1 py-1 text-[#1d4ed8]">
                            {{ $fmt($report['monthly_total_scores'][$m] ?? null) }}
                        </td>
                    @endfor
                </tr>
            @endif
            @forelse($rows as $i => $row)
                @php $k = $row['kpi']; @endphp
                <tr class="bg-[#fff2cc]">
                    @if($i === 0)
                        <td rowspan="{{ $totalSubRows }}" class="border border-slate-700 bg-white align-top p-1.5 text-[8.5px] leading-snug">
                            <div class="bg-[#c4d79b] font-bold text-center py-0.5 mb-1 border border-slate-400">POLICY</div>
                            <div class="whitespace-pre-line mb-2">{{ $headerTexts['policy'] ?? $plan->policy_text }}</div>
                            <div class="bg-[#c4d79b] font-bold text-center py-0.5 mb-1 border border-slate-400">CURRENT CONDITION</div>
                            <div class="whitespace-pre-line mb-2">{{ $headerTexts['condition'] ?? $plan->current_condition_text }}</div>
                            <div class="bg-[#c4d79b] font-bold text-center py-0.5 mb-1 border border-slate-400">CHALLENGE</div>
                            <div class="whitespace-pre-line">{{ $headerTexts['challenge'] ?? $plan->challenge_text }}</div>
                        </td>
                    @endif
                    <td rowspan="4" class="border border-slate-700 bg-white px-1.5 py-1 align-middle">
                        <div class="font-bold text-slate-900 leading-tight">{{ $i + 1 }}. {{ $k->name }}</div>
                        <div class="text-[8px] text-slate-500 mt-0.5 flex items-center justify-between gap-1">
                            <span>[{{ $k->code }}] {{ $k->unit }}</span>
                            <span class="px-1 rounded {{ $row['source_mode'] === 'erp' ? 'bg-blue-50 text-blue-700' : 'bg-amber-50 text-amber-700' }} font-semibold">
                                {{ $row['source_mode'] === 'erp' ? 'ERP' : 'Manual' }}
                            </span>
                        </div>
                    </td>
                    <td rowspan="4" class="border border-slate-700 bg-white text-center font-mono font-bold text-[9px] align-middle">{{ $fmt($row['weight'] ?? (float) $k->weight) }}%</td>
                    <td rowspan="4" class="border border-slate-700 bg-white text-center font-mono text-[9px] align-middle">{{ $fmt($row['prev_year_val']) }}</td>
                    <td rowspan="4" class="border border-slate-700 bg-white text-center font-mono font-bold text-[9px] align-middle">{{ $fmt($row['curr_year_val']) }}</td>
                    <td class="border border-slate-700 text-center font-bold py-0.5">Target</td>
                    @for($m = 1; $m <= 12; $m++)
                        <td class="border border-slate-700 text-right font-mono px-1 py-0.5">{{ $fmt($row['months'][$m]['target']) }}</td>
                    @endfor
                </tr>
                <tr class="bg-white">
                    <td class="border border-slate-700 text-center text-slate-500 py-0.5">Actual</td>
                    @for($m = 1; $m <= 12; $m++)
                        @php $c = $row['months'][$m]; @endphp
                        <td class="border border-slate-700 text-right font-mono px-1 py-0.5 {{ $c['miss'] ? 'text-rose-600 font-bold' : ($c['from_erp'] ? 'text-slate-900' : 'text-indigo-700') }}"
                            title="{{ $c['from_erp'] ? 'Otomatis dari ERP' : 'Input / Upload Manual' }}">
                            {{ $fmt($c['actual']) }}
                        </td>
                    @endfor
                </tr>
                <tr class="bg-slate-50">
                    <td class="border border-slate-700 text-center text-[8.5px] font-semibold text-slate-600 py-0.5">Ach (%)</td>
                    @for($m = 1; $m <= 12; $m++)
                        @php $achPct = $row['months'][$m]['achievement_pct'] ?? null; @endphp
                        <td class="border border-slate-700 text-right font-mono text-[9px] px-1 py-0.5 {{ $achPct !== null && $achPct < 100 ? 'text-amber-700' : 'text-emerald-700 font-semibold' }}">
                            {{ $achPct !== null ? $fmt($achPct).'%' : '' }}
                        </td>
                    @endfor
                </tr>
                <tr class="bg-blue-50/40">
                    <td class="border border-slate-700 text-center text-[8.5px] font-bold text-[#1d4ed8] py-0.5">Nilai</td>
                    @for($m = 1; $m <= 12; $m++)
                        @php $sc = $row['months'][$m]['score'] ?? null; @endphp
                        <td class="border border-slate-700 text-right font-mono text-[9px] font-bold px-1 py-0.5 text-[#1d4ed8]">
                            {{ $fmt($sc) }}
                        </td>
                    @endfor
                </tr>
            @empty
                <tr>
                    <td colspan="18" class="border border-slate-700 py-8 text-center text-slate-400">
                        Belum ada KPI aktif untuk bagian ini.
                    </td>
                </tr>
            @endforelse
        </tbody>
    </table>
</div>
