@php
    $thkInstruments = ($thicknessInstruments ?? collect())->map(function ($mi) {
        $catCode = strtoupper((string) ($mi->category?->code ?? ''));
        $nm = strtolower((string) $mi->name);
        $isPrimary = $catCode === 'THK' || str_contains($nm, 'thickness') || str_contains($nm, 'x ray') || str_contains($nm, 'x-ray') || str_contains($nm, 'micrometer');

        return [
            'id' => $mi->id,
            'code' => $mi->code,
            'name' => $mi->name,
            'brand' => $mi->brand ?: '',
            'serial' => $mi->serial_number ?: '',
            'location' => $mi->location ?: $mi->line_code ?: '',
            'is_primary' => $isPrimary,
            'label' => trim($mi->code.' · '.$mi->name.($mi->brand ? ' ('.$mi->brand.')' : '').($mi->serial_number ? ' · '.$mi->serial_number : '')),
        ];
    })->values()->all();

    $defaultDateIso = now()->year === (int) $year && now()->month === (int) $month
        ? now()->format('Y-m-d')
        : sprintf('%04d-%02d-01', $year, $month);

    $defaultPicName = auth()->user()?->name ?? 'Staff QA';
    $thkLinesList = $lines ?? ['PZ6', 'PZIR', 'PBR', 'PN1', 'PHC', 'PEN'];
@endphp

@if(session('thickness_sheet_id'))
    <div class="px-4 py-2.5 rounded-lg border-2 border-emerald-600 bg-emerald-50 text-emerald-950 text-xs font-semibold flex flex-wrap items-center justify-between gap-2">
        <span>Laporan Pengechekan Thickness Harian (<strong>FES-PQA-1-017</strong>) tersimpan dan siap dicetak.</span>
        <a href="{{ route('qa-schedule.thickness-daily.print', session('thickness_sheet_id')) }}" target="_blank"
           class="px-3 py-1 rounded bg-emerald-700 hover:bg-emerald-800 text-white text-[11px] font-extrabold">
            🖨️ Cetak Laporan FES-PQA-1-017
        </a>
    </div>
@endif

