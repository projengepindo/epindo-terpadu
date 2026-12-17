@extends('layouts.erp')

@section('title', 'Divisi QA — Pengujian, Analisa Larutan, Audit & Meeting')

@section('content')
@php
    $monthNames = [
        1 => 'Jan', 2 => 'Feb', 3 => 'Mar', 4 => 'Apr', 5 => 'Mei', 6 => 'Jun',
        7 => 'Jul', 8 => 'Agu', 9 => 'Sep', 10 => 'Okt', 11 => 'Nov', 12 => 'Des',
    ];
    $docCodes = [
        'sst' => ['code' => 'FES-QA-SST-01', 'title' => 'Pengujian Salt Spray Test (SST)'],
        'thickness' => ['code' => 'FES-QA-THK-01', 'title' => 'Pengujian Ketebalan Lapisan (Thickness)'],
        'cass' => ['code' => 'FES-QA-CAS-01', 'title' => 'Pengujian CASS Test'],
        'analisa' => ['code' => 'FES-PLB-0-002', 'title' => 'Schedule & Hasil Analisa Chemical Larutan'],
        'kalibrasi' => ['code' => 'FES-PQA-0-002', 'title' => 'Kalibrasi Eksternal (KAN) & Verifikasi Internal Alat Ukur'],
        'audit' => ['code' => 'FES-ISO-AUD-01', 'title' => 'Audit Mutu (ISO 9001 / ISO 14001 / Customer)'],
        'meeting' => ['code' => 'FES-ISO-MOM-01', 'title' => 'Meeting Internal & Meeting Eksternal'],
    ];
    $activeDoc = $docCodes[$tab] ?? $docCodes['sst'];

    $subTabsByTab = [
        'sst' => [
            'schedule' => 'Schedule SST',
            'in_progress' => 'In Progress SST',
            'results' => 'List Hasil SST',
        ],
        'thickness' => [
            'schedule' => 'Schedule Thickness',
            'in_progress' => 'In Progress Thickness',
            'results' => 'Hasil Thickness & Status',
        ],
        'cass' => [
            'schedule' => 'Schedule CASS Test',
            'in_progress' => 'In Progress CASS Test',
            'results' => 'List Hasil CASS Test',
        ],
        'analisa' => [
            'schedule' => 'Schedule Analisa',
            'input' => 'Hasil Analisa (Input)',
            'results' => 'List Hasil Analisa',
        ],
        'kalibrasi' => [
            'external' => 'Kalibrasi Eksternal',
            'verification' => 'Verifikasi Internal',
            'master' => 'Master Alat & Vendor',
            'budget' => 'Budget & Biaya',
            'ng' => 'NG & Dampak',
        ],
        'audit' => [
            'schedule' => 'Schedule Audit',
            'in_progress' => 'Progress Audit',
            'results' => 'Hasil Audit',
        ],
        'meeting' => [
            'internal' => 'Meeting Internal',
            'external' => 'Meeting Eksternal',
        ],
    ];
    $currentSubs = $subTabsByTab[$tab] ?? [];

    $statusBadge = [
        'scheduled' => 'bg-slate-100 text-slate-700 border border-slate-300',
        'in_progress' => 'bg-amber-50 text-amber-800 border border-amber-300',
        'done' => 'bg-emerald-50 text-emerald-800 border border-emerald-300',
        'skipped' => 'bg-slate-200 text-slate-500 border border-slate-300',
        'pending' => 'bg-slate-100 text-slate-700 border border-slate-300',
        'closed' => 'bg-emerald-50 text-emerald-800 border border-emerald-300',
    ];
    $statusLabel = [
        'scheduled' => 'SCHEDULED',
        'in_progress' => 'IN PROGRESS',
        'done' => 'SELESAI',
        'skipped' => 'SKIP',
        'pending' => 'SCHEDULED',
        'closed' => 'CLOSED',
    ];
@endphp

