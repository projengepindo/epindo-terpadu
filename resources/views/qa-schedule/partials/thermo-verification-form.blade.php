@php
    $thermoInstruments = $instruments
        ->where('is_active', true)
        ->filter(fn ($i) => str_contains(strtolower((string) $i->name), 'thermo'))
        ->values();

    $defaultTempRef = $referenceInstruments->first(function ($r) {
        $n = strtolower((string) $r->name);

        return str_contains($n, 'temp') || str_contains($n, 'thermo') || str_contains($n, 'suhu');
    }) ?? $referenceInstruments->first();

    $thermoInstPayload = $thermoInstruments->map(fn ($i) => [
        'id' => $i->id,
        'code' => $i->code,
        'name' => $i->name,
        'brand' => $i->brand ?: '',
        'model' => $i->model ?: '',
        'serial' => $i->serial_number ?: '',
        'location' => strtoupper((string) ($i->location ?: $i->line_code ?: '')),
        'label' => trim($i->code.' · '.($i->brand ?: $i->name).($i->model ? ' '.$i->model : '').($i->serial_number ? ' (SN: '.$i->serial_number.')' : '')),
        'tolerance' => $i->tolerance !== null ? (float) $i->tolerance : 2,
    ])->values()->all();

    $monthIndoFull = [
        1 => 'Januari', 2 => 'Februari', 3 => 'Maret', 4 => 'April', 5 => 'Mei', 6 => 'Juni',
        7 => 'Juli', 8 => 'Agustus', 9 => 'September', 10 => 'Oktober', 11 => 'November', 12 => 'Desember',
    ];
    $defaultPeriode = ($monthIndoFull[(int) $month] ?? now()->format('F')).' '.$year;
    $thermoLocs = ['PZ6', 'PHC', 'PBR', 'PN1', 'PZI', 'PEN', 'PQA', 'MTC'];
@endphp

