@extends('layouts.app')

@section('title', 'Dashboard ' . $division->name)
@section('subtitle', 'Kode: ' . $division->code . ($division->head_name ? ' · Kepala Divisi: ' . $division->head_name : ''))

@section('content')
<div class="space-y-6">
    {{-- Filter Periode & Ringkasan --}}
    <div class="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-slate-200 bg-white p-4 shadow-xs">
        <div>
            <h2 class="text-base font-bold text-slate-800">{{ $division->name }}</h2>
            <p class="text-xs text-slate-500">{{ $division->description ?? 'Ringkasan departemen, KPI, dan karyawan divisi.' }}</p>
        </div>
        <div class="flex flex-wrap items-center gap-2">
            <a href="{{ route('preventive-maintenance.index') }}#master-schedule"
               class="inline-flex items-center gap-1.5 rounded-lg bg-emerald-600 px-3 py-1.5 text-xs font-semibold text-white hover:bg-emerald-700">
                Schedule Maintenance
            </a>
            <form method="GET" action="{{ route('divisions.dashboard', $division) }}" class="flex items-center gap-2">
                <label class="text-xs font-medium text-slate-600">Periode:</label>
                <select name="period_id" onchange="this.form.submit()" class="rounded-lg border border-slate-300 px-3 py-1.5 text-xs font-semibold text-slate-700">
                    @foreach($periods as $p)
                        <option value="{{ $p->id }}" @selected($selectedPeriod?->id === $p->id)>{{ $p->label }}</option>
                    @endforeach
                </select>
            </form>
        </div>
    </div>

    {{-- Summary Cards --}}
    <div class="grid grid-cols-2 gap-4 lg:grid-cols-4">
        <div class="rounded-xl border border-slate-200 bg-white p-4 shadow-xs">
            <p class="text-xs font-semibold uppercase text-slate-400">Departemen</p>
            <p class="mt-1 text-2xl font-bold text-slate-800">{{ $deptCards->count() }}</p>
            <p class="text-xs text-slate-500">Aktif di divisi ini</p>
        </div>
        <div class="rounded-xl border border-slate-200 bg-white p-4 shadow-xs">
            <p class="text-xs font-semibold uppercase text-slate-400">Total KPI</p>
            <p class="mt-1 text-2xl font-bold text-indigo-600">{{ $totalKpis }}</p>
            <p class="text-xs text-slate-500">Seluruh departemen</p>
        </div>
        <div class="rounded-xl border border-slate-200 bg-white p-4 shadow-xs">
            <p class="text-xs font-semibold uppercase text-slate-400">Karyawan (ERP)</p>
            <p class="mt-1 text-2xl font-bold text-emerald-600">{{ $employees->count() }}</p>
            <p class="text-xs text-slate-500">Sumber: karyawan_all</p>
        </div>
        <div class="rounded-xl border border-slate-200 bg-white p-4 shadow-xs">
            <p class="text-xs font-semibold uppercase text-slate-400">Akun Sistem</p>
            <p class="mt-1 text-2xl font-bold text-slate-700">{{ $localUsers->count() }}</p>
            <p class="text-xs text-slate-500">Terdaftar di aplikasi</p>
        </div>
    </div>

    {{-- Modul Divisi --}}
    <div>
        <h3 class="mb-3 text-sm font-bold uppercase tracking-wider text-slate-500">Modul &amp; Operasional {{ $division->name }}</h3>
        <div class="grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-4">
            @foreach($divisionModules as $mod)
                <a href="{{ $mod['url'] }}" class="block rounded-xl border p-3.5 transition hover:shadow-sm {{ $mod['color'] }}">
                    <p class="text-sm font-bold">{{ $mod['label'] }}</p>
                    <p class="mt-0.5 text-xs opacity-80">{{ $mod['desc'] }}</p>
                </a>
            @endforeach
        </div>
    </div>

    {{-- Daftar Departemen --}}
    <div>
        <h3 class="mb-3 text-sm font-bold uppercase tracking-wider text-slate-500">Departemen di {{ $division->name }}</h3>
        <div class="grid grid-cols-1 gap-4 md:grid-cols-2 xl:grid-cols-3">
            @foreach($deptCards as $card)
                @php $dept = $card['department']; @endphp
                <div class="flex flex-col justify-between rounded-xl border border-slate-200 bg-white p-4 shadow-xs transition hover:border-indigo-300">
                    <div>
                        <div class="flex items-start justify-between gap-2">
                            <div>
                                <span class="inline-block rounded bg-slate-100 px-2 py-0.5 font-mono text-[11px] font-bold text-slate-700">{{ $dept->code }}</span>
                                <h4 class="mt-1 text-sm font-bold text-slate-800">{{ $dept->name }}</h4>
                                <p class="text-xs text-slate-500">Kepala: <span class="font-semibold text-slate-700">{{ $dept->head_name ?? '-' }}</span></p>
                            </div>
                            @if($card['avg_score'] !== null)
                                <span class="rounded-lg bg-emerald-50 px-2.5 py-1 text-xs font-bold text-emerald-700">Skor {{ $card['avg_score'] }}</span>
                            @endif
                        </div>

                        <div class="mt-3 flex flex-wrap gap-3 text-xs text-slate-600">
                            <span>KPI: <strong>{{ $card['kpi_count'] }}</strong> ({{ $card['filled_count'] }} terisi)</span>
                            <span>Karyawan: <strong>{{ $card['employee_count'] }}</strong></span>
                        </div>

                        <div class="mt-3 flex flex-wrap gap-1.5">
                            @foreach(array_slice($card['modules'], 0, 4) as $mod)
                                <a href="{{ $mod['url'] }}" class="rounded border px-2 py-0.5 text-[11px] font-medium {{ $mod['color'] }} hover:opacity-80">
                                    {{ $mod['label'] }}
                                </a>
                            @endforeach
                        </div>
                    </div>

                    <div class="mt-4 border-t border-slate-100 pt-3">
                        <a href="{{ route('departments.dashboard', ['department' => $dept, 'period_id' => $selectedPeriod?->id]) }}"
                           class="inline-flex items-center gap-1.5 text-xs font-semibold text-indigo-600 hover:text-indigo-800">
                            Buka Dashboard Departemen &rarr;
                        </a>
                    </div>
                </div>
            @endforeach
        </div>
    </div>

    {{-- Karyawan Divisi --}}
    <div class="rounded-xl border border-slate-200 bg-white shadow-xs overflow-hidden">
        <div class="flex items-center justify-between border-b border-slate-200 px-4 py-3">
            <h3 class="text-sm font-bold text-slate-800">Daftar Karyawan {{ $division->name }} ({{ $employees->count() }})</h3>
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
