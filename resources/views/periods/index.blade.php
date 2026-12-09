@extends('layouts.app')

@section('title', 'Periode KPI')
@section('subtitle', 'Buka, tutup, dan kunci periode penilaian')

@section('content')
    @php $canManage = auth()->user()->canManageMaster(); @endphp
    <div class="grid gap-5 {{ $canManage ? 'lg:grid-cols-3' : '' }}">
        @if ($canManage)
        <div class="rounded-2xl bg-white p-5 shadow-sm ring-1 ring-slate-200">
            <h2 class="text-sm font-semibold text-slate-800">Buat Periode</h2>
            <p class="mt-1 text-xs text-slate-500">Satu periode mewakili satu bulan penilaian.</p>

            <form method="POST" action="{{ route('periods.store') }}" class="mt-4 space-y-3">
                @csrf
                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label class="block text-xs font-medium text-slate-500">Tahun</label>
                        <input type="number" name="year" value="{{ old('year', date('Y')) }}" min="2000" max="2100" required
                               class="mt-1 w-full rounded-xl border border-slate-300 px-3 py-2 text-sm focus:border-emerald-500 focus:outline-none">
                    </div>
                    <div>
                        <label class="block text-xs font-medium text-slate-500">Bulan</label>
                        <select name="month" class="mt-1 w-full rounded-xl border border-slate-300 px-3 py-2 text-sm focus:border-emerald-500 focus:outline-none">
                            @for ($m = 1; $m <= 12; $m++)
                                <option value="{{ $m }}" @selected((int) old('month', date('n')) === $m)>
                                    {{ \Carbon\CarbonImmutable::create(2000, $m, 1)->locale('id')->translatedFormat('F') }}
                                </option>
                            @endfor
                        </select>
                    </div>
                </div>
                <label class="flex items-start gap-2 text-xs text-slate-600">
                    <input type="checkbox" name="generate_targets" value="1" checked
                           class="mt-0.5 rounded border-slate-300 text-emerald-600 focus:ring-emerald-500">
                    Salin target dari target default tiap KPI
                </label>
                <button type="submit" class="w-full rounded-xl bg-slate-900 px-4 py-2 text-sm font-semibold text-white hover:bg-slate-800">
                    Buat Periode
                </button>
            </form>
        </div>
        @endif

        <div class="overflow-hidden rounded-2xl bg-white shadow-sm ring-1 ring-slate-200 {{ $canManage ? 'lg:col-span-2' : '' }}">
            <div class="border-b border-slate-200 px-5 py-4">
                <h2 class="text-sm font-semibold text-slate-800">Daftar Periode</h2>
                <p class="text-xs text-slate-500">Periode terkunci tidak bisa diubah. Gunakan “Ditutup” saat menunggu review.</p>
            </div>
            <div class="divide-y divide-slate-100">
                @forelse ($periods as $period)
                    <div class="flex flex-col gap-3 px-5 py-4 sm:flex-row sm:items-center sm:justify-between">
                        <div>
                            <div class="flex items-center gap-2">
                                <p class="font-medium text-slate-900">{{ $period->label }}</p>
                                <x-badge :color="$period->status->badgeColor()">{{ $period->status->label() }}</x-badge>
                            </div>
                            <p class="mt-1 text-xs text-slate-500">
                                {{ $period->actuals_count }} realisasi ·
                                {{ $period->approved_count }} disetujui ·
                                {{ $period->submitted_count }} menunggu review
                            </p>
                        </div>
                        @if ($canManage)
                            <div class="flex flex-wrap items-center gap-2">
                                <form method="POST" action="{{ route('periods.update', $period) }}" class="flex items-center gap-2">
                                    @csrf @method('PUT')
                                    <select name="status" class="rounded-lg border border-slate-300 px-2 py-1.5 text-xs focus:border-emerald-500 focus:outline-none">
                                        @foreach ($statuses as $status)
                                            <option value="{{ $status->value }}" @selected($period->status === $status)>{{ $status->label() }}</option>
                                        @endforeach
                                    </select>
                                    <button class="rounded-lg border border-slate-300 px-3 py-1.5 text-xs font-semibold text-slate-700 hover:bg-slate-50">Simpan</button>
                                </form>

                                <form method="POST" action="{{ route('periods.generate', $period) }}">
                                    @csrf
                                    <button class="rounded-lg border border-slate-300 px-3 py-1.5 text-xs font-semibold text-slate-700 hover:bg-slate-50"
                                            title="Salin target dari target default untuk KPI yang belum punya target periode ini">
                                        Generate Target
                                    </button>
                                </form>
                            </div>
                        @else
                            <span class="rounded-full bg-slate-100 px-3 py-1 text-xs font-medium text-slate-500">Mode lihat (read-only)</span>
                        @endif
                    </div>
                @empty
                    <p class="px-5 py-10 text-center text-sm text-slate-500">Belum ada periode.</p>
                @endforelse
            </div>
        </div>
    </div>
@endsection
