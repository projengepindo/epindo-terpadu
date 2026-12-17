@extends('layouts.erp')

@section('title', 'Report Analisa Harian (FES-PLB-2-008) — EPINDO')

@section('content')
<style>
    @page {
        size: A4 portrait;
        margin: 8mm 8mm 8mm 8mm;
    }
    .excel-analisa-sheet {
        font-family: 'Arial', 'Helvetica', sans-serif;
        font-size: 10px;
        color: #000;
        background: #fff;
    }
    .excel-analisa-sheet table {
        border-collapse: collapse;
        width: 100%;
    }
    .excel-analisa-sheet td,
    .excel-analisa-sheet th {
        border: 1px solid #000;
        padding: 2.5px 4px;
        vertical-align: middle;
        line-height: 1.25;
    }
    .excel-analisa-sheet .hdr-title {
        font-size: 16px;
        font-weight: 800;
        text-align: center;
        letter-spacing: 0.8px;
    }
    .excel-analisa-sheet .col-hdr {
        background: #e5e7eb;
        font-weight: 800;
        text-align: center;
        font-size: 8.5px;
        text-transform: uppercase;
    }
    .excel-analisa-sheet .tank-parent {
        font-weight: 700;
        background: #f8fafc;
    }
    .excel-analisa-sheet .sub-indent {
        padding-left: 16px;
    }
    .excel-analisa-sheet .val-pass {
        background: #ecfdf5;
        color: #065f46;
        font-weight: 700;
    }
    .excel-analisa-sheet .val-warning {
        background: #fffbeb;
        color: #92400e;
        font-weight: 700;
    }
    .excel-analisa-sheet .val-fail {
        background: #fef2f2;
        color: #991b1b;
        font-weight: 700;
    }
    .excel-analisa-sheet .cell-off {
        background: #fafafa;
        color: #94a3b8;
    }
    @media print {
        .no-print, .sidebar, header, nav, aside { display: none !important; }
        body, main { background: #fff !important; padding: 0 !important; margin: 0 !important; }
        .excel-analisa-pane { display: none !important; }
        .excel-analisa-pane.is-active-pane { display: block !important; }
        #excel-analisa-wrapper.print-all-lines .excel-analisa-pane {
            display: block !important;
            page-break-after: always;
        }
        #excel-analisa-wrapper.print-all-lines .excel-analisa-pane:last-child {
            page-break-after: auto;
        }
        .excel-sheet-card {
            border: none !important;
            box-shadow: none !important;
            padding: 0 !important;
        }
    }
</style>