<div class="space-y-4">
    {{-- JIS / ISO 9001 DOCUMENT CONTROL HEADER --}}
    <div class="bg-white border-2 border-slate-800 rounded-lg overflow-hidden shadow-xs">
        <div class="grid grid-cols-1 lg:grid-cols-12 border-b border-slate-300">
            <div class="lg:col-span-7 p-3.5 border-b lg:border-b-0 lg:border-r border-slate-300">
                <div class="flex flex-wrap items-center gap-2">
                    <span class="px-2 py-0.5 bg-slate-900 text-white font-mono text-[10px] font-bold tracking-wider">{{ $activeDoc['code'] }}</span>
                    <span class="text-[10px] font-bold tracking-widest text-slate-500 uppercase">PT. EPINDO · DIVISI QUALITY ASSURANCE</span>
                </div>
                <h1 class="text-base font-extrabold text-slate-900 mt-1">
                    {{ $activeDoc['title'] }}
                </h1>
                <div class="mt-1.5 flex flex-wrap items-center gap-3 text-[11px] text-slate-600">
                    <span>Periode Arsip: <strong class="font-mono text-slate-900">{{ $monthNames[$month] }} {{ $year }}</strong></span>
                    <span class="text-slate-300">|</span>
                    <span class="inline-flex items-center gap-1 text-[10px] font-bold text-rose-700 bg-rose-50 border border-rose-200 px-2 py-0.5 rounded">
                        <i data-lucide="lock" class="w-3 h-3"></i>
                        Dokumen Approved Terkunci (Edit Khusus Super Admin)
                    </span>
                </div>
            </div>

            {{-- Kotak Pengesahan Standar Industri + Generate Master Schedule Bulanan --}}
            <div class="lg:col-span-5 p-3 bg-slate-50 flex flex-col justify-between gap-2.5">
                @php $isAuditOrMeeting = in_array($tab, ['audit', 'meeting'], true); @endphp
                <div class="grid grid-cols-3 border border-slate-400 bg-white text-center text-[10px]">
                    <div class="border-r border-slate-400">
                        <div class="bg-slate-100 border-b border-slate-300 py-0.5 font-bold text-slate-700">Dibuat</div>
                        <div class="py-1.5 font-mono text-slate-500">{{ $isAuditOrMeeting ? 'Staf QA' : 'Operator / Lab' }}</div>
                    </div>
                    <div class="border-r border-slate-400">
                        <div class="bg-slate-100 border-b border-slate-300 py-0.5 font-bold text-slate-700">Diperiksa</div>
                        <div class="py-1.5 font-mono text-slate-500">{{ $isAuditOrMeeting ? 'MR' : 'Leader / SPV' }}</div>
                    </div>
                    <div>
                        <div class="bg-slate-100 border-b border-slate-300 py-0.5 font-bold text-slate-700">Disetujui</div>
                        <div class="py-1.5 font-mono font-bold text-emerald-700">{{ $isAuditOrMeeting ? 'MR (Lock)' : 'Kepala Divisi (Lock)' }}</div>
                    </div>
                </div>
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <form method="GET" action="{{ route('qa-schedule.index') }}" class="flex items-center gap-1.5">
                        <input type="hidden" name="tab" value="{{ $tab }}">
                        <input type="hidden" name="sub" value="{{ $sub }}">
                        <input type="hidden" name="month" value="{{ $month }}">
                        <select name="year" onchange="this.form.submit()" class="px-2.5 py-1.5 bg-white border border-slate-400 rounded text-xs font-mono font-bold text-slate-800">
                            @foreach(range(now()->year - 1, now()->year + 2) as $y)
                                <option value="{{ $y }}" @selected($year === $y)>{{ $y }}</option>
                            @endforeach
                        </select>
                    </form>
                    @if($isAuditOrMeeting)
                        @if(!empty($canCreateAuditMeeting))
                            <button type="button" onclick="openCreateQaAuditMeetingModal()"
                                    class="px-3 py-1.5 bg-[#4e73df] hover:bg-[#3c5fc2] text-white rounded text-[11px] font-bold flex items-center gap-1.5">
                                <i data-lucide="calendar-plus" class="w-3.5 h-3.5"></i>
                                Buat Schedule {{ $tab === 'audit' ? 'Audit' : 'Meeting' }} (Manual)
                            </button>
                        @endif
                    @elseif(!empty($canManageQaSchedule))
                        @php
                            $hasExistingMonthSchedule = ($stats['total'] ?? 0) > 0
                                || ($analisaStats['total'] ?? 0) > 0
                                || ($monthCounts[$month] ?? 0) > 0;
                        @endphp
                        <div class="flex flex-wrap items-center gap-1.5">
                            <form method="POST" action="{{ route('qa-schedule.generate-month') }}" class="inline-flex items-center">
                                @csrf
                                <input type="hidden" name="year" value="{{ $year }}">
                                <input type="hidden" name="month" value="{{ $month }}">
                                <button type="submit"
                                        onclick="return confirm('Generate Master Schedule QA (SST, Thickness, CASS, Analisa Chemical) untuk bulan {{ $monthNames[$month] }} {{ $year }}?')"
                                        class="px-3 py-1.5 bg-slate-900 hover:bg-slate-800 text-white rounded text-[11px] font-bold flex items-center gap-1.5">
                                    <i data-lucide="calendar-plus" class="w-3.5 h-3.5"></i>
                                    Generate Master Schedule {{ $monthNames[$month] }} {{ $year }}
                                </button>
                            </form>
                            @if($hasExistingMonthSchedule)
                                <button type="button"
                                        onclick="openDeleteMonthScheduleModal()"
                                        class="px-2.5 py-1.5 bg-rose-600 hover:bg-rose-700 text-white rounded text-[11px] font-bold flex items-center gap-1.5"
                                        title="Hapus Master Schedule bulan {{ $monthNames[$month] }} {{ $year }} untuk membuat jadwal baru">
                                    <i data-lucide="trash-2" class="w-3.5 h-3.5"></i>
                                    Hapus Master Schedule
                                </button>
                            @endif
                        </div>
                    @else
                        <span class="text-[10px] font-semibold text-slate-500">Generate &amp; pindah jadwal khusus Kepala Divisi</span>
                    @endif
                </div>
            </div>
        </div>

        {{-- 12-MONTH ARCHIVE STRIP (PEMISAHAN ARSIP PER BULAN) --}}
        <div class="bg-slate-100 px-3 py-2 border-b border-slate-300">
            <div class="flex items-center justify-between mb-1.5">
                <span class="text-[10px] font-extrabold uppercase tracking-wider text-slate-600">Arsip &amp; Jadwal Per Bulan ({{ $year }})</span>
                <span class="text-[10px] font-mono text-slate-500">Klik bulan untuk membuka dokumen periode tersebut</span>
            </div>
            <div class="grid grid-cols-4 sm:grid-cols-6 lg:grid-cols-12 gap-1">
                @foreach($monthNames as $mNum => $mLbl)
                    @php
                        $isCurrMonth = $month === $mNum;
                        $cnt = $monthCounts[$mNum] ?? 0;
                    @endphp
                    <a href="{{ route('qa-schedule.index', ['tab' => $tab, 'sub' => $sub, 'year' => $year, 'month' => $mNum, 'line' => $lineFilter]) }}"
                       class="px-2 py-1.5 rounded border text-center transition {{ $isCurrMonth ? 'bg-slate-900 text-white border-slate-900 font-extrabold shadow-xs' : 'bg-white text-slate-700 border-slate-300 hover:bg-blue-50 hover:border-[#4e73df]' }}">
                        <div class="text-[10px] leading-none">{{ sprintf('%02d', $mNum) }} {{ $mLbl }}</div>
                        <div class="text-[9px] font-mono mt-1 {{ $isCurrMonth ? 'text-blue-200' : ($cnt > 0 ? 'text-emerald-700 font-bold' : 'text-slate-400') }}">
                            {{ $cnt }} dok
                        </div>
                    </a>
                @endforeach
            </div>
        </div>

        {{-- DIVISION QA HIERARCHY TABS --}}
        <div class="px-3 py-2 bg-white flex flex-wrap items-center justify-between gap-2">
            <div class="flex flex-wrap items-center gap-1.5">
                <span class="text-[10px] font-bold uppercase text-slate-400 mr-1">Pengujian &amp; Analisa:</span>
                @foreach(['sst' => 'SST', 'thickness' => 'Thickness', 'cass' => 'CASS Test', 'analisa' => 'Analisa Chemical', 'kalibrasi' => 'Kalibrasi & Verifikasi'] as $tKey => $tLbl)
                    <a href="{{ route('qa-schedule.index', ['tab' => $tKey, 'year' => $year, 'month' => $month, 'line' => $lineFilter]) }}"
                       class="px-3 py-1 rounded text-xs font-bold border transition {{ $tab === $tKey ? 'bg-[#4e73df] text-white border-[#4e73df]' : 'bg-slate-50 text-slate-700 border-slate-300 hover:bg-slate-100' }}">
                        {{ $tLbl }}
                    </a>
                @endforeach
                <span class="text-slate-300 mx-1">|</span>
                <span class="text-[10px] font-bold uppercase text-slate-400 mr-1">Audit &amp; Meeting:</span>
                @foreach(['audit' => 'Audit', 'meeting' => 'Meeting'] as $tKey => $tLbl)
                    <a href="{{ route('qa-schedule.index', ['tab' => $tKey, 'year' => $year, 'month' => $month]) }}"
                       class="px-3 py-1 rounded text-xs font-bold border transition {{ $tab === $tKey ? 'bg-slate-900 text-white border-slate-900' : 'bg-slate-50 text-slate-700 border-slate-300 hover:bg-slate-100' }}">
                        {{ $tLbl }}
                    </a>
                @endforeach
            </div>
        </div>
    </div>

    {{-- NOTIFIKASI 1 JAM SEBELUM MEETING ATAU AUDIT --}}
    @if(isset($upcomingOneHour) && $upcomingOneHour->isNotEmpty())
        <div class="rounded-lg border-2 border-amber-500 bg-amber-50 p-3.5 space-y-2 shadow-xs">
            <div class="flex items-center gap-2 text-xs font-extrabold text-amber-900 uppercase tracking-wider">
                <i data-lucide="bell-ring" class="w-4 h-4 text-amber-600 shrink-0"></i>
                <span>Notifikasi Pengingat — Dimulai Dalam ≤ 1 Jam ({{ $upcomingOneHour->count() }} Agenda)</span>
            </div>
            <div class="space-y-2">
                @foreach($upcomingOneHour as $up)
                    @php
                        $upAttendees = collect($up->attendees ?? []);
                    @endphp
                    <div class="bg-white border border-amber-300 rounded p-2.5 flex flex-wrap items-start justify-between gap-2 text-xs">
                        <div class="space-y-1">
                            <div class="flex flex-wrap items-center gap-1.5">
                                <span class="px-2 py-0.5 rounded bg-amber-600 text-white font-mono text-[10px] font-bold">
                                    {{ $up->start_time }} ({{ $up->minutes_until_start > 0 ? $up->minutes_until_start.' menit lagi' : 'Sedang / Segera Mulai' }})
                                </span>
                                <span class="px-2 py-0.5 rounded bg-slate-900 text-white text-[10px] font-bold">{{ $up->typeLabel() }}</span>
                                <span class="font-extrabold text-slate-900">{{ $up->title }}</span>
                                @if($up->location)
                                    <span class="text-[11px] text-slate-500">· Lokasi: {{ $up->location }}</span>
                                @endif
                            </div>
                            <div class="text-[11px] text-slate-700">
                                <strong>Pemimpin:</strong> {{ $up->auditor_or_leader ?: '-' }}
                            </div>
                            <div class="text-[11px] text-slate-700 flex flex-wrap items-center gap-1">
                                <strong>Peserta ({{ $upAttendees->count() }}):</strong>
                                @forelse($upAttendees as $att)
                                    <span class="px-1.5 py-0.5 rounded bg-blue-50 border border-blue-200 text-blue-900 text-[10px] font-semibold">
                                        {{ $att['name'] ?? '-' }}@if(!empty($att['department_code']) && $att['department_code'] !== '-') ({{ $att['department_code'] }})@endif
                                    </span>
                                @empty
                                    <span class="text-slate-400">Belum ada peserta terdaftar</span>
                                @endforelse
                            </div>
                        </div>
                        <a href="{{ route('meetings.show', $up) }}" class="px-2.5 py-1.5 rounded bg-slate-900 hover:bg-slate-800 text-white text-[10px] font-bold shrink-0">
                            Buka Dokumen →
                        </a>
                    </div>
                @endforeach
            </div>
        </div>
    @endif

    {{-- FLASH MESSAGES --}}
    @if(session('success'))
        <div class="px-4 py-2.5 rounded border-l-4 border-emerald-600 bg-emerald-50 text-emerald-900 text-xs font-semibold flex items-center justify-between">
            <span>{{ session('success') }}</span>
            <button type="button" onclick="this.parentElement.remove()" class="text-emerald-700 font-bold">×</button>
        </div>
    @endif
    @if($errors->any())
        <div class="px-4 py-2.5 rounded border-l-4 border-rose-600 bg-rose-50 text-rose-900 text-xs font-semibold">
            {{ $errors->first() }}
        </div>
    @endif

    {{-- TOOLS TAMBAH / KURANGI MASTER ITEM & JADWAL (SST, THICKNESS, ANALISA) --}}
    @include('qa-schedule.partials.master-tools-panel')

    {{-- SUB-TABS & LINE FILTER --}}
    <div class="bg-white border border-slate-300 rounded-lg px-3 py-2 flex flex-wrap items-center justify-between gap-2">
        <div class="flex flex-wrap items-center gap-1.5">
            @foreach($currentSubs as $sKey => $sLbl)
                <a href="{{ route('qa-schedule.index', ['tab' => $tab, 'sub' => $sKey, 'year' => $year, 'month' => $month, 'line' => $lineFilter]) }}"
                   class="px-3 py-1.5 rounded text-xs font-extrabold border transition {{ $sub === $sKey ? 'bg-slate-900 text-white border-slate-900' : 'bg-white text-slate-700 border-slate-300 hover:bg-slate-100' }}">
                    {{ $sLbl }}
                </a>
            @endforeach
        </div>

        <div class="flex flex-wrap items-center gap-2">
            @if(in_array($tab, ['sst', 'thickness', 'cass', 'analisa'], true))
                <form method="GET" action="{{ route('qa-schedule.index') }}" class="flex items-center gap-1.5">
                    <input type="hidden" name="tab" value="{{ $tab }}">
                    <input type="hidden" name="sub" value="{{ $sub }}">
                    <input type="hidden" name="year" value="{{ $year }}">
                    <input type="hidden" name="month" value="{{ $month }}">
                    <select name="line" onchange="this.form.submit()" class="px-2.5 py-1.5 bg-white border border-slate-300 rounded text-xs font-bold text-slate-700">
                        <option value="">Semua Line</option>
                        @foreach($lines as $lc)
                            <option value="{{ $lc }}" @selected($lineFilter === $lc)>Line {{ $lc }}</option>
                        @endforeach
                    </select>
                </form>
                @if($tab === 'analisa')
                    <a href="{{ route('solution-analysis.master') }}" class="px-2.5 py-1.5 bg-slate-100 hover:bg-slate-200 border border-slate-300 rounded text-xs font-bold text-slate-700">Master Titik Analisa</a>
                    <a href="{{ route('solution-analysis.print', ['date' => $from, 'line' => $lineFilter]) }}" target="_blank" class="px-2.5 py-1.5 bg-white hover:bg-slate-50 border border-slate-300 rounded text-xs font-bold text-slate-700">Cetak Form Harian</a>
                @else
                    <a href="{{ route('qa-schedule.export-excel', array_filter(['tab' => $tab, 'year' => $year, 'month' => $month, 'line' => $lineFilter])) }}"
                       class="px-2.5 py-1.5 bg-teal-700 hover:bg-teal-800 text-white rounded text-xs font-bold">
                        Export Excel (.xlsx)
                    </a>
                @endif
            @else
                <a href="{{ route('meetings.create') }}" class="px-3 py-1.5 bg-[#4e73df] hover:bg-[#3c5fc2] text-white rounded text-xs font-bold flex items-center gap-1.5">
                    <i data-lucide="plus" class="w-3.5 h-3.5"></i> Tambah {{ $tab === 'audit' ? 'Audit' : 'Meeting' }}
                </a>
            @endif
        </div>
    </div>

    {{-- ===================================================================== --}}
    {{-- TAB 1–3: PENGUJIAN LAB (SST / THICKNESS / CASS TEST) --}}
    {{-- ===================================================================== --}}
    @if(in_array($tab, ['sst', 'thickness', 'cass'], true))
        @include('qa-schedule.partials.tab-qa-program')

    {{-- ===================================================================== --}}
    {{-- TAB 4: ANALISA CHEMICAL LARUTAN --}}
    {{-- ===================================================================== --}}
    @elseif($tab === 'analisa')
        @include('qa-schedule.partials.tab-analisa')

    {{-- ===================================================================== --}}
    {{-- TAB 5: AUDIT (SCHEDULE / PROGRESS / HASIL AUDIT) --}}
    {{-- ===================================================================== --}}
    @elseif($tab === 'audit')
        @include('qa-schedule.partials.tab-audit')

    {{-- ===================================================================== --}}
    {{-- TAB 6: MEETING INTERNAL & MEETING EKSTERNAL --}}
    {{-- ===================================================================== --}}
    @elseif($tab === 'meeting')
        @include('qa-schedule.partials.tab-meeting')
    @elseif($tab === 'kalibrasi')
        @include('qa-schedule.partials.calibration-tab')
    @endif
