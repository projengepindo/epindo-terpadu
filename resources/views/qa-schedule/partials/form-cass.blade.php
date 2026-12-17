{{-- FORM LENGKAP CASS TEST REPORT (FES-PQA-0-011 / REF: JIS H 8502) --}}
@php
    $cf = $cassForm ?? [];
    $cassHours = [4, 8, 16, 24, 32, 48, 72, 96];
    $cassSpecDefs = [
        'chamber_temp' => ['label' => 'Test Chamber Temp', 'std' => '( 50 ± 2 )° C'],
        'saturator_temp' => ['label' => 'Air Saturator Temp', 'std' => '( 63 ± 2 )° C'],
        'spraying_qty' => ['label' => 'Spraying Quantity', 'std' => '(1,5 ± 0,5) ml/Hours'],
        'mist_pressure' => ['label' => 'Mist Pressure', 'std' => '(0,8 - 1,1) kgf/cm2'],
        'nacl_conc' => ['label' => 'Conc. of NaCl', 'std' => '50 ± 5 g/L (5 %)'],
        'cucl2_conc' => ['label' => 'Conc. of CuCl2·2H2O', 'std' => '0,26 ± 0,02 g/L'],
        'ph' => ['label' => 'pH (Acetic Acid)', 'std' => '3,1 - 3,3'],
        'sample_position' => ['label' => 'Sample Position (Vert. Inclination Angle)', 'std' => '(20 ± 5 )°'],
    ];
    $isReadOnly = ! ($canEdit ?? true);
    $imgBefore = $schedule->result?->illustration_72h_path ? \Illuminate\Support\Facades\Storage::url($schedule->result->illustration_72h_path) : null;
    $imgAfter = $schedule->result?->illustration_240h_path ? \Illuminate\Support\Facades\Storage::url($schedule->result->illustration_240h_path) : null;
    $cfj = old('final_judgement', $cf['final_judgement'] ?? '');
    $ctj = old('thickness_judgement', $cf['thickness_judgement'] ?? '');
@endphp

