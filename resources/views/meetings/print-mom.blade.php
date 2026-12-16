<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>MINUTE OF MEETING — {{ $ma->code }} ({{ $ma->customer_name ?: $ma->title }})</title>
    <style>
        @page {
            size: A4 portrait;
            margin: 10mm 11mm;
        }
        * {
            box-sizing: border-box;
        }
        body {
            margin: 0;
            padding: 0;
            background: #e2e8f0;
            font-family: "Times New Roman", Georgia, serif;
            color: #111827;
            -webkit-print-color-adjust: exact;
            print-color-adjust: exact;
        }
        .toolbar {
            max-width: 210mm;
            margin: 14px auto 10px;
            padding: 10px 16px;
            background: #1e293b;
            color: #f8fafc;
            border-radius: 10px;
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 12px;
            font-family: system-ui, -apple-system, Segoe UI, Roboto, sans-serif;
            font-size: 12px;
        }
        .toolbar-btn {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            padding: 7px 14px;
            border-radius: 6px;
            font-weight: 700;
            font-size: 12px;
            text-decoration: none;
            border: none;
            cursor: pointer;
        }
        .btn-back {
            background: #334155;
            color: #f8fafc;
        }
        .btn-print {
            background: #10b981;
            color: #ffffff;
        }
        .sheet {
            width: 210mm;
            min-height: 297mm;
            margin: 0 auto 24px;
            background: #ffffff;
            padding: 10mm 11mm;
            box-shadow: 0 8px 28px rgba(15, 23, 42, 0.16);
            display: flex;
            flex-direction: column;
        }
        /* Header Frame matching FES-AHR-1-031 */
        .mom-frame {
            border: 2px solid #000;
            padding: 2px;
            display: flex;
            flex-direction: column;
            flex: 1;
        }
        .mom-inner {
            border: 1px solid #000;
            display: flex;
            flex-direction: column;
            flex: 1;
        }
        .header-row {
            display: flex;
            border-bottom: 2px solid #000;
        }
        .header-left {
            width: 42%;
            border-right: 2px solid #000;
            padding: 8px 10px;
            display: flex;
            flex-direction: column;
            justify-content: space-between;
        }
        .logo-row {
            display: flex;
            align-items: center;
            gap: 8px;
        }
        .logo-caption {
            font-family: Arial, Helvetica, sans-serif;
            font-size: 7.5px;
            line-height: 1.2;
            font-weight: 700;
        }
        .mom-title {
            text-align: center;
            font-size: 18px;
            font-weight: 700;
            letter-spacing: 0.6px;
            margin: 8px 0 4px;
        }
        .header-right {
            width: 58%;
            padding: 7px 10px;
            font-family: Arial, Helvetica, sans-serif;
            font-size: 10.5px;
            display: flex;
            flex-direction: column;
            justify-content: center;
            gap: 6px;
        }
        .meta-line {
            display: flex;
            align-items: center;
            gap: 6px;
        }
        .meta-label {
            width: 66px;
            font-weight: 700;
            font-size: 10px;
            text-align: right;
            flex-shrink: 0;
        }
        .meta-box {
            border: 1px solid #000;
            padding: 3px 8px;
            min-height: 22px;
            display: inline-flex;
            align-items: center;
            font-family: "Times New Roman", Georgia, serif;
            font-size: 12px;
            font-weight: 600;
        }
        .meta-box.day { width: 40px; justify-content: center; }
        .meta-box.month { flex: 1; justify-content: center; }
        .meta-box.year { width: 62px; justify-content: center; }
        .meta-box.time { width: 92px; justify-content: center; }
        .meta-box.place { flex: 1; }
        .meta-sd {
            font-size: 10.5px;
            font-weight: 600;
            padding: 0 4px;
        }
        /* Main Body */
        .body-area {
            padding: 12px 14px;
            flex: 1;
            font-family: Arial, Helvetica, sans-serif;
            font-size: 11px;
            line-height: 1.5;
        }
        .doc-meta-strip {
            display: flex;
            flex-wrap: wrap;
            justify-content: space-between;
            gap: 8px;
            padding-bottom: 6px;
            margin-bottom: 10px;
            border-bottom: 1px dashed #64748b;
            font-size: 10.5px;
        }
        .section-block {
            margin-bottom: 12px;
        }
        .section-title {
            font-weight: 700;
            font-size: 11.5px;
            margin-bottom: 4px;
        }
        .section-content {
            white-space: pre-line;
            padding-left: 14px;
            font-family: "Consolas", "Courier New", monospace;
            font-size: 10.5px;
            line-height: 1.55;
        }
        .section-prose {
            white-space: pre-line;
            padding-left: 14px;
            font-size: 11px;
            line-height: 1.5;
        }
        table.data-table {
            width: calc(100% - 14px);
            margin: 6px 0 8px 14px;
            border-collapse: collapse;
            font-size: 10px;
        }
        table.data-table th,
        table.data-table td {
            border: 1px solid #334155;
            padding: 4px 6px;
            text-align: left;
        }
        table.data-table th {
            background: #f1f5f9;
            font-weight: 700;
        }
        table.data-table td.num {
            text-align: right;
            font-family: "Consolas", "Courier New", monospace;
        }
        /* Footer matching FES-AHR-1-031 */
        .form-footer-bar {
            display: flex;
            justify-content: space-between;
            align-items: center;
            font-family: Arial, Helvetica, sans-serif;
            font-size: 9px;
            padding: 3px 2px 6px;
        }
        .member-block {
            font-family: Arial, Helvetica, sans-serif;
            font-size: 10.5px;
            padding-top: 2px;
        }
        .member-heading {
            font-weight: 700;
            margin-bottom: 6px;
        }
        .member-columns {
            display: flex;
            justify-content: space-between;
            gap: 16px;
        }
        .member-col {
            flex: 1;
        }
        .member-col-title {
            font-weight: 700;
            margin-bottom: 4px;
            font-size: 10.5px;
        }
        .sig-grid {
            display: flex;
            flex-wrap: wrap;
            gap: 12px 18px;
        }
        .sig-item {
            min-width: 105px;
        }
        .sig-space {
            height: 30px;
            border-bottom: 1px dotted #64748b;
            margin-bottom: 3px;
        }
        .sig-name {
            font-size: 10px;
            font-weight: 600;
        }
        .sig-pos {
            font-size: 8.5px;
            color: #475569;
        }
        @media print {
            body {
                background: #ffffff;
            }
            .no-print {
                display: none !important;
            }
            .sheet {
                width: 100%;
                min-height: 277mm;
                margin: 0;
                padding: 0;
                box-shadow: none;
            }
        }
    </style>
