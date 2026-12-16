@php
    $veh = $gaDashboard['vehicles'];
    $pajak = $gaDashboard['pajak_summary'];
    $kir = $gaDashboard['kir_summary'];
    $mtc = $gaDashboard['mtc_summary'];
    $ops = $gaDashboard['ops_summary'];
    $spp = $gaDashboard['spp_summary'];
    $sppRows = $gaDashboard['spp_rows'];
    $mtcRows = $gaDashboard['mtc_rows'];
    $insights = $gaDashboard['insights'];

    $badgeClass = fn (string $st) => match ($st) {
        'overdue' => 'bg-rose-100 text-rose-700 border border-rose-200',
        'soon' => 'bg-amber-100 text-amber-800 border border-amber-200',
        'ok' => 'bg-emerald-100 text-emerald-700 border border-emerald-200',
        default => 'bg-slate-100 text-slate-500 border border-slate-200',
    };

    $insightClass = fn (string $lvl) => match ($lvl) {
        'danger' => 'border-rose-200 bg-rose-50 text-rose-900',
        'warning' => 'border-amber-200 bg-amber-50 text-amber-900',
        'success' => 'border-emerald-200 bg-emerald-50 text-emerald-900',
        default => 'border-blue-200 bg-blue-50 text-blue-900',
    };
@endphp

