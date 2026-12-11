@extends('layouts.app')

@section('title', 'Dashboard Kinerja')
@section('subtitle', $period ? 'Periode '.$period->label : 'Belum ada periode')

@section('content')
    @if (! $period)
        <div class="rounded-2xl border border-dashed border-slate-300 bg-white p-10 text-center">
            <p class="text-lg font-semibold text-slate-800">Belum ada periode KPI</p>
            <p class="mt-1 text-sm text-slate-500">Buat periode pertama untuk mulai mengukur kinerja.</p>
            @if (auth()->user()->canManageMaster())
                <a href="{{ route('periods.index') }}" class="mt-4 inline-flex rounded-xl bg-slate-900 px-4 py-2 text-sm font-semibold text-white hover:bg-slate-800">Kelola Periode</a>
            @endif
        </div>
    @else
        <div class="mb-5 flex flex-wrap items-center justify-between gap-3" data-realtime-reload>
            <form method="GET" action="{{ route('dashboard') }}" class="flex items-center gap-2">
                <label class="text-xs font-medium text-slate-500">Periode</label>
                <select name="period" onchange="this.form.submit()"
                        class="rounded-xl border border-slate-300 bg-white px-3 py-2 text-sm shadow-sm focus:border-emerald-500 focus:outline-none">
                    @foreach ($periods as $p)
                        <option value="{{ $p->id }}" @selected($p->id === $period->id)>{{ $p->label }} — {{ $p->status->label() }}</option>
                    @endforeach
                </select>
            </form>

            <div class="flex items-center gap-2 text-xs">
                <x-badge :color="$period->status->badgeColor()">{{ $period->status->label() }}</x-badge>
                @if (config('erp.enabled'))
                    <span class="rounded-full bg-sky-50 px-3 py-1 font-medium text-sky-700 ring-1 ring-inset ring-sky-200">
                        ERP:
                        {{ $erpLastSync ? \Illuminate\Support\Carbon::parse($erpLastSync)->locale('id')->diffForHumans() : 'belum sinkron' }}
                    </span>
                    @if (auth()->user()?->isSuperAdmin() && ! app()->isProduction())
                        <button type="button" id="erp-sync-btn" onclick="window.syncErpNow({{ $period->id }})"
                                class="rounded-full bg-slate-900 px-3 py-1 font-semibold text-white hover:bg-slate-800">
                            Sinkron Sekarang
                        </button>
                    @endif
                @else
                    <span class="rounded-full bg-slate-100 px-3 py-1 font-medium text-slate-500 ring-1 ring-inset ring-slate-200">ERP nonaktif</span>
                @endif
                @if ($pending > 0)
                    <a href="{{ route('approvals.index', ['period' => $period->id]) }}" class="rounded-full bg-amber-50 px-3 py-1 font-medium text-amber-700 ring-1 ring-inset ring-amber-200 hover:bg-amber-100">
                        {{ $pending }} menunggu persetujuan
                    </a>
                @endif
                @if ($erpWarning)
                    <span class="rounded-full bg-amber-50 px-3 py-1 font-medium text-amber-700 ring-1 ring-inset ring-amber-200">{{ $erpWarning }}</span>
                @endif
            </div>
        </div>

        <div id="erp-sync-badge" class="mb-5 hidden" role="status" aria-live="polite">
            <span id="erp-sync-msg"></span>
        </div>

        @if ($scope === 'company' && $company)
            <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
                <x-stat label="Skor Perusahaan" :value="number_format($company['score'], 2, ',', '.')"
                        :hint="'Grade '.$company['grade']['label'].' — '.$company['grade']['name']" tone="emerald" />
                <x-stat label="Skor Terverifikasi" :value="number_format($company['approved_score'], 2, ',', '.')"
                        hint="Hanya realisasi yang sudah disetujui" tone="sky" />
                <x-stat label="KPI Terisi"
                        :value="$company['filled_count'].' / '.$company['kpi_count']"
                        :hint="'Kelengkapan '.number_format($company['completion'], 1, ',', '.').'%'" tone="violet" />
                <x-stat label="Menunggu Persetujuan" :value="$pending" hint="Realisasi yang perlu direview" tone="amber" />
            </div>

            <div class="mt-5 grid gap-5 lg:grid-cols-3">
                <div class="rounded-2xl bg-white p-5 shadow-sm ring-1 ring-slate-200 lg:col-span-2">
                    <div class="flex items-center justify-between">
                        <div>
                            <p class="text-sm font-semibold text-slate-800">Tren Skor Perusahaan</p>
                            <p class="text-xs text-slate-500">6 periode terakhir</p>
                        </div>
                        <x-badge :color="$company['grade']['color']">Grade {{ $company['grade']['label'] }}</x-badge>
                    </div>
                    <div class="mt-4 h-64"><canvas id="trendChart"></canvas></div>
                </div>

                <div class="rounded-2xl bg-white p-5 shadow-sm ring-1 ring-slate-200">
                    <p class="text-sm font-semibold text-slate-800">Peringkat Divisi</p>
                    <p class="text-xs text-slate-500">Berdasarkan skor periode ini</p>
                    <div class="mt-4 h-64"><canvas id="divisionChart"></canvas></div>
                </div>
            </div>

            <div class="mt-5 overflow-hidden rounded-2xl bg-white shadow-sm ring-1 ring-slate-200">
                <div class="flex items-center justify-between border-b border-slate-200 px-5 py-4">
                    <div>
                        <p class="text-sm font-semibold text-slate-800">Kinerja per Divisi</p>
                        <p class="text-xs text-slate-500">Klik detail untuk melihat rincian departemen dan KPI.</p>
                    </div>
                </div>
                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-slate-200 text-sm">
                        <thead class="bg-slate-50 text-left text-xs font-semibold uppercase tracking-wide text-slate-500">
                            <tr>
                                <th class="px-5 py-3">Divisi</th>
                                <th class="px-5 py-3 text-center">Dept</th>
                                <th class="px-5 py-3">Kelengkapan</th>
                                <th class="px-5 py-3 text-right">Skor</th>
                                <th class="px-5 py-3 text-right">Terverifikasi</th>
                                <th class="px-5 py-3">Grade</th>
                                <th class="px-5 py-3"></th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            @foreach ($company['divisions'] as $row)
                                @php
                                    $completion = $row['kpi_count'] > 0 ? ($row['filled_count'] / $row['kpi_count']) * 100 : 0;
                                @endphp
                                <tr class="hover:bg-slate-50/70">
                                    <td class="px-5 py-3">
                                        <p class="font-medium text-slate-900">{{ $row['division']->name }}</p>
                                        <p class="text-xs text-slate-500">{{ $row['division']->code }} · {{ $row['division']->head_name ?? '—' }}</p>
                                    </td>
                                    <td class="px-5 py-3 text-center text-slate-600">{{ $row['division']->departments->count() }}</td>
                                    <td class="px-5 py-3">
                                        <div class="flex items-center gap-2">
                                            <div class="h-1.5 w-24 overflow-hidden rounded-full bg-slate-100">
                                                <div class="h-full rounded-full bg-emerald-500" style="width: {{ min(100, $completion) }}%"></div>
                                            </div>
                                            <span class="text-xs text-slate-500">{{ number_format($completion, 0, ',', '.') }}%</span>
                                        </div>
                                    </td>
                                    <td class="px-5 py-3 text-right font-semibold text-slate-900">{{ number_format($row['score'], 2, ',', '.') }}</td>
                                    <td class="px-5 py-3 text-right text-slate-600">{{ number_format($row['approved_score'], 2, ',', '.') }}</td>
                                    <td class="px-5 py-3"><x-badge :color="$row['grade']['color']">{{ $row['grade']['label'] }}</x-badge></td>
                                    <td class="px-5 py-3 text-right">
                                        <a href="{{ route('reports.index', ['period' => $period->id, 'division' => $row['division']->id]) }}"
                                           class="text-xs font-semibold text-emerald-700 hover:text-emerald-900">Detail →</a>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        @elseif ($scope === 'division' && $division)
            <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
                <x-stat label="Skor Divisi" :value="number_format($division['score'], 2, ',', '.')"
                        :hint="'Grade '.$division['grade']['label'].' — '.$division['grade']['name']" tone="emerald" />
                <x-stat label="Skor Terverifikasi" :value="number_format($division['approved_score'], 2, ',', '.')" hint="Realisasi yang sudah disetujui" tone="sky" />
                <x-stat label="KPI Terisi" :value="$division['filled_count'].' / '.$division['kpi_count']"
                        :hint="'Bobot tercakup '.number_format($division['weight_covered'], 1, ',', '.').'%'" tone="violet" />
                <x-stat label="Menunggu Persetujuan" :value="$pending" hint="Di lingkungan divisi Anda" tone="amber" />
            </div>

            <div class="mt-5 overflow-hidden rounded-2xl bg-white shadow-sm ring-1 ring-slate-200">
                <div class="border-b border-slate-200 px-5 py-4">
                    <p class="text-sm font-semibold text-slate-800">Kinerja Departemen — {{ $division['division']->name }}</p>
                </div>
                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-slate-200 text-sm">
                        <thead class="bg-slate-50 text-left text-xs font-semibold uppercase tracking-wide text-slate-500">
                            <tr>
                                <th class="px-5 py-3">Departemen</th>
                                <th class="px-5 py-3 text-center">KPI</th>
                                <th class="px-5 py-3">Kelengkapan</th>
                                <th class="px-5 py-3 text-right">Skor</th>
                                <th class="px-5 py-3">Grade</th>
                                <th class="px-5 py-3"></th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            @foreach ($division['departments'] as $dept)
                                <tr class="hover:bg-slate-50/70">
                                    <td class="px-5 py-3">
                                        <p class="font-medium text-slate-900">{{ $dept['department']->name }}</p>
                                        <p class="text-xs text-slate-500">{{ $dept['department']->head_name ?? '—' }}</p>
                                    </td>
                                    <td class="px-5 py-3 text-center text-slate-600">{{ $dept['filled_count'] }}/{{ $dept['kpi_count'] }}</td>
                                    <td class="px-5 py-3">
                                        <div class="flex items-center gap-2">
                                            <div class="h-1.5 w-24 overflow-hidden rounded-full bg-slate-100">
                                                <div class="h-full rounded-full bg-emerald-500" style="width: {{ min(100, $dept['completion']) }}%"></div>
                                            </div>
                                            <span class="text-xs text-slate-500">{{ number_format($dept['completion'], 0, ',', '.') }}%</span>
                                        </div>
                                    </td>
                                    <td class="px-5 py-3 text-right font-semibold text-slate-900">{{ number_format($dept['score'], 2, ',', '.') }}</td>
                                    <td class="px-5 py-3"><x-badge :color="$dept['grade']['color']">{{ $dept['grade']['label'] }}</x-badge></td>
                                    <td class="px-5 py-3 text-right">
                                        <a href="{{ route('reports.index', ['period' => $period->id, 'division' => $division['division']->id, 'department' => $dept['department']->id]) }}"
                                           class="text-xs font-semibold text-emerald-700 hover:text-emerald-900">Detail →</a>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        @elseif ($scope === 'department' && $department)
            <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
                <x-stat label="Skor Departemen" :value="number_format($department['score'], 2, ',', '.')"
                        :hint="'Grade '.$department['grade']['label'].' — '.$department['grade']['name']" tone="emerald" />
                <x-stat label="Skor Terverifikasi" :value="number_format($department['approved_score'], 2, ',', '.')" hint="Sudah disetujui atasan" tone="sky" />
                <x-stat label="Kelengkapan" :value="number_format($department['completion'], 1, ',', '.').'%'"
                        :hint="$department['filled_count'].' dari '.$department['kpi_count'].' KPI terisi'" tone="violet" />
                <x-stat label="Realisasi Disetujui" :value="$department['approved_count']" :hint="$department['submitted_count'].' menunggu review'" tone="amber" />
            </div>

            <div class="mt-5 overflow-hidden rounded-2xl bg-white shadow-sm ring-1 ring-slate-200">
                <div class="flex flex-wrap items-center justify-between gap-3 border-b border-slate-200 px-5 py-4">
                    <div>
                        <p class="text-sm font-semibold text-slate-800">{{ $department['department']->name }} — {{ $period->label }}</p>
                        <p class="text-xs text-slate-500">Total bobot KPI: {{ number_format($department['weight_total'], 1, ',', '.') }}%</p>
                    </div>
                    @if (auth()->user()->role->canInput())
                        <a href="{{ route('actuals.index', ['period' => $period->id, 'department' => $department['department']->id]) }}"
                           class="rounded-xl bg-slate-900 px-4 py-2 text-xs font-semibold text-white hover:bg-slate-800">Input Realisasi</a>
                    @endif
                </div>
                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-slate-200 text-sm">
                        <thead class="bg-slate-50 text-left text-xs font-semibold uppercase tracking-wide text-slate-500">
                            <tr>
                                <th class="px-5 py-3">KPI</th>
                                <th class="px-5 py-3 text-right">Bobot</th>
                                <th class="px-5 py-3 text-right">Target</th>
                                <th class="px-5 py-3 text-right">Realisasi</th>
                                <th class="px-5 py-3 text-right">Pencapaian</th>
                                <th class="px-5 py-3 text-right">Skor</th>
                                <th class="px-5 py-3">Status</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            @foreach ($department['items'] as $item)
                                <tr class="hover:bg-slate-50/70">
                                    <td class="px-5 py-3">
                                        <p class="font-medium text-slate-900">{{ $item['kpi']->name }}</p>
                                        <p class="text-xs text-slate-500">{{ $item['kpi']->code }} · {{ $item['kpi']->unit }}</p>
                                    </td>
                                    <td class="px-5 py-3 text-right text-slate-600">{{ number_format($item['weight'], 1, ',', '.') }}%</td>
                                    <td class="px-5 py-3 text-right text-slate-600">{{ $item['target'] !== null ? number_format($item['target'], 2, ',', '.') : '—' }}</td>
                                    <td class="px-5 py-3 text-right font-medium text-slate-900">{{ $item['value'] !== null ? number_format($item['value'], 2, ',', '.') : '—' }}</td>
                                    <td class="px-5 py-3 text-right">
                                        @if ($item['achievement_percent'] !== null)
                                            <span class="{{ $item['achievement_percent'] >= 100 ? 'text-emerald-700' : ($item['achievement_percent'] >= 90 ? 'text-amber-700' : 'text-rose-700') }} font-semibold">
                                                {{ number_format($item['achievement_percent'], 1, ',', '.') }}%
                                            </span>
                                        @else
                                            <span class="text-slate-400">—</span>
                                        @endif
                                    </td>
                                    <td class="px-5 py-3 text-right font-semibold text-slate-900">{{ $item['score'] !== null ? number_format($item['score'], 2, ',', '.') : '—' }}</td>
                                    <td class="px-5 py-3">
                                        @if ($item['status'])
                                            <x-badge :color="$item['status']->badgeColor()">{{ $item['status']->label() }}</x-badge>
                                        @else
                                            <x-badge color="zinc">Belum diisi</x-badge>
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </div>
        @else
            <div class="rounded-2xl border border-dashed border-slate-300 bg-white p-10 text-center text-sm text-slate-500">
                Akun Anda belum terhubung ke divisi/departemen. Hubungi administrator.
            </div>
        @endif
    @endif
