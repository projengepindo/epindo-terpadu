@extends('layouts.app')

@section('title', 'Dashboard ' . $department->name)
@section('subtitle', ($department->division?->name ?? 'Divisi') . ' · Kode: ' . $department->code . ($department->head_name ? ' · Kepala: ' . $department->head_name : ''))

@section('content')
<div class="space-y-6">
    {{-- Header & Filter Periode --}}
    <div class="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-slate-200 bg-white p-4 shadow-xs">
        <div>
            <div class="flex items-center gap-2">
                <span class="rounded bg-indigo-50 px-2 py-0.5 font-mono text-xs font-bold text-indigo-700">{{ $department->code }}</span>
                <h2 class="text-base font-bold text-slate-800">{{ $department->name }}</h2>
            </div>
            <p class="mt-0.5 text-xs text-slate-500">
                Kepala / Supervisor: <strong class="text-slate-700">{{ $department->head_name ?? '-' }}</strong>
                @if($department->division)
                    · <a href="{{ route('divisions.dashboard', $department->division) }}" class="text-indigo-600 hover:underline">Kembali ke {{ $department->division->name }}</a>
                @endif
            </p>
        </div>
        <form method="GET" action="{{ route('departments.dashboard', $department) }}" class="flex items-center gap-2">
            <label class="text-xs font-medium text-slate-600">Periode:</label>
            <select name="period_id" onchange="this.form.submit()" class="rounded-lg border border-slate-300 px-3 py-1.5 text-xs font-semibold text-slate-700">
                @foreach($periods as $p)
                    <option value="{{ $p->id }}" @selected($selectedPeriod?->id === $p->id)>{{ $p->label }}</option>
                @endforeach
            </select>
        </form>
    </div>

    {{-- Ringkasan Departemen --}}
    <div class="grid grid-cols-2 gap-4 lg:grid-cols-4">
        <div class="rounded-xl border border-slate-200 bg-white p-4 shadow-xs">
            <p class="text-xs font-semibold uppercase text-slate-400">KPI Departemen</p>
            <p class="mt-1 text-2xl font-bold text-indigo-600">{{ $kpis->count() }}</p>
            <p class="text-xs text-slate-500">Total bobot: {{ $totalWeight }}%</p>
        </div>
        <div class="rounded-xl border border-slate-200 bg-white p-4 shadow-xs">
            <p class="text-xs font-semibold uppercase text-slate-400">Realisasi Terisi</p>
            <p class="mt-1 text-2xl font-bold text-sky-600">{{ $filledCount }} / {{ $kpis->count() }}</p>
            <p class="text-xs text-slate-500">{{ $selectedPeriod?->label ?? '-' }}</p>
        </div>
        <div class="rounded-xl border border-slate-200 bg-white p-4 shadow-xs">
            <p class="text-xs font-semibold uppercase text-slate-400">Total Skor KPI</p>
            <p class="mt-1 text-2xl font-bold text-emerald-600">{{ number_format($totalScore, 1) }}</p>
            <p class="text-xs text-slate-500">Akumulasi bobot × capaian</p>
        </div>
        <div class="rounded-xl border border-slate-200 bg-white p-4 shadow-xs">
            <p class="text-xs font-semibold uppercase text-slate-400">Karyawan</p>
            <p class="mt-1 text-2xl font-bold text-slate-800">{{ $employees->count() }}</p>
            <p class="text-xs text-slate-500">{{ $localUsers->count() }} akun sistem</p>
        </div>
    </div>

    {{-- Modul & Fitur Terkait Departemen --}}
    <div>
        <h3 class="mb-3 text-sm font-bold uppercase tracking-wider text-slate-500">Modul &amp; Operasional {{ $department->name }}</h3>
        <div class="grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-4">
            @foreach($modules as $mod)
                <a href="{{ $mod['url'] }}" class="block rounded-xl border p-3.5 transition hover:shadow-sm {{ $mod['color'] }}">
                    <p class="text-sm font-bold">{{ $mod['label'] }}</p>
                    <p class="mt-0.5 text-xs opacity-80">{{ $mod['desc'] }}</p>
                </a>
            @endforeach
        </div>
    </div>

    @if(!empty($gaDashboard))
        @include('departments._ga-hse-dashboard', ['gaDashboard' => $gaDashboard])
    @endif

    {{-- Tabel KPI Departemen --}}
    <div class="rounded-xl border border-slate-200 bg-white shadow-xs overflow-hidden">
        <div class="flex flex-wrap items-center justify-between gap-2 border-b border-slate-200 px-4 py-3">
            <h3 class="text-sm font-bold text-slate-800">KPI Departemen {{ $department->name }} ({{ $kpis->count() }})</h3>
            <a href="{{ route('actuals.index') }}" class="rounded-lg bg-slate-900 px-3 py-1.5 text-xs font-semibold text-white hover:bg-slate-700">Input Realisasi</a>
        </div>
        <div class="overflow-x-auto">
            <table class="w-full text-left text-xs">
                <thead class="bg-slate-50 text-slate-600 border-b border-slate-200">
                    <tr>
                        <th class="px-3 py-2.5">Kode</th>
                        <th class="px-3 py-2.5">Nama KPI</th>
                        <th class="px-3 py-2.5 text-center">Polaritas</th>
                        <th class="px-3 py-2.5 text-right">Bobot</th>
                        <th class="px-3 py-2.5 text-right">Target</th>
                        <th class="px-3 py-2.5 text-right">Realisasi</th>
                        <th class="px-3 py-2.5 text-right">Capaian</th>
                        <th class="px-3 py-2.5 text-right">Skor</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse($kpis as $kpi)
                        @php $act = $actualsByKpi->get($kpi->id); @endphp
                        <tr class="hover:bg-slate-50">
                            <td class="px-3 py-2 font-mono font-bold text-indigo-600">{{ $kpi->code }}</td>
                            <td class="px-3 py-2 font-medium text-slate-800">{{ $kpi->name }}</td>
                            <td class="px-3 py-2 text-center font-mono text-[11px]">{{ $kpi->polarity?->value ?? $kpi->polarity }}</td>
                            <td class="px-3 py-2 text-right font-mono">{{ number_format((float) $kpi->weight, 1) }}%</td>
                            <td class="px-3 py-2 text-right font-mono">{{ $kpi->default_target !== null ? number_format((float) $kpi->default_target, 2) : '-' }} {{ $kpi->unit }}</td>
                            <td class="px-3 py-2 text-right font-mono">{{ $act ? number_format((float) $act->actual_value, 2) : '-' }}</td>
                            <td class="px-3 py-2 text-right font-mono">{{ $act && $act->achievement_pct !== null ? number_format((float) $act->achievement_pct, 1) . '%' : '-' }}</td>
                            <td class="px-3 py-2 text-right font-mono font-bold text-emerald-700">{{ $act && $act->score !== null ? number_format((float) $act->score, 2) : '-' }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="8" class="px-4 py-6 text-center text-slate-400">Belum ada KPI pada departemen ini.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    {{-- Karyawan Departemen --}}
    <div class="rounded-xl border border-slate-200 bg-white shadow-xs overflow-hidden">
        <div class="flex items-center justify-between border-b border-slate-200 px-4 py-3">
            <h3 class="text-sm font-bold text-slate-800">Karyawan Departemen {{ $department->name }} ({{ $employees->count() }})</h3>
            <span class="text-xs text-slate-400">Sumber: project_epindo.karyawan_all</span>
        </div>
        <div class="overflow-x-auto max-h-[380px]">
            <table class="w-full text-left text-xs">
                <thead class="sticky top-0 bg-slate-50 text-slate-600 border-b border-slate-200">
                    <tr>
                        <th class="px-3 py-2.5">NIK</th>
                        <th class="px-3 py-2.5">Nama</th>
                        <th class="px-3 py-2.5">Jabatan</th>
                        <th class="px-3 py-2.5">Line / Area</th>
                        <th class="px-3 py-2.5">Sub-Departemen</th>
                        <th class="px-3 py-2.5">Status</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse($employees as $emp)
                        <tr class="hover:bg-slate-50">
                            <td class="px-3 py-2 font-mono text-slate-500">{{ $emp->nik ?? '-' }}</td>
                            <td class="px-3 py-2 font-semibold text-slate-800">{{ $emp->nama }}</td>
                            <td class="px-3 py-2 text-slate-600">{{ $emp->jabatan ?? '-' }}</td>
                            <td class="px-3 py-2 font-mono text-indigo-600">{{ $emp->lane ?? '-' }}</td>
                            <td class="px-3 py-2 text-slate-500">{{ $emp->sub_departemen ?? '-' }}</td>
                            <td class="px-3 py-2">
                                <span class="rounded bg-slate-100 px-2 py-0.5 text-[10px] font-semibold text-slate-600">{{ $emp->status ?? 'AKTIF' }}</span>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="px-4 py-6 text-center text-slate-400">Tidak ada data karyawan dari project_epindo.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>
@endsection