</head>
<body>
@php
    $bulanId = [
        1 => 'Januari', 2 => 'Februari', 3 => 'Maret', 4 => 'April',
        5 => 'Mei', 6 => 'Juni', 7 => 'Juli', 8 => 'Agustus',
        9 => 'September', 10 => 'Oktober', 11 => 'November', 12 => 'Desember',
    ];
    $dayNum = $ma->meeting_date ? $ma->meeting_date->format('d') : '';
    $monthLabel = $ma->meeting_date ? ($bulanId[(int) $ma->meeting_date->format('n')] ?? $ma->meeting_date->format('F')) : '';
    $yearNum = $ma->meeting_date ? $ma->meeting_date->format('Y') : '';
    $startStr = $ma->start_time ? str_replace(':', '.', substr($ma->start_time, 0, 5)) : '';
    $endStr = $ma->end_time ? str_replace(':', '.', substr($ma->end_time, 0, 5)) : '';

    $customerAttendees = collect($ma->customer_attendees ?? [])->filter(fn ($a) => trim((string) ($a['name'] ?? '')) !== '')->values();
    $epindoAttendees = collect($ma->attendees ?? [])->filter(fn ($a) => trim((string) ($a['name'] ?? '')) !== '')->values();
    $sections = collect($ma->discussion_sections ?? []);
@endphp