</div>

@if(!empty($canManageQaSchedule))
{{-- Modal Hapus Master Schedule Bulanan --}}
<div id="delete-month-schedule-modal" class="fixed inset-0 bg-slate-900/60 z-50 hidden items-center justify-center p-4">
    <div class="bg-white rounded-xl max-w-md w-full p-5 shadow-2xl border border-slate-300 space-y-3">
        <div class="flex items-center justify-between border-b border-slate-200 pb-2">
            <div>
                <h3 class="text-sm font-extrabold text-rose-700">Hapus Master Schedule Bulanan</h3>
                <p class="text-[11px] text-slate-500 font-mono">Periode: {{ $monthNames[$month] }} {{ $year }}</p>
            </div>
            <button type="button" onclick="closeDeleteMonthScheduleModal()" class="w-7 h-7 rounded bg-slate-100 hover:bg-slate-200 font-bold">×</button>
        </div>
        <form method="POST" action="{{ route('qa-schedule.destroy-month') }}" class="space-y-3 text-xs"
              onsubmit="return confirm('Yakin hapus Master Schedule periode {{ $monthNames[$month] }} {{ $year }} sesuai pilihan di atas?')">
            @csrf
            @method('DELETE')
            <input type="hidden" name="year" value="{{ $year }}">
            <input type="hidden" name="month" value="{{ $month }}">

            <div class="p-2.5 rounded bg-rose-50 border border-rose-200 text-rose-900 text-[11px]">
                Gunakan opsi ini jika ingin menghapus Master Schedule bulan <strong>{{ $monthNames[$month] }} {{ $year }}</strong> sebelum menekan <strong>Generate Master Schedule</strong> yang baru.
            </div>

            <div>
                <label class="block font-bold text-slate-700 mb-1">Cakupan Master Schedule yang Dihapus *</label>
                <select name="scope" required class="w-full px-2.5 py-1.5 border border-slate-300 rounded font-bold text-slate-800 bg-white">
                    @php $activeTabScope = in_array($tab, ['sst', 'thickness', 'cass', 'analisa'], true) ? $tab : 'all'; @endphp
                    <option value="{{ $activeTabScope }}" selected>
                        {{ $activeTabScope === 'all' ? 'Semua Program QA Bulan Ini (SST + Thickness + CASS + Analisa)' : 'Hanya Tab Aktif ('.strtoupper($activeTabScope).')' }}
                    </option>
                    @if($activeTabScope !== 'all')
                        <option value="all">Semua Program QA Bulan Ini (SST + Thickness + CASS + Analisa)</option>
                    @endif
                    @foreach(['sst' => 'SST saja', 'thickness' => 'Thickness saja', 'cass' => 'CASS Test saja', 'analisa' => 'Analisa Chemical saja'] as $sVal => $sName)
                        @if($sVal !== $activeTabScope)
                            <option value="{{ $sVal }}">{{ $sName }}</option>
                        @endif
                    @endforeach
                </select>
            </div>

            <div class="space-y-1.5">
                <label class="block font-bold text-slate-700">Perlindungan Data Realisasi</label>
                <label class="flex items-start gap-2 p-2 rounded border border-slate-200 bg-slate-50 cursor-pointer">
                    <input type="radio" name="include_in_progress" value="0" checked class="mt-0.5">
                    <span class="text-[11px] text-slate-700">
                        <strong>Mode Aman (Disarankan):</strong> Hanya hapus jadwal yang belum dijalankan (<code>Scheduled / Skip / Pending</code>). Jadwal <code>In Progress</code>, <code>Selesai</code>, dan <code>Approved</code> tetap dipertahankan.
                    </span>
                </label>
                <label class="flex items-start gap-2 p-2 rounded border border-rose-200 bg-rose-50/50 cursor-pointer">
                    <input type="radio" name="include_in_progress" value="1" class="mt-0.5">
                    <span class="text-[11px] text-rose-900">
                        <strong>Reset Semua Draft:</strong> Hapus semua jadwal bulan ini termasuk <code>In Progress</code> &amp; <code>Selesai</code> yang belum Approved. Dokumen <strong>Approved &amp; Terkunci</strong> tetap tidak terhapus.
                    </span>
                </label>
            </div>

            <div class="flex justify-end gap-2 pt-2 border-t border-slate-200">
                <button type="button" onclick="closeDeleteMonthScheduleModal()" class="px-3 py-1.5 rounded bg-slate-100 text-slate-700 font-semibold">Batal</button>
                <button type="submit" class="px-4 py-1.5 bg-rose-600 hover:bg-rose-700 text-white rounded font-bold">Hapus Master Schedule</button>
            </div>
        </form>
    </div>
