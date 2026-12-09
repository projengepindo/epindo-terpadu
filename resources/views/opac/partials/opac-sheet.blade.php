@php
    $isPdf = $isPdf ?? false;
    $canEdit = ($canEdit ?? false) && ! $isPdf;
    $items = $plan->items->values();

    // Split left narrative column spans dynamically across the table rows
    $totalSubRows = $items->count() * 2 + $items->filter(fn ($i) => ! empty($i->sub_note))->count();
    $prodRows = $items->where('section_code', 'productivity')->count() * 2;
    $ngRows = $items->where('section_code', 'ng_internal')->count() * 2;
    $restRows = max(2, $totalSubRows - $prodRows - $ngRows);
@endphp

<div class="opac-sheet" style="background: #ffffff; color: #000000; font-family: Arial, Helvetica, sans-serif; font-size: {{ $isPdf ? '8px' : '10px' }};">
    {{-- TOP FORM HEADER (Exact Form 5.6-1D Layout) --}}
    <table class="opac-table" style="width: 100%; border-collapse: collapse; border: 1.5px solid #000;">
        <tr>
            {{-- Logo + Main Title --}}
            <td rowspan="3" style="width: 39%; border: 1px solid #000; padding: 4px 8px; vertical-align: middle;">
                <table style="width: 100%; border: none; border-collapse: collapse;">
                    <tr>
                        <td style="width: 58px; border: none; text-align: center; vertical-align: middle; padding: 0;">
                            <img src="{{ $isPdf ? 'data:image/png;base64,'.base64_encode(file_get_contents(public_path('images/epindo-logo.png'))) : asset('images/epindo-logo.png') }}" alt="EPINDO" style="width: 34px; height: auto; display: block; margin: 0 auto;">
                            <div style="font-weight: 800; font-size: {{ $isPdf ? '6.5px' : '7.5px' }}; color: #1e3a8a; line-height: 1.1;">EPINDO</div>
                            <div style="font-size: {{ $isPdf ? '6px' : '7px' }}; font-weight: bold; color: #1d4ed8;">ISO 9001&amp;14001</div>
                        </td>
                        <td style="border: none; text-align: center; vertical-align: middle; padding: 0 4px;">
                            <div style="font-size: {{ $isPdf ? '14px' : '18px' }}; font-weight: 900; letter-spacing: 0.3px; color: #000;">
                                OBJECT PLAN ACTIVITY {{ $plan->year }}
                            </div>
                        </td>
                    </tr>
                </table>
            </td>

            {{-- Metadata Box --}}
            <td style="width: 15%; border: 1px solid #000; padding: 2px 5px; font-weight: 600;">Rev : {{ $plan->revision }}</td>
            <td style="width: 11.5%; border: 1px solid #000; text-align: center; font-weight: bold; padding: 2px;">Diketahui</td>
            <td style="width: 11.5%; border: 1px solid #000; text-align: center; font-weight: bold; padding: 2px;">Disetujui</td>
            <td style="width: 11.5%; border: 1px solid #000; text-align: center; font-weight: bold; padding: 2px;">Diperiksa</td>
            <td style="width: 11.5%; border: 1px solid #000; text-align: center; font-weight: bold; padding: 2px;">Dibuat</td>
        </tr>
        <tr>
            <td style="border: 1px solid #000; padding: 2px 5px;">
                <div>Per : {{ $plan->period_label }}</div>
                <div>Divi : {{ $plan->division }}</div>
            </td>
            <td style="border: 1px solid #000; height: {{ $isPdf ? '26px' : '34px' }};"></td>
            <td style="border: 1px solid #000;"></td>
            <td style="border: 1px solid #000;"></td>
            <td style="border: 1px solid #000;"></td>
        </tr>
        <tr>
            <td style="border: 1px solid #000; padding: 2px 5px;">Hal. : {{ $plan->page_label }}</td>
            <td style="border: 1px solid #000; text-align: center; padding: 2px; font-size: {{ $isPdf ? '7.5px' : '9px' }};">
                <div style="font-weight: bold;">{{ $plan->diketahui_name }}</div>
                <div style="border-top: 1px solid #000; margin-top: 1px; padding-top: 1px;">{{ $plan->diketahui_title }}</div>
            </td>
            <td style="border: 1px solid #000; text-align: center; padding: 2px; font-size: {{ $isPdf ? '7.5px' : '9px' }};">
                <div style="font-weight: bold;">{{ $plan->disetujui_name }}</div>
                <div style="border-top: 1px solid #000; margin-top: 1px; padding-top: 1px;">{{ $plan->disetujui_title }}</div>
            </td>
            <td style="border: 1px solid #000; text-align: center; padding: 2px; font-size: {{ $isPdf ? '7.5px' : '9px' }};">
                <div style="font-weight: bold;">{{ $plan->diperiksa_name }}</div>
                <div style="border-top: 1px solid #000; margin-top: 1px; padding-top: 1px;">{{ $plan->diperiksa_title }}</div>
            </td>
            <td style="border: 1px solid #000; text-align: center; padding: 2px; font-size: {{ $isPdf ? '7.5px' : '9px' }};">
                <div style="font-weight: bold;">{{ $plan->dibuat_name }}</div>
                <div style="border-top: 1px solid #000; margin-top: 1px; padding-top: 1px;">{{ $plan->dibuat_title }}</div>
            </td>
        </tr>
        <tr>
            <td colspan="6" style="border: 1px solid #000; text-align: center; font-weight: 800; padding: 3px; font-size: {{ $isPdf ? '8.5px' : '10.5px' }}; background: #ffffff;">
                VISI : {{ $plan->vision }}
            </td>
        </tr>
    </table>

    {{-- MAIN OPAC MATRIX TABLE --}}
    <table class="opac-table" style="width: 100%; border-collapse: collapse; border: 1.5px solid #000; border-top: none;">
        <thead>
            <tr style="background-color: #c4d79b; font-weight: bold; text-align: center;">
                <th rowspan="2" style="width: 17%; border: 1px solid #000; padding: 3px; vertical-align: middle;">POLICY</th>
                <th rowspan="2" style="width: 19%; border: 1px solid #000; padding: 3px; vertical-align: middle;">THEME</th>
                <th colspan="2" style="width: 9%; border: 1px solid #000; padding: 2px;">LEVEL<br>ACHIEVEMENT</th>
                <th rowspan="2" style="width: 6%; border: 1px solid #000; padding: 2px; vertical-align: middle;">Target /<br>Actual</th>
                <th colspan="12" style="border: 1px solid #000; padding: 2px;">SCHEDULE (MONTH)</th>
                @if($canEdit)
                    <th rowspan="2" class="no-print" style="width: 42px; border: 1px solid #000; padding: 2px; vertical-align: middle;">Edit</th>
                @endif
            </tr>
            <tr style="background-color: #c4d79b; font-weight: bold; text-align: center;">
                <th style="border: 1px solid #000; padding: 2px; width: 4.5%;">{{ $plan->year - 1 }}</th>
                <th style="border: 1px solid #000; padding: 2px; width: 4.5%;">{{ $plan->year }}</th>
                @for($m = 1; $m <= 12; $m++)
                    <th style="border: 1px solid #000; padding: 2px; width: 4%;">{{ $m }}</th>
                @endfor
            </tr>
        </thead>
        <tbody>
            @php
                $printedPolicy = false;
                $printedCondition = false;
                $printedChallenge = false;
            @endphp

            @foreach($items as $item)
                @php
                    $isYellow = $item->is_header_row;
                    $bgStyle = $isYellow ? 'background-color: #ffff00; font-weight: bold;' : 'background-color: #ffffff;';
                    $itemEditPayload = $canEdit ? [
                        'actionUrl' => route('opac.items.update', [$plan, $item]),
                        'theme' => $item->theme,
                        'unitType' => $item->unit_type,
                        'direction' => $item->direction,
                        'prevYear' => $item->prev_year_achievement,
                        'targetYear' => $item->target_year_achievement,
                        'targetExtra' => $item->target_year_extra,
                        'subNote' => $item->sub_note ?? '',
                        'targets' => $item->monthly_targets ?? [],
                        'actuals' => $item->monthly_actuals ?? [],
                    ] : null;
                @endphp

                {{-- ROW A: TARGET --}}
                <tr>
                    {{-- Left Narrative Column --}}
                    @if(!$printedPolicy && $item->section_code === 'productivity')
                        @php $printedPolicy = true; @endphp
                        <td rowspan="{{ $prodRows }}" style="border: 1px solid #000; padding: 6px; vertical-align: middle; background: #f3f4f6;">
                            <div style="border: 1px solid #475569; border-radius: 10px; padding: 6px; background: #f8fafc; font-weight: bold; line-height: 1.35; white-space: pre-line; font-size: {{ $isPdf ? '7px' : '9px' }};">{{ $plan->policy_text }}</div>
                        </td>
                    @elseif(!$printedCondition && $item->section_code === 'ng_internal')
                        @php $printedCondition = true; @endphp
                        <td rowspan="{{ $ngRows }}" style="border: 1px solid #000; padding: 0; vertical-align: top; background: #f3f4f6;">
                            <div style="background-color: #c4d79b; border-bottom: 1px solid #000; text-align: center; font-weight: 800; padding: 3px; font-size: {{ $isPdf ? '7.5px' : '9.5px' }};">CURRENT CONDITION</div>
                            <div style="padding: 6px;">
                                <div style="border: 1px solid #475569; border-radius: 10px; padding: 6px; background: #f8fafc; font-weight: bold; line-height: 1.35; white-space: pre-line; font-size: {{ $isPdf ? '7px' : '9px' }};">{{ $plan->current_condition_text }}</div>
                            </div>
                        </td>
                    @elseif(!$printedChallenge && !in_array($item->section_code, ['productivity', 'ng_internal'], true))
                        @php $printedChallenge = true; @endphp
                        <td rowspan="{{ $restRows }}" style="border: 1px solid #000; padding: 0; vertical-align: top; background: #f3f4f6;">
                            <div style="background-color: #c4d79b; border-bottom: 1px solid #000; text-align: center; font-weight: 800; padding: 3px; font-size: {{ $isPdf ? '7.5px' : '9.5px' }};">CHALLENGE</div>
                            <div style="padding: 6px;">
                                <div style="border: 1px solid #475569; border-radius: 10px; padding: 6px; background: #f8fafc; font-weight: bold; line-height: 1.35; white-space: pre-line; font-size: {{ $isPdf ? '7px' : '9px' }};">{{ $plan->challenge_text }}</div>
                            </div>
                        </td>
                    @endif

                    {{-- Theme --}}
                    <td rowspan="2" style="border: 1px solid #000; padding: 2px 5px; vertical-align: middle; {{ $bgStyle }} {{ $isYellow ? 'text-align: left;' : 'text-align: center;' }}">
                        {{ $item->theme }}
                    </td>

                    {{-- Level Achievement 2025 & 2026 --}}
                    <td rowspan="2" style="border: 1px solid #000; padding: 2px 3px; text-align: center; vertical-align: middle; {{ $bgStyle }}">
                        {{ $item->formatValue($item->prev_year_achievement) }}
                    </td>
                    <td rowspan="2" style="border: 1px solid #000; padding: 2px 3px; text-align: center; vertical-align: middle; {{ $bgStyle }}">
                        <div>{{ $item->formatValue($item->target_year_achievement) }}</div>
                        @if($item->target_year_extra !== null)
                            <div style="border-top: 1px dashed #64748b; margin-top: 1px; font-size: {{ $isPdf ? '7px' : '8.5px' }};">{{ number_format($item->target_year_extra, 0, ',', '.') }}</div>
                        @endif
                    </td>

                    {{-- Target label --}}
                    <td style="border: 1px solid #000; border-bottom: 1px dotted #94a3b8; padding: 1.5px 3px; text-align: center; {{ $bgStyle }} font-weight: bold;">Target</td>

                    {{-- Monthly Targets 1..12 --}}
                    @for($m = 1; $m <= 12; $m++)
                        <td style="border: 1px solid #000; border-bottom: 1px dotted #94a3b8; padding: 1.5px 2px; text-align: right; {{ $bgStyle }} font-weight: bold;">
                            {{ $item->formatValue($item->targetForMonth($m)) }}
                        </td>
                    @endfor

                    @if($canEdit)
                        <td rowspan="2" class="no-print" style="border: 1px solid #000; text-align: center; vertical-align: middle; background: #f8fafc;">
                            <button type="button" onclick="openOpacItemModal({{ \Illuminate\Support\Js::from($itemEditPayload) }})" class="px-1.5 py-1 bg-[#4e73df] hover:bg-[#2e59d9] text-white rounded text-[9px] font-bold">
                                Edit
                            </button>
                        </td>
                    @endif
                </tr>

                {{-- ROW B: ACTUAL --}}
                <tr>
                    <td style="border: 1px solid #000; border-top: none; padding: 1.5px 3px; text-align: center; {{ $bgStyle }}">Actual</td>
                    @for($m = 1; $m <= 12; $m++)
                        @php
                            $isAlert = $item->isAlertMonth($m);
                            $colorStyle = $isAlert ? 'color: #dc2626; font-weight: 800;' : 'color: #000000;';
                        @endphp
                        <td style="border: 1px solid #000; border-top: none; padding: 1.5px 2px; text-align: right; {{ $bgStyle }} {{ $colorStyle }}">
                            {{ $item->formatValue($item->actualForMonth($m)) }}
                        </td>
                    @endfor
                </tr>

                {{-- OPTIONAL SUB-NOTE ROW (e.g. HOW TO ACHIEVE, 5S Note, Safety Note) --}}
                @if(!empty($item->sub_note))
                    <tr>
                        <td colspan="{{ $canEdit ? 17 : 16 }}" style="border: 1px solid #000; padding: 2px 6px; background: #ffffff; font-size: {{ $isPdf ? '7px' : '8.5px' }}; font-weight: 600; white-space: pre-line;">{{ $item->sub_note }}</td>
                    </tr>
                @endif
            @endforeach
        </tbody>
    </table>

    {{-- BOTTOM FORM FOOTER --}}
    <table style="width: 100%; border: none; margin-top: 3px; font-size: {{ $isPdf ? '7.5px' : '9.5px' }}; font-weight: bold; color: #1e3a8a;">
        <tr>
            <td style="border: none; padding: 0;">{{ $plan->form_code }}</td>
            <td style="border: none; padding: 0; text-align: right;">PT. Elektroplating Superindo</td>
        </tr>
    </table>
</div>
