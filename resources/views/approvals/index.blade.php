@extends('layouts.app')

@section('title', 'Persetujuan Realisasi')
@section('subtitle', $period->label.' · '.$total.' realisasi')

@section('content')
    <div class="mb-5 flex flex-wrap items-end justify-between gap-3">
        <form method="GET" action="{{ route('approvals.index') }}" class="flex flex-wrap items-end gap-3">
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
                <label class="block text-xs font-medium text-slate-500">Status</label>
                <select name="status" onchange="this.form.submit()"
                        class="mt-1 rounded-xl border border-slate-300 bg-white px-3 py-2 text-sm shadow-sm focus:border-emerald-500 focus:outline-none">
                    <option value="all" @selected($status === 'all')>Semua</option>
                    @foreach ($statuses as $s)
                        <option value="{{ $s->value }}" @selected($status === $s->value)>{{ $s->label() }}</option>
                    @endforeach
                </select>
            </div>
        </form>

        <x-badge :color="$period->status->badgeColor()">{{ $period->status->label() }}</x-badge>
    </div>

    @if ($grouped->isEmpty())
        <div class="rounded-2xl border border-dashed border-slate-300 bg-white p-10 text-center">
            <p class="text-sm font-medium text-slate-700">Tidak ada realisasi pada filter ini</p>
            <p class="mt-1 text-xs text-slate-500">Realisasi yang diajukan staf akan muncul di sini untuk direview.</p>
        </div>
    @else
        <div class="space-y-5">
            @foreach ($grouped as $departmentName => $actuals)
                <div class="overflow-hidden rounded-2xl bg-white shadow-sm ring-1 ring-slate-200">
                    <div class="flex items-center justify-between border-b border-slate-200 px-5 py-4">
                        <div>
                            <p class="text-sm font-semibold text-slate-800">{{ $departmentName }}</p>
                            <p class="text-xs text-slate-500">{{ $actuals->first()->kpi->department->division->name }} · {{ $actuals->count() }} realisasi</p>
                        </div>
                    </div>

                    <div class="divide-y divide-slate-100">
                        @foreach ($actuals as $actual)
                            <div class="flex flex-col gap-3 px-5 py-4 sm:flex-row sm:items-center sm:justify-between">
                                <div class="min-w-0 flex-1">
                                    <div class="flex flex-wrap items-center gap-2">
                                        <p class="font-medium text-slate-900">{{ $actual->kpi->name }}</p>
                                        <x-badge :color="$actual->status->badgeColor()">{{ $actual->status->label() }}</x-badge>
                                    </div>
                                    <p class="mt-1 text-xs text-slate-500">
                                        {{ $actual->kpi->code }} · target {{ number_format((float) ($actual->kpi->targetFor($period) ?? 0), 2, ',', '.') }} {{ $actual->kpi->unit }}
                                        · realisasi <span class="font-semibold text-slate-700">{{ number_format((float) $actual->actual_value, 2, ',', '.') }}</span>
                                        @if ($actual->note) · {{ $actual->note }} @endif
                                    </p>
                                    <p class="mt-0.5 text-xs text-slate-400">
                                        Diajukan {{ $actual->submitter?->name ?? 'sistem/integrasi' }}
                                        pada {{ $actual->submitted_at?->locale('id')->translatedFormat('d M Y H:i') ?? '—' }}
                                        @if ($actual->reviewer) · direview {{ $actual->reviewer->name }} @endif
                                    </p>
                                    @if ($actual->hasEvidence())
                                        <div class="mt-1.5">
                                            <a href="{{ route('actuals.evidence', $actual) }}" target="_blank" rel="noopener"
                                               class="inline-flex items-center gap-1 rounded-lg border border-sky-200 bg-sky-50 px-2.5 py-1 text-xs font-medium text-sky-700 hover:bg-sky-100">
                                                <svg class="h-3.5 w-3.5 shrink-0" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                                                    <path stroke-linecap="round" stroke-linejoin="round" d="M15.172 7l-6.586 6.586a2 2 0 102.828 2.828l6.414-6.586a4 4 0 00-5.656-5.656l-6.415 6.585a6 6 0 108.486 8.486L20.5 13"/>
                                                </svg>
                                                <span>Lampiran: {{ $actual->evidence_name ?: 'Lihat File' }}</span>
                                            </a>
                                        </div>
                                    @endif
                                    @if ($actual->hasEvidence())
                                        <p class="mt-1">
                                            <a href="{{ route('actuals.evidence', $actual) }}" target="_blank" rel="noopener"
                                               class="inline-flex items-center gap-1 rounded-lg bg-sky-50 px-2.5 py-1 text-xs font-medium text-sky-700 ring-1 ring-sky-200 hover:bg-sky-100">
                                                Lampiran: {{ $actual->evidence_name ?: 'Lihat File' }}
                                            </a>
                                        </p>
                                    @endif
                                    @if ($actual->review_note)
                                        <p class="mt-1 text-xs text-rose-600">Catatan: {{ $actual->review_note }}</p>
                                    @endif
                                </div>

                                @if ($actual->status === \App\Enums\ActualStatus::Submitted)
                                    <div class="flex shrink-0 items-start gap-2">
                                        <form method="POST" action="{{ route('approvals.approve', $actual) }}">
                                            @csrf
                                            <button type="submit" class="rounded-xl bg-emerald-600 px-4 py-2 text-xs font-semibold text-white hover:bg-emerald-700">
                                                Setujui
                                            </button>
                                        </form>

                                        <details class="group">
                                            <summary class="cursor-pointer list-none rounded-xl border border-rose-200 bg-white px-4 py-2 text-xs font-semibold text-rose-700 hover:bg-rose-50">
                                                Tolak
                                            </summary>
                                            <form method="POST" action="{{ route('approvals.reject', $actual) }}" class="mt-2 w-64 rounded-xl border border-rose-200 bg-rose-50 p-3">
                                                @csrf
                                                <label class="block text-xs font-medium text-rose-800">Alasan penolakan</label>
                                                <textarea name="review_note" rows="2" required
                                                          class="mt-1 w-full rounded-lg border border-rose-300 px-2 py-1.5 text-xs focus:border-rose-500 focus:outline-none"></textarea>
                                                <button type="submit" class="mt-2 w-full rounded-lg bg-rose-600 px-3 py-1.5 text-xs font-semibold text-white hover:bg-rose-700">
                                                    Kirim penolakan
                                                </button>
                                            </form>
                                        </details>
                                    </div>
                                @endif
                            </div>
                        @endforeach
                    </div>
                </div>
            @endforeach
        </div>
    @endif

    @include('partials.digital-signature-panel', [
        'docType' => 'kpi_approval',
        'docId' => ($period?->year ?? date('Y')).'-'.($period?->month ?? date('n')),
        'docLabel' => 'Persetujuan KPI '.($period?->label ?? ''),
    ])
@endsection