</div>

{{-- Modal Edit Jadwal QA --}}
<div id="edit-qa-schedule-modal" class="fixed inset-0 bg-slate-900/60 z-50 hidden items-center justify-center p-4">
    <div class="bg-white rounded-xl max-w-md w-full p-5 shadow-2xl border border-slate-300 space-y-3">
        <div class="flex items-center justify-between border-b border-slate-200 pb-2">
            <div>
                <h3 class="text-sm font-extrabold text-slate-900">Edit Jadwal QA</h3>
                <p id="edit-qa-schedule-title" class="text-[11px] text-slate-500 font-mono"></p>
            </div>
            <button type="button" onclick="closeEditQaScheduleModal()" class="w-7 h-7 rounded bg-slate-100 hover:bg-slate-200 font-bold">×</button>
        </div>
        <form id="edit-qa-schedule-form" method="POST" action="" class="space-y-2.5 text-xs">
            @csrf
            @method('PATCH')
            <div class="grid grid-cols-2 gap-2">
                <div>
                    <label class="block font-bold text-slate-600 mb-1">Tanggal Uji *</label>
                    <input type="date" name="test_date" required class="w-full px-2.5 py-1.5 border border-slate-300 rounded font-mono">
                </div>
                <div>
                    <label class="block font-bold text-slate-600 mb-1">Due Date</label>
                    <input type="date" name="due_date" class="w-full px-2.5 py-1.5 border border-slate-300 rounded font-mono">
                </div>
            </div>
            <div class="grid grid-cols-2 gap-2">
                <div>
                    <label class="block font-bold text-slate-600 mb-1">Line *</label>
                    <select name="line_code" required class="w-full px-2.5 py-1.5 border border-slate-300 rounded font-bold">
                        @foreach($lines as $lc)<option value="{{ $lc }}">{{ $lc }}</option>@endforeach
                    </select>
                </div>
                <div>
                    <label class="block font-bold text-slate-600 mb-1">Part ID</label>
                    <input type="text" name="part_id" class="w-full px-2.5 py-1.5 border border-slate-300 rounded font-mono">
                </div>
            </div>
            <div>
                <label class="block font-bold text-slate-600 mb-1">Nama Part / Sample</label>
                <input type="text" name="part_name" class="w-full px-2.5 py-1.5 border border-slate-300 rounded">
            </div>
            <div>
                <label class="block font-bold text-slate-600 mb-1">Catatan</label>
                <textarea name="notes" rows="2" class="w-full px-2.5 py-1.5 border border-slate-300 rounded"></textarea>
            </div>
            <p id="edit-qa-schedule-hint" class="text-[10px] text-slate-500">Pilih hari kerja Senin–Jumat (Sabtu, Minggu &amp; hari libur nasional OFF).</p>
            <div class="flex items-center justify-between pt-2 border-t border-slate-200">
                <button type="button" id="edit-qa-schedule-delete-btn" onclick="submitDeleteQaSchedule()" class="px-3 py-1.5 rounded bg-rose-50 hover:bg-rose-100 text-rose-700 border border-rose-200 font-bold text-[11px]">Hapus Jadwal</button>
                <div class="flex gap-2">
                    <button type="button" onclick="closeEditQaScheduleModal()" class="px-3 py-1.5 rounded bg-slate-100 text-slate-700 font-semibold">Batal</button>
                    <button type="submit" class="px-4 py-1.5 bg-slate-900 hover:bg-slate-800 text-white rounded font-bold">Simpan</button>
                </div>
            </div>
        </form>
        <form id="delete-qa-schedule-form" method="POST" action="" class="hidden">
            @csrf
            @method('DELETE')
        </form>
    </div>