<form method="POST" action="{{ route('qa-schedule.result.store', $schedule) }}" enctype="multipart/form-data" id="qa-report-form-cass" class="bg-white rounded-lg shadow-xs overflow-hidden">
    @csrf
    <input type="hidden" name="is_cass_report_form" value="1">
    <input type="hidden" name="selected_part_id" value="{{ old('selected_part_id', $schedule->part_id ?? '') }}">
    <input type="hidden" name="min_required_mikron" value="{{ $cf['min_required_mikron'] ?? 15 }}">

    <div class="overflow-x-auto p-2">
        <table class="w-full border-collapse text-[11px]" style="border:2px solid #1F3864; min-width:980px;">
            {{-- ROWS 1-4: COMPANY HEADER --}}
            <tr style="background:#F2F5FA;">
                <td colspan="2" rowspan="4" class="text-center align-middle p-2" style="border:1px solid #334155; width:110px;">
                    <div class="font-extrabold text-sm tracking-wider" style="color:#1F3864;">EPINDO</div>
                    <div class="text-[10px] font-bold text-slate-700 mt-0.5">ISO 9001</div>
                </td>
                <td colspan="16" class="text-center font-extrabold text-sm py-1 text-slate-900" style="border:1px solid #334155; border-bottom:none;">
                    PT. ELEKTROPLATING SUPERINDO
                </td>
            </tr>
            <tr style="background:#F2F5FA;">
                <td colspan="16" class="text-center text-[10px] text-slate-700 py-0.5" style="border-left:1px solid #334155; border-right:1px solid #334155;">
                    Jl. Karet III Blok H No. 24, Komp. Batik Village Lippo Cikarang
                </td>
            </tr>
            <tr style="background:#F2F5FA;">
                <td colspan="16" class="text-center text-[10px] text-slate-700 py-0.5" style="border-left:1px solid #334155; border-right:1px solid #334155;">
                    Telp. (62-21) 8990 0915-16, Fax. (62-21) 897 2040
                </td>
            </tr>
            <tr style="background:#F2F5FA;">
                <td colspan="16" class="text-center text-[10px] text-slate-700 pb-1" style="border-left:1px solid #334155; border-right:1px solid #334155; border-bottom:1px solid #334155;">
                    E-mail : qa@epindo.co.id
                </td>
            </tr>

            {{-- ROWS 5-6: FORM TITLE --}}
            <tr>
                <td colspan="18" class="text-center font-extrabold text-sm pt-1.5 pb-0.5 text-slate-900" style="border-left:1px solid #334155; border-right:1px solid #334155;">
                    CASS TEST REPORT
                </td>
            </tr>
            <tr>
                <td colspan="18" class="text-center font-bold text-xs pb-1.5 text-slate-800" style="border-left:1px solid #334155; border-right:1px solid #334155; border-bottom:1px solid #334155;">
                    (COPPER-ACCELERATED ACETIC ACID-SALT SPRAY TEST)
                </td>
            </tr>

            {{-- ROW 7: DESCRIPTION BAR --}}
            <tr style="background:#1F3864; color:#FFFFFF;">
                <td colspan="18" class="px-2.5 py-1 font-extrabold text-xs tracking-wider" style="border:1px solid #1F3864;">
                    DESCRIPTION
                    <span class="font-normal text-[10px] ml-2 opacity-80">
                        ({{ !empty($cf['erp_matched']) ? 'Standar part otomatis dari project_epindo.part_all · dapat diubah pembuat' : 'Isi / sesuaikan spesifikasi part CASS' }})
                    </span>
                </td>
            </tr>

            {{-- ROWS 8-12: DESCRIPTION FIELDS --}}
            <tr>
                <td colspan="3" class="px-2 py-1 font-bold text-slate-800" style="background:#F2F5FA; border:1px solid #334155;">Test No.</td>
                <td colspan="6" class="p-0.5 bg-white" style="border:1px solid #334155;">
                    <input type="text" name="test_no" value="{{ old('test_no', $cf['test_no'] ?? '') }}" {{ $isReadOnly ? 'readonly' : '' }} class="w-full px-2 py-0.5 text-[11px] font-mono border-0 focus:outline-none">
                </td>
                <td colspan="3" class="px-2 py-1 font-bold text-slate-800" style="background:#F2F5FA; border:1px solid #334155;">Plating Date</td>
                <td colspan="6" class="p-0.5 bg-white" style="border:1px solid #334155;">
                    <input type="date" name="plating_date" value="{{ old('plating_date', $cf['plating_date'] ?? '') }}" {{ $isReadOnly ? 'readonly' : '' }} class="w-full px-2 py-0.5 text-[11px] font-mono border-0 focus:outline-none">
                </td>
            </tr>
            <tr>
                <td colspan="3" class="px-2 py-1 font-bold text-slate-800" style="background:#F2F5FA; border:1px solid #334155;">Customer Name</td>
                <td colspan="6" class="p-0.5 bg-white" style="border:1px solid #334155;">
                    <input type="text" name="customer_name" value="{{ old('customer_name', $cf['customer_name'] ?? '') }}" {{ $isReadOnly ? 'readonly' : '' }} class="w-full px-2 py-0.5 text-[11px] border-0 focus:outline-none">
                </td>
                <td colspan="3" class="px-2 py-1 font-bold text-slate-800" style="background:#F2F5FA; border:1px solid #334155;">Testing Cycle</td>
                <td colspan="6" class="p-0.5 bg-white" style="border:1px solid #334155;">
                    <input type="text" name="testing_cycle" value="{{ old('testing_cycle', $cf['testing_cycle'] ?? '16 Hrs') }}" {{ $isReadOnly ? 'readonly' : '' }} class="w-full px-2 py-0.5 text-[11px] font-mono border-0 focus:outline-none">
                </td>
            </tr>
            <tr>
                <td colspan="3" class="px-2 py-1 font-bold text-slate-800" style="background:#F2F5FA; border:1px solid #334155;">Part Name</td>
                <td colspan="6" class="p-0.5 bg-white" style="border:1px solid #334155;">
                    <div class="flex items-center gap-1">
                        <input type="text" name="part_name" id="cass-part-name-input" autocomplete="off"
                               value="{{ old('part_name', $cf['part_name'] ?? '') }}"
                               {{ $isReadOnly ? 'readonly' : '' }}
                               @if(! $isReadOnly)
                                   placeholder="Klik / ketik untuk popup nama part..."
                                   onfocus="openQaPartPopup(this, 'cass', true, false)"
                                   oninput="openQaPartPopup(this, 'cass', false, false)"
                               @endif
                               class="w-full px-2 py-0.5 text-[11px] font-semibold border-0 focus:outline-none">
                        @if(! $isReadOnly && !empty($availableParts))
                            <button type="button"
                                    onclick="openQaPartPopup(document.getElementById('cass-part-name-input'), 'cass', true, true)"
                                    title="Pilih Nama Part dari sistem ({{ count($availableParts) }} part)"
                                    class="shrink-0 px-1.5 py-0.5 mr-0.5 rounded bg-blue-50 hover:bg-blue-100 text-[#4e73df] border border-blue-200 text-[9px] font-bold">
                                Pilih ▾
                            </button>
                        @endif
                    </div>
                </td>
                <td colspan="3" class="px-2 py-1 font-bold text-slate-800" style="background:#F2F5FA; border:1px solid #334155;">Date / Time In</td>
                <td colspan="6" class="p-0.5 bg-white" style="border:1px solid #334155;">
                    <input type="datetime-local" name="date_time_in" value="{{ old('date_time_in', $cf['date_time_in'] ?? '') }}" {{ $isReadOnly ? 'readonly' : '' }} class="w-full px-2 py-0.5 text-[11px] font-mono border-0 focus:outline-none">
                </td>
            </tr>
            <tr>
                <td colspan="3" class="px-2 py-1 font-bold text-slate-800" style="background:#F2F5FA; border:1px solid #334155;">Part No</td>
                <td colspan="6" class="p-0.5 bg-white" style="border:1px solid #334155;">
                    <input type="text" name="part_no" value="{{ old('part_no', $cf['part_no'] ?? '') }}" {{ $isReadOnly ? 'readonly' : '' }} class="w-full px-2 py-0.5 text-[11px] font-mono border-0 focus:outline-none">
                </td>
                <td colspan="3" class="px-2 py-1 font-bold text-slate-800" style="background:#F2F5FA; border:1px solid #334155;">Date / Time Out</td>
                <td colspan="6" class="p-0.5 bg-white" style="border:1px solid #334155;">
                    <input type="datetime-local" name="date_time_out" value="{{ old('date_time_out', $cf['date_time_out'] ?? '') }}" {{ $isReadOnly ? 'readonly' : '' }} class="w-full px-2 py-0.5 text-[11px] font-mono border-0 focus:outline-none">
                </td>
            </tr>
            <tr>
                <td colspan="3" class="px-2 py-1 font-bold text-slate-800" style="background:#F2F5FA; border:1px solid #334155;">Plating Spec</td>
                <td colspan="6" class="p-0.5 bg-white" style="border:1px solid #334155;">
                    <input type="text" name="plating_spec" value="{{ old('plating_spec', $cf['plating_spec'] ?? '') }}" {{ $isReadOnly ? 'readonly' : '' }} placeholder="Standar part_all (opsional diedit)" class="w-full px-2 py-0.5 text-[11px] border-0 focus:outline-none">
                </td>
                <td colspan="3" class="px-2 py-1 font-bold text-slate-800" style="background:#F2F5FA; border:1px solid #334155;">Line / Due Date</td>
                <td colspan="6" class="px-2 py-1 bg-white font-mono font-bold text-amber-700" style="border:1px solid #334155;">
                    {{ $schedule->line_code }} {{ $schedule->due_date ? '· Due '.$schedule->due_date->format('d-m-Y') : '' }}
                </td>
            </tr>

            {{-- ROW 13: REF JIS H 8502 | TEST SPECIFICATION --}}
            <tr>
                <td colspan="5" class="px-2 py-1 font-extrabold text-slate-900" style="background:#D9E1F2; border:1px solid #334155;">REF : JIS H 8502 (CASS)</td>
                <td colspan="13" class="px-2 py-1 font-extrabold text-center tracking-wider" style="background:#1F3864; color:#FFFFFF; border:1px solid #1F3864;">TEST SPECIFICATION</td>
            </tr>

            {{-- ROWS 14-15: ITEM | STANDARD | HOURS (4..96) | REMARK --}}
            <tr style="background:#D9E1F2;">
                <td colspan="3" rowspan="2" class="text-center font-extrabold text-slate-900 py-1" style="border:1px solid #334155;">ITEM</td>
                <td colspan="2" rowspan="2" class="text-center font-extrabold text-slate-900 py-1" style="border:1px solid #334155;">STANDARD</td>
                <td colspan="8" class="text-center font-extrabold text-slate-900 py-0.5" style="border:1px solid #334155;">HOURS</td>
                <td colspan="5" rowspan="2" class="text-center font-extrabold text-slate-900 py-1" style="border:1px solid #334155;">REMARK</td>
            </tr>
            <tr style="background:#D9E1F2;">
                @foreach($cassHours as $hr)
                    <td class="text-center font-mono font-bold text-[10px] py-0.5" style="border:1px solid #334155;">{{ $hr }}</td>
                @endforeach
            </tr>

            {{-- ROWS 16-23: 8 CASS SPECIFICATION ROWS --}}
            @php $cSpecIdx = 0; @endphp
            @foreach($cassSpecDefs as $sKey => $sDef)
                @php
                    $rowBg = ($cSpecIdx % 2 === 1) ? '#F2F5FA' : '#FFFFFF';
                    $cSpecIdx++;
                @endphp
                <tr style="background:{{ $rowBg }};">
                    <td colspan="3" class="px-2 py-1 font-semibold text-slate-800 text-[10px]" style="border:1px solid #334155;">{{ $sDef['label'] }}</td>
                    <td colspan="2" class="px-1.5 py-1 text-center font-mono text-[10px] text-slate-700 whitespace-nowrap" style="border:1px solid #334155;">{{ $sDef['std'] }}</td>
                    @foreach($cassHours as $hr)
                        @php $val = old("spec_values.{$sKey}.{$hr}", $cf['spec_values'][$sKey][$hr] ?? ''); @endphp
                        <td class="p-0.5" style="border:1px solid #334155;">
                            <input type="text" name="spec_values[{{ $sKey }}][{{ $hr }}]" value="{{ $val }}" {{ $isReadOnly ? 'readonly' : '' }} class="w-full px-0.5 py-0.5 text-center font-mono text-[10px] bg-transparent border-0 focus:outline-none">
                        </td>
                    @endforeach
                    <td colspan="5" class="p-0.5" style="border:1px solid #334155;">
                        <input type="text" name="spec_values[{{ $sKey }}][remark]" value="{{ old("spec_values.{$sKey}.remark", $cf['spec_values'][$sKey]['remark'] ?? '') }}" {{ $isReadOnly ? 'readonly' : '' }} class="w-full px-1 py-0.5 text-[10px] bg-transparent border-0 focus:outline-none">
                    </td>
                </tr>
            @endforeach

            {{-- ROW 24: TEST PIECES CONDITION MONITORING | THICKNESS TEST --}}
            <tr style="background:#1F3864; color:#FFFFFF;">
                <td colspan="13" class="px-2.5 py-1 font-extrabold text-center text-xs tracking-wider" style="border:1px solid #1F3864;">TEST PIECES CONDITION MONITORING (CASS)</td>
                <td colspan="5" class="px-2 py-1 font-extrabold text-center text-xs tracking-wider" style="border:1px solid #1F3864; border-left:1px solid #FFFFFF;">THICKNESS TEST</td>
            </tr>

            {{-- ROWS 25-26: MONITORING & THICKNESS HEADERS --}}
            <tr style="background:#D9E1F2;">
                <td rowspan="2" class="text-center font-extrabold py-1" style="border:1px solid #334155; width:34px;">No.</td>
                <td colspan="8" class="text-center font-extrabold py-0.5" style="border:1px solid #334155;">TEST RESULT (HOURS)</td>
                <td colspan="4" rowspan="2" class="text-center font-extrabold py-1 text-[10px]" style="border:1px solid #334155;">Judgement</td>
                <td colspan="2" rowspan="2" class="text-center font-extrabold py-1 text-[10px] leading-tight" style="border:1px solid #334155;">Thickness<br>Judgement</td>
                <td colspan="3" class="text-center font-extrabold py-0.5 text-[10px]" style="border:1px solid #334155;">Test Result (µm)</td>
            </tr>
            <tr style="background:#D9E1F2;">
                @foreach($cassHours as $hr)
                    <td class="text-center font-mono font-bold text-[10px] py-0.5" style="border:1px solid #334155;">{{ $hr }}</td>
                @endforeach
                <td class="text-center font-mono font-bold text-[10px] py-0.5" style="border:1px solid #334155;">1</td>
                <td class="text-center font-mono font-bold text-[10px] py-0.5" style="border:1px solid #334155;">2</td>
                <td class="text-center font-mono font-bold text-[10px] py-0.5" style="border:1px solid #334155;">3</td>
            </tr>

            {{-- ROWS 27-29: SAMPLES 1, 2, 3 --}}
            @foreach([1, 2, 3] as $sampleNo)
                <tr>
                    <td class="text-center font-mono font-bold py-1 bg-white" style="border:1px solid #334155;">{{ $sampleNo }}</td>
                    @foreach($cassHours as $hr)
                        @php $mVal = old("monitoring.{$sampleNo}.{$hr}", $cf['monitoring'][$sampleNo][$hr] ?? ''); @endphp
                        <td class="p-0.5 bg-white" style="border:1px solid #334155;">
                            <select name="monitoring[{{ $sampleNo }}][{{ $hr }}]" {{ $isReadOnly ? 'disabled' : '' }} class="w-full text-center font-mono font-bold text-[10px] bg-white border-0 focus:outline-none">
                                <option value="" @selected($mVal === '')></option>
                                <option value="O" @selected($mVal === 'O')>O</option>
                                <option value="W" @selected($mVal === 'W')>W</option>
                                <option value="R" @selected($mVal === 'R')>R</option>
                                <option value="B" @selected($mVal === 'B')>B</option>
                            </select>
                        </td>
                    @endforeach
                    <td colspan="4" class="p-0.5 bg-white" style="border:1px solid #334155;">
                        @php $sj = old("sample_judgements.{$sampleNo}", $cf['sample_judgements'][$sampleNo] ?? ''); @endphp
                        <select name="sample_judgements[{{ $sampleNo }}]" {{ $isReadOnly ? 'disabled' : '' }} class="w-full text-center font-bold text-[10px] bg-white border-0 focus:outline-none">
                            <option value="" @selected($sj === '')>-</option>
                            <option value="OK" @selected($sj === 'OK')>OK</option>
                            <option value="NG" @selected($sj === 'NG')>NG</option>
                        </select>
                    </td>
                    @if($sampleNo === 1)
                        <td colspan="2" rowspan="3" class="text-center align-middle p-1" style="background:#E2EFDA; border:1px solid #334155;">
                            <select name="thickness_judgement" {{ $isReadOnly ? 'disabled' : '' }} class="w-full text-center font-extrabold text-xs bg-transparent border-0 focus:outline-none">
                                <option value="" @selected($ctj === '')>-</option>
                                <option value="OK" @selected($ctj === 'OK')>OK</option>
                                <option value="NG" @selected($ctj === 'NG')>NG</option>
                            </select>
                        </td>
                        @foreach([0, 1, 2] as $tIdx)
                            <td rowspan="3" class="text-center align-middle p-0.5 bg-white" style="border:1px solid #334155;">
                                <input type="text" name="thickness_values[{{ $tIdx }}]" value="{{ old("thickness_values.{$tIdx}", $cf['thickness_values'][$tIdx] ?? '') }}" {{ $isReadOnly ? 'readonly' : '' }} placeholder="µm" class="w-full text-center font-mono font-bold text-[11px] border-0 focus:outline-none">
                            </td>
                        @endforeach
                    @endif
                </tr>
            @endforeach

            {{-- ROWS 30-31: STANDARD & JUDGEMENT KEY | THICKNESS STANDARD --}}
            <tr style="background:#F2F5FA;">
                <td colspan="13" class="p-1" style="border:1px solid #334155;">
                    <input type="text" name="cass_standard_text" value="{{ old('cass_standard_text', $cf['cass_standard_text'] ?? 'Standart CASS 16 Hrs No Blister, No Rust (Rating ≥ 9.5 JIS H 8502)') }}" {{ $isReadOnly ? 'readonly' : '' }} class="w-full px-1.5 py-0.5 font-bold text-[10px] text-slate-800 bg-transparent border-0 focus:outline-none">
                </td>
                <td colspan="5" rowspan="2" class="text-center align-middle p-1" style="background:#F2F5FA; border:1px solid #334155;">
                    <div class="text-[10px] font-bold text-slate-700">Standart</div>
                    <input type="text" name="thickness_standard" value="{{ old('thickness_standard', $cf['thickness_standard'] ?? 'Ni / Cr ≥ 15 µm') }}" {{ $isReadOnly ? 'readonly' : '' }} class="w-full text-center font-mono font-extrabold text-[11px] text-slate-900 bg-transparent border-0 focus:outline-none">
                </td>
            </tr>
            <tr style="background:#F2F5FA;">
                <td colspan="13" class="px-2 py-1 font-bold text-[10px] text-slate-700" style="border:1px solid #334155;">
                    Judgement Key : O = No Defect, W = White Rust, R = Red Rust, B = Blister / Pitting
                </td>
            </tr>

            {{-- ROW 32: ILLUSTRATION | FINAL JUDGEMENT --}}
            <tr style="background:#1F3864; color:#FFFFFF;">
                <td colspan="13" class="px-2.5 py-1 font-extrabold text-center text-xs tracking-wider" style="border:1px solid #1F3864;">ILLUSTRATION</td>
                <td colspan="5" class="px-2 py-1 font-extrabold text-center text-xs tracking-wider" style="border:1px solid #1F3864; border-left:1px solid #FFFFFF;">Final Judgement</td>
            </tr>

            {{-- ROWS 33-36: PHOTO BEFORE & AFTER CASS + FINAL JUDGEMENT --}}
            <tr>
                <td colspan="13" rowspan="2" class="p-2.5 bg-white align-top" style="border:1px solid #334155;">
                    <div class="flex flex-wrap items-center justify-between gap-2 mb-1.5">
                        <span class="font-extrabold text-[11px] text-slate-800">PART BEFORE / MID CASS TEST</span>
                        @if(! $isReadOnly)
                            <label class="inline-flex items-center gap-1 px-2.5 py-1 rounded bg-[#4e73df] hover:bg-[#3c5fc2] text-white text-[10px] font-bold cursor-pointer">
                                <i data-lucide="upload" class="w-3 h-3"></i> Upload Gambar 1
                                <input type="file" name="illustration_72h_photo" accept="image/*" class="hidden" onchange="previewSstImg(this, 'cass-preview-1', 'cass-placeholder-1')">
                            </label>
                        @endif
                    </div>
                    <div class="h-32 border border-dashed border-slate-300 rounded bg-slate-50 flex items-center justify-center overflow-hidden">
                        @if($imgBefore)
                            <img id="cass-preview-1" src="{{ $imgBefore }}" alt="CASS Photo 1" class="max-h-32 object-contain">
                        @else
                            <img id="cass-preview-1" src="" alt="" class="hidden max-h-32 object-contain">
                            <span id="cass-placeholder-1" class="text-[10px] text-slate-400">Upload foto part sebelum / tengah uji CASS</span>
                        @endif
                    </div>
                </td>
                <td colspan="5" rowspan="4" class="p-2.5 text-center align-middle" style="background:#E2EFDA; border:1px solid #334155;">
                    <div class="space-y-2">
                        <select name="final_judgement" {{ $isReadOnly ? 'disabled' : '' }}
                                onchange="updateQaFinalStatusBadge(this.value, 'cass-save-status-badge')"
                                class="w-full px-2 py-2 border-2 border-slate-700 rounded font-extrabold text-xs text-center bg-white">
                            <option value="" @selected($cfj === '')>— Belum Ada (In Progress) —</option>
                            <option value="OK" @selected($cfj === 'OK')>OK (PASSED)</option>
                            <option value="NG" @selected($cfj === 'NG')>NG (FAIL)</option>
                        </select>
                        <div class="text-[9px] text-slate-700 leading-snug">
                            Kosong = <strong>In Progress</strong><br>
                            <strong>OK</strong> = Bulat <span class="font-bold text-green-600">Hijau Terang</span><br>
                            <strong>NG</strong> = Bulat <span class="font-bold text-rose-600">Merah</span>
                        </div>
                    </div>
                </td>
            </tr>
            <tr></tr>
            <tr>
                <td colspan="13" rowspan="2" class="p-2.5 bg-white align-top" style="border:1px solid #334155;">
                    <div class="flex flex-wrap items-center justify-between gap-2 mb-1.5">
                        <span class="font-extrabold text-[11px] text-slate-800">PART AFTER CASS TEST (FINAL)</span>
                        @if(! $isReadOnly)
                            <label class="inline-flex items-center gap-1 px-2.5 py-1 rounded bg-[#4e73df] hover:bg-[#3c5fc2] text-white text-[10px] font-bold cursor-pointer">
                                <i data-lucide="upload" class="w-3 h-3"></i> Upload Gambar 2
                                <input type="file" name="illustration_240h_photo" accept="image/*" class="hidden" onchange="previewSstImg(this, 'cass-preview-2', 'cass-placeholder-2')">
                            </label>
                        @endif
                    </div>
                    <div class="h-32 border border-dashed border-slate-300 rounded bg-slate-50 flex items-center justify-center overflow-hidden">
                        @if($imgAfter)
                            <img id="cass-preview-2" src="{{ $imgAfter }}" alt="CASS Photo 2" class="max-h-32 object-contain">
                        @else
                            <img id="cass-preview-2" src="" alt="" class="hidden max-h-32 object-contain">
                            <span id="cass-placeholder-2" class="text-[10px] text-slate-400">Upload foto part setelah selesai uji CASS</span>
                        @endif
                    </div>
                </td>
            </tr>
            <tr></tr>

            {{-- ROWS 37-40: COMMENT & APPROVAL SIGNATURES --}}
            <tr style="background:#D9E1F2;">
                <td colspan="9" class="px-2 py-1 font-extrabold text-slate-800" style="border:1px solid #334155;">Comment :</td>
                <td colspan="3" class="text-center font-extrabold text-slate-800 py-1" style="border:1px solid #334155;">Disetujui</td>
                <td colspan="3" class="text-center font-extrabold text-slate-800 py-1" style="border:1px solid #334155;">Diperiksa</td>
                <td colspan="3" class="text-center font-extrabold text-slate-800 py-1" style="border:1px solid #334155;">Dilaporkan</td>
            </tr>
            <tr>
                <td colspan="9" rowspan="3" class="p-1.5 bg-white align-top" style="border:1px solid #334155;">
                    <textarea name="notes" rows="4" {{ $isReadOnly ? 'readonly' : '' }} class="w-full px-1.5 py-1 text-xs border-0 focus:outline-none">{{ old('notes', $cf['comment'] ?? '') }}</textarea>
                </td>
                <td colspan="3" rowspan="2" class="text-center align-middle py-4 bg-white font-mono text-[10px] text-slate-700" style="border:1px solid #334155;">
                    {{ $schedule->approvedBy?->name ?? '' }}
                </td>
                <td colspan="3" rowspan="2" class="text-center align-middle py-4 bg-white font-mono text-[10px] text-slate-700" style="border:1px solid #334155;"></td>
                <td colspan="3" rowspan="2" class="text-center align-middle py-4 bg-white font-mono text-[10px] text-slate-700" style="border:1px solid #334155;">
                    {{ $schedule->executedBy?->name ?? auth()->user()?->name }}
                </td>
            </tr>
            <tr></tr>
            <tr style="background:#F2F5FA;">
                <td colspan="3" class="text-center font-bold text-[10px] py-1 text-slate-800" style="border:1px solid #334155;">Ka. DIV QA</td>
                <td colspan="3" class="text-center font-bold text-[10px] py-1 text-slate-800" style="border:1px solid #334155;">Ka. Dep QA/QC</td>
                <td colspan="3" class="text-center font-bold text-[10px] py-1 text-slate-800" style="border:1px solid #334155;">staff qa</td>
            </tr>

            {{-- ROW 41: FORM CODE FOOTER --}}
            <tr style="background:#FFFFFF;">
                <td colspan="9" class="px-2 py-1 font-mono font-bold text-[10px] text-slate-700" style="border:1px solid #334155;">FES-PQA-0-011</td>
                <td colspan="9" class="px-2 py-1 text-right font-bold text-[10px] text-slate-700" style="border:1px solid #334155;">PT. Elektroplating Superindo</td>
            </tr>
        </table>
    </div>

    <div class="px-3.5 py-2.5 bg-slate-50 border-t border-slate-200 flex flex-wrap items-center justify-between gap-2">
        <div class="flex flex-wrap items-center gap-2">
            <span id="cass-save-status-badge" class="px-2.5 py-1 rounded text-[10px] font-extrabold border {{ $cfj === 'OK' ? 'bg-emerald-50 text-emerald-800 border-emerald-300' : ($cfj === 'NG' ? 'bg-rose-50 text-rose-800 border-rose-300' : 'bg-amber-50 text-amber-800 border-amber-300') }}">
                {{ $cfj === 'OK' ? 'Status saat disimpan: SELESAI — OK (PASSED)' : ($cfj === 'NG' ? 'Status saat disimpan: SELESAI — NG (FAIL)' : 'Status saat disimpan: IN PROGRESS (belum ada Final Judgement)') }}
            </span>
            <span class="text-[11px] text-slate-600">
                Simpan tanpa Final Judgement untuk mencatat progres ke status <strong>In Progress</strong>.
            </span>
        </div>
        @if(! $isReadOnly)
            <button type="submit" class="px-5 py-2 bg-emerald-700 hover:bg-emerald-800 text-white rounded-lg text-xs font-extrabold flex items-center gap-1.5 shadow-xs">
                <i data-lucide="save" class="w-3.5 h-3.5"></i> Simpan CASS Report
            </button>
        @else
            <span class="text-[11px] font-bold text-rose-700">Dokumen sudah approved &amp; terkunci (edit khusus Super Admin).</span>
        @endif
    </div>
</form>
