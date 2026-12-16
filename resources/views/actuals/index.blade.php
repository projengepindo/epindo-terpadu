@extends('layouts.app')

@section('title', 'Input Realisasi KPI')
@section('subtitle', $department->name.' · '.$period->label)

@section('content')
    <div class="mb-5 flex flex-wrap items-end justify-between gap-3">
        <form method="GET" action="{{ route('actuals.index') }}" class="flex flex-wrap items-end gap-3">
            <div>
                <label class="block text-xs font-medium text-slate-500">Periode</label>
                <select name="period" onchange="this.form.submit()"
                        class="mt-1 rounded-xl border border-slate-300 bg-white px-3 py-2 text-sm shadow-sm focus:border-emerald-500 focus:outline-none">
                    @foreach ($periods as $p)
                        <option value="{{ $p->id }}" @selected($p->id === $period->id)>{{ $p->label }} — {{ $p->status->label() }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label class="block text-xs font-medium text-slate-500">Departemen</label>
                <select name="department" onchange="this.form.submit()"
                        class="mt-1 rounded-xl border border-slate-300 bg-white px-3 py-2 text-sm shadow-sm focus:border-emerald-500 focus:outline-none">
                    @foreach ($departments as $d)
                        <option value="{{ $d->id }}" @selected($d->id === $department->id)>{{ $d->division->name }} — {{ $d->name }}</option>
                    @endforeach
                </select>
            </div>
        </form>

        <div class="flex items-center gap-2">
            <x-badge :color="$period->status->badgeColor()">{{ $period->status->label() }}</x-badge>
            <x-badge :color="$summary['weight_total'] == 100 ? 'emerald' : 'amber'">
                Total bobot {{ number_format($summary['weight_total'], 1, ',', '.') }}%
            </x-badge>
        </div>
    </div>

    @if ($canEdit)
        <details class="mb-5 rounded-2xl bg-white p-4 shadow-sm ring-1 ring-slate-200">
            <summary class="cursor-pointer text-sm font-semibold text-slate-800">Import CSV (fallback tanpa ERP)</summary>
            <p class="mt-1 text-xs text-slate-500">
                Unduh template, isi kolom <span class="font-mono">actual_value</span>, lalu unggah kembali.
                Data masuk sebagai draft dan tidak menimpa realisasi yang sudah disetujui.
            </p>
            <div class="mt-3 flex flex-wrap items-end gap-3">
                <a href="{{ route('actuals.template', ['period' => $period->id, 'department' => $department->id]) }}"
                   class="rounded-xl border border-slate-300 bg-white px-3 py-2 text-xs font-semibold text-slate-700 hover:bg-slate-50">
                    Unduh Template CSV
                </a>
                <form method="POST" action="{{ route('actuals.import') }}" enctype="multipart/form-data" class="flex flex-wrap items-end gap-3">
                    @csrf
                    <input type="hidden" name="period_id" value="{{ $period->id }}">
                    <input type="hidden" name="department_id" value="{{ $department->id }}">
                    <div>
                        <label class="block text-xs font-medium text-slate-500">File CSV</label>
                        <input type="file" name="file" accept=".csv,text/csv" required
                               class="mt-1 block text-xs text-slate-600 file:mr-3 file:rounded-lg file:border-0 file:bg-slate-900 file:px-3 file:py-2 file:text-xs file:font-semibold file:text-white">
                    </div>
                    <button type="submit" class="rounded-xl bg-emerald-600 px-4 py-2 text-xs font-semibold text-white hover:bg-emerald-700">
                        Import CSV
                    </button>
                </form>
            </div>
        </details>
    @endif

    @if (! $canEdit)
        <div class="mb-5 rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-800">
            Anda tidak dapat mengubah realisasi pada periode/departemen ini (periode {{ strtolower($period->status->label()) }} atau bukan departemen Anda). Halaman ini hanya untuk melihat.
        </div>
    @endif

    <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
        <x-stat label="KPI Terisi" :value="$summary['filled_count'].' / '.$summary['kpi_count']"
                :hint="'Kelengkapan '.number_format($summary['completion'], 1, ',', '.').'%'" tone="violet" />
        <x-stat label="Draft" :value="$summary['draft_count']" hint="Belum diajukan" tone="slate" />
        <x-stat label="Menunggu Review" :value="$summary['submitted_count']" hint="Sudah diajukan" tone="amber" />
        <x-stat label="Disetujui" :value="$summary['approved_count']" hint="Terverifikasi atasan" tone="emerald" />
    </div>

    <form method="POST" action="{{ route('actuals.save') }}" enctype="multipart/form-data" class="mt-5">
        @csrf
        <input type="hidden" name="period_id" value="{{ $period->id }}">
        <input type="hidden" name="department_id" value="{{ $department->id }}">

        <div class="overflow-hidden rounded-2xl bg-white shadow-sm ring-1 ring-slate-200">
            <div class="flex flex-wrap items-center justify-between gap-3 border-b border-slate-200 px-5 py-4">
                <div>
                    <p class="text-sm font-semibold text-slate-800">Realisasi {{ $department->name }}</p>
                    <p class="text-xs text-slate-500">Isi nilai aktual sesuai satuan KPI. Kosongkan jika belum ada data.</p>
                </div>
                @if ($canEdit)
                    <button type="submit" name="submit" value="0"
                            class="rounded-xl bg-slate-900 px-4 py-2 text-xs font-semibold text-white hover:bg-slate-800">
                        Simpan Draft
                    </button>
                @endif
            </div>

            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-slate-200 text-sm">
                    <thead class="bg-slate-50 text-left text-xs font-semibold uppercase tracking-wide text-slate-500">
                        <tr>
                            <th class="px-5 py-3">KPI</th>
                            <th class="px-3 py-3 text-right">Bobot</th>
                            <th class="px-3 py-3 text-right">Target</th>
                            <th class="px-3 py-3 text-right">Realisasi</th>
                            <th class="px-5 py-3">Catatan</th>
                            <th class="px-4 py-3">Lampiran (Gambar/PDF)</th>
                            <th class="px-3 py-3 text-right">Pencapaian</th>
                            <th class="px-5 py-3">Status</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @foreach ($summary['items'] as $item)
                            @php
                                $actual = $item['actual'];
                                $editable = $canEdit && (! $actual || $actual->isEditable());
                            @endphp
                            <tr class="{{ $item['status']?->value === 'rejected' ? 'bg-rose-50/40' : 'hover:bg-slate-50/60' }}">
                                <td class="px-5 py-3">
                                    <p class="font-medium text-slate-900">{{ $item['kpi']->name }}</p>
                                    <p class="text-xs text-slate-500">
                                        {{ $item['kpi']->code }} · {{ $item['kpi']->unit }} ·
                                        {{ $item['kpi']->polarity->shortLabel() }}
                                        @if ($item['kpi']->productionLine)
                                            · {{ $item['kpi']->productionLine->name }}
                                        @endif
                                        @if ($actual?->source && $actual->source !== 'manual')
                                            · <span class="text-sky-600">sumber: {{ strtoupper($actual->source) }}</span>
                                        @endif
                                    </p>
                                    @if ($actual?->review_note)
                                        <p class="mt-1 text-xs text-rose-600">Catatan reviewer: {{ $actual->review_note }}</p>
                                    @endif
                                </td>
                                <td class="px-3 py-3 text-right text-slate-600">{{ number_format($item['weight'], 1, ',', '.') }}%</td>
                                <td class="px-3 py-3 text-right text-slate-600">{{ $item['target'] !== null ? number_format($item['target'], 2, ',', '.') : '—' }}</td>
                                <td class="px-3 py-3 text-right">
                                    @if ($editable)
                                        <input type="hidden" name="rows[{{ $loop->index }}][kpi_id]" value="{{ $item['kpi']->id }}">
                                        <input type="number" step="any" name="rows[{{ $loop->index }}][actual_value]"
                                               value="{{ $item['value'] !== null ? $item['value'] : '' }}"
                                               class="w-28 rounded-lg border border-slate-300 px-2 py-1.5 text-right text-sm focus:border-emerald-500 focus:outline-none focus:ring-2 focus:ring-emerald-500/20">
                                    @else
                                        <span class="font-medium text-slate-900">{{ $item['value'] !== null ? number_format($item['value'], 2, ',', '.') : '—' }}</span>
                                    @endif
                                </td>
                                <td class="px-5 py-3">
                                    @if ($editable)
                                        <input type="text" name="rows[{{ $loop->index }}][note]" value="{{ $actual?->note }}"
                                               placeholder="Opsional"
                                               class="w-full min-w-40 rounded-lg border border-slate-300 px-2 py-1.5 text-sm focus:border-emerald-500 focus:outline-none focus:ring-2 focus:ring-emerald-500/20">
                                    @else
                                        <span class="text-xs text-slate-500">{{ $actual?->note ?: '—' }}</span>
                                    @endif
                                </td>
                                <td class="px-4 py-3">
                                    @if ($editable)
                                        <div class="flex flex-col gap-1.5 min-w-44">
                                            <label class="inline-flex w-fit cursor-pointer items-center gap-1.5 rounded-lg border border-slate-300 bg-white px-2.5 py-1.5 text-xs font-semibold text-slate-700 shadow-2xs transition hover:border-emerald-500 hover:bg-emerald-50 hover:text-emerald-700">
                                                <svg class="h-3.5 w-3.5 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                                    <path stroke-linecap="round" stroke-linejoin="round" d="M4 16v2a2 2 0 002 2h12a2 2 0 002-2v-2M7 10l5-5m0 0l5 5m-5-5v12" />
                                                </svg>
                                                <span>{{ $actual?->hasEvidence() ? 'Ganti File' : 'Upload Gambar/PDF' }}</span>
                                                <input type="file"
                                                       name="rows[{{ $loop->index }}][evidence]"
                                                       accept="image/*,.pdf,application/pdf"
                                                       class="sr-only"
                                                       onchange="const el = this.closest('div').querySelector('[data-file-name]'); if (el) { el.textContent = this.files[0] ? this.files[0].name : ''; el.classList.toggle('hidden', !this.files[0]); }">
                                            </label>
                                            <span data-file-name class="hidden max-w-44 truncate text-[11px] font-medium text-emerald-700"></span>

                                            @if ($actual?->hasEvidence())
                                                <div class="flex items-center gap-2 text-[11px]">
                                                    <a href="{{ route('actuals.evidence', $actual) }}" target="_blank" rel="noopener"
                                                       title="{{ $actual->evidence_name }}"
                                                       class="inline-flex max-w-36 items-center gap-1 truncate font-medium text-sky-600 hover:text-sky-800 hover:underline">
                                                        <span>{{ str_ends_with(strtolower((string) $actual->evidence_name), '.pdf') ? 'PDF' : 'IMG' }}:</span>
                                                        <span class="truncate">{{ $actual->evidence_name ?: 'Lihat Lampiran' }}</span>
                                                    </a>
                                                    <label class="inline-flex cursor-pointer items-center gap-1 text-rose-600 hover:text-rose-800">
                                                        <input type="checkbox" name="rows[{{ $loop->index }}][remove_evidence]" value="1" class="h-3 w-3 rounded border-slate-300 text-rose-600">
                                                        <span>Hapus</span>
                                                    </label>
                                                </div>
                                            @endif
                                        </div>
                                    @elseif ($actual?->hasEvidence())
                                        <a href="{{ route('actuals.evidence', $actual) }}" target="_blank" rel="noopener"
                                           title="{{ $actual->evidence_name }}"
                                           class="inline-flex max-w-40 items-center gap-1 rounded-lg bg-sky-50 px-2.5 py-1 text-xs font-medium text-sky-700 ring-1 ring-sky-200 hover:bg-sky-100">
                                            <span class="truncate">{{ $actual->evidence_name ?: 'Lihat Lampiran' }}</span>
                                        </a>
                                    @else
                                        <span class="text-xs text-slate-400">—</span>
                                    @endif
                                </td>
                                <td class="px-3 py-3 text-right">
                                    @if ($item['achievement_percent'] !== null)
                                        <span class="font-semibold {{ $item['achievement_percent'] >= 100 ? 'text-emerald-700' : ($item['achievement_percent'] >= 90 ? 'text-amber-600' : 'text-rose-600') }}">
                                            {{ number_format($item['achievement_percent'], 1, ',', '.') }}%
                                        </span>
                                    @else
                                        <span class="text-slate-400">—</span>
                                    @endif
                                </td>
                                <td class="px-5 py-3">
                                    @if ($item['status'])
                                        <x-badge :color="$item['status']->badgeColor()">{{ $item['status']->label() }}</x-badge>
                                    @else
                                        <x-badge color="zinc">Belum diisi</x-badge>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            @if ($canEdit)
                <div class="flex flex-wrap items-center justify-between gap-3 border-t border-slate-200 bg-slate-50 px-5 py-4">
                    <p class="text-xs text-slate-500">Draft bisa diubah kapan saja selama periode masih terbuka. Setelah diajukan, hanya atasan yang dapat menyetujui.</p>
                    <div class="flex gap-2">
                        <button type="submit" name="submit" value="0"
                                class="rounded-xl border border-slate-300 bg-white px-4 py-2 text-xs font-semibold text-slate-700 hover:bg-slate-100">
                            Simpan Draft
                        </button>
                        <button type="submit" name="submit" value="1"
                                class="rounded-xl bg-emerald-600 px-4 py-2 text-xs font-semibold text-white hover:bg-emerald-700">
                            Simpan &amp; Ajukan
                        </button>
                    </div>
                </div>
            @endif
        </div>
    </form>

    @if ($canEdit && $summary['draft_count'] + $summary['rejected_count'] > 0)
        <form method="POST" action="{{ route('actuals.submit') }}" class="mt-3">
            @csrf
            <input type="hidden" name="period_id" value="{{ $period->id }}">
            <input type="hidden" name="department_id" value="{{ $department->id }}">
            <button type="submit" class="text-xs font-semibold text-emerald-700 hover:text-emerald-900">
                Ajukan semua draft &amp; yang ditolak ({{ $summary['draft_count'] + $summary['rejected_count'] }}) →
            </button>
        </form>
    @endif
@endsection
