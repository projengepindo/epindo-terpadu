@extends('layouts.app')

@section('title', $kpi->exists ? 'Edit KPI' : 'Tambah KPI')
@section('subtitle', $kpi->exists ? $kpi->code.' — '.$kpi->name : 'Definisi KPI baru')

@section('content')
    <form method="POST" action="{{ $kpi->exists ? route('kpis.update', $kpi) : route('kpis.store') }}"
          class="max-w-3xl rounded-2xl bg-white p-6 shadow-sm ring-1 ring-slate-200">
        @csrf
        @if ($kpi->exists) @method('PUT') @endif

        <div class="grid gap-4 sm:grid-cols-6">
            <div class="sm:col-span-4">
                <label class="block text-sm font-medium text-slate-700">Departemen</label>
                <select name="department_id" required class="mt-1 w-full rounded-xl border border-slate-300 px-3 py-2 text-sm focus:border-emerald-500 focus:outline-none">
                    @foreach ($departments->groupBy('division_id') as $items)
                        <optgroup label="{{ $items->first()->division->name }}">
                            @foreach ($items as $department)
                                <option value="{{ $department->id }}" @selected(old('department_id', $kpi->department_id) == $department->id)>{{ $department->name }}</option>
                            @endforeach
                        </optgroup>
                    @endforeach
                </select>
            </div>
            <div class="sm:col-span-2">
                <label class="block text-sm font-medium text-slate-700">Kode KPI</label>
                <input name="code" value="{{ old('code', $kpi->code) }}" required placeholder="PLT-01"
                       class="mt-1 w-full rounded-xl border border-slate-300 px-3 py-2 text-sm uppercase focus:border-emerald-500 focus:outline-none">
            </div>
            <div class="sm:col-span-3">
                <label class="block text-sm font-medium text-slate-700">Line Produksi (opsional)</label>
                <select name="production_line_id" class="mt-1 w-full rounded-xl border border-slate-300 px-3 py-2 text-sm focus:border-emerald-500 focus:outline-none">
                    <option value="">— Tidak spesifik line —</option>
                    @foreach ($productionLines as $line)
                        <option value="{{ $line->id }}" @selected(old('production_line_id', $kpi->production_line_id) == $line->id)>{{ $line->name }} ({{ $line->code }})</option>
                    @endforeach
                </select>
            </div>

            <div class="sm:col-span-6">
                <label class="block text-sm font-medium text-slate-700">Nama KPI</label>
                <input name="name" value="{{ old('name', $kpi->name) }}" required
                       class="mt-1 w-full rounded-xl border border-slate-300 px-3 py-2 text-sm focus:border-emerald-500 focus:outline-none">
            </div>

            <div class="sm:col-span-2">
                <label class="block text-sm font-medium text-slate-700">Perspektif</label>
                <select name="perspective" class="mt-1 w-full rounded-xl border border-slate-300 px-3 py-2 text-sm focus:border-emerald-500 focus:outline-none">
                    @foreach ($perspectives as $value => $label)
                        <option value="{{ $value }}" @selected(old('perspective', $kpi->perspective) === $value)>{{ $label }}</option>
                    @endforeach
                </select>
            </div>
            <div class="sm:col-span-2">
                <label class="block text-sm font-medium text-slate-700">Satuan</label>
                <input name="unit" value="{{ old('unit', $kpi->unit) }}" required placeholder="%, jam, kg/m²"
                       class="mt-1 w-full rounded-xl border border-slate-300 px-3 py-2 text-sm focus:border-emerald-500 focus:outline-none">
            </div>
            <div class="sm:col-span-2">
                <label class="block text-sm font-medium text-slate-700">Polaritas</label>
                <select name="polarity" class="mt-1 w-full rounded-xl border border-slate-300 px-3 py-2 text-sm focus:border-emerald-500 focus:outline-none">
                    @foreach ($polarities as $polarity)
                        <option value="{{ $polarity->value }}" @selected(old('polarity', $kpi->polarity?->value) === $polarity->value)>{{ $polarity->label() }}</option>
                    @endforeach
                </select>
            </div>

            <div class="sm:col-span-2">
                <label class="block text-sm font-medium text-slate-700">Bobot (%)</label>
                <input type="number" step="0.01" min="0" max="100" name="weight" value="{{ old('weight', $kpi->weight) }}" required
                       class="mt-1 w-full rounded-xl border border-slate-300 px-3 py-2 text-sm focus:border-emerald-500 focus:outline-none">
            </div>
            <div class="sm:col-span-2">
                <label class="block text-sm font-medium text-slate-700">Target Default</label>
                <input type="number" step="0.0001" name="default_target" value="{{ old('default_target', $kpi->default_target) }}"
                       class="mt-1 w-full rounded-xl border border-slate-300 px-3 py-2 text-sm focus:border-emerald-500 focus:outline-none">
            </div>
            <div class="sm:col-span-2">
                <label class="block text-sm font-medium text-slate-700">Cap Pencapaian (%)</label>
                <input type="number" step="0.01" min="100" max="500" name="cap_percent" value="{{ old('cap_percent', $kpi->cap_percent) }}"
                       class="mt-1 w-full rounded-xl border border-slate-300 px-3 py-2 text-sm focus:border-emerald-500 focus:outline-none">
                <p class="mt-1 text-[11px] text-slate-400">Batas atas pencapaian sebelum dikali bobot.</p>
            </div>

            <div class="sm:col-span-2">
                <label class="block text-sm font-medium text-slate-700">Frekuensi</label>
                <select name="frequency" class="mt-1 w-full rounded-xl border border-slate-300 px-3 py-2 text-sm focus:border-emerald-500 focus:outline-none">
                    <option value="monthly" @selected(old('frequency', $kpi->frequency) === 'monthly')>Bulanan</option>
                    <option value="quarterly" @selected(old('frequency', $kpi->frequency) === 'quarterly')>Triwulan</option>
                </select>
            </div>
            <div class="sm:col-span-2">
                <label class="block text-sm font-medium text-slate-700">Sumber Data</label>
                <select name="data_source" class="mt-1 w-full rounded-xl border border-slate-300 px-3 py-2 text-sm focus:border-emerald-500 focus:outline-none">
                    @foreach (['manual' => 'Manual', 'import' => 'Import CSV', 'api' => 'REST API', 'machine' => 'Mesin / PLC', 'erp' => 'ERP (read-only)'] as $value => $label)
                        <option value="{{ $value }}" @selected(old('data_source', $kpi->data_source) === $value)>{{ $label }}</option>
                    @endforeach
                </select>
            </div>
            <div class="sm:col-span-2">
                <label class="block text-sm font-medium text-slate-700">Urutan</label>
                <input type="number" min="0" name="sort_order" value="{{ old('sort_order', $kpi->sort_order) }}"
                       class="mt-1 w-full rounded-xl border border-slate-300 px-3 py-2 text-sm focus:border-emerald-500 focus:outline-none">
            </div>

            <div class="sm:col-span-6">
                <label class="block text-sm font-medium text-slate-700">Formula / Cara Ukur</label>
                <input name="formula_note" value="{{ old('formula_note', $kpi->formula_note) }}" placeholder="Contoh: unit reject / unit diproses x 100"
                       class="mt-1 w-full rounded-xl border border-slate-300 px-3 py-2 text-sm focus:border-emerald-500 focus:outline-none">
            </div>
            <div class="sm:col-span-6">
                <label class="block text-sm font-medium text-slate-700">Deskripsi</label>
                <textarea name="description" rows="3"
                          class="mt-1 w-full rounded-xl border border-slate-300 px-3 py-2 text-sm focus:border-emerald-500 focus:outline-none">{{ old('description', $kpi->description) }}</textarea>
            </div>

            <label class="flex items-center gap-2 text-sm text-slate-600 sm:col-span-6">
                <input type="checkbox" name="is_active" value="1" @checked(old('is_active', $kpi->is_active))
                       class="rounded border-slate-300 text-emerald-600 focus:ring-emerald-500">
                KPI aktif (dihitung dalam skor)
            </label>
        </div>

        <div class="mt-6 flex items-center gap-3">
            <button type="submit" class="rounded-xl bg-slate-900 px-4 py-2 text-sm font-semibold text-white hover:bg-slate-800">Simpan</button>
            <a href="{{ route('kpis.index', ['department' => $kpi->department_id]) }}" class="text-sm font-medium text-slate-500 hover:text-slate-700">Batal</a>
        </div>
    </form>
@endsection
