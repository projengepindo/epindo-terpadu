@extends('layouts.erp')

@php
    $schedule = $schedule ?? null;
    $programCode = $schedule?->program?->code ?? 'sst';
    $result = $schedule?->result;

    $pageTitle = match ($programCode) {
        'cass' => 'Cetak Laporan CASS Test — EPINDO',
        'thickness' => 'Cetak Laporan Thickness Test — EPINDO',
        default => 'Cetak Laporan SST — EPINDO',
    };

    $form = match ($programCode) {
        'cass' => $cassForm ?? [],
        'thickness' => $thicknessForm ?? [],
        default => $sstForm ?? [],
    };

    $testNo = $form['test_no'] ?? ($schedule?->document_no ?: ($schedule?->id ? sprintf('%03d/PQA/%s/%s', $schedule->id, date('m'), date('Y')) : '-'));
    $customer = !empty($form['customer_name']) ? $form['customer_name'] : '-';
    $partName = !empty($form['part_name']) ? $form['part_name'] : ($schedule?->part_name ?? '-');
    $partNo = !empty($form['part_no']) ? $form['part_no'] : ($schedule?->part_id ?? '-');
    $platingSpec = !empty($form['plating_spec']) ? $form['plating_spec'] : '-';
    $platingDate = !empty($form['plating_date'])
        ? \Carbon\Carbon::parse($form['plating_date'])->format('d F Y')
        : ($schedule?->test_date ? $schedule->test_date->format('d F Y') : '-');

    $fjRaw = strtoupper(trim((string) ($form['final_judgement'] ?? '')));
    if ($fjRaw === '' && $result?->verdict === 'pass') {
        $fjRaw = 'OK';
    } elseif ($fjRaw === '' && $result?->verdict === 'fail') {
        $fjRaw = 'NG';
    }
    $finalJudgeText = match ($fjRaw) {
        'OK' => 'PASSED (OK)',
        'NG' => 'NG / FAIL',
        default => 'IN PROGRESS',
    };
    $stampStyle = match ($fjRaw) {
        'OK' => 'border-color:#065f46;color:#065f46;',
        'NG' => 'border-color:#dc2626;color:#dc2626;',
        default => 'border-color:#b45309;color:#b45309;',
    };

    $img1Url = $result?->illustration_72h_path ? \Illuminate\Support\Facades\Storage::url($result->illustration_72h_path) : null;
    $img2Url = $result?->illustration_240h_path ? \Illuminate\Support\Facades\Storage::url($result->illustration_240h_path) : null;
    $commentText = trim((string) ($form['comment'] ?? ($result?->notes ?? '')));
    $approvedName = $schedule?->approvedBy?->name ?? '';
    $reportedName = $schedule?->executedBy?->name ?? '';
@endphp

@section('title', $pageTitle)

