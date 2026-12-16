@php
    /** @var array $sheet */
    /** @var array $profile */
    $monthsId = [
        1 => 'Januari', 2 => 'Februari', 3 => 'Maret', 4 => 'April',
        5 => 'Mei', 6 => 'Juni', 7 => 'Juli', 8 => 'Agustus',
        9 => 'September', 10 => 'Oktober', 11 => 'November', 12 => 'Desember',
    ];
    $periodeLabel = ($monthsId[$sheet['month']] ?? '').' '.$sheet['year'];
    $yTicks = $sheet['y_ticks'] ?? [];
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

    // Koordinat SVG 1000x200 untuk plot pH presisi di atas 42 kolom
    $svgW = 1000;
    $svgH = 200;
    $rowStepY = $svgH / ($tickCount - 1);
    $polyPoints = [];
    foreach ($plotPoints as $pt) {
        $px = round(($pt['x_pct'] / 100.0) * $svgW, 2);
        $py = round(($pt['y_pct'] / 100.0) * $svgH, 2);
        $polyPoints[] = "{$px},{$py}";
    }
    $polyStr = implode(' ', $polyPoints);
@endphp

<div class="ph-form-sheet bg-white text-black border-[1.5px] border-black font-sans select-none">
    {{-- HEADER FORM (PERSIS FES-PZ6-0-007-0225) --}}
    <table class="w-full border-collapse table-fixed text-[10px]">
        <colgroup>
            <col style="width: 9%">
            <col style="width: 63%">
            <col style="width: 7%">
            <col style="width: 7%">
            <col style="width: 7%">
            <col style="width: 7%">
        </colgroup>
        <tr>
            <td rowspan="3" class="border border-black text-center align-middle p-1">
                <div class="font-black text-[10px] tracking-tight leading-tight">EPINDO</div>
                <div class="text-[7.5px] font-bold mt-0.5">ISO 9001</div>
            </td>
            <td class="border border-black text-center font-extrabold text-[15px] tracking-wide py-1">
                {{ $sheet['chromate']['title'] }}
            </td>
            <td class="border border-black text-center font-bold text-[8.5px] py-0.5">Di ketahui</td>
            <td class="border border-black text-center font-bold text-[8.5px] py-0.5">Di periksa</td>
            <td colspan="2" class="border border-black text-center font-bold text-[8.5px] py-0.5">Di laporkan</td>
        </tr>
        <tr>
            <td class="border border-black text-center font-extrabold text-[12px] uppercase py-0.5">
                {{ strtoupper($profile['name']) }}
            </td>
            @foreach([$sigMgr, $sigSpv, $sigLead1, $sigLead2] as $sigBox)
                <td rowspan="2" class="border border-black text-center align-middle px-0.5 py-0.5 h-14">
                    @if($sigBox)
                        <div class="flex flex-col items-center justify-center leading-none">
                            <span class="px-1 py-0.2 rounded bg-emerald-50 border border-emerald-300 text-emerald-700 font-bold text-[6.5px] tracking-tight">
                                ✓ DIGITAL SIGN
                            </span>
                            <div class="my-0.5 text-[11px] text-slate-900 font-serif italic font-bold truncate max-w-full" style="font-family: Georgia, 'Times New Roman', serif;">
                                {{ $sigBox['short'] }}
                            </div>
                            <div class="text-[6.5px] font-bold text-slate-800 truncate max-w-full">{{ $sigBox['name'] }}</div>
                            <div class="text-[6px] font-mono text-slate-500">{{ $sigBox['signed_at'] }} · #{{ $sigBox['hash'] }}</div>
                        </div>
                    @endif
                </td>
            @endforeach
        </tr>
        <tr>
            <td class="border border-black px-2 py-0.5 text-[10px]">
                <div class="flex items-center justify-between gap-2">
                    <span><b>Periode :</b> <span class="underline decoration-dotted font-semibold">{{ $periodeLabel }}</span></span>
                    <span><b>Minggu ke :</b> <span class="font-bold px-1">{{ $sheet['week'] }}</span></span>
                    <span><b>Halaman :</b> {{ $pageNumber }} dari {{ $pageTotal }}</span>
                </div>
            </td>
        </tr>
        <tr class="text-[8px] font-bold text-center bg-slate-50">
            <td colspan="2" class="border border-black text-left px-2 py-0.5 font-normal text-[8.5px]">
                Rentang Tanggal: <b>{{ \Carbon\Carbon::parse($sheet['selected_week']['start'])->format('d M Y') }} – {{ \Carbon\Carbon::parse($sheet['selected_week']['end'])->format('d M Y') }}</b>
                &nbsp;|&nbsp; Standar QCPC: <b>{{ number_format($sheet['std_min'], 1, ',', '') }} – {{ number_format($sheet['std_max'], 1, ',', '') }}</b>
            </td>
            <td class="border border-black py-0.5">Ka. Produksi</td>
            <td class="border border-black py-0.5">Ka. Line</td>
            <td class="border border-black py-0.5">Leader 1</td>
            <td class="border border-black py-0.5">Leader 2</td>
        </tr>
    </table>

    {{-- TABEL UTAMA: 4 KOLOM METADATA + 42 SLOT (7 HARI x 6 SLOT 4-JAM) --}}
    <table class="w-full border-collapse table-fixed text-[8.5px]">
        <colgroup>
            <col style="width: 4.5%">
            <col style="width: 4.5%">
            <col style="width: 4.5%">
            <col style="width: 4.5%">
            @for($i = 0; $i < 42; $i++)
                <col style="width: {{ round(82 / 42, 4) }}%">
            @endfor
        </colgroup>

        {{-- HEADER HARI & TANGGAL & JAM --}}
        <thead>
            <tr class="text-center font-bold">
                <th rowspan="3" class="border border-black px-0.5 py-1 leading-tight">Control<br>Item</th>
                <th rowspan="3" class="border border-black px-0.5 py-1 leading-tight">Method<br>Check</th>
                <th rowspan="3" class="border border-black px-0.5 py-1 leading-tight">Frek.<br>Check</th>
                <th rowspan="3" class="border border-black px-0.5 py-1 leading-tight">Standard</th>
                @foreach($days as $day)
                    <th colspan="6" class="border border-black py-0.5 text-[9px] font-extrabold">{{ $day['day_name'] }}</th>
                @endforeach
            </tr>
            <tr class="text-center font-bold">
                @foreach($days as $day)
                    <th colspan="6" class="border border-black py-0.5 text-[10px] font-mono {{ $day['in_month'] ? 'text-black' : 'text-slate-400' }}">
                        {{ $day['day_num'] }}
                    </th>
                @endforeach
            </tr>
            <tr class="text-center font-mono text-[7.5px] bg-slate-50">
                @foreach($days as $day)
                    @foreach($slotHours as $sh)
                        <th class="border border-black py-0.5 font-semibold">{{ sprintf('%02d', $sh) }}</th>
                    @endforeach
                @endforeach
            </tr>
        </thead>

        <tbody>
            {{-- AREA GRAFIK pH (PLOT GARIS + GARIS MERAH STD ATAS & STD BAWAH) --}}
            <tr>
                <td class="border border-black text-center font-extrabold text-[11px] align-middle">pH</td>
                <td class="border border-black text-center text-[8px] align-middle leading-tight px-0.5">Pakai pH<br>paper /<br>meter</td>
                <td class="border border-black text-center text-[8px] align-middle leading-tight px-0.5">Setiap<br>4 jam</td>
                {{-- Kolom skala Y Standard --}}
                <td class="border border-black p-0 align-top relative" style="height: 196px;">
                    <div class="h-full flex flex-col justify-between py-0.5 pr-1 text-right font-mono text-[8px] leading-none">
                        @foreach($yTicks as $tk)
                            <div class="{{ ($tk['is_max'] || $tk['is_min']) ? 'text-rose-700 font-extrabold' : 'text-slate-800' }}">
                                {{ $tk['label'] }}
                            </div>
                        @endforeach
                    </div>
                </td>
                {{-- 42 Kolom Grid + SVG Line Chart --}}
                <td colspan="42" class="border border-black p-0 relative align-top" style="height: 196px;">
                    <svg viewBox="0 0 {{ $svgW }} {{ $svgH }}" preserveAspectRatio="none" class="w-full h-full block">
                        {{-- Garis vertikal 42 slot (tebal tiap batas hari) --}}
                        @for($c = 1; $c < 42; $c++)
                            @php $xLine = round(($c / 42.0) * $svgW, 2); @endphp
                            <line x1="{{ $xLine }}" y1="0" x2="{{ $xLine }}" y2="{{ $svgH }}"
                                  stroke="{{ $c % 6 === 0 ? '#111827' : '#cbd5e1' }}"
                                  stroke-width="{{ $c % 6 === 0 ? '1.2' : '0.6' }}" />
                        @endfor

                        {{-- Garis horizontal skala pH (Merah tebal di std_max & std_min, putus-putus di tengah) --}}
                        @foreach($yTicks as $tIdx => $tk)
                            @php
                                $yLine = round($tIdx * $rowStepY, 2);
                                $isLimit = $tk['is_max'] || $tk['is_min'];
                                $isDashed = ! $isLimit && $tIdx > 0 && $tIdx < ($tickCount - 1) && ($tIdx % 2 === 0);
                            @endphp
                            <line x1="0" y1="{{ $yLine }}" x2="{{ $svgW }}" y2="{{ $yLine }}"
                                  stroke="{{ $isLimit ? '#dc2626' : '#64748b' }}"
                                  stroke-width="{{ $isLimit ? '2.2' : ($isDashed ? '0.9' : '0.5') }}"
                                  @if($isDashed) stroke-dasharray="5,4" @endif />
                        @endforeach

                        {{-- Garis tren pH aktual --}}
                        @if(count($polyPoints) > 1)
                            <polyline points="{{ $polyStr }}" fill="none" stroke="#111827" stroke-width="2.2" stroke-linejoin="round" stroke-linecap="round" />
                        @endif

                        {{-- Titik data aktual (Merah jika OOS, Hitam/Hijau jika OK) --}}
                        @foreach($plotPoints as $pt)
                            @php
                                $cx = round(($pt['x_pct'] / 100.0) * $svgW, 2);
                                $cy = round(($pt['y_pct'] / 100.0) * $svgH, 2);
                            @endphp
                            <circle cx="{{ $cx }}" cy="{{ $cy }}" r="{{ $pt['oos'] ? '4.5' : '3.2' }}"
                                    fill="{{ $pt['oos'] ? '#dc2626' : '#111827' }}" stroke="#ffffff" stroke-width="1">
                                <title>{{ $pt['label'] }}: pH {{ number_format($pt['ph'], 2, ',', '') }} ({{ $pt['oos'] ? 'OOS' : 'OK' }})</title>
                            </circle>
                        @endforeach
                    </svg>
                </td>
            </tr>

            {{-- HASIL CEK pH AWAL --}}
            <tr>
                <td colspan="4" class="border border-black text-center font-bold py-1.5 text-[9px]">Hasil Cek pH Awal</td>
                @foreach($days as $day)
                    @foreach($slotHours as $sh)
                        @php $cell = $day['slots'][$sh]; @endphp
                        <td class="border border-black text-center font-mono text-[8px] py-1 px-0 leading-none {{ ($cell['oos'] ?? false) ? 'bg-rose-100 text-rose-800 font-extrabold' : 'font-bold text-slate-900' }}"
                            @if($cell) title="{{ $day['day_name'] }} {{ $day['day_num'] }} ({{ $cell['time'] }}) - {{ $cell['full_pic'] }}" @endif>
                            {{ $cell && $cell['ph'] !== null ? number_format($cell['ph'], 1, ',', '') : '' }}
                        </td>
                    @endforeach
                @endforeach
            </tr>

            {{-- PENAMBAHAN HNO3 --}}
            <tr>
                <td colspan="4" class="border border-black text-center font-bold py-1.5 text-[9px]">Penambahan HNO3</td>
                @foreach($days as $day)
                    @foreach($slotHours as $sh)
                        <td class="border border-black text-center font-mono text-[7px] py-1 px-0">
                            {{ $day['hno3'][$sh] ?? '' }}
                        </td>
                    @endforeach
                @endforeach
            </tr>

            {{-- PENAMBAHAN CHEMICAL HARIAN (1 BARIS TERPISAH PER CHEMICAL DALAM SATUAN LITER PER TANGGAL) --}}
            @php $chemRows = $sheet['chemical_rows'] ?? []; @endphp
            @forelse($chemRows as $cRow)
                <tr class="bg-sky-50/35">
                    <td colspan="4" class="border border-black text-center font-bold py-1.5 px-1 text-[8.5px] leading-tight">
                        Penambahan {{ $cRow['name'] }} (L)
                    </td>
                    @foreach($days as $day)
                        @php $cDay = $cRow['by_date'][$day['date']] ?? null; @endphp
                        <td colspan="6" class="border border-black text-center font-mono py-1.5 text-[9px] {{ $cDay ? 'font-extrabold text-blue-700' : 'text-slate-300' }}">
                            {{ $cDay ? number_format($cDay['qty'], 2, ',', '.').' L' : '' }}
                        </td>
                    @endforeach
                </tr>
            @empty
                <tr class="bg-sky-50/35">
                    <td colspan="4" class="border border-black text-center font-bold py-1.5 text-[8.5px]">Penambahan Chemical (L)</td>
                    @foreach($days as $day)
                        <td colspan="6" class="border border-black text-center font-mono py-1.5 text-[8.5px] text-slate-300"></td>
                    @endforeach
                </tr>
            @endforelse

            {{-- HASIL CEK pH AKHIR --}}
            <tr>
                <td colspan="4" class="border border-black text-center font-bold py-1.5 text-[9px]">Hasil Cek pH Akhir</td>
                @foreach($days as $day)
                    @foreach($slotHours as $sh)
                        <td class="border border-black text-center font-mono text-[8px] py-1 px-0">
                            {{ $day['ph_akhir'][$sh] ?? '' }}
                        </td>
                    @endforeach
                @endforeach
            </tr>

            {{-- LEVEL LARUTAN (2 SHIFT / HARI) --}}
            <tr>
                <td class="border border-black text-center font-bold text-[8px] leading-tight py-1">Level<br>Larutan</td>
                <td class="border border-black text-center text-[8px]">Visual</td>
                <td class="border border-black text-center text-[7.5px] leading-tight">1x tiap<br>awal shift</td>
                <td class="border border-black text-center text-[7.5px] leading-tight">Sesuai<br>Tanda Level</td>
                @foreach($days as $day)
                    @foreach([1, 2] as $sHalf)
                        @php $st = $day['am']['level'][$sHalf]; @endphp
                        <td colspan="3" class="border border-black text-center font-bold text-[9px] {{ $st === 'NG' ? 'text-rose-700 bg-rose-50' : 'text-slate-900' }}">
                            {{ $st ?? '' }}
                        </td>
                    @endforeach
                @endforeach
            </tr>

            {{-- BAK PROSES --}}
            <tr>
                <td class="border border-black text-center font-bold text-[8px] leading-tight py-1">Bak<br>proses</td>
                <td class="border border-black text-center text-[8px]">Di lihat</td>
                <td class="border border-black text-center text-[7.5px] leading-tight">tiap awal<br>shift</td>
                <td class="border border-black text-center text-[7px] leading-tight">Tidak Bocor/<br>Lantai kering</td>
                @foreach($days as $day)
                    @foreach([1, 2] as $sHalf)
                        @php $st = $day['am']['bak'][$sHalf]; @endphp
                        <td colspan="3" class="border border-black text-center font-bold text-[9px] {{ $st === 'NG' ? 'text-rose-700 bg-rose-50' : 'text-slate-900' }}">
                            {{ $st ?? '' }}
                        </td>
                    @endforeach
                @endforeach
            </tr>

            {{-- AGITASI --}}
            <tr>
                <td class="border border-black text-center font-bold text-[8px] py-1">Agitasi</td>
                <td class="border border-black text-center text-[8px]">Visual</td>
                <td class="border border-black text-center text-[7.5px] leading-tight">1x tiap<br>awal shift</td>
                <td class="border border-black text-center text-[7px] leading-tight">Gelembung<br>udara merata</td>
                @foreach($days as $day)
                    @foreach([1, 2] as $sHalf)
                        @php $st = $day['am']['agitasi'][$sHalf]; @endphp
                        <td colspan="3" class="border border-black text-center font-bold text-[9px] {{ $st === 'NG' ? 'text-rose-700 bg-rose-50' : 'text-slate-900' }}">
                            {{ $st ?? '' }}
                        </td>
                    @endforeach
                @endforeach
            </tr>

            {{-- KETERANGAN & CATATAN HARIAN --}}
            <tr>
                <td colspan="4" class="border border-black p-1.5 align-top text-[7.5px] leading-snug">
                    <div class="font-bold mb-0.5">Keterangan :</div>
                    <ul class="space-y-0.5">
                        <li>- Isi kolom Hasil Cek pH Awal sesuai dengan Hasil pengukuran (Sebelum Penambahan HNO3)</li>
                        <li>- Isi kolom Penambahan HNO3 sesuai dengan Aktual Penambahan</li>
                        <li>- Isi kolom Hasil Cek pH Akhir sesuai dengan Hasil pengukuran (Setelah Penambahan HNO3)</li>
                        <li>- Isi kolom Level Larutan, Bak proses &amp; Agitasi dengan status OK / NG.</li>
                        <li>- Isi Tindakan terhadap Penyimpangan pada kolom Catatan.</li>
                    </ul>
                </td>
                @foreach($days as $day)
                    <td colspan="6" class="border border-black p-1 align-top text-[7.5px] h-20">
                        <div class="font-semibold text-slate-600 mb-0.5">Catatan :</div>
                        @if(!empty($day['notes']))
                            <div class="space-y-0.5 text-[7px] text-slate-800 leading-tight">
                                @foreach(array_slice($day['notes'], 0, 4) as $note)
                                    <div>• {{ $note }}</div>
                                @endforeach
                            </div>
                        @endif
                    </td>
                @endforeach
            </tr>

            {{-- DI CEK (LEADER SHIFT) --}}
            <tr>
                <td colspan="4" class="border border-black text-center font-bold py-2 text-[9px]">Di cek ( Leader Shift )</td>
                @foreach($days as $day)
                    @foreach([1, 2] as $sHalf)
                        <td colspan="3" class="border border-black text-center font-semibold text-[8px] py-2 truncate px-0.5">
                            {{ $day['leaders'][$sHalf] ?? '' }}
                        </td>
                    @endforeach
                @endforeach
            </tr>

            {{-- DI PERIKSA (KEPALA LINE) --}}
            <tr>
                <td colspan="4" class="border border-black text-center font-bold py-2 text-[9px]">Di periksa ( Kepala Line )</td>
                @foreach($days as $day)
                    @foreach([1, 2] as $sHalf)
                        <td colspan="3" class="border border-black text-center font-semibold text-[8px] py-2 truncate px-0.5">
                            {{ $day['spv'][$sHalf] ?? '' }}
                        </td>
                    @endforeach
                @endforeach
            </tr>
        </tbody>
    </table>

    {{-- FOOTER FORM --}}
    <div class="flex items-center justify-between px-2 py-1 text-[8.5px] font-semibold border-t border-black bg-white">
        <span class="font-mono">{{ $sheet['doc_code'] }}</span>
        <span>PT. Elektroplating Superindo</span>
    </div>
</div>