</div>

{{-- Modal Pindah Jadwal (Reschedule) QA --}}
<div id="reschedule-qa-modal" class="fixed inset-0 bg-slate-900/60 z-50 hidden items-center justify-center p-4">
    <div class="bg-white rounded-xl max-w-md w-full p-5 shadow-2xl border border-slate-300 space-y-3">
        <div class="flex items-center justify-between border-b border-slate-200 pb-2">
            <div>
                <h3 class="text-sm font-extrabold text-slate-900">Pindahkan Jadwal QA</h3>
                <p id="reschedule-qa-title" class="text-[11px] text-slate-500 font-mono"></p>
            </div>
            <button type="button" onclick="closeRescheduleQaModal()" class="w-7 h-7 rounded bg-slate-100 hover:bg-slate-200 font-bold">×</button>
        </div>
        <form id="reschedule-qa-form" method="POST" action="" class="space-y-2.5 text-xs">
            @csrf
            <input type="hidden" id="reschedule-qa-method" name="_method" value="POST">
            <div class="grid grid-cols-2 gap-2">
                <div>
                    <label class="block font-bold text-slate-600 mb-1">Tanggal Semula</label>
                    <input type="text" id="reschedule-qa-from" readonly class="w-full px-2.5 py-1.5 bg-slate-100 border border-slate-300 rounded font-mono">
                </div>
                <div>
                    <label class="block font-bold text-slate-600 mb-1">Pindah ke Tanggal *</label>
                    <input type="date" name="to_date" required class="w-full px-2.5 py-1.5 border border-slate-300 rounded font-mono">
                </div>
            </div>
            <div>
                <label class="block font-bold text-slate-600 mb-1">Alasan Pemindahan</label>
                <input type="text" name="reason" placeholder="mis. Penyesuaian jadwal produksi / sample belum siap" class="w-full px-2.5 py-1.5 border border-slate-300 rounded">
            </div>
            <p class="text-[10px] text-slate-500">Hanya dapat dipindahkan ke hari kerja Senin–Jumat (Sabtu, Minggu &amp; libur nasional OFF) dan tidak bentrok dengan jadwal lain.</p>
            <div class="flex justify-end gap-2 pt-2 border-t border-slate-200">
                <button type="button" onclick="closeRescheduleQaModal()" class="px-3 py-1.5 rounded bg-slate-100 text-slate-700 font-semibold">Batal</button>
                <button type="submit" class="px-4 py-1.5 bg-amber-600 hover:bg-amber-700 text-white rounded font-bold">Pindahkan Jadwal</button>
            </div>
        </form>
    </div>