@section('content')
<style>
    @page {
        size: A4 portrait;
        margin: 12mm 10mm 12mm 10mm;
    }
    @media print {
        .no-print { display: none !important; }
    }
    .qa-report {
        font-family: 'Arial', 'Helvetica', sans-serif;
        font-size: 11px;
        color: #000;
        background: #fff;
        padding: 12px;
    }
    .qa-report table { border-collapse: collapse; width: 100%; }
    .qa-report td, .qa-report th { border: 1px solid #334155; padding: 3px 5px; vertical-align: middle; text-align: center; }
    .qa-report .text-left { text-align: left; }
    .qa-report .text-right { text-align: right; }
    .qa-report .navy-bar { background: #1F3864; color: #fff; font-weight: bold; letter-spacing: 0.5px; }
    .qa-report .sub-bar { background: #D9E1F2; color: #0f172a; font-weight: bold; }
    .qa-report .lbl-cell { background: #F2F5FA; color: #0f172a; font-weight: bold; text-align: left; }
    .qa-report .judge-bg { background: #E2EFDA; }
    .qa-report .photo-box { border: 1px solid #94a3b8; padding: 4px; text-align: center; margin: 4px 0; }
    .qa-report .photo-box img { max-width: 100%; max-height: 95px; display: block; margin: 0 auto; }
    .qa-report .photo-caption { font-size: 9px; font-weight: bold; margin-top: 3px; }
    .qa-report .passed-stamp {
        border: 3px solid #065f46;
        border-radius: 30px;
        padding: 8px 12px;
        font-size: 16px;
        font-weight: bold;
        text-transform: uppercase;
        letter-spacing: 1.5px;
        display: inline-block;
        margin-top: 6px;
    }
</style>

<div class="qa-report no-print" style="padding-bottom:0;">
    <button onclick="window.print()" class="btn-epindo-green rounded-lg px-4 py-2 text-white font-bold inline-flex items-center gap-1.5">
        <i data-lucide="printer" class="w-4 h-4"></i> Cetak Laporan {{ strtoupper($programCode) }}
    </button>
</div>

<div class="qa-report">
    @if($programCode === 'thickness')
        @php
            $tSamples = $form['samples'] ?? [];
        @endphp
        <table style="border:2px solid #1F3864;">
            <tr style="background:#F2F5FA;">
                <td colspan="2" rowspan="4" style="width:90px;">
                    <div style="font-weight:bold; font-size:13px; color:#1F3864; letter-spacing:1px;">EPINDO</div>
                    <div style="font-size:9px; font-weight:bold;">ISO 9001</div>
                </td>
                <td colspan="10" style="font-weight:bold; font-size:14px; border-bottom:none;">PT. ELEKTROPLATING SUPERINDO</td>
            </tr>
            <tr style="background:#F2F5FA;">
                <td colspan="10" style="font-size:10px; border-top:none; border-bottom:none;">Jl. Karet III Blok H No. 24, Komp. Batik Village Lippo Cikarang</td>
            </tr>
            <tr style="background:#F2F5FA;">
                <td colspan="10" style="font-size:10px; border-top:none; border-bottom:none;">Telp. (62-21) 8990 0915-16, Fax. (62-21) 897 2040</td>
            </tr>
            <tr style="background:#F2F5FA;">
                <td colspan="10" style="font-size:10px; border-top:none;">E-mail : qa@epindo.co.id</td>
            </tr>
            <tr>
                <td colspan="12" style="font-weight:bold; font-size:14px; border-bottom:none; padding-top:6px;">COATING THICKNESS TEST REPORT</td>
            </tr>
            <tr>
                <td colspan="12" style="font-weight:bold; font-size:11px; border-top:none; padding-bottom:6px;">(THICKNESS TEST REPORT — REF : JIS H 8501)</td>
            </tr>
            <tr>
                <td colspan="12" class="navy-bar text-left">DESCRIPTION</td>
            </tr>
            <tr>
                <td colspan="2" class="lbl-cell">Test No.</td>
                <td colspan="4" class="text-left">{{ $testNo }}</td>
                <td colspan="2" class="lbl-cell">Plating Date</td>
                <td colspan="4" class="text-left">{{ $platingDate }}</td>
            </tr>
            <tr>
                <td colspan="2" class="lbl-cell">Customer Name</td>
                <td colspan="4" class="text-left">{{ $customer }}</td>
                <td colspan="2" class="lbl-cell">Line / Shift</td>
                <td colspan="4" class="text-left">{{ $schedule?->line_code ?? '-' }} · {{ $form['shift'] ?? '-' }}</td>
            </tr>
            <tr>
                <td colspan="2" class="lbl-cell">Part Name</td>
                <td colspan="4" class="text-left">{{ $partName }}</td>
                <td colspan="2" class="lbl-cell">Alat Ukur</td>
                <td colspan="4" class="text-left">{{ $form['instrument_name'] ?? '-' }}</td>
            </tr>
            <tr>
                <td colspan="2" class="lbl-cell">Part No</td>
                <td colspan="4" class="text-left">{{ $partNo }}</td>
                <td colspan="2" class="lbl-cell">Waktu Uji</td>
                <td colspan="4" class="text-left">{{ !empty($form['testing_time']) ? $form['testing_time'] : '-' }}</td>
            </tr>
            <tr>
                <td colspan="2" class="lbl-cell">Plating Spec</td>
                <td colspan="4" class="text-left">{{ $platingSpec }}</td>
                <td colspan="2" class="lbl-cell">Standar Min</td>
                <td colspan="4" class="text-left">{{ $form['thickness_standard'] ?? 'Min ≥ 8 µm' }}</td>
            </tr>
            <tr>
                <td colspan="4" class="sub-bar text-left">REF : JIS H 8501</td>
                <td colspan="8" class="navy-bar">THICKNESS MEASUREMENT RESULT (µm)</td>
            </tr>
            <tr class="sub-bar">
                <td>No.</td>
                <td colspan="3">LOKASI / TITIK UKUR</td>
                <td>Point 1</td>
                <td>Point 2</td>
                <td>Point 3</td>
                <td>Min</td>
                <td>Avg</td>
                <td>Max</td>
                <td colspan="2">Judgement</td>
            </tr>
            @for($rowNo = 1; $rowNo <= 5; $rowNo++)
                @php $sRow = $tSamples[$rowNo] ?? []; @endphp
                <tr>
                    <td><strong>{{ $rowNo }}</strong></td>
                    <td colspan="3" class="text-left">{{ $sRow['location'] ?? '-' }}</td>
                    <td>{{ $sRow['p1'] ?? '' }}</td>
                    <td>{{ $sRow['p2'] ?? '' }}</td>
                    <td>{{ $sRow['p3'] ?? '' }}</td>
                    <td><strong>{{ isset($sRow['min']) && $sRow['min'] !== null ? number_format((float) $sRow['min'], 2) : '-' }}</strong></td>
                    <td>{{ isset($sRow['avg']) && $sRow['avg'] !== null ? number_format((float) $sRow['avg'], 2) : '-' }}</td>
                    <td>{{ isset($sRow['max']) && $sRow['max'] !== null ? number_format((float) $sRow['max'], 2) : '-' }}</td>
                    <td colspan="2"><strong>{{ $sRow['judgement'] ?: '-' }}</strong></td>
                </tr>
            @endfor
            <tr class="sub-bar">
                <td colspan="7" class="text-left">SUMMARY (ALL MEASURED POINTS)</td>
                <td>{{ isset($form['summary_min']) && $form['summary_min'] !== null ? number_format((float) $form['summary_min'], 2) : '-' }}</td>
                <td>{{ isset($form['summary_avg']) && $form['summary_avg'] !== null ? number_format((float) $form['summary_avg'], 2) : '-' }}</td>
                <td>{{ isset($form['summary_max']) && $form['summary_max'] !== null ? number_format((float) $form['summary_max'], 2) : '-' }}</td>
                <td colspan="2">{{ $finalJudgeText }}</td>
            </tr>
            <tr>
                <td colspan="9" class="navy-bar">ILLUSTRATION / FOTO TITIK PENGUKURAN</td>
                <td colspan="3" class="navy-bar">Final Judgement</td>
            </tr>
            <tr>
                <td colspan="9" style="padding:6px;">
                    <div class="photo-box">
                        @if($img1Url)
                            <img src="{{ $img1Url }}" alt="Thickness Point">
                        @else
                            <div style="height:75px; display:flex; align-items:center; justify-content:center; color:#64748b; font-size:9px;">[Foto Part &amp; Titik Pengukuran Ketebalan]</div>
                        @endif
                        <div class="photo-caption">FOTO PART &amp; TITIK UKUR THICKNESS</div>
                    </div>
                </td>
                <td colspan="3" class="judge-bg">
                    <div style="font-weight:bold; font-size:11px;">Final Judgement</div>
                    <div class="passed-stamp" style="{{ $stampStyle }}">{{ $finalJudgeText }}</div>
                </td>
            </tr>
            <tr class="sub-bar">
                <td colspan="6" class="text-left">Comment :</td>
                <td colspan="2">Disetujui</td>
                <td colspan="2">Diperiksa</td>
                <td colspan="2">Dilaporkan</td>
            </tr>
            <tr>
                <td colspan="6" rowspan="2" class="text-left" style="vertical-align:top; min-height:55px;">
                    {!! $commentText !== '' ? nl2br(e($commentText)) : '&nbsp;' !!}
                </td>
                <td colspan="2" style="height:44px;">{{ $approvedName }}</td>
                <td colspan="2" style="height:44px;"></td>
                <td colspan="2" style="height:44px;">{{ $reportedName }}</td>
            </tr>
            <tr style="background:#F2F5FA;">
                <td colspan="2" style="font-weight:bold; font-size:9px;">Ka. DIV QA</td>
                <td colspan="2" style="font-weight:bold; font-size:9px;">Ka. Dep QA/QC</td>
                <td colspan="2" style="font-weight:bold; font-size:9px;">staff qa</td>
            </tr>
            <tr>
                <td colspan="6" class="text-left" style="font-weight:bold; font-size:9px;">FES-PQA-0-012</td>
                <td colspan="6" class="text-right" style="font-weight:bold; font-size:9px;">PT. Elektroplating Superindo</td>
            </tr>
        </table>
    @else
        @php
            $isCass = $programCode === 'cass';
            $hours = $isCass ? [4, 8, 16, 24, 32, 48, 72, 96] : [24, 48, 72, 96, 120, 144, 168, 192, 216, 240];
            $testingCycle = !empty($form['testing_cycle']) ? $form['testing_cycle'] : ($isCass ? '16 Hrs' : '240 Hrs');
            $dateTimeIn = !empty($form['date_time_in']) ? $form['date_time_in'] : '-';
            $dateTimeOut = !empty($form['date_time_out']) ? $form['date_time_out'] : '-';
            $sv = $form['spec_values'] ?? [];
            $specItems = $isCass
                ? [
                    ['key' => 'chamber_temp', 'item' => 'Test Chamber Temp', 'standard' => '( 50 ± 2 )° C'],
                    ['key' => 'saturator_temp', 'item' => 'Air Saturator Temp', 'standard' => '( 63 ± 2 )° C'],
                    ['key' => 'spraying_qty', 'item' => 'Spraying Quantity', 'standard' => '(1,5 ± 0,5) ml/Hours'],
                    ['key' => 'mist_pressure', 'item' => 'Mist Pressure', 'standard' => '(0,8 - 1,1) kgf/cm2'],
                    ['key' => 'nacl_conc', 'item' => 'Conc. of NaCl', 'standard' => '50 ± 5 g/L (5 %)'],
                    ['key' => 'cucl2_conc', 'item' => 'Conc. of CuCl2·2H2O', 'standard' => '0,26 ± 0,02 g/L'],
                    ['key' => 'ph', 'item' => 'pH (Acetic Acid)', 'standard' => '3,1 - 3,3'],
                    ['key' => 'sample_position', 'item' => 'Sample Position (Vert. Inclination Angle)', 'standard' => '(20 ± 5 )°'],
                ]
                : [
                    ['key' => 'chamber_temp', 'item' => 'Test Chamber Temp', 'standard' => '( 35 ± 2 )° C'],
                    ['key' => 'saturator_temp', 'item' => 'Air Saturator Temp', 'standard' => '( 47 ± 2 )° C'],
                    ['key' => 'spraying_qty', 'item' => 'Spraying Quantity', 'standard' => '(1,5 ± 0,5) ml/Hours'],
                    ['key' => 'mist_pressure', 'item' => 'Mist Pressure', 'standard' => '(0,8 - 1,1) kgf/cm2'],
                    ['key' => 'nacl_conc', 'item' => 'Conc. of NaCl', 'standard' => '5 % ( w / v )'],
                    ['key' => 'specific_gravity', 'item' => 'Specific Gravity', 'standard' => '1,029 - 1,036 g/cc'],
                    ['key' => 'ph', 'item' => 'pH', 'standard' => '6,5 - 7,2'],
                    ['key' => 'sample_position', 'item' => 'Sample Position (Vert. Inclination Angle)', 'standard' => '(20 ± 5 )°'],
                ];
            $mon = $form['monitoring'] ?? [];
            $sj = $form['sample_judgements'] ?? [];
            $tv = $form['thickness_values'] ?? ['', '', ''];
            $tj = $form['thickness_judgement'] ?? '';
            $stdText = $isCass
                ? ($form['cass_standard_text'] ?? 'Standart CASS 16 Hrs No Blister, No Rust (Rating ≥ 9.5 JIS H 8502)')
                : ($form['sst_standard_text'] ?? 'Standart 72 Hrs No White Rust, 240 Hrs No Red Rust');
            $keyText = $isCass
                ? 'Judgement Key : O = No Defect, W = White Rust, R = Red Rust, B = Blister / Pitting'
                : 'Judgement Key : W = White Rust, R = Red Rust, O = No Rust';
            $thickStd = $form['thickness_standard'] ?? ($isCass ? 'Ni / Cr ≥ 15 µm' : 'Zn ≥ 8 µm');
            $docCode = $isCass ? 'FES-PQA-0-011' : 'FES-PQA-0-010';
            $remarkColSpan = $isCass ? 5 : 3;
            $monLeftSpan = $isCass ? 13 : 15;
            $monRightSpan = $isCass ? 5 : 3;
            $sampleJudgeSpan = $isCass ? 4 : 2;
        @endphp

        <table style="border:2px solid #1F3864;">
            {{-- COMPANY HEADER --}}
            <tr style="background:#F2F5FA;">
                <td colspan="2" rowspan="4" style="width:90px;">
                    <div style="font-weight:bold; font-size:13px; color:#1F3864; letter-spacing:1px;">EPINDO</div>
                    <div style="font-size:9px; font-weight:bold;">ISO 9001</div>
                </td>
                <td colspan="16" style="font-weight:bold; font-size:14px; border-bottom:none;">PT. ELEKTROPLATING SUPERINDO</td>
            </tr>
            <tr style="background:#F2F5FA;">
                <td colspan="16" style="font-size:10px; border-top:none; border-bottom:none;">Jl. Karet III Blok H No. 24, Komp. Batik Village Lippo Cikarang</td>
            </tr>
            <tr style="background:#F2F5FA;">
                <td colspan="16" style="font-size:10px; border-top:none; border-bottom:none;">Telp. (62-21) 8990 0915-16, Fax. (62-21) 897 2040</td>
            </tr>
            <tr style="background:#F2F5FA;">
                <td colspan="16" style="font-size:10px; border-top:none;">E-mail : qa@epindo.co.id</td>
            </tr>

            {{-- TITLE --}}
            <tr>
                <td colspan="18" style="font-weight:bold; font-size:14px; border-bottom:none; padding-top:6px;">
                    {{ $isCass ? 'CASS TEST REPORT' : 'SALT SPRAY TEST REPORT' }}
                </td>
            </tr>
            <tr>
                <td colspan="18" style="font-weight:bold; font-size:11px; border-top:none; padding-bottom:6px;">
                    {{ $isCass ? '(COPPER-ACCELERATED ACETIC ACID-SALT SPRAY TEST)' : '(SST REPORT)' }}
                </td>
            </tr>

            {{-- DESCRIPTION --}}
            <tr>
                <td colspan="18" class="navy-bar text-left">DESCRIPTION</td>
            </tr>
            <tr>
                <td colspan="3" class="lbl-cell">Test No.</td>
                <td colspan="6" class="text-left">{{ $testNo }}</td>
                <td colspan="3" class="lbl-cell">Plating Date</td>
                <td colspan="6" class="text-left">{{ $platingDate }}</td>
            </tr>
            <tr>
                <td colspan="3" class="lbl-cell">Customer Name</td>
                <td colspan="6" class="text-left">{{ $customer }}</td>
                <td colspan="3" class="lbl-cell">Testing Cycle</td>
                <td colspan="6" class="text-left">{{ $testingCycle }}</td>
            </tr>
            <tr>
                <td colspan="3" class="lbl-cell">Part Name</td>
                <td colspan="6" class="text-left">{{ $partName }}</td>
                <td colspan="3" class="lbl-cell">Date / Time In</td>
                <td colspan="6" class="text-left">{{ $dateTimeIn }}</td>
            </tr>
            <tr>
                <td colspan="3" class="lbl-cell">Part No</td>
                <td colspan="6" class="text-left">{{ $partNo }}</td>
                <td colspan="3" class="lbl-cell">Date / Time Out</td>
                <td colspan="6" class="text-left">{{ $dateTimeOut }}</td>
            </tr>
            <tr>
                <td colspan="3" class="lbl-cell">Plating Spec</td>
                <td colspan="6" class="text-left">{{ $platingSpec }}</td>
                <td colspan="3" class="lbl-cell">Line / Grup</td>
                <td colspan="6" class="text-left">{{ $schedule?->line_code ?? '-' }} {{ $schedule?->colorGroup ? '· '.$schedule->colorGroup->group_name : '' }}</td>
            </tr>

            {{-- TEST SPECIFICATION --}}
            <tr>
                <td colspan="5" class="sub-bar text-left">{{ $isCass ? 'REF : JIS H 8502 (CASS)' : 'REF : JIS Z 2371' }}</td>
                <td colspan="13" class="navy-bar">TEST SPECIFICATION</td>
            </tr>
            <tr class="sub-bar">
                <td colspan="3" rowspan="2">ITEM</td>
                <td colspan="2" rowspan="2">STANDARD</td>
                <td colspan="{{ count($hours) }}">HOURS</td>
                <td colspan="{{ $remarkColSpan }}" rowspan="2">REMARK</td>
            </tr>
            <tr class="sub-bar">
                @foreach($hours as $hr)
                    <td style="font-size:9px;">{{ $hr }}</td>
                @endforeach
            </tr>
            @foreach($specItems as $idx => $row)
                <tr style="background:{{ $idx % 2 === 1 ? '#F2F5FA' : '#FFFFFF' }};">
                    <td colspan="3" class="text-left" style="font-size:9.5px; font-weight:bold;">{{ $row['item'] }}</td>
                    <td colspan="2" style="font-size:9.5px; white-space:nowrap;">{{ $row['standard'] }}</td>
                    @foreach($hours as $hr)
                        <td style="font-size:9.5px;">{{ $sv[$row['key']][$hr] ?? '' }}</td>
                    @endforeach
                    <td colspan="{{ $remarkColSpan }}" class="text-left" style="font-size:9.5px;">{{ $sv[$row['key']]['remark'] ?? '' }}</td>
                </tr>
            @endforeach

            {{-- CONDITION MONITORING & THICKNESS TEST --}}
            <tr>
                <td colspan="{{ $monLeftSpan }}" class="navy-bar">TEST PIECES CONDITION MONITORING</td>
                <td colspan="{{ $monRightSpan }}" class="navy-bar">THICKNESS TEST</td>
            </tr>
            <tr class="sub-bar">
                <td rowspan="2" style="width:28px;">No.</td>
                <td colspan="{{ count($hours) }}">TEST RESULT</td>
                <td colspan="{{ $sampleJudgeSpan }}" rowspan="2" style="font-size:9.5px;">Judgement</td>
                <td colspan="2" rowspan="2" style="font-size:9px;">Thickness<br>Judgement</td>
                <td colspan="3" style="font-size:9.5px;">Test Result (µm)</td>
            </tr>
            <tr class="sub-bar">
                @foreach($hours as $hr)
                    <td style="font-size:9px;">{{ $hr }}</td>
                @endforeach
                <td style="font-size:9px;">1</td>
                <td style="font-size:9px;">2</td>
                <td style="font-size:9px;">3</td>
            </tr>
            @foreach([1, 2, 3] as $sampleNo)
                <tr>
                    <td><strong>{{ $sampleNo }}</strong></td>
                    @foreach($hours as $hr)
                        <td style="font-weight:bold;">{{ $mon[$sampleNo][$hr] ?? '' }}</td>
                    @endforeach
                    <td colspan="{{ $sampleJudgeSpan }}"><strong>{{ ($sj[$sampleNo] ?? '') !== '' ? $sj[$sampleNo] : '-' }}</strong></td>
                    @if($sampleNo === 1)
                        <td colspan="2" rowspan="3" class="judge-bg"><strong>{{ $tj !== '' ? $tj : '-' }}</strong></td>
                        <td rowspan="3">{{ $tv[0] ?? '' }}</td>
                        <td rowspan="3">{{ $tv[1] ?? '' }}</td>
                        <td rowspan="3">{{ $tv[2] ?? '' }}</td>
                    @endif
                </tr>
            @endforeach

            {{-- STANDARD & JUDGEMENT KEY --}}
            <tr style="background:#F2F5FA;">
                <td colspan="{{ $monLeftSpan }}" class="text-left" style="font-weight:bold; font-size:9.5px;">{{ $stdText }}</td>
                <td colspan="{{ $monRightSpan }}" rowspan="2" style="font-weight:bold;">
                    <div style="font-size:9px;">Standart</div>
                    <div style="font-size:11px;">{{ $thickStd }}</div>
                </td>
            </tr>
            <tr style="background:#F2F5FA;">
                <td colspan="{{ $monLeftSpan }}" class="text-left" style="font-weight:bold; font-size:9.5px;">{{ $keyText }}</td>
            </tr>

            {{-- ILLUSTRATION & FINAL JUDGEMENT --}}
            <tr>
                <td colspan="{{ $monLeftSpan }}" class="navy-bar">ILLUSTRATION</td>
                <td colspan="{{ $monRightSpan }}" class="navy-bar">Final Judgement</td>
            </tr>
            <tr>
                <td colspan="{{ $monLeftSpan }}" style="padding:6px;">
                    <div class="photo-box">
                        @if($img1Url)
                            <img src="{{ $img1Url }}" alt="Photo 1">
                        @else
                            <div style="height:70px; display:flex; align-items:center; justify-content:center; color:#64748b; font-size:9px;">
                                {{ $isCass ? '[Foto Part — Before / Mid CASS]' : '[Foto Part — 72 Jam SST]' }}
                            </div>
                        @endif
                        <div class="photo-caption">{{ $isCass ? 'PART BEFORE / MID CASS TEST' : 'PART AFTER SST 72 HOURS' }}</div>
                    </div>
                    <div class="photo-box">
                        @if($img2Url)
                            <img src="{{ $img2Url }}" alt="Photo 2">
                        @else
                            <div style="height:70px; display:flex; align-items:center; justify-content:center; color:#64748b; font-size:9px;">
                                {{ $isCass ? '[Foto Part — After CASS Final]' : '[Foto Part — 240 Jam SST]' }}
                            </div>
                        @endif
                        <div class="photo-caption">{{ $isCass ? 'PART AFTER CASS TEST (FINAL)' : 'PART AFTER SST 240 HOURS' }}</div>
                    </div>
                </td>
                <td colspan="{{ $monRightSpan }}" class="judge-bg">
                    <div style="font-weight:bold; font-size:11px;">Final Judgement</div>
                    <div class="passed-stamp" style="{{ $stampStyle }}">{{ $finalJudgeText }}</div>
                </td>
            </tr>

            {{-- COMMENT & SIGNATURES --}}
            <tr class="sub-bar">
                <td colspan="9" class="text-left">Comment :</td>
                <td colspan="3">Disetujui</td>
                <td colspan="3">Diperiksa</td>
                <td colspan="3">Dilaporkan</td>
            </tr>
            <tr>
                <td colspan="9" rowspan="2" class="text-left" style="vertical-align:top; min-height:55px;">
                    {!! $commentText !== '' ? nl2br(e($commentText)) : '&nbsp;' !!}
                </td>
                <td colspan="3" style="height:44px;">{{ $approvedName }}</td>
                <td colspan="3" style="height:44px;"></td>
                <td colspan="3" style="height:44px;">{{ $reportedName }}</td>
            </tr>
            <tr style="background:#F2F5FA;">
                <td colspan="3" style="font-weight:bold; font-size:9px;">Ka. DIV QA</td>
                <td colspan="3" style="font-weight:bold; font-size:9px;">Ka. Dep QA/QC</td>
                <td colspan="3" style="font-weight:bold; font-size:9px;">staff qa</td>
            </tr>

            {{-- FOOTER --}}
            <tr>
                <td colspan="9" class="text-left" style="font-weight:bold; font-size:9px;">{{ $docCode }}</td>
                <td colspan="9" class="text-right" style="font-weight:bold; font-size:9px;">PT. Elektroplating Superindo</td>
            </tr>
        </table>
    @endif
</div>
@endsection

@push('scripts')
<script>
    document.addEventListener('DOMContentLoaded', () => {
        lucide.createIcons();
    });
</script>
@endpush
