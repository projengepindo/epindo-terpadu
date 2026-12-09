@extends('layouts.app')

@section('title', 'Laporan KPI')
@section('subtitle', $period->label)

@section('content')
    <div class="mb-5 rounded-2xl bg-white p-4 shadow-sm ring-1 ring-slate-200">
        <form method="GET" action="{{ route('reports.index') }}" class="grid gap-3 sm:grid-cols-2 lg:grid-cols-5">
            <div>
                <label class="block text-xs font-medium text-slate-500">Periode</label>
                <select name="period" class="mt-1 w-full rounded-xl border border-slate-300 px-3 py-2 text-sm focus:border-emerald-500 focus:outline-none">
                    @foreach ($periods as $p)
                        <option value="{{ $p->id }}" @selected($p->id === $period->id)>{{ $p->label }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label class="block text-xs font-medium text-slate-500">Divisi</label>
                <select name="division" class="mt-1 w-full rounded-xl border border-slate-300 px-3 py-2 text-sm focus:border-emerald-500 focus:outline-none">
                    <option value="">Semua divisi</option>
                    @foreach ($divisions as $d)
                        <option value="{{ $d->id }}" @selected($division?->id === $d->id)>{{ $d->name }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label class="block text-xs font-medium text-slate-500">Departemen</label>
                <select name="department" class="mt-1 w-full rounded-xl border border-slate-300 px-3 py-2 text-sm focus:border-emerald-500 focus:outline-none">
                    <option value="">Semua departemen</option>
                    @foreach ($departments as $d)
                        <option value="{{ $d->id }}" @selected($department?->id === $d->id)>{{ $d->name }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label class="block text-xs font-medium text-slate-500">Dasar penilaian</label>
                <select name="basis" class="mt-1 w-full rounded-xl border border-slate-300 px-3 py-2 text-sm focus:border-emerald-500 focus:outline-none">
                    <option value="all" @selected($basis === 'all')>Semua input</option>
                    <option value="approved" @selected($basis === 'approved')>Hanya yang disetujui</option>
                </select>
            </div>
            <div class="flex items-end gap-2">
                <button type="submit" class="flex-1 rounded-xl bg-slate-900 px-3 py-2 text-sm font-semibold text-white hover:bg-slate-800">Terapkan</button>
                <a href="{{ route('reports.export', request()->query()) }}" title="Export CSV"
                   class="rounded-xl border border-slate-300 bg-white px-3 py-2 text-center text-xs font-semibold text-slate-700 hover:bg-slate-50">CSV</a>
                <a href="{{ route('reports.exportPdf', request()->query()) }}" title="Export PDF"
                   class="rounded-xl bg-emerald-600 px-3 py-2 text-center text-xs font-semibold text-white hover:bg-emerald-700">PDF</a>
            </div>
        </form>
    </div>

    @php
        $headlineScore = $basis === 'approved' ? $summary['approved_score'] : $summary['score'];
        $headlineGrade = $summary['grade'];
    @endphp

    <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
        <x-stat label="Skor {{ $department ? 'Departemen' : ($division ? 'Divisi' : 'Perusahaan') }}"
                :value="number_format($headlineScore, 2, ',', '.')"
                :hint="'Grade '.$headlineGrade['label'].' — '.$headlineGrade['name']" tone="emerald" />
        <x-stat label="KPI Terisi" :value="$summary['filled_count'].' / '.$summary['kpi_count']" hint="Jumlah KPI dengan realisasi" tone="violet" />
        <x-stat label="Disetujui" :value="$summary['approved_count']" hint="Realisasi terverifikasi" tone="sky" />
        <x-stat label="Menunggu Review" :value="$summary['submitted_count']" hint="Belum disetujui" tone="amber" />
    </div>

    <div class="mt-5 overflow-hidden rounded-2xl bg-white shadow-sm ring-1 ring-slate-200">
        <div class="flex items-center justify-between border-b border-slate-200 px-5 py-4">
            <div>
                <p class="text-sm font-semibold text-slate-800">
                    @if ($department)
                        Rincian KPI — {{ $department->name }}
                    @elseif ($division)
                        Kinerja Departemen — {{ $division->name }}
                    @else
                        Ringkasan Divisi — {{ $period->label }}
                    @endif
                </p>
                <p class="text-xs text-slate-500">Skor = bobot × pencapaian (cap 120%). Total bobot tiap departemen 100%.</p>
            </div>
            <x-badge :color="$headlineGrade['color']">Grade {{ $headlineGrade['label'] }}</x-badge>
        </div>

        <div class="overflow-x-auto">
            @if ($department)
                <table class="min-w-full divide-y divide-slate-200 text-sm">
                    <thead class="bg-slate-50 text-left text-xs font-semibold uppercase tracking-wide text-slate-500">
                        <tr>
                            <th class="px-5 py-3">KPI</th>
                            <th class="px-3 py-3 text-right">Bobot</th>
                            <th class="px-3 py-3 text-right">Target</th>
                            <th class="px-3 py-3 text-right">Realisasi</th>
                            <th class="px-3 py-3 text-right">Pencapaian</th>
                            <th class="px-3 py-3 text-right">Skor</th>
                            <th class="px-5 py-3">Status</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @foreach ($summary['items'] as $item)
                            <tr class="hover:bg-slate-50/60">
                                <td class="px-5 py-3">
                                    <p class="font-medium text-slate-900">{{ $item['kpi']->name }}</p>
                                    <p class="text-xs text-slate-500">
                                        {{ $item['kpi']->code }} · {{ $item['kpi']->unit }} · {{ $item['kpi']->perspectiveLabel() }}
                                        @if ($item['kpi']->productionLine)
                                            · {{ $item['kpi']->productionLine->name }}
                                        @endif
                                    </p>
                                </td>
                                <td class="px-3 py-3 text-right text-slate-600">{{ number_format($item['weight'], 1, ',', '.') }}%</td>
                                <td class="px-3 py-3 text-right text-slate-600">{{ $item['target'] !== null ? number_format($item['target'], 2, ',', '.') : '—' }}</td>
                                <td class="px-3 py-3 text-right font-medium text-slate-900">{{ $item['value'] !== null ? number_format($item['value'], 2, ',', '.') : '—' }}</td>
                                <td class="px-3 py-3 text-right">
                                    @if ($item['achievement_percent'] !== null)
                                        <span class="font-semibold {{ $item['achievement_percent'] >= 100 ? 'text-emerald-700' : ($item['achievement_percent'] >= 90 ? 'text-amber-600' : 'text-rose-600') }}">
                                            {{ number_format($item['achievement_percent'], 1, ',', '.') }}%
                                        </span>
                                    @else <span class="text-slate-400">—</span> @endif
                                </td>
                                <td class="px-3 py-3 text-right font-semibold text-slate-900">{{ $item['score'] !== null ? number_format($item['score'], 2, ',', '.') : '—' }}</td>
                                <td class="px-5 py-3">
                                    @if ($item['status'])
                                        <x-badge :color="$item['status']->badgeColor()">{{ $item['status']->label() }}</x-badge>
                                    @else
                                        <x-badge color="zinc">Belum diisi</x-badge>
                                    @endif
                                    @if ($item['source'])
                                        <p class="mt-1 text-[11px] uppercase tracking-wide text-sky-600">{{ $item['source'] }}</p>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            @elseif ($division)
                <table class="min-w-full divide-y divide-slate-200 text-sm">
                    <thead class="bg-slate-50 text-left text-xs font-semibold uppercase tracking-wide text-slate-500">
                        <tr>
                            <th class="px-5 py-3">Departemen</th>
                            <th class="px-3 py-3 text-center">KPI</th>
                            <th class="px-3 py-3">Kelengkapan</th>
                            <th class="px-3 py-3 text-right">Skor</th>
                            <th class="px-3 py-3 text-right">Terverifikasi</th>
                            <th class="px-3 py-3">Grade</th>
                            <th class="px-5 py-3"></th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @foreach ($summary['departments'] as $dept)
                            <tr class="hover:bg-slate-50/60">
                                <td class="px-5 py-3">
                                    <p class="font-medium text-slate-900">{{ $dept['department']->name }}</p>
                                    <p class="text-xs text-slate-500">{{ $dept['department']->head_name ?? '—' }}</p>
                                </td>
                                <td class="px-3 py-3 text-center text-slate-600">{{ $dept['filled_count'] }}/{{ $dept['kpi_count'] }}</td>
                                <td class="px-3 py-3">
                                    <div class="flex items-center gap-2">
                                        <div class="h-1.5 w-24 overflow-hidden rounded-full bg-slate-100">
                                            <div class="h-full rounded-full bg-emerald-500" style="width: {{ min(100, $dept['completion']) }}%"></div>
                                        </div>
                                        <span class="text-xs text-slate-500">{{ number_format($dept['completion'], 0, ',', '.') }}%</span>
                                    </div>
                                </td>
                                <td class="px-3 py-3 text-right font-semibold text-slate-900">{{ number_format($dept['score'], 2, ',', '.') }}</td>
                                <td class="px-3 py-3 text-right text-slate-600">{{ number_format($dept['approved_score'], 2, ',', '.') }}</td>
                                <td class="px-3 py-3"><x-badge :color="$dept['grade']['color']">{{ $dept['grade']['label'] }}</x-badge></td>
                                <td class="px-5 py-3 text-right">
                                    <a href="{{ route('reports.index', request()->query() + ['department' => $dept['department']->id]) }}"
                                       class="text-xs font-semibold text-emerald-700 hover:text-emerald-900">Rincian →</a>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            @else
                <table class="min-w-full divide-y divide-slate-200 text-sm">
                    <thead class="bg-slate-50 text-left text-xs font-semibold uppercase tracking-wide text-slate-500">
                        <tr>
                            <th class="px-5 py-3">Divisi</th>
                            <th class="px-3 py-3 text-center">Dept</th>
                            <th class="px-3 py-3 text-center">KPI</th>
                            <th class="px-3 py-3 text-right">Skor</th>
                            <th class="px-3 py-3 text-right">Terverifikasi</th>
                            <th class="px-3 py-3">Grade</th>
                            <th class="px-5 py-3"></th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @foreach ($summary['divisions'] as $row)
                            <tr class="hover:bg-slate-50/60">
                                <td class="px-5 py-3">
                                    <p class="font-medium text-slate-900">{{ $row['division']->name }}</p>
                                    <p class="text-xs text-slate-500">{{ $row['division']->head_name ?? '—' }}</p>
                                </td>
                                <td class="px-3 py-3 text-center text-slate-600">{{ $row['division']->departments->count() }}</td>
                                <td class="px-3 py-3 text-center text-slate-600">{{ $row['filled_count'] }}/{{ $row['kpi_count'] }}</td>
                                <td class="px-3 py-3 text-right font-semibold text-slate-900">{{ number_format($row['score'], 2, ',', '.') }}</td>
                                <td class="px-3 py-3 text-right text-slate-600">{{ number_format($row['approved_score'], 2, ',', '.') }}</td>
                                <td class="px-3 py-3"><x-badge :color="$row['grade']['color']">{{ $row['grade']['label'] }}</x-badge></td>
                                <td class="px-5 py-3 text-right">
                                    <a href="{{ route('reports.index', ['period' => $period->id, 'division' => $row['division']->id, 'basis' => $basis]) }}"
                                       class="text-xs font-semibold text-emerald-700 hover:text-emerald-900">Rincian →</a>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            @endif
        </div>
    </div>
@endsection
