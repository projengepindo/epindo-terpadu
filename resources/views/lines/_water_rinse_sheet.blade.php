@php
    /** @var array $sheet */
    /** @var array $page */
    /** @var array $profile */
    $monthsId = [
        1 => 'Januari', 2 => 'Februari', 3 => 'Maret', 4 => 'April',
        5 => 'Mei', 6 => 'Juni', 7 => 'Juli', 8 => 'Agustus',
        9 => 'September', 10 => 'Oktober', 11 => 'November', 12 => 'Desember',
    ];
    $periodeLabel = ($monthsId[$sheet['month']] ?? '').' '.$sheet['year'];
    $days = $sheet['days'] ?? [];
    $tanks = $page['tanks'] ?? [];
    $pageNo = $page['page_no'] ?? 1;
    $pageTotal = count($sheet['pages'] ?? []) ?: 2;
    $sigs = $sheet['digital_signatures'] ?? [];
    $sigSpv = $sigs['supervisor'] ?? null;
    $sigLead1 = $sigs['leaders'][0] ?? null;
    $sigLead2 = $sigs['leaders'][1] ?? null;
    $sigLead3 = $sigs['leaders'][2] ?? null;

    $itemDefs = [
        ['key' => 'level',    'label' => 'Water Level', 'std' => 'Sesuai Level'],
        ['key' => 'overflow', 'label' => 'Over flow',   'std' => 'Mengalir'],
        ['key' => 'visual',   'label' => 'Visual',      'std' => 'Air Jernih'],
    ];
@endphp

