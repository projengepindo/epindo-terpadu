@extends('layouts.app')

@section('title', 'Departemen')
@section('subtitle', 'Struktur organisasi tingkat departemen')

@section('content')
    @php $canManage = auth()->user()->canManageMaster(); @endphp
    <div class="mb-4 flex flex-wrap items-center justify-between gap-3">
        <form method="GET" class="flex items-center gap-2">
            <select name="division" onchange="this.form.submit()"
                    class="rounded-xl border border-slate-300 bg-white px-3 py-2 text-sm focus:border-emerald-500 focus:outline-none">
                <option value="">Semua divisi</option>
                @foreach ($divisions as $division)
                    <option value="{{ $division->id }}" @selected(request('division') == $division->id)>{{ $division->name }}</option>
                @endforeach
            </select>
            <span class="text-sm text-slate-500">{{ $departments->count() }} departemen</span>
        </form>
        @if ($canManage)
            <a href="{{ route('departments.create', ['division' => request('division')]) }}"
               class="rounded-xl bg-slate-900 px-4 py-2 text-sm font-semibold text-white hover:bg-slate-800">+ Tambah Departemen</a>
        @else
            <span class="rounded-full bg-slate-100 px-3 py-1 text-xs font-medium text-slate-500">Mode lihat (read-only)</span>
        @endif
    </div>

    <div class="overflow-hidden rounded-2xl bg-white shadow-sm ring-1 ring-slate-200">
        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-slate-200 text-sm">
                <thead class="bg-slate-50 text-left text-xs font-semibold uppercase tracking-wide text-slate-500">
                    <tr>
                        <th class="px-5 py-3">Kode</th>
                        <th class="px-5 py-3">Departemen</th>
                        <th class="px-5 py-3">Divisi</th>
                        <th class="px-5 py-3">Kepala</th>
                        <th class="px-5 py-3 text-center">KPI</th>
                        <th class="px-5 py-3">Status</th>
                        <th class="px-5 py-3 text-right">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse ($departments as $department)
                        <tr class="hover:bg-slate-50/60">
                            <td class="px-5 py-3 font-mono text-xs text-slate-500">{{ $department->code }}</td>
                            <td class="px-5 py-3 font-medium text-slate-900">{{ $department->name }}</td>
                            <td class="px-5 py-3 text-slate-600">{{ $department->division->name }}</td>
                            <td class="px-5 py-3 text-slate-600">{{ $department->head_name ?? '—' }}</td>
                            <td class="px-5 py-3 text-center text-slate-600">{{ $department->kpis_count }}</td>
                            <td class="px-5 py-3">
                                <x-badge :color="$department->is_active ? 'emerald' : 'zinc'">{{ $department->is_active ? 'Aktif' : 'Nonaktif' }}</x-badge>
                            </td>
                            <td class="px-5 py-3">
                                <div class="flex items-center justify-end gap-3">
                                    <a href="{{ route('kpis.index', ['department' => $department->id]) }}" class="text-xs font-semibold text-slate-600 hover:text-slate-900">KPI</a>
                                    @if ($canManage)
                                        <a href="{{ route('departments.edit', $department) }}" class="text-xs font-semibold text-slate-700 hover:text-slate-900">Edit</a>
                                        <form method="POST" action="{{ route('departments.destroy', $department) }}" onsubmit="return confirm('Hapus departemen {{ $department->name }}?')">
                                            @csrf @method('DELETE')
                                            <button type="submit" class="text-xs font-semibold text-rose-600 hover:text-rose-800">Hapus</button>
                                        </form>
                                    @endif
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="7" class="px-5 py-10 text-center text-sm text-slate-500">Belum ada departemen.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
@endsection