<div class="bg-white border border-slate-400 rounded-lg p-4 space-y-3">
    <div class="flex flex-wrap items-center justify-between gap-2 border-b border-slate-200 pb-2.5">
        <div>
            <div class="flex items-center gap-2">
                <span class="px-2 py-0.5 rounded bg-slate-900 text-white font-mono text-[10px] font-bold">FES-PQA-1-017</span>
                <h3 class="text-xs font-extrabold uppercase text-slate-900">Pelaksanaan Input Pengechekan Thickness Harian</h3>
            </div>
            <p class="text-[11px] text-slate-500 mt-0.5">Alat ukur diambil langsung dari <strong>Master Alat Ukur QA</strong>. Tersedia tombol <strong>Lampiran</strong> opsional per baris (foto/PDF/Excel) dan otomatis memperbarui status jadwal Thickness.</p>
        </div>
        <div class="flex flex-wrap items-center gap-1.5">
            <input type="date" id="thk-daily-date-picker" value="{{ $defaultDateIso }}"
                   onchange="syncThicknessDailyDate(this.value)"
                   class="px-2.5 py-1 border border-slate-300 rounded font-mono text-xs font-bold text-slate-800 bg-white">
            <button type="button" onclick="loadThicknessSchedulesForDate(document.getElementById('thk-daily-date-picker').value)"
                    class="px-2.5 py-1 rounded bg-[#4e73df] hover:bg-[#3c5fc2] text-white text-[11px] font-bold">
                Muat Jadwal Tanggal Ini
            </button>
            <button type="button" onclick="addThicknessDailyRow()"
                    class="px-2.5 py-1 rounded bg-slate-800 hover:bg-slate-900 text-white text-[11px] font-bold">
                + Tambah Baris
            </button>
        </div>
    </div>

    <form method="POST" action="{{ route('qa-schedule.thickness-daily.store') }}" enctype="multipart/form-data" id="thickness-daily-form" class="space-y-3 text-xs">
        @csrf
        <input type="hidden" name="report_date" id="thk-report-date-hidden" value="{{ $defaultDateIso }}">

        {{-- FORM FES-PQA-1-017 (LAYOUT SESUAI EXCEL 017 ZINC) --}}
        <div class="overflow-x-auto border-2 border-slate-900 rounded bg-white">
            {{-- KOP DOKUMEN FES-PQA-1-017 --}}
            <table style="width:100%; border-collapse:collapse; table-layout:fixed; min-width:1240px;">
                <colgroup>
                    <col style="width:11%;">
                    <col style="width:62%;">
                    <col style="width:9%;">
                    <col style="width:9%;">
                    <col style="width:9%;">
                </colgroup>
                <tr>
                    <td style="border-right:1px solid #0f172a; border-bottom:1px solid #0f172a; text-align:center; padding:6px 4px; vertical-align:middle;">
                        <div style="font-size:15px; font-weight:900; letter-spacing:1px; color:#0f172a;">EPINDO</div>
                        <div style="font-size:10px; font-weight:700; color:#334155; border-top:1px solid #0f172a; margin-top:4px; padding-top:2px;">ISO 9001</div>
                    </td>
                    <td style="border-right:1px solid #0f172a; border-bottom:1px solid #0f172a; text-align:center; padding:6px 8px; vertical-align:middle;">
                        <div style="font-size:15px; font-weight:900; letter-spacing:0.5px; color:#0f172a;">LAPORAN PENGECHEKAN THICKNESS HARIAN</div>
                        <div style="font-size:11px; font-weight:700; color:#1e293b; border-top:1px solid #0f172a; margin-top:4px; padding-top:3px;">
                            TANGGAL : <span id="thk-kop-tanggal">{{ \Carbon\Carbon::parse($defaultDateIso)->translatedFormat('d F Y') }}</span>
                        </div>
                    </td>
                    <td style="border-right:1px solid #0f172a; border-bottom:1px solid #0f172a; text-align:center; padding:0; vertical-align:top;">
                        <div style="font-size:10px; font-weight:700; border-bottom:1px solid #0f172a; padding:2px; background:#f8fafc;">Disetujui</div>
                        <div style="height:34px;"></div>
                        <div style="font-size:9px; font-weight:800; border-top:1px solid #0f172a; padding:2px; background:#f8fafc;">SPV QA</div>
                    </td>
                    <td style="border-right:1px solid #0f172a; border-bottom:1px solid #0f172a; text-align:center; padding:0; vertical-align:top;">
                        <div style="font-size:10px; font-weight:700; border-bottom:1px solid #0f172a; padding:2px; background:#f8fafc;">Diperiksa</div>
                        <div style="height:34px;"></div>
                        <div style="font-size:9px; font-weight:800; border-top:1px solid #0f172a; padding:2px; background:#f8fafc;">SPV QA</div>
                    </td>
                    <td style="border-bottom:1px solid #0f172a; text-align:center; padding:0; vertical-align:top;">
                        <div style="font-size:10px; font-weight:700; border-bottom:1px solid #0f172a; padding:2px; background:#f8fafc;">Dibuat</div>
                        <div style="height:34px; display:flex; align-items:center; justify-content:center; font-size:9px; color:#334155; font-weight:600;">{{ $defaultPicName }}</div>
                        <div style="font-size:9px; font-weight:800; border-top:1px solid #0f172a; padding:2px; background:#f8fafc;">STAFF QA</div>
                    </td>
                </tr>
            </table>

            {{-- TABEL 12 KOLOM FES-PQA-1-017 --}}
            <table style="width:100%; border-collapse:collapse; table-layout:fixed; min-width:1240px; font-size:11px;">
                <colgroup>
                    <col style="width:8%;">   {{-- SCHEDULE --}}
                    <col style="width:5.5%;"> {{-- LINE --}}
                    <col style="width:8.5%;"> {{-- ID CUST. --}}
                    <col style="width:12.5%;">{{-- NAMA PART --}}
                    <col style="width:9%;">   {{-- SPECIFICATION --}}
                    <col style="width:14%;">  {{-- ALAT UKUR (QA) --}}
                    <col style="width:4.5%;"> {{-- MIN --}}
                    <col style="width:4.5%;"> {{-- MAK --}}
                    <col style="width:5%;">   {{-- POIN 1 --}}
                    <col style="width:5%;">   {{-- POIN 2 --}}
                    <col style="width:5%;">   {{-- KEPUTUSAN --}}
                    <col style="width:7.5%;"> {{-- LAMPIRAN --}}
                    <col style="width:7%;">   {{-- TINDAKAN --}}
                    <col style="width:6%;">   {{-- PIC --}}
                    <col style="width:2%;">   {{-- HAPUS --}}
                </colgroup>
                <thead>
                    <tr style="background:#e2e8f0; color:#0f172a; font-weight:800; text-align:center;">
                        <th rowspan="2" style="border:1px solid #0f172a; padding:4px 2px;">SCHEDULE</th>
                        <th rowspan="2" style="border:1px solid #0f172a; padding:4px 2px;">LINE</th>
                        <th rowspan="2" style="border:1px solid #0f172a; padding:4px 2px;">ID CUST.</th>
                        <th rowspan="2" style="border:1px solid #0f172a; padding:4px 2px;">NAMA PART</th>
                        <th rowspan="2" style="border:1px solid #0f172a; padding:4px 2px;">SPECIFICATION</th>
                        <th rowspan="2" style="border:1px solid #0f172a; padding:4px 2px;">ALAT UKUR (QA)</th>
                        <th colspan="2" style="border:1px solid #0f172a; padding:3px 2px;">STANDAR (MIKRON)</th>
                        <th colspan="2" style="border:1px solid #0f172a; padding:3px 2px;">HASIL CEK</th>
                        <th rowspan="2" style="border:1px solid #0f172a; padding:4px 2px;">KEPUTUSAN</th>
                        <th rowspan="2" style="border:1px solid #0f172a; padding:4px 2px;">LAMPIRAN</th>
                        <th rowspan="2" style="border:1px solid #0f172a; padding:4px 2px;">TINDAKAN</th>
                        <th rowspan="2" style="border:1px solid #0f172a; padding:4px 2px;">PIC</th>
                        <th rowspan="2" style="border:1px solid #0f172a; padding:4px 2px;">×</th>
                    </tr>
                    <tr style="background:#f1f5f9; color:#0f172a; font-weight:800; text-align:center; font-size:10px;">
                        <th style="border:1px solid #0f172a; padding:2px;">MIN</th>
                        <th style="border:1px solid #0f172a; padding:2px;">MAK</th>
                        <th style="border:1px solid #0f172a; padding:2px;">POIN 1</th>
                        <th style="border:1px solid #0f172a; padding:2px;">POIN 2</th>
                    </tr>
                </thead>
                <tbody id="thk-daily-rows-container">
                    {{-- Diisi dinamis oleh JS --}}
                </tbody>
            </table>

            {{-- FOOTER FORM FES-PQA-1-017 --}}
            <div style="display:flex; justify-content:space-between; align-items:center; padding:4px 10px; background:#f8fafc; border-top:1px solid #0f172a; font-size:10px; font-weight:700; color:#334155;">
                <span style="font-family:monospace;">FES-PQA-1-017</span>
                <span>PT. Elektroplating Superindo</span>
            </div>
        </div>

        <div class="flex flex-wrap items-center justify-between gap-2">
            <div class="flex-1 min-w-[240px]">
                <input type="text" name="notes" placeholder="Catatan umum pengecekan Thickness harian (opsional)..." class="w-full px-2.5 py-1.5 border border-slate-300 rounded text-xs">
            </div>
            <div class="flex items-center gap-2">
                <button type="button" onclick="addThicknessDailyRow()" class="px-3 py-1.5 bg-slate-100 hover:bg-slate-200 border border-slate-300 text-slate-800 rounded font-bold text-xs">
                    + Tambah Baris
                </button>
                <button type="submit" class="px-4 py-1.5 bg-emerald-700 hover:bg-emerald-800 text-white rounded font-bold text-xs">
                    Simpan Laporan Thickness Harian (FES-PQA-1-017)
                </button>
            </div>
        </div>
    </form>
