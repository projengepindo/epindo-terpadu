@extends('layouts.erp')

@section('title', 'Cetak Laporan SST — EPINDO')

@section('content')
@php
    $schedule = $schedule ?? null;
    $result = $schedule?->result;
    $testNo = $schedule?->id ? sprintf('%03d/PQA/ VIII / %s', $schedule->id, date('Y')) : '-';
    $customer = '-';
    $partName = $schedule?->part_name ?? '-';
    $partNo = $schedule?->part_id ?? '-';
    $platingSpec = '-';
    $platingDate = $schedule?->test_date ? $schedule->test_date->format('d F,Y') : '-';
    $testingCycle = '240 Hrs';
    $dateTimeIn = '-';
    $dateTimeOut = '-';

    $hours = [24, 48, 72, 96, 120, 150, 144, 168, 192, 216, 240];
    $specItems = [
        ['item' => 'Test Chamber Temp', 'standard' => '( 35 ± 2)° C', 'values' => ['35,7','35,1','35,0','35,8','35,8','35,8','34,8','34,8','35,6','35,9','35,1']],
        ['item' => 'Air Satulator Temp', 'standard' => '( 47 ± 2)° C', 'values' => ['47,5','47,0','47,8','46,9','46,9','47,7','47,7','47,7','47,7','47,3','47,0']],
        ['item' => 'Spraying Quantity', 'standard' => '(1,5 ± 0,5)ml/Hours', 'values' => ['1,58','1,58','1,58','1,58','1,58','1,58','1,58','1,58','1,54','1,54','1,54']],
        ['item' => 'Mist Pressure', 'standard' => '(0,8 - 1,1)kgf / cm2', 'values' => ['1','1','1','1','1','1','1','1','1','1','1']],
        ['item' => 'Conc. of NaCl', 'standard' => '5 % ( w / v )', 'values' => ['5%','5%','5%','5%','5%','5%','5%','5%','5%','5%','5%']],
        ['item' => 'Specific Grativity', 'standard' => '1,029 - 1,036 g / cc', 'values' => ['1,031','1,031','1,031','1,032','1,032','1,030','1,030','1,030','1,030','1,030','1,032']],
        ['item' => 'pH', 'standard' => '6,5 - 7,2', 'values' => ['6,67','6,67','6,67','6,69','6,69','6,67','6,67','6,67','6,67','6,67','6,69']],
        ['item' => 'Sample Position (Vert. Inclination Angle)', 'standard' => '(20 ± 5 ) °', 'values' => ['20°','20°','20°','20°','20°','20°','20°','20°','20°','20°','20°']],
    ];

    $testResults = [
        ['no'=>1, 'values'=>['O','O','O','O','O','O','W','W','W','W','W'], 'judgement'=>'OK'],
        ['no'=>2, 'values'=>['O','O','O','O','O','O','W','W','W','W','W'], 'judgement'=>'OK'],
        ['no'=>3, 'values'=>['O','O','O','O','O','O','W','W','W','W','W'], 'judgement'=>'OK'],
    ];

    $thicknessResults = [
        ['no'=>1, 'value'=>'9,2', 'judgement'=>'OK'],
        ['no'=>2, 'value'=>'10,5', 'judgement'=>'OK'],
        ['no'=>3, 'value'=>'9,7', 'judgement'=>'OK'],
    ];
@endphp

