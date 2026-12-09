@extends('layouts.app')

@section('title', $division->exists ? 'Edit Divisi' : 'Tambah Divisi')
@section('subtitle', 'Data induk divisi')

@section('content')
    <form method="POST" action="{{ $division->exists ? route('divisions.update', $division) : route('divisions.store') }}"
          class="max-w-2xl rounded-2xl bg-white p-6 shadow-sm ring-1 ring-slate-200">
        @csrf
        @if ($division->exists) @method('PUT') @endif

        <div class="grid gap-4 sm:grid-cols-2">
            <div>
                <label class="block text-sm font-medium text-slate-700">Kode Divisi</label>
                <input name="code" value="{{ old('code', $division->code) }}" required
                       class="mt-1 w-full rounded-xl border border-slate-300 px-3 py-2 text-sm uppercase focus:border-emerald-500 focus:outline-none">
            </div>
            <div>
                <label class="block text-sm font-medium text-slate-700">Urutan</label>
                @if ($division->exists)
                    <input type="number" name="sort_order" min="0" value="{{ old('sort_order', $division->sort_order) }}"
                           class="mt-1 w-full rounded-xl border border-slate-300 px-3 py-2 text-sm focus:border-emerald-500 focus:outline-none">
                @else
                    <input type="number" name="sort_order" readonly value="{{ old('sort_order', $division->sort_order) }}"
                           class="mt-1 w-full cursor-not-allowed rounded-xl border border-slate-200 bg-slate-50 px-3 py-2 text-sm text-slate-600 focus:outline-none">
                    <p class="mt-1 text-xs text-slate-500">Otomatis: urutan divisi terakhir + 1.</p>
                @endif
            </div>
            <div class="sm:col-span-2">
                <label class="block text-sm font-medium text-slate-700">Nama Divisi</label>
                <input name="name" value="{{ old('name', $division->name) }}" required
                       class="mt-1 w-full rounded-xl border border-slate-300 px-3 py-2 text-sm focus:border-emerald-500 focus:outline-none">
            </div>
            <div class="sm:col-span-2">
                <label class="block text-sm font-medium text-slate-700">Nama Kepala Divisi</label>
                <x-employee-select name="head_name" :selected="old('head_name', $division->head_name)" :employees="$employees" />
                <p class="mt-1 text-xs text-slate-500">Daftar diambil dari data karyawan aktif. Belum ada? Tambahkan dulu di menu Pengguna.</p>
            </div>
            <div class="sm:col-span-2">
                <label class="block text-sm font-medium text-slate-700">Deskripsi</label>
                <textarea name="description" rows="3"
                          class="mt-1 w-full rounded-xl border border-slate-300 px-3 py-2 text-sm focus:border-emerald-500 focus:outline-none">{{ old('description', $division->description) }}</textarea>
            </div>
            <label class="flex items-center gap-2 text-sm text-slate-600 sm:col-span-2">
                <input type="checkbox" name="is_active" value="1" @checked(old('is_active', $division->is_active))
                       class="rounded border-slate-300 text-emerald-600 focus:ring-emerald-500">
                Divisi aktif
            </label>
        </div>

        <div class="mt-6 flex items-center gap-3">
            <button type="submit" class="rounded-xl bg-slate-900 px-4 py-2 text-sm font-semibold text-white hover:bg-slate-800">Simpan</button>
            <a href="{{ route('divisions.index') }}" class="text-sm font-medium text-slate-500 hover:text-slate-700">Batal</a>
        </div>
    </form>
@endsection