<div id="verif-mode-thermo" class="hidden space-y-3">
    <form method="POST" action="{{ route('qa-calibration.records.verification-thermo.store') }}" id="thermo-fespqa-form" class="space-y-3 text-xs">
        @csrf

        {{-- Bar Metadata & Muat Cepat Per Lokasi --}}
        <div class="p-3 rounded border border-indigo-200 bg-indigo-50/40 space-y-2.5">
            <div class="grid grid-cols-1 md:grid-cols-6 gap-2">
                <div class="md:col-span-2">
                    <label class="block text-[10px] font-bold text-indigo-800 mb-0.5">Alat Acuan Terkalibrasi Eksternal (KAN Valid) *</label>
                    <select name="reference_instrument_id" required class="w-full px-2 py-1.5 border border-indigo-300 rounded bg-white font-semibold text-xs">
                        <option value="">-- Pilih Alat Acuan Suhu --</option>
                        @foreach($referenceInstruments as $ref)
                            <option value="{{ $ref->id }}" @selected($defaultTempRef && $defaultTempRef->id === $ref->id)>
                                {{ $ref->code }} · {{ $ref->name }} (Exp: {{ $ref->next_calibration_due?->format('d/m/Y') ?? '-' }})
                            </option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="block text-[10px] font-bold text-slate-700 mb-0.5">Tgl Verifikasi *</label>
                    <input type="date" name="verification_date" value="{{ now()->format('Y-m-d') }}" required class="w-full px-2 py-1.5 border border-slate-300 rounded bg-white font-mono text-xs">
                </div>
                <div>
                    <label class="block text-[10px] font-bold text-slate-700 mb-0.5">Periode Check Sheet *</label>
                    <input type="text" name="periode" id="thermo-periode-input" value="{{ $defaultPeriode }}" oninput="document.getElementById('thermo-kop-periode').textContent = this.value || '-'" class="w-full px-2 py-1.5 border border-slate-300 rounded bg-white font-semibold text-xs">
                </div>
                <div>
                    <label class="block text-[10px] font-bold text-slate-700 mb-0.5">Suhu Ruang (°C)</label>
                    <input type="number" step="0.1" name="ambient_temperature" value="25.0" class="w-full px-2 py-1.5 border border-slate-300 rounded bg-white font-mono text-xs">
                </div>
                <div>
                    <label class="block text-[10px] font-bold text-slate-700 mb-0.5">Kelembaban (%RH)</label>
                    <input type="number" step="0.1" name="ambient_humidity" value="55.0" class="w-full px-2 py-1.5 border border-slate-300 rounded bg-white font-mono text-xs">
                </div>
            </div>

            <div class="flex flex-wrap items-center justify-between gap-2 pt-1 border-t border-indigo-200/70">
                <div class="flex flex-wrap items-center gap-1">
                    <span class="text-[10px] font-extrabold uppercase text-indigo-900 mr-1">Muat Cepat Thermo Controller per Lokasi:</span>
                    @foreach($thermoLocs as $tl)
                        @php $cntLoc = $thermoInstruments->filter(fn ($x) => strtoupper((string) ($x->location ?: $x->line_code)) === $tl)->count(); @endphp
                        <button type="button" onclick="loadThermoByLocation('{{ $tl }}')"
                                class="px-2 py-0.5 rounded border border-indigo-300 bg-white hover:bg-indigo-600 hover:text-white text-indigo-800 font-mono text-[10px] font-bold transition">
                            {{ $tl }} ({{ $cntLoc }})
                        </button>
                    @endforeach
                </div>
                <div class="flex items-center gap-1.5">
                    <input type="hidden" name="lokasi_sheet" id="thermo-lokasi-sheet" value="{{ $activeLoc ?: '' }}">
                    <button type="button" onclick="addThermoRow()" class="px-2.5 py-1 rounded bg-slate-800 hover:bg-slate-900 text-white text-[11px] font-bold">
                        + Tambah Baris
                    </button>
                </div>
            </div>
        </div>

        {{-- FORM CHECK SHEET FES-PQA-0-043 (LAYOUT SESUAI EXCEL) --}}
        <div class="overflow-x-auto border-2 border-slate-900 rounded bg-white">
            {{-- KOP DOKUMEN FES-PQA-0-043 --}}
            <table style="width:100%; border-collapse:collapse; table-layout:fixed; min-width:1180px;">
                <colgroup>
                    <col style="width:12%;">
                    <col style="width:58%;">
                    <col style="width:10%;">
                    <col style="width:10%;">
                    <col style="width:10%;">
                </colgroup>
                <tr>
                    <td style="border-right:1px solid #0f172a; border-bottom:1px solid #0f172a; text-align:center; padding:6px 4px; vertical-align:middle;">
                        <div style="font-size:15px; font-weight:900; letter-spacing:1px; color:#0f172a;">EPINDO</div>
                        <div style="font-size:10px; font-weight:700; color:#334155; border-top:1px solid #0f172a; margin-top:4px; padding-top:2px;">ISO 9001</div>
                    </td>
                    <td style="border-right:1px solid #0f172a; border-bottom:1px solid #0f172a; text-align:center; padding:6px 8px; vertical-align:middle;">
                        <div style="font-size:15px; font-weight:900; letter-spacing:0.5px; color:#0f172a;">CHECK SHEET VERIFIKASI INTERNAL THERMOCONTROLER</div>
                        <div style="font-size:11px; font-weight:700; color:#1e293b; border-top:1px solid #0f172a; margin-top:4px; padding-top:3px;">
                            PERIODE : <span id="thermo-kop-periode">{{ $defaultPeriode }}</span>
                        </div>
                    </td>
                    <td style="border-right:1px solid #0f172a; border-bottom:1px solid #0f172a; text-align:center; padding:0; vertical-align:top;">
                        <div style="font-size:10px; font-weight:700; border-bottom:1px solid #0f172a; padding:2px; background:#f8fafc;">Disetujui</div>
                        <div style="height:34px;"></div>
                        <div style="font-size:9px; font-weight:800; border-top:1px solid #0f172a; padding:2px; background:#f8fafc;">KA. DIV. QA</div>
                    </td>
                    <td style="border-right:1px solid #0f172a; border-bottom:1px solid #0f172a; text-align:center; padding:0; vertical-align:top;">
                        <div style="font-size:10px; font-weight:700; border-bottom:1px solid #0f172a; padding:2px; background:#f8fafc;">Diperiksa</div>
                        <div style="height:34px;"></div>
                        <div style="font-size:9px; font-weight:800; border-top:1px solid #0f172a; padding:2px; background:#f8fafc;">SUPERVISOR QA</div>
                    </td>
                    <td style="border-bottom:1px solid #0f172a; text-align:center; padding:0; vertical-align:top;">
                        <div style="font-size:10px; font-weight:700; border-bottom:1px solid #0f172a; padding:2px; background:#f8fafc;">Dilaporkan</div>
                        <div style="height:34px; display:flex; align-items:center; justify-content:center; font-size:9px; color:#334155; font-weight:600;">{{ auth()->user()?->name }}</div>
                        <div style="font-size:9px; font-weight:800; border-top:1px solid #0f172a; padding:2px; background:#f8fafc;">STAFF QA</div>
                    </td>
                </tr>
            </table>

            {{-- TABEL PEMERIKSAAN (TIAP ITEM = 3 BARIS PEMBACAAN) --}}
            <table id="thermo-checksheet-table" style="width:100%; border-collapse:collapse; table-layout:fixed; min-width:1180px; font-size:11px;">
                <colgroup>
                    <col style="width:3%;">   {{-- NO --}}
                    <col style="width:6%;">   {{-- LOKASI --}}
                    <col style="width:17%;">  {{-- NAMA PROSES + ALAT --}}
                    <col style="width:6.5%;"> {{-- DISPLAY --}}
                    <col style="width:7%;">   {{-- AKTUAL (3 baris) --}}
                    <col style="width:6%;">   {{-- SELISIH +- (3 baris) --}}
                    <col style="width:6.5%;"> {{-- RATA-RATA --}}
                    <col style="width:6%;">   {{-- TOLERANSI --}}
                    <col style="width:6%;">   {{-- JUDGMENT --}}
                    <col style="width:11%;">  {{-- ACTION --}}
                    <col style="width:7%;">   {{-- ACTUAL (3 baris) --}}
                    <col style="width:6%;">   {{-- JUDGMENT AKHIR --}}
                    <col style="width:9.5%;"> {{-- KETERANGAN --}}
                    <col style="width:2.5%;"> {{-- HAPUS --}}
                </colgroup>
                <thead>
                    <tr style="background:#e2e8f0; color:#0f172a; font-weight:800; text-align:center;">
                        <th rowspan="2" style="border:1px solid #0f172a; padding:4px 2px;">NO</th>
                        <th rowspan="2" style="border:1px solid #0f172a; padding:4px 2px;">LOKASI</th>
                        <th rowspan="2" style="border:1px solid #0f172a; padding:4px 4px;">NAMA PROSES / ALAT</th>
                        <th rowspan="2" style="border:1px solid #0f172a; padding:4px 2px;">DISPLAY<br><span style="font-size:9px; font-weight:600;">(°C)</span></th>
                        <th rowspan="2" style="border:1px solid #0f172a; padding:4px 2px;">AKTUAL<br><span style="font-size:9px; font-weight:600;">(3x Ukur)</span></th>
                        <th colspan="2" style="border:1px solid #0f172a; padding:3px 2px;">SELISIH</th>
                        <th rowspan="2" style="border:1px solid #0f172a; padding:4px 2px;">TOLERANSI<br><span style="font-size:9px; font-weight:600;">(± °C)</span></th>
                        <th rowspan="2" style="border:1px solid #0f172a; padding:4px 2px;">JUDGMENT</th>
                        <th rowspan="2" style="border:1px solid #0f172a; padding:4px 2px;">ACTION</th>
                        <th rowspan="2" style="border:1px solid #0f172a; padding:4px 2px;">ACTUAL<br><span style="font-size:9px; font-weight:600;">(Pasca Action)</span></th>
                        <th rowspan="2" style="border:1px solid #0f172a; padding:4px 2px;">JUDGMENT</th>
                        <th rowspan="2" style="border:1px solid #0f172a; padding:4px 2px;">KETERANGAN</th>
                        <th rowspan="2" style="border:1px solid #0f172a; padding:4px 2px;">×</th>
                    </tr>
                    <tr style="background:#f1f5f9; color:#0f172a; font-weight:800; text-align:center; font-size:10px;">
                        <th style="border:1px solid #0f172a; padding:2px;">±</th>
                        <th style="border:1px solid #0f172a; padding:2px;">RATA-RATA</th>
                    </tr>
                </thead>
                <tbody id="thermo-rows-container">
                    {{-- Diisi dinamis oleh JS --}}
                </tbody>
            </table>

            {{-- FOOTER FORM FES-PQA-0-043 --}}
            <div style="display:flex; justify-content:space-between; align-items:center; padding:4px 10px; background:#f8fafc; border-top:1px solid #0f172a; font-size:10px; font-weight:700; color:#334155;">
                <span style="font-family:monospace;">FES-PQA-0-043</span>
                <span>PT. Elektroplating Superindo</span>
            </div>
        </div>

        <div class="flex flex-wrap items-center justify-between gap-2">
            <div class="flex-1 min-w-[240px]">
                <input type="text" name="notes" placeholder="Catatan umum verifikasi Thermocontroler (opsional)..." class="w-full px-2.5 py-1.5 border border-slate-300 rounded text-xs">
            </div>
            <div class="flex items-center gap-2">
                <button type="button" onclick="addThermoRow()" class="px-3 py-1.5 bg-slate-100 hover:bg-slate-200 border border-slate-300 text-slate-800 rounded font-bold text-xs">
                    + Tambah Item
                </button>
                <button type="submit" class="px-4 py-1.5 bg-indigo-700 hover:bg-indigo-800 text-white rounded font-bold text-xs">
                    Simpan Check Sheet FES-PQA-0-043
                </button>
            </div>
        </div>
    </form>