</div>

<script>
    function openDeleteMonthScheduleModal() {
        const modal = document.getElementById('delete-month-schedule-modal');
        if (!modal) return;
        modal.classList.remove('hidden');
        modal.classList.add('flex');
    }
    function closeDeleteMonthScheduleModal() {
        const modal = document.getElementById('delete-month-schedule-modal');
        if (!modal) return;
        modal.classList.add('hidden');
        modal.classList.remove('flex');
    }
    function openEditQaScheduleModal(data) {
        const modal = document.getElementById('edit-qa-schedule-modal');
        const form = document.getElementById('edit-qa-schedule-form');
        const delForm = document.getElementById('delete-qa-schedule-form');
        const delBtn = document.getElementById('edit-qa-schedule-delete-btn');
        if (!modal || !form) return;
        form.action = data.action;
        if (delForm) delForm.action = data.delete_action || '';
        document.getElementById('edit-qa-schedule-title').textContent = data.title || '';
        const dateInput = form.querySelector('[name=test_date]');
        dateInput.value = data.test_date || '';
        dateInput.readOnly = !!data.has_result;
        form.querySelector('[name=due_date]').value = data.due_date || '';
        form.querySelector('[name=line_code]').value = data.line_code || 'PZ6';
        form.querySelector('[name=part_id]').value = data.part_id || '';
        form.querySelector('[name=part_name]').value = data.part_name || '';
        form.querySelector('[name=notes]').value = data.notes || '';
        if (delBtn) delBtn.style.display = data.has_result ? 'none' : '';
        modal.classList.remove('hidden');
        modal.classList.add('flex');
    }
    function closeEditQaScheduleModal() {
        const modal = document.getElementById('edit-qa-schedule-modal');
        if (!modal) return;
        modal.classList.add('hidden');
        modal.classList.remove('flex');
    }
    function submitDeleteQaSchedule() {
        const delForm = document.getElementById('delete-qa-schedule-form');
        if (!delForm || !delForm.action) return;
        if (confirm('Hapus jadwal QA ini?')) {
            delForm.submit();
        }
    }
    function openRescheduleQaModal(data) {
        const modal = document.getElementById('reschedule-qa-modal');
        const form = document.getElementById('reschedule-qa-form');
        const methodInput = document.getElementById('reschedule-qa-method');
        if (!modal || !form) return;
        form.action = data.action;
        if (methodInput) methodInput.value = data.method || 'POST';
        document.getElementById('reschedule-qa-title').textContent = data.title || '';
        document.getElementById('reschedule-qa-from').value = data.from_date || '';
        form.querySelector('[name=to_date]').value = data.from_date || '';
        form.querySelector('[name=reason]').value = '';
        modal.classList.remove('hidden');
        modal.classList.add('flex');
    }
    function closeRescheduleQaModal() {
        const modal = document.getElementById('reschedule-qa-modal');
        if (!modal) return;
        modal.classList.add('hidden');
        modal.classList.remove('flex');
    }