<div class="space-y-3">
    {{-- TOOLBAR & TAB PER LINE (NO-PRINT) --}}
    <div class="no-print bg-white border border-slate-300 rounded-xl p-3.5 shadow-2xs space-y-3">
        <div class="flex flex-wrap items-center justify-between gap-2.5">
            <div>
                <h2 class="text-sm font-extrabold text-[#1F3864] flex items-center gap-1.5">
                    <i data-lucide="file-spreadsheet" class="w-4 h-4"></i>
                    Report Analisa Harian (FES-PLB-2-008) — Per Line
                </h2>
                <p class="text-[11px] text-slate-500">
                    Format sesuai Excel Report Analisa Harian · dipisahkan pada tab masing-masing line produksi.
                </p>
            </div>
            <div class="flex flex-wrap items-center gap-2">
                <form method="GET" action="{{ route('solution-analysis.print') }}" class="flex items-center gap-1.5">
                    <input type="hidden" name="line" id="print-date-line-input" value="{{ $activeLine }}">
                    <input type="date" name="date" value="{{ $date->format('Y-m-d') }}"
                           class="px-2.5 py-1.5 bg-white border border-slate-300 rounded-lg text-xs font-mono font-bold text-slate-700">
                    <button type="submit" class="px-3 py-1.5 bg-slate-800 hover:bg-slate-900 text-white rounded-lg text-xs font-bold">
                        Tampilkan
                    </button>
                </form>
                <a href="{{ route('solution-analysis.index', ['date' => $date->format('Y-m-d'), 'line' => $activeLine]) }}"
                   id="back-to-list-link"
                   class="px-3 py-1.5 bg-white hover:bg-slate-50 border border-slate-300 text-slate-700 rounded-lg text-xs font-bold flex items-center gap-1">
                    <i data-lucide="list-checks" class="w-3.5 h-3.5"></i> List Harian
                </a>
                <button type="button" onclick="printActiveLineSheet()"
                        class="px-3.5 py-1.5 btn-epindo-green rounded-lg text-white text-xs font-extrabold flex items-center gap-1.5">
                    <i data-lucide="printer" class="w-3.5 h-3.5"></i> Cetak Line Aktif
                </button>
                <button type="button" onclick="printAllLineSheets()"
                        class="px-3 py-1.5 bg-[#4e73df] hover:bg-[#3c5fc2] text-white rounded-lg text-xs font-bold flex items-center gap-1.5">
                    <i data-lucide="layers" class="w-3.5 h-3.5"></i> Cetak Semua Line
                </button>
            </div>
        </div>

        {{-- TAB MASING-MASING LINE --}}
        <div class="flex flex-wrap items-center gap-1.5 pt-2 border-t border-slate-200">
            <span class="text-[10px] font-extrabold uppercase text-slate-400 mr-1">Pilih Tab Line:</span>
            @foreach($lines as $lc)
                @php
                    $sh = $sheets[$lc] ?? null;
                    $st = $sh['stats'] ?? ['total_items' => 0, 'done_items' => 0, 'fail_items' => 0, 'tank_count' => 0];
                    $isActive = $activeLine === $lc;
                @endphp
                <button type="button"
                        data-tab-line="{{ $lc }}"
                        onclick="switchAnalisaPrintTab('{{ $lc }}')"
                        class="analisa-line-tab px-3 py-1.5 rounded-lg text-xs font-extrabold border transition flex items-center gap-1.5 {{ $isActive ? 'bg-[#1F3864] text-white border-[#1F3864] shadow-xs' : 'bg-slate-50 text-slate-700 border-slate-300 hover:bg-blue-50 hover:border-[#4e73df]' }}">
                    <span class="font-mono">{{ $lc }}</span>
                    <span class="text-[10px] font-normal opacity-80 hidden sm:inline">· {{ $sh['line_title'] ?? $lc }}</span>
                    @if($st['total_items'] > 0)
                        <span class="px-1.5 py-0.5 rounded font-mono text-[9px] font-bold {{ $st['fail_items'] > 0 ? 'bg-rose-500 text-white' : ($st['done_items'] === $st['total_items'] ? 'bg-emerald-600 text-white' : ($isActive ? 'bg-white/20 text-white' : 'bg-blue-100 text-[#4e73df]')) }}">
                            {{ $st['done_items'] }}/{{ $st['total_items'] }}
                        </span>
                    @else
                        <span class="px-1.5 py-0.5 rounded font-mono text-[9px] {{ $isActive ? 'bg-white/20 text-white' : 'bg-slate-200 text-slate-600' }}">
                            {{ $st['tank_count'] }} bak
                        </span>
                    @endif
                </button>
            @endforeach
        </div>
    </div>

    {{-- KONTEN FORM EXCEL PER LINE (DIPISAHKAN PER TAB) --}}
    <div id="excel-analisa-wrapper">
        @foreach($lines as $lc)
            @php
                $sheet = $sheets[$lc] ?? null;
                $isActive = $activeLine === $lc;
                $tanks = $sheet['tanks'] ?? [];
                $sign = $sheet['signatories'] ?? ['ka_line' => '', 'ka_lab' => '', 'analis' => ''];
                $sheetNotes = $sheet['notes'] ?? [];
            @endphp
            <div id="analisa-pane-{{ $lc }}"
                 data-pane-line="{{ $lc }}"
                 class="excel-analisa-pane {{ $isActive ? 'is-active-pane' : 'hidden' }}">
                <div class="excel-sheet-card bg-white border border-slate-300 rounded-xl p-4 shadow-xs overflow-x-auto">
                    <div class="excel-analisa-sheet" style="min-width:860px;">
                        <table>
                            {{-- ROWS 1-6: HEADER EXCEL FES-PLB-2-008 --}}
                            <tr>
                                <td colspan="2" rowspan="5" style="width:105px; text-align:center; padding:6px;">
                                    <div style="font-weight:900; font-size:15px; letter-spacing:1.5px; color:#1F3864;">EPINDO</div>
                                    <div style="font-size:8px; color:#334155; margin-top:2px;">PT. Elektroplating Superindo</div>
                                </td>
                                <td colspan="6" rowspan="6" class="hdr-title">
                                    REPORT ANALISA HARIAN
                                </td>
                                <td colspan="2" style="text-align:center; font-weight:bold; font-size:9px; background:#f8fafc; width:105px;">Disetujui</td>
                                <td colspan="2" style="text-align:center; font-weight:bold; font-size:9px; background:#f8fafc; width:105px;">Diperiksa</td>
                                <td colspan="2" style="text-align:center; font-weight:bold; font-size:9px; background:#f8fafc; width:105px;">Dibuat</td>
                            </tr>
                            <tr>
                                <td colspan="2" rowspan="3" style="height:40px; text-align:center;"></td>
                                <td colspan="2" rowspan="3" style="height:40px; text-align:center;"></td>
                                <td colspan="2" rowspan="3" style="height:40px; text-align:center;"></td>
                            </tr>
                            <tr></tr>
                            <tr></tr>
                            <tr>
                                <td colspan="2" style="text-align:center; font-size:8.5px; font-weight:bold; height:15px;">{{ $sign['ka_line'] ?: '' }}</td>
                                <td colspan="2" style="text-align:center; font-size:8.5px; font-weight:bold; height:15px;">{{ $sign['ka_lab'] ?: '' }}</td>
                                <td colspan="2" style="text-align:center; font-size:8.5px; font-weight:bold; height:15px;">{{ $sign['analis'] ?: '' }}</td>
                            </tr>
                            <tr>
                                <td colspan="2" style="text-align:center; font-weight:bold; font-size:8.5px;">ISO 9001&amp;14001</td>
                                <td colspan="2" style="text-align:center; font-weight:bold; font-size:8.5px; background:#f8fafc;">Ka. Line</td>
                                <td colspan="2" style="text-align:center; font-weight:bold; font-size:8.5px; background:#f8fafc;">Ka. Lab.</td>
                                <td colspan="2" style="text-align:center; font-weight:bold; font-size:8.5px; background:#f8fafc;">Analis</td>
                            </tr>

                            {{-- ROWS 7-8: LINE & HARI/TANGGAL --}}
                            <tr>
                                <td colspan="14" style="font-weight:bold; font-size:10.5px; padding:4px 6px; background:#f8fafc;">
                                    LINE &nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;&nbsp;: {{ $sheet['line_code'] ?? $lc }}
                                    <span style="font-weight:normal; font-size:9.5px; color:#475569; margin-left:6px;">({{ $sheet['line_title'] ?? '' }})</span>
                                </td>
                            </tr>
                            <tr>
                                <td colspan="14" style="font-weight:bold; font-size:10.5px; padding:4px 6px;">
                                    HARI/TANGGAL : {{ $sheet['date_label'] ?? $date->format('d-m-Y') }}
                                </td>
                            </tr>

                            {{-- ROW 9: HEADER KOLOM TABEL --}}
                            <tr>
                                <th class="col-hdr" style="width:28px;">NO</th>
                                <th colspan="2" class="col-hdr" style="width:190px;">TANGKI</th>
                                <th class="col-hdr" style="width:72px;">FREKUENSI<br>ANALISA</th>
                                <th class="col-hdr" style="width:58px;">V TANGKI<br>(L)</th>
                                <th colspan="2" class="col-hdr" style="width:95px;">STANDAR</th>
                                <th colspan="2" class="col-hdr" style="width:70px;">AKTUAL</th>
                                <th class="col-hdr" style="width:76px;">PENAMBAHAN<br>RUTIN</th>
                                <th class="col-hdr" style="width:76px;">PENAMBAHAN<br>EKSTRA</th>
                                <th class="col-hdr" style="width:62px;">PIC</th>
                                <th class="col-hdr" style="width:62px;">HASIL<br>AKHIR</th>
                                <th class="col-hdr" style="width:75px;">KET</th>
                            </tr>

                            {{-- ROWS 10..N: DAFTAR TANGKI & PARAMETER LINE --}}
                            @forelse($tanks as $tank)
                                @php $rowCount = count($tank['rows']); @endphp
                                @foreach($tank['rows'] as $rIdx => $row)
                                    @php
                                        $actualCls = match ($row['verdict'] ?? null) {
                                            'pass' => 'val-pass',
                                            'warning' => 'val-warning',
                                            'fail' => 'val-fail',
                                            default => (!empty($row['is_tank_header']) ? '' : (empty($row['scheduled_today']) && ($row['actual'] ?? '') === '' ? 'cell-off' : '')),
                                        };
                                    @endphp
                                    <tr>
                                        @if($rIdx === 0)
                                            <td rowspan="{{ $rowCount }}" style="text-align:center; font-weight:bold;">{{ $tank['no'] }}</td>
                                        @endif

                                        <td colspan="2" class="{{ !empty($row['is_tank_header']) ? 'tank-parent' : (!empty($row['is_sub_item']) ? 'sub-indent' : '') }}">
                                            {{ $row['label'] }}
                                        </td>

                                        @if(empty($row['skip_freq_cell']))
                                            <td @if(($row['freq_rowspan'] ?? 1) > 1) rowspan="{{ $row['freq_rowspan'] }}" @endif style="text-align:center; font-size:9px; white-space:nowrap;">
                                                {{ $row['frequency'] }}
                                            </td>
                                        @endif

                                        @if($rIdx === 0)
                                            <td rowspan="{{ $rowCount }}" style="text-align:center; font-family:monospace; font-weight:bold;">
                                                {{ $tank['volume'] !== null ? number_format((float) $tank['volume'], 0, ',', '') : '' }}
                                            </td>
                                        @endif

                                        <td colspan="2" style="text-align:center; font-size:9px; white-space:nowrap;">
                                            {{ $row['standard'] }}
                                        </td>

                                        <td colspan="2" class="{{ $actualCls }}" style="text-align:center; font-family:monospace;">
                                            {{ $row['actual'] }}
                                        </td>

                                        <td style="text-align:center; font-family:monospace; font-size:9px;">{{ $row['penambahan_rutin'] }}</td>
                                        <td style="text-align:center; font-family:monospace; font-size:9px;">{{ $row['penambahan_ekstra'] }}</td>
                                        <td style="text-align:center; font-size:8.5px;">{{ $row['pic'] }}</td>
                                        <td style="text-align:center; font-family:monospace; font-size:9px;">{{ $row['hasil_akhir'] }}</td>
                                        <td style="font-size:8.5px;">{{ $row['ket'] }}</td>
                                    </tr>
                                @endforeach
                            @empty
                                <tr>
                                    <td colspan="14" style="text-align:center; padding:18px; color:#64748b;">
                                        Belum ada master jadwal tangki analisa untuk Line <strong>{{ $lc }}</strong>. Jalankan seeder <code>SolutionAnalysisSeeder</code> terlebih dahulu.
                                    </td>
                                </tr>
                            @endforelse

                            {{-- ROW 49+: CATATAN --}}
                            <tr>
                                <td colspan="14" style="vertical-align:top; height:48px; padding:4px 6px;">
                                    <div style="font-weight:bold; margin-bottom:2px;">Catatan :</div>
                                    @if(!empty($sheetNotes))
                                        <div style="font-size:9px; line-height:1.35;">
                                            @foreach($sheetNotes as $nIdx => $nText)
                                                <div>{{ $nIdx + 1 }}. {{ $nText }}</div>
                                            @endforeach
                                        </div>
                                    @endif
                                </td>
                            </tr>
                        </table>

                        {{-- ROW 56: FOOTER FORM CODE --}}
                        <div style="display:flex; justify-content:space-between; align-items:center; margin-top:4px; font-size:9px; font-weight:bold;">
                            <span>FES-PLB-2-008</span>
                            <span>PT. Elektroplating Superindo</span>
                        </div>
                    </div>
                </div>
            </div>
        @endforeach
    </div>
