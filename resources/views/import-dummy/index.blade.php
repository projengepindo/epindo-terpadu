@extends('layouts.app')

@section('title', 'Import Data & Manajemen Dummy')
@section('subtitle', 'Hapus data dummy dan impor data sesungguhnya dari ERP')

@section('content')
    <div class="mb-5 flex flex-wrap items-end justify-between gap-3">
        <div>
            <h2 class="text-sm font-semibold text-slate-800">Manajemen Data Dummy &amp; Import</h2>
            <p class="text-xs text-slate-500">Data dummy digunakan untuk tampilan awal. Hapus dan impor data sesungguhnya saat database ERP terkoneksi.</p>
        </div>
    </div>

    <div class="grid gap-5 lg:grid-cols-2">
        {{-- Status ERP --}}
        <div class="rounded-2xl bg-white p-5 shadow-sm ring-1 ring-slate-200">
            <h3 class="text-sm font-semibold text-slate-800 mb-4">Koneksi Database ERP</h3>

            <div class="flex items-center gap-3 mb-4">
                <span class="{{ $erpConnected ? 'bg-emerald-100 text-emerald-700' : 'bg-rose-100 text-rose-700' }} rounded-full px-3 py-1 text-xs font-semibold">
                    {{ $erpConnected ? '● Terkoneksi' : '○ Belum Terkoneksi' }}
                </span>
            </div>

            @if (! $erpConnected)
                <div class="bg-amber-50 border border-amber-200 rounded-xl p-4 mb-4">
                    <p class="text-xs text-amber-800 font-medium">Database ERP belum dikonfigurasi atau gagal terhubung.</p>
                    @if (! empty($erpError))
                        <p class="mt-2 rounded-lg bg-rose-50 border border-rose-200 px-3 py-2 text-xs font-mono text-rose-700 break-all">
                            {{ $erpError }}
                        </p>
                    @endif
                    <ul class="mt-2 text-xs text-amber-700 space-y-1 list-disc list-inside">
                        <li>Isi <code>EPINDO_MASTER_ENABLED=true</code> di <code>.env</code></li>
                        <li>Isi <code>EPINDO_MASTER_USERNAME</code> dan <code>EPINDO_MASTER_PASSWORD</code></li>
                        <li>Pastikan MySQL <code>pdo_mysql</code> terinstall</li>
                    </ul>
                </div>
            @endif

            <div class="bg-slate-50 rounded-xl p-4">
                <p class="text-xs text-slate-600 font-medium">Tabel yang akan diimpor dari ERP:</p>
                <ul class="mt-2 text-xs text-slate-500 space-y-1 list-disc list-inside">
                    <li><code>part_all</code> → master part</li>
                    <li><code>inspeksi_*</code> / <code>ng_inspeksi_*</code> → inspeksi per line</li>
                    <li><code>laporan_spv</code> + <code>isi_laporan_spv</code> → produktivitas</li>
                    <li><code>item_laporan_cso</code> + <code>laporan_spv</code> → delivery/OTD</li>
                    <li><code>invoice</code> + <code>kapasitas_target_sales</code> → penjualan</li>
                    <li><code>air</code> → utilitas air</li>
                </ul>
            </div>
        </div>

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
    </div>

    {{-- Aksi --}}
    <div class="grid gap-5 lg:grid-cols-2">
        <div>
            <form method="POST" action="{{ route('import-dummy.delete') }}" onsubmit="return confirm('Yakin ingin menghapus semua data dummy? Tindakan tidak dapat diurungkan.')">
                @csrf
                <div class="rounded-2xl bg-white p-5 shadow-sm ring-1 ring-slate-200">
                    <h3 class="text-sm font-semibold text-slate-800 mb-4">Hapus Data Dummy</h3>
                    <p class="text-xs text-slate-500 mb-4">Menghapus semua data dummy (parts, trial, surat jalan, part return, KPI actuals) yang ditandai dengan awalan <code>DUMMY-</code>.</p>

                    @if ($erpConnected)
                        <button type="submit"
                                class="w-full rounded-xl bg-rose-600 px-4 py-2 text-sm font-semibold text-white hover:bg-rose-700">
                            🗑️ Hapus Semua Data Dummy
                        </button>
                    @else
                        <button type="submit"
                                class="w-full rounded-xl bg-rose-600 px-4 py-2 text-sm font-semibold text-white hover:bg-rose-700">
                            🗑️ Hapus Semua Data Dummy
                        </button>
                    @endif
                </div>
            </form>
        </div>

        <div>
            <form method="POST" action="{{ route('import-dummy.import-real') }}" onsubmit="return confirm('Yakin ingin mengimpor data sesungguhnya dari ERP? Semua data dummy akan dihapus terlebih dahulu.')">
                @csrf
                <div class="rounded-2xl bg-white p-5 shadow-sm ring-1 ring-slate-200">
                    <h3 class="text-sm font-semibold text-slate-800 mb-4">Impor Data Sesungguhnya</h3>
                    <p class="text-xs text-slate-500 mb-4">Mengganti data dummy dengan data dari database ERP <code>project_epindo</code>.</p>

                    <div class="mb-4">
                        <label class="flex items-center gap-2 text-xs text-slate-600 cursor-pointer">
                            <input type="checkbox" name="confirm_delete_dummy" value="1"
                                   class="rounded text-rose-600 focus:ring-rose-500"
                                   {{ $erpConnected ? '' : 'disabled' }}
                                   required>
                            Saya yakin ingin menghapus dummy dan impor data real
                        </label>
                    </div>

                    @if ($erpConnected)
                        <button type="submit"
                                class="w-full rounded-xl bg-emerald-600 px-4 py-2 text-sm font-semibold text-white hover:bg-emerald-700">
                            📥 Impor Data Sesungguhnya dari ERP
                        </button>
                    @else
                        <button type="submit"
                                class="w-full rounded-xl bg-emerald-600 px-4 py-2 text-sm font-semibold text-white hover:bg-emerald-700 opacity-70 cursor-not-allowed"
                                disabled>
                            📥 Impor (erlukan ERP terkoneksi)
                        </button>
                    @endif
                </div>
            </form>
        </div>
    </div>

    {{-- Panduan --}}
    <div class="rounded-2xl bg-blue-50 border border-blue-200 p-5">
        <h3 class="text-sm font-semibold text-blue-900 mb-3">Panduan Import Data Sesungguhnya</h3>
        <ol class="text-xs text-blue-800 space-y-2 list-decimal list-inside">
            <li>Koneksikan database ERP: isi <code>EPINDO_MASTER_*</code> di <code>.env</code> dan set <code>EPINDO_MASTER_ENABLED=true</code>.</li>
            <li>Buka halaman <strong>Integrasi</strong> dan uji koneksi ERP.</li>
            <li>Kembali ke halaman ini, centang konfirmasi, lalu klik <strong>Impor Data Sesungguhnya</strong>.</li>
            <li>Semua data dummy akan dihapus dan diganti dengan data dari tabel ERP asli.</li>
            <li>Data KPI akan menyesuaikan dengan field hasil sinkronisasi ERP (produktivitas, NG, delivery, dll.).</li>
        </ol>
    </div>
@endsection