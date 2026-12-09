@extends('layouts.app')

@section('title', 'Target Penjualan Bulanan')
@section('subtitle', 'Target penjualan ditetapkan di awal tahun dan dibagi ke masing-masing bulan')

@section('content')
    <div class="mb-5 flex flex-wrap items-end justify-between gap-3">
        <div>
            <h2 class="text-sm font-semibold text-slate-800">Target Penjualan Departemen</h2>
            <p class="text-xs text-slate-500">Masukkan target penjualan tahunan, lalu distribusikan ke 12 bulan sebagai acuan target KPI MKT-01.</p>
        </div>

        @if ($canManage)
            <a href="{{ route('actuals.index', ['department' => $department->id, 'period' => null]) }}"
               class="rounded-xl border border-slate-300 bg-white px-4 py-2 text-xs font-semibold text-slate-700 hover:bg-slate-50">
                Kembali ke Input Realisasi
            </a>
        @endif
    </div>

    <div class="grid gap-5 lg:grid-cols-3">
        {{-- Form target tahunan --}}
        <div class="rounded-2xl bg-white p-5 shadow-sm ring-1 ring-slate-200">
            <form method="POST" action="{{ route('sales-target.store') }}" class="mt-4 space-y-3">
                @csrf
                <input type="hidden" name="department_id" value="{{ $department->id }}">
                <input type="hidden" name="year" value="{{ $year }}">

                <div>
                    <label class="block text-xs font-medium text-slate-500">Departemen</label>
                    <p class="mt-1 font-medium text-slate-900">{{ $department->division->name }} — {{ $department->name }}</p>
                </div>

                <div>
                    <label class="block text-xs font-medium text-slate-500">Tahun</label>
                    <select name="year" onchange="this.form.submit()" class="mt-1 w-full rounded-xl border border-slate-300 px-3 py-2 text-sm focus:border-emerald-500 focus:outline-none">
                        @for ($y = 2025; $y <= 2030; $y++)
                            <option value="{{ $y }}" @selected($y === $year)>{{ $y }}</option>
                        @endfor
                    </select>
                </div>

                <div>
                    <label class="block text-xs font-medium text-slate-500">Target Penjualan Tahunan (Rp)</label>
                    <input type="number" name="sales_target_annual" step="any" min="0"
                           value="{{ old('sales_target_annual', $annualTarget ?? '') }}"
                           class="mt-1 w-full rounded-xl border border-slate-300 px-3 py-2 text-sm text-right focus:border-emerald-500 focus:outline-none"
                           placeholder="Contoh: 1200000000">
                    <p class="mt-1 text-xs text-slate-500">Disetujui di awal tahun.</p>
                </div>

                <button type="submit"
                        class="w-full rounded-xl bg-slate-900 px-4 py-2 text-sm font-semibold text-white hover:bg-slate-800 {{ $canManage ? '' : 'opacity-50 cursor-not-allowed' }}"
                        {{ $canManage ? '' : 'disabled' }}>
                    Simpan Target Tahunan
                </button>
            </form>
        </div>

        {{-- Distribusi bulanan --}}
        <div class="rounded-2xl bg-white p-5 shadow-sm ring-1 ring-slate-200 lg:col-span-2">
            <form method="POST" action="{{ route('sales-target.distribute') }}" class="space-y-4">
                @csrf
                <input type="hidden" name="department_id" value="{{ $department->id }}">
                <input type="hidden" name="year" value="{{ $year }}">

                <div class="flex flex-wrap items-center justify-between gap-3 border-b border-slate-200 pb-4">
                    <div>
                        <h3 class="text-sm font-semibold text-slate-800">Distribusi ke 12 Bulan</h3>
                        <p class="mt-1 text-xs text-slate-500">Target tahunan dibagi rata ke setiap bulan sebagai acuan KPI MKT-01.</p>
                    </div>
                    @if ($canManage && $annualTarget && $annualTarget > 0)
                        <button type="submit"
                                class="rounded-xl bg-indigo-600 px-4 py-2 text-xs font-semibold text-white hover:bg-indigo-700">
                            Distribusikan ke 12 Bulan
                        </button>
                    @elseif ($canManage)
                        <span class="text-xs text-slate-400">Isi target tahunan terlebih dahulu</span>
                    @else
                        <span class="text-xs text-slate-400">Tidak berhak mengelola departemen ini</span>
                    @endif
                </div>

                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-slate-200 text-sm">
                        <thead class="bg-slate-50 text-left text-xs font-semibold uppercase tracking-wide text-slate-500">
                            <tr>
                                <th class="px-5 py-3">Bulan</th>
                                <th class="px-5 py-3 text-right">Target Penjualan (Rp)</th>
                                <th class="px-5 py-3 text-right">Target KPI MKT-01</th>
                                <th class="px-5 py-3 text-right">Status Periode</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            @foreach ($months as $month)
                                <tr class="hover:bg-slate-50/60">
                                    <td class="px-5 py-3">
                                        <p class="font-medium text-slate-900">{{ $month['name'] }}</p>
                                        <p class="text-xs text-slate-500">Bulan {{ $month['number'] }}</p>
                                    </td>
                                    <td class="px-5 py-3 text-right">
                                        @if ($canManage)
                                            <input type="number" name="targets[{{ $month['id'] ?? 'new-'.$month['number'] }}]"
                                                   value="{{ $month['target'] ?? '' }}" step="any" min="0"
                                                   class="w-40 rounded-lg border border-slate-300 px-2 py-1.5 text-right text-sm focus:border-indigo-500 focus:outline-none">
                                        @else
                                            <span class="font-mono text-xs">{{ $month['target'] !== null ? number_format($month['target'], 0, ',', '.') : '—' }}</span>
                                        @endif
                                    </td>
                                    <td class="px-5 py-3 text-right">
                                        @isset($kpiTargets[$month['number']])
                                            <span class="font-mono text-xs">{{ number_format($kpiTargets[$month['number']]['target'], 0, ',', '.') }}</span>
                                        @else
                                            <span class="text-xs text-slate-400">—</span>
                                        @endisset
                                    </td>
                                    <td class="px-5 py-3 text-right">
                                        @isset($kpiTargets[$month['number']])
                                            <x-badge color="{{ $kpiTargets[$month['number']]['status'] === 'locked' ? 'rose' : ($kpiTargets[$month['number']]['status'] === 'open' ? 'emerald' : 'slate') }}">
                                                {{ ucfirst($kpiTargets[$month['number']]['status'] ?? '—') }}
                                            </x-badge>
                                        @else
                                            <x-badge color="zinc">Belum ada periode</x-badge>
                                        @endisset
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>

                @if ($canManage)
                    <div class="mt-3 text-xs text-slate-500">
                        Tip: nilai yang diubah pada kolom target bulanan akan disimpan per bulan. Gunakan tombol di atas untuk membagi target tahunan secara rata ke semua bulan.
                    </div>
                @endif
            </form>
        </div>
    </div>
@endsection

@push('scripts')
    <script>
        // Simpan setiap saat nilai target bulanan diubah (hanya jika boleh mengelola).
        document.querySelectorAll('input[name^="targets["]').forEach(function (input) {
            input.addEventListener('change', function () {
                const row = input.closest('tr');
                const id = input.name.match(/\[(\d+)\]/)?.[1] || input.name.match(/new-(\d+)/)?.[1];
                if (!id) return;

                fetch('{{ route('sales-target.update', ['target' => 0]) }}'.replace('/0', '/' + id), {
                    method: 'PUT',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': '{{ csrf_token() }}',
                        'X-Requested-With': 'XMLHttpRequest',
                    },
                    body: JSON.stringify({
                        target_value: input.value,
                        note: input.dataset.note || '',
                    }),
                }).then(function (res) {
                    if (res.ok) {
                        input.classList.add('ring-1', 'ring-emerald-500');
                        setTimeout(function () { input.classList.remove('ring-1', 'ring-emerald-500'); }, 800);
                    }
                });
            });
        });
    </script>
@endpush