<div class="wr-form-sheet bg-white text-black" style="border:1.5px solid #000; font-family: Arial, Helvetica, sans-serif;">
    {{-- HEADER FORM (PERSIS 18. CS Water Rinse / FES-PZ6-0-018-0325) --}}
    <table style="width:100%; border-collapse:collapse; table-layout:fixed; font-size:9px;">
        <colgroup>
            <col style="width: 9%">
            <col style="width: 63%">
            <col style="width: 7%">
            <col style="width: 7%">
            <col style="width: 7%">
            <col style="width: 7%">
        </colgroup>
        <tr>
            <td rowspan="3" style="border:1px solid #000; text-align:center; vertical-align:middle; padding:2px;">
                <div style="font-weight:900; font-size:11px; color:#b91c1c; line-height:1.1;">EPINDO</div>
                <div style="font-size:7.5px; font-weight:800; color:#1e3a8a; margin-top:2px;">ISO 9001</div>
            </td>
            <td style="border:1px solid #000; text-align:center; font-weight:800; font-size:14px; letter-spacing:0.4px; padding:2px;">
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
                <td rowspan="2" style="border:1px solid #000; text-align:center; vertical-align:middle; padding:2px; height:42px;">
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
                    <span><b>Minggu ke :</b> {{ $sheet['week'] }}</span>
                    <span><b>Halaman :</b> {{ $pageNo }} dari {{ $pageTotal }}</span>
                </div>
            </td>
        </tr>
        <tr style="background:#f8fafc; font-size:7.5px; font-weight:700; text-align:center;">
            <td colspan="2" style="border:1px solid #000; text-align:left; padding:2px 8px; font-weight:400;">
                Rentang: <b>{{ \Carbon\Carbon::parse($sheet['selected_week']['start'])->format('d M Y') }} – {{ \Carbon\Carbon::parse($sheet['selected_week']['end'])->format('d M Y') }}</b>
                &nbsp;|&nbsp; Sumber Data: Live ERP <b>checksheet_autonomous_mtc</b>
            </td>
            <td style="border:1px solid #000; padding:1.5px;">Ka.Line</td>
            <td style="border:1px solid #000; padding:1.5px;">Leader 1</td>
            <td style="border:1px solid #000; padding:1.5px;">Leader 2</td>
            <td style="border:1px solid #000; padding:1.5px;">Leader 3</td>
        </tr>
    </table>

    {{-- TABEL UTAMA: 5 KOLOM METADATA + 21 KOLOM SHIFT (7 HARI x 3 SHIFT) + CATATAN --}}
    <table style="width:100%; border-collapse:collapse; table-layout:fixed; font-size:7.4px;">
        <colgroup>
            <col style="width: 4.5%">  {{-- No Bak --}}
            <col style="width: 6.8%">  {{-- Control Item --}}
            <col style="width: 4.2%">  {{-- Method Check --}}
            <col style="width: 4.8%">  {{-- Frek. Check --}}
            <col style="width: 7.7%">  {{-- Standard --}}
            @for($i = 0; $i < 21; $i++)
                <col style="width: {{ round(63 / 21, 4) }}%">
            @endfor
            <col style="width: 9%">    {{-- Catatan --}}
        </colgroup>
        <thead>
            <tr style="text-align:center; font-weight:700; background:#f8fafc;">
                <th rowspan="3" style="border:1px solid #000; padding:1.5px; line-height:1.1;">No Bak<br>Water<br>Rinsing</th>
                <th rowspan="3" style="border:1px solid #000; padding:1.5px;">Control Item</th>
                <th rowspan="3" style="border:1px solid #000; padding:1.5px; line-height:1.1;">Method<br>Check</th>
                <th rowspan="3" style="border:1px solid #000; padding:1.5px; line-height:1.1;">Frek.<br>Check</th>
                <th rowspan="3" style="border:1px solid #000; padding:1.5px;">Standard</th>
                @foreach($days as $day)
                    <th colspan="3" style="border:1px solid #000; padding:1.5px; font-size:7.8px; {{ $day['day_name'] === 'MINGGU' ? 'color:#dc2626;' : '' }}">
                        {{ $day['day_name'] }}
                    </th>
                @endforeach
                <th rowspan="3" style="border:1px solid #000; padding:1.5px;">Catatan</th>
            </tr>
            <tr style="text-align:center; font-weight:700;">
                @foreach($days as $day)
                    <th colspan="3" style="border:1px solid #000; padding:1px; font-size:8px; font-family:Consolas, monospace;">
                        {{ $day['day_num'] }}
                    </th>
                @endforeach
            </tr>
            <tr style="text-align:center; font-weight:700; background:#f8fafc;">
                @foreach($days as $day)
                    <th style="border:1px solid #000; padding:1px 0; font-size:7px;">1</th>
                    <th style="border:1px solid #000; padding:1px 0; font-size:7px;">2</th>
                    <th style="border:1px solid #000; padding:1px 0; font-size:7px;">3</th>
                @endforeach
            </tr>
        </thead>
        <tbody>
            @foreach($tanks as $tk)
                @foreach($itemDefs as $idx => $iDef)
                    @php
                        $ik = $iDef['key'];
                        $itemData = $tk['items'][$ik] ?? ['cells' => [], 'notes' => []];
                        $noteText = implode('; ', array_values($itemData['notes'] ?? []));
                    @endphp
                    <tr style="height:15.5px;">
                        @if($idx === 0)
                            <td rowspan="3" style="border:1px solid #000; text-align:center; font-weight:800; font-size:9px; font-family:Consolas, monospace; vertical-align:middle;">
                                {{ $tk['code'] }}
                            </td>
                        @endif
                        <td style="border:1px solid #000; padding:1px 3px; font-weight:600;">{{ $iDef['label'] }}</td>
                        @if($idx === 0)
                            <td rowspan="3" style="border:1px solid #000; text-align:center; vertical-align:middle;">Visual</td>
                            <td rowspan="3" style="border:1px solid #000; text-align:center; vertical-align:middle;">1x/Shift</td>
                        @endif
                        <td style="border:1px solid #000; padding:1px 3px;">{{ $iDef['std'] }}</td>
                        @foreach($days as $day)
                            @for($sh = 1; $sh <= 3; $sh++)
                                @php $val = $itemData['cells'][$day['iso']][$sh] ?? null; @endphp
                                <td style="border:1px solid #000; text-align:center; font-weight:800; font-size:7px; padding:0; color:{{ $val === 'NO' ? '#dc2626' : '#047857' }}; {{ $val === 'NO' ? 'background:#fef2f2;' : '' }}">
                                    {{ $val ?? '' }}
                                </td>
                            @endfor
                        @endforeach
                        <td style="border:1px solid #000; padding:1px 3px; font-size:6.5px; overflow:hidden; text-overflow:ellipsis; white-space:nowrap;">
                            {{ $noteText }}
                        </td>
                    </tr>
                @endforeach
            @endforeach

            {{-- KETERANGAN + P I C ( Leader ) + Dikontrol ( Ka. Line ) --}}
            <tr style="height:22px;">
                <td colspan="3" rowspan="2" style="border:1px solid #000; vertical-align:top; padding:2px 4px; font-size:6.6px; line-height:1.25;">
                    <div style="font-weight:800; margin-bottom:1px;">Keterangan :</div>
                    <div>- Isi kolom Check/Shift dengan Status OK / NO.</div>
                    <div>- Isi Tindakan terhadap Penyimpangan pada kolom Catatan.</div>
                </td>
                <td colspan="2" style="border:1px solid #000; text-align:center; font-weight:700; background:#f8fafc; padding:2px;">
                    P I C ( Leader )
                </td>
                @foreach($days as $day)
                    @for($sh = 1; $sh <= 3; $sh++)
                        @php $ld = $day['leaders'][$sh] ?? null; @endphp
                        <td style="border:1px solid #000; text-align:center; font-size:5.8px; font-weight:700; padding:1px 0; overflow:hidden; text-overflow:ellipsis; white-space:nowrap;">
                            {{ $ld ? mb_substr($ld, 0, 5) : '' }}
                        </td>
                    @endfor
                @endforeach
                <td style="border:1px solid #000;"></td>
            </tr>
            <tr style="height:22px;">
                <td colspan="2" style="border:1px solid #000; text-align:center; font-weight:700; background:#f8fafc; padding:2px;">
                    Dikontrol ( Ka. Line )
                </td>
                @foreach($days as $day)
                    @for($sh = 1; $sh <= 3; $sh++)
                        @php $sp = $day['spv'][$sh] ?? null; @endphp
                        <td style="border:1px solid #000; text-align:center; font-size:5.8px; font-weight:700; padding:1px 0; color:#047857; overflow:hidden; text-overflow:ellipsis; white-space:nowrap;">
                            {{ $sp ? mb_substr($sp, 0, 5) : '' }}
                        </td>
                    @endfor
                @endforeach
                <td style="border:1px solid #000;"></td>
            </tr>
        </tbody>
    </table>

    {{-- FOOTER FORM --}}
    <div style="display:flex; justify-content:space-between; align-items:center; padding:3px 6px; font-size:8px; font-weight:800; color:#1e3a8a; border-top:1px solid #000;">
        <span>{{ $sheet['form_code'] }}</span>
        <span>PT. Elektroplating Superindo</span>
    </div>
</div>
