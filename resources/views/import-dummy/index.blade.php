@extends('layouts.app')

@section('title', 'Manajemen Data Dummy')
@section('subtitle', 'Hapus data dummy yang tersisa di database lokal')

@section('content')
    <div class="mb-5 flex flex-wrap items-end justify-between gap-3">
        <div>
            <h2 class="text-sm font-semibold text-slate-800">Manajemen Data Dummy</h2>
            <p class="text-xs text-slate-500">Data dummy digunakan untuk tampilan awal. Hapus data dummy yang masih tersisa di database lokal.</p>
        </div>
    </div>

    <div class="grid gap-5 lg:grid-cols-2">
        {{-- Statistik Data Dummy --}}
        <div class="rounded-2xl bg-white p-5 shadow-sm ring-1 ring-slate-200">
            <h3 class="text-sm font-semibold text-slate-800 mb-4">Data Dummy Saat Ini</h3>

            <table class="min-w-full divide-y divide-slate-200 text-sm">
                <thead class="bg-slate-50 text-left text-xs font-semibold uppercase tracking-wide text-slate-500">
                    <tr>
                        <th class="px-5 py-3">Tabel</th>
                        <th class="px-5 py-3 text-right">Jumlah</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    <tr>
                        <td class="px-5 py-3 font-medium text-slate-900">Parts</td>
                        <td class="px-5 py-3 text-right font-mono">{{ $stats['parts'] }}</td>
                    </tr>
                    <tr>
                        <td class="px-5 py-3 font-medium text-slate-900">Production Trials</td>
                        <td class="px-5 py-3 text-right font-mono">{{ $stats['production_trials'] }}</td>
                    </tr>
                    <tr>
                        <td class="px-5 py-3 font-medium text-slate-900">Surat Jalans</td>
                        <td class="px-5 py-3 text-right font-mono">{{ $stats['surat_jalans'] }}</td>
                    </tr>
                    <tr>
                        <td class="px-5 py-3 font-medium text-slate-900">Part Returns</td>
                        <td class="px-5 py-3 text-right font-mono">{{ $stats['part_returns'] }}</td>
                    </tr>
                    <tr>
                        <td class="px-5 py-3 font-medium text-slate-900">KPI Actuals</td>
                        <td class="px-5 py-3 text-right font-mono">{{ $stats['kpi_actuals'] }}</td>
                    </tr>
                    <tr class="bg-slate-50 font-bold">
                        <td class="px-5 py-3">Total Baris</td>
                        <td class="px-5 py-3 text-right font-mono text-slate-900">
                            {{ $stats['parts'] + $stats['production_trials'] + $stats['surat_jalans'] + $stats['part_returns'] + $stats['kpi_actuals'] }}
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>

        {{-- Aksi --}}
        <div>
            <form method="POST" action="{{ route('import-dummy.delete') }}" onsubmit="return confirm('Yakin ingin menghapus semua data dummy? Tindakan tidak dapat diurungkan.')">
                @csrf
                <div class="rounded-2xl bg-white p-5 shadow-sm ring-1 ring-slate-200">
                    <h3 class="text-sm font-semibold text-slate-800 mb-4">Hapus Data Dummy</h3>
                    <p class="text-xs text-slate-500 mb-4">Menghapus semua data dummy (parts, trial, surat jalan, part return, KPI actuals) yang ditandai dengan awalan <code>DUMMY-</code>.</p>

                    <button type="submit"
                            class="w-full rounded-xl bg-rose-600 px-4 py-2 text-sm font-semibold text-white hover:bg-rose-700">
                        🗑️ Hapus Semua Data Dummy
                    </button>
                </div>
            </form>
        </div>
    </div>
@endsection