@endsection

@push('scripts')
    @if ($scope === 'company' && $company)
        <script>
            const trend = @json($trend);
            const divisions = @json($company['divisions']->map(fn ($d) => ['name' => $d['division']->name, 'score' => $d['score']])->values());

            const labels = trend.map(t => t.label);

            new Chart(document.getElementById('trendChart'), {
                type: 'line',
                data: {
                    labels,
                    datasets: [
                        {
                            label: 'Skor (semua input)',
                            data: trend.map(t => t.score),
                            borderColor: '#10b981',
                            backgroundColor: 'rgba(16,185,129,0.12)',
                            fill: true,
                            tension: 0.35,
                            pointRadius: 3,
                        },
                        {
                            label: 'Terverifikasi',
                            data: trend.map(t => t.approved_score),
                            borderColor: '#0ea5e9',
                            borderDash: [5, 4],
                            fill: false,
                            tension: 0.35,
                            pointRadius: 3,
                        },
                    ],
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    scales: { y: { suggestedMin: 60, suggestedMax: 110, grid: { color: '#f1f5f9' } }, x: { grid: { display: false } } },
                    plugins: { legend: { labels: { boxWidth: 10, usePointStyle: true } } },
                },
            });

            new Chart(document.getElementById('divisionChart'), {
                type: 'bar',
                data: {
                    labels: divisions.map(d => d.name.replace('Divisi ', '')),
                    datasets: [{ label: 'Skor', data: divisions.map(d => d.score), backgroundColor: '#334155', borderRadius: 6 }],
                },
                options: {
                    indexAxis: 'y',
                    responsive: true,
                    maintainAspectRatio: false,
                    scales: { x: { suggestedMin: 60, suggestedMax: 110, grid: { color: '#f1f5f9' } }, y: { grid: { display: false } } },
                    plugins: { legend: { display: false } },
                },
            });
        </script>
    @endif
@endpush
