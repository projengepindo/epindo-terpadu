@php
    /** @var array $sheet */
    /** @var array $profile */
    $monthsId = [
        1 => 'Januari', 2 => 'Februari', 3 => 'Maret', 4 => 'April',
        5 => 'Mei', 6 => 'Juni', 7 => 'Juli', 8 => 'Agustus',
        9 => 'September', 10 => 'Oktober', 11 => 'November', 12 => 'Desember',
    ];
    $periodeLabel = ($monthsId[$sheet['month']] ?? '').' '.$sheet['year'];
    $yTicks = $sheet['y_ticks'] ?? [94, 90, 86, 82, 78, 74, 70, 66];
    $tickCount = max(2, count($yTicks));
    $days = $sheet['days'] ?? [];
    $slotHours = $sheet['slot_hours'] ?? [0, 4, 8, 12, 16, 20];
    $plotPoints = $sheet['plot_points'] ?? [];
    $pageNumber = $pageNumber ?? 1;
    $pageTotal = $pageTotal ?? 1;
    $sigs = $sheet['digital_signatures'] ?? [];
    $sigMgr = $sigs['manager'] ?? null;
    $sigSpv = $sigs['supervisor'] ?? null;
    $sigLead1 = $sigs['leaders'][0] ?? null;
    $sigLead2 = $sigs['leaders'][1] ?? null;

    $svgW = 1000;
    $svgH = 190;
    $rowStepY = $svgH / ($tickCount - 1);
    $polyPoints = [];
    foreach ($plotPoints as $pt) {
        $px = round(($pt['x_pct'] / 100.0) * $svgW, 2);
        $py = round(($pt['y_pct'] / 100.0) * $svgH, 2);
        $polyPoints[] = "{$px},{$py}";
    }
    $polyStr = implode(' ', $polyPoints);
    $stdMaxY = round((($sheet['std_max_y_pct'] ?? 14.286) / 100.0) * $svgH, 2);
    $stdMinY = round((($sheet['std_min_y_pct'] ?? 85.714) / 100.0) * $svgH, 2);
@endphp

