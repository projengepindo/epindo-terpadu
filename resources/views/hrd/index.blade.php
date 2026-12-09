@extends('layouts.erp', [
    'title' => 'HRD & Karyawan — EPINDO',
    'breadcrumbs' => [['label' => 'Operasional'], ['label' => 'HRD & Karyawan']],
])

@section('content')
<div class="space-y-4">
    {{-- Header + Filter --}}
    <div class="bg-white rounded-xl border border-[#e3e6f0] p-4 shadow-2xs space-y-3">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <div>
                <h1 class="text-lg font-extrabold text-slate-800 flex items-center gap-2">
                    <i data-lucide="users" class="w-5 h-5 text-[#4e73df]"></i>
                    <span>Modul HRD &amp; Karyawan (`epindo_master`)</span>
                </h1>
                <p class="text-xs text-slate-500 mt-0.5">
                    Dikelompokkan berdasarkan <b>Divisi › Departemen › Bagian</b>. Jumlah karyawan aktif tiap bulan disesuaikan tanggal masuk &amp; tanggal keluar/resign/pensiun.
                </p>
            </div>
        </div>

        <form method="GET" action="{{ route('hrd.index') }}" class="grid grid-cols-1 sm:grid-cols-12 gap-2.5 items-end pt-2 border-t border-[#e3e6f0] text-xs">
            <input type="hidden" name="tab" value="{{ $tab }}">
            <input type="hidden" name="emp_status" value="{{ $empStatus }}">
            @if($tab === 'attendance')
                <div class="sm:col-span-3">
                    <label class="block text-[10.5px] font-bold text-slate-500 mb-1">Tanggal Absensi</label>
                    <input type="date" name="att_date" min="2026-01-01" value="{{ $attDate }}" class="w-full px-2.5 py-1.5 border border-[#d1d3e2] rounded-lg font-mono">
                </div>
            @else
                <div class="sm:col-span-2">
                    <label class="block text-[10.5px] font-bold text-slate-500 mb-1">Bulan</label>
                    <select name="month" class="w-full px-2.5 py-1.5 border border-[#d1d3e2] rounded-lg">
                        @for($m = 1; $m <= 12; $m++)
                            <option value="{{ $m }}" @selected($month === $m)>Bulan {{ $m }}</option>
                        @endfor
                    </select>
                </div>
                <div class="sm:col-span-1">
                    <label class="block text-[10.5px] font-bold text-slate-500 mb-1">Tahun</label>
                    <select name="year" class="w-full px-2.5 py-1.5 border border-[#d1d3e2] rounded-lg">
                        @foreach([2026, 2027] as $yr)
                            <option value="{{ $yr }}" @selected($year === $yr)>{{ $yr }}</option>
                        @endforeach
                    </select>
                </div>
            @endif
            <div class="sm:col-span-3">
                <label class="block text-[10.5px] font-bold text-slate-500 mb-1">Divisi</label>
                <select name="divisi" class="w-full px-2.5 py-1.5 border border-[#d1d3e2] rounded-lg">
                    <option value="">Semua Divisi</option>
                    @foreach($divisions as $dv)
                        <option value="{{ $dv }}" @selected(strcasecmp($divFilter, $dv) === 0)>{{ $dv }}</option>
                    @endforeach
                </select>
            </div>
            <div class="sm:col-span-4">
                <label class="block text-[10.5px] font-bold text-slate-500 mb-1">Cari NIK / Nama / Bagian</label>
                <input type="text" name="q" value="{{ $search }}" placeholder="Ketik NIK, nama, atau bagian..." class="w-full px-2.5 py-1.5 border border-[#d1d3e2] rounded-lg">
            </div>
            <div class="sm:col-span-2 flex gap-1.5">
                <button type="submit" class="flex-1 px-3 py-1.5 bg-[#4e73df] hover:bg-[#3658c7] text-white rounded-lg font-bold">Tampilkan</button>
                <a href="{{ route('hrd.index', ['tab' => $tab]) }}" class="px-2.5 py-1.5 bg-slate-100 hover:bg-slate-200 text-slate-700 rounded-lg font-semibold">Reset</a>
            </div>
        </form>

        {{-- Navigation Tabs --}}
        <div class="flex flex-wrap items-center gap-1.5 pt-1 border-t border-[#e3e6f0]">
            @foreach([
                'employees' => '1. Master Karyawan & Demografi ('.$activeEmployees.')',
                'attendance' => '2. Absensi & Jadwal Shift',
                'leave-overtime' => '3. Cuti, Izin & Lembur',
                'development' => '4. Mutasi, Penilaian & Training',
            ] as $tKey => $tLbl)
                <a href="{{ route('hrd.index', ['tab' => $tKey, 'month' => $month, 'year' => $year, 'att_date' => $attDate, 'divisi' => $divFilter, 'q' => $search, 'emp_status' => $empStatus]) }}"
                    class="px-3 py-1.5 rounded-lg text-xs font-extrabold transition {{ $tab === $tKey ? 'bg-[#4e73df] text-white shadow-xs' : 'bg-slate-50 text-slate-600 border border-[#d1d3e2] hover:border-[#4e73df]' }}">
                    {{ $tLbl }}
                </a>
            @endforeach
        </div>
    </div>

    {{-- KPI Cards --}}
    <div class="grid grid-cols-2 lg:grid-cols-5 gap-3">
        <div class="bg-white rounded-xl border border-[#e3e6f0] border-l-4 border-l-[#4e73df] p-3 shadow-2xs">
            <div class="text-[10px] font-bold uppercase text-slate-500">Karyawan Aktif ({{ $month }}/{{ $year }})</div>
            <div class="text-2xl font-extrabold font-mono text-slate-800 mt-0.5">{{ number_format($activeEmployees) }}</div>
            <div class="text-[10px] text-slate-500">{{ $nonActiveEmployees }} Non Aktif · {{ $divisions->count() }} Divisi</div>
        </div>
        <div class="bg-white rounded-xl border border-[#e3e6f0] border-l-4 border-l-[#e74a3b] p-3 shadow-2xs">
            <div class="text-[10px] font-bold uppercase text-slate-500">Kontrak Habis &le; 30 Hari</div>
            <div class="text-2xl font-extrabold font-mono {{ $expiringContracts->count() > 0 ? 'text-rose-600' : 'text-emerald-600' }} mt-0.5">{{ $expiringContracts->count() }}</div>
            <div class="text-[10px] text-slate-500">Perlu Evaluasi PKWT</div>
        </div>
        <div class="bg-white rounded-xl border border-[#e3e6f0] border-l-4 border-l-[#36b9cc] p-3 shadow-2xs">
            <div class="text-[10px] font-bold uppercase text-slate-500">Cuti ({{ $month }}/{{ $year }})</div>
            <div class="text-2xl font-extrabold font-mono text-slate-800 mt-0.5">{{ number_format($cutiCountMonth) }}</div>
            <div class="text-[10px] text-slate-500">Pengajuan Cuti</div>
        </div>
        <div class="bg-white rounded-xl border border-[#e3e6f0] border-l-4 border-l-[#f6c23e] p-3 shadow-2xs">
            <div class="text-[10px] font-bold uppercase text-slate-500">Izin &amp; Sakit ({{ $month }}/{{ $year }})</div>
            <div class="text-2xl font-extrabold font-mono text-amber-600 mt-0.5">{{ number_format($izinCountMonth) }}</div>
            <div class="text-[10px] text-slate-500">Penuh &amp; Setengah Hari</div>
        </div>
        <div class="bg-white rounded-xl border border-[#e3e6f0] border-l-4 border-l-[#1cc88a] p-3 shadow-2xs">
            <div class="text-[10px] font-bold uppercase text-slate-500">Lembur / SPL ({{ $month }}/{{ $year }})</div>
            <div class="text-2xl font-extrabold font-mono text-emerald-700 mt-0.5">{{ number_format($lemburCountMonth) }}</div>
            <div class="text-[10px] text-slate-500">Surat Perintah Lembur</div>
        </div>
    </div>

    {{-- Analisa & Saran SDM --}}
    <div class="bg-amber-50/70 border border-amber-200 rounded-xl p-3 space-y-1">
        <div class="text-xs font-extrabold text-amber-900 flex items-center gap-1.5">
            <i data-lucide="sparkles" class="w-3.5 h-3.5 text-amber-600"></i>
            Analisa &amp; Saran SDM (HRD)
        </div>
        <ul class="list-disc pl-5 text-xs text-amber-900/90 space-y-0.5">
            @foreach($analysis as $item)
                <li>{{ $item }}</li>
            @endforeach
        </ul>
    </div>

    {{-- TAB 1: MASTER KARYAWAN, TREN HEADCOUNT BULANAN & DEMOGRAFI UMUR / MASA KERJA --}}
    @if($tab === 'employees')
        {{-- 3 Grafik SDM: Tren Jumlah Karyawan Bulanan, Demografi Umur, Demografi Masa Kerja --}}
        <div class="grid grid-cols-1 lg:grid-cols-3 gap-4">
            <div class="bg-white rounded-xl border border-[#e3e6f0] p-4 shadow-2xs space-y-2">
                <div class="text-xs font-extrabold text-[#4e73df]">Jumlah Karyawan Aktif per Bulan ({{ $year }})</div>
                <div class="text-[10.5px] text-slate-500">Disesuaikan tanggal masuk baru (+) &amp; tanggal resign/pensiun (-)</div>
                <div class="h-[190px] relative"><canvas id="hrd-headcount-chart"></canvas></div>
            </div>
            <div class="bg-white rounded-xl border border-[#e3e6f0] p-4 shadow-2xs space-y-2">
                <div class="text-xs font-extrabold text-[#4e73df]">Demografi Umur Karyawan Aktif</div>
                <div class="text-[10.5px] text-slate-500">Distribusi usia (range 5 tahun) per akhir bulan {{ $month }}/{{ $year }}</div>
                <div class="h-[190px] relative"><canvas id="hrd-age-chart"></canvas></div>
            </div>
            <div class="bg-white rounded-xl border border-[#e3e6f0] p-4 shadow-2xs space-y-2">
                <div class="text-xs font-extrabold text-[#4e73df]">Demografi Masa Kerja Karyawan Aktif</div>
                <div class="text-[10.5px] text-slate-500">Lama bekerja dihitung sejak tanggal bergabung</div>
                <div class="h-[190px] relative"><canvas id="hrd-tenure-chart"></canvas></div>
            </div>
        </div>

        <div class="bg-white rounded-xl border border-[#e3e6f0] shadow-2xs overflow-hidden">
            <div class="px-4 py-3 border-b border-[#e3e6f0] flex flex-wrap items-center justify-between gap-2">
                <div class="flex items-center gap-2">
                    <a href="{{ route('hrd.index', ['tab' => 'employees', 'emp_status' => 'active', 'month' => $month, 'year' => $year, 'divisi' => $divFilter, 'q' => $search]) }}"
                        class="px-4 py-1.5 rounded-full text-xs font-extrabold transition {{ $empStatus === 'active' ? 'bg-[#1d4ed8] text-white shadow-xs' : 'bg-slate-100 text-slate-600 hover:bg-slate-200' }}">
                        Aktif ({{ $activeEmployees }})
                    </a>
                    <a href="{{ route('hrd.index', ['tab' => 'employees', 'emp_status' => 'inactive', 'month' => $month, 'year' => $year, 'divisi' => $divFilter, 'q' => $search]) }}"
                        class="px-4 py-1.5 rounded-full text-xs font-extrabold transition {{ $empStatus === 'inactive' ? 'bg-slate-700 text-white shadow-xs' : 'bg-slate-100 text-slate-600 hover:bg-slate-200' }}">
                        Non Aktif ({{ $nonActiveEmployees }})
                    </a>
                </div>
                <span class="text-xs font-bold text-slate-500">Dikelompokkan: Divisi › Departemen › Bagian ({{ $employeesGrouped->flatten(1)->count() }} Orang)</span>
            </div>
            <div class="overflow-x-auto max-h-[560px]">
                <table class="w-full text-left border-collapse text-xs">
                    <thead class="sticky top-0 bg-[#f8f9fc] z-10">
                        <tr class="text-slate-600 font-bold border-b border-[#e3e6f0]">
                            <th class="py-2 px-3">NIK</th>
                            <th class="py-2 px-3">Nama Lengkap</th>
                            <th class="py-2 px-3">Jabatan / Posisi</th>
                            <th class="py-2 px-3">Bergabung</th>
                            <th class="py-2 px-3">Status / Kontrak</th>
                            <th class="py-2 px-3 text-right">Cuti (Pakai / Sisa)</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($employeesGrouped as $orgKey => $grp)
                            <tr class="bg-blue-50/80 border-y border-blue-200">
                                <td colspan="6" class="py-1.5 px-3 font-extrabold text-[#4e73df] text-[11.5px]">
                                    {{ $orgKey }} <span class="ml-2 px-2 py-0.5 rounded-full bg-white text-slate-700 font-mono text-[10px]">{{ $grp->count() }} Orang</span>
                                </td>
                            </tr>
                            @foreach($grp as $emp)
                                <tr class="border-b border-[#e3e6f0] hover:bg-slate-50/70">
                                    <td class="py-1.5 px-3 font-mono font-bold text-[#4e73df]">{{ $emp->nik }}</td>
                                    <td class="py-1.5 px-3">
                                        <div class="font-bold text-slate-800">{{ $emp->nama }}</div>
                                        <div class="text-[10px] text-slate-400">{{ $emp->no_hp ?: '-' }}</div>
                                    </td>
                                    <td class="py-1.5 px-3">
                                        <div>{{ $emp->jabatan ?: '-' }}</div>
                                        <div class="text-[10px] text-slate-400">{{ $emp->posisi ?: '-' }}</div>
                                    </td>
                                    <td class="py-1.5 px-3 font-mono text-slate-600">{{ $emp->waktu_bergabung ?: '-' }}</td>
                                    <td class="py-1.5 px-3">
                                        <span class="px-2 py-0.5 rounded bg-blue-50 text-[#4e73df] font-bold text-[10px]">{{ $emp->status ?: '-' }}</span>
                                        <span class="ml-1 px-1.5 py-0.5 rounded text-[9.5px] font-bold {{ strtoupper(trim((string) ($emp->keterangan ?? ''))) === 'AKTIF' ? 'bg-emerald-100 text-emerald-700' : 'bg-rose-100 text-rose-700' }}">
                                            {{ $emp->keterangan ?: 'NON AKTIF' }}
                                        </span>
                                        @if($emp->tgl_berakhir_kontrak)
                                            <div class="text-[10px] font-mono text-slate-500 mt-0.5">Habis: {{ $emp->tgl_berakhir_kontrak }}</div>
                                        @endif
                                    </td>
                                    <td class="py-1.5 px-3 text-right font-mono">
                                        <span class="text-slate-500">{{ $emp->cuti_terpakai ?? 0 }}</span> /
                                        <b class="text-emerald-700">{{ $emp->cuti_sisa ?? 0 }}</b>
                                    </td>
                                </tr>
                            @endforeach
                        @empty
                            <tr><td colspan="6" class="py-8 text-center text-slate-400">Tidak ada data karyawan ditemukan.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>

        <script>
            document.addEventListener('DOMContentLoaded', () => {
                if (typeof Chart === 'undefined') return;
                const hc = @json($monthlyHeadcount);
                const c1 = document.getElementById('hrd-headcount-chart');
                if (c1) {
                    new Chart(c1.getContext('2d'), {
                        type: 'bar',
                        data: {
                            labels: hc.map(r => r.label),
                            datasets: [
                                { type: 'line', label: 'Aktif', data: hc.map(r => r.active), borderColor: '#4e73df', borderWidth: 2.5, pointRadius: 3, tension: 0.2, yAxisID: 'y' },
                                { label: 'Masuk (+)', data: hc.map(r => r.joined), backgroundColor: '#1cc88a', yAxisID: 'y1' },
                                { label: 'Keluar (-)', data: hc.map(r => r.left), backgroundColor: '#e74a3b', yAxisID: 'y1' }
                            ]
                        },
                        options: {
                            responsive: true, maintainAspectRatio: false,
                            plugins: { legend: { position: 'bottom', labels: { boxWidth: 10, font: { size: 10 } } } },
                            scales: {
                                y: { position: 'left', beginAtZero: false, title: { display: true, text: 'Aktif', font: { size: 9 } } },
                                y1: { position: 'right', beginAtZero: true, grid: { drawOnChartArea: false }, title: { display: true, text: '+/-', font: { size: 9 } } }
                            }
                        }
                    });
                }

                const age = @json($ageDemographics);
                const c2 = document.getElementById('hrd-age-chart');
                if (c2) {
                    new Chart(c2.getContext('2d'), {
                        type: 'bar',
                        data: {
                            labels: age.map(r => r.label),
                            datasets: [{ label: 'Karyawan', data: age.map(r => r.count), backgroundColor: ['#94a3b8', '#36b9cc', '#0ea5e9', '#4e73df', '#6366f1', '#1cc88a', '#10b981', '#f6c23e', '#f97316', '#e74a3b'], borderRadius: 4 }]
                        },
                        options: { responsive: true, maintainAspectRatio: false, plugins: { legend: { display: false } }, scales: { x: { ticks: { font: { size: 9 } } }, y: { beginAtZero: true } } }
                    });
                }

                const ten = @json($tenureDemographics);
                const c3 = document.getElementById('hrd-tenure-chart');
                if (c3) {
                    new Chart(c3.getContext('2d'), {
                        type: 'bar',
                        data: {
                            labels: ten.map(r => r.label),
                            datasets: [{ label: 'Karyawan', data: ten.map(r => r.count), backgroundColor: ['#94a3b8', '#36b9cc', '#4e73df', '#1cc88a', '#0f766e'], borderRadius: 4 }]
                        },
                        options: { responsive: true, maintainAspectRatio: false, plugins: { legend: { display: false } }, scales: { y: { beginAtZero: true } } }
                    });
                }
            });
        </script>

    {{-- TAB 2: ABSENSI & JADWAL SHIFT (DIKELOMPOKKAN DIVISI › DEPARTEMEN › BAGIAN) --}}
    @elseif($tab === 'attendance')
        <div class="bg-white rounded-xl border border-[#e3e6f0] shadow-2xs overflow-hidden">
            <div class="px-4 py-3 border-b border-[#e3e6f0]">
                <h2 class="text-sm font-extrabold text-slate-800">Absensi &amp; Jadwal Shift (`item_schedule_karyawan`) — {{ $attDate }} (Dikelompokkan Divisi › Departemen › Bagian)</h2>
            </div>
            <div class="overflow-x-auto max-h-[560px]">
                <table class="w-full text-left border-collapse text-xs">
                    <thead class="sticky top-0 bg-[#f8f9fc]">
                        <tr class="text-slate-600 font-bold border-b border-[#e3e6f0]">
                            <th class="py-2 px-3">NIK / Nama</th>
                            <th class="py-2 px-3">Jabatan</th>
                            <th class="py-2 px-3 text-center">Jadwal Shift</th>
                            <th class="py-2 px-3 text-center">Absen Masuk</th>
                            <th class="py-2 px-3 text-center">Absen Keluar</th>
                            <th class="py-2 px-3">Keterangan</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($attendanceGrouped as $orgKey => $grp)
                            <tr class="bg-blue-50/80 border-y border-blue-200">
                                <td colspan="6" class="py-1.5 px-3 font-extrabold text-[#4e73df] text-[11.5px]">
                                    {{ $orgKey }} <span class="ml-2 px-2 py-0.5 rounded-full bg-white text-slate-700 font-mono text-[10px]">{{ $grp->count() }} Orang</span>
                                </td>
                            </tr>
                            @foreach($grp as $ar)
                                <tr class="border-b border-[#e3e6f0]">
                                    <td class="py-1.5 px-3"><div class="font-bold text-slate-800">{{ $ar->nama }}</div><div class="font-mono text-[10px] text-[#4e73df]">{{ $ar->nik }}</div></td>
                                    <td class="py-1.5 px-3 text-slate-500">{{ $ar->jabatan ?: '-' }}</td>
                                    <td class="py-1.5 px-3 text-center font-mono">{{ $ar->jam_mulai }} – {{ $ar->jam_selesai }}</td>
                                    <td class="py-1.5 px-3 text-center font-mono font-bold {{ $ar->absen_masuk ? 'text-emerald-700' : 'text-rose-500' }}">{{ $ar->absen_masuk ?: '-' }}</td>
                                    <td class="py-1.5 px-3 text-center font-mono font-bold {{ $ar->absen_keluar ? 'text-emerald-700' : 'text-slate-400' }}">{{ $ar->absen_keluar ?: '-' }}</td>
                                    <td class="py-1.5 px-3">{{ $ar->keterangan ?: '-' }}</td>
                                </tr>
                            @endforeach
                        @empty
                            <tr><td colspan="6" class="py-8 text-center text-slate-400">Tidak ada data jadwal/absensi pada tanggal {{ $attDate }}.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>

    {{-- TAB 3: CUTI, IZIN & LEMBUR (DIKELOMPOKKAN DIVISI › DEPARTEMEN › BAGIAN) --}}
    @elseif($tab === 'leave-overtime')
        <div class="space-y-4">
            <div class="grid grid-cols-1 xl:grid-cols-2 gap-4">
                <div class="bg-white rounded-xl border border-[#e3e6f0] shadow-2xs overflow-hidden">
                    <div class="px-4 py-3 border-b border-[#e3e6f0]">
                        <h2 class="text-sm font-extrabold text-slate-800">Pemakaian Cuti (`pemakaian_cuti`) — {{ $month }}/{{ $year }}</h2>
                    </div>
                    <div class="overflow-x-auto max-h-80">
                        <table class="w-full text-left border-collapse text-xs">
                            <thead class="sticky top-0 bg-[#f8f9fc]">
                                <tr class="text-slate-600 font-bold border-b border-[#e3e6f0]"><th class="py-2 px-3">Karyawan</th><th class="py-2 px-3">Tanggal</th><th class="py-2 px-3">Jenis / Jml</th><th class="py-2 px-3">Keterangan</th></tr>
                            </thead>
                            <tbody>
                                @forelse($cutiGrouped as $orgKey => $grp)
                                    <tr class="bg-blue-50/80 border-y border-blue-200"><td colspan="4" class="py-1 px-3 font-extrabold text-[#4e73df] text-[10.5px]">{{ $orgKey }} ({{ $grp->count() }})</td></tr>
                                    @foreach($grp as $cr)
                                        <tr class="border-b border-[#e3e6f0]"><td class="py-1.5 px-3 font-bold">{{ $cr->nama }} <span class="text-[10px] font-mono text-slate-400">{{ $cr->nik }}</span></td><td class="py-1.5 px-3 font-mono">{{ $cr->tgl_mulai }} s/d {{ $cr->tgl_selesai }}</td><td class="py-1.5 px-3">{{ $cr->jenis_cuti }} (<b>{{ $cr->jml_cuti }} hr</b>)</td><td class="py-1.5 px-3 text-slate-600">{{ $cr->keterangan ?: '-' }}</td></tr>
                                    @endforeach
                                @empty
                                    <tr><td colspan="4" class="py-6 text-center text-slate-400">Tidak ada pemakaian cuti bulan ini.</td></tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </div>

                <div class="bg-white rounded-xl border border-[#e3e6f0] shadow-2xs overflow-hidden">
                    <div class="px-4 py-3 border-b border-[#e3e6f0]">
                        <h2 class="text-sm font-extrabold text-slate-800">Izin Setengah Hari (`izin_setengah_hari`) — {{ $month }}/{{ $year }}</h2>
                    </div>
                    <div class="overflow-x-auto max-h-80">
                        <table class="w-full text-left border-collapse text-xs">
                            <thead class="sticky top-0 bg-[#f8f9fc]">
                                <tr class="text-slate-600 font-bold border-b border-[#e3e6f0]"><th class="py-2 px-3">Karyawan</th><th class="py-2 px-3">Tanggal / Jam</th><th class="py-2 px-3">Jenis</th><th class="py-2 px-3">Keterangan</th></tr>
                            </thead>
                            <tbody>
                                @forelse($izinGrouped as $orgKey => $grp)
                                    <tr class="bg-blue-50/80 border-y border-blue-200"><td colspan="4" class="py-1 px-3 font-extrabold text-[#4e73df] text-[10.5px]">{{ $orgKey }} ({{ $grp->count() }})</td></tr>
                                    @foreach($grp as $ir)
                                        <tr class="border-b border-[#e3e6f0]"><td class="py-1.5 px-3 font-bold">{{ $ir->nama }}</td><td class="py-1.5 px-3 font-mono">{{ $ir->tanggal }} ({{ $ir->jam_keluar }}–{{ $ir->jam_kembali }})</td><td class="py-1.5 px-3">{{ $ir->jenis_izin ?: '-' }}</td><td class="py-1.5 px-3 text-slate-600">{{ $ir->keterangan ?: '-' }}</td></tr>
                                    @endforeach
                                @empty
                                    <tr><td colspan="4" class="py-6 text-center text-slate-400">Tidak ada izin bulan ini.</td></tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

            <div class="bg-white rounded-xl border border-[#e3e6f0] shadow-2xs overflow-hidden">
                <div class="px-4 py-3 border-b border-[#e3e6f0]">
                    <h2 class="text-sm font-extrabold text-slate-800">Rekap Lembur Karyawan (`lembur_karyawan`) — {{ $month }}/{{ $year }}</h2>
                </div>
                <div class="overflow-x-auto max-h-80">
                    <table class="w-full text-left border-collapse text-xs">
                        <thead class="sticky top-0 bg-[#f8f9fc]">
                            <tr class="text-slate-600 font-bold border-b border-[#e3e6f0]"><th class="py-2 px-3">Karyawan</th><th class="py-2 px-3">Tanggal</th><th class="py-2 px-3 text-right">Jam Lembur (Awal / Akhir / Non-Sched)</th><th class="py-2 px-3">Keterangan</th></tr>
                        </thead>
                        <tbody>
                            @forelse($lemburGrouped as $orgKey => $grp)
                                <tr class="bg-blue-50/80 border-y border-blue-200"><td colspan="4" class="py-1 px-3 font-extrabold text-[#4e73df] text-[10.5px]">{{ $orgKey }} ({{ $grp->count() }})</td></tr>
                                @foreach($grp as $lr)
                                    <tr class="border-b border-[#e3e6f0]"><td class="py-1.5 px-3 font-bold">{{ $lr->nama }} <span class="font-mono text-[10px] text-slate-400">{{ $lr->nik }}</span></td><td class="py-1.5 px-3 font-mono">{{ $lr->tgl_mulai }}</td><td class="py-1.5 px-3 text-right font-mono font-bold text-[#4e73df]">{{ $lr->jam_lembur_awal ?: 0 }}j / {{ $lr->jam_lembur_akhir ?: 0 }}j / {{ $lr->jam_lembur_non_schedule ?: 0 }}j</td><td class="py-1.5 px-3 text-slate-600">{{ $lr->keterangan ?: '-' }}</td></tr>
                                @endforeach
                            @empty
                                <tr><td colspan="4" class="py-6 text-center text-slate-400">Tidak ada data lembur bulan ini.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

    {{-- TAB 4: MUTASI, PENILAIAN & TRAINING (DIKELOMPOKKAN DIVISI › DEPARTEMEN › BAGIAN) --}}
    @else
        <div class="space-y-4">
            <div class="bg-white rounded-xl border border-[#e3e6f0] shadow-2xs overflow-hidden">
                <div class="px-4 py-3 border-b border-[#e3e6f0]">
                    <h2 class="text-sm font-extrabold text-slate-800">Mutasi, Demosi &amp; Promosi (`mutasi_demosi_promosi`)</h2>
                </div>
                <table class="w-full text-left border-collapse text-xs">
                    <thead>
                        <tr class="bg-[#f8f9fc] text-slate-600 font-bold border-b border-[#e3e6f0]"><th class="py-2 px-3">Nomor / Tgl Mulai</th><th class="py-2 px-3">Karyawan</th><th class="py-2 px-3">Hal</th><th class="py-2 px-3">Posisi Lama → Baru</th><th class="py-2 px-3">Alasan</th></tr>
                    </thead>
                    <tbody>
                        @forelse($mutasiGrouped as $orgKey => $grp)
                            <tr class="bg-blue-50/80 border-y border-blue-200"><td colspan="5" class="py-1 px-3 font-extrabold text-[#4e73df] text-[10.5px]">{{ $orgKey }} ({{ $grp->count() }})</td></tr>
                            @foreach($grp as $mr)
                                <tr class="border-b border-[#e3e6f0]"><td class="py-1.5 px-3 font-mono"><b>{{ $mr->nomor }}</b><div class="text-[10px] text-slate-400">{{ $mr->tgl_mulai }}</div></td><td class="py-1.5 px-3 font-bold">{{ $mr->nama }} <span class="font-mono text-[10px] text-slate-400">{{ $mr->nik }}</span></td><td class="py-1.5 px-3">{{ $mr->hal }}</td><td class="py-1.5 px-3">{{ $mr->jabatan_lama }} ({{ $mr->divisi_lama }}) → <b class="text-[#4e73df]">{{ $mr->jabatan_baru }} ({{ $mr->divisi_baru }})</b></td><td class="py-1.5 px-3 text-slate-600">{{ $mr->alasan ?: '-' }}</td></tr>
                            @endforeach
                        @empty
                            <tr><td colspan="5" class="py-6 text-center text-slate-400">Tidak ada data mutasi.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            <div class="grid grid-cols-1 xl:grid-cols-2 gap-4">
                <div class="bg-white rounded-xl border border-[#e3e6f0] shadow-2xs overflow-hidden">
                    <div class="px-4 py-3 border-b border-[#e3e6f0]"><h3 class="text-sm font-extrabold text-slate-800">Penilaian Karyawan (`penilaian_karyawan`)</h3></div>
                    <table class="w-full text-left border-collapse text-xs">
                        <thead><tr class="bg-[#f8f9fc] text-slate-600 font-bold border-b border-[#e3e6f0]"><th class="py-2 px-3">Karyawan</th><th class="py-2 px-3">Periode</th><th class="py-2 px-3 text-right">Nilai</th></tr></thead>
                        <tbody>
                            @forelse($penilaianGrouped as $orgKey => $grp)
                                <tr class="bg-blue-50/80 border-y border-blue-200"><td colspan="3" class="py-1 px-3 font-extrabold text-[#4e73df] text-[10.5px]">{{ $orgKey }} ({{ $grp->count() }})</td></tr>
                                @foreach($grp as $pr)
                                    <tr class="border-b border-[#e3e6f0]"><td class="py-1.5 px-3 font-bold">{{ $pr->nama }}</td><td class="py-1.5 px-3">{{ $pr->periode }}</td><td class="py-1.5 px-3 text-right font-mono font-bold">{{ $pr->nilai_huruf }} ({{ $pr->nilai_angka }})</td></tr>
                                @endforeach
                            @empty
                                <tr><td colspan="3" class="py-6 text-center text-slate-400">Belum ada data penilaian.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>

                <div class="bg-white rounded-xl border border-[#e3e6f0] shadow-2xs overflow-hidden">
                    <div class="px-4 py-3 border-b border-[#e3e6f0]"><h3 class="text-sm font-extrabold text-slate-800">Training Karyawan (`training_karyawan`)</h3></div>
                    <table class="w-full text-left border-collapse text-xs">
                        <thead><tr class="bg-[#f8f9fc] text-slate-600 font-bold border-b border-[#e3e6f0]"><th class="py-2 px-3">Karyawan</th><th class="py-2 px-3">Periode</th><th class="py-2 px-3">Jenis Training</th></tr></thead>
                        <tbody>
                            @forelse($trainingGrouped as $orgKey => $grp)
                                <tr class="bg-blue-50/80 border-y border-blue-200"><td colspan="3" class="py-1 px-3 font-extrabold text-[#4e73df] text-[10.5px]">{{ $orgKey }} ({{ $grp->count() }})</td></tr>
                                @foreach($grp as $tr)
                                    <tr class="border-b border-[#e3e6f0]"><td class="py-1.5 px-3 font-bold">{{ $tr->nama }}</td><td class="py-1.5 px-3">{{ $tr->periode }}</td><td class="py-1.5 px-3 font-semibold">{{ $tr->jenis }}</td></tr>
                                @endforeach
                            @empty
                                <tr><td colspan="3" class="py-6 text-center text-slate-400">Belum ada data training.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    @endif
</div>
@endsection
