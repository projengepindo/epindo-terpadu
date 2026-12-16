@extends('layouts.erp')

@section('title', 'Cetak Analisa Larutan — EPINDO')

@section('content')
<noscript>
    <div class="no-print" style="padding:8px;background:#fee2e2;color:#991b1b;font-size:12px;">Aktifkan JavaScript untuk mencetak otomatis, atau tekan Ctrl+P.</div>
</noscript>

<button onclick="window.print()" class="btn-epindo-green rounded-lg px-4 py-2 text-white font-bold mb-4">
    Cetak Form Analisa Larutan
</button>

<style>
    @page { size: A4 portrait; margin: 12mm 10mm 12mm 10mm; }
    .analysis-report { font-family: 'Arial', 'Helvetica', sans-serif; font-size: 10px; color: #000; }
    .analysis-report table { border-collapse: collapse; width: 100%; }
    .analysis-report td, .analysis-report th { border: 1px solid #000; padding: 2px 4px; vertical-align: middle; }
    .analysis-report .noborder td { border: none; }
    .analysis-report .company { border-bottom: 3px double #000; margin-bottom: 6px; }
    .analysis-report .company td { border: none; padding: 2px 4px; }
    .analysis-report h1 { font-size: 13px; margin: 0; text-align: center; text-transform: uppercase; }
    .analysis-report h2 { font-size: 11px; margin: 2px 0 6px; text-align: center; font-weight: bold; }
    .analysis-report th { background: #e8e8e8; font-size: 9px; text-align: center; }
    .analysis-report td.center { text-align: center; }
    .analysis-report td.param { text-align: left; }
    .analysis-report .line-title td { background: #dcdcdc; font-weight: bold; text-transform: uppercase; }
    .analysis-report .sign td { height: 46px; vertical-align: bottom; text-align: center; font-size: 9px; }
    .analysis-report .form-footer { font-size: 8px; margin-top: 4px; text-align: right; }
    .analysis-report .status-dot { display: inline-block; width: 8px; height: 8px; border-radius: 50%; margin: 0 auto; }
    .analysis-report .status-pass { background: #1cc88a; }
    .analysis-report .status-fail { background: #e74a3b; }
    .analysis-report .status-warning { background: #f6c23e; }
    .analysis-report .status-pending { background: #4e73df; }
    .analysis-report .status-skipped { background: #858796; }
    @media print { .no-print, .sidebar, header, nav, .btn-epindo-green { display: none !important; } }
</style>

<div class="analysis-report">
    <table class="company">
        <tr>
            <td style="width:70px; text-align:center; font-weight:bold; font-size:11px;">EPINDO</td>
            <td>
                <div style="font-size:12px; font-weight:bold;">PT. ELEKTROPLATING SUPERINDO</div>
                <div style="font-size:9px;">Jadwal &amp; Hasil Analisa Larutan Harian — FES-PLB-0-002</div>
            </td>
            <td style="width:150px; font-size:9px;">
                <div>Tanggal: <strong>{{ $date->format('d-m-Y') }}</strong></div>
                <div>Hari: <strong>{{ $date->translatedFormat('l') }}</strong></div>
            </td>
        </tr>
    </table>

    <h1>Form Analisa Larutan Harian</h1>
    <h2>{{ $lineFilter ? 'Line '.$lineFilter : 'Semua Line Produksi' }}</h2>

    @forelse($schedules as $schedule)
        <table style="margin-bottom:10px;">
            <tr class="line-title">
                <td colspan="8">
                    {{ $schedule->line_code }} — {{ $schedule->process_group }} — {{ $schedule->process_name }}
                </td>
            </tr>
            <tr>
                <th style="width:36px;">No</th>
                <th>Check Point</th>
                <th style="width:120px;">Standar</th>
                <th style="width:80px;">Hasil</th>
                <th style="width:55px;">Verdict</th>
                <th style="width:50px;">Status</th>
                <th style="width:90px;">Waktu</th>
                <th style="width:110px;">Keterangan</th>
            </tr>
            @foreach($schedule->items as $index => $item)
                @php
                    $parameters = collect($schedule->standard_parameters ?? []);
                    $parameter = $parameters->firstWhere('analisa_id', (int) $item->erp_analisa_id)
                        ?? $parameters->first();
                    $standardMin = $parameter['min'] ?? $schedule->min_value;
                    $standardMax = $parameter['max'] ?? $schedule->max_value;
                    $standardUnit = $parameter['unit'] ?? $schedule->unit;
                    $checkPointLabel = $item->parameter ?: $schedule->check_point;
                    
                    // Status dot class
                    $statusClass = 'status-skipped';
                    $statusTitle = 'Belum dilaksanakan';
                    if ($item->status === 'done') {
                        if ($item->verdict === 'pass') {
                            $statusClass = 'status-pass';
                            $statusTitle = 'PASS - Dalam standar';
                        } elseif ($item->verdict === 'fail') {
                            $statusClass = 'status-fail';
                            $statusTitle = 'FAIL - Di luar standar';
                        } elseif ($item->verdict === 'warning') {
                            $statusClass = 'status-warning';
                            $statusTitle = 'WARNING - Mendekati batas';
                        } else {
                            $statusClass = 'status-pass';
                            $statusTitle = 'Selesai';
                        }
                    } elseif ($item->status === 'pending') {
                        $statusClass = 'status-pending';
                        $statusTitle = 'Pending';
                    } elseif ($item->status === 'skipped') {
                        $statusClass = 'status-skipped';
                        $statusTitle = 'Dilewati';
                    }
                @endphp
                <tr>
                    <td class="center">{{ $index + 1 }}</td>
                    <td class="param">
                        {{ $checkPointLabel }}
                        @if($schedule->items->count() > 1)<span style="font-size:8px;"> ({{ $item->shift }})</span>@endif
                    </td>
                    <td class="center">
                        {{ $standardMin ?? '-' }} – {{ $standardMax ?? '-' }} {{ $standardUnit }}
                    </td>
                    <td class="center">{{ $item->actual_value !== null ? rtrim(rtrim(number_format((float) $item->actual_value, 4, ',', ''), '0'), ',') : '' }}</td>
                    <td class="center">{{ $item->verdict ? strtoupper($item->verdict) : '' }}</td>
                    <td class="center">
                        <span class="status-dot {{ $statusClass }}" title="{{ $statusTitle }}"></span>
                    </td>
                    <td class="center">{{ $item->executed_at?->format('H:i') ?? '' }}</td>
                    <td>{{ $item->notes ?? '' }}</td>
                </tr>
            @endforeach
        </table>
    @empty
        <p style="text-align:center; padding:16px;">Tidak ada item analisa pada tanggal ini. Generate checklist terlebih dahulu.</p>
    @endforelse

    <table class="noborder sign" style="margin-top:10px;">
        <tr>
            <td style="width:33%;">Dibuat / Analis Lab</td>
            <td style="width:33%;">Diperiksa / Ka. Lab</td>
            <td style="width:34%;">Disetujui / Ka. Line</td>
        </tr>
        <tr>
            <td>( ......................... )</td>
            <td>( ......................... )</td>
            <td>( ......................... )</td>
        </tr>
    </table>

    <div class="form-footer">FES-PLB-0-002 &nbsp;|&nbsp; PT. Elektroplating Superindo</div>
</div>

@push('scripts')
<script>
    document.addEventListener('DOMContentLoaded', () => {
        lucide.createIcons();
    });
</script>
@endpush
@endsection