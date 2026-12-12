<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <title>Laporan Harian Produksi {{ $report->line }} - {{ $report->report_date->format('d-m-Y') }}</title>
    <style>
        @page { margin: 1.2cm 1.4cm 1.2cm 1.4cm; }
        * { box-sizing: border-box; }
        body {
            font-family: "DejaVu Sans", Arial, sans-serif;
            font-size: 8.6pt;
            line-height: 1.26;
            color: #111827;
            margin: 0;
        }
        .kop { border-bottom: 3px double #1e3a8a; padding-bottom: 6px; margin-bottom: 10px; }
        .kop table { width: 100%; border-collapse: collapse; }
        .kop .perusahaan { text-align: center; }
        .kop .nama { font-size: 13pt; font-weight: bold; color: #1e3a8a; letter-spacing: .3px; }
        .kop .alamat { font-size: 7.6pt; color: #4b5563; }
        h1 { font-size: 12.5pt; text-align: center; margin: 5px 0 1px; letter-spacing: .6px; }
        .subtitle { text-align: center; font-size: 8.2pt; color: #4b5563; margin-bottom: 6px; }
        .info { width: 100%; border-collapse: collapse; margin-bottom: 6px; }
        .info td { padding: 2.5px 4px; vertical-align: top; }
        .info .label { width: 15%; color: #4b5563; font-size: 8.4pt; }
        .info .sep { width: 2%; }
        h2 {
            font-size: 9.2pt;
            margin: 7px 0 3px;
            padding: 2.5px 7px;
            color: #fff;
            background: #1e3a8a;
            border-radius: 2px;
        }
        table.data { width: 100%; border-collapse: collapse; margin-bottom: 3px; }
        table.data th, table.data td { border: 1px solid #cbd5e1; padding: 2.6px 5px; font-size: 8.2pt; vertical-align: top; }
        table.data th { background: #e8eefb; color: #1e3a8a; text-align: left; font-weight: bold; }
        table.data td.num, table.data th.num { text-align: right; }
        table.data tr:nth-child(even) td { background: #f8fafc; }
        table.actions { page-break-inside: avoid; }
        .cards { width: 100%; table-layout: fixed; border-collapse: separate; border-spacing: 4px; margin: 2px 0 4px; }
        .cards td { width: 20%; border: 1px solid #dbe4f3; border-radius: 3px; padding: 4px 6px; background: #f8fafc; }
        .cards .cap { font-size: 7pt; color: #64748b; text-transform: uppercase; letter-spacing: .3px; }
        .cards .val { font-size: 11pt; font-weight: bold; color: #1e3a8a; margin-top: 1px; }
        .cards .note { font-size: 6.8pt; color: #64748b; }
        .note { font-size: 8.2pt; color: #374151; margin: 3px 0 0; }
        .badge { display: inline-block; padding: 1px 6px; border-radius: 8px; font-size: 7.2pt; font-weight: bold; }
        .badge.ok { background: #dcfce7; color: #166534; }
        .badge.warn { background: #fef3c7; color: #92400e; }
        .badge.bad { background: #fee2e2; color: #991b1b; }
        .footer { margin-top: 6px; border-top: 1px solid #cbd5e1; padding-top: 3px; font-size: 7pt; color: #64748b; }
        .signblock { page-break-inside: avoid; }
        .ttd { width: 100%; margin-top: 6px; }
        .ttd td { width: 33%; text-align: center; font-size: 8pt; }
        .ttd .space { height: 22px; }
        .muted { color: #6b7280; }
        .page-break { page-break-before: always; }
    </style>
</head>
<body>
    @php
        $fmt = fn ($v, $d = 2) => number_format((float) ($v ?? 0), $d, ',', '.');
        $pct = fn ($v, $d = 1) => number_format((float) ($v ?? 0), $d, ',', '.') . '%';
        $ach = $report->planningAchievementPct();
        $prodAch = $report->productivityAchievementPct();
        $rmCoverage = $report->rmCoveragePct();
        $ngBadge = $report->ng_pct <= 2 ? 'ok' : ($report->ng_pct <= 3 ? 'warn' : 'bad');
    @endphp

    <div class="kop">
        <table>
            <tr>
                <td style="width:60px;">
                    @if(file_exists(public_path('images/logo.png')))
                        <img src="{{ public_path('images/logo.png') }}" style="width:48px;">
                    @endif
                </td>
                <td class="perusahaan">
                    <div class="nama">PT ELEKTROPLATING SUPERINDO (EPINDO)</div>
                    <div class="alamat">Laporan Operasional Produksi — Dokumen Internal</div>
                </td>
                <td style="width:60px;"></td>
            </tr>
        </table>
    </div>

    <h1>LAPORAN HARIAN PRODUKSI</h1>
    <div class="subtitle">Line {{ $report->line }} · {{ $bulan }} {{ $report->report_date->year }}</div>

    <table class="info">
        <tr>
            <td class="label">Tanggal</td><td class="sep">:</td><td style="width:34%;"><strong>{{ $report->report_date->format('d/m/Y') }}</strong></td>
            <td class="label" style="width:14%;">Shift</td><td class="sep">:</td><td>{{ $report->shift_code ?: '-' }}</td>
        </tr>
        <tr>
            <td class="label">Line</td><td class="sep">:</td><td><strong>{{ $report->line }}</strong></td>
            <td class="label">Supervisor</td><td class="sep">:</td><td>{{ $report->supervisor_name ?: '-' }}</td>
        </tr>
        <tr>
            <td class="label">Sumber Data</td><td class="sep">:</td><td>{{ $report->source === 'auto' ? 'Otomatis (loading, receiving, QCPC)' : 'Input manual' }}</td>
            <td class="label">Dibuat</td><td class="sep">:</td><td>{{ $generatedAt->format('d/m/Y H:i') }} WIB</td>
        </tr>
    </table>

    <h2>1. PENCAPAIAN PRODUKSI VS PLANNING VS RAW MATERIAL</h2>
    <table class="data">
        <thead>
            <tr>
                <th>Uraian</th>
                <th class="num">Pcs</th>
                <th class="num">Luas (dm²)</th>
                <th class="num">% dari Planning</th>
            </tr>
        </thead>
        <tbody>
            <tr>
                <td>Planning produksi</td>
                <td class="num">{{ $fmt($report->planning_pcs, 0) }}</td>
                <td class="num">{{ $fmt($report->planning_dm) }}</td>
                <td class="num">100,0%</td>
            </tr>
            <tr>
                <td><strong>Realisasi produksi</strong></td>
                <td class="num"><strong>{{ $fmt($report->actual_pcs, 0) }}</strong></td>
                <td class="num"><strong>{{ $fmt($report->actual_dm) }}</strong></td>
                <td class="num"><strong>{{ $pct($ach) }}</strong></td>
            </tr>
            <tr>
                <td>Raw material tersedia dari customer</td>
                <td class="num">{{ $fmt($report->rm_available_pcs, 0) }}</td>
                <td class="num">{{ $fmt($report->rm_available_dm) }}</td>
                <td class="num">{{ $pct($rmCoverage) }}</td>
            </tr>
            <tr>
                <td>Gap realisasi vs planning</td>
                <td class="num">{{ $fmt($report->actual_pcs - $report->planning_pcs, 0) }}</td>
                <td class="num">{{ $fmt($report->actual_dm - $report->planning_dm) }}</td>
                <td class="num">{{ $pct($ach - 100) }}</td>
            </tr>
        </tbody>
    </table>
    @if($report->notes)
        <p class="note"><strong>Catatan:</strong> {{ $report->notes }}</p>
    @endif

    <h2>2. PRODUCTIVITY &amp; NG</h2>
    <table class="cards">
        <tr>
            <td>
                <div class="cap">Productivity</div>
                <div class="val">{{ $fmt($report->productivity_dmh) }}</div>
                <div class="note">dm²/MH · target {{ $fmt($report->productivity_target) }} ({{ $pct($prodAch) }})</div>
            </td>
            <td>
                <div class="cap">NG</div>
                <div class="val">{{ $pct($report->ng_pct) }}</div>
                <div class="note">{{ $fmt($report->ng_dm) }} dm² dari {{ $fmt($report->inspection_dm) }} dm²</div>
            </td>
            <td>
                <div class="cap">MP</div>
                <div class="val">{{ $fmt($report->mp_count, 0) }}</div>
                <div class="note">orang</div>
            </td>
            <td>
                <div class="cap">Jam Kerja</div>
                <div class="val">{{ $fmt($report->work_hours, 1) }}</div>
                <div class="note">jam</div>
            </td>
            <td>
                <div class="cap">Pencapaian</div>
                <div class="val">{{ $pct($ach) }}</div>
                <div class="note">vs planning produksi</div>
            </td>
        </tr>
    </table>

    <h2>3. KONDISI KONSENTRASI CHEMICAL</h2>
    <table class="data">
        <tr>
            <th style="width:26%;">Kepatuhan chemical</th>
            <td>
                <strong>{{ $pct($report->chemical_compliance_pct) }}</strong>
                <span class="badge {{ $report->chemical_compliance_pct >= 90 ? 'ok' : ($report->chemical_compliance_pct >= 75 ? 'warn' : 'bad') }}">
                    {{ $report->chemical_compliance_pct >= 90 ? 'SESUAI STANDAR' : ($report->chemical_compliance_pct >= 75 ? 'PERLU PERHATIAN' : 'DI LUAR STANDAR') }}
                </span>
            </td>
        </tr>
    </table>
    @if($report->chemical_note)
        <p class="note">{{ $report->chemical_note }}</p>
    @endif

    @if($report->chemicals->isNotEmpty())
        <table class="data">
            <thead>
                <tr>
                    <th>Proses</th>
                    <th>Chemical</th>
                    <th class="num">Standar Min</th>
                    <th class="num">Standar Max</th>
                    <th class="num">Aktual</th>
                    <th>Unit</th>
                    <th>Status</th>
                </tr>
            </thead>
            <tbody>
                @foreach($report->chemicals as $c)
                    <tr>
                        <td>{{ $c->process ?: '-' }}</td>
                        <td>{{ $c->chemical }}</td>
                        <td class="num">{{ $c->std_min !== null ? $fmt($c->std_min, 2) : '-' }}</td>
                        <td class="num">{{ $c->std_max !== null ? $fmt($c->std_max, 2) : '-' }}</td>
                        <td class="num">{{ $c->actual_value !== null ? $fmt($c->actual_value, 2) : '-' }}</td>
                        <td>{{ $c->unit ?: '-' }}</td>
                        <td>{{ strtoupper($c->status) }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endif

    <h2>4. KEPATUHAN PARAMETER PROSES</h2>
    <table class="data">
        <tr>
            <th style="width:26%;">Kepatuhan parameter (QCPC)</th>
            <td>
                <strong>{{ $pct($report->parameter_compliance_pct) }}</strong>
                <span class="badge {{ $report->parameter_compliance_pct >= 90 ? 'ok' : ($report->parameter_compliance_pct >= 75 ? 'warn' : 'bad') }}">
                    {{ $report->parameter_compliance_pct >= 90 ? 'SESUAI STANDAR' : ($report->parameter_compliance_pct >= 75 ? 'PERLU PERHATIAN' : 'DI LUAR STANDAR') }}
                </span>
            </td>
        </tr>
    </table>
    @if($report->parameter_note)
        <p class="note">{{ $report->parameter_note }}</p>
    @endif

    @if($report->parameters->isNotEmpty())
        <table class="data">
            <thead>
                <tr>
                    <th>Parameter</th>
                    <th class="num">Standar Min</th>
                    <th class="num">Standar Max</th>
                    <th class="num">Aktual</th>
                    <th>Unit</th>
                    <th>Status</th>
                </tr>
            </thead>
            <tbody>
                @foreach($report->parameters as $p)
                    <tr>
                        <td>{{ $p->parameter }}</td>
                        <td class="num">{{ $p->std_min !== null ? $fmt($p->std_min, 2) : '-' }}</td>
                        <td class="num">{{ $p->std_max !== null ? $fmt($p->std_max, 2) : '-' }}</td>
                        <td class="num">{{ $p->actual_value !== null ? $fmt($p->actual_value, 2) : '-' }}</td>
                        <td>{{ $p->unit ?: '-' }}</td>
                        <td>{{ strtoupper($p->status) }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endif

    <h2>5. RENCANA PERBAIKAN (PROBLEM · ACTIVITY · PIC · DUE DATE)</h2>
    @if($report->actions->isEmpty())
        <p class="note">Belum ada tindak lanjut yang dicatat.</p>
    @else
        <table class="data actions">
            <thead>
                <tr>
                    <th style="width:4%;" class="num">#</th>
                    <th style="width:26%;">Item Problem</th>
                    <th style="width:34%;">Rencana Activity</th>
                    <th style="width:16%;">PIC</th>
                    <th style="width:12%;">Due Date</th>
                    <th style="width:8%;">Status</th>
                </tr>
            </thead>
            <tbody>
                @foreach($report->actions as $i => $a)
                    <tr>
                        <td class="num">{{ $i + 1 }}</td>
                        <td>{{ $a->problem }}</td>
                        <td>{{ $a->activity }}</td>
                        <td>{{ $a->pic_name ?: '-' }}</td>
                        <td>{{ $a->due_date ? $a->due_date->format('d/m/Y') : '-' }}</td>
                        <td>{{ $a->status === 'done' ? 'Selesai' : ($a->isOverdue() ? 'Overdue' : 'Open') }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
        <p class="note">Notifikasi otomatis dikirim ke bell notifikasi saat due date tinggal 1 hari (H-1) dan saat sudah melewati due date.</p>
    @endif

    <div class="signblock">
    <table class="ttd">
        <tr>
            <td>Dibuat oleh,<div class="space"></div><strong>{{ $report->supervisor_name ?: 'Supervisor Line ' . $report->line }}</strong><div class="muted">Kepala Line</div></td>
            <td>Diperiksa oleh,<div class="space"></div><strong>&nbsp;</strong><div class="muted">Kepala Produksi</div></td>
            <td>Disetujui oleh,<div class="space"></div><strong>&nbsp;</strong><div class="muted">Plant Manager</div></td>
        </tr>
    </table>

    <div class="footer">
        Dokumen digenerate otomatis oleh Admin AI Agent EPINDO pada {{ $generatedAt->format('d/m/Y H:i') }} WIB.
        Sumber: loading shift, penerimaan raw material customer, dan snapshot QCPC line {{ $report->line }}.
    </div>
    </div>
</body>
</html>
