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
    $slotHours = $sheet['slot_hours'] ?? [0, 4, 8, 12, 16, 20];
    $sigs = $sheet['digital_signatures'] ?? [];
    $sigMgr = $sigs['manager'] ?? null;
    $sigSpv = $sigs['supervisor'] ?? null;
    $sigLead1 = $sigs['leaders'][0] ?? null;
    $sigLead2 = $sigs['leaders'][1] ?? null;
@endphp

<div class="fp-form-sheet bg-white text-black" style="border:1.5px solid #000; font-family: Arial, Helvetica, sans-serif;">
    {{-- HEADER FORM (PERSIS 11-CS.Filter Plt. / FES-PZ6-0-011-0225) --}}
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
            <td rowspan="3" style="border:1px solid #000; text-align:center; vertical-align:middle; padding:3px;">
                <div style="font-weight:900; font-size:11px; color:#b91c1c; line-height:1.1;">EPINDO</div>
                <div style="font-size:7.5px; font-weight:800; color:#1e3a8a; margin-top:2px;">ISO 9001</div>
            </td>
            <td style="border:1px solid #000; text-align:center; font-weight:800; font-size:14px; letter-spacing:0.4px; padding:3px;">
                {{ $sheet['title'] }}
            </td>
            <td style="border:1px solid #000; text-align:center; font-weight:700; font-size:8px; padding:2px;">Di ketahui</td>
            <td style="border:1px solid #000; text-align:center; font-weight:700; font-size:8px; padding:2px;">Di periksa</td>
            <td colspan="2" style="border:1px solid #000; text-align:center; font-weight:700; font-size:8px; padding:2px;">Di laporkan</td>
        </tr>
        <tr>
            <td style="border:1px solid #000; text-align:center; font-weight:800; font-size:11.5px; text-transform:uppercase; padding:2px;">
                {{ strtoupper($profile['name'] ?? 'LINE ZINC RACK 6') }}
            </td>
            @foreach([$sigMgr, $sigSpv, $sigLead1, $sigLead2] as $sigBox)
                <td rowspan="2" style="border:1px solid #000; text-align:center; vertical-align:middle; padding:2px; height:44px;">
                    @if($sigBox)
                        <div style="line-height:1.05;">
                            <span style="display:inline-block; padding:1px 3px; background:#ecfdf5; border:1px solid #6ee7b7; color:#047857; font-weight:700; font-size:5.5px; border-radius:2px;">✓ DIGITAL SIGN</span>
                            <div style="font-family:Georgia, serif; font-style:italic; font-weight:700; font-size:9.5px; margin:1px 0;">{{ $sigBox['short'] }}</div>
                            <div style="font-size:6px; font-weight:700; overflow:hidden; text-overflow:ellipsis; white-space:nowrap;">{{ $sigBox['name'] }}</div>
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
                    <span><b>Halaman :</b> 1 dari 1</span>
                </div>
            </td>
        </tr>
        <tr style="background:#f8fafc; font-size:7.5px; font-weight:700; text-align:center;">
            <td colspan="2" style="border:1px solid #000; text-align:left; padding:2px 8px; font-weight:400;">
                Sumber Data: Live ERP <b>checksheet_autonomous_mtc (Plating — Filter No.{{ $sheet['filter_no'] }})</b>
            </td>
            <td style="border:1px solid #000; padding:1.5px;">Ka. Produksi</td>
            <td style="border:1px solid #000; padding:1.5px;">Ka. Line</td>
            <td style="border:1px solid #000; padding:1.5px;">Leader 1</td>
            <td style="border:1px solid #000; padding:1.5px;">Leader 2</td>
        </tr>
    </table>

    {{-- TABEL UTAMA: 4 KOLOM METADATA + 42 SLOT (7 HARI x 6 SLOT 4-JAM) --}}
    <table style="width:100%; border-collapse:collapse; table-layout:fixed; font-size:7.5px;">
        <colgroup>
            <col style="width: 5.4%">
            <col style="width: 5.0%">
            <col style="width: 4.2%">
            <col style="width: 5.4%">
            @for($i = 0; $i < 42; $i++)
                <col style="width: {{ round(80 / 42, 4) }}%">
            @endfor
        </colgroup>
        <thead>
            <tr style="text-align:center; font-weight:700; background:#f8fafc;">
                <th rowspan="3" style="border:1px solid #000; padding:2px; line-height:1.1;">Control<br>Item</th>
                <th rowspan="3" style="border:1px solid #000; padding:2px; line-height:1.1;">Method<br>Check</th>
                <th rowspan="3" style="border:1px solid #000; padding:2px; line-height:1.1;">Frek.<br>Check</th>
                <th rowspan="3" style="border:1px solid #000; padding:2px;">Standard</th>
                @foreach($days as $day)
                    <th colspan="6" style="border:1px solid #000; padding:2px; font-size:8px; {{ $day['day_name'] === 'MINGGU' ? 'color:#dc2626;' : '' }}">
                        {{ $day['day_name'] }}
                    </th>
                @endforeach
            </tr>
            <tr style="text-align:center; font-weight:700;">
                @foreach($days as $day)
                    <th colspan="6" style="border:1px solid #000; padding:1px; font-size:8.5px; font-family:Consolas, monospace;">
                        {{ $day['day_num'] }}
                    </th>
                @endforeach
            </tr>
            <tr style="text-align:center; font-weight:700; background:#f8fafc;">
                @foreach($days as $day)
                    @foreach($slotHours as $hr)
                        <th style="border:1px solid #000; padding:1px 0; font-size:6.5px; font-family:Consolas, monospace;">
                            {{ str_pad((string) $hr, 2, '0', STR_PAD_LEFT) }}
                        </th>
                    @endforeach
                @endforeach
            </tr>
        </thead>
        <tbody>
            {{-- BARIS BANNER: FILTER PLATING No.1 / No.2 / No.3 --}}
            <tr style="background:#e2e8f0;">
                <td colspan="46" style="border:1px solid #000; font-weight:800; font-size:9px; padding:3px 6px; letter-spacing:0.3px;">
                    {{ $sheet['banner_label'] }}
                </td>
            </tr>

            {{-- 1. Power (Sumber Daya) --}}
            <tr style="text-align:center; height:26px;">
                <td style="border:1px solid #000; font-weight:700; padding:2px; line-height:1.1;">Power<br>(Sumber Daya)</td>
                <td style="border:1px solid #000; padding:2px; line-height:1.1; font-size:6.8px;">Lihat Lampu<br>Power di Panel</td>
                <td style="border:1px solid #000; padding:2px; line-height:1.1;">1x tiap<br>awal shift</td>
                <td style="border:1px solid #000; padding:2px; line-height:1.1; font-size:6.8px;">Lampu Hijau<br>Menyala (ON)</td>
                @foreach($days as $day)
                    @foreach($slotHours as $hr)
                        @php $v = $day['items']['power'][$hr] ?? null; @endphp
                        <td style="border:1px solid #000; font-size:7px; font-weight:800; padding:0; color:{{ $v === 'NO' ? '#dc2626' : '#047857' }}; {{ $v === 'NO' ? 'background:#fef2f2;' : '' }}">
                            {{ $v ?? '' }}
                        </td>
                    @endforeach
                @endforeach
            </tr>

            {{-- 2a. Motor — Sentuh / Bergetar (ON) --}}
            <tr style="text-align:center; height:22px;">
                <td rowspan="2" style="border:1px solid #000; font-weight:700; padding:2px; vertical-align:middle;">Motor</td>
                <td style="border:1px solid #000; padding:2px;">Sentuh</td>
                <td rowspan="2" style="border:1px solid #000; padding:2px; line-height:1.1; vertical-align:middle;">1x tiap<br>awal shift</td>
                <td style="border:1px solid #000; padding:2px;">Bergetar (ON)</td>
                @foreach($days as $day)
                    @foreach($slotHours as $hr)
                        @php $v = $day['items']['motor_sentuh'][$hr] ?? null; @endphp
                        <td style="border:1px solid #000; font-size:7px; font-weight:800; padding:0; color:{{ $v === 'NO' ? '#dc2626' : '#047857' }}; {{ $v === 'NO' ? 'background:#fef2f2;' : '' }}">
                            {{ $v ?? '' }}
                        </td>
                    @endforeach
                @endforeach
            </tr>

            {{-- 2b. Motor — Visual / Tidak ada Kebocoran --}}
            <tr style="text-align:center; height:22px;">
                <td style="border:1px solid #000; padding:2px;">Visual</td>
                <td style="border:1px solid #000; padding:2px; line-height:1.1;">Tidak ada<br>Kebocoran</td>
                @foreach($days as $day)
                    @foreach($slotHours as $hr)
                        @php $v = $day['items']['motor_visual'][$hr] ?? null; @endphp
                        <td style="border:1px solid #000; font-size:7px; font-weight:800; padding:0; color:{{ $v === 'NO' ? '#dc2626' : '#047857' }}; {{ $v === 'NO' ? 'background:#fef2f2;' : '' }}">
                            {{ $v ?? '' }}
                        </td>
                    @endforeach
                @endforeach
            </tr>

            {{-- 3. Presure Gauge --}}
            <tr style="text-align:center; height:22px;">
                <td style="border:1px solid #000; font-weight:700; padding:2px; line-height:1.1;">Presure Gauge</td>
                <td style="border:1px solid #000; padding:2px;">Visual</td>
                <td style="border:1px solid #000; padding:2px; line-height:1.1;">1x tiap<br>awal shift</td>
                <td style="border:1px solid #000; padding:2px;">Maks. 0,5 bar</td>
                @foreach($days as $day)
                    @foreach($slotHours as $hr)
                        @php $v = $day['items']['pressure'][$hr] ?? null; @endphp
                        <td style="border:1px solid #000; font-size:7px; font-weight:800; padding:0; color:{{ $v === 'NO' ? '#dc2626' : '#047857' }}; {{ $v === 'NO' ? 'background:#fef2f2;' : '' }}">
                            {{ $v ?? '' }}
                        </td>
                    @endforeach
                @endforeach
            </tr>

            {{-- 4. Piping --}}
            <tr style="text-align:center; height:22px;">
                <td style="border:1px solid #000; font-weight:700; padding:2px;">Piping</td>
                <td style="border:1px solid #000; padding:2px;">Visual</td>
                <td style="border:1px solid #000; padding:2px; line-height:1.1;">1x tiap<br>awal shift</td>
                <td style="border:1px solid #000; padding:2px; line-height:1.1;">Tidak ada<br>Kebocoran</td>
                @foreach($days as $day)
                    @foreach($slotHours as $hr)
                        @php $v = $day['items']['piping'][$hr] ?? null; @endphp
                        <td style="border:1px solid #000; font-size:7px; font-weight:800; padding:0; color:{{ $v === 'NO' ? '#dc2626' : '#047857' }}; {{ $v === 'NO' ? 'background:#fef2f2;' : '' }}">
                            {{ $v ?? '' }}
                        </td>
                    @endforeach
                @endforeach
            </tr>

            {{-- 5. Kinerja --}}
            <tr style="text-align:center; height:22px;">
                <td style="border:1px solid #000; font-weight:700; padding:2px;">Kinerja</td>
                <td style="border:1px solid #000; padding:2px;">Visual</td>
                <td style="border:1px solid #000; padding:2px; line-height:1.1;">1x tiap<br>awal shift</td>
                <td style="border:1px solid #000; padding:2px; line-height:1.1;">Larutan<br>tersirkulasi</td>
                @foreach($days as $day)
                    @foreach($slotHours as $hr)
                        @php $v = $day['items']['kinerja'][$hr] ?? null; @endphp
                        <td style="border:1px solid #000; font-size:7px; font-weight:800; padding:0; color:{{ $v === 'NO' ? '#dc2626' : '#047857' }}; {{ $v === 'NO' ? 'background:#fef2f2;' : '' }}">
                            {{ $v ?? '' }}
                        </td>
                    @endforeach
                @endforeach
            </tr>

            {{-- 6. Kebersihan --}}
            <tr style="text-align:center; height:22px;">
                <td style="border:1px solid #000; font-weight:700; padding:2px;">Kebersihan</td>
                <td style="border:1px solid #000; padding:2px;">Visual</td>
                <td style="border:1px solid #000; padding:2px; line-height:1.1;">1x tiap<br>awal shift</td>
                <td style="border:1px solid #000; padding:2px;">Tidak Kotor</td>
                @foreach($days as $day)
                    @foreach($slotHours as $hr)
                        @php $v = $day['items']['kebersihan'][$hr] ?? null; @endphp
                        <td style="border:1px solid #000; font-size:7px; font-weight:800; padding:0; color:{{ $v === 'NO' ? '#dc2626' : '#047857' }}; {{ $v === 'NO' ? 'background:#fef2f2;' : '' }}">
                            {{ $v ?? '' }}
                        </td>
                    @endforeach
                @endforeach
            </tr>

            {{-- KETERANGAN & CATATAN PER HARI --}}
            <tr style="height:54px;">
                <td colspan="4" style="border:1px solid #000; vertical-align:top; padding:3px 4px; font-size:6.8px; line-height:1.25;">
                    <div style="font-weight:800; margin-bottom:2px;">Keterangan :</div>
                    <div>- Isi kolom hasil pengecekan dengan status OK / NO.</div>
                    <div>- Isi kolom hasil pengecekan Presure gauge dengan Aktual pembacaan.</div>
                    <div>- Isi Tindakan terhadap kondisi tidak standard, pada kolom Catatan.</div>
                </td>
                @foreach($days as $day)
                    <td colspan="6" style="border:1px solid #000; vertical-align:top; padding:2px 3px; font-size:6.8px; line-height:1.2;">
                        <div style="font-weight:700; color:#475569;">Catatan :</div>
                        <div>{{ implode('; ', array_values($day['notes'])) }}</div>
                    </td>
                @endforeach
            </tr>

            {{-- DI CEK ( LEADER SHIFT ) — 42 SLOT --}}
            <tr style="text-align:center; height:22px;">
                <td colspan="4" style="border:1px solid #000; font-weight:700; background:#f8fafc; padding:2px;">Di cek ( Leader Shift )</td>
                @foreach($days as $day)
                    @foreach($slotHours as $hr)
                        @php $ld = $day['leaders'][$hr] ?? null; @endphp
                        <td style="border:1px solid #000; font-size:6px; font-weight:700; padding:1px 0; overflow:hidden; text-overflow:ellipsis; white-space:nowrap;">
                            {{ $ld ? mb_substr($ld, 0, 5) : '' }}
                        </td>
                    @endforeach
                @endforeach
            </tr>

            {{-- DI PERIKSA ( KEPALA LINE ) — 21 SHIFT --}}
            <tr style="text-align:center; height:22px;">
                <td colspan="4" style="border:1px solid #000; font-weight:700; background:#f8fafc; padding:2px;">Di periksa ( Kepala Line )</td>
                @foreach($days as $day)
                    @for($sh = 0; $sh < 3; $sh++)
                        @php $sp = $day['spv_shifts'][$sh] ?? null; @endphp
                        <td colspan="2" style="border:1px solid #000; font-size:6.5px; font-weight:700; padding:1px; color:#047857;">
                            {{ $sp ?? '' }}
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
