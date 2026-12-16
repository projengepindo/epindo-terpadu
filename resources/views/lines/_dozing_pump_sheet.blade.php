@php
    /** @var array<string, mixed> $sheet */
    $groups = $sheet['groups'] ?? [];
    $weeks = $sheet['weeks'] ?? [];
@endphp
<div class="dozing-sheet-wrap bg-white text-slate-900" style="font-family: Arial, Helvetica, sans-serif;">
    <table class="dozing-sheet-table" style="width:100%; border-collapse:collapse; table-layout:fixed; border:1.5px solid #111827; font-size:9.5px;">
        <colgroup>
            <col style="width:48px;">   {{-- Minggu --}}
            <col style="width:54px;">   {{-- Tgl --}}
            @foreach($groups as $g)
                <col style="width:46px;"> {{-- Supply --}}
                <col style="width:40px;"> {{-- Timer --}}
                <col style="width:36px;"> {{-- Judge --}}
            @endforeach
            <col style="width:74px;">   {{-- PIC Teknisi Eng. --}}
            <col style="width:74px;">   {{-- Check Ka.Line --}}
            <col>                       {{-- Catatan --}}
        </colgroup>
        <thead>
            {{-- Baris 1-2: Logo + Judul Utama --}}
            <tr>
                <td colspan="2" rowspan="2" style="border:1px solid #111827; text-align:center; vertical-align:middle; padding:4px;">
                    <div style="font-size:13px; font-weight:900; color:#b91c1c; letter-spacing:0.5px; line-height:1.1;">EPINDO</div>
                    <div style="font-size:7px; font-weight:700; color:#1e293b; margin-top:2px;">PT. Elektroplating Superindo</div>
                </td>
                <th colspan="{{ count($groups) * 3 + 3 }}" style="border:1px solid #111827; text-align:center; font-size:13px; font-weight:800; padding:6px 8px; letter-spacing:0.3px;">
                    LAPORAN VERIFIKASI SUPPLY MESIN DOZING PUMP CHROMATE {{ $sheet['line_full_name'] }}
                </th>
            </tr>
            <tr>
                <th colspan="{{ count($groups) * 3 + 3 }}" style="border:1px solid #111827; text-align:center; font-size:10px; font-weight:700; padding:3px 6px; background:#f8fafc;">
                    FREKWENSI CHECK 1X / MINGGU
                </th>
            </tr>
            {{-- Baris 3: ISO 9001 & Periode --}}
            <tr>
                <td colspan="2" style="border:1px solid #111827; text-align:center; font-weight:800; font-size:9px; color:#1e3a8a; padding:3px;">
                    ISO 9001
                </td>
                <td colspan="{{ count($groups) * 3 + 3 }}" style="border:1px solid #111827; font-weight:800; font-size:10px; padding:3px 8px;">
                    PERIODE : {{ $sheet['period_label'] }}
                </td>
            </tr>
            {{-- Header Tabel 3 Baris --}}
            <tr style="background:#f1f5f9;">
                <th rowspan="3" style="border:1px solid #111827; text-align:center; font-weight:700; padding:3px;">Minggu</th>
                <th rowspan="3" style="border:1px solid #111827; text-align:center; font-weight:700; padding:3px;">Tgl</th>
                @foreach($groups as $g)
                    <th colspan="3" style="border:1px solid #111827; text-align:center; font-weight:800; padding:3px 2px; line-height:1.2;">
                        {{ $g['title'] }}<br>
                        <span style="font-weight:700; font-size:8.5px;">( {{ $g['chemical'] }} )</span>
                    </th>
                @endforeach
                <th rowspan="3" style="border:1px solid #111827; text-align:center; font-weight:700; padding:3px; line-height:1.2;">PIC<br>Teknisi Eng.</th>
                <th rowspan="3" style="border:1px solid #111827; text-align:center; font-weight:700; padding:3px; line-height:1.2;">Check<br>Ka.Line</th>
                <th rowspan="3" style="border:1px solid #111827; text-align:center; font-weight:700; padding:3px;">Catatan</th>
            </tr>
            <tr style="background:#f8fafc;">
                @foreach($groups as $g)
                    <th colspan="3" style="border:1px solid #111827; text-align:center; font-weight:600; font-size:8px; padding:2px; color:#334155;">
                        {{ $g['std_label'] }}
                    </th>
                @endforeach
            </tr>
            <tr style="background:#f1f5f9;">
                @foreach($groups as $g)
                    <th style="border:1px solid #111827; text-align:center; font-weight:700; font-size:8.5px; padding:2px;">Supply</th>
                    <th style="border:1px solid #111827; text-align:center; font-weight:700; font-size:8.5px; padding:2px;">Timer</th>
                    <th style="border:1px solid #111827; text-align:center; font-weight:700; font-size:8.5px; padding:2px;">Judge</th>
                @endforeach
            </tr>
        </thead>
        <tbody>
            @foreach($weeks as $wk)
                @for($slot = 1; $slot <= 3; $slot++)
                    <tr style="height:22px;">
                        @if($slot === 1)
                            <td rowspan="3" style="border:1px solid #111827; text-align:center; font-weight:700; vertical-align:middle; padding:2px;">
                                Ke {{ $wk['number'] }}
                            </td>
                            <td rowspan="3" style="border:1px solid #111827; text-align:center; font-family:Consolas, monospace; font-size:8.5px; vertical-align:middle; padding:2px;">
                                {{ $wk['tgl'] }}
                            </td>
                        @endif

                        @foreach($groups as $g)
                            @php
                                $gData = $wk['groups'][$g['key']] ?? null;
                                $rowVal = $gData['rows'][$slot] ?? ['supply' => '', 'timer' => ''];
                            @endphp
                            <td style="border:1px solid #111827; padding:2px 3px; font-family:Consolas, monospace; font-size:8.5px;">
                                <span style="color:#64748b; font-size:8px;">{{ $slot }}.</span>
                                <span style="font-weight:700;">{{ $rowVal['supply'] }}</span>
                            </td>
                            <td style="border:1px solid #111827; text-align:center; padding:2px; font-family:Consolas, monospace; font-size:8.5px;">
                                {{ $rowVal['timer'] }}
                            </td>
                            @if($slot === 1)
                                <td rowspan="3" style="border:1px solid #111827; text-align:center; vertical-align:middle; font-weight:800; font-size:9px; padding:2px; color:{{ !empty($gData['is_ng']) ? '#dc2626' : '#047857' }};">
                                    {{ $gData['judge'] ?? '' }}
                                </td>
                            @endif
                        @endforeach

                        @if($slot === 1)
                            <td rowspan="3" style="border:1px solid #111827; text-align:center; vertical-align:middle; padding:2px; font-size:8px; line-height:1.15;">
                                @if($wk['pic'] !== '')
                                    <div style="font-size:6.5px; color:#047857; font-weight:700;">[Signed]</div>
                                    <div style="font-weight:700;">{{ $wk['pic'] }}</div>
                                @endif
                            </td>
                            <td rowspan="3" style="border:1px solid #111827; text-align:center; vertical-align:middle; padding:2px; font-size:8px; line-height:1.15;">
                                @if(!empty($wk['ka_line_signed']))
                                    <div style="font-size:6.5px; color:#047857; font-weight:700;">[Digitally Signed]</div>
                                    <div style="font-weight:700;">{{ $wk['ka_line'] }}</div>
                                @endif
                            </td>
                            <td rowspan="3" style="border:1px solid #111827; vertical-align:top; padding:3px; font-size:8px; line-height:1.25;">
                                {{ $wk['catatan_text'] ?? '' }}
                            </td>
                        @endif
                    </tr>
                @endfor
            @endforeach
        </tbody>
    </table>

    {{-- Catatan & Keterangan sesuai Form FES-PZ6-0-009-0225 --}}
    <div style="border:1.5px solid #111827; border-top:none; padding:6px 10px; font-size:8.5px; line-height:1.45;">
        <div style="display:grid; grid-template-columns: 78px 1fr; gap:4px;">
            <div style="font-weight:800;">Catatan :</div>
            <div>
                <div>1. Komposisi Pencampuran (Mixing) ZTB 447S2 : ZTB 447S3 = 1 : 3</div>
                <div>2. Standard Konsumsi :</div>
                <div style="padding-left:14px;">
                    <div>1. Finidif 124 = 0,1 - 0,2 ml/Dm2</div>
                    <div>2. TR-173AM = 0,2 - 0,8 ml/Dm2</div>
                    <div>3. ZTB 447S2 = 0,11 ml/Dm2, ZTB 447S3 = 0,33 ml/Dm2 &amp; ZTB 447R3 = 0,42 ml/Dm2</div>
                </div>
            </div>
        </div>
        <div style="display:grid; grid-template-columns: 78px 1fr; gap:4px; margin-top:4px; padding-top:4px; border-top:1px dashed #cbd5e1;">
            <div style="font-weight:800;">Keterangan :</div>
            <div>
                <div>* Lakukan Verifikasi Supply (Tampung) Minimal 3 x supply dengan hasil supply sesuai standard.</div>
                <div>* Lakukan Verifikasi Supply Setelah Mesin Dozing Pump di Maintenance.</div>
            </div>
        </div>
    </div>

    {{-- Footer Nomor Form & Perusahaan --}}
    <div style="display:flex; justify-content:space-between; align-items:center; margin-top:4px; font-size:8.5px; font-weight:800; color:#1e3a8a;">
        <span>{{ $sheet['form_code'] }}</span>
        <span>PT. Elektroplating Superindo</span>
    </div>
</div>
