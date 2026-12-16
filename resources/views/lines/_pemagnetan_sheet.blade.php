@php
    /** @var array $sheet */
    /** @var array $profile */
    $monthsId = [
        1 => 'Januari', 2 => 'Februari', 3 => 'Maret', 4 => 'April',
        5 => 'Mei', 6 => 'Juni', 7 => 'Juli', 8 => 'Agustus',
        9 => 'September', 10 => 'Oktober', 11 => 'November', 12 => 'Desember',
    ];
    $periodeLabel = ($monthsId[$sheet['month']] ?? '').' '.$sheet['year'];
    $days = $sheet['days'] ?? [];
    $tanks = $sheet['tanks'] ?? [];
    $sigs = $sheet['digital_signatures'] ?? [];
    $sigSpv = $sigs['supervisor'] ?? null;
    $sigLead1 = $sigs['leaders'][0] ?? null;
    $sigLead2 = $sigs['leaders'][1] ?? null;
    $sigLead3 = $sigs['leaders'][2] ?? null;
@endphp

<div class="mag-form-sheet bg-white text-black" style="border:1.5px solid #000; font-family: Arial, Helvetica, sans-serif;">
    {{-- HEADER FORM (PERSIS 13.Lap.Pemagnetan / FES-PZ6-0-013-0225) --}}
    <table style="width:100%; border-collapse:collapse; table-layout:fixed; font-size:9px;">
        <colgroup>
            <col style="width: 11%">
            <col style="width: 49%">
            <col style="width: 10%">
            <col style="width: 10%">
            <col style="width: 10%">
            <col style="width: 10%">
        </colgroup>
        <tr>
            <td rowspan="3" style="border:1px solid #000; text-align:center; vertical-align:middle; padding:3px;">
                <div style="font-weight:900; font-size:12px; color:#b91c1c; line-height:1.1;">EPINDO</div>
                <div style="font-size:7.5px; font-weight:800; color:#1e3a8a; margin-top:2px;">ISO 9001</div>
            </td>
            <td style="border:1px solid #000; text-align:center; font-weight:800; font-size:14px; letter-spacing:0.4px; padding:3px;">
                {{ $sheet['title'] }}
            </td>
            <td style="border:1px solid #000; text-align:center; font-weight:700; font-size:8px; padding:2px;">Diketahui</td>
            <td colspan="3" style="border:1px solid #000; text-align:center; font-weight:700; font-size:8px; padding:2px;">Dilaporkan</td>
        </tr>
        <tr>
            <td style="border:1px solid #000; text-align:center; font-weight:800; font-size:11.5px; text-transform:uppercase; padding:2px;">
                {{ strtoupper($profile['name'] ?? 'LINE ZINC RACK 6') }}
            </td>
            @foreach([$sigSpv, $sigLead1, $sigLead2, $sigLead3] as $sigBox)
                <td rowspan="2" style="border:1px solid #000; text-align:center; vertical-align:middle; padding:2px; height:44px;">
                    @if($sigBox)
                        <div style="line-height:1.05;">
                            <span style="display:inline-block; padding:1px 3px; background:#ecfdf5; border:1px solid #6ee7b7; color:#047857; font-weight:700; font-size:5.5px; border-radius:2px;">✓ DIGITAL SIGN</span>
                            <div style="font-family:Georgia, serif; font-style:italic; font-weight:700; font-size:9px; margin:1px 0;">{{ $sigBox['short'] }}</div>
                            <div style="font-size:5.8px; font-weight:700; overflow:hidden; text-overflow:ellipsis; white-space:nowrap;">{{ $sigBox['name'] }}</div>
                            <div style="font-size:5.2px; font-family:Consolas, monospace; color:#475569;">{{ $sigBox['signed_at'] }} · #{{ $sigBox['hash'] }}</div>
                        </div>
                    @endif
                </td>
            @endforeach
        </tr>
        <tr>
            <td style="border:1px solid #000; padding:2px 8px; font-size:9px;">
                <div style="display:flex; justify-content:space-between; align-items:center; gap:8px;">
                    <span><b>Periode :</b> {{ $periodeLabel }}</span>
                    <span><b>Minggu ke :</b> {{ $sheet['week'] }} ({{ \Carbon\Carbon::parse($sheet['selected_week']['start'])->format('d/m') }} – {{ \Carbon\Carbon::parse($sheet['selected_week']['end'])->format('d/m') }})</span>
                </div>
            </td>
        </tr>
        <tr style="background:#f8fafc; font-size:7.5px; font-weight:700; text-align:center;">
            <td colspan="2" style="border:1px solid #000; text-align:left; padding:2px 8px; font-weight:400;">
                Sumber Data: Live ERP <b>laporan_pemagnetan + part_pemagnetan &amp; checksheet_autonomous_mtc</b>
            </td>
            <td style="border:1px solid #000; padding:1.5px;">Ka. Line</td>
            <td style="border:1px solid #000; padding:1.5px;">Leader 1</td>
            <td style="border:1px solid #000; padding:1.5px;">Leader 2</td>
            <td style="border:1px solid #000; padding:1.5px;">Leader 3</td>
        </tr>
    </table>

    {{-- TABEL UTAMA: NO + TANGKI PROSES + 6 HARI (SENIN-SABTU) x 3 SHIFT = 18 KOLOM --}}
    <table style="width:100%; border-collapse:collapse; table-layout:fixed; font-size:7.8px;">
        <colgroup>
            <col style="width: 3.8%">
            <col style="width: 17.2%">
            @for($i = 0; $i < 18; $i++)
                <col style="width: {{ round(79 / 18, 4) }}%">
            @endfor
        </colgroup>
        <thead>
            <tr style="text-align:center; font-weight:700; background:#f8fafc;">
                <th rowspan="3" style="border:1px solid #000; padding:2px;">NO</th>
                <th rowspan="3" style="border:1px solid #000; padding:2px; line-height:1.15;">TANGKI<br>PROSES</th>
                @foreach($days as $day)
                    <th colspan="3" style="border:1px solid #000; padding:1.5px; font-family:Consolas, monospace; font-size:7.5px;">
                        {{ $day['date_label'] }}
                    </th>
                @endforeach
            </tr>
            <tr style="text-align:center; font-weight:800; background:#f1f5f9;">
                @foreach($days as $day)
                    <th colspan="3" style="border:1px solid #000; padding:1.5px; font-size:8px;">
                        {{ $day['day_name'] }}
                    </th>
                @endforeach
            </tr>
            <tr style="text-align:center; font-weight:700; background:#f8fafc;">
                @foreach($days as $day)
                    <th style="border:1px solid #000; padding:1px 0; font-size:6.8px;">Shift 1</th>
                    <th style="border:1px solid #000; padding:1px 0; font-size:6.8px;">Shift 2</th>
                    <th style="border:1px solid #000; padding:1px 0; font-size:6.8px;">Shift 3</th>
                @endforeach
            </tr>
        </thead>
        <tbody>
            @foreach($tanks as $tk)
                <tr style="height:17px;">
                    <td style="border:1px solid #000; text-align:center; font-family:Consolas, monospace; font-size:7.5px; padding:1px;">
                        {{ $tk['no'] }}
                    </td>
                    <td style="border:1px solid #000; padding:1px 4px; font-weight:600; font-size:7.8px; white-space:nowrap; overflow:hidden; text-overflow:ellipsis;">
                        {{ $tk['label'] }}
                    </td>
                    @foreach($days as $day)
                        @for($sh = 1; $sh <= 3; $sh++)
                            @php
                                $qty = $tk['cells'][$day['iso']][$sh] ?? null;
                                $hasDrop = $qty !== null && $qty > 0;
                            @endphp
                            <td style="border:1px solid #000; text-align:center; font-family:Consolas, monospace; font-size:7.8px; padding:1px 0; {{ $hasDrop ? 'font-weight:800; color:#dc2626; background:#fef2f2;' : ($qty === 0 ? 'color:#475569;' : '') }}">
                                {{ $qty !== null ? $qty : '' }}
                            </td>
                        @endfor
                    @endforeach
                </tr>
            @endforeach

            {{-- KETERANGAN & CATATAN PART DOMINAN JATUH PER HARI --}}
            <tr style="height:46px;">
                <td colspan="2" style="border:1px solid #000; vertical-align:top; padding:3px 4px; font-size:7px; line-height:1.3;">
                    <div style="font-weight:800; margin-bottom:2px;">Keterangan :</div>
                    <div>- Isi kolom Hasil Pemagnetan dengan Jumlah part jatuh.</div>
                    <div>- Isi kolom Catatan dengan Nama part yang dominan jatuh.</div>
                </td>
                @foreach($days as $day)
                    <td colspan="3" style="border:1px solid #000; vertical-align:top; padding:2px 3px; font-size:6.5px; line-height:1.25;">
                        <div style="font-weight:700; color:#475569;">Catatan :</div>
                        <div>{{ $day['catatan_text'] ?? '' }}</div>
                    </td>
                @endforeach
            </tr>

            {{-- DI CEK ( LEADER LINE ) --}}
            <tr style="text-align:center; height:22px;">
                <td colspan="2" style="border:1px solid #000; font-weight:700; background:#f8fafc; padding:2px;">Di cek ( Leader Line )</td>
                @foreach($days as $day)
                    @for($sh = 1; $sh <= 3; $sh++)
                        @php $ld = $day['leaders'][$sh] ?? null; @endphp
                        <td style="border:1px solid #000; font-size:6.2px; font-weight:700; padding:1px 0; overflow:hidden; text-overflow:ellipsis; white-space:nowrap;">
                            {{ $ld ? mb_substr($ld, 0, 6) : '' }}
                        </td>
                    @endfor
                @endforeach
            </tr>

            {{-- DI PERIKSA ( KEPALA LINE ) --}}
            <tr style="text-align:center; height:22px;">
                <td colspan="2" style="border:1px solid #000; font-weight:700; background:#f8fafc; padding:2px;">Di periksa ( Kepala Line )</td>
                @foreach($days as $day)
                    @for($sh = 1; $sh <= 3; $sh++)
                        @php $sp = $day['spv'][$sh] ?? null; @endphp
                        <td style="border:1px solid #000; font-size:6.2px; font-weight:700; padding:1px 0; color:#047857; overflow:hidden; text-overflow:ellipsis; white-space:nowrap;">
                            {{ $sp ? mb_substr($sp, 0, 6) : '' }}
                        </td>
                    @endfor
                @endforeach
            </tr>
        </tbody>
    </table>

    {{-- FOOTER FORM --}}
    <div style="display:flex; justify-content:space-between; align-items:center; padding:3px 6px; font-size:8px; font-weight:800; color:#1e3a8a; border-top:1px solid #000;">
        <span>{{ $sheet['form_code'] }}</span>
        <span>PT. Elektroplating Superindo</span>
    </div>
</div>