<div class="toolbar no-print">
    <div>
        <strong>PRINT MINUTE OF MEETING (Form FES-AHR-1-031)</strong> — {{ $ma->code }} · {{ $ma->title }}
    </div>
    <div style="display:flex;gap:8px;">
        <a href="{{ route('meetings.show', $ma) }}" class="toolbar-btn btn-back">← Kembali ke Detail</a>
        <button type="button" onclick="window.print()" class="toolbar-btn btn-print">🖨 Cetak / Simpan PDF</button>
    </div>
</div>

<div class="sheet">
    <div class="mom-frame">
        <div class="mom-inner">
            {{-- Header --}}
            <div class="header-row">
                <div class="header-left">
                    <div class="logo-row">
                        <svg width="34" height="30" viewBox="0 0 60 52" xmlns="http://www.w3.org/2000/svg">
                            <polygon points="30,3 57,49 3,49" fill="none" stroke="#000" stroke-width="2.5"/>
                            <polygon points="30,15 46,43 14,43" fill="none" stroke="#000" stroke-width="1.5"/>
                            <text x="30" y="38" text-anchor="middle" font-family="Arial" font-size="7" font-weight="bold">EPINDO</text>
                        </svg>
                        <div class="logo-caption">
                            EPINDO<br>
                            ISO 9001 &amp; 14001
                        </div>
                    </div>
                    <div class="mom-title">MINUTE OF MEETING</div>
                </div>
                <div class="header-right">
                    <div class="meta-line">
                        <div class="meta-label">TANGGAL :</div>
                        <div class="meta-box day">{{ $dayNum }}</div>
                        <div class="meta-box month">{{ $monthLabel }}</div>
                        <div class="meta-box year">{{ $yearNum }}</div>
                    </div>
                    <div class="meta-line">
                        <div class="meta-label">JAM :</div>
                        <div class="meta-box time">{{ $startStr ?: '-' }}</div>
                        <div class="meta-sd">s / d</div>
                        <div class="meta-box time">{{ $endStr ?: '-' }}</div>
                    </div>
                    <div class="meta-line">
                        <div class="meta-label">TEMPAT :</div>
                        <div class="meta-box place">{{ $ma->location ?: '-' }}</div>
                    </div>
                </div>
            </div>

            {{-- Body --}}
            <div class="body-area">
                <div class="doc-meta-strip">
                    <div><strong>Topik:</strong> {{ $ma->title }}</div>
                    @if($ma->customer_name)
                        <div><strong>Customer:</strong> {{ $ma->customer_name }}</div>
                    @endif
                    <div><strong>No:</strong> {{ $ma->code }}</div>
                </div>

                {{-- Structured Discussion Sections --}}
                @foreach($sections as $sec)
                    <div class="section-block">
                        @if(!empty($sec['title']))
                            <div class="section-title">* {{ $sec['title'] }}</div>
                        @endif

                        @if(!empty($sec['table']))
                            <table class="data-table">
                                @if(!empty($sec['table']['headers']))
                                    <thead>
                                        <tr>
                                            @foreach($sec['table']['headers'] as $th)
                                                <th>{{ $th }}</th>
                                            @endforeach
                                        </tr>
                                    </thead>
                                @endif
                                <tbody>
                                    @foreach($sec['table']['rows'] ?? [] as $tr)
                                        <tr>
                                            @foreach($tr as $ci => $td)
                                                @php
                                                    $isNum = $ci > 0 && preg_match('/^[\+\-\d\.,\s%]+$/', $td);
                                                @endphp
                                                <td class="{{ $isNum ? 'num' : '' }}">{{ $td }}</td>
                                            @endforeach
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        @endif

                        @if(!empty($sec['content']))
                            <div class="section-content">{{ $sec['content'] }}</div>
                        @endif
                    </div>
                @endforeach

                {{-- Agenda & Summary (shown if filled) --}}
                @if($ma->agenda)
                    <div class="section-block">
                        <div class="section-title">* Agenda / Ruang Lingkup</div>
                        <div class="section-prose">{{ $ma->agenda }}</div>
                    </div>
                @endif

                @if($ma->summary)
                    <div class="section-block">
                        <div class="section-title">* Ringkasan Risalah / Kesimpulan</div>
                        <div class="section-prose">{{ $ma->summary }}</div>
                    </div>
                @endif

                {{-- Notes for Epindo / Customer --}}
                @if($ma->notes_for_epindo)
                    <div class="section-block">
                        <div class="section-title">* Catatan untuk Epindo</div>
                        <div class="section-prose">{{ $ma->notes_for_epindo }}</div>
                    </div>
                @endif

                @if($ma->notes_for_customer)
                    <div class="section-block">
                        <div class="section-title">* Catatan untuk Customer ({{ $ma->customer_name ?: 'Customer' }})</div>
                        <div class="section-prose">{{ $ma->notes_for_customer }}</div>
                    </div>
                @endif

                {{-- Action Items Table if present --}}
                @if($ma->actionItems->isNotEmpty())
                    <div class="section-block">
                        <div class="section-title">* Daftar Tindak Lanjut (Action Items)</div>
                        <table class="data-table">
                            <thead>
                                <tr>
                                    <th style="width:28px;text-align:center;">No</th>
                                    <th>Topik / Item</th>
                                    <th>Rencana Tindak Lanjut</th>
                                    <th style="width:110px;">PIC</th>
                                    <th style="width:72px;text-align:center;">Due Date</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach($ma->actionItems as $ai)
                                    <tr>
                                        <td style="text-align:center;">{{ $ai->item_no }}</td>
                                        <td>{{ $ai->topic_or_clause }}</td>
                                        <td>{{ $ai->action_plan }}</td>
                                        <td>{{ $ai->pic_name }}{{ $ai->department ? ' ('.$ai->department->code.')' : '' }}</td>
                                        <td style="text-align:center;">{{ $ai->due_date?->format('d/m/Y') }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </div>
        </div>
    </div>

    {{-- Official Form Code Bar --}}
    <div class="form-footer-bar">
        <div>FES-AHR-1-031</div>
        <div>PT. Elektroplating Superindo</div>
    </div>

    {{-- Member MoM Signatures (matching FES-AHR-1-031 footer) --}}
    <div class="member-block">
        <div class="member-heading">Member MoM :</div>
        <div class="member-columns">
            @if($ma->customer_name || $customerAttendees->isNotEmpty())
                <div class="member-col" style="max-width:42%;">
                    <div class="member-col-title">{{ $ma->customer_name ?: 'Customer' }}</div>
                    <div class="sig-grid">
                        @forelse($customerAttendees as $i => $ca)
                            <div class="sig-item">
                                <div class="sig-space"></div>
                                <div class="sig-name">{{ $i + 1 }}. {{ $ca['name'] }}</div>
                                @if(!empty($ca['position']))
                                    <div class="sig-pos">{{ $ca['position'] }}</div>
                                @endif
                            </div>
                        @empty
                            <div class="sig-item">
                                <div class="sig-space"></div>
                                <div class="sig-name">1. ___________________</div>
                            </div>
                        @endforelse
                    </div>
                </div>
            @endif

            <div class="member-col">
                <div class="member-col-title">Epindo {{ $ma->meeting_date ? '('.$ma->meeting_date->format('d/m/y').')' : '' }}</div>
                <div class="sig-grid">
                    @forelse($epindoAttendees as $i => $ea)
                        <div class="sig-item">
                            <div class="sig-space"></div>
                            <div class="sig-name">{{ $i + 1 }}. {{ $ea['name'] }}</div>
                            @if(!empty($ea['department_code']) || !empty($ea['jabatan']))
                                <div class="sig-pos">{{ trim(($ea['department_code'] ?? '').' '.($ea['jabatan'] ?? '')) }}</div>
                            @endif
                        </div>
                    @empty
                        <div class="sig-item">
                            <div class="sig-space"></div>
                            <div class="sig-name">1. {{ $ma->auditor_or_leader ?: '___________________' }}</div>
                        </div>
                    @endforelse
                </div>
            </div>
        </div>
    </div>
</div>
</body>
</html>
