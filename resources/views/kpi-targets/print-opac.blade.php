<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>OBJECT PLAN ACTIVITY {{ $year }} — {{ $scopeLabel }}</title>
    <style>
        @page { size: A4 landscape; margin: 6mm; }
        * { box-sizing: border-box; }
        body { font-family: Arial, Helvetica, sans-serif; font-size: 9px; color: #111; margin: 0; padding: 10px; background: #f1f5f9; }
        .toolbar { display: flex; justify-content: space-between; align-items: center; gap: 8px; background: #1e293b; color: #fff; padding: 8px 14px; border-radius: 8px; margin-bottom: 10px; font-size: 12px; }
        .toolbar button, .toolbar a { border: 0; padding: 6px 12px; border-radius: 6px; font-weight: 700; cursor: pointer; text-decoration: none; font-size: 11px; }
        .btn-print { background: #10b981; color: #fff; }
        .btn-excel { background: #2563eb; color: #fff; }
        .btn-back { background: #475569; color: #fff; }
        .sheet { background: #fff; padding: 8px; border: 1px solid #334155; }
        table { width: 100%; border-collapse: collapse; table-layout: fixed; }
        th, td { border: 1px solid #334155; padding: 2px 4px; vertical-align: middle; word-wrap: break-word; }
        .hdr-title { font-size: 15px; font-weight: 800; letter-spacing: .5px; text-align: center; }
        .bg-green { background: #c6e0b4; font-weight: 700; text-align: center; }
        .bg-yellow { background: #fff2cc; }
        .bg-head { background: #d9e1f2; font-weight: 700; text-align: center; }
        .num { text-align: right; font-family: Consolas, monospace; font-size: 8.5px; }
        .miss { color: #dc2626; font-weight: 700; }
        .sig-box { height: 28px; }
        .editable { outline: none; }
        .editable:hover { background: #f8fafc; }
        @media print {
            @page { size: A4 landscape; margin: 6mm; }
            html, body { width: 100%; background: #fff; padding: 0; margin: 0; -webkit-print-color-adjust: exact; print-color-adjust: exact; }
            .toolbar { display: none !important; }
            .sheet { border: 0; padding: 0; width: 100%; }
        }
    </style>
</head>
<body>
    <div class="toolbar">
        <div>
            <b>PRINT OPAC {{ $year }}</b> — {{ $scopeLabel }} ({{ $rows->count() }} Item KPI)
            <span style="opacity:.75;font-size:11px;margin-left:8px;">Teks Policy/Current Condition/Challenge bisa diklik &amp; diedit sebelum cetak.</span>
        </div>
        <div style="display:flex;gap:8px;">
            <a href="{{ route('kpi-target.index', ['year' => $year, 'division_id' => $division?->id, 'department_id' => $department?->id, 'production_line_id' => $productionLine?->id]) }}" class="btn-back">← Kembali ke Input Target</a>
            <a href="{{ route('kpi-target.export-opac-excel', ['year' => $year, 'division_id' => $division?->id, 'department_id' => $department?->id, 'production_line_id' => $productionLine?->id]) }}" class="btn-excel">📊 Export Excel</a>
            <button type="button" onclick="window.print()" class="btn-print">🖨 Cetak / Simpan PDF</button>
        </div>
    </div>

    <div class="sheet">
        {{-- Header Box sesuai Form OPAC --}}
        <table style="margin-bottom: 4px;">
            <colgroup>
                <col style="width: 7%">
                <col style="width: 27%">
                <col style="width: 18%">
                <col style="width: 12%">
                <col style="width: 12%">
                <col style="width: 12%">
                <col style="width: 12%">
            </colgroup>
            <tr>
                <td rowspan="3" style="text-align:center;font-weight:800;color:#1d4ed8;font-size:11px;">
                    EPINDO<br><span style="font-size:7px;color:#475569;">PT. Elektroplating<br>Superindo</span>
                </td>
                <td rowspan="3" class="hdr-title">OBJECT PLAN ACTIVITY {{ $year }}</td>
                <td style="font-size:8px;"><b>Form :</b> 5.6-1D · <b>Hal :</b> 1/1</td>
                <td style="text-align:center;font-weight:700;">Diketahui</td>
                <td style="text-align:center;font-weight:700;">Disetujui</td>
                <td style="text-align:center;font-weight:700;">Diperiksa</td>
                <td style="text-align:center;font-weight:700;">Dibuat</td>
            </tr>
            <tr>
                <td style="font-size:8px;">
                    <b>Per :</b> Jan s.d. Des {{ $year }}
                    <div style="font-size:7px;color:#475569;"><b>Tgl Cetak :</b> {{ ($printDate ?? now())->format('d/m/Y') }}</div>
                </td>
                <td class="sig-box"></td>
                <td class="sig-box"></td>
                <td class="sig-box"></td>
                <td class="sig-box"></td>
            </tr>
            <tr>
                <td style="font-size:8px;"><b>Unit :</b> {{ $scopeLabel }}</td>
                <td style="text-align:center;font-size:7.5px;"><b>{{ $signatories['diketahui']['name'] }}</b><br>{{ $signatories['diketahui']['title'] }}</td>
                <td style="text-align:center;font-size:7.5px;"><b>{{ $signatories['disetujui']['name'] }}</b><br>{{ $signatories['disetujui']['title'] }}</td>
                <td style="text-align:center;font-size:7.5px;"><b>{{ $signatories['diperiksa']['name'] }}</b><br>{{ $signatories['diperiksa']['title'] }}</td>
                <td style="text-align:center;font-size:7.5px;"><b>{{ $signatories['dibuat']['name'] }}</b><br>{{ $signatories['dibuat']['title'] }}</td>
            </tr>
        </table>

        {{-- Visi Banner --}}
        <table style="margin-bottom: 2px;">
            <tr>
                <td class="bg-green editable" contenteditable="true" style="font-size:10px;padding:3px;">
                    VISI : {{ $opacPlan?->vision ?? 'MENINGKATKAN KUALITAS, PRODUKTIVITAS, DAN KEPUASAN PELANGGAN DENGAN BIAYA YANG EFISIEN' }}
                </td>
            </tr>
        </table>

        {{-- Main OPAC Matrix --}}
        @php
            $totalSubRows = max(2, $rows->count() * 2);
            $fmt = fn (?float $v, int $dec = 2) => $v === null ? '' : ($dec === 0 ? number_format(round($v), 0, ',', '.') : rtrim(rtrim(number_format($v, $dec, ',', '.'), '0'), ','));
        @endphp
        <table>
            <colgroup>
                <col style="width: 14%">
                <col style="width: 16%">
                <col style="width: 4.5%">
                <col style="width: 4.5%">
                <col style="width: 4.5%">
                <col style="width: 4.5%">
                @for($m = 1; $m <= 12; $m++)
                    <col style="width: 4.33%">
                @endfor
            </colgroup>
            <thead>
                <tr>
                    <th class="bg-green" rowspan="2">POLICY / CONDITION / CHALLENGE</th>
                    <th class="bg-green" rowspan="2">THEME (ITEM KPI)</th>
                    <th class="bg-green" rowspan="2">BOBOT</th>
                    <th class="bg-green" colspan="2">LEVEL ACHIEVEMENT</th>
                    <th class="bg-green" rowspan="2">Target /<br>Aktual</th>
                    <th class="bg-green" colspan="12">SCHEDULE (MONTH)</th>
                </tr>
                <tr>
                    <th class="bg-yellow" style="text-align:center;">{{ $year - 1 }}</th>
                    <th class="bg-yellow" style="text-align:center;">{{ $year }}</th>
                    @for($m = 1; $m <= 12; $m++)
                        <th class="bg-yellow" style="text-align:center;">{{ $m }}</th>
                    @endfor
                </tr>
            </thead>
            <tbody>
                @forelse($rows as $i => $row)
                    @php $k = $row['kpi']; @endphp
                    <tr class="bg-yellow">
                        @if($i === 0)
                            <td rowspan="{{ $totalSubRows }}" style="background:#fff;vertical-align:top;padding:5px;font-size:8px;line-height:1.35;">
                                <div class="bg-green" style="padding:2px;margin-bottom:4px;">POLICY</div>
                                @if(!empty($headerTexts['policy']))
                                    <div class="editable" contenteditable="true" style="margin-bottom:8px;white-space:pre-line;">{{ $headerTexts['policy'] }}</div>
                                @else
                                <div class="editable" contenteditable="true" style="margin-bottom:8px;">
                                    1. Menjalankan target {{ $scopeLabel }} sesuai standar mutu ISO 9001.<br>
                                    2. Monitoring pencapaian target bulanan secara konsisten.<br>
                                    3. Review akar masalah bila target tidak tercapai.
                                </div>
                                @endif
                                <div class="bg-green" style="padding:2px;margin-bottom:4px;">CURRENT CONDITION</div>
                                @if(!empty($headerTexts['condition']))
                                    <div class="editable" contenteditable="true" style="margin-bottom:8px;white-space:pre-line;">{{ $headerTexts['condition'] }}</div>
                                @else
                                <div class="editable" contenteditable="true" style="margin-bottom:8px;">
                                    1. Evaluasi capaian tahun {{ $year - 1 }}.<br>
                                    2. Pengendalian proses &amp; biaya operasional.
                                </div>
                                @endif
                                <div class="bg-green" style="padding:2px;margin-bottom:4px;">CHALLENGE</div>
                                @if(!empty($headerTexts['challenge']))
                                    <div class="editable" contenteditable="true" style="white-space:pre-line;">{{ $headerTexts['challenge'] }}</div>
                                @else
                                <div class="editable" contenteditable="true">
                                    1. Mencapai 100% target KPI {{ $year }}.<br>
                                    2. Perbaikan berkelanjutan tiap bulan.
                                </div>
                                @endif
                            </td>
                        @endif
                        <td rowspan="2" style="background:#fff;font-weight:700;vertical-align:middle;">
                            {{ $i + 1 }}. {{ $k->name }}
                            <div style="font-weight:400;font-size:7.5px;color:#475569;">
                                [{{ $k->code }}] Satuan: <b>{{ $k->unit }}</b>
                            </div>
                        </td>
                        <td rowspan="2" class="num" style="background:#fff;text-align:center;font-weight:700;">
                            {{ $fmt($row['effective_weight']) }}%
                            @if($isCombinedDivision)
                                <div style="font-weight:400;font-size:6.5px;color:#64748b;">(Dept: {{ $fmt((float) $k->weight) }}%)</div>
                            @endif
                        </td>
                        @php $rowDec = strtolower(trim((string) $k->unit)) === 'ppm' ? 0 : 2; @endphp
                        <td rowspan="2" class="num" style="background:#fff;text-align:center;">{{ $fmt($row['prev_year_val'], $rowDec) }}</td>
                        <td class="num" style="text-align:center;font-weight:700;" title="Target Tahunan {{ $year }}">{{ $fmt($row['curr_year_target'] ?? null, $rowDec) }}</td>
                        <td style="text-align:center;font-weight:700;">Target</td>
                        @for($m = 1; $m <= 12; $m++)
                            <td class="num">{{ $fmt($row['months'][$m]['target'], $rowDec) }}</td>
                        @endfor
                    </tr>
                    <tr>
                        <td class="num {{ !empty($row['curr_year_miss']) ? 'miss' : '' }}" style="text-align:center;font-weight:700;" title="Rata-rata Aktual Jan s.d. {{ ($printDate ?? now())->format('d/m/Y') }}">{{ $fmt($row['curr_year_val'], $rowDec) }}</td>
                        <td style="text-align:center;color:#475569;">Aktual</td>
                        @for($m = 1; $m <= 12; $m++)
                            @php $cell = $row['months'][$m]; @endphp
                            <td class="num {{ $cell['miss'] ? 'miss' : '' }}">{{ $fmt($cell['actual'], $rowDec) }}</td>
                        @endfor
                    </tr>
                @empty
                    <tr>
                        <td colspan="18" style="text-align:center;padding:20px;color:#64748b;">
                            Belum ada item KPI aktif untuk {{ $scopeLabel }}.
                        </td>
                    </tr>
                @endforelse
                @if($rows->isNotEmpty())
                    <tr class="bg-head">
                        <td colspan="2" style="text-align:right;padding-right:6px;">
                            TOTAL BOBOT {{ $isCombinedDivision ? '(Gabungan ' . $deptCount . ' Departemen → Normalisasi 100%)' : '' }}
                        </td>
                        <td class="num" style="text-align:center;font-weight:800;">{{ $fmt($effectiveWeightTotal) }}%</td>
                        <td colspan="15" style="text-align:left;font-weight:400;font-size:7.5px;padding-left:6px;">
                            @if($isCombinedDivision)
                                Rumus Bobot Divisi: (Bobot KPI Departemen ÷ {{ $fmt($rawWeightTotal) }}%) × 100% = 100%
                            @else
                                Standar total bobot KPI per departemen = 100%
                            @endif
                        </td>
                    </tr>
                @endif
            </tbody>
        </table>
    </div>
</body>
</html>
