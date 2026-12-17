{{-- FORM LENGKAP THICKNESS TEST REPORT (FES-PQA-0-012 / REF: JIS H 8501) --}}
@php
    $tf = $thicknessForm ?? [];
    $isReadOnly = ! ($canEdit ?? true);
    $imgThick = $schedule->result?->illustration_72h_path ? \Illuminate\Support\Facades\Storage::url($schedule->result->illustration_72h_path) : null;
    $tfj = old('final_judgement', $tf['final_judgement'] ?? '');
    $tSamples = $tf['samples'] ?? [];
@endphp

<form method="POST" action="{{ route('qa-schedule.result.store', $schedule) }}" enctype="multipart/form-data" id="qa-report-form-thickness" class="bg-white rounded-lg shadow-xs overflow-hidden">
    @csrf
    <input type="hidden" name="is_thickness_report_form" value="1">
    <input type="hidden" name="selected_part_id" value="{{ old('selected_part_id', $schedule->part_id ?? '') }}">

    <div class="overflow-x-auto p-2">
        <table class="w-full border-collapse text-[11px]" style="border:2px solid #1F3864; min-width:920px;">
            {{-- ROWS 1-4: COMPANY HEADER --}}
            <tr style="background:#F2F5FA;">
                <td colspan="2" rowspan="4" class="text-center align-middle p-2" style="border:1px solid #334155; width:110px;">
                    <div class="font-extrabold text-sm tracking-wider" style="color:#1F3864;">EPINDO</div>
                    <div class="text-[10px] font-bold text-slate-700 mt-0.5">ISO 9001</div>
                </td>
                <td colspan="10" class="text-center font-extrabold text-sm py-1 text-slate-900" style="border:1px solid #334155; border-bottom:none;">
                    PT. ELEKTROPLATING SUPERINDO
                </td>
            </tr>
            <tr style="background:#F2F5FA;">
                <td colspan="10" class="text-center text-[10px] text-slate-700 py-0.5" style="border-left:1px solid #334155; border-right:1px solid #334155;">
                    Jl. Karet III Blok H No. 24, Komp. Batik Village Lippo Cikarang
                </td>
            </tr>
            <tr style="background:#F2F5FA;">
                <td colspan="10" class="text-center text-[10px] text-slate-700 py-0.5" style="border-left:1px solid #334155; border-right:1px solid #334155;">
                    Telp. (62-21) 8990 0915-16, Fax. (62-21) 897 2040
                </td>
            </tr>
            <tr style="background:#F2F5FA;">
                <td colspan="10" class="text-center text-[10px] text-slate-700 pb-1" style="border-left:1px solid #334155; border-right:1px solid #334155; border-bottom:1px solid #334155;">
                    E-mail : qa@epindo.co.id
                </td>
            </tr>

            {{-- ROWS 5-6: FORM TITLE --}}
            <tr>
                <td colspan="12" class="text-center font-extrabold text-sm pt-1.5 pb-0.5 text-slate-900" style="border-left:1px solid #334155; border-right:1px solid #334155;">
                    COATING THICKNESS TEST REPORT
                </td>
            </tr>
            <tr>
                <td colspan="12" class="text-center font-bold text-xs pb-1.5 text-slate-800" style="border-left:1px solid #334155; border-right:1px solid #334155; border-bottom:1px solid #334155;">
                    (THICKNESS TEST REPORT — REF : JIS H 8501)
                </td>
            </tr>

            {{-- ROW 7: DESCRIPTION BAR --}}
            <tr style="background:#1F3864; color:#FFFFFF;">
                <td colspan="12" class="px-2.5 py-1 font-extrabold text-xs tracking-wider" style="border:1px solid #1F3864;">
                    DESCRIPTION
                    <span class="font-normal text-[10px] ml-2 opacity-80">
                        ({{ !empty($tf['erp_matched']) ? 'Standar mikron otomatis dari project_epindo.part_all · dapat diubah pembuat' : 'Isi / sesuaikan spesifikasi ketebalan part' }})
                    </span>
                </td>
            </tr>

            {{-- ROWS 8-12: DESCRIPTION FIELDS --}}
            <tr>
                <td colspan="2" class="px-2 py-1 font-bold text-slate-800" style="background:#F2F5FA; border:1px solid #334155;">Test No.</td>
                <td colspan="4" class="p-0.5 bg-white" style="border:1px solid #334155;">
                    <input type="text" name="test_no" value="{{ old('test_no', $tf['test_no'] ?? '') }}" {{ $isReadOnly ? 'readonly' : '' }} class="w-full px-2 py-0.5 text-[11px] font-mono border-0 focus:outline-none">
                </td>
                <td colspan="2" class="px-2 py-1 font-bold text-slate-800" style="background:#F2F5FA; border:1px solid #334155;">Plating Date</td>
                <td colspan="4" class="p-0.5 bg-white" style="border:1px solid #334155;">
                    <input type="date" name="plating_date" value="{{ old('plating_date', $tf['plating_date'] ?? '') }}" {{ $isReadOnly ? 'readonly' : '' }} class="w-full px-2 py-0.5 text-[11px] font-mono border-0 focus:outline-none">
                </td>
            </tr>
            <tr>
                <td colspan="2" class="px-2 py-1 font-bold text-slate-800" style="background:#F2F5FA; border:1px solid #334155;">Customer Name</td>
                <td colspan="4" class="p-0.5 bg-white" style="border:1px solid #334155;">
                    <input type="text" name="customer_name" value="{{ old('customer_name', $tf['customer_name'] ?? '') }}" {{ $isReadOnly ? 'readonly' : '' }} class="w-full px-2 py-0.5 text-[11px] border-0 focus:outline-none">
                </td>
                <td colspan="2" class="px-2 py-1 font-bold text-slate-800" style="background:#F2F5FA; border:1px solid #334155;">Line / Shift</td>
                <td colspan="4" class="p-0.5 bg-white" style="border:1px solid #334155;">
                    <div class="flex items-center gap-1 px-1">
                        <span class="font-mono font-bold text-emerald-700 shrink-0">{{ $schedule->line_code }} ·</span>
                        <input type="text" name="shift" value="{{ old('shift', $tf['shift'] ?? 'Shift 1 (Awal Shift)') }}" {{ $isReadOnly ? 'readonly' : '' }} class="w-full px-1 py-0.5 text-[11px] border-0 focus:outline-none">
                    </div>
                </td>
            </tr>
            <tr>
                <td colspan="2" class="px-2 py-1 font-bold text-slate-800" style="background:#F2F5FA; border:1px solid #334155;">Part Name</td>
                <td colspan="4" class="p-0.5 bg-white" style="border:1px solid #334155;">
                    <div class="flex items-center gap-1">
                        <input type="text" name="part_name" id="thk-part-name-input" autocomplete="off"
                               value="{{ old('part_name', $tf['part_name'] ?? '') }}"
                               {{ $isReadOnly ? 'readonly' : '' }}
                               @if(! $isReadOnly)
                                   placeholder="Klik / ketik untuk popup nama part..."
                                   onfocus="openQaPartPopup(this, 'thickness', true, false)"
                                   oninput="openQaPartPopup(this, 'thickness', false, false)"
                               @endif
                               class="w-full px-2 py-0.5 text-[11px] font-semibold border-0 focus:outline-none">
                        @if(! $isReadOnly && !empty($availableParts))
                            <button type="button"
                                    onclick="openQaPartPopup(document.getElementById('thk-part-name-input'), 'thickness', true, true)"
                                    title="Pilih Nama Part dari sistem ({{ count($availableParts) }} part)"
                                    class="shrink-0 px-1.5 py-0.5 mr-0.5 rounded bg-blue-50 hover:bg-blue-100 text-[#4e73df] border border-blue-200 text-[9px] font-bold">
                                Pilih ▾
                            </button>
                        @endif
                    </div>
                </td>
                <td colspan="2" class="px-2 py-1 font-bold text-slate-800" style="background:#F2F5FA; border:1px solid #334155;">Alat Ukur</td>
                <td colspan="4" class="p-0.5 bg-white" style="border:1px solid #334155;">
                    <input type="text" name="instrument_name" value="{{ old('instrument_name', $tf['instrument_name'] ?? 'XRF / Coating Thickness Gauge') }}" {{ $isReadOnly ? 'readonly' : '' }} class="w-full px-2 py-0.5 text-[11px] border-0 focus:outline-none">
                </td>
            </tr>
            <tr>
                <td colspan="2" class="px-2 py-1 font-bold text-slate-800" style="background:#F2F5FA; border:1px solid #334155;">Part No</td>
                <td colspan="4" class="p-0.5 bg-white" style="border:1px solid #334155;">
                    <input type="text" name="part_no" value="{{ old('part_no', $tf['part_no'] ?? '') }}" {{ $isReadOnly ? 'readonly' : '' }} class="w-full px-2 py-0.5 text-[11px] font-mono border-0 focus:outline-none">
                </td>
                <td colspan="2" class="px-2 py-1 font-bold text-slate-800" style="background:#F2F5FA; border:1px solid #334155;">Waktu Uji</td>
                <td colspan="4" class="p-0.5 bg-white" style="border:1px solid #334155;">
                    <input type="datetime-local" name="testing_time" value="{{ old('testing_time', $tf['testing_time'] ?? '') }}" {{ $isReadOnly ? 'readonly' : '' }} class="w-full px-2 py-0.5 text-[11px] font-mono border-0 focus:outline-none">
                </td>
            </tr>
            <tr>
                <td colspan="2" class="px-2 py-1 font-bold text-slate-800" style="background:#F2F5FA; border:1px solid #334155;">Plating Spec</td>
                <td colspan="4" class="p-0.5 bg-white" style="border:1px solid #334155;">
                    <input type="text" name="plating_spec" value="{{ old('plating_spec', $tf['plating_spec'] ?? '') }}" {{ $isReadOnly ? 'readonly' : '' }} placeholder="Standar part_all (opsional diedit)" class="w-full px-2 py-0.5 text-[11px] border-0 focus:outline-none">
                </td>
                <td colspan="2" class="px-2 py-1 font-bold text-slate-800" style="background:#F2F5FA; border:1px solid #334155;">Standar Min (µm)</td>
                <td colspan="2" class="p-0.5 bg-white" style="border:1px solid #334155;">
                    <input type="number" step="0.01" min="0" name="min_required_mikron" id="thk-min-required" value="{{ old('min_required_mikron', $tf['min_required_mikron'] ?? 8) }}" {{ $isReadOnly ? 'readonly' : '' }} oninput="recalcThicknessTable()" class="w-full px-2 py-0.5 text-[11px] font-mono font-bold border-0 focus:outline-none">
                </td>
                <td colspan="2" class="p-0.5 bg-white" style="border:1px solid #334155;">
                    <input type="text" name="thickness_standard" value="{{ old('thickness_standard', $tf['thickness_standard'] ?? 'Min ≥ 8 µm') }}" {{ $isReadOnly ? 'readonly' : '' }} class="w-full px-2 py-0.5 text-[11px] font-mono border-0 focus:outline-none">
                </td>
            </tr>

            {{-- ROW 13: MEASUREMENT HEADER BAR --}}
            <tr>
                <td colspan="4" class="px-2 py-1 font-extrabold text-slate-900" style="background:#D9E1F2; border:1px solid #334155;">REF : JIS H 8501</td>
                <td colspan="8" class="px-2 py-1 font-extrabold text-center tracking-wider" style="background:#1F3864; color:#FFFFFF; border:1px solid #1F3864;">THICKNESS MEASUREMENT RESULT (µm)</td>
            </tr>

            {{-- ROW 14: COLUMNS --}}
            <tr style="background:#D9E1F2;">
                <td class="text-center font-extrabold py-1" style="border:1px solid #334155; width:36px;">No.</td>
                <td colspan="3" class="text-center font-extrabold py-1" style="border:1px solid #334155;">LOKASI / TITIK UKUR</td>
                <td class="text-center font-extrabold py-1 font-mono" style="border:1px solid #334155;">Point 1</td>
                <td class="text-center font-extrabold py-1 font-mono" style="border:1px solid #334155;">Point 2</td>
                <td class="text-center font-extrabold py-1 font-mono" style="border:1px solid #334155;">Point 3</td>
                <td class="text-center font-extrabold py-1 font-mono" style="border:1px solid #334155;">Min</td>
                <td class="text-center font-extrabold py-1 font-mono" style="border:1px solid #334155;">Avg</td>
                <td class="text-center font-extrabold py-1 font-mono" style="border:1px solid #334155;">Max</td>
                <td colspan="2" class="text-center font-extrabold py-1" style="border:1px solid #334155;">Judgement</td>
            </tr>

            {{-- ROWS 15-19: 5 MEASUREMENT ROWS --}}
            @for($rowNo = 1; $rowNo <= 5; $rowNo++)
                @php
                    $sRow = $tSamples[$rowNo] ?? [];
                    $rowBg = ($rowNo % 2 === 0) ? '#F2F5FA' : '#FFFFFF';
                    $rJudge = old("samples.{$rowNo}.judgement", $sRow['judgement'] ?? '');
                @endphp
                <tr style="background:{{ $rowBg }};" data-thk-row="{{ $rowNo }}">
                    <td class="text-center font-mono font-bold py-1" style="border:1px solid #334155;">{{ $rowNo }}</td>
                    <td colspan="3" class="p-0.5" style="border:1px solid #334155;">
                        <input type="text" name="samples[{{ $rowNo }}][location]" value="{{ old("samples.{$rowNo}.location", $sRow['location'] ?? '') }}" {{ $isReadOnly ? 'readonly' : '' }} class="w-full px-2 py-0.5 text-[11px] font-semibold bg-transparent border-0 focus:outline-none">
                    </td>
                    @foreach(['p1', 'p2', 'p3'] as $pKey)
                        <td class="p-0.5" style="border:1px solid #334155;">
                            <input type="text" name="samples[{{ $rowNo }}][{{ $pKey }}]" value="{{ old("samples.{$rowNo}.{$pKey}", $sRow[$pKey] ?? '') }}" {{ $isReadOnly ? 'readonly' : '' }} oninput="recalcThicknessTable()" placeholder="µm" class="thk-val-input w-full px-1 py-0.5 text-center font-mono font-bold text-[11px] bg-transparent border-0 focus:outline-none">
                        </td>
                    @endforeach
                    <td class="text-center font-mono text-[10px] font-bold text-slate-700 thk-row-min" style="border:1px solid #334155;">{{ isset($sRow['min']) && $sRow['min'] !== null ? number_format((float) $sRow['min'], 2) : '-' }}</td>
                    <td class="text-center font-mono text-[10px] text-slate-700 thk-row-avg" style="border:1px solid #334155;">{{ isset($sRow['avg']) && $sRow['avg'] !== null ? number_format((float) $sRow['avg'], 2) : '-' }}</td>
                    <td class="text-center font-mono text-[10px] text-slate-700 thk-row-max" style="border:1px solid #334155;">{{ isset($sRow['max']) && $sRow['max'] !== null ? number_format((float) $sRow['max'], 2) : '-' }}</td>
                    <td colspan="2" class="p-0.5" style="border:1px solid #334155;">
                        <select name="samples[{{ $rowNo }}][judgement]" {{ $isReadOnly ? 'disabled' : '' }} class="w-full text-center font-bold text-[10px] bg-transparent border-0 focus:outline-none">
                            <option value="" @selected($rJudge === '')>-</option>
                            <option value="OK" @selected($rJudge === 'OK')>OK</option>
                            <option value="NG" @selected($rJudge === 'NG')>NG</option>
                        </select>
                    </td>
                </tr>
            @endfor

            {{-- SUMMARY ROW --}}
            <tr style="background:#D9E1F2;">
                <td colspan="4" class="px-2 py-1 font-extrabold text-slate-900" style="border:1px solid #334155;">SUMMARY (ALL MEASURED POINTS)</td>
                <td colspan="3" class="px-2 py-1 text-center font-mono text-[10px] font-bold text-slate-700" style="border:1px solid #334155;">Aturan: Min Terukur ≥ Standar Min</td>
                <td id="thk-summary-min" class="text-center font-mono font-extrabold text-slate-900 py-1" style="border:1px solid #334155;">{{ isset($tf['summary_min']) && $tf['summary_min'] !== null ? number_format((float) $tf['summary_min'], 2) : '-' }}</td>
                <td id="thk-summary-avg" class="text-center font-mono font-bold text-slate-800 py-1" style="border:1px solid #334155;">{{ isset($tf['summary_avg']) && $tf['summary_avg'] !== null ? number_format((float) $tf['summary_avg'], 2) : '-' }}</td>
                <td id="thk-summary-max" class="text-center font-mono font-bold text-slate-800 py-1" style="border:1px solid #334155;">{{ isset($tf['summary_max']) && $tf['summary_max'] !== null ? number_format((float) $tf['summary_max'], 2) : '-' }}</td>
                <td colspan="2" id="thk-summary-hint" class="text-center font-mono font-bold text-[10px] py-1" style="border:1px solid #334155;">—</td>
            </tr>

            {{-- ILLUSTRATION | FINAL JUDGEMENT --}}
            <tr style="background:#1F3864; color:#FFFFFF;">
                <td colspan="9" class="px-2.5 py-1 font-extrabold text-center text-xs tracking-wider" style="border:1px solid #1F3864;">ILLUSTRATION / FOTO TITIK PENGUKURAN</td>
                <td colspan="3" class="px-2 py-1 font-extrabold text-center text-xs tracking-wider" style="border:1px solid #1F3864; border-left:1px solid #FFFFFF;">Final Judgement</td>
            </tr>
            <tr>
                <td colspan="9" class="p-2.5 bg-white align-top" style="border:1px solid #334155;">
                    <div class="flex flex-wrap items-center justify-between gap-2 mb-1.5">
                        <span class="font-extrabold text-[11px] text-slate-800">FOTO PART &amp; TITIK UKUR THICKNESS</span>
                        @if(! $isReadOnly)
                            <label class="inline-flex items-center gap-1 px-2.5 py-1 rounded bg-[#4e73df] hover:bg-[#3c5fc2] text-white text-[10px] font-bold cursor-pointer">
                                <i data-lucide="upload" class="w-3 h-3"></i> Upload Foto Titik Ukur
                                <input type="file" name="illustration_72h_photo" accept="image/*" class="hidden" onchange="previewSstImg(this, 'thk-preview-1', 'thk-placeholder-1')">
                            </label>
                        @endif
                    </div>
                    <div class="h-32 border border-dashed border-slate-300 rounded bg-slate-50 flex items-center justify-center overflow-hidden">
                        @if($imgThick)
                            <img id="thk-preview-1" src="{{ $imgThick }}" alt="Thickness Point Photo" class="max-h-32 object-contain">
                        @else
                            <img id="thk-preview-1" src="" alt="" class="hidden max-h-32 object-contain">
                            <span id="thk-placeholder-1" class="text-[10px] text-slate-400">Upload foto part / titik pengukuran ketebalan (opsional)</span>
                        @endif
                    </div>
                </td>
                <td colspan="3" class="p-2.5 text-center align-middle" style="background:#E2EFDA; border:1px solid #334155;">
                    <div class="space-y-2">
                        <select name="final_judgement" {{ $isReadOnly ? 'disabled' : '' }}
                                onchange="updateQaFinalStatusBadge(this.value, 'thk-save-status-badge')"
                                class="w-full px-2 py-2 border-2 border-slate-700 rounded font-extrabold text-xs text-center bg-white">
                            <option value="" @selected($tfj === '')>— Belum Ada (In Progress) —</option>
                            <option value="OK" @selected($tfj === 'OK')>OK (PASSED)</option>
                            <option value="NG" @selected($tfj === 'NG')>NG (FAIL)</option>
                        </select>
                        <div class="text-[9px] text-slate-700 leading-snug">
                            Kosong = <strong>In Progress</strong><br>
                            <strong>OK</strong> = Bulat <span class="font-bold text-green-600">Hijau Terang</span><br>
                            <strong>NG</strong> = Bulat <span class="font-bold text-rose-600">Merah</span>
                        </div>
                    </div>
                </td>
            </tr>

            {{-- COMMENT & SIGNATURES --}}
            <tr style="background:#D9E1F2;">
                <td colspan="6" class="px-2 py-1 font-extrabold text-slate-800" style="border:1px solid #334155;">Comment :</td>
                <td colspan="2" class="text-center font-extrabold text-slate-800 py-1" style="border:1px solid #334155;">Disetujui</td>
                <td colspan="2" class="text-center font-extrabold text-slate-800 py-1" style="border:1px solid #334155;">Diperiksa</td>
                <td colspan="2" class="text-center font-extrabold text-slate-800 py-1" style="border:1px solid #334155;">Dilaporkan</td>
            </tr>
            <tr>
                <td colspan="6" rowspan="3" class="p-1.5 bg-white align-top" style="border:1px solid #334155;">
                    <textarea name="notes" rows="4" {{ $isReadOnly ? 'readonly' : '' }} class="w-full px-1.5 py-1 text-xs border-0 focus:outline-none">{{ old('notes', $tf['comment'] ?? '') }}</textarea>
                </td>
                <td colspan="2" rowspan="2" class="text-center align-middle py-4 bg-white font-mono text-[10px] text-slate-700" style="border:1px solid #334155;">
                    {{ $schedule->approvedBy?->name ?? '' }}
                </td>
                <td colspan="2" rowspan="2" class="text-center align-middle py-4 bg-white font-mono text-[10px] text-slate-700" style="border:1px solid #334155;"></td>
                <td colspan="2" rowspan="2" class="text-center align-middle py-4 bg-white font-mono text-[10px] text-slate-700" style="border:1px solid #334155;">
                    {{ $schedule->executedBy?->name ?? auth()->user()?->name }}
                </td>
            </tr>
            <tr></tr>
            <tr style="background:#F2F5FA;">
                <td colspan="2" class="text-center font-bold text-[10px] py-1 text-slate-800" style="border:1px solid #334155;">Ka. DIV QA</td>
                <td colspan="2" class="text-center font-bold text-[10px] py-1 text-slate-800" style="border:1px solid #334155;">Ka. Dep QA/QC</td>
                <td colspan="2" class="text-center font-bold text-[10px] py-1 text-slate-800" style="border:1px solid #334155;">staff qa</td>
            </tr>

            {{-- FOOTER --}}
            <tr style="background:#FFFFFF;">
                <td colspan="6" class="px-2 py-1 font-mono font-bold text-[10px] text-slate-700" style="border:1px solid #334155;">FES-PQA-0-012</td>
                <td colspan="6" class="px-2 py-1 text-right font-bold text-[10px] text-slate-700" style="border:1px solid #334155;">PT. Elektroplating Superindo</td>
            </tr>
        </table>
    </div>

    <div class="px-3.5 py-2.5 bg-slate-50 border-t border-slate-200 flex flex-wrap items-center justify-between gap-2">
        <div class="flex flex-wrap items-center gap-2">
            <span id="thk-save-status-badge" class="px-2.5 py-1 rounded text-[10px] font-extrabold border {{ $tfj === 'OK' ? 'bg-emerald-50 text-emerald-800 border-emerald-300' : ($tfj === 'NG' ? 'bg-rose-50 text-rose-800 border-rose-300' : 'bg-amber-50 text-amber-800 border-amber-300') }}">
                {{ $tfj === 'OK' ? 'Status saat disimpan: SELESAI — OK (PASSED)' : ($tfj === 'NG' ? 'Status saat disimpan: SELESAI — NG (FAIL)' : 'Status saat disimpan: IN PROGRESS (belum ada Final Judgement)') }}
            </span>
            <span class="text-[11px] text-slate-600">
                Simpan tanpa Final Judgement untuk mencatat progres ke status <strong>In Progress</strong>.
            </span>
        </div>
        @if(! $isReadOnly)
            <button type="submit" class="px-5 py-2 bg-emerald-700 hover:bg-emerald-800 text-white rounded-lg text-xs font-extrabold flex items-center gap-1.5 shadow-xs">
                <i data-lucide="save" class="w-3.5 h-3.5"></i> Simpan Thickness Report
            </button>
        @else
            <span class="text-[11px] font-bold text-rose-700">Dokumen sudah approved &amp; terkunci (edit khusus Super Admin).</span>
        @endif
    </div>
</form>