</div>

{{-- ARSIP LAPORAN PENGECHEKAN THICKNESS HARIAN (FES-PQA-1-017) --}}
@if(!empty($thicknessDailySheets))
    <div class="bg-white border border-slate-400 rounded-lg overflow-hidden">
        <div class="px-3.5 py-2 bg-slate-900 text-white text-xs font-extrabold flex items-center justify-between">
            <span>Arsip Laporan Pengechekan Thickness Harian (FES-PQA-1-017) — {{ $monthNames[$month] }} {{ $year }} ({{ count($thicknessDailySheets) }} dokumen)</span>
            <span class="text-[10px] font-mono text-slate-300">ISO 9001 · A4 Landscape</span>
        </div>
        <div class="overflow-x-auto">
            <table class="w-full text-left border-collapse text-[11px]">
                <thead>
                    <tr class="bg-slate-100 border-b border-slate-300 text-slate-700">
                        <th class="py-1.5 px-2.5">No. Dokumen</th>
                        <th class="py-1.5 px-2.5">Tanggal</th>
                        <th class="py-1.5 px-2.5 text-center">Hasil (OK / NG)</th>
                        <th class="py-1.5 px-2.5 text-center">Lampiran</th>
                        <th class="py-1.5 px-2.5 text-center">Pengesahan</th>
                        <th class="py-1.5 px-2.5 text-right">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-200">
                    @foreach($thicknessDailySheets as $tds)
                        <tr>
                            <td class="py-1.5 px-2.5 font-mono font-bold text-slate-900">{{ $tds['document_no'] ?? $tds['id'] }}</td>
                            <td class="py-1.5 px-2.5 font-mono">{{ $tds['report_date'] ?? '-' }}</td>
                            <td class="py-1.5 px-2.5 text-center font-mono">
                                <span class="px-1.5 py-0.5 rounded bg-emerald-100 text-emerald-800 text-[10px] font-bold">OK: {{ $tds['summary']['ok'] ?? 0 }}</span>
                                @if(($tds['summary']['ng'] ?? 0) > 0)
                                    <span class="ml-1 px-1.5 py-0.5 rounded bg-rose-100 text-rose-800 text-[10px] font-bold">NG: {{ $tds['summary']['ng'] }}</span>
                                @endif
                            </td>
                            <td class="py-1.5 px-2.5 text-center font-mono text-[10px]">
                                @php $attCnt = (int) ($tds['summary']['attachments'] ?? 0); @endphp
                                @if($attCnt > 0)
                                    <span class="px-1.5 py-0.5 rounded bg-blue-100 text-blue-800 font-bold">📎 {{ $attCnt }} file</span>
                                @else
                                    <span class="text-slate-400">—</span>
                                @endif
                            </td>
                            <td class="py-1.5 px-2.5 text-center text-[10px]">
                                @if(!empty($tds['disetujui_by']))
                                    <span class="px-1.5 py-0.5 rounded bg-slate-900 text-white font-bold">APPROVED · {{ $tds['disetujui_by'] }}</span>
                                @elseif(!empty($tds['diperiksa_by']))
                                    <span class="px-1.5 py-0.5 rounded bg-blue-100 text-blue-800 font-bold">DIPERIKSA · {{ $tds['diperiksa_by'] }}</span>
                                @else
                                    <span class="px-1.5 py-0.5 rounded bg-amber-100 text-amber-800 font-bold">DIBUAT · {{ $tds['dibuat_by'] ?? 'Staff QA' }}</span>
                                @endif
                            </td>
                            <td class="py-1.5 px-2.5 text-right whitespace-nowrap">
                                <a href="{{ route('qa-schedule.thickness-daily.print', $tds['id']) }}" target="_blank"
                                   class="px-2 py-0.5 rounded bg-emerald-700 hover:bg-emerald-800 text-white text-[10px] font-bold">
                                    🖨️ Cetak FES-PQA-1-017
                                </a>
                                @if(!empty($canApproveQa) && empty($tds['diperiksa_by']))
                                    <form method="POST" action="{{ route('qa-schedule.thickness-daily.approve', $tds['id']) }}" class="inline ml-1">
                                        @csrf
                                        <input type="hidden" name="stage" value="diperiksa">
                                        <button type="submit" class="px-2 py-0.5 rounded bg-blue-700 hover:bg-blue-800 text-white text-[10px] font-bold">Diperiksa</button>
                                    </form>
                                @endif
                                @if(!empty($canApproveQa) && empty($tds['disetujui_by']))
                                    <form method="POST" action="{{ route('qa-schedule.thickness-daily.approve', $tds['id']) }}" class="inline ml-1">
                                        @csrf
                                        <input type="hidden" name="stage" value="disetujui">
                                        <button type="submit" class="px-2 py-0.5 rounded bg-slate-900 hover:bg-slate-800 text-white text-[10px] font-bold">Disetujui</button>
                                    </form>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>