</div>
@endsection

@push('scripts')
<script>
    function switchAnalisaPrintTab(lineCode) {
        document.querySelectorAll('.excel-analisa-pane').forEach((pane) => {
            const isTarget = pane.getAttribute('data-pane-line') === lineCode;
            pane.classList.toggle('hidden', !isTarget);
            pane.classList.toggle('is-active-pane', isTarget);
        });

        document.querySelectorAll('.analisa-line-tab').forEach((btn) => {
            const isTarget = btn.getAttribute('data-tab-line') === lineCode;
            btn.classList.toggle('bg-[#1F3864]', isTarget);
            btn.classList.toggle('text-white', isTarget);
            btn.classList.toggle('border-[#1F3864]', isTarget);
            btn.classList.toggle('shadow-xs', isTarget);
            btn.classList.toggle('bg-slate-50', !isTarget);
            btn.classList.toggle('text-slate-700', !isTarget);
            btn.classList.toggle('border-slate-300', !isTarget);
        });

        const lineInput = document.getElementById('print-date-line-input');
        if (lineInput) lineInput.value = lineCode;

        const backLink = document.getElementById('back-to-list-link');
        if (backLink) {
            const u = new URL(backLink.href, window.location.origin);
            u.searchParams.set('line', lineCode);
            backLink.href = u.toString();
        }

        const currentUrl = new URL(window.location.href);
        currentUrl.searchParams.set('line', lineCode);
        window.history.replaceState({}, '', currentUrl.toString());
    }

    function printActiveLineSheet() {
        const wrapper = document.getElementById('excel-analisa-wrapper');
        if (wrapper) wrapper.classList.remove('print-all-lines');
        window.print();
    }

    function printAllLineSheets() {
        const wrapper = document.getElementById('excel-analisa-wrapper');
        if (wrapper) wrapper.classList.add('print-all-lines');
        window.print();
        setTimeout(() => {
            if (wrapper) wrapper.classList.remove('print-all-lines');
        }, 500);
    }

    document.addEventListener('DOMContentLoaded', () => {
        lucide.createIcons();
    });
</script>
@endpush