<div class="space-y-6">
    {{-- Section Header --}}
    <div class="flex flex-wrap items-center justify-between gap-3 border-t-2 border-indigo-100 pt-5">
        <div>
            <h3 class="text-base font-extrabold text-slate-800">Dashboard Operasional GA, Armada &amp; Keterlambatan SPP GA</h3>
            <p class="text-xs text-slate-500">
                Monitoring live dari <span class="font-mono font-semibold">project_epindo</span> (Armada, STNK/KIR, Servis Kendaraan, Rute/BBM, Budget GA) &amp; SLA SPP ditujukan ke GA · Acuan: <b>{{ $gaDashboard['today'] }}</b>
            </p>
        </div>
        <a href="{{ route('surat-perintaan-perbaikan.create') }}"
           class="inline-flex items-center gap-1.5 rounded-lg bg-indigo-600 px-3.5 py-2 text-xs font-bold text-white shadow-xs hover:bg-indigo-700 transition">
            + Buat SPP ke GA
        </a>
    </div>

    {{-- 1. Analisa & Rekomendasi Otomatis --}}
    <div class="rounded-xl border border-slate-200 bg-white p-4 shadow-xs space-y-3">
        <div class="flex items-center justify-between">
            <h4 class="text-xs font-extrabold uppercase tracking-wider text-indigo-700">Analisa &amp; Rekomendasi Otomatis GA / HSE</h4>
            <span class="text-[11px] text-slate-400">{{ count($insights) }} temuan analisa</span>
        </div>
        <div class="grid grid-cols-1 gap-3 md:grid-cols-2">
            @foreach($insights as $ins)
                <div class="rounded-lg border p-3 text-xs {{ $insightClass($ins['level']) }}">
                    <div class="font-extrabold">{{ $ins['title'] }}</div>
                    <p class="mt-1 leading-relaxed opacity-90">{{ $ins['text'] }}</p>
                </div>
            @endforeach
        </div>
    </div>

    {{-- 2. Summary Cards GA & SPP GA --}}
    <div class="grid grid-cols-2 gap-3 lg:grid-cols-5">
        <div class="rounded-xl border border-slate-200 bg-white p-4 shadow-xs">
            <p class="text-[11px] font-semibold uppercase text-slate-400">Armada Kendaraan</p>
            <p class="mt-1 text-2xl font-extrabold text-slate-800">{{ count($veh) }} <span class="text-xs font-semibold text-slate-500">unit</span></p>
            <p class="text-[11px] text-rose-600 font-semibold mt-0.5">STNK Lewat: {{ $pajak['overdue'] }} · KIR Lewat: {{ $kir['overdue'] }}</p>
        </div>
        <div class="rounded-xl border border-slate-200 bg-white p-4 shadow-xs">
            <p class="text-[11px] font-semibold uppercase text-slate-400">Servis Kendaraan</p>
            <p class="mt-1 text-2xl font-extrabold text-indigo-600">{{ $mtc['done'] }}/{{ $mtc['total'] }}</p>
            <p class="text-[11px] text-slate-500 mt-0.5">Realisasi Rp {{ number_format($mtc['actual_cost'] / 1000000, 1, ',', '.') }} jt</p>
        </div>
        <div class="rounded-xl border border-slate-200 bg-white p-4 shadow-xs">
            <p class="text-[11px] font-semibold uppercase text-slate-400">Rute &amp; BBM</p>
            <p class="mt-1 text-2xl font-extrabold text-sky-600">{{ number_format($ops['rute_count'], 0, ',', '.') }}</p>
            <p class="text-[11px] text-slate-500 mt-0.5">{{ number_format($ops['multi_drop_count'], 0, ',', '.') }} multi-drop · {{ $ops['bbm_liters'] }} L BBM</p>
        </div>
        <div class="rounded-xl border border-slate-200 bg-white p-4 shadow-xs">
            <p class="text-[11px] font-semibold uppercase text-slate-400">Budget GA {{ $gaDashboard['year'] }}</p>
            <p class="mt-1 text-2xl font-extrabold text-emerald-700">Rp {{ number_format($ops['budget_ga_total'] / 1000000, 1, ',', '.') }} jt</p>
            <p class="text-[11px] text-slate-500 mt-0.5">{{ $ops['budget_ga_count'] }} pengajuan · {{ $ops['ga_headcount'] }} MP GA/Sec</p>
        </div>
        <div class="rounded-xl border border-slate-200 bg-white p-4 shadow-xs">
            <p class="text-[11px] font-semibold uppercase text-slate-400">SLA SPP ke GA</p>
            <p class="mt-1 text-2xl font-extrabold {{ $spp['open_overdue'] > 0 ? 'text-rose-600' : 'text-emerald-700' }}">{{ number_format($spp['sla_pct'], 1, ',', '.') }}%</p>
            <p class="text-[11px] text-slate-500 mt-0.5">Total: {{ $spp['total'] }} · Overdue: <b class="text-rose-600">{{ $spp['open_overdue'] }}</b></p>
        </div>
    </div>

    {{-- 3. Dua Grafik: Status Armada & Servis + Tren Keterlambatan SPP GA --}}
    <div class="grid grid-cols-1 gap-4 lg:grid-cols-2">
        <div class="rounded-xl border border-slate-200 bg-white p-4 shadow-xs space-y-2">
            <div class="flex items-center justify-between">
                <h4 class="text-xs font-extrabold text-slate-800">Status Legalitas Armada (Pajak STNK &amp; Uji KIR)</h4>
                <span class="text-[10.5px] text-slate-400">Aktif vs H-30 vs Lewat Jatuh Tempo</span>
            </div>
            <div class="relative h-[220px]"><canvas id="ga-fleet-compliance-chart"></canvas></div>
        </div>

        <div class="rounded-xl border border-slate-200 bg-white p-4 shadow-xs space-y-2">
            <div class="flex items-center justify-between">
                <h4 class="text-xs font-extrabold text-slate-800">Dashboard Keterlambatan SPP ke GA (6 Bulan Terakhir)</h4>
                <span class="text-[10.5px] text-slate-400">On-Time vs Terlambat (Overdue)</span>
            </div>
            <div class="relative h-[220px]"><canvas id="ga-spp-delay-chart"></canvas></div>
        </div>
    </div>

    {{-- 4. Tabel Keterlambatan SPP Ditujukan ke GA --}}
    <div class="rounded-xl border border-slate-200 bg-white shadow-xs overflow-hidden">
        <div class="flex flex-wrap items-center justify-between gap-2 border-b border-slate-200 px-4 py-3">
            <div>
                <h4 class="text-sm font-bold text-slate-800">Daftar &amp; Keterlambatan SPP Ditujukan ke GA ({{ $spp['total'] }})</h4>
                <p class="text-[11px] text-slate-500">
                    Selesai On-Time: <b>{{ $spp['completed_ontime'] }}</b> · Selesai Terlambat: <b>{{ $spp['completed_late'] }}</b> · Open On-Track: <b>{{ $spp['open_ontrack'] }}</b> · Open Overdue: <b class="text-rose-600">{{ $spp['open_overdue'] }}</b>
                    @if($spp['avg_delay_days'] > 0) · Rata-rata telat: <b>{{ $spp['avg_delay_days'] }} hari</b> @endif
                </p>
            </div>
            <a href="{{ route('surat-perintaan-perbaikan.index') }}" class="text-xs font-semibold text-indigo-600 hover:underline">Lihat Register SPP &rarr;</a>
        </div>
        <div class="overflow-x-auto max-h-[340px]">
            <table class="w-full text-left text-xs">
                <thead class="sticky top-0 bg-slate-50 text-slate-600 border-b border-slate-200">
                    <tr>
                        <th class="px-3 py-2.5">Nomor SPP</th>
                        <th class="px-3 py-2.5">Tgl Request</th>
                        <th class="px-3 py-2.5">Dari Line</th>
                        <th class="px-3 py-2.5">Alat / Pekerjaan</th>
                        <th class="px-3 py-2.5">Kesanggupan</th>
                        <th class="px-3 py-2.5">Status</th>
                        <th class="px-3 py-2.5 text-center">SLA / Keterlambatan</th>
                        <th class="px-3 py-2.5 text-center">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse($sppRows as $sr)
                        <tr class="hover:bg-slate-50">
                            <td class="px-3 py-2 font-mono font-bold text-indigo-600">{{ $sr['nomor'] }}</td>
                            <td class="px-3 py-2 font-mono text-slate-600">{{ $sr['tanggal_request'] }}</td>
                            <td class="px-3 py-2 font-bold text-slate-700">{{ $sr['dari_line'] }}</td>
                            <td class="px-3 py-2">
                                <div class="font-semibold text-slate-800">{{ $sr['nama_alat'] }}</div>
                                <div class="text-[10.5px] text-slate-500 truncate max-w-xs">{{ $sr['detail'] }}</div>
                            </td>
                            <td class="px-3 py-2 font-mono text-slate-600">{{ $sr['commitment_date'] }}</td>
                            <td class="px-3 py-2 text-slate-700">{{ $sr['status'] }}</td>
                            <td class="px-3 py-2 text-center">
                                <span class="inline-block rounded-full px-2 py-0.5 text-[10px] font-bold
                                    {{ $sr['sla_color'] === 'rose' ? 'bg-rose-100 text-rose-700' : ($sr['sla_color'] === 'amber' ? 'bg-amber-100 text-amber-800' : ($sr['sla_color'] === 'emerald' ? 'bg-emerald-100 text-emerald-700' : 'bg-sky-100 text-sky-700')) }}">
                                    {{ $sr['sla_state'] }}@if($sr['delay_days'] > 0) (+{{ $sr['delay_days'] }} hr)@endif
                                </span>
                            </td>
                            <td class="px-3 py-2 text-center">
                                <a href="{{ route('surat-perintaan-perbaikan.edit', $sr['id']) }}" class="text-indigo-600 font-semibold hover:underline">Detail</a>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="8" class="px-4 py-6 text-center text-slate-400">
                                Belum ada SPP yang ditujukan ke bagian <b>GA</b>. Klik <b>+ Buat SPP ke GA</b> di kanan atas untuk mencatat SPP fasilitas/armada.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    {{-- 5. Tabel Monitoring Armada Kendaraan (STNK & KIR) --}}
    <div class="rounded-xl border border-slate-200 bg-white shadow-xs overflow-hidden">
        <div class="flex items-center justify-between border-b border-slate-200 px-4 py-3">
            <h4 class="text-sm font-bold text-slate-800">Monitoring Armada Kendaraan GA ({{ count($veh) }} Unit)</h4>
            <span class="text-xs text-slate-400">Sumber: project_epindo.kendaraan</span>
        </div>
        <div class="overflow-x-auto max-h-[360px]">
            <table class="w-full text-left text-xs">
                <thead class="sticky top-0 bg-slate-50 text-slate-600 border-b border-slate-200">
                    <tr>
                        <th class="px-3 py-2.5">Armada</th>
                        <th class="px-3 py-2.5">No Polisi</th>
                        <th class="px-3 py-2.5">Sopir</th>
                        <th class="px-3 py-2.5">Tipe</th>
                        <th class="px-3 py-2.5 text-right">KM Saat Ini</th>
                        <th class="px-3 py-2.5">Pajak STNK</th>
                        <th class="px-3 py-2.5">Uji KIR</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse($veh as $v)
                        <tr class="hover:bg-slate-50">
                            <td class="px-3 py-2 font-bold text-slate-800">{{ $v['no_kendaraan'] }}</td>
                            <td class="px-3 py-2 font-mono font-semibold text-indigo-700">{{ $v['no_polisi'] }}</td>
                            <td class="px-3 py-2 text-slate-700">{{ $v['sopir'] }}</td>
                            <td class="px-3 py-2 text-slate-500">{{ $v['tipe'] }}</td>
                            <td class="px-3 py-2 text-right font-mono text-slate-700">{{ number_format($v['km_now'], 0, ',', '.') }} km</td>
                            <td class="px-3 py-2">
                                <span class="font-mono text-[11px] text-slate-600">{{ $v['pajak']['date'] }}</span>
                                <span class="ml-1 rounded px-1.5 py-0.5 text-[10px] font-bold {{ $badgeClass($v['pajak']['status']) }}">{{ $v['pajak']['label'] }}</span>
                            </td>
                            <td class="px-3 py-2">
                                <span class="font-mono text-[11px] text-slate-600">{{ $v['kir']['date'] }}</span>
                                <span class="ml-1 rounded px-1.5 py-0.5 text-[10px] font-bold {{ $badgeClass($v['kir']['status']) }}">{{ $v['kir']['label'] }}</span>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="7" class="px-4 py-6 text-center text-slate-400">Tidak ada data kendaraan.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    {{-- 6. Tabel Jadwal & Realisasi Maintenance Kendaraan --}}
    <div class="rounded-xl border border-slate-200 bg-white shadow-xs overflow-hidden">
        <div class="flex flex-wrap items-center justify-between gap-2 border-b border-slate-200 px-4 py-3">
            <div>
                <h4 class="text-sm font-bold text-slate-800">Jadwal &amp; Realisasi Servis Kendaraan (12 Terbaru)</h4>
                <p class="text-[11px] text-slate-500">
                    Rencana Biaya: <b>Rp {{ number_format($mtc['plan_cost'], 0, ',', '.') }}</b> · Realisasi: <b>Rp {{ number_format($mtc['actual_cost'], 0, ',', '.') }}</b> · Selisih:
                    <b class="{{ $mtc['variance'] > 0 ? 'text-rose-600' : 'text-emerald-700' }}">{{ $mtc['variance'] >= 0 ? '+' : '' }}Rp {{ number_format($mtc['variance'], 0, ',', '.') }}</b>
                </p>
            </div>
            <span class="text-xs text-slate-400">Sumber: project_epindo.jadwal_mtc_kendaraan</span>
        </div>
        <div class="overflow-x-auto max-h-[320px]">
            <table class="w-full text-left text-xs">
                <thead class="sticky top-0 bg-slate-50 text-slate-600 border-b border-slate-200">
                    <tr>
                        <th class="px-3 py-2.5">Kendaraan</th>
                        <th class="px-3 py-2.5">Kategori</th>
                        <th class="px-3 py-2.5">Deskripsi Perawatan</th>
                        <th class="px-3 py-2.5">Tgl Plan / Aktual</th>
                        <th class="px-3 py-2.5 text-right">Budget Plan</th>
                        <th class="px-3 py-2.5 text-right">Biaya Aktual</th>
                        <th class="px-3 py-2.5 text-center">Status</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse($mtcRows as $mr)
                        <tr class="hover:bg-slate-50">
                            <td class="px-3 py-2 font-bold text-slate-800">{{ $mr['kendaraan'] }}</td>
                            <td class="px-3 py-2 text-slate-600">{{ $mr['kategori'] }}</td>
                            <td class="px-3 py-2 text-slate-700">{{ $mr['deskripsi'] }}</td>
                            <td class="px-3 py-2 font-mono text-[11px] text-slate-500">{{ $mr['tgl_plan'] }} → {{ $mr['tgl_actual'] }}</td>
                            <td class="px-3 py-2 text-right font-mono text-slate-600">Rp {{ number_format($mr['plan_cost'], 0, ',', '.') }}</td>
                            <td class="px-3 py-2 text-right font-mono font-semibold {{ $mr['actual_cost'] > $mr['plan_cost'] && $mr['plan_cost'] > 0 ? 'text-rose-600' : 'text-slate-800' }}">Rp {{ number_format($mr['actual_cost'], 0, ',', '.') }}</td>
                            <td class="px-3 py-2 text-center">
                                <span class="rounded-full px-2 py-0.5 text-[10px] font-bold {{ $mr['is_done'] ? 'bg-emerald-100 text-emerald-700' : 'bg-amber-100 text-amber-800' }}">{{ $mr['status'] }}</span>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="7" class="px-4 py-6 text-center text-slate-400">Belum ada jadwal maintenance kendaraan.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>

