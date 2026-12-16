@extends('layouts.app')

@section('title', $department->exists ? 'Edit Departemen' : 'Tambah Departemen')
@section('subtitle', 'Data induk departemen')

@section('content')
    <form method="POST" action="{{ $department->exists ? route('departments.update', $department) : route('departments.store') }}"
          class="max-w-2xl rounded-2xl bg-white p-6 shadow-sm ring-1 ring-slate-200">
        @csrf
        @if ($department->exists) @method('PUT') @endif

        <div class="grid gap-4 sm:grid-cols-2">
            <div class="sm:col-span-2">
                <label class="block text-sm font-medium text-slate-700">Divisi</label>
                <select name="division_id" required class="mt-1 w-full rounded-xl border border-slate-300 px-3 py-2 text-sm focus:border-emerald-500 focus:outline-none">
                    @foreach ($divisions as $division)
                        <option value="{{ $division->id }}" @selected(old('division_id', $department->division_id) == $division->id)>{{ $division->name }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label class="block text-sm font-medium text-slate-700">Kode</label>
                <input name="code" value="{{ old('code', $department->code) }}" required
                       class="mt-1 w-full rounded-xl border border-slate-300 px-3 py-2 text-sm uppercase focus:border-emerald-500 focus:outline-none">
            </div>
            <div>
                <label class="block text-sm font-medium text-slate-700">Urutan</label>
                @if ($department->exists)
                    <input type="number" name="sort_order" min="0" value="{{ old('sort_order', $department->sort_order) }}"
                           class="mt-1 w-full rounded-xl border border-slate-300 px-3 py-2 text-sm focus:border-emerald-500 focus:outline-none">
                @else
                    <input type="number" name="sort_order" readonly value="{{ old('sort_order', $department->sort_order) }}"
                           class="mt-1 w-full cursor-not-allowed rounded-xl border border-slate-200 bg-slate-50 px-3 py-2 text-sm text-slate-600 focus:outline-none">
                    <p class="mt-1 text-xs text-slate-500">Otomatis: urutan terakhir pada divisi ini + 1.</p>
                @endif
            </div>
            <div class="sm:col-span-2">
                <label class="block text-sm font-medium text-slate-700">Nama Departemen</label>
                <input name="name" value="{{ old('name', $department->name) }}" required
                       class="mt-1 w-full rounded-xl border border-slate-300 px-3 py-2 text-sm focus:border-emerald-500 focus:outline-none">
            </div>
            <div class="sm:col-span-2">
                <label class="block text-sm font-medium text-slate-700">Nama Kepala Departemen</label>
                <x-employee-select name="head_name" :selected="old('head_name', $department->head_name)" :employees="$employees" />
                <p class="mt-1 text-xs text-slate-500">Daftar diambil langsung dari data karyawan aktif HRD (<code>project_epindo.karyawan_all</code>).</p>
            </div>
            <div class="sm:col-span-2">
                <label class="block text-sm font-medium text-slate-700">Deskripsi</label>
                <textarea name="description" rows="3"
                          class="mt-1 w-full rounded-xl border border-slate-300 px-3 py-2 text-sm focus:border-emerald-500 focus:outline-none">{{ old('description', $department->description) }}</textarea>
            </div>
            <label class="flex items-center gap-2 text-sm text-slate-600 sm:col-span-2">
                <input type="checkbox" name="is_active" value="1" @checked(old('is_active', $department->is_active))
                       class="rounded border-slate-300 text-emerald-600 focus:ring-emerald-500">
                Departemen aktif
            </label>
        </div>

        <div class="mt-6 flex items-center gap-3">
            <button type="submit" class="rounded-xl bg-slate-900 px-4 py-2 text-sm font-semibold text-white hover:bg-slate-800">Simpan</button>
            <a href="{{ route('departments.index') }}" class="text-sm font-medium text-slate-500 hover:text-slate-700">Batal</a>
        </div>
    </form>

    @unless ($department->exists)
        <script>
            (() => {
                const nextByDivision = @json($nextSortOrderByDivision);
                const division = document.querySelector('select[name="division_id"]');
                const order = document.querySelector('input[name="sort_order"]');
                if (!division || !order) return;

                division.addEventListener('change', () => {
                    const next = nextByDivision[division.value];
                    if (next !== undefined) order.value = next;
                });
            })();
        </script>
    @endunless
@endsection
