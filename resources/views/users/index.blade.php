@extends('layouts.app')

@section('title', 'Pengguna')
@section('subtitle', 'Akun dan hak akses')

@section('content')
    @php $canManage = auth()->user()->canManageMaster(); @endphp
    <div class="mb-4 flex flex-wrap items-end justify-between gap-3">
        <form method="GET" action="{{ route('users.index') }}" class="flex flex-wrap items-center gap-2">
            <input name="q" value="{{ request('q') }}" placeholder="Cari nama / email"
                   class="rounded-xl border border-slate-300 px-3 py-2 text-sm focus:border-emerald-500 focus:outline-none">
            <select name="role" onchange="this.form.submit()" class="rounded-xl border border-slate-300 bg-white px-3 py-2 text-sm focus:border-emerald-500 focus:outline-none">
                <option value="">Semua role</option>
                @foreach ($roles as $role)
                    <option value="{{ $role->value }}" @selected(request('role') === $role->value)>{{ $role->label() }}</option>
                @endforeach
            </select>
            <button class="rounded-xl border border-slate-300 bg-white px-4 py-2 text-sm font-semibold text-slate-700 hover:bg-slate-50">Cari</button>
        </form>
        @if ($canManage)
            <a href="{{ route('users.create') }}" class="rounded-xl bg-slate-900 px-4 py-2 text-sm font-semibold text-white hover:bg-slate-800">+ Tambah Pengguna</a>
        @else
            <span class="rounded-full bg-slate-100 px-3 py-1 text-xs font-medium text-slate-500">Mode lihat (read-only)</span>
        @endif
    </div>

    <div class="overflow-hidden rounded-2xl bg-white shadow-sm ring-1 ring-slate-200">
        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-slate-200 text-sm">
                <thead class="bg-slate-50 text-left text-xs font-semibold uppercase tracking-wide text-slate-500">
                    <tr>
                        <th class="px-5 py-3">Nama</th>
                        <th class="px-5 py-3">Role</th>
                        <th class="px-5 py-3">Unit</th>
                        <th class="px-5 py-3">Status</th>
                        <th class="px-5 py-3">Login Terakhir</th>
                        @if ($canManage)
                            <th class="px-5 py-3 text-right">Aksi</th>
                        @endif
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @forelse ($users as $user)
                        <tr class="hover:bg-slate-50/60">
                            <td class="px-5 py-3">
                                <p class="font-medium text-slate-900">{{ $user->name }}</p>
                                <p class="text-xs text-slate-500">{{ $user->email }}</p>
                            </td>
                            <td class="px-5 py-3">
                                <x-badge :color="$user->role->badgeColor()">{{ $user->role->label() }}</x-badge>
                            </td>
                            <td class="px-5 py-3 text-xs text-slate-600">
                                {{ $user->department?->name ?? $user->division?->name ?? '—' }}
                                @if ($user->job_title)
                                    <p class="text-slate-400">{{ $user->job_title }}</p>
                                @endif
                            </td>
                            <td class="px-5 py-3">
                                <x-badge :color="$user->is_active ? 'emerald' : 'zinc'">{{ $user->is_active ? 'Aktif' : 'Nonaktif' }}</x-badge>
                            </td>
                            <td class="px-5 py-3 text-xs text-slate-500">{{ $user->last_login_at?->locale('id')->translatedFormat('d M Y H:i') ?? 'Belum pernah' }}</td>
                            @if ($canManage)
                                <td class="px-5 py-3">
                                    <div class="flex items-center justify-end gap-3">
                                        <a href="{{ route('users.edit', $user) }}" class="text-xs font-semibold text-slate-700 hover:text-slate-900">Edit</a>
                                        @unless ($user->is(auth()->user()))
                                            <form method="POST" action="{{ route('users.destroy', $user) }}" onsubmit="return confirm('Hapus pengguna {{ $user->name }}?')">
                                                @csrf @method('DELETE')
                                                <button type="submit" class="text-xs font-semibold text-rose-600 hover:text-rose-800">Hapus</button>
                                            </form>
                                        @endunless
                                    </div>
                                </td>
                            @endif
                        </tr>
                    @empty
                        <tr><td colspan="{{ $canManage ? 6 : 5 }}" class="px-5 py-10 text-center text-sm text-slate-500">Tidak ada pengguna.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
@endsection