<script>
(function () {
    function renderGaHseCharts() {
        if (typeof Chart === 'undefined') return;

        const pajak = @json($pajak);
        const kir = @json($kir);
        const c1 = document.getElementById('ga-fleet-compliance-chart');
        if (c1) {
            new Chart(c1.getContext('2d'), {
                type: 'bar',
                data: {
                    labels: ['Pajak STNK Tahunan', 'Uji KIR'],
                    datasets: [
                        { label: 'Aktif / Aman', data: [pajak.ok, kir.ok], backgroundColor: '#10b981', borderRadius: 4 },
                        { label: 'H-30 Jatuh Tempo', data: [pajak.soon, kir.soon], backgroundColor: '#f59e0b', borderRadius: 4 },
                        { label: 'Lewat Jatuh Tempo', data: [pajak.overdue, kir.overdue], backgroundColor: '#ef4444', borderRadius: 4 },
                    ]
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    plugins: { legend: { position: 'bottom', labels: { boxWidth: 10, font: { size: 10 } } } },
                    scales: { y: { beginAtZero: true, ticks: { stepSize: 2, font: { size: 10 } } } }
                }
            });
        }

        const sppM = @json($gaDashboard['spp_monthly']);
        const c2 = document.getElementById('ga-spp-delay-chart');
        if (c2) {
            new Chart(c2.getContext('2d'), {
                type: 'bar',
                data: {
                    labels: sppM.map(r => r.label),
                    datasets: [
                        { label: 'On-Time', data: sppM.map(r => r.ontime), backgroundColor: '#10b981', borderRadius: 4, stack: 'spp' },
                        { label: 'Terlambat / Overdue', data: sppM.map(r => r.late), backgroundColor: '#ef4444', borderRadius: 4, stack: 'spp' },
                    ]
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    plugins: { legend: { position: 'bottom', labels: { boxWidth: 10, font: { size: 10 } } } },
                    scales: {
                        x: { stacked: true },
                        y: { stacked: true, beginAtZero: true, ticks: { stepSize: 1, font: { size: 10 } } }
                    }
                }
            });
        }
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', renderGaHseCharts);
    } else {
        renderGaHseCharts();
    }
})();
</script>
