@extends('layouts.app')

@section('title', 'Divisi')
@section('subtitle', 'Struktur organisasi tingkat divisi')

@section('content')
    @php $canManage = auth()->user()->canManageMaster(); @endphp
    <div class="mb-4 flex flex-wrap items-center justify-between gap-3">
        <p class="text-sm text-slate-500">{{ $divisions->count() }} divisi terdaftar.</p>
        @if ($canManage)
            <a href="{{ route('divisions.create') }}" class="rounded-xl bg-slate-900 px-4 py-2 text-sm font-semibold text-white hover:bg-slate-800">
                + Tambah Divisi
            </a>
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
                        <th class="px-5 py-3">Nama Divisi</th>
                        <th class="px-5 py-3">Kepala</th>
                        <th class="px-5 py-3 text-center">Departemen</th>
                        <th class="px-5 py-3">Status</th>
                        @if ($canManage)
                            <th class="px-5 py-3 text-right">Aksi</th>
                        @endif
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse ($divisions as $division)
                        <tr class="hover:bg-slate-50/60">
                            <td class="px-5 py-3 font-mono text-xs text-slate-500">{{ $division->code }}</td>
                            <td class="px-5 py-3">
                                <p class="font-medium text-slate-900">{{ $division->name }}</p>
                                @if ($division->description)
                                    <p class="max-w-md truncate text-xs text-slate-500">{{ $division->description }}</p>
                                @endif
                            </td>
                            <td class="px-5 py-3 text-slate-600">{{ $division->head_name ?? '—' }}</td>
                            <td class="px-5 py-3 text-center text-slate-600">{{ $division->departments_count }}</td>
                            <td class="px-5 py-3">
                                <x-badge :color="$division->is_active ? 'emerald' : 'zinc'">{{ $division->is_active ? 'Aktif' : 'Nonaktif' }}</x-badge>
                            </td>
                            @if ($canManage)
                                <td class="px-5 py-3">
                                    <div class="flex items-center justify-end gap-3">
                                        <a href="{{ route('divisions.edit', $division) }}" class="text-xs font-semibold text-slate-700 hover:text-slate-900">Edit</a>
                                        <form method="POST" action="{{ route('divisions.destroy', $division) }}" onsubmit="return confirm('Hapus divisi {{ $division->name }}?')">
                                            @csrf @method('DELETE')
                                            <button type="submit" class="text-xs font-semibold text-rose-600 hover:text-rose-800">Hapus</button>
                                        </form>
                                    </div>
                                </td>
                            @endif
                        </tr>
                    @empty
                        <tr><td colspan="{{ $canManage ? 6 : 5 }}" class="px-5 py-10 text-center text-sm text-slate-500">Belum ada divisi.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
@endsection