</div>

<script>
(function () {
    const THERMO_INSTRUMENTS = @json($thermoInstPayload);
    let thermoRowSeq = 0;

    function buildInstrumentOptions(selectedId) {
        let html = '<option value="">-- Pilih Thermo Controller (opsional) --</option>';
        THERMO_INSTRUMENTS.forEach(function (inst) {
            const sel = String(inst.id) === String(selectedId || '') ? ' selected' : '';
            html += '<option value="' + inst.id + '" data-loc="' + inst.location + '" data-tol="' + inst.tolerance + '"' + sel + '>' +
                inst.location + ' · ' + inst.label + '</option>';
        });
        return html;
    }

    window.setVerificationMode = function (mode) {
        const genDiv = document.getElementById('verif-mode-general');
        const thermoDiv = document.getElementById('verif-mode-thermo');
        const btnGen = document.getElementById('btn-verif-mode-general');
        const btnThermo = document.getElementById('btn-verif-mode-thermo');
        if (!genDiv || !thermoDiv) return;

        if (mode === 'thermo') {
            genDiv.classList.add('hidden');
            thermoDiv.classList.remove('hidden');
            if (btnGen) btnGen.className = 'px-2.5 py-1 rounded text-[11px] font-bold border bg-slate-50 text-slate-700 border-slate-300 hover:bg-slate-100';
            if (btnThermo) btnThermo.className = 'px-2.5 py-1 rounded text-[11px] font-extrabold border bg-indigo-700 text-white border-indigo-700 shadow-xs';
            const container = document.getElementById('thermo-rows-container');
            if (container && container.children.length === 0) {
                const activeLoc = (document.getElementById('thermo-lokasi-sheet')?.value || '').trim();
                if (activeLoc) {
                    window.loadThermoByLocation(activeLoc);
                } else {
                    window.addThermoRow();
                    window.addThermoRow();
                    window.addThermoRow();
                }
            }
        } else {
            thermoDiv.classList.add('hidden');
            genDiv.classList.remove('hidden');
            if (btnGen) btnGen.className = 'px-2.5 py-1 rounded text-[11px] font-extrabold border bg-slate-900 text-white border-slate-900 shadow-xs';
            if (btnThermo) btnThermo.className = 'px-2.5 py-1 rounded text-[11px] font-bold border bg-indigo-50 text-indigo-800 border-indigo-300 hover:bg-indigo-100';
        }
    };

    window.onGeneralInstrumentChange = function (selectEl) {
        if (!selectEl) return;
        const opt = selectEl.options[selectEl.selectedIndex];
        if (!opt) return;
        const text = (opt.text || '').toLowerCase();
        if (text.indexOf('thermo') !== -1) {
            const instId = selectEl.value;
            const found = THERMO_INSTRUMENTS.find(function (i) { return String(i.id) === String(instId); });
            window.setVerificationMode('thermo');
            const container = document.getElementById('thermo-rows-container');
            if (container) {
                container.innerHTML = '';
                thermoRowSeq = 0;
                window.addThermoRow(found ? {
                    measuring_instrument_id: found.id,
                    lokasi: found.location,
                    nama_proses: found.label,
                    toleransi: found.tolerance
                } : {});
                if (found && document.getElementById('thermo-lokasi-sheet')) {
                    document.getElementById('thermo-lokasi-sheet').value = found.location;
                }
            }
        }
    };

    window.loadThermoByLocation = function (loc) {
        const container = document.getElementById('thermo-rows-container');
        if (!container) return;
        const matches = THERMO_INSTRUMENTS.filter(function (i) { return i.location === loc; });
        container.innerHTML = '';
        thermoRowSeq = 0;
        const locInput = document.getElementById('thermo-lokasi-sheet');
        if (locInput) locInput.value = loc;

        if (matches.length === 0) {
            window.addThermoRow({ lokasi: loc });
            return;
        }
        matches.forEach(function (m) {
            window.addThermoRow({
                measuring_instrument_id: m.id,
                lokasi: m.location,
                nama_proses: m.label,
                toleransi: m.tolerance
            });
        });
    };

    window.addThermoRow = function (preset) {
        const container = document.getElementById('thermo-rows-container');
        if (!container) return;
        const idx = thermoRowSeq++;
        const p = preset || {};
        const groupId = 'tc-grp-' + idx;

        const inpStyle = 'width:100%; padding:2px 4px; border:1px solid #cbd5e1; border-radius:2px; font-family:monospace; font-size:11px; text-align:center; background:#fff;';
        const txtStyle = 'width:100%; padding:2px 4px; border:1px solid #cbd5e1; border-radius:2px; font-size:10px; background:#fff;';

        const tr1 = document.createElement('tr');
        tr1.setAttribute('data-tc-group', groupId);
        tr1.setAttribute('data-tc-idx', idx);
        tr1.innerHTML =
            '<td rowspan="3" class="tc-no-cell" style="border:1px solid #0f172a; text-align:center; font-weight:800; font-family:monospace; background:#f8fafc;"></td>' +
            '<td rowspan="3" style="border:1px solid #0f172a; padding:2px; vertical-align:middle;">' +
                '<input type="text" name="rows[' + idx + '][lokasi]" value="' + (p.lokasi || '') + '" placeholder="PZ6" style="' + inpStyle + ' font-weight:700; text-transform:uppercase;">' +
            '</td>' +
            '<td rowspan="3" style="border:1px solid #0f172a; padding:2px 3px; vertical-align:middle;">' +
                '<select name="rows[' + idx + '][measuring_instrument_id]" onchange="onThermoRowInstChange(this, ' + idx + ')" style="' + txtStyle + ' margin-bottom:2px; color:#1e3a8a; font-weight:600;">' +
                    buildInstrumentOptions(p.measuring_instrument_id) +
                '</select>' +
                '<input type="text" name="rows[' + idx + '][nama_proses]" value="' + (p.nama_proses || '') + '" placeholder="Nama Proses / Tangki (mis. Hot Rinse / Degreasing)" style="' + txtStyle + '">' +
            '</td>' +
            '<td rowspan="3" style="border:1px solid #0f172a; padding:2px; vertical-align:middle;">' +
                '<input type="number" step="any" name="rows[' + idx + '][display]" oninput="recalcThermoRow(' + idx + ')" placeholder="50.0" style="' + inpStyle + ' font-weight:700;">' +
            '</td>' +
            '<td style="border:1px solid #0f172a; padding:2px;"><input type="number" step="any" name="rows[' + idx + '][aktual_1]" oninput="recalcThermoRow(' + idx + ')" placeholder="Ukur 1" style="' + inpStyle + '"></td>' +
            '<td id="tc-diff1-' + idx + '" style="border:1px solid #0f172a; text-align:center; font-family:monospace; font-size:10px; background:#f8fafc; color:#334155;">-</td>' +
            '<td rowspan="3" id="tc-avg-' + idx + '" style="border:1px solid #0f172a; text-align:center; font-family:monospace; font-weight:800; background:#f8fafc; color:#0f172a;">-</td>' +
            '<td rowspan="3" style="border:1px solid #0f172a; padding:2px; vertical-align:middle;">' +
                '<input type="number" step="any" name="rows[' + idx + '][toleransi]" value="' + (p.toleransi !== undefined ? p.toleransi : 2) + '" oninput="recalcThermoRow(' + idx + ')" style="' + inpStyle + '">' +
            '</td>' +
            '<td rowspan="3" style="border:1px solid #0f172a; padding:2px; text-align:center; vertical-align:middle;">' +
                '<input type="text" readonly name="rows[' + idx + '][judgment_1]" id="tc-judg1-' + idx + '" value="" placeholder="-" style="width:100%; text-align:center; font-weight:900; font-size:11px; border:none; background:transparent;">' +
            '</td>' +
            '<td rowspan="3" style="border:1px solid #0f172a; padding:2px; vertical-align:middle;">' +
                '<textarea name="rows[' + idx + '][action]" rows="3" placeholder="Adjust / Ganti sensor jika NG" style="' + txtStyle + ' resize:none;"></textarea>' +
            '</td>' +
            '<td style="border:1px solid #0f172a; padding:2px;"><input type="number" step="any" name="rows[' + idx + '][actual_after_1]" oninput="recalcThermoRow(' + idx + ')" placeholder="Ulang 1" style="' + inpStyle + '"></td>' +
            '<td rowspan="3" style="border:1px solid #0f172a; padding:2px; text-align:center; vertical-align:middle;">' +
                '<select name="rows[' + idx + '][judgment_2]" id="tc-judg2-' + idx + '" style="width:100%; text-align:center; font-weight:800; font-size:11px; border:1px solid #cbd5e1; border-radius:2px; padding:2px; background:#fff;">' +
                    '<option value="">-</option>' +
                    '<option value="OK">OK</option>' +
                    '<option value="NG">NG</option>' +
                '</select>' +
            '</td>' +
            '<td rowspan="3" style="border:1px solid #0f172a; padding:2px; vertical-align:middle;">' +
                '<textarea name="rows[' + idx + '][keterangan]" rows="3" placeholder="Keterangan..." style="' + txtStyle + ' resize:none;"></textarea>' +
            '</td>' +
            '<td rowspan="3" style="border:1px solid #0f172a; text-align:center; vertical-align:middle;">' +
                '<button type="button" onclick="removeThermoRow(\'' + groupId + '\')" title="Hapus baris" style="color:#dc2626; font-weight:900; font-size:13px; background:none; border:none; cursor:pointer;">×</button>' +
            '</td>';

        const tr2 = document.createElement('tr');
        tr2.setAttribute('data-tc-group', groupId);
        tr2.innerHTML =
            '<td style="border:1px solid #0f172a; padding:2px;"><input type="number" step="any" name="rows[' + idx + '][aktual_2]" oninput="recalcThermoRow(' + idx + ')" placeholder="Ukur 2" style="' + inpStyle + '"></td>' +
            '<td id="tc-diff2-' + idx + '" style="border:1px solid #0f172a; text-align:center; font-family:monospace; font-size:10px; background:#f8fafc; color:#334155;">-</td>' +
            '<td style="border:1px solid #0f172a; padding:2px;"><input type="number" step="any" name="rows[' + idx + '][actual_after_2]" oninput="recalcThermoRow(' + idx + ')" placeholder="Ulang 2" style="' + inpStyle + '"></td>';

        const tr3 = document.createElement('tr');
        tr3.setAttribute('data-tc-group', groupId);
        tr3.innerHTML =
            '<td style="border:1px solid #0f172a; padding:2px;"><input type="number" step="any" name="rows[' + idx + '][aktual_3]" oninput="recalcThermoRow(' + idx + ')" placeholder="Ukur 3" style="' + inpStyle + '"></td>' +
            '<td id="tc-diff3-' + idx + '" style="border:1px solid #0f172a; text-align:center; font-family:monospace; font-size:10px; background:#f8fafc; color:#334155;">-</td>' +
            '<td style="border:1px solid #0f172a; padding:2px;"><input type="number" step="any" name="rows[' + idx + '][actual_after_3]" oninput="recalcThermoRow(' + idx + ')" placeholder="Ulang 3" style="' + inpStyle + '"></td>';

        container.appendChild(tr1);
        container.appendChild(tr2);
        container.appendChild(tr3);
        renumberThermoRows();
    };

    window.removeThermoRow = function (groupId) {
        document.querySelectorAll('#thermo-rows-container tr[data-tc-group="' + groupId + '"]').forEach(function (el) {
            el.remove();
        });
        renumberThermoRows();
    };

    window.onThermoRowInstChange = function (sel, idx) {
        const opt = sel.options[sel.selectedIndex];
        if (!opt || !sel.value) return;
        const loc = opt.getAttribute('data-loc') || '';
        const tol = opt.getAttribute('data-tol') || '2';
        const locInp = document.querySelector('input[name="rows[' + idx + '][lokasi]"]');
        const procInp = document.querySelector('input[name="rows[' + idx + '][nama_proses]"]');
        const tolInp = document.querySelector('input[name="rows[' + idx + '][toleransi]"]');
        if (locInp && !locInp.value) locInp.value = loc;
        if (procInp && !procInp.value) {
            const found = THERMO_INSTRUMENTS.find(function (i) { return String(i.id) === String(sel.value); });
            if (found) procInp.value = found.label;
        }
        if (tolInp && !tolInp.value) tolInp.value = tol;
        window.recalcThermoRow(idx);
    };

    function fmtSigned(num) {
        const rounded = Math.round(num * 100) / 100;
        return (rounded > 0 ? '+' : '') + rounded.toFixed(2);
    }

    window.recalcThermoRow = function (idx) {
        const dispEl = document.querySelector('input[name="rows[' + idx + '][display]"]');
        const a1El = document.querySelector('input[name="rows[' + idx + '][aktual_1]"]');
        const a2El = document.querySelector('input[name="rows[' + idx + '][aktual_2]"]');
        const a3El = document.querySelector('input[name="rows[' + idx + '][aktual_3]"]');
        const tolEl = document.querySelector('input[name="rows[' + idx + '][toleransi]"]');
        const j1El = document.getElementById('tc-judg1-' + idx);
        const avgEl = document.getElementById('tc-avg-' + idx);

        const disp = dispEl && dispEl.value !== '' ? parseFloat(dispEl.value) : null;
        const tol = tolEl && tolEl.value !== '' ? Math.abs(parseFloat(tolEl.value)) : 2.0;

        const diffs = [];
        [a1El, a2El, a3El].forEach(function (el, i) {
            const cell = document.getElementById('tc-diff' + (i + 1) + '-' + idx);
            if (disp !== null && el && el.value !== '') {
                const d = parseFloat(el.value) - disp;
                diffs.push(d);
                if (cell) cell.textContent = fmtSigned(d);
            } else if (cell) {
                cell.textContent = '-';
            }
        });

        if (diffs.length > 0) {
            const avg = diffs.reduce(function (s, v) { return s + v; }, 0) / diffs.length;
            if (avgEl) avgEl.textContent = fmtSigned(avg);
            const isOk = Math.abs(avg) <= tol;
            if (j1El) {
                j1El.value = isOk ? 'OK' : 'NG';
                j1El.style.color = isOk ? '#047857' : '#be123c';
                j1El.parentElement.style.background = isOk ? '#ecfdf5' : '#fff1f2';
            }
        } else {
            if (avgEl) avgEl.textContent = '-';
            if (j1El) {
                j1El.value = '';
                j1El.parentElement.style.background = '#fff';
            }
        }

        // Hitung judgment akhir jika actual_after diisi
        const af1 = document.querySelector('input[name="rows[' + idx + '][actual_after_1]"]');
        const af2 = document.querySelector('input[name="rows[' + idx + '][actual_after_2]"]');
        const af3 = document.querySelector('input[name="rows[' + idx + '][actual_after_3]"]');
        const j2El = document.getElementById('tc-judg2-' + idx);
        const afterDiffs = [];
        [af1, af2, af3].forEach(function (el) {
            if (disp !== null && el && el.value !== '') {
                afterDiffs.push(parseFloat(el.value) - disp);
            }
        });
        if (afterDiffs.length > 0 && j2El) {
            const avgAfter = afterDiffs.reduce(function (s, v) { return s + v; }, 0) / afterDiffs.length;
            const ok2 = Math.abs(avgAfter) <= tol;
            j2El.value = ok2 ? 'OK' : 'NG';
            j2El.style.color = ok2 ? '#047857' : '#be123c';
            j2El.style.background = ok2 ? '#ecfdf5' : '#fff1f2';
        }
    };

    function renumberThermoRows() {
        let n = 1;
        document.querySelectorAll('#thermo-rows-container td.tc-no-cell').forEach(function (td) {
            td.textContent = n++;
        });
    }
})();
</script>
