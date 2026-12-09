@extends('layouts.erp')

@section('title', 'Master User RBAC & Audit Trail — EPINDO ISO 9001')

@section('content')
@php $isAdmin = auth()->user()->isAdminIso(); @endphp

<section class="grid grid-cols-1 lg:grid-cols-12 gap-6">
    {{-- Master User RBAC --}}
    <div class="lg:col-span-7 epindo-card overflow-hidden">
        <div class="epindo-card-header flex items-center justify-between">
            <h3 class="text-sm font-bold text-[#4e73df] flex items-center gap-2">
                <i data-lucide="users" class="w-4 h-4"></i> Master User &amp; Hak Akses RBAC (4 Level)
            </h3>
            <span class="text-[11px] text-slate-500">PT. Elektroplating Superindo</span>
        </div>

        <div class="p-4 bg-slate-50 border-b border-slate-200">
            @if($isAdmin)
                <form method="POST" action="{{ route('users-audit.store') }}" class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-2.5">
                    @csrf
                    <input type="text" name="name" required placeholder="Nama Lengkap / Inisial *" class="px-3 py-2 bg-white border border-slate-300 rounded-xl text-xs">
                    <input type="email" name="email" required placeholder="Email (@epindo.co.id) *" class="px-3 py-2 bg-white border border-slate-300 rounded-xl text-xs">
                    <input type="password" name="password" required minlength="6" placeholder="Password (min 6) *" class="px-3 py-2 bg-white border border-slate-300 rounded-xl text-xs">
                    <input type="text" name="department_label" required placeholder="Departemen / Line *" class="px-3 py-2 bg-white border border-slate-300 rounded-xl text-xs">
                    <input type="text" name="production_line" placeholder="Kode Line (mis: PZIR)" class="px-3 py-2 bg-white border border-slate-300 rounded-xl text-xs">
                    <select name="level" required class="px-3 py-2 bg-white border border-slate-300 rounded-xl text-xs font-bold">
                        @foreach($levels as $lvl)
                            <option value="{{ $lvl->value }}">{{ $lvl->label() }}</option>
                        @endforeach
                    </select>
                    <div class="sm:col-span-2 lg:col-span-3 flex justify-end">
                        <button type="submit" class="px-4 py-2 bg-blue-600 hover:bg-blue-700 text-white rounded-xl text-xs font-bold">+ Tambah User Baru</button>
                    </div>
                </form>
            @else
                <p class="text-xs text-amber-800 font-semibold">Hanya Level 4 (Admin ISO) yang dapat menambah, menonaktifkan, atau menghapus master user.</p>
            @endif
        </div>

        <div class="overflow-x-auto">
            <table class="w-full text-left border-collapse text-xs">
                <thead>
                    <tr class="bg-slate-100 text-slate-700 uppercase border-b border-slate-200">
                        <th class="py-2.5 px-3.5">Nama &amp; Email</th>
                        <th class="py-2.5 px-3">Departemen / Line</th>
                        <th class="py-2.5 px-3">Level RBAC</th>
                        <th class="py-2.5 px-3 text-center">Status &amp; Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-200">
                    @foreach($users as $u)
                        <tr class="hover:bg-slate-50 {{ $u->is_active ? '' : 'opacity-60' }}">
                            <td class="py-2.5 px-3.5">
                                <div class="font-bold text-slate-900">{{ $u->name }}</div>
                                <div class="text-[10px] font-mono text-slate-500">{{ $u->email }}</div>
                            </td>
                            <td class="py-2.5 px-3 text-slate-700">
                                {{ $u->department_label }}
                                @if($u->production_line)
                                    <span class="ml-1 px-1.5 py-0.5 bg-slate-900 text-white rounded text-[9px] font-bold">{{ $u->production_line }}</span>
                                @endif
                            </td>
                            <td class="py-2.5 px-3">
                                <span class="px-2 py-0.5 rounded bg-slate-100 text-slate-800 font-bold text-[10.5px]">{{ $u->level->label() }}</span>
                            </td>
                            <td class="py-2.5 px-3 text-center">
                                @if($u->id === auth()->id())
                                    <span class="px-2 py-0.5 bg-blue-100 text-blue-800 rounded text-[10px] font-bold">Aktif (Anda)</span>
                                @elseif($isAdmin)
                                    <div class="inline-flex items-center gap-2">
                                        <form method="POST" action="{{ route('users-audit.toggle', $u) }}">
                                            @csrf
                                            @method('PATCH')
                                            <button type="submit" class="text-[11px] font-bold {{ $u->is_active ? 'text-amber-700' : 'text-emerald-700' }} hover:underline">
                                                {{ $u->is_active ? 'Nonaktifkan' : 'Aktifkan' }}
                                            </button>
                                        </form>
                                        <form method="POST" action="{{ route('users-audit.destroy', $u) }}" onsubmit="return confirm('Hapus user {{ $u->name }}?')">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" class="text-[11px] font-bold text-rose-600 hover:underline">Hapus</button>
                                        </form>
                                    </div>
                                @else
                                    <span class="text-[10px] {{ $u->is_active ? 'text-emerald-700' : 'text-slate-400' }} font-bold">{{ $u->is_active ? 'Aktif' : 'Non-aktif' }}</span>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>

    {{-- Immutable Audit Trail --}}
    <div class="lg:col-span-5 epindo-card overflow-hidden flex flex-col">
        <div class="epindo-card-header flex items-center justify-between">
            <h3 class="text-sm font-bold text-[#4e73df] flex items-center gap-2">
                <i data-lucide="history" class="w-4 h-4 text-[#1cc88a]"></i> Audit Trail &amp; Log Aktivitas Sistem
            </h3>
            <span class="text-[11px] font-mono text-slate-500">{{ $logs->total() }} log</span>
        </div>
        <div class="p-4 overflow-y-auto max-h-[540px] space-y-2.5 flex-1">
            @foreach($logs as $log)
                <div class="p-3 bg-slate-50 rounded-xl border border-slate-200 text-xs">
                    <div class="flex justify-between text-[10px] font-mono text-slate-500 mb-1">
                        <span class="font-bold text-blue-700">{{ $log->user_label }}</span>
                        <span>{{ $log->created_at?->format('d-m-Y H:i') }}</span>
                    </div>
                    <div class="text-slate-800 leading-snug">{{ $log->action }}</div>
                    @if($log->ip_address)
                        <div class="text-[9.5px] font-mono text-slate-400 mt-1">IP: {{ $log->ip_address }}</div>
                    @endif
                </div>
            @endforeach
        </div>
        @if($logs->hasPages())
            <div class="px-4 py-3 border-t border-slate-200 bg-slate-50">
                {{ $logs->links() }}
            </div>
        @endif
    </div>
</section>
@endsection