@endif

<script>
(function () {
    const THK_QA_INSTRUMENTS = @json($thkInstruments);
    const THK_SCHEDULES_BY_DATE = @json($thicknessSchedulesPayload ?? []);
    const THK_LINES = @json(array_values($thkLinesList));
    const DEFAULT_PIC = @json($defaultPicName);
    const DEFAULT_DATE = @json($defaultDateIso);
    let thkRowSeq = 0;

    function buildQaInstrumentSelectHtml(selectedId) {
        const primary = THK_QA_INSTRUMENTS.filter(function (i) { return i.is_primary; });
        const others = THK_QA_INSTRUMENTS.filter(function (i) { return !i.is_primary; });
        const defId = selectedId || (primary.length > 0 ? primary[0].id : '');

        let html = '<option value="">-- Pilih Alat Ukur QA --</option>';
        if (primary.length > 0) {
            html += '<optgroup label="Alat Ukur Thickness &amp; X-Ray (QA)">';
            primary.forEach(function (i) {
                const sel = String(i.id) === String(defId) ? ' selected' : '';
                html += '<option value="' + i.id + '"' + sel + '>' + i.label + '</option>';
            });
            html += '</optgroup>';
        }
        if (others.length > 0) {
            html += '<optgroup label="Alat Ukur QA Lainnya">';
            others.forEach(function (i) {
                const sel = String(i.id) === String(defId) ? ' selected' : '';
                html += '<option value="' + i.id + '"' + sel + '>' + i.label + '</option>';
            });
            html += '</optgroup>';
        }
        return html;
    }

    function buildLineOptionsHtml(selectedLine) {
        let html = '<option value="">-</option>';
        THK_LINES.forEach(function (lc) {
            const sel = String(lc).toUpperCase() === String(selectedLine || '').toUpperCase() ? ' selected' : '';
            html += '<option value="' + lc + '"' + sel + '>' + lc + '</option>';
        });
        return html;
    }

    window.syncThicknessDailyDate = function (isoDate) {
        const hidden = document.getElementById('thk-report-date-hidden');
        if (hidden) hidden.value = isoDate;
        const kop = document.getElementById('thk-kop-tanggal');
        if (kop && isoDate) {
            const parts = isoDate.split('-');
            if (parts.length === 3) {
                const months = ['Januari','Februari','Maret','April','Mei','Juni','Juli','Agustus','September','Oktober','November','Desember'];
                kop.textContent = parseInt(parts[2], 10) + ' ' + (months[parseInt(parts[1], 10) - 1] || parts[1]) + ' ' + parts[0];
            }
        }
    };

    window.loadThicknessSchedulesForDate = function (isoDate) {
        window.syncThicknessDailyDate(isoDate);
        const container = document.getElementById('thk-daily-rows-container');
        if (!container) return;
        const list = THK_SCHEDULES_BY_DATE[isoDate] || [];
        container.innerHTML = '';
        thkRowSeq = 0;

        if (list.length === 0) {
            window.addThicknessDailyRow();
            window.addThicknessDailyRow();
            window.addThicknessDailyRow();
            return;
        }
        list.forEach(function (item) {
            window.addThicknessDailyRow(item);
        });
    };

    window.addThicknessDailyRow = function (preset) {
        const container = document.getElementById('thk-daily-rows-container');
        if (!container) return;
        const idx = thkRowSeq++;
        const p = preset || {};

        const inp = 'width:100%; padding:2px 4px; border:1px solid #cbd5e1; border-radius:2px; font-size:10.5px; background:#fff;';
        const num = inp + ' font-family:monospace; text-align:center;';

        const tr = document.createElement('tr');
        tr.setAttribute('data-thk-row', idx);
        tr.innerHTML =
            '<td style="border:1px solid #0f172a; padding:2px;">' +
                '<input type="hidden" name="rows[' + idx + '][qa_test_schedule_id]" value="' + (p.qa_test_schedule_id || '') + '">' +
                '<input type="text" name="rows[' + idx + '][schedule_ref]" value="' + (p.schedule_ref || '') + '" placeholder="QA-THK-..." style="' + num + ' font-size:9.5px;">' +
            '</td>' +
            '<td style="border:1px solid #0f172a; padding:2px;">' +
                '<select name="rows[' + idx + '][line_code]" style="' + num + ' font-weight:700; color:#1d4ed8;">' + buildLineOptionsHtml(p.line_code) + '</select>' +
            '</td>' +
            '<td style="border:1px solid #0f172a; padding:2px;">' +
                '<input type="text" name="rows[' + idx + '][id_cust]" value="' + (p.id_cust || '') + '" placeholder="ID / Customer" style="' + inp + '">' +
            '</td>' +
            '<td style="border:1px solid #0f172a; padding:2px;">' +
                '<input type="text" name="rows[' + idx + '][nama_part]" value="' + (p.nama_part || '') + '" placeholder="Nama Part" style="' + inp + ' font-weight:600;">' +
            '</td>' +
            '<td style="border:1px solid #0f172a; padding:2px;">' +
                '<input type="text" name="rows[' + idx + '][specification]" value="' + (p.specification || '') + '" placeholder="Zn Blue / Ni-Cr" style="' + inp + '">' +
            '</td>' +
            '<td style="border:1px solid #0f172a; padding:2px;">' +
                '<select name="rows[' + idx + '][measuring_instrument_id]" style="' + inp + ' font-size:10px; color:#0f172a;">' + buildQaInstrumentSelectHtml(p.measuring_instrument_id) + '</select>' +
            '</td>' +
            '<td style="border:1px solid #0f172a; padding:2px;">' +
                '<input type="number" step="any" name="rows[' + idx + '][std_min]" value="' + (p.std_min !== undefined ? p.std_min : '') + '" oninput="recalcThicknessRow(' + idx + ')" placeholder="Min" style="' + num + '">' +
            '</td>' +
            '<td style="border:1px solid #0f172a; padding:2px;">' +
                '<input type="number" step="any" name="rows[' + idx + '][std_max]" value="' + (p.std_max !== undefined ? p.std_max : '') + '" oninput="recalcThicknessRow(' + idx + ')" placeholder="Mak" style="' + num + '">' +
            '</td>' +
            '<td style="border:1px solid #0f172a; padding:2px;">' +
                '<input type="number" step="any" name="rows[' + idx + '][poin_1]" oninput="recalcThicknessRow(' + idx + ')" placeholder="P1" style="' + num + ' font-weight:700;">' +
            '</td>' +
            '<td style="border:1px solid #0f172a; padding:2px;">' +
                '<input type="number" step="any" name="rows[' + idx + '][poin_2]" oninput="recalcThicknessRow(' + idx + ')" placeholder="P2" style="' + num + ' font-weight:700;">' +
            '</td>' +
            '<td style="border:1px solid #0f172a; padding:2px; text-align:center;">' +
                '<select name="rows[' + idx + '][keputusan]" id="thk-keputusan-' + idx + '" style="width:100%; padding:2px; border:1px solid #cbd5e1; border-radius:2px; font-weight:800; text-align:center; font-size:10.5px; background:#fff;">' +
                    '<option value="">-</option>' +
                    '<option value="OK">OK</option>' +
                    '<option value="NG">NG</option>' +
                '</select>' +
            '</td>' +
            '<td style="border:1px solid #0f172a; padding:2px; text-align:center;">' +
                '<input type="file" name="rows[' + idx + '][attachment]" id="thk-att-' + idx + '" accept=".pdf,.jpg,.jpeg,.png,.webp,.xlsx,.xls,.doc,.docx" onchange="onThicknessAttachmentChange(' + idx + ', this)" style="display:none;">' +
                '<button type="button" onclick="document.getElementById(\'thk-att-' + idx + '\').click()" id="thk-att-btn-' + idx + '" style="width:100%; padding:2px 4px; border:1px solid #94a3b8; border-radius:3px; background:#f8fafc; color:#1e293b; font-size:9.5px; font-weight:700; cursor:pointer; overflow:hidden; text-overflow:ellipsis; white-space:nowrap;">📎 Lampirkan</button>' +
            '</td>' +
            '<td style="border:1px solid #0f172a; padding:2px;">' +
                '<input type="text" name="rows[' + idx + '][tindakan]" placeholder="Jika NG..." style="' + inp + '">' +
            '</td>' +
            '<td style="border:1px solid #0f172a; padding:2px;">' +
                '<input type="text" name="rows[' + idx + '][pic]" value="' + (p.pic || DEFAULT_PIC) + '" style="' + inp + ' font-size:10px;">' +
            '</td>' +
            '<td style="border:1px solid #0f172a; text-align:center;">' +
                '<button type="button" onclick="this.closest(\'tr\').remove()" title="Hapus baris" style="color:#dc2626; font-weight:900; font-size:13px; background:none; border:none; cursor:pointer;">×</button>' +
            '</td>';

        container.appendChild(tr);
    };

    window.onThicknessAttachmentChange = function (idx, inputEl) {
        const btn = document.getElementById('thk-att-btn-' + idx);
        if (!btn) return;
        if (inputEl.files && inputEl.files.length > 0) {
            const fname = inputEl.files[0].name;
            btn.textContent = '📎 ' + fname;
            btn.title = fname;
            btn.style.background = '#dbeafe';
            btn.style.borderColor = '#2563eb';
            btn.style.color = '#1e40af';
        } else {
            btn.textContent = '📎 Lampirkan';
            btn.title = '';
            btn.style.background = '#f8fafc';
            btn.style.borderColor = '#94a3b8';
            btn.style.color = '#1e293b';
        }
    };

    window.recalcThicknessRow = function (idx) {
        const minEl = document.querySelector('input[name="rows[' + idx + '][std_min]"]');
        const maxEl = document.querySelector('input[name="rows[' + idx + '][std_max]"]');
        const p1El = document.querySelector('input[name="rows[' + idx + '][poin_1]"]');
        const p2El = document.querySelector('input[name="rows[' + idx + '][poin_2]"]');
        const kepEl = document.getElementById('thk-keputusan-' + idx);
        if (!kepEl) return;

        const min = minEl && minEl.value !== '' ? parseFloat(minEl.value) : null;
        const max = maxEl && maxEl.value !== '' ? parseFloat(maxEl.value) : null;
        const vals = [];
        if (p1El && p1El.value !== '') vals.push(parseFloat(p1El.value));
        if (p2El && p2El.value !== '') vals.push(parseFloat(p2El.value));

        if (vals.length === 0) {
            kepEl.value = '';
            kepEl.style.background = '#fff';
            kepEl.style.color = '#0f172a';
            return;
        }

        let isOk = true;
        vals.forEach(function (v) {
            if (min !== null && v < min) isOk = false;
            if (max !== null && v > max) isOk = false;
        });

        kepEl.value = isOk ? 'OK' : 'NG';
        kepEl.style.background = isOk ? '#ecfdf5' : '#fff1f2';
        kepEl.style.color = isOk ? '#047857' : '#be123c';
    };

    // Muat otomatis jadwal tanggal terpilih saat halaman dibuka
    window.loadThicknessSchedulesForDate(DEFAULT_DATE);
})();
</script>
