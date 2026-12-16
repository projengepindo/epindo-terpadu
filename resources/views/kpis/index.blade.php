@extends('layouts.app')

@section('title', 'KPI')
@section('subtitle', 'Definisi, bobot, target, dan polaritas KPI')

@section('content')
    @php $canManage = auth()->user()->canManageMaster(); @endphp
    <div class="mb-4 flex flex-wrap items-end justify-between gap-3">
        <form method="GET" action="{{ route('kpis.index') }}" class="flex flex-wrap items-end gap-2">
            <select name="division" onchange="this.form.submit()" class="rounded-xl border border-slate-300 bg-white px-3 py-2 text-sm focus:border-emerald-500 focus:outline-none">
                <option value="">Semua divisi</option>
                @foreach ($divisions as $division)
                    <option value="{{ $division->id }}" @selected(request('division') == $division->id)>{{ $division->name }}</option>
                @endforeach
            </select>
            <select name="department" onchange="this.form.submit()" class="rounded-xl border border-slate-300 bg-white px-3 py-2 text-sm focus:border-emerald-500 focus:outline-none">
                <option value="">Semua departemen</option>
                @foreach ($departments as $department)
                    <option value="{{ $department->id }}" @selected(request('department') == $department->id)>{{ $department->name }}</option>
                @endforeach
            </select>
            <input name="q" value="{{ request('q') }}" placeholder="Cari nama / kode KPI"
                   class="rounded-xl border border-slate-300 px-3 py-2 text-sm focus:border-emerald-500 focus:outline-none">
            <button class="rounded-xl border border-slate-300 bg-white px-4 py-2 text-sm font-semibold text-slate-700 hover:bg-slate-50">Cari</button>
        </form>

        @if ($canManage)
            <div class="flex flex-wrap items-center gap-2">
                <a href="{{ route('kpis.import.template', ['department' => request('department')]) }}"
                   class="rounded-xl border border-emerald-300 bg-emerald-50 px-3.5 py-2 text-sm font-semibold text-emerald-800 hover:bg-emerald-100">
                    ↓ Template Excel
                </a>
                <button type="button" onclick="openKpiImportModal()"
                        class="rounded-xl border border-indigo-300 bg-indigo-50 px-3.5 py-2 text-sm font-semibold text-indigo-800 hover:bg-indigo-100">
                    ↑ Import Excel KPI
                </button>
                <a href="{{ route('kpis.create', ['department' => request('department')]) }}"
                   class="rounded-xl bg-slate-900 px-4 py-2 text-sm font-semibold text-white hover:bg-slate-800">+ Tambah KPI</a>
            </div>
        @else
            <span class="rounded-full bg-slate-100 px-3 py-1 text-xs font-medium text-slate-500">Mode lihat (read-only)</span>
        @endif
    </div>

    @if (session('kpi_import_errors'))
        <div class="mb-5 rounded-2xl border border-rose-200 bg-rose-50 p-4 text-sm text-rose-900">
            <p class="font-semibold">Pemeriksaan format / data Excel KPI gagal — tidak ada data yang dimasukkan ke database:</p>
            <ul class="mt-2 max-h-56 list-inside list-disc space-y-0.5 overflow-y-auto text-xs">
                @foreach (session('kpi_import_errors') as $err)
                    <li>{{ $err }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    @if (session('kpi_import_warnings'))
        <div class="mb-5 rounded-2xl border border-amber-200 bg-amber-50 p-4 text-sm text-amber-900">
            <p class="font-semibold">Catatan bobot departemen setelah pemeriksaan:</p>
            <ul class="mt-1 list-inside list-disc space-y-0.5 text-xs">
                @foreach (session('kpi_import_warnings') as $warn)
                    <li>{{ $warn }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    @forelse ($kpis as $departmentId => $group)
        @php
            $department = $group->first()->department;
            $totalWeight = $group->sum(fn ($k) => (float) $k->weight);
        @endphp
        <div class="mb-5 overflow-hidden rounded-2xl bg-white shadow-sm ring-1 ring-slate-200">
            <div class="flex flex-wrap items-center justify-between gap-3 border-b border-slate-200 px-5 py-4">
                <div>
                    <p class="text-sm font-semibold text-slate-900">{{ $department->name }}</p>
                    <p class="text-xs text-slate-500">{{ $department->division->name }} · {{ $group->count() }} KPI</p>
                </div>
                <div class="flex items-center gap-2">
                    <x-badge :color="abs($totalWeight - 100) < 0.01 ? 'emerald' : 'amber'">
                        Total bobot {{ number_format($totalWeight, 1, ',', '.') }}%
                    </x-badge>
                    @if ($canManage)
                        <a href="{{ route('kpis.create', ['department' => $department->id]) }}"
                           class="rounded-lg border border-slate-300 px-3 py-1.5 text-xs font-semibold text-slate-700 hover:bg-slate-50">+ KPI</a>
                    @endif
                </div>
            </div>
            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-slate-200 text-sm">
                    <thead class="bg-slate-50 text-left text-xs font-semibold uppercase tracking-wide text-slate-500">
                        <tr>
                            <th class="px-5 py-3">Kode</th>
                            <th class="px-5 py-3">Nama KPI</th>
                            <th class="px-3 py-3">Perspektif</th>
                            <th class="px-3 py-3">Satuan</th>
                            <th class="px-3 py-3">Polaritas</th>
                            <th class="px-3 py-3 text-right">Bobot</th>
                            <th class="px-3 py-3 text-right">Target</th>
                            <th class="px-3 py-3">Sumber</th>
                            <th class="px-5 py-3 text-right">Aksi</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @foreach ($group as $kpi)
                            <tr class="hover:bg-slate-50/60">
                                <td class="px-5 py-3 font-mono text-xs text-slate-500">{{ $kpi->code }}</td>
                                <td class="px-5 py-3">
                                    <p class="font-medium text-slate-900">{{ $kpi->name }}</p>
                                    @if ($kpi->productionLine)
                                        <p class="text-xs font-medium text-indigo-600">{{ $kpi->productionLine->name }}</p>
                                    @endif
                                    @if ($kpi->formula_note)
                                        <p class="max-w-md truncate text-xs text-slate-400" title="{{ $kpi->formula_note }}">{{ $kpi->formula_note }}</p>
                                    @endif
                                </td>
                                <td class="px-3 py-3 text-xs text-slate-600">{{ $kpi->perspectiveLabel() }}</td>
                                <td class="px-3 py-3 text-xs text-slate-600">{{ $kpi->unit }}</td>
                                <td class="px-3 py-3">
                                    <x-badge :color="$kpi->polarity->value === 'min' ? 'rose' : ($kpi->polarity->value === 'stabilize' ? 'amber' : 'emerald')">
                                        {{ $kpi->polarity->shortLabel() }}
                                    </x-badge>
                                </td>
                                <td class="px-3 py-3 text-right text-slate-600">{{ number_format($kpi->weight, 1, ',', '.') }}%</td>
                                <td class="px-3 py-3 text-right text-slate-600">{{ $kpi->default_target !== null ? number_format($kpi->default_target, 2, ',', '.') : '—' }}</td>
                                <td class="px-3 py-3 text-xs text-slate-500">
                                    <span>{{ $kpi->data_source }}</span>
                                    @if ($kpi->erpMapping)
                                        <span class="ml-1 text-[11px] text-sky-600" title="Pemetaan ERP: {{ $kpi->erpMapping->code }}">ERP ✓</span>
                                    @endif
                                </td>
                                <td class="px-5 py-3">
                                    <div class="flex items-center justify-end gap-3">
                                        @unless ($kpi->is_active)
                                            <x-badge color="zinc">Nonaktif</x-badge>
                                        @endunless
                                        @if ($canManage)
                                            <a href="{{ route('kpis.edit', $kpi) }}" class="text-xs font-semibold text-slate-700 hover:text-slate-900">Edit</a>
                                            <form method="POST" action="{{ route('kpis.destroy', $kpi) }}" onsubmit="return confirm('Hapus KPI {{ $kpi->code }}?')">
                                                @csrf @method('DELETE')
                                                <button type="submit" class="text-xs font-semibold text-rose-600 hover:text-rose-800">Hapus</button>
                                            </form>
                                        @endif
                                    </div>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    @empty
        <div class="rounded-2xl border border-dashed border-slate-300 bg-white p-10 text-center text-sm text-slate-500">
            Tidak ada KPI pada filter ini.
        </div>
    @endforelse

    @if ($canManage)
        <div id="kpi-import-modal" class="fixed inset-0 z-50 hidden items-center justify-center bg-slate-900/60 p-4">
            <div class="w-full max-w-lg rounded-2xl bg-white p-5 shadow-2xl ring-1 ring-slate-200 space-y-4">
                <div class="flex items-center justify-between border-b border-slate-200 pb-3">
                    <div>
                        <h3 class="text-sm font-bold text-slate-900">Import Master KPI dari Excel (.xlsx / .xls)</h3>
                        <p class="text-xs text-slate-500">Format kolom dan isi data diperiksa penuh sebelum masuk database.</p>
                    </div>
                    <button type="button" onclick="closeKpiImportModal()" class="text-slate-400 hover:text-slate-700 font-bold text-sm">✕</button>
                </div>

                <div class="rounded-xl border border-slate-200 bg-slate-50 p-3 text-xs text-slate-600 space-y-1">
                    <p class="font-semibold text-slate-800">Aturan Pemeriksaan Otomatis:</p>
                    <ul class="list-inside list-disc space-y-0.5">
                        <li>Baris 1 pada sheet <code class="font-mono">KPI</code> wajib sama persis dengan <strong>Template Excel</strong> (14 kolom).</li>
                        <li>Kode departemen, kode line, perspektif, polaritas, frekuensi, sumber data, bobot (0–100), dan duplikat kode diperiksa sebelum simpan.</li>
                        <li>Jika ada 1 saja baris tidak sesuai format, seluruh impor ditolak (0 baris masuk database).</li>
                    </ul>
                </div>

                <form method="POST" action="{{ route('kpis.import') }}" enctype="multipart/form-data" class="space-y-3 text-xs">
                    @csrf
                    <input type="hidden" name="division" value="{{ request('division') }}">
                    <input type="hidden" name="department" value="{{ request('department') }}">
                    <input type="hidden" name="q" value="{{ request('q') }}">
                    <div>
                        <label class="block font-semibold text-slate-700 mb-1">File Excel KPI (.xlsx / .xls) *</label>
                        <input type="file" name="file" accept=".xlsx,.xls" required
                               class="w-full rounded-xl border border-slate-300 bg-white px-3 py-2 text-xs file:mr-3 file:rounded-lg file:border-0 file:bg-slate-900 file:px-3 file:py-1.5 file:text-xs file:font-semibold file:text-white">
                    </div>
                    <label class="flex items-center gap-2 text-slate-700">
                        <input type="checkbox" name="dry_run" value="1" class="rounded border-slate-300 text-indigo-600 focus:ring-indigo-500">
                        <span>Cek kesesuaian format &amp; data saja (dry-run, belum simpan ke database)</span>
                    </label>
                    <div class="flex items-center justify-between pt-2 border-t border-slate-200">
                        <a href="{{ route('kpis.import.template', ['department' => request('department')]) }}"
                           class="font-semibold text-emerald-700 hover:underline">↓ Unduh Template Excel</a>
                        <div class="flex gap-2">
                            <button type="button" onclick="closeKpiImportModal()" class="rounded-xl border border-slate-300 px-3.5 py-2 font-semibold text-slate-600 hover:bg-slate-50">Batal</button>
                            <button type="submit" class="rounded-xl bg-indigo-600 px-4 py-2 font-semibold text-white hover:bg-indigo-700">Periksa &amp; Import</button>
                        </div>
                    </div>
                </form>
            </div>
        </div>
        <script>
            function openKpiImportModal() {
                const m = document.getElementById('kpi-import-modal');
                if (!m) return;
                m.classList.remove('hidden');
                m.classList.add('flex');
            }
            function closeKpiImportModal() {
                const m = document.getElementById('kpi-import-modal');
                if (!m) return;
                m.classList.add('hidden');
                m.classList.remove('flex');
            }
        </script>
    @endif
@endsection