</script>
@endif
@if(!empty($canCreateAuditMeeting))
{{-- Modal Buat Schedule Audit / Meeting Manual oleh Staf QA --}}
<div id="create-qa-audit-meeting-modal" class="fixed inset-0 bg-slate-900/60 z-50 hidden items-center justify-center p-4">
    <div class="bg-white rounded-xl max-w-lg w-full p-5 shadow-2xl border border-slate-300 space-y-3">
        <div class="flex items-center justify-between border-b border-slate-200 pb-2">
            <div>
                <h3 class="text-sm font-extrabold text-slate-900">Buat Schedule Audit / Meeting (Staf QA)</h3>
                <p class="text-[11px] text-slate-500">Dibuat manual oleh Staf QA · Diperiksa &amp; Disetujui oleh MR</p>
            </div>
            <button type="button" onclick="closeCreateQaAuditMeetingModal()" class="w-7 h-7 rounded bg-slate-100 hover:bg-slate-200 font-bold">×</button>
        </div>
        <form method="POST" action="{{ route('meetings.qa-schedule.store') }}" class="space-y-2.5 text-xs">
            @csrf
            <div class="grid grid-cols-2 gap-2">
                <div>
                    <label class="block font-bold text-slate-600 mb-1">Jenis Schedule *</label>
                    <select name="type" required class="w-full px-2.5 py-1.5 border border-slate-300 rounded font-bold">
                        @if($tab === 'audit')
                            <option value="iso_9001">Audit ISO 9001</option>
                            <option value="iso_14001">Audit ISO 14001</option>
                            <option value="audit_customer">Audit Customer</option>
                        @else
                            <option value="meeting" @selected($sub === 'internal')>Meeting Internal</option>
                            <option value="meeting_customer" @selected($sub === 'external')>Meeting Eksternal (Customer)</option>
                        @endif
                    </select>
                </div>
                <div>
                    <label class="block font-bold text-slate-600 mb-1">Tanggal Schedule *</label>
                    <input type="date" name="meeting_date" value="{{ sprintf('%04d-%02d-%02d', $year, $month, min(28, (int) now()->day)) }}" required class="w-full px-2.5 py-1.5 border border-slate-300 rounded font-mono">
                </div>
            </div>
            <div>
                <label class="block font-bold text-slate-600 mb-1">Judul Audit / Meeting *</label>
                <input type="text" name="title" required placeholder="mis. Audit Internal ISO 9001 Line PZ6 / Meeting Kualitas Bulanan" class="w-full px-2.5 py-1.5 border border-slate-300 rounded">
            </div>
            <div class="grid grid-cols-3 gap-2">
                <div>
                    <label class="block font-bold text-slate-600 mb-1">Jam Mulai</label>
                    <input type="time" name="start_time" value="09:00" class="w-full px-2.5 py-1.5 border border-slate-300 rounded font-mono">
                </div>
                <div>
                    <label class="block font-bold text-slate-600 mb-1">Jam Selesai</label>
                    <input type="time" name="end_time" value="11:00" class="w-full px-2.5 py-1.5 border border-slate-300 rounded font-mono">
                </div>
                <div>
                    <label class="block font-bold text-slate-600 mb-1">Lokasi</label>
                    <input type="text" name="location" placeholder="Ruang Meeting QA" class="w-full px-2.5 py-1.5 border border-slate-300 rounded">
                </div>
            </div>
            @php
                $qaEmployeeFlat = [];
                foreach (($qaDepartments ?? []) as $dept) {
                    foreach (($activeEmployeesByDept[$dept->id] ?? []) as $emp) {
                        $qaEmployeeFlat[] = [
                            'dept_id' => $dept->id,
                            'dept_code' => $dept->code,
                            'dept_name' => $dept->name,
                            'name' => $emp['name'],
                            'jabatan' => $emp['jabatan'],
                            'user_id' => $emp['user_id'] ?? '',
                        ];
                    }
                }
            @endphp
            <div class="grid grid-cols-2 gap-2">
                <div class="relative">
                    <label class="block font-bold text-slate-600 mb-1">Pemimpin Audit / Pimpinan Meeting *</label>
                    <input type="text" id="qa-leader-input" name="auditor_or_leader" required autocomplete="off"
                           placeholder="Ketik nama karyawan aktif..."
                           oninput="searchQaLeader(this.value)"
                           class="w-full px-2.5 py-1.5 border border-slate-300 rounded bg-white">
                    <div id="qa-leader-popup" class="hidden absolute left-0 right-0 mt-1 z-50 bg-white border border-slate-300 rounded-lg shadow-xl max-h-48 overflow-y-auto divide-y divide-slate-100"></div>
                </div>
                <div>
                    <label class="block font-bold text-slate-600 mb-1">Customer (Jika Eksternal)</label>
                    <input type="text" name="customer_name" placeholder="Opsional" class="w-full px-2.5 py-1.5 border border-slate-300 rounded">
                </div>
            </div>
            <div class="space-y-1.5">
                <div class="flex items-center justify-between gap-2">
                    <label class="block font-bold text-slate-600">
                        Peserta Audit / Meeting *
                        <span id="qa-selected-attendees-count" class="ml-1 font-mono text-[10px] text-[#4e73df]">(0 dipilih)</span>
                    </label>
                    <select id="qa-attendee-dept-filter" onchange="searchQaAttendees(document.getElementById('qa-attendee-search').value)" class="px-2 py-1 border border-slate-300 rounded text-[11px] bg-white">
                        <option value="">Semua Bagian</option>
                        @foreach($qaDepartments ?? [] as $dept)
                            @if(!empty($activeEmployeesByDept[$dept->id]))
                                <option value="{{ $dept->id }}">{{ $dept->code }} — {{ $dept->name }}</option>
                            @endif
                        @endforeach
                    </select>
                </div>
                <div class="relative">
                    <input type="text" id="qa-attendee-search" autocomplete="off"
                           placeholder="Ketik nama karyawan / bagian untuk memunculkan daftar peserta..."
                           oninput="searchQaAttendees(this.value)"
                           class="w-full px-2.5 py-1.5 border border-slate-300 rounded bg-white">
                    <div id="qa-attendee-popup" class="hidden absolute left-0 right-0 mt-1 z-50 bg-white border border-slate-300 rounded-lg shadow-xl max-h-52 overflow-y-auto divide-y divide-slate-100"></div>
                </div>
                <div id="qa-selected-attendees" class="min-h-[38px] p-2 rounded border border-slate-200 bg-slate-50 flex flex-wrap gap-1.5 items-center">
                    <span id="qa-selected-attendees-empty" class="text-[11px] text-slate-400">Belum ada peserta dipilih. Ketik nama di atas lalu klik untuk menambahkan.</span>
                </div>
            </div>
            <div>
                <label class="block font-bold text-slate-600 mb-1">Agenda / Ruang Lingkup</label>
                <textarea name="agenda" rows="2" placeholder="Pokok bahasan / klausul audit..." class="w-full px-2.5 py-1.5 border border-slate-300 rounded"></textarea>
            </div>
            <div class="flex justify-end gap-2 pt-2 border-t border-slate-200">
                <button type="button" onclick="closeCreateQaAuditMeetingModal()" class="px-3 py-1.5 rounded bg-slate-100 text-slate-700 font-semibold">Batal</button>
                <button type="submit" class="px-4 py-1.5 bg-[#4e73df] hover:bg-[#3c5fc2] text-white rounded font-bold">Simpan Schedule</button>
            </div>
        </form>
    </div>