<!-- Print-only styles -->
<style>
    @page {
        size: A4 portrait;
        margin: 15mm 12mm 15mm 12mm;
    }
    .no-print { display: none; }
    .sst-report {
        font-family: 'Arial', 'Helvetica', sans-serif;
        font-size: 11px;
        color: #000;
    }
    .sst-report table { border-collapse: collapse; width: 100%; }
    .sst-report td, .sst-report th { border: 1px solid #000; padding: 3px 5px; vertical-align: top; text-align: center; }
    .sst-report .noborder td, .sst-report .noborder th { border: none; }
    .sst-report h1 { font-size: 16px; margin: 0; text-align: center; text-transform: uppercase; }
    .sst-report h2 { font-size: 13px; margin: 4px 0; text-align: center; }
    .sst-report .company-header { width: 100%; border-bottom: 3px double #000; margin-bottom: 8px; }
    .sst-report .company-header td { padding: 4px 6px; border: none; font-size: 12px; }
    .sst-report .logo-cell { width: 80px; text-align: center; vertical-align: middle; border: none; }
    .sst-report .title-row td { border: none; font-weight: bold; text-align: center; padding: 6px 0; }
    .sst-report .desc-table td { font-size: 11px; }
    .sst-report .desc-table td.label { font-weight: bold; width: 120px; background: #f0f0f0; }
    .sst-report .desc-table td.value { width: 1px; }
    .sst-report .spec-table th { background: #e8e8e8; font-size: 10px; }
    .sst-report .spec-table td.item { text-align: left; font-weight: bold; width: 220px; }
    .sst-report .spec-table td.standard { width: 140px; }
    .sst-report .monitor-table th { background: #e8e8e8; font-size: 10px; }
    .sst-report .monitor-table td.no-col { width: 30px; font-weight: bold; }
    .sst-report .judge-col { font-weight: bold; width: 70px; }
    .sst-report .thick-table td { width: 60px; }
    .sst-report .illustration td { border: none; padding: 6px; }
    .sst-report .photo-box { border: 1px solid #ccc; padding: 4px; text-align: center; margin: 4px 0; }
    .sst-report .photo-box img { max-width: 100%; max-height: 90px; display: block; margin: 0 auto; }
    .sst-report .photo-caption { font-size: 9px; font-weight: bold; text-align: center; margin-top: 2px; }
    .sst-report .final-judge { border: 2px solid #000; padding: 8px; text-align: center; font-weight: bold; font-size: 13px; }
    .sst-report .passed-stamp { border: 3px solid #0056b3; border-radius: 40px; padding: 12px; font-size: 22px; font-weight: bold; color: #0056b3; text-transform: uppercase; letter-spacing: 2px; display: inline-block; margin-top: 6px; }
    .sst-report .sign-table td { height: 40px; font-size: 10px; }
    .sst-report .sign-line { border-top: 1px solid #000; margin-top: 28px; padding-top: 4px; font-size: 10px; }
    .sst-report .comment-box { border: 1px solid #000; padding: 6px; font-size: 10px; margin-top: 6px; }
    .sst-report .key-note { font-size: 9px; background: #fff; padding: 4px; margin-top: 4px; }
    .sst-report .form-footer { font-size: 8px; text-align: center; margin-top: 8px; color: #666; }
    .sst-report .text-left { text-align: left; }
</style>

<div class="sst-report no-print">
    <button onclick="window.print()" class="btn-epindo-green rounded-lg px-4 py-2 text-white font-bold mb-4">
        <i data-lucide="printer" class="w-4 h-4"></i> Cetak Laporan SST
    </button>
</div>

<div class="sst-report">
    {{-- Company Header --}}
    <table class="company-header">
        <tr>
            <td class="logo-cell" rowspan="2">
                <div style="border:2px solid #000; padding:4px; text-align:center;">
                    <div style="font-weight:bold; font-size:10px; letter-spacing:2px;">EPINDO</div>
                    <div style="font-size:8px;">ISO 9001</div>
                </div>
            </td>
            <td style="text-align:center; border:none;">
                <div style="font-weight:bold; font-size:16px;">PT. ELEKTROPLATING SUPERINDO</div>
                <div style="font-size:10px;">Jl. Karet III Blok H No. 24, Komp. Batik Village Lippo Cikarang</div>
                <div style="font-size:10px;">Telp. (62-21) 8990 0915-16, Fax. (62-21) 897 2040</div>
                <div style="font-size:10px;">E-mail: qa@epindo.co.id</div>
            </td>
        </tr>
    </table>

    {{-- Title --}}
    <table class="title-row">
        <tr>
            <td>
                <h1>Salt Spray Test Report</h1>
                <h2>(SST Report)</h2>
            </td>
        </tr>
    </table>

    {{-- Description Table --}}
    <table class="desc-table">
        <tr>
            <td class="label">Test No.</td>
            <td class="value">{{ $testNo }}</td>
            <td class="label">Plating Date</td>
            <td class="value">{{ $platingDate }}</td>
        </tr>
        <tr>
            <td class="label">Customer Name</td>
            <td class="value">{{ $customer }}</td>
            <td class="label">Testing Cycle</td>
            <td class="value">{{ $testingCycle }}</td>
        </tr>
        <tr>
            <td class="label">Part Name</td>
            <td class="value">{{ $partName }}</td>
            <td class="label">Date / Time In</td>
            <td class="value">{{ $dateTimeIn }}</td>
        </tr>
        <tr>
            <td class="label">Part No</td>
            <td class="value">{{ $partNo }}</td>
            <td class="label">Date / Time Out</td>
            <td class="value">{{ $dateTimeOut }}</td>
        </tr>
        <tr>
            <td class="label">Plating Spec</td>
            <td class="value">{{ $platingSpec }}</td>
            <td class="label" colspan="2"></td>
        </tr>
    </table>

    {{-- Test Specification --}}
    <table class="spec-table">
        <tr>
            <th style="background:none; border:none;" colspan="{{ 2 + count($hours) }}">TEST SPECIFICATION</th>
        </tr>
        <tr>
            <th style="background:none;">REF : JIS Z 2371</th>
            <th>ITEM</th>
            <th>STANDARD</th>
            @foreach($hours as $h)
                <th>{{ $h }}</th>
            @endforeach
        </tr>
        @foreach($specItems as $row)
            <tr>
                <td style="background:none;"></td>
                <td class="item">{{ $row['item'] }}</td>
                <td class="standard">{{ $row['standard'] }}</td>
                @foreach($row['values'] as $val)
                    <td>{{ $val }}</td>
                @endforeach
            </tr>
        @endforeach
    </table>

    {{-- Test Pieces Condition Monitoring --}}
    <table class="monitor-table">
        <tr>
            <th colspan="{{ 2 + count($hours) + 1 }}">TEST PIECES CONDITION MONITORING</th>
            <th colspan="4">THICKNESS TEST</th>
        </tr>
        <tr>
            <th rowspan="2">No.</th>
            <th colspan="{{ count($hours) }}">TEST RESULT</th>
            <th rowspan="2" class="judge-col">Judgement</th>
            <th colspan="3">Test Result</th>
            <th rowspan="2" class="judge-col">Judgement</th>
        </tr>
        <tr>
            @foreach($hours as $h)
                <th>{{ $h }}</th>
            @endforeach
            <th>1</th>
            <th>2</th>
            <th>3</th>
        </tr>
        @foreach($testResults as $t)
            <tr>
                <td class="no-col">{{ $t['no'] }}</td>
                @foreach($t['values'] as $v)
                    <td>{{ $v }}</td>
                @endforeach
                <td class="judge-col">{{ $t['judgement'] }}</td>
                <td>{{ $thicknessResults[$t['no']-1]['value'] ?? '' }}</td>
                <td>{{ $thicknessResults[$t['no']-1]['value'] ?? '' }}</td>
                <td>{{ $thicknessResults[$t['no']-1]['value'] ?? '' }}</td>
                <td class="judge-col">{{ $thicknessResults[$t['no']-1]['judgement'] ?? 'OK' }}</td>
            </tr>
        @endforeach
        <tr>
            <td colspan="{{ 2 + count($hours) + 1 }}"></td>
            <td colspan="4"></td>
        </tr>
    </table>

    {{-- Standard & Judgement Key --}}
    <table class="monitor-table noborder">
        <tr>
            <td style="border:none; font-weight:bold;" colspan="{{ 2 + count($hours) + 1 }}">
                Standart 72 Hrs No White Rust, 240 Hrs No Red Rust
            </td>
            <td style="border:none;" colspan="4"></td>
        </tr>
        <tr>
            <td style="border:none; font-weight:bold;" colspan="{{ 2 + count($hours) + 1 }}">
                Judgement Key : W = White Rust, R = Red Rust, O = No Rust
            </td>
            <td style="border:none;" colspan="4"></td>
        </tr>
    </table>

    {{-- Illustration + Thickness Standard + Final Judgement --}}
    <table class="illustration">
        <tr>
            <td style="width:75%; vertical-align:top;">
                <div style="text-align:center; font-weight:bold; font-size:10px; margin-bottom:4px;">ILLUSTRATION</div>
                <div class="photo-box">
                    <div style="height:80px; border:1px dashed #94a3b8; display:flex; align-items:center; justify-content:center; color:#64748b; font-size:9px;">[Foto Part — 72 Jam SST]</div>
                    <div class="photo-caption">PART AFTER SST 72 HOURS</div>
                </div>
                <div class="photo-box" style="margin-top:8px;">
                    <div style="height:80px; border:1px dashed #94a3b8; display:flex; align-items:center; justify-content:center; color:#64748b; font-size:9px;">[Foto Part — 240 Jam SST]</div>
                    <div class="photo-caption">PART AFTER SST 240 HOURS</div>
                </div>
            </td>
            <td style="vertical-align:top; width:25%;">
                <table style="width:100%; margin-bottom:8px;">
                    <tr><td style="border:none; font-weight:bold; text-align:center;">Standart</td></tr>
                    <tr><td style="border:none; text-align:center; font-size:12px; font-weight:bold;">Zn &ge; 8 µm</td></tr>
                </table>
                <div class="final-judge">
                    Final Judgement
                    <div class="passed-stamp">PASSED</div>
                </div>
            </td>
        </tr>
    </table>

    {{-- Comment & Signatures --}}
    <table style="width:100%; margin-top:8px;">
        <tr>
            <td style="width:60%; vertical-align:top;">
                <div class="comment-box">
                    <div style="font-weight:bold;">Comment :</div>
                    <div>Part After SST 72 Hrs No White Rust</div>
                    <div>Part After SST 240 Hrs No Red Rust</div>
                </div>
            </td>
            <td style="width:40%; vertical-align:top;">
                <table class="sign-table">
                    <tr>
                        <td style="text-align:center;">Disetujui</td>
                        <td style="text-align:center;">Diperiksa</td>
                        <td style="text-align:center;">Dilaporkan</td>
                    </tr>
                    <tr>
                        <td class="sign-line">Tanggal.m</td>
                        <td class="sign-line">Suhardi</td>
                        <td class="sign-line">Andi</td>
                    </tr>
                </table>
            </td>
        </tr>
    </table>

    <div class="form-footer">FES-PQA-0.010 &nbsp;|&nbsp; PT. Elektroplating Superindo</div>
</div>

@push('scripts')
<script>
    document.addEventListener('DOMContentLoaded', () => {
        lucide.createIcons();
    });
</script>
@endpush