<div class="oven-form-sheet bg-white text-black" style="border:1.5px solid #000; font-family: Arial, Helvetica, sans-serif;">
    {{-- HEADER FORM (PERSIS FES-PZ6-0-008-0225) --}}
    <table style="width:100%; border-collapse:collapse; table-layout:fixed; font-size:9.5px;">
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
            <td style="border:1px solid #000; text-align:center; font-weight:800; font-size:15px; letter-spacing:0.4px; padding:3px;">
                {{ $sheet['title'] }}
            </td>
            <td style="border:1px solid #000; text-align:center; font-weight:700; font-size:8.5px; padding:2px;">Di ketahui</td>
            <td style="border:1px solid #000; text-align:center; font-weight:700; font-size:8.5px; padding:2px;">Di periksa</td>
            <td colspan="2" style="border:1px solid #000; text-align:center; font-weight:700; font-size:8.5px; padding:2px;">Di laporkan</td>
        </tr>
        <tr>
            <td style="border:1px solid #000; text-align:center; font-weight:800; font-size:12px; text-transform:uppercase; padding:2px;">
                {{ strtoupper($profile['name'] ?? 'LINE ZINC RACK 6') }}
            </td>
            @foreach([$sigMgr, $sigSpv, $sigLead1, $sigLead2] as $sigBox)
                <td rowspan="2" style="border:1px solid #000; text-align:center; vertical-align:middle; padding:2px; height:48px;">
                    @if($sigBox)
                        <div style="line-height:1.1;">
                            <span style="display:inline-block; padding:1px 3px; background:#ecfdf5; border:1px solid #6ee7b7; color:#047857; font-weight:700; font-size:6px; border-radius:2px;">✓ DIGITAL SIGN</span>
                            <div style="font-family:Georgia, serif; font-style:italic; font-weight:700; font-size:10px; margin:2px 0;">{{ $sigBox['short'] }}</div>
                            <div style="font-size:6.5px; font-weight:700; overflow:hidden; text-overflow:ellipsis; white-space:nowrap;">{{ $sigBox['name'] }}</div>
                            <div style="font-size:5.5px; font-family:Consolas, monospace; color:#475569;">{{ $sigBox['signed_at'] }} · #{{ $sigBox['hash'] }}</div>
                        </div>
                    @endif
                </td>
            @endforeach
        </tr>
        <tr>
            <td style="border:1px solid #000; padding:2px 8px; font-size:9.5px;">
                <div style="display:flex; justify-content:space-between; align-items:center; gap:8px;">
                    <span><b>Periode :</b> {{ $periodeLabel }}</span>
                    <span><b>Minggu ke :</b> {{ $sheet['week'] }}</span>
                    <span><b>Halaman :</b> {{ $pageNumber }} dari {{ $pageTotal }}</span>
                </div>
            </td>
        </tr>
        <tr style="background:#f8fafc; font-size:8px; font-weight:700; text-align:center;">
            <td colspan="2" style="border:1px solid #000; text-align:left; padding:2px 8px; font-weight:400;">
                Rentang: <b>{{ \Carbon\Carbon::parse($sheet['selected_week']['start'])->format('d M Y') }} – {{ \Carbon\Carbon::parse($sheet['selected_week']['end'])->format('d M Y') }}</b>
                &nbsp;|&nbsp; Standar QCPC Temperatur: <b>{{ number_format($sheet['std_min'], 0) }} – {{ number_format($sheet['std_max'], 0) }} °C</b>
            </td>
            <td style="border:1px solid #000; padding:2px;">Ka. Produksi</td>
            <td style="border:1px solid #000; padding:2px;">Ka. Line</td>
            <td style="border:1px solid #000; padding:2px;">Leader 1</td>
            <td style="border:1px solid #000; padding:2px;">Leader 2</td>
        </tr>
    </table>

    {{-- TABEL UTAMA: 4 KOLOM METADATA + 42 SLOT (7 HARI x 6 SLOT 4-JAM) --}}
    <table style="width:100%; border-collapse:collapse; table-layout:fixed; font-size:8px;">
        <colgroup>
            <col style="width: 4.6%">
            <col style="width: 4.6%">
            <col style="width: 4.6%">
            <col style="width: 4.2%">
            @for($i = 0; $i < 42; $i++)
                <col style="width: {{ round(82 / 42, 4) }}%">
            @endfor
        </colgroup>
        <thead>
            <tr style="text-align:center; font-weight:700; background:#f8fafc;">
                <th rowspan="3" style="border:1px solid #000; padding:2px; line-height:1.15;">Control<br>Item</th>
                <th rowspan="3" style="border:1px solid #000; padding:2px; line-height:1.15;">Method<br>Check</th>
                <th rowspan="3" style="border:1px solid #000; padding:2px; line-height:1.15;">Frek.<br>Check</th>
                <th rowspan="3" style="border:1px solid #000; padding:2px;">Standard</th>
                @foreach($days as $day)
                    <th colspan="6" style="border:1px solid #000; padding:2px; font-size:8.5px; {{ $day['day_name'] === 'MINGGU' ? 'color:#dc2626;' : '' }}">
                        {{ $day['day_name'] }}
                    </th>
                @endforeach
            </tr>
            <tr style="text-align:center; font-weight:700;">
                @foreach($days as $day)
                    <th colspan="6" style="border:1px solid #000; padding:1px; font-size:9px; font-family:Consolas, monospace;">
                        {{ $day['day_num'] }}
                    </th>
                @endforeach
            </tr>
            <tr style="text-align:center; font-weight:700; background:#f8fafc;">
                @foreach($days as $day)
                    @foreach($slotHours as $hr)
                        <th style="border:1px solid #000; padding:1px 0; font-size:7px; font-family:Consolas, monospace;">
                            {{ str_pad((string) $hr, 2, '0', STR_PAD_LEFT) }}
                        </th>
                    @endforeach
                @endforeach
            </tr>
        </thead>
        <tbody>
            {{-- BARIS GRAFIK TEMPERATUR (≥94 s/d ≤66) --}}
            <tr>
                <td style="border:1px solid #000; text-align:center; font-weight:700; vertical-align:middle; padding:2px;">Temperatur<br>(°C)</td>
                <td style="border:1px solid #000; text-align:center; vertical-align:middle; padding:2px;">Lihat<br>Display</td>
                <td style="border:1px solid #000; text-align:center; vertical-align:middle; padding:2px;">Setiap<br>4 jam</td>
                <td style="border:1px solid #000; padding:0; vertical-align:top;">
                    <div style="height:190px; display:flex; flex-direction:column; justify-content:space-between; text-align:center; font-family:Consolas, monospace; font-size:7.5px; font-weight:700; padding:1px 0;">
                        @foreach($yTicks as $tIdx => $tick)
                            @php
                                $lbl = $tIdx === 0 ? '≥'.(int)$tick : ($tIdx === count($yTicks) - 1 ? '≤'.(int)$tick : (string)(int)$tick);
                                $isStdTick = ((float)$tick === (float)$sheet['std_max'] || (float)$tick === (float)$sheet['std_min']);
                            @endphp
                            <div style="line-height:1; {{ $isStdTick ? 'color:#dc2626; font-weight:800;' : '' }}">{{ $lbl }}</div>
                        @endforeach
                    </div>
                </td>
                <td colspan="42" style="border:1px solid #000; padding:0; position:relative; height:190px;">
                    <svg viewBox="0 0 {{ $svgW }} {{ $svgH }}" preserveAspectRatio="none" style="display:block; width:100%; height:190px;">
                        {{-- Grid horizontal per tick --}}
                        @for($r = 0; $r < $tickCount; $r++)
                            @php $gy = round($r * $rowStepY, 2); @endphp
                            <line x1="0" y1="{{ $gy }}" x2="{{ $svgW }}" y2="{{ $gy }}" stroke="#cbd5e1" stroke-width="0.8" />
                        @endfor
                        {{-- Grid vertikal 42 kolom (tebal per hari) --}}
                        @for($c = 1; $c < 42; $c++)
                            @php $gx = round(($c / 42.0) * $svgW, 2); $isDayEdge = ($c % 6 === 0); @endphp
                            <line x1="{{ $gx }}" y1="0" x2="{{ $gx }}" y2="{{ $svgH }}"
                                stroke="{{ $isDayEdge ? '#334155' : '#e2e8f0' }}"
                                stroke-width="{{ $isDayEdge ? '1.3' : '0.7' }}" />
                        @endfor
                        {{-- Garis Merah Standar Atas & Bawah QCPC --}}
                        <line x1="0" y1="{{ $stdMaxY }}" x2="{{ $svgW }}" y2="{{ $stdMaxY }}" stroke="#dc2626" stroke-width="2.2" />
                        <line x1="0" y1="{{ $stdMinY }}" x2="{{ $svgW }}" y2="{{ $stdMinY }}" stroke="#dc2626" stroke-width="2.2" />
                        {{-- Garis Plot Aktual Temperatur --}}
                        @if($polyStr !== '')
                            <polyline fill="none" stroke="#1d4ed8" stroke-width="2.2" points="{{ $polyStr }}" />
                        @endif
                        @foreach($plotPoints as $pt)
                            @php
                                $px = round(($pt['x_pct'] / 100.0) * $svgW, 2);
                                $py = round(($pt['y_pct'] / 100.0) * $svgH, 2);
                            @endphp
                            <circle cx="{{ $px }}" cy="{{ $py }}" r="3.2" fill="{{ $pt['oos'] ? '#dc2626' : '#1d4ed8' }}" stroke="#ffffff" stroke-width="0.8" />
                        @endforeach
                    </svg>
                </td>
            </tr>

            {{-- HASIL CEK TEMPERATUR (42 SLOT) --}}
            <tr style="text-align:center; height:22px;">
                <td colspan="4" style="border:1px solid #000; font-weight:700; background:#f8fafc; padding:2px;">Hasil Cek</td>
                @foreach($days as $day)
                    @foreach($slotHours as $hr)
                        @php
                            $val = $day['slots'][$hr];
                            $isOos = $val !== null && ($val < $sheet['std_min'] || $val > $sheet['std_max']);
                        @endphp
                        <td style="border:1px solid #000; font-family:Consolas, monospace; font-size:7px; font-weight:700; padding:1px 0; {{ $isOos ? 'color:#dc2626; background:#fef2f2;' : '' }}">
                            {{ $val !== null ? number_format((float)$val, 0) : '' }}
                        </td>
                    @endforeach
                @endforeach
            </tr>

            {{-- AIR BLOWER (DARI AUTONOMOUS MAINTENANCE — 42 SLOT) --}}
            <tr style="text-align:center; height:22px;">
                <td style="border:1px solid #000; font-weight:700; padding:2px;">Air Blower</td>
                <td style="border:1px solid #000; padding:2px;">Di lihat</td>
                <td style="border:1px solid #000; padding:2px;">Setiap 4 jam</td>
                <td style="border:1px solid #000; padding:2px;">Fan On</td>
                @foreach($days as $day)
                    @foreach($slotHours as $hr)
                        @php $bv = $day['blower'][$hr] ?? null; @endphp
                        <td style="border:1px solid #000; font-size:7px; font-weight:800; padding:1px 0; color:{{ $bv === 'NO' ? '#dc2626' : '#047857' }};">
                            {{ $bv ?? '' }}
                        </td>
                    @endforeach
                @endforeach
            </tr>

            {{-- PINTU OVEN (DARI AUTONOMOUS MAINTENANCE — 1X TIAP AWAL SHIFT = 3 SHIFT/HARI) --}}
            <tr style="text-align:center; height:24px;">
                <td style="border:1px solid #000; font-weight:700; padding:2px;">Pintu Oven</td>
                <td style="border:1px solid #000; padding:2px;">Di lihat</td>
                <td style="border:1px solid #000; padding:2px; line-height:1.1;">1x tiap<br>awal shift</td>
                <td style="border:1px solid #000; padding:2px; line-height:1.1;">Rapat/Tidak<br>ada rusak</td>
                @foreach($days as $day)
                    @for($sh = 0; $sh < 3; $sh++)
                        @php $pv = $day['pintu'][$sh] ?? null; @endphp
                        <td colspan="2" style="border:1px solid #000; font-size:7.5px; font-weight:800; padding:1px; color:{{ $pv === 'NO' ? '#dc2626' : '#047857' }};">
                            {{ $pv ?? '' }}
                        </td>
                    @endfor
                @endforeach
            </tr>

            {{-- KETERANGAN & CATATAN PER HARI --}}
            <tr style="height:56px;">
                <td colspan="4" style="border:1px solid #000; vertical-align:top; padding:3px 4px; font-size:7px; line-height:1.3;">
                    <div style="font-weight:800; margin-bottom:2px;">Keterangan :</div>
                    <div>- Isi kolom Hasil Check Temperatur sesuai dengan Hasil pengecekan.</div>
                    <div>- Isi kolom Air Blower &amp; Pintu Oven dengan status OK / NO.</div>
                    <div>- Isi Tindakan terhadap Penyimpangan pada kolom Catatan.</div>
                </td>
                @foreach($days as $day)
                    <td colspan="6" style="border:1px solid #000; vertical-align:top; padding:2px 3px; font-size:7px; line-height:1.25;">
                        <div style="font-weight:700; color:#475569;">Catatan :</div>
                        <div>{{ implode('; ', array_values($day['notes'])) }}</div>
                    </td>
                @endforeach
            </tr>

            {{-- DI CEK (LEADER LINE) --}}
            <tr style="text-align:center; height:22px;">
                <td colspan="4" style="border:1px solid #000; font-weight:700; background:#f8fafc; padding:2px;">Di cek ( Leader Line )</td>
                @foreach($days as $day)
                    @foreach($slotHours as $hr)
                        <td style="border:1px solid #000; font-size:6.5px; font-weight:700; padding:1px 0; overflow:hidden;">
                            {{ $day['leaders'][$hr] ? \Illuminate\Support\Str::limit($day['leaders'][$hr], 5, '') : '' }}
                        </td>
                    @endforeach
                @endforeach
            </tr>

            {{-- DI PERIKSA (KEPALA LINE) --}}
            <tr style="text-align:center; height:22px;">
                <td colspan="4" style="border:1px solid #000; font-weight:700; background:#f8fafc; padding:2px;">Di periksa ( Kepala Line )</td>
                @foreach($days as $day)
                    @for($sh = 0; $sh < 3; $sh++)
                        <td colspan="2" style="border:1px solid #000; font-size:7px; font-weight:700; padding:1px; color:#047857;">
                            {{ $day['spv_shifts'][$sh] ?? '' }}
                        </td>
                    @endfor
                @endforeach
            </tr>
        </tbody>
    </table>

    {{-- FOOTER NOMOR FORM --}}
    <div style="display:flex; justify-content:space-between; align-items:center; padding:3px 6px; font-size:8px; font-weight:800; color:#1e3a8a; border-top:1px solid #000;">
        <span>{{ $sheet['form_code'] }}</span>
        <span>PT. Elektroplating Superindo</span>
    </div>
</div>