</div>
<script>
    const qaEmployeesList = {{ \Illuminate\Support\Js::from($qaEmployeeFlat) }};
    const qaSelectedAttendeeKeys = new Set();

    function qaEscapeHtml(str) {
        return String(str ?? '')
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;');
    }

    function openCreateQaAuditMeetingModal() {
        const modal = document.getElementById('create-qa-audit-meeting-modal');
        if (!modal) return;
        modal.classList.remove('hidden');
        modal.classList.add('flex');
    }

    function closeCreateQaAuditMeetingModal() {
        const modal = document.getElementById('create-qa-audit-meeting-modal');
        if (!modal) return;
        modal.classList.add('hidden');
        modal.classList.remove('flex');
        hideQaPopups();
    }

    function hideQaPopups() {
        const lp = document.getElementById('qa-leader-popup');
        const ap = document.getElementById('qa-attendee-popup');
        if (lp) lp.classList.add('hidden');
        if (ap) ap.classList.add('hidden');
    }

    function searchQaLeader(query) {
        const popup = document.getElementById('qa-leader-popup');
        if (!popup) return;
        const q = String(query || '').trim().toLowerCase();
        if (q.length < 1) {
            popup.classList.add('hidden');
            popup.innerHTML = '';
            return;
        }
        const matches = qaEmployeesList.filter((e) => {
            const hay = `${e.name} ${e.jabatan} ${e.dept_code} ${e.dept_name}`.toLowerCase();
            return hay.includes(q);
        }).slice(0, 20);

        if (!matches.length) {
            popup.innerHTML = '<div class="px-3 py-2 text-[11px] text-slate-400">Karyawan aktif tidak ditemukan.</div>';
            popup.classList.remove('hidden');
            return;
        }

        popup.innerHTML = matches.map((e, i) => `
            <button type="button" data-idx="${i}" class="qa-leader-opt w-full text-left px-3 py-1.5 hover:bg-blue-50 flex items-center justify-between gap-2 text-[11px]">
                <span class="truncate"><strong class="text-slate-800">${qaEscapeHtml(e.name)}</strong> <span class="text-slate-500">· ${qaEscapeHtml(e.jabatan)}</span></span>
                <span class="shrink-0 px-1.5 py-0.5 rounded bg-blue-50 text-[#4e73df] font-mono font-bold text-[10px]">${qaEscapeHtml(e.dept_code)}</span>
            </button>
        `).join('');

        popup.querySelectorAll('.qa-leader-opt').forEach((btn) => {
            btn.addEventListener('click', () => {
                const emp = matches[Number(btn.getAttribute('data-idx'))];
                const input = document.getElementById('qa-leader-input');
                if (input && emp) input.value = emp.name;
                popup.classList.add('hidden');
            });
        });
        popup.classList.remove('hidden');
    }

    function searchQaAttendees(query) {
        const popup = document.getElementById('qa-attendee-popup');
        const deptFilter = document.getElementById('qa-attendee-dept-filter')?.value || '';
        if (!popup) return;
        const q = String(query || '').trim().toLowerCase();
        if (q.length < 1) {
            popup.classList.add('hidden');
            popup.innerHTML = '';
            return;
        }

        const matches = qaEmployeesList.filter((e) => {
            if (deptFilter && String(e.dept_id) !== String(deptFilter)) return false;
            const key = `${e.dept_id}|${e.name.toLowerCase()}`;
            if (qaSelectedAttendeeKeys.has(key)) return false;
            const hay = `${e.name} ${e.jabatan} ${e.dept_code} ${e.dept_name}`.toLowerCase();
            return hay.includes(q);
        }).slice(0, 25);

        if (!matches.length) {
            popup.innerHTML = '<div class="px-3 py-2 text-[11px] text-slate-400">Tidak ada karyawan aktif yang cocok / sudah dipilih.</div>';
            popup.classList.remove('hidden');
            return;
        }

        popup.innerHTML = matches.map((e, i) => `
            <button type="button" data-idx="${i}" class="qa-att-opt w-full text-left px-3 py-1.5 hover:bg-blue-50 flex items-center justify-between gap-2 text-[11px]">
                <span class="truncate"><strong class="text-slate-800">${qaEscapeHtml(e.name)}</strong> <span class="text-slate-500">· ${qaEscapeHtml(e.jabatan)}</span></span>
                <span class="shrink-0 px-1.5 py-0.5 rounded bg-blue-50 text-[#4e73df] font-mono font-bold text-[10px]">${qaEscapeHtml(e.dept_code)}</span>
            </button>
        `).join('');

        popup.querySelectorAll('.qa-att-opt').forEach((btn) => {
            btn.addEventListener('click', () => {
                const emp = matches[Number(btn.getAttribute('data-idx'))];
                if (emp) addQaAttendeeChip(emp);
                const searchEl = document.getElementById('qa-attendee-search');
                if (searchEl) {
                    searchEl.value = '';
                    searchEl.focus();
                }
                popup.classList.add('hidden');
            });
        });
        popup.classList.remove('hidden');
    }

    function addQaAttendeeChip(emp) {
        const key = `${emp.dept_id}|${emp.name.toLowerCase()}`;
        if (qaSelectedAttendeeKeys.has(key)) return;
        qaSelectedAttendeeKeys.add(key);

        const container = document.getElementById('qa-selected-attendees');
        const emptyEl = document.getElementById('qa-selected-attendees-empty');
        if (emptyEl) emptyEl.classList.add('hidden');

        const chip = document.createElement('span');
        chip.className = 'inline-flex items-center gap-1.5 px-2 py-1 rounded bg-white border border-blue-300 text-[11px] text-slate-800 shadow-2xs';
        chip.innerHTML = `
            <input type="hidden" name="attendees[]" value="${qaEscapeHtml(`${emp.dept_id}|${emp.name}|${emp.jabatan}|${emp.user_id}`)}">
            <strong>${qaEscapeHtml(emp.name)}</strong>
            <span class="px-1 py-0.5 rounded bg-blue-50 text-[#4e73df] font-mono text-[9px] font-bold">${qaEscapeHtml(emp.dept_code)}</span>
            <button type="button" class="text-rose-600 hover:text-rose-800 font-bold ml-0.5" title="Hapus peserta">×</button>
        `;
        chip.querySelector('button').addEventListener('click', () => {
            qaSelectedAttendeeKeys.delete(key);
            chip.remove();
            updateQaAttendeeCount();
        });
        container.appendChild(chip);
        updateQaAttendeeCount();
    }

    function updateQaAttendeeCount() {
        const countEl = document.getElementById('qa-selected-attendees-count');
        const emptyEl = document.getElementById('qa-selected-attendees-empty');
        if (countEl) countEl.textContent = `(${qaSelectedAttendeeKeys.size} dipilih)`;
        if (emptyEl) {
            if (qaSelectedAttendeeKeys.size === 0) {
                emptyEl.classList.remove('hidden');
            } else {
                emptyEl.classList.add('hidden');
            }
        }
    }

    document.addEventListener('click', (evt) => {
        const target = evt.target;
        if (!target.closest('#qa-leader-input') && !target.closest('#qa-leader-popup')) {
            document.getElementById('qa-leader-popup')?.classList.add('hidden');
        }
        if (!target.closest('#qa-attendee-search') && !target.closest('#qa-attendee-popup')) {
            document.getElementById('qa-attendee-popup')?.classList.add('hidden');
        }
    });
</script>
@endif
@endsection
