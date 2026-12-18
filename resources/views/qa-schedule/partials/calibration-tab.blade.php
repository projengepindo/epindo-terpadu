{{-- ===================================================================== --}}
{{-- TAB KALIBRASI EKSTERNAL (FES-PQA-0-002) & VERIFIKASI INTERNAL ALAT UKUR --}}
{{-- ===================================================================== --}}
@php
    $calMonths = [1 => 'Jan', 2 => 'Feb', 3 => 'Mar', 4 => 'Apr', 5 => 'Mei', 6 => 'Jun', 7 => 'Jul', 8 => 'Ags', 9 => 'Sept', 10 => 'Okt', 11 => 'Nop', 12 => 'Des'];
    $calStats = $calibrationStats ?? [];
@endphp

<div class="space-y-4">
    {{-- KPI RINGKASAN KALIBRASI & VERIFIKASI --}}
    <div class="grid grid-cols-2 md:grid-cols-3 lg:grid-cols-6 gap-2.5">
        <div class="bg-white border border-slate-300 rounded p-3">
            <div class="text-[10px] font-bold uppercase text-slate-500">Alat Ukur Aktif</div>
            <div class="text-xl font-extrabold font-mono text-slate-900">{{ $calStats['total'] ?? 0 }}</div>
            <div class="text-[10px] text-slate-500">Eks: {{ $calStats['external'] ?? 0 }} · Ver: {{ $calStats['verification'] ?? 0 }}</div>
        </div>
        <div class="bg-white border border-emerald-300 rounded p-3">
            <div class="text-[10px] font-bold uppercase text-emerald-700">Valid (OK)</div>
            <div class="text-xl font-extrabold font-mono text-emerald-700">{{ $calStats['valid'] ?? 0 }}</div>
            <div class="text-[10px] text-emerald-700">Alat Acuan: {{ $calStats['reference'] ?? 0 }}</div>
        </div>
        <div class="bg-white border border-amber-300 rounded p-3">
            <div class="text-[10px] font-bold uppercase text-amber-700">Jatuh Tempo ≤ 30 Hr</div>
            <div class="text-xl font-extrabold font-mono text-amber-700">{{ $calStats['due_soon'] ?? 0 }}</div>
            <div class="text-[10px] text-amber-700">Segera jadwalkan</div>
        </div>
        <div class="bg-white border border-rose-300 rounded p-3">
            <div class="text-[10px] font-bold uppercase text-rose-700">Overdue / Karantina</div>
            <div class="text-xl font-extrabold font-mono text-rose-700">{{ ($calStats['overdue'] ?? 0) + ($calStats['quarantine'] ?? 0) }}</div>
            <div class="text-[10px] text-rose-700">NG Open: {{ $calStats['open_nc'] ?? 0 }} · Review: {{ $calStats['need_review'] ?? 0 }}</div>
        </div>
        <div class="bg-white border border-blue-300 rounded p-3">
            <div class="text-[10px] font-bold uppercase text-[#4e73df]">Estimasi Budget {{ $year }}</div>
            <div class="text-sm font-extrabold font-mono text-[#4e73df] mt-1">Rp {{ number_format((float) ($calStats['budget_estimated'] ?? 0), 0, ',', '.') }}</div>
            <div class="text-[10px] text-slate-500">Proyeksi project-epindo</div>
        </div>
        <div class="bg-white border border-slate-300 rounded p-3">
            <div class="text-[10px] font-bold uppercase text-slate-600">Realisasi Biaya {{ $year }}</div>
            <div class="text-sm font-extrabold font-mono text-slate-900 mt-1">Rp {{ number_format((float) ($calStats['budget_actual'] ?? 0), 0, ',', '.') }}</div>
            <div class="text-[10px] text-slate-500">Kalibrasi Eksternal KAN</div>
        </div>
    </div>

    {{-- TOOLBAR SUB-TAB KALIBRASI --}}
    <div class="bg-white border border-slate-300 rounded-lg px-3 py-2 flex flex-wrap items-center justify-between gap-2">
        <div class="flex flex-wrap items-center gap-1.5">
            @foreach([
                'external' => 'Schedule Kalibrasi Eksternal (FES-PQA-0-002)',
                'verification' => 'Verifikasi Internal',
                'master' => 'Tambah / Kurangi Alat & Vendor',
                'budget' => 'Budget & Biaya Kalibrasi',
                'ng' => 'NG & Evaluasi Dampak',
            ] as $sKey => $sLabel)
                <a href="{{ route('qa-schedule.index', ['tab' => 'kalibrasi', 'sub' => $sKey, 'year' => $year, 'month' => $month]) }}"
                   class="px-2.5 py-1 rounded text-xs font-extrabold border transition {{ $sub === $sKey ? 'bg-[#1F3864] text-white border-[#1F3864]' : 'bg-slate-50 text-slate-700 border-slate-300 hover:bg-blue-50' }}">
                    {{ $sLabel }}
                    @if($sKey === 'ng' && (($calStats['open_nc'] ?? 0) + ($calStats['need_review'] ?? 0)) > 0)
                        <span class="ml-1 px-1.5 py-0.5 rounded bg-rose-600 text-white text-[9px]">{{ ($calStats['open_nc'] ?? 0) + ($calStats['need_review'] ?? 0) }}</span>
                    @endif
                </a>
            @endforeach
        </div>
        <div class="flex flex-wrap items-center gap-1.5">
            @if(!empty($canManageQaSchedule))
                <form method="POST" action="{{ route('qa-calibration.sync-pics') }}" class="inline">
                    @csrf
                    <input type="hidden" name="overwrite" value="1">
                    <button type="submit" class="px-2.5 py-1 rounded bg-indigo-700 hover:bg-indigo-800 text-white text-[11px] font-bold">
                        Sinkron PIC (QC Test / QA Aktif)
                    </button>
                </form>
                <form method="POST" action="{{ route('qa-calibration.schedules.generate-year') }}" class="inline">
                    @csrf
                    <input type="hidden" name="year" value="{{ $year }}">
                    <button type="submit" class="px-2.5 py-1 rounded bg-[#4e73df] hover:bg-[#3c5fc2] text-white text-[11px] font-bold">
                        Generate Jadwal {{ $year }}
                    </button>
                </form>
            @endif
            <a href="{{ route('qa-calibration.export-excel', array_filter(['year' => $year, 'type' => $sub === 'verification' ? 'verification' : 'calibration', 'location' => request('location')])) }}"
               class="px-2.5 py-1 rounded bg-teal-700 hover:bg-teal-800 text-white text-[11px] font-bold">
                Export Excel (.xlsx)
            </a>
            <a href="{{ route('qa-calibration.print-schedule', ['year' => $year, 'type' => $sub === 'verification' ? 'verification' : 'calibration']) }}" target="_blank"
               class="px-2.5 py-1 rounded bg-emerald-700 hover:bg-emerald-800 text-white text-[11px] font-bold">
                Cetak Form FES-PQA-0-002
            </a>
        </div>
    </div>

    {{-- ================================================================= --}}
    {{-- SUB-TAB 1: SCHEDULE KALIBRASI EKSTERNAL (MATRIKS 12 BULAN EXCEL) --}}
    {{-- ================================================================= --}}
    @if($sub === 'external')
        <div class="bg-white border border-slate-400 rounded-lg overflow-hidden">
            <div class="bg-slate-800 text-white px-3.5 py-2 flex flex-wrap items-center justify-between gap-2 text-xs font-bold">
                <span>SCHEDULE KALIBRASI EKSTERNAL — Tahun {{ $year }} (FES-PQA-0-002 · ISO 9001 &amp; 14001)</span>
                <div class="flex items-center gap-3 text-[10px]">
                    <span class="inline-flex items-center gap-1"><span class="w-3 h-3 rounded-sm bg-blue-500 inline-block"></span> Planning</span>
                    <span class="inline-flex items-center gap-1"><span class="w-3 h-3 rounded-sm bg-emerald-600 inline-block"></span> Aktual (PASS)</span>
                    <span class="inline-flex items-center gap-1"><span class="w-3 h-3 rounded-sm bg-amber-500 inline-block"></span> Reschedule</span>
                    <span class="inline-flex items-center gap-1"><span class="w-3 h-3 rounded-sm bg-rose-600 inline-block"></span> NG (Karantina)</span>
                </div>
            </div>
            <div class="overflow-x-auto">
                <table class="w-full text-left border-collapse text-[11px]">
                    <thead>
                        <tr class="bg-slate-100 text-slate-700 font-bold border-b border-slate-300">
                            <th class="py-1.5 px-2 border-r border-slate-300 text-center w-8">No</th>
                            <th class="py-1.5 px-2 border-r border-slate-300">Nama Alat Ukur</th>
                            <th class="py-1.5 px-2 border-r border-slate-300">Merek</th>
                            <th class="py-1.5 px-2 border-r border-slate-300">No Seri / Range</th>
                            <th class="py-1.5 px-2 border-r border-slate-300 text-center">Tempat</th>
                            <th class="py-1.5 px-2 border-r border-slate-300">PIC (QA Staff Aktif)</th>
                            <th class="py-1.5 px-2 border-r border-slate-300 text-center whitespace-nowrap">Periode Kalibrasi</th>
                            <th class="py-1.5 px-2 border-r border-slate-300 text-center whitespace-nowrap">Aktual Kalibrasi</th>
                            <th class="py-1.5 px-2 border-r border-slate-300 text-center whitespace-nowrap">Next Kalibrasi</th>
                            @foreach($calMonths as $mNum => $mLbl)
                                <th class="py-1.5 px-1 border-r border-slate-200 text-center w-9 text-[10px]">{{ $mLbl }}</th>
                            @endforeach
                            <th class="py-1.5 px-2 text-center">Status</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-200">
                        @forelse($calibrationMatrix['rows'] ?? [] as $row)
                            @php
                                $inst = $row['instrument'];
                                $hColor = match($row['health']) {
                                    'green' => 'bg-emerald-100 text-emerald-800 border-emerald-300',
                                    'yellow' => 'bg-amber-100 text-amber-800 border-amber-300',
                                    'red' => 'bg-rose-100 text-rose-800 border-rose-300',
                                    default => 'bg-slate-200 text-slate-700 border-slate-300',
                                };
                            @endphp
                            <tr class="hover:bg-slate-50">
                                <td class="py-1.5 px-2 border-r border-slate-200 text-center font-mono">{{ $row['no'] }}</td>
                                <td class="py-1.5 px-2 border-r border-slate-200 font-bold text-slate-800">
                                    {{ $inst->name }}
                                    <div class="text-[9px] font-mono text-slate-400">
                                        {{ $inst->code }}
                                        @if($inst->is_reference_standard)
                                            <span class="ml-1 px-1 py-0.2 rounded bg-indigo-100 text-indigo-800 font-bold">ACUAN</span>
                                        @endif
                                    </div>
                                </td>
                                <td class="py-1.5 px-2 border-r border-slate-200">{{ $inst->brand ?: '~' }}</td>
                                <td class="py-1.5 px-2 border-r border-slate-200 font-mono text-[10px]">{{ $inst->serial_number ?: $inst->range_text ?: '-' }}</td>
                                <td class="py-1.5 px-2 border-r border-slate-200 text-center font-mono font-bold">{{ $inst->location ?: $inst->line_code ?: '-' }}</td>
                                <td class="py-1.5 px-2 border-r border-slate-200 text-[10px]">
                                    <span class="font-bold text-slate-800">{{ $inst->pic_name ?: '-' }}</span>
                                    @if($inst->pic_position)<span class="block text-[9px] text-slate-400">{{ $inst->pic_position }}</span>@endif
                                </td>
                                <td class="py-1.5 px-2 border-r border-slate-200 text-center font-mono text-[10px] font-bold text-[#4e73df] whitespace-nowrap">{{ $inst->effectiveCalibrationMonths() }} Bln</td>
                                <td class="py-1.5 px-2 border-r border-slate-200 text-center font-mono text-[10px]">{{ $inst->last_calibrated_at?->format('d/m/Y') ?? '-' }}</td>
                                <td class="py-1.5 px-2 border-r border-slate-200 text-center font-mono text-[10px] font-bold">{{ $inst->next_calibration_due?->format('d/m/Y') ?? '-' }}</td>
                                @foreach($calMonths as $mNum => $mLbl)
                                    @php $cell = $row['months'][$mNum] ?? []; @endphp
                                    <td class="py-1 px-0.5 border-r border-slate-200 text-center">
                                        @if(!empty($cell['fail']))
                                            <span class="inline-block w-5 h-4 rounded-xs bg-rose-600 text-white text-[9px] font-bold leading-4" title="Hasil NG (Fail)">NG</span>
                                        @elseif(!empty($cell['actual']))
                                            <span class="inline-block w-5 h-4 rounded-xs bg-emerald-600 text-white text-[9px] font-bold leading-4" title="Aktual Kalibrasi Selesai">✓</span>
                                        @elseif(!empty($cell['reschedule']))
                                            <span class="inline-block w-5 h-4 rounded-xs bg-amber-500 text-white text-[9px] font-bold leading-4" title="Reschedule">R</span>
                                        @elseif(!empty($cell['plan']))
                                            <span class="inline-block w-5 h-4 rounded-xs bg-blue-500 text-white text-[9px] font-bold leading-4" title="Planning Kalibrasi">P</span>
                                        @endif
                                    </td>
                                @endforeach
                                <td class="py-1.5 px-2 text-center">
                                    <span class="px-1.5 py-0.5 rounded border text-[9px] font-bold uppercase {{ $hColor }}">{{ $inst->status }}</span>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="20" class="py-6 text-center text-slate-400">Belum ada alat ukur kalibrasi eksternal. Tambahkan di sub-tab <strong>Tambah / Kurangi Alat &amp; Vendor</strong> atau jalankan <code>InstrumentCalibrationSeeder</code>.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>

        {{-- FORM INPUT HASIL KALIBRASI EKSTERNAL --}}
        <div class="bg-white border border-slate-300 rounded-lg p-4 space-y-3">
            <h3 class="text-xs font-extrabold uppercase text-slate-800">Input Hasil Kalibrasi Eksternal (Badan Terakreditasi KAN)</h3>
            <form method="POST" action="{{ route('qa-calibration.records.calibration.store') }}" enctype="multipart/form-data" class="grid grid-cols-1 md:grid-cols-6 gap-2.5 text-xs">
                @csrf
                <div class="md:col-span-2">
                    <label class="block text-[10px] font-bold text-slate-600 mb-0.5">Alat Ukur *</label>
                    <select name="measuring_instrument_id" required class="w-full px-2 py-1.5 border border-slate-300 rounded bg-white">
                        <option value="">-- Pilih Alat Ukur --</option>
                        @foreach($instruments->where('is_active', true) as $mi)
                            <option value="{{ $mi->id }}">{{ $mi->code }} · {{ $mi->name }} ({{ $mi->serial_number ?: $mi->location }})</option>
                        @endforeach
                    </select>
                </div>
                <div class="md:col-span-2">
                    <label class="block text-[10px] font-bold text-slate-600 mb-0.5">Lab Eksternal (KAN)</label>
                    <select name="calibration_vendor_id" class="w-full px-2 py-1.5 border border-slate-300 rounded bg-white">
                        <option value="">-- Pilih Vendor KAN --</option>
                        @foreach($calibrationVendors as $v)
                            <option value="{{ $v->id }}">{{ $v->name }} ({{ $v->accreditation_no ?: 'KAN' }})</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="block text-[10px] font-bold text-slate-600 mb-0.5">Tgl Kalibrasi *</label>
                    <input type="date" name="calibration_date" value="{{ now()->format('Y-m-d') }}" required class="w-full px-2 py-1.5 border border-slate-300 rounded font-mono">
                </div>
                <div>
                    <label class="block text-[10px] font-bold text-slate-600 mb-0.5">Hasil *</label>
                    <select name="result" required class="w-full px-2 py-1.5 border border-slate-300 rounded bg-white font-bold">
                        <option value="pass">PASS (OK)</option>
                        <option value="pass_adjusted">PASS (Adjusted)</option>
                        <option value="fail">FAIL (NG → Karantina)</option>
                    </select>
                </div>
                <div>
                    <label class="block text-[10px] font-bold text-slate-600 mb-0.5">No. Sertifikat</label>
                    <input type="text" name="certificate_no" placeholder="CERT-KAN-..." class="w-full px-2 py-1.5 border border-slate-300 rounded font-mono">
                </div>
                <div>
                    <label class="block text-[10px] font-bold text-slate-600 mb-0.5">Biaya Kalibrasi (Rp)</label>
                    <input type="number" step="1" min="0" name="cost" placeholder="750000" class="w-full px-2 py-1.5 border border-slate-300 rounded font-mono">
                </div>
                <div>
                    <label class="block text-[10px] font-bold text-slate-600 mb-0.5">No. PO / Budget</label>
                    <input type="text" name="po_number" placeholder="PO-QA-2026-..." class="w-full px-2 py-1.5 border border-slate-300 rounded font-mono">
                </div>
                <div>
                    <label class="block text-[10px] font-bold text-slate-600 mb-0.5">Upload Sertifikat (PDF/IMG)</label>
                    <input type="file" name="certificate_file" accept=".pdf,.jpg,.jpeg,.png" class="w-full text-[10px] py-1">
                </div>
                <div class="md:col-span-2 flex items-end">
                    <button type="submit" class="w-full px-4 py-1.5 bg-slate-900 hover:bg-slate-800 text-white rounded font-bold">
                        Simpan Hasil Kalibrasi Eksternal
                    </button>
                </div>
            </form>
        </div>

        {{-- RIWAYAT KALIBRASI EKSTERNAL TAHUN TERPILIH --}}
        <div class="bg-white border border-slate-300 rounded-lg overflow-hidden">
            <div class="px-3.5 py-2 bg-slate-100 border-b border-slate-300 text-xs font-extrabold text-slate-800">
                Riwayat Kalibrasi Eksternal Tahun {{ $year }} ({{ $calibrationRecords->count() }} dokumen)
            </div>
            <div class="overflow-x-auto">
                <table class="w-full text-left border-collapse text-[11px]">
                    <thead>
                        <tr class="bg-slate-50 border-b border-slate-200 text-slate-600">
                            <th class="py-1.5 px-2.5">No. Dokumen</th>
                            <th class="py-1.5 px-2.5">Alat Ukur</th>
                            <th class="py-1.5 px-2.5">Vendor KAN</th>
                            <th class="py-1.5 px-2.5">Tgl / Next Due</th>
                            <th class="py-1.5 px-2.5">Sertifikat &amp; Biaya</th>
                            <th class="py-1.5 px-2.5 text-center">Hasil &amp; Kunci</th>
                            <th class="py-1.5 px-2.5 text-right">Aksi</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-200">
                        @forelse($calibrationRecords as $rec)
                            <tr>
                                <td class="py-1.5 px-2.5 font-mono font-bold">{{ $rec->document_no }}</td>
                                <td class="py-1.5 px-2.5"><strong>{{ $rec->instrument?->code }}</strong> · {{ $rec->instrument?->name }}</td>
                                <td class="py-1.5 px-2.5">{{ $rec->vendor?->name ?? '-' }}</td>
                                <td class="py-1.5 px-2.5 font-mono">{{ $rec->calibration_date?->format('d-m-Y') }} → <strong>{{ $rec->next_due_date?->format('d-m-Y') ?? '-' }}</strong></td>
                                <td class="py-1.5 px-2.5 font-mono text-[10px]">
                                    {{ $rec->certificate_no ?: '-' }}
                                    @if($rec->cost) · <span class="font-bold text-slate-800">Rp {{ number_format($rec->cost, 0, ',', '.') }}</span>@endif
                                    @if($rec->po_number) · PO: {{ $rec->po_number }}@endif
                                </td>
                                <td class="py-1.5 px-2.5 text-center">
                                    <span class="px-1.5 py-0.5 rounded text-[9px] font-bold uppercase {{ $rec->result === 'fail' ? 'bg-rose-100 text-rose-800' : 'bg-emerald-100 text-emerald-800' }}">{{ $rec->result }}</span>
                                    @if($rec->isApprovedLocked())
                                        <span class="ml-1 px-1.5 py-0.5 rounded bg-slate-900 text-white text-[9px] font-bold">LOCKED</span>
                                    @endif
                                </td>
                                <td class="py-1.5 px-2.5 text-right whitespace-nowrap">
                                    @if($rec->certificate_file_path)
                                        <a href="{{ route('qa-calibration.records.calibration.certificate', $rec) }}"
                                           class="px-2 py-0.5 rounded bg-blue-50 hover:bg-blue-100 text-[#4e73df] border border-blue-200 text-[10px] font-bold mr-1">
                                            Sertifikat ↓
                                        </a>
                                    @endif
                                    @if(! $rec->isApprovedLocked() && !empty($canApproveQa))
                                        <form method="POST" action="{{ route('qa-calibration.records.calibration.approve', $rec) }}" class="inline">
                                            @csrf
                                            <button type="submit" class="px-2 py-0.5 rounded bg-slate-900 text-white text-[10px] font-bold">Approve</button>
                                        </form>
                                    @elseif($rec->isApprovedLocked() && !empty($isSuperAdmin))
                                        <form method="POST" action="{{ route('qa-calibration.records.calibration.unlock', $rec) }}" class="inline">
                                            @csrf
                                            <button type="submit" class="px-2 py-0.5 rounded bg-rose-600 text-white text-[10px] font-bold">Unlock</button>
                                        </form>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="7" class="py-6 text-center text-slate-400">Belum ada catatan kalibrasi tahun {{ $year }}.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>

    {{-- ================================================================= --}}
    {{-- SUB-TAB 2: VERIFIKASI INTERNAL (MATRIKS 12 BULAN + INPUT VERIFIKASI) --}}
    {{-- ================================================================= --}}
    @elseif($sub === 'verification')
        @php
            $activeLoc = strtoupper(trim((string) request('location', '')));
            $verLocations = ['PHC', 'PBR', 'PN1', 'PZI', 'PZ6', 'PEN', 'PQA', 'MTC'];
        @endphp

        {{-- Filter Lokasi Verifikasi Internal --}}
        <div class="bg-white border border-slate-300 rounded-lg px-3 py-2 flex flex-wrap items-center gap-1.5">
            <span class="text-[10px] font-extrabold uppercase text-slate-400 mr-1">Filter Tempat:</span>
            <a href="{{ route('qa-schedule.index', ['tab' => 'kalibrasi', 'sub' => 'verification', 'year' => $year, 'month' => $month]) }}"
               class="px-2.5 py-0.5 rounded text-[11px] font-bold border {{ $activeLoc === '' ? 'bg-[#1F3864] text-white border-[#1F3864]' : 'bg-slate-50 text-slate-700 border-slate-300 hover:bg-blue-50' }}">
                Semua ({{ count($verificationMatrix['rows'] ?? []) }})
            </a>
            @foreach($verLocations as $vl)
                <a href="{{ route('qa-schedule.index', ['tab' => 'kalibrasi', 'sub' => 'verification', 'year' => $year, 'month' => $month, 'location' => $vl]) }}"
                   class="px-2.5 py-0.5 rounded font-mono text-[11px] font-bold border {{ $activeLoc === $vl ? 'bg-[#4e73df] text-white border-[#4e73df]' : 'bg-slate-50 text-slate-700 border-slate-300 hover:bg-blue-50' }}">
                    {{ $vl }}
                </a>
            @endforeach
        </div>

        {{-- MATRIKS SCHEDULE VERIFIKASI INTERNAL (FES-PQA-0-002) --}}
        <div class="bg-white border border-slate-400 rounded-lg overflow-hidden">
            <div class="bg-slate-800 text-white px-3.5 py-2 flex flex-wrap items-center justify-between gap-2 text-xs font-bold">
                <span>SCHEDULE VERIFIKASI INTERNAL — Tahun {{ $year }} (FES-PQA-0-002 · ISO 9001 &amp; 14001)</span>
                <div class="flex items-center gap-3 text-[10px]">
                    <span class="inline-flex items-center gap-1"><span class="w-3 h-3 rounded-sm bg-blue-500 inline-block"></span> Planning</span>
                    <span class="inline-flex items-center gap-1"><span class="w-3 h-3 rounded-sm bg-emerald-600 inline-block"></span> Aktual (PASS)</span>
                    <span class="inline-flex items-center gap-1"><span class="w-3 h-3 rounded-sm bg-amber-500 inline-block"></span> Reschedule</span>
                    <span class="inline-flex items-center gap-1"><span class="w-3 h-3 rounded-sm bg-rose-600 inline-block"></span> NG</span>
                </div>
            </div>
            <div class="overflow-x-auto max-h-[420px] overflow-y-auto">
                <table class="w-full text-left border-collapse text-[11px]">
                    <thead class="sticky top-0 z-10">
                        <tr class="bg-slate-100 text-slate-700 font-bold border-b border-slate-300">
                            <th class="py-1.5 px-2 border-r border-slate-300 text-center w-8">No</th>
                            <th class="py-1.5 px-2 border-r border-slate-300">Nama Alat Ukur</th>
                            <th class="py-1.5 px-2 border-r border-slate-300">Merek</th>
                            <th class="py-1.5 px-2 border-r border-slate-300">Model</th>
                            <th class="py-1.5 px-2 border-r border-slate-300">No Seri</th>
                            <th class="py-1.5 px-2 border-r border-slate-300 text-center">Tempat</th>
                            <th class="py-1.5 px-2 border-r border-slate-300">PIC</th>
                            <th class="py-1.5 px-2 border-r border-slate-300 text-center whitespace-nowrap">Periode Verifikasi</th>
                            <th class="py-1.5 px-2 border-r border-slate-300 text-center whitespace-nowrap">Masa Kadaluarsa</th>
                            @foreach($calMonths as $mNum => $mLbl)
                                <th class="py-1.5 px-1 border-r border-slate-200 text-center w-8 text-[10px]">{{ $mLbl }}</th>
                            @endforeach
                            <th class="py-1.5 px-2 text-center">Status</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-200">
                        @forelse($verificationMatrix['rows'] ?? [] as $vRow)
                            @php
                                $vInst = $vRow['instrument'];
                                $vColor = match($vRow['health']) {
                                    'green' => 'bg-emerald-100 text-emerald-800 border-emerald-300',
                                    'yellow' => 'bg-amber-100 text-amber-800 border-amber-300',
                                    'red' => 'bg-rose-100 text-rose-800 border-rose-300',
                                    default => 'bg-slate-200 text-slate-700 border-slate-300',
                                };
                            @endphp
                            <tr class="hover:bg-slate-50">
                                <td class="py-1 px-2 border-r border-slate-200 text-center font-mono">{{ $vRow['no'] }}</td>
                                <td class="py-1 px-2 border-r border-slate-200 font-bold text-slate-800">
                                    {{ $vInst->name }}
                                    <span class="block text-[9px] font-mono text-slate-400">{{ $vInst->code }}</span>
                                </td>
                                <td class="py-1 px-2 border-r border-slate-200">{{ $vInst->brand ?: '-' }}</td>
                                <td class="py-1 px-2 border-r border-slate-200 font-mono text-[10px]">{{ $vInst->model ?: '~' }}</td>
                                <td class="py-1 px-2 border-r border-slate-200 font-mono text-[10px]">{{ $vInst->serial_number ?: '~' }}</td>
                                <td class="py-1 px-2 border-r border-slate-200 text-center font-mono font-bold">{{ $vInst->location ?: $vInst->line_code ?: '-' }}</td>
                                <td class="py-1 px-2 border-r border-slate-200 text-[10px] whitespace-nowrap">{{ $vInst->pic_name ?: '-' }}</td>
                                <td class="py-1 px-2 border-r border-slate-200 text-center font-mono text-[10px] font-bold text-indigo-700 whitespace-nowrap">{{ $vInst->effectiveVerificationMonths() }} Bln</td>
                                <td class="py-1 px-2 border-r border-slate-200 text-center font-mono text-[10px] font-bold">{{ $vInst->next_verification_due?->format('d-M-y') ?? '-' }}</td>
                                @foreach($calMonths as $mNum => $mLbl)
                                    @php $vCell = $vRow['months'][$mNum] ?? []; @endphp
                                    <td class="py-1 px-0.5 border-r border-slate-200 text-center">
                                        @if(!empty($vCell['fail']))
                                            <span class="inline-block w-5 h-4 rounded-xs bg-rose-600 text-white text-[9px] font-bold leading-4">NG</span>
                                        @elseif(!empty($vCell['actual']))
                                            <span class="inline-block w-5 h-4 rounded-xs bg-emerald-600 text-white text-[9px] font-bold leading-4">✓</span>
                                        @elseif(!empty($vCell['reschedule']))
                                            <span class="inline-block w-5 h-4 rounded-xs bg-amber-500 text-white text-[9px] font-bold leading-4">R</span>
                                        @elseif(!empty($vCell['plan']))
                                            <span class="inline-block w-5 h-4 rounded-xs bg-blue-500 text-white text-[9px] font-bold leading-4">P</span>
                                        @endif
                                    </td>
                                @endforeach
                                <td class="py-1 px-2 text-center">
                                    <span class="px-1.5 py-0.5 rounded border text-[9px] font-bold uppercase {{ $vColor }}">{{ $vInst->status }}</span>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="21" class="py-6 text-center text-slate-400">Belum ada alat ukur verifikasi internal. Jalankan <code>InstrumentCalibrationSeeder</code> atau tambahkan di sub-tab Master.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>

        @if(session('thermo_sheet_id'))
            <div class="px-4 py-2.5 rounded-lg border-2 border-indigo-600 bg-indigo-50 text-indigo-950 text-xs font-semibold flex flex-wrap items-center justify-between gap-2">
                <span>Check Sheet Verifikasi Internal Thermocontroler (<strong>FES-PQA-0-043</strong>) siap dicetak dalam format A4 Landscape.</span>
                <a href="{{ route('qa-calibration.thermo-sheets.print', session('thermo_sheet_id')) }}" target="_blank"
                   class="px-3 py-1 rounded bg-indigo-700 hover:bg-indigo-800 text-white text-[11px] font-extrabold">
                    🖨️ Cetak Check Sheet FES-PQA-0-043
                </a>
            </div>
        @endif

        <div class="bg-white border border-slate-300 rounded-lg p-4 space-y-3">
            <div class="flex flex-wrap items-center justify-between gap-2 border-b border-slate-200 pb-2.5">
                <div>
                    <h3 class="text-xs font-extrabold uppercase text-slate-800">Input Verifikasi Internal Alat Ukur</h3>
                    <p class="text-[11px] text-slate-500">Wajib memilih <strong>Alat Acuan (Master Standard)</strong> yang sudah dikalibrasi eksternal (KAN) dengan status PASS dan belum kedaluwarsa. Memilih <strong>Thermo Controller</strong> otomatis membuka form <strong>FES-PQA-0-043</strong>.</p>
                </div>
                <div class="flex items-center gap-1.5">
                    <button type="button" id="btn-verif-mode-general" onclick="setVerificationMode('general')"
                            class="px-2.5 py-1 rounded text-[11px] font-extrabold border bg-slate-900 text-white border-slate-900 shadow-xs">
                        Form Umum
                    </button>
                    <button type="button" id="btn-verif-mode-thermo" onclick="setVerificationMode('thermo')"
                            class="px-2.5 py-1 rounded text-[11px] font-bold border bg-indigo-50 text-indigo-800 border-indigo-300 hover:bg-indigo-100">
                        🌡️ Form Thermocontroler (FES-PQA-0-043)
                    </button>
                </div>
            </div>

            <div id="verif-mode-general">
                <form method="POST" action="{{ route('qa-calibration.records.verification.store') }}" class="space-y-3 text-xs">
                    @csrf
                    <div class="grid grid-cols-1 md:grid-cols-6 gap-2.5">
                        <div class="md:col-span-2">
                            <label class="block text-[10px] font-bold text-slate-600 mb-0.5">Alat yang Diverifikasi *</label>
                            <select name="measuring_instrument_id" onchange="onGeneralInstrumentChange(this)" required class="w-full px-2 py-1.5 border border-slate-300 rounded bg-white">
                                <option value="">-- Pilih Alat Internal --</option>
                                @foreach($instruments->where('is_active', true) as $mi)
                                    <option value="{{ $mi->id }}">{{ $mi->code }} · {{ $mi->name }} ({{ $mi->location ?: $mi->line_code }})</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="md:col-span-2">
                            <label class="block text-[10px] font-bold text-indigo-700 mb-0.5">Alat Acuan Terkalibrasi Eksternal *</label>
                            <select name="reference_instrument_id" required class="w-full px-2 py-1.5 border border-indigo-300 rounded bg-indigo-50/40 font-semibold">
                                <option value="">-- Pilih Alat Acuan (KAN Valid) --</option>
                                @foreach($referenceInstruments as $ref)
                                    <option value="{{ $ref->id }}">{{ $ref->code }} · {{ $ref->name }} (Exp: {{ $ref->next_calibration_due?->format('d/m/Y') ?? '-' }})</option>
                                @endforeach
                            </select>
                        </div>
                        <div>
                            <label class="block text-[10px] font-bold text-slate-600 mb-0.5">Tgl Verifikasi *</label>
                            <input type="date" name="verification_date" value="{{ now()->format('Y-m-d') }}" required class="w-full px-2 py-1.5 border border-slate-300 rounded font-mono">
                        </div>
                        <div>
                            <label class="block text-[10px] font-bold text-slate-600 mb-0.5">No. IK / Metode</label>
                            <input type="text" name="method_ref" value="IK-QA-VER-01" class="w-full px-2 py-1.5 border border-slate-300 rounded font-mono">
                        </div>
                        <div>
                            <label class="block text-[10px] font-bold text-slate-600 mb-0.5">Suhu Ruang (°C)</label>
                            <input type="number" step="0.1" name="ambient_temperature" value="25.0" class="w-full px-2 py-1.5 border border-slate-300 rounded font-mono">
                        </div>
                        <div>
                            <label class="block text-[10px] font-bold text-slate-600 mb-0.5">Kelembaban (%RH)</label>
                            <input type="number" step="0.1" name="ambient_humidity" value="55.0" class="w-full px-2 py-1.5 border border-slate-300 rounded font-mono">
                        </div>
                        <div class="md:col-span-4">
                            <label class="block text-[10px] font-bold text-slate-600 mb-0.5">Catatan</label>
                            <input type="text" name="notes" placeholder="Catatan verifikasi internal..." class="w-full px-2 py-1.5 border border-slate-300 rounded">
                        </div>
                    </div>

                    <div class="border border-slate-200 rounded overflow-hidden">
                        <div class="bg-slate-100 px-2.5 py-1 text-[10px] font-bold text-slate-700">Titik Ukur Verifikasi (3x Pembacaan — Deviasi &amp; Verdict Otomatis)</div>
                        <table class="w-full text-left border-collapse text-[11px]">
                            <thead>
                                <tr class="bg-slate-50 border-b border-slate-200 text-slate-600">
                                    <th class="py-1 px-2">Nilai Standar (Acuan)</th>
                                    <th class="py-1 px-2">Baca 1</th>
                                    <th class="py-1 px-2">Baca 2</th>
                                    <th class="py-1 px-2">Baca 3</th>
                                    <th class="py-1 px-2">Toleransi (±)</th>
                                </tr>
                            </thead>
                            <tbody>
                                @for($p = 0; $p < 3; $p++)
                                    <tr class="border-b border-slate-100">
                                        <td class="p-1"><input type="number" step="any" name="points[{{ $p }}][standard_value]" placeholder="mis. 10.00" class="w-full px-2 py-1 border border-slate-300 rounded font-mono"></td>
                                        <td class="p-1"><input type="number" step="any" name="points[{{ $p }}][reading_1]" class="w-full px-2 py-1 border border-slate-300 rounded font-mono"></td>
                                        <td class="p-1"><input type="number" step="any" name="points[{{ $p }}][reading_2]" class="w-full px-2 py-1 border border-slate-300 rounded font-mono"></td>
                                        <td class="p-1"><input type="number" step="any" name="points[{{ $p }}][reading_3]" class="w-full px-2 py-1 border border-slate-300 rounded font-mono"></td>
                                        <td class="p-1"><input type="number" step="any" name="points[{{ $p }}][tolerance]" placeholder="mis. 0.05" class="w-full px-2 py-1 border border-slate-300 rounded font-mono"></td>
                                    </tr>
                                @endfor
                            </tbody>
                        </table>
                    </div>

                    <div class="flex justify-end">
                        <button type="submit" class="px-4 py-1.5 bg-indigo-700 hover:bg-indigo-800 text-white rounded font-bold">
                            Simpan Hasil Verifikasi Internal
                        </button>
                    </div>
                </form>
            </div>

            {{-- FORM KHUSUS THERMOCONTROLER (FES-PQA-0-043) --}}
            @include('qa-schedule.partials.thermo-verification-form')
        </div>

        {{-- ARSIP CHECK SHEET VERIFIKASI INTERNAL THERMOCONTROLER (FES-PQA-0-043) --}}
        @if(!empty($thermoVerificationSheets))
            <div class="bg-white border border-indigo-300 rounded-lg overflow-hidden">
                <div class="px-3.5 py-2 bg-indigo-950 text-white text-xs font-extrabold flex items-center justify-between">
                    <span>Arsip Check Sheet Verifikasi Internal Thermocontroler (FES-PQA-0-043) — Tahun {{ $year }} ({{ count($thermoVerificationSheets) }} dokumen)</span>
                    <span class="text-[10px] font-mono text-indigo-200">ISO 9001 · A4 Landscape</span>
                </div>
                <div class="overflow-x-auto">
                    <table class="w-full text-left border-collapse text-[11px]">
                        <thead>
                            <tr class="bg-indigo-50 border-b border-indigo-200 text-indigo-950">
                                <th class="py-1.5 px-2.5">No. Dokumen</th>
                                <th class="py-1.5 px-2.5">Periode &amp; Tgl</th>
                                <th class="py-1.5 px-2.5">Lokasi</th>
                                <th class="py-1.5 px-2.5">Alat Acuan</th>
                                <th class="py-1.5 px-2.5 text-center">Ringkasan (OK / NG)</th>
                                <th class="py-1.5 px-2.5 text-center">Pengesahan</th>
                                <th class="py-1.5 px-2.5 text-right">Aksi</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-200">
                            @foreach($thermoVerificationSheets as $ts)
                                <tr>
                                    <td class="py-1.5 px-2.5 font-mono font-bold text-slate-900">{{ $ts['document_no'] ?? $ts['id'] }}</td>
                                    <td class="py-1.5 px-2.5">
                                        <strong>{{ $ts['periode'] ?? '-' }}</strong>
                                        <span class="block text-[9px] font-mono text-slate-500">{{ $ts['verification_date'] ?? '-' }}</span>
                                    </td>
                                    <td class="py-1.5 px-2.5 font-mono font-bold">{{ $ts['lokasi'] ?? '-' }}</td>
                                    <td class="py-1.5 px-2.5 text-[10px]">
                                        <strong>{{ $ts['reference_instrument_code'] ?? '-' }}</strong> · {{ $ts['reference_instrument_name'] ?? '-' }}
                                    </td>
                                    <td class="py-1.5 px-2.5 text-center font-mono">
                                        <span class="px-1.5 py-0.5 rounded bg-emerald-100 text-emerald-800 text-[10px] font-bold">OK: {{ $ts['summary']['ok'] ?? 0 }}</span>
                                        @if(($ts['summary']['ng'] ?? 0) > 0)
                                            <span class="ml-1 px-1.5 py-0.5 rounded bg-rose-100 text-rose-800 text-[10px] font-bold">NG: {{ $ts['summary']['ng'] }}</span>
                                        @endif
                                    </td>
                                    <td class="py-1.5 px-2.5 text-center text-[10px]">
                                        @if(!empty($ts['disetujui_by']))
                                            <span class="px-1.5 py-0.5 rounded bg-slate-900 text-white font-bold">APPROVED · {{ $ts['disetujui_by'] }}</span>
                                        @elseif(!empty($ts['diperiksa_by']))
                                            <span class="px-1.5 py-0.5 rounded bg-blue-100 text-blue-800 font-bold">DIPERIKSA · {{ $ts['diperiksa_by'] }}</span>
                                        @else
                                            <span class="px-1.5 py-0.5 rounded bg-amber-100 text-amber-800 font-bold">DILAPORKAN · {{ $ts['dilaporkan_by'] ?? 'Staff QA' }}</span>
                                        @endif
                                    </td>
                                    <td class="py-1.5 px-2.5 text-right whitespace-nowrap">
                                        <a href="{{ route('qa-calibration.thermo-sheets.print', $ts['id']) }}" target="_blank"
                                           class="px-2 py-0.5 rounded bg-indigo-700 hover:bg-indigo-800 text-white text-[10px] font-bold">
                                            🖨️ Cetak FES-PQA-0-043
                                        </a>
                                        @if(!empty($canApproveQa) && empty($ts['diperiksa_by']))
                                            <form method="POST" action="{{ route('qa-calibration.thermo-sheets.approve', $ts['id']) }}" class="inline ml-1">
                                                @csrf
                                                <input type="hidden" name="stage" value="diperiksa">
                                                <button type="submit" class="px-2 py-0.5 rounded bg-blue-700 hover:bg-blue-800 text-white text-[10px] font-bold">Diperiksa</button>
                                            </form>
                                        @endif
                                        @if(!empty($canApproveQa) && empty($ts['disetujui_by']))
                                            <form method="POST" action="{{ route('qa-calibration.thermo-sheets.approve', $ts['id']) }}" class="inline ml-1">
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

        <div class="bg-white border border-slate-300 rounded-lg overflow-hidden">
            <div class="px-3.5 py-2 bg-slate-100 border-b border-slate-300 text-xs font-extrabold text-slate-800">
                Riwayat Verifikasi Internal Tahun {{ $year }} ({{ $verificationRecords->count() }} dokumen)
            </div>
            <div class="overflow-x-auto">
                <table class="w-full text-left border-collapse text-[11px]">
                    <thead>
                        <tr class="bg-slate-50 border-b border-slate-200 text-slate-600">
                            <th class="py-1.5 px-2.5">No. Dokumen</th>
                            <th class="py-1.5 px-2.5">Alat Diverifikasi</th>
                            <th class="py-1.5 px-2.5">Alat Acuan (Ketertelusuran)</th>
                            <th class="py-1.5 px-2.5">Tgl / Next Due</th>
                            <th class="py-1.5 px-2.5 text-center">Hasil &amp; Dampak</th>
                            <th class="py-1.5 px-2.5 text-right">Aksi</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-200">
                        @forelse($verificationRecords as $vr)
                            <tr>
                                <td class="py-1.5 px-2.5 font-mono font-bold">{{ $vr->document_no }}</td>
                                <td class="py-1.5 px-2.5"><strong>{{ $vr->instrument?->code }}</strong> · {{ $vr->instrument?->name }}</td>
                                <td class="py-1.5 px-2.5">
                                    <strong>{{ $vr->referenceInstrument?->code }}</strong> · {{ $vr->referenceInstrument?->name }}
                                    <div class="text-[9px] font-mono text-slate-500">Sertifikat: {{ $vr->referenceCalibration?->certificate_no ?? '-' }}</div>
                                </td>
                                <td class="py-1.5 px-2.5 font-mono">{{ $vr->verification_date?->format('d-m-Y') }} → <strong>{{ $vr->next_due_date?->format('d-m-Y') ?? '-' }}</strong></td>
                                <td class="py-1.5 px-2.5 text-center">
                                    <span class="px-1.5 py-0.5 rounded text-[9px] font-bold uppercase {{ $vr->result === 'fail' ? 'bg-rose-100 text-rose-800' : 'bg-emerald-100 text-emerald-800' }}">{{ $vr->result }}</span>
                                    @if($vr->impact_status === 'need_review')
                                        <span class="ml-1 px-1.5 py-0.5 rounded bg-amber-500 text-white text-[9px] font-bold">PERLU EVALUASI DAMPAK</span>
                                    @elseif($vr->impact_status === 'reviewed')
                                        <span class="ml-1 px-1.5 py-0.5 rounded bg-blue-100 text-blue-800 text-[9px] font-bold">REVIEWED</span>
                                    @endif
                                    @if($vr->isApprovedLocked())
                                        <span class="ml-1 px-1.5 py-0.5 rounded bg-slate-900 text-white text-[9px] font-bold">LOCKED</span>
                                    @endif
                                </td>
                                <td class="py-1.5 px-2.5 text-right whitespace-nowrap">
                                    @if(!empty($thermoSheetByRecordId[$vr->id]))
                                        <a href="{{ route('qa-calibration.thermo-sheets.print', $thermoSheetByRecordId[$vr->id]) }}" target="_blank"
                                           class="px-2 py-0.5 rounded bg-indigo-50 hover:bg-indigo-100 text-indigo-800 border border-indigo-300 text-[10px] font-bold mr-1">
                                            🖨️ FES-PQA-0-043
                                        </a>
                                    @endif
                                    @if($vr->impact_status === 'need_review' && !empty($canApproveQa))
                                        <form method="POST" action="{{ route('qa-calibration.records.verification.reviewed', $vr) }}" class="inline">
                                            @csrf
                                            <button type="submit" class="px-2 py-0.5 rounded bg-amber-600 text-white text-[10px] font-bold">Tandai Reviewed</button>
                                        </form>
                                    @endif
                                    @if(! $vr->isApprovedLocked() && !empty($canApproveQa))
                                        <form method="POST" action="{{ route('qa-calibration.records.verification.approve', $vr) }}" class="inline ml-1">
                                            @csrf
                                            <button type="submit" class="px-2 py-0.5 rounded bg-slate-900 text-white text-[10px] font-bold">Approve</button>
                                        </form>
                                    @elseif($vr->isApprovedLocked() && !empty($isSuperAdmin))
                                        <form method="POST" action="{{ route('qa-calibration.records.verification.unlock', $vr) }}" class="inline ml-1">
                                            @csrf
                                            <button type="submit" class="px-2 py-0.5 rounded bg-rose-600 text-white text-[10px] font-bold">Unlock</button>
                                        </form>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="6" class="py-6 text-center text-slate-400">Belum ada riwayat verifikasi internal tahun {{ $year }}.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>

    {{-- ================================================================= --}}
    {{-- SUB-TAB 3: TOOLS TAMBAH / KURANGI ALAT UKUR & VENDOR KAN --}}
    {{-- ================================================================= --}}
    @elseif($sub === 'master')
        @if(!empty($canManageQaSchedule))
            <div class="grid grid-cols-1 lg:grid-cols-3 gap-4">
                {{-- Form Tambah Alat Ukur --}}
                <div class="lg:col-span-2 bg-white border border-slate-300 rounded-lg p-4 space-y-3">
                    <h3 class="text-xs font-extrabold uppercase text-slate-800">Tambah Alat Ukur (Kalibrasi Eksternal / Verifikasi Internal)</h3>
                    <form method="POST" action="{{ route('qa-calibration.instruments.store') }}" class="grid grid-cols-1 sm:grid-cols-3 gap-2.5 text-xs">
                        @csrf
                        <div>
                            <label class="block text-[10px] font-bold text-slate-600 mb-0.5">Nama Alat Ukur *</label>
                            <input type="text" name="name" required placeholder="mis. Digital Weighing M/C" class="w-full px-2 py-1.5 border border-slate-300 rounded">
                        </div>
                        <div>
                            <label class="block text-[10px] font-bold text-slate-600 mb-0.5">Merek</label>
                            <input type="text" name="brand" placeholder="Mitutoyo / AND / Horiba" class="w-full px-2 py-1.5 border border-slate-300 rounded">
                        </div>
                        <div>
                            <label class="block text-[10px] font-bold text-slate-600 mb-0.5">No. Seri / Range</label>
                            <input type="text" name="serial_number" placeholder="SN / 0-100°C" class="w-full px-2 py-1.5 border border-slate-300 rounded font-mono">
                        </div>
                        <div>
                            <label class="block text-[10px] font-bold text-slate-600 mb-0.5">Tempat / Line</label>
                            <input type="text" name="location" placeholder="PQA / LAB / PZ6 / PBR / PWH" class="w-full px-2 py-1.5 border border-slate-300 rounded font-mono uppercase">
                        </div>
                        <div>
                            <label class="block text-[10px] font-bold text-slate-600 mb-0.5">Metode Kontrol *</label>
                            <select name="control_method" required class="w-full px-2 py-1.5 border border-slate-300 rounded bg-white font-bold">
                                <option value="calibration">Kalibrasi Eksternal (KAN)</option>
                                <option value="verification">Verifikasi Internal</option>
                                <option value="both">Keduanya (Eksternal + Internal)</option>
                            </select>
                        </div>
                        <div>
                            <label class="block text-[10px] font-bold text-slate-600 mb-0.5">Kategori</label>
                            <select name="instrument_category_id" class="w-full px-2 py-1.5 border border-slate-300 rounded bg-white">
                                <option value="">-- Kategori --</option>
                                @foreach($instrumentCategories as $cat)
                                    <option value="{{ $cat->id }}">{{ $cat->name }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div>
                            <label class="block text-[10px] font-bold text-slate-600 mb-0.5">Interval Eks (Bln)</label>
                            <input type="number" name="calibration_interval_months" value="12" min="1" max="60" class="w-full px-2 py-1.5 border border-slate-300 rounded font-mono">
                        </div>
                        <div>
                            <label class="block text-[10px] font-bold text-slate-600 mb-0.5">Interval Ver (Bln)</label>
                            <input type="number" name="verification_interval_months" value="6" min="1" max="60" class="w-full px-2 py-1.5 border border-slate-300 rounded font-mono">
                        </div>
                        <div>
                            <label class="block text-[10px] font-bold text-slate-600 mb-0.5">Estimasi Biaya (Rp)</label>
                            <input type="number" name="estimated_cost" min="0" placeholder="750000" class="w-full px-2 py-1.5 border border-slate-300 rounded font-mono">
                        </div>
                        <div>
                            <label class="block text-[10px] font-bold text-slate-600 mb-0.5">Next Kalibrasi</label>
                            <input type="date" name="next_calibration_due" class="w-full px-2 py-1.5 border border-slate-300 rounded font-mono">
                        </div>
                        <div>
                            <label class="block text-[10px] font-bold text-slate-600 mb-0.5">PIC (QA Staff Aktif)</label>
                            <select name="pic_employee_id" class="w-full px-2 py-1.5 border border-slate-300 rounded bg-white">
                                <option value="">-- Otomatis / Pilih PIC --</option>
                                @foreach($activeCalibrationEmployees ?? [] as $emp)
                                    <option value="{{ $emp['id'] }}">{{ $emp['nama'] }} ({{ $emp['lane'] ?: $emp['jabatan'] }})</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="flex items-end pb-1">
                            <label class="inline-flex items-center gap-1.5 text-[11px] font-bold text-indigo-800 cursor-pointer">
                                <input type="checkbox" name="is_reference_standard" value="1">
                                Alat Acuan (Master Standard)
                            </label>
                        </div>
                        <div class="flex items-end">
                            <button type="submit" class="w-full px-3 py-1.5 bg-[#4e73df] hover:bg-[#3c5fc2] text-white rounded font-bold">+ Tambah Alat</button>
                        </div>
                    </form>
                </div>

                {{-- Form Tambah Vendor KAN --}}
                <div class="bg-white border border-slate-300 rounded-lg p-4 space-y-2.5">
                    <h3 class="text-xs font-extrabold uppercase text-slate-800">Tambah Lab Eksternal (KAN)</h3>
                    <form method="POST" action="{{ route('qa-calibration.vendors.store') }}" class="space-y-2 text-xs">
                        @csrf
                        <input type="text" name="name" required placeholder="Nama Lab Kalibrasi *" class="w-full px-2 py-1.5 border border-slate-300 rounded">
                        <div class="grid grid-cols-2 gap-2">
                            <input type="text" name="accreditation_no" placeholder="No. LK-xxx-IDN" class="w-full px-2 py-1.5 border border-slate-300 rounded font-mono">
                            <input type="date" name="accreditation_valid_until" title="Masa Berlaku Akreditasi" class="w-full px-2 py-1.5 border border-slate-300 rounded font-mono">
                        </div>
                        <input type="text" name="accreditation_scope" placeholder="Ruang lingkup (Massa, Suhu, Dimensi...)" class="w-full px-2 py-1.5 border border-slate-300 rounded">
                        <button type="submit" class="w-full px-3 py-1.5 bg-slate-900 hover:bg-slate-800 text-white rounded font-bold">+ Tambah Vendor KAN</button>
                    </form>
                </div>
            </div>
        @endif

        {{-- DAFTAR MASTER ALAT UKUR (EDIT / KURANGI) --}}
        <div class="bg-white border border-slate-300 rounded-lg overflow-hidden">
            <div class="px-3.5 py-2 bg-slate-100 border-b border-slate-300 text-xs font-extrabold text-slate-800">
                Daftar Master Alat Ukur ({{ $instruments->count() }} alat) — Ubah Metode atau Hapus
            </div>
            <div class="overflow-x-auto">
                <table class="w-full text-left border-collapse text-[11px]">
                    <thead>
                        <tr class="bg-slate-50 border-b border-slate-200 text-slate-600">
                            <th class="py-1.5 px-2.5">Kode &amp; Nama Alat</th>
                            <th class="py-1.5 px-2.5">Merek / No Seri</th>
                            <th class="py-1.5 px-2.5 text-center">Tempat</th>
                            <th class="py-1.5 px-2.5">PIC (QA Staff Aktif)</th>
                            <th class="py-1.5 px-2.5 text-center">Metode Kontrol</th>
                            <th class="py-1.5 px-2.5 text-center">Masa / Periode</th>
                            <th class="py-1.5 px-2.5 text-right">Est. Biaya</th>
                            <th class="py-1.5 px-2.5 text-right">Aksi</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-200">
                        @foreach($instruments as $mi)
                            <tr>
                                <td class="py-1.5 px-2.5">
                                    <strong class="font-mono">{{ $mi->code }}</strong> · {{ $mi->name }}
                                    @if($mi->is_reference_standard)
                                        <span class="ml-1 px-1 py-0.5 rounded bg-indigo-100 text-indigo-800 text-[9px] font-bold">ACUAN</span>
                                    @endif
                                </td>
                                <td class="py-1.5 px-2.5 font-mono text-[10px]">{{ $mi->brand ?: '-' }} / {{ $mi->serial_number ?: $mi->range_text ?: '-' }}</td>
                                <td class="py-1.5 px-2.5 text-center font-mono font-bold">{{ $mi->location ?: '-' }}</td>
                                <td class="py-1.5 px-2.5">
                                    <div class="flex items-center justify-between gap-1.5">
                                        <div>
                                            <span class="font-semibold text-slate-800">{{ $mi->pic_name ?: '— Belum Diatur —' }}</span>
                                            @if($mi->pic_position)
                                                <span class="block text-[9px] text-slate-400">{{ $mi->pic_position }}</span>
                                            @endif
                                        </div>
                                        @if(!empty($canManageQaSchedule) && ($activeCalibrationEmployees ?? collect())->isNotEmpty())
                                            <button type="button"
                                                    onclick="openCalPicModal('{{ route('qa-calibration.instruments.update', $mi) }}', '{{ addslashes($mi->code.' · '.$mi->name) }}', '{{ (int) ($mi->pic_employee_id ?? 0) }}')"
                                                    style="background:#f1f5f9; color:#1e3a8a; border:1px solid #cbd5e1; padding:2px 7px; border-radius:4px; font-size:9.5px; font-weight:700; cursor:pointer; white-space:nowrap;">
                                                ✏️ Ubah PIC
                                            </button>
                                        @endif
                                    </div>
                                </td>
                                <td class="py-1.5 px-2.5 text-center">
                                    <span class="px-1.5 py-0.5 rounded text-[9px] font-bold uppercase bg-blue-50 text-[#4e73df] border border-blue-200">{{ $mi->control_method }}</span>
                                </td>
                                <td class="py-1.5 px-2.5 text-center font-mono text-[10px]">
                                    @if($mi->needsExternalCalibration())
                                        <span class="font-bold text-[#4e73df]">Eks: {{ $mi->effectiveCalibrationMonths() }} Bln</span>
                                    @endif
                                    @if($mi->needsInternalVerification())
                                        <span class="font-bold text-indigo-700 {{ $mi->needsExternalCalibration() ? 'ml-1' : '' }}">Ver: {{ $mi->effectiveVerificationMonths() }} Bln</span>
                                    @endif
                                </td>
                                <td class="py-1.5 px-2.5 text-right font-mono">{{ $mi->estimated_cost ? 'Rp '.number_format($mi->estimated_cost, 0, ',', '.') : '-' }}</td>
                                <td class="py-1.5 px-2.5 text-right whitespace-nowrap">
                                    @if(!empty($canManageQaSchedule))
                                        <form method="POST" action="{{ route('qa-calibration.instruments.destroy', $mi) }}" class="inline" onsubmit="return confirm('Kurangi/hapus {{ $mi->code }} ({{ $mi->name }}) dari daftar aktif?')">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" class="px-2 py-0.5 rounded bg-rose-50 hover:bg-rose-100 text-rose-700 border border-rose-200 text-[10px] font-bold">Kurangi / Hapus</button>
                                        </form>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>

        @if(!empty($canManageQaSchedule) && ($activeCalibrationEmployees ?? collect())->isNotEmpty())
            {{-- MODAL TUNGGAL UBAH PIC ALAT UKUR (OPTIMASI DOM: 1 MODAL UNTUK 110+ ALAT) --}}
            <div id="cal-pic-modal" class="fixed inset-0 bg-slate-900/60 z-50 hidden items-center justify-center p-4">
                <div class="bg-white rounded-xl max-w-md w-full shadow-2xl border-2 border-slate-800 overflow-hidden">
                    <div class="bg-slate-900 text-white px-4 py-3 flex items-center justify-between">
                        <div>
                            <h3 class="text-xs font-extrabold uppercase">Ubah PIC Alat Ukur</h3>
                            <p id="cal-pic-modal-title" class="text-[11px] text-slate-300 font-mono mt-0.5">-</p>
                        </div>
                        <button type="button" onclick="closeCalPicModal()" class="w-7 h-7 rounded bg-slate-700 hover:bg-slate-600 text-white font-bold">×</button>
                    </div>
                    <form id="cal-pic-modal-form" method="POST" action="" class="p-4 space-y-3 text-xs">
                        @csrf
                        @method('PATCH')
                        <div>
                            <label class="block text-[10px] font-bold text-slate-600 mb-1">Cari Karyawan Aktif</label>
                            <input type="text" id="cal-pic-search" oninput="filterCalPicOptions(this.value)" placeholder="Ketik nama / line / jabatan..."
                                   class="w-full px-2.5 py-1.5 border border-slate-300 rounded bg-white">
                        </div>
                        <div>
                            <label class="block text-[10px] font-bold text-slate-600 mb-1">Pilih PIC *</label>
                            <select name="pic_employee_id" id="cal-pic-select" size="8" class="w-full px-2 py-1 border border-slate-300 rounded bg-white text-xs">
                                <option value="">-- Belum Diatur (Kosongkan PIC) --</option>
                                @foreach($activeCalibrationEmployees as $emp)
                                    <option value="{{ $emp['id'] }}">{{ $emp['nama'] }} ({{ $emp['lane'] ?: $emp['jabatan'] }})</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="flex justify-end gap-2 pt-1">
                            <button type="button" onclick="closeCalPicModal()" style="background:#f1f5f9; color:#0f172a; border:1px solid #cbd5e1; padding:6px 12px; border-radius:5px; font-size:11px; font-weight:700; cursor:pointer;">Batal</button>
                            <button type="submit" style="background:#1d4ed8; color:#ffffff; border:none; padding:6px 14px; border-radius:5px; font-size:11px; font-weight:800; cursor:pointer;">💾 Simpan PIC</button>
                        </div>
                    </form>
                </div>
            </div>
            <script>
            (function () {
                const allPicOpts = [];
                const sel = document.getElementById('cal-pic-select');
                if (sel) {
                    Array.from(sel.options).forEach(function (o) {
                        allPicOpts.push({ value: o.value, text: o.text });
                    });
                }
                window.openCalPicModal = function (actionUrl, label, currentId) {
                    const modal = document.getElementById('cal-pic-modal');
                    const form = document.getElementById('cal-pic-modal-form');
                    const title = document.getElementById('cal-pic-modal-title');
                    const search = document.getElementById('cal-pic-search');
                    if (!modal || !form || !sel) return;
                    form.action = actionUrl;
                    if (title) title.textContent = label;
                    if (search) search.value = '';
                    window.filterCalPicOptions('');
                    sel.value = currentId && currentId !== '0' ? String(currentId) : '';
                    modal.classList.remove('hidden');
                    modal.classList.add('flex');
                    if (search) setTimeout(function () { search.focus(); }, 60);
                };
                window.closeCalPicModal = function () {
                    const modal = document.getElementById('cal-pic-modal');
                    if (!modal) return;
                    modal.classList.add('hidden');
                    modal.classList.remove('flex');
                };
                window.filterCalPicOptions = function (q) {
                    if (!sel) return;
                    const term = String(q || '').toLowerCase().trim();
                    const prevVal = sel.value;
                    sel.innerHTML = '';
                    allPicOpts.forEach(function (o) {
                        if (!term || o.value === '' || o.text.toLowerCase().indexOf(term) !== -1) {
                            const opt = document.createElement('option');
                            opt.value = o.value;
                            opt.textContent = o.text;
                            sel.appendChild(opt);
                        }
                    });
                    sel.value = prevVal;
                };
            })();
            </script>
        @endif

    {{-- ================================================================= --}}
    {{-- SUB-TAB 4: BUDGET & BIAYA KALIBRASI (INTEGRASI PROJECT-EPINDO) --}}
    {{-- ================================================================= --}}
    @elseif($sub === 'budget')
        <div class="bg-white border border-slate-300 rounded-lg overflow-hidden">
            <div class="px-3.5 py-2.5 bg-slate-800 text-white flex flex-wrap items-center justify-between gap-2 text-xs font-bold">
                <span>Proyeksi &amp; Realisasi Budget Kalibrasi Eksternal Tahun {{ $year }} (Untuk Pengajuan Budget project-epindo)</span>
                <span class="font-mono">Estimasi: Rp {{ number_format((float) ($calibrationMatrix['budget']['total_estimated'] ?? 0), 0, ',', '.') }} · Aktual: Rp {{ number_format((float) ($calibrationMatrix['budget']['total_actual'] ?? 0), 0, ',', '.') }}</span>
            </div>
            <div class="overflow-x-auto">
                <table class="w-full text-left border-collapse text-xs">
                    <thead>
                        <tr class="bg-slate-100 border-b border-slate-300 text-slate-700">
                            <th class="py-2 px-3">Bulan</th>
                            <th class="py-2 px-3 text-center">Jumlah Alat Jatuh Tempo</th>
                            <th class="py-2 px-3 text-right">Estimasi Pengajuan Budget (Rp)</th>
                            <th class="py-2 px-3 text-right">Realisasi Biaya Kalibrasi (Rp)</th>
                            <th class="py-2 px-3 text-right">Selisih (Rp)</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-200 font-mono">
                        @foreach($calMonths as $mNum => $mLbl)
                            @php
                                $b = $calibrationMatrix['budget']['by_month'][$mNum] ?? ['estimated' => 0, 'actual' => 0, 'count' => 0];
                                $diff = (float) $b['estimated'] - (float) $b['actual'];
                            @endphp
                            <tr class="hover:bg-slate-50">
                                <td class="py-1.5 px-3 font-sans font-bold text-slate-800">{{ $mLbl }} {{ $year }}</td>
                                <td class="py-1.5 px-3 text-center">{{ $b['count'] }}</td>
                                <td class="py-1.5 px-3 text-right">Rp {{ number_format((float) $b['estimated'], 0, ',', '.') }}</td>
                                <td class="py-1.5 px-3 text-right font-bold text-emerald-700">Rp {{ number_format((float) $b['actual'], 0, ',', '.') }}</td>
                                <td class="py-1.5 px-3 text-right {{ $diff < 0 ? 'text-rose-700 font-bold' : 'text-slate-600' }}">Rp {{ number_format($diff, 0, ',', '.') }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>

    {{-- ================================================================= --}}
    {{-- SUB-TAB 5: NG & EVALUASI DAMPAK --}}
    {{-- ================================================================= --}}
    @elseif($sub === 'ng')
        <div class="bg-white border border-slate-300 rounded-lg overflow-hidden">
            <div class="px-3.5 py-2 bg-rose-900 text-white text-xs font-extrabold">
                Ketidaksesuaian (NG) Alat Ukur &amp; Karantina Otomatis ({{ $instrumentNonconformities->count() }} kasus)
            </div>
            <div class="overflow-x-auto">
                <table class="w-full text-left border-collapse text-[11px]">
                    <thead>
                        <tr class="bg-slate-50 border-b border-slate-200 text-slate-600">
                            <th class="py-1.5 px-2.5">No. NCR</th>
                            <th class="py-1.5 px-2.5">Alat Ukur</th>
                            <th class="py-1.5 px-2.5">Tgl Temuan / OK Terakhir</th>
                            <th class="py-1.5 px-2.5">Evaluasi Dampak</th>
                            <th class="py-1.5 px-2.5 text-center">Status</th>
                            <th class="py-1.5 px-2.5 text-right">Tindak Lanjut</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-200">
                        @forelse($instrumentNonconformities as $nc)
                            <tr>
                                <td class="py-1.5 px-2.5 font-mono font-bold text-rose-700">{{ $nc->document_no }}</td>
                                <td class="py-1.5 px-2.5"><strong>{{ $nc->instrument?->code }}</strong> · {{ $nc->instrument?->name }}</td>
                                <td class="py-1.5 px-2.5 font-mono">{{ $nc->found_date?->format('d-m-Y') }} / {{ $nc->last_good_date?->format('d-m-Y') ?? '-' }}</td>
                                <td class="py-1.5 px-2.5 max-w-sm">{{ $nc->impact_assessment }}</td>
                                <td class="py-1.5 px-2.5 text-center">
                                    <span class="px-1.5 py-0.5 rounded text-[9px] font-bold uppercase {{ $nc->status === 'closed' ? 'bg-emerald-100 text-emerald-800' : 'bg-rose-100 text-rose-800' }}">{{ $nc->status }}</span>
                                </td>
                                <td class="py-1.5 px-2.5 text-right">
                                    @if($nc->status !== 'closed' && !empty($canApproveQa))
                                        <form method="POST" action="{{ route('qa-calibration.nonconformities.update', $nc) }}" class="inline-flex items-center gap-1">
                                            @csrf
                                            @method('PATCH')
                                            <input type="hidden" name="impact_assessment" value="{{ $nc->impact_assessment }}">
                                            <select name="action" class="px-1.5 py-0.5 border border-slate-300 rounded text-[10px]">
                                                <option value="adjust">Adjust</option>
                                                <option value="repair">Repair</option>
                                                <option value="replace">Replace</option>
                                                <option value="scrap">Scrap</option>
                                                <option value="downgrade">Downgrade</option>
                                            </select>
                                            <input type="hidden" name="status" value="closed">
                                            <button type="submit" class="px-2 py-0.5 rounded bg-slate-900 text-white text-[10px] font-bold">Tutup NCR</button>
                                        </form>
                                    @else
                                        <span class="text-[10px] font-mono text-slate-500">{{ strtoupper($nc->action ?? '-') }}</span>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="6" class="py-6 text-center text-slate-400">Tidak ada ketidaksesuaian (NG) alat ukur.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    @endif
</div>
