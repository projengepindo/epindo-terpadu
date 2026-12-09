@extends('layouts.erp', [
    'title' => 'Manajemen Sparepart Mesin — EPINDO',
    'breadcrumbs' => [['label' => 'Maintenance'], ['label' => 'Manajemen Sparepart Mesin']],
])

@section('content')
<div class="space-y-4">
    {{-- Header --}}
    <div class="bg-white rounded-xl border border-[#e3e6f0] p-4 shadow-2xs flex flex-wrap items-center justify-between gap-3">
        <div>
            <h1 class="text-lg font-extrabold text-slate-800 flex items-center gap-2">
                <i data-lucide="package-search" class="w-5 h-5 text-[#4e73df]"></i>
                <span>Manajemen Sparepart Mesin</span>
            </h1>
            <p class="text-xs text-slate-500 mt-0.5">
                Master sparepart, kontrol stok minimum, kartu stok masuk/keluar, dan integrasi pemakaian SPP perbaikan mesin.
            </p>
        </div>
        <div class="flex flex-wrap items-center gap-2">
            @if($erpMachineCount > 0)
                <form method="POST" action="{{ route('spareparts.sync-machines') }}">
                    @csrf
                    <button type="submit" class="px-3 py-2 rounded-lg bg-slate-100 hover:bg-slate-200 text-slate-700 text-xs font-bold border border-[#d1d3e2] flex items-center gap-1.5">
                        <i data-lucide="refresh-cw" class="w-3.5 h-3.5 text-[#4e73df]"></i>
                        Sinkron Mesin ERP ({{ $erpMachineCount }})
                    </button>
                </form>
            @endif
            <button type="button" onclick="document.getElementById('sp-create-modal').classList.remove('hidden')"
                class="px-3.5 py-2 btn-epindo-green rounded-lg text-xs font-extrabold flex items-center gap-1.5 shadow-xs">
                <i data-lucide="plus" class="w-3.5 h-3.5"></i> Tambah Sparepart
            </button>
        </div>
    </div>

    {{-- KPI Summary Cards --}}
    <div class="grid grid-cols-2 lg:grid-cols-4 gap-3">
        <div class="bg-white rounded-xl border border-[#e3e6f0] border-l-4 border-l-[#4e73df] p-3.5 shadow-2xs">
            <div class="text-[10px] font-bold uppercase text-slate-500">Total Item Sparepart</div>
            <div class="text-2xl font-extrabold font-mono text-slate-800 mt-0.5">{{ number_format($totalItems) }}</div>
            <div class="text-[10px] text-slate-500 mt-0.5">{{ $machines->count() }} Mesin Terdaftar</div>
        </div>
        <div class="bg-white rounded-xl border border-[#e3e6f0] border-l-4 border-l-[#e74a3b] p-3.5 shadow-2xs">
            <div class="text-[10px] font-bold uppercase text-slate-500">Stok Kritis (&le; Min)</div>
            <div class="text-2xl font-extrabold font-mono {{ $lowCount > 0 ? 'text-rose-600' : 'text-emerald-600' }} mt-0.5">{{ number_format($lowCount) }}</div>
            <div class="text-[10px] text-slate-500 mt-0.5">Perlu Reorder / PR</div>
        </div>
        <div class="bg-white rounded-xl border border-[#e3e6f0] border-l-4 border-l-[#1cc88a] p-3.5 shadow-2xs">
            <div class="text-[10px] font-bold uppercase text-slate-500">Mutasi Bulan Ini</div>
            <div class="text-lg font-extrabold font-mono text-slate-800 mt-0.5">
                <span class="text-emerald-600">+{{ rtrim(rtrim(number_format($monthIn, 2, ',', '.'), '0'), ',') ?: '0' }}</span>
                /
                <span class="text-rose-600">-{{ rtrim(rtrim(number_format($monthOut, 2, ',', '.'), '0'), ',') ?: '0' }}</span>
            </div>
            <div class="text-[10px] text-slate-500 mt-0.5">Masuk / Keluar</div>
        </div>
        <div class="bg-white rounded-xl border border-[#e3e6f0] border-l-4 border-l-[#f6c23e] p-3.5 shadow-2xs">
            <div class="text-[10px] font-bold uppercase text-slate-500">Estimasi Nilai Stok</div>
            <div class="text-lg font-extrabold font-mono text-slate-800 mt-0.5">Rp {{ number_format($totalValue, 0, ',', '.') }}</div>
            <div class="text-[10px] text-slate-500 mt-0.5">Total Aset Sparepart</div>
        </div>
    </div>

    {{-- Analisa & Saran --}}
    <div class="bg-amber-50/70 border border-amber-200 rounded-xl p-3.5 space-y-1">
        <div class="text-xs font-extrabold text-amber-900 flex items-center gap-1.5">
            <i data-lucide="sparkles" class="w-3.5 h-3.5 text-amber-600"></i>
            Analisa &amp; Saran Pengendalian Sparepart
        </div>
        <ul class="list-disc pl-5 text-xs text-amber-900/90 space-y-0.5">
            @foreach($analysis as $item)
                <li>{{ $item }}</li>
            @endforeach
        </ul>
    </div>

    {{-- Filter Bar --}}
    <form method="GET" action="{{ route('spareparts.index') }}" class="bg-white rounded-xl border border-[#e3e6f0] p-3.5 shadow-2xs grid grid-cols-1 sm:grid-cols-12 gap-2.5 items-end">
        <div class="sm:col-span-4">
            <label class="block text-[10.5px] font-bold text-slate-500 mb-1">Cari Sparepart / Kode / Rak / Mesin</label>
            <input type="text" name="q" value="{{ $search }}" placeholder="Contoh: Bearing, Seal, Omron, Rak A..." class="w-full px-3 py-1.5 border border-[#d1d3e2] rounded-lg text-xs">
        </div>
        <div class="sm:col-span-2">
            <label class="block text-[10.5px] font-bold text-slate-500 mb-1">Line</label>
            <select name="line" class="w-full px-2.5 py-1.5 border border-[#d1d3e2] rounded-lg text-xs">
                <option value="">Semua Line</option>
                @foreach($lines as $ln)
                    <option value="{{ $ln }}" @selected(strtoupper($line) === strtoupper($ln))>{{ $ln }}</option>
                @endforeach
            </select>
        </div>
        <div class="sm:col-span-2">
            <label class="block text-[10.5px] font-bold text-slate-500 mb-1">Kategori / Type</label>
            <select name="type" class="w-full px-2.5 py-1.5 border border-[#d1d3e2] rounded-lg text-xs">
                <option value="">Semua Kategori</option>
                @foreach($types as $tp)
                    <option value="{{ $tp }}" @selected(strcasecmp($type, $tp) === 0)>{{ $tp }}</option>
                @endforeach
            </select>
        </div>
        <div class="sm:col-span-2">
            <label class="block text-[10.5px] font-bold text-slate-500 mb-1">Status Stok</label>
            <select name="status" class="w-full px-2.5 py-1.5 border border-[#d1d3e2] rounded-lg text-xs">
                <option value="">Semua</option>
                <option value="low" @selected($status === 'low')>Stok Kritis</option>
                <option value="ok" @selected($status === 'ok')>Stok Aman</option>
            </select>
        </div>
        <div class="sm:col-span-2 flex gap-1.5">
            <button type="submit" class="flex-1 px-3 py-1.5 bg-[#4e73df] hover:bg-[#3658c7] text-white rounded-lg text-xs font-bold">Filter</button>
            <a href="{{ route('spareparts.index') }}" class="px-2.5 py-1.5 bg-slate-100 hover:bg-slate-200 text-slate-700 rounded-lg text-xs font-semibold">Reset</a>
        </div>
    </form>

    {{-- Master & Stok Sparepart Table --}}
    <div class="bg-white rounded-xl border border-[#e3e6f0] shadow-2xs overflow-hidden">
        <div class="px-4 py-3 border-b border-[#e3e6f0] flex items-center justify-between">
            <h2 class="text-sm font-extrabold text-slate-800">Daftar Master &amp; Stok Sparepart ({{ $filtered->count() }} Item)</h2>
            <span class="text-[11px] text-slate-500">Klik <b>+ Masuk</b> / <b>- Keluar</b> untuk mutasi stok cepat</span>
        </div>
        <div class="overflow-x-auto">
            <table class="w-full text-left border-collapse text-xs">
                <thead>
                    <tr class="bg-[#f8f9fc] text-slate-600 font-bold border-b border-[#e3e6f0]">
                        <th class="py-2.5 px-3">Kode</th>
                        <th class="py-2.5 px-3">Nama Sparepart</th>
                        <th class="py-2.5 px-3">Kategori / Maker</th>
                        <th class="py-2.5 px-3">Line / Mesin</th>
                        <th class="py-2.5 px-3">Rak</th>
                        <th class="py-2.5 px-3 text-right">Stok</th>
                        <th class="py-2.5 px-3 text-right">Min</th>
                        <th class="py-2.5 px-3 text-center">Status</th>
                        <th class="py-2.5 px-3 text-right">Harga Satuan</th>
                        <th class="py-2.5 px-3 text-center">Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($filtered as $sp)
                        @php $isLow = $sp->isLowStock(); @endphp
                        <tr class="border-b border-[#e3e6f0] hover:bg-slate-50/70">
                            <td class="py-2 px-3 font-mono font-bold text-[#4e73df]">{{ $sp->code }}</td>
                            <td class="py-2 px-3">
                                <div class="font-bold text-slate-800">{{ $sp->nama_part }}</div>
                                @if($sp->notes)
                                    <div class="text-[10px] text-slate-400 truncate max-w-[220px]">{{ $sp->notes }}</div>
                                @endif
                            </td>
                            <td class="py-2 px-3 text-slate-600">
                                <div>{{ $sp->type_part ?: '-' }}</div>
                                <div class="text-[10px] text-slate-400">{{ $sp->maker ?: '-' }}</div>
                            </td>
                            <td class="py-2 px-3">
                                <span class="px-1.5 py-0.5 rounded bg-blue-50 text-[#4e73df] font-mono text-[10px] font-bold">{{ $sp->line_code ?: 'ALL' }}</span>
                                <div class="text-[10.5px] text-slate-600 mt-0.5">{{ $sp->machine?->name ?: 'Umum / Multi Mesin' }}</div>
                            </td>
                            <td class="py-2 px-3 font-mono text-slate-600">{{ $sp->lokasi_rak ?: '-' }}</td>
                            <td class="py-2 px-3 text-right font-mono font-extrabold {{ $isLow ? 'text-rose-600' : 'text-slate-800' }}">
                                {{ rtrim(rtrim(number_format($sp->stok_aktual, 2, ',', '.'), '0'), ',') ?: '0' }} {{ $sp->satuan }}
                            </td>
                            <td class="py-2 px-3 text-right font-mono text-slate-500">
                                {{ rtrim(rtrim(number_format($sp->qty_min, 2, ',', '.'), '0'), ',') ?: '0' }}
                            </td>
                            <td class="py-2 px-3 text-center">
                                @if($isLow)
                                    <span class="px-2 py-0.5 rounded-full bg-rose-100 text-rose-700 font-bold text-[10px]">Kritis</span>
                                @else
                                    <span class="px-2 py-0.5 rounded-full bg-emerald-100 text-emerald-700 font-bold text-[10px]">Aman</span>
                                @endif
                            </td>
                            <td class="py-2 px-3 text-right font-mono text-slate-600">Rp {{ number_format($sp->harga_satuan, 0, ',', '.') }}</td>
                            <td class="py-2 px-3 text-center">
                                <div class="inline-flex items-center gap-1">
                                    <button type="button"
                                        onclick="openMovementModal({{ $sp->id }}, @js($sp->code.' - '.$sp->nama_part), 'in', @js($sp->satuan))"
                                        class="px-2 py-1 rounded bg-emerald-50 hover:bg-emerald-100 text-emerald-700 font-bold text-[10.5px] border border-emerald-200">+ Masuk</button>
                                    <button type="button"
                                        onclick="openMovementModal({{ $sp->id }}, @js($sp->code.' - '.$sp->nama_part), 'out', @js($sp->satuan))"
                                        class="px-2 py-1 rounded bg-amber-50 hover:bg-amber-100 text-amber-800 font-bold text-[10.5px] border border-amber-200">- Keluar</button>
                                    <button type="button"
                                        onclick="openEditSparepartModal(@js($sp))"
                                        class="px-2 py-1 rounded bg-slate-100 hover:bg-slate-200 text-slate-700 font-bold text-[10.5px]">Edit</button>
                                    <form method="POST" action="{{ route('spareparts.destroy', $sp) }}" onsubmit="return confirm('Hapus sparepart {{ $sp->code }}?')">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="px-2 py-1 rounded bg-rose-50 hover:bg-rose-100 text-rose-600 font-bold text-[10.5px]">Hapus</button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="10" class="py-8 text-center text-slate-400">Belum ada data sparepart mesin. Klik <b>Tambah Sparepart</b> untuk mulai mengisi.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    {{-- Riwayat Mutasi (Kartu Stok) --}}
    <div class="bg-white rounded-xl border border-[#e3e6f0] shadow-2xs overflow-hidden">
        <div class="px-4 py-3 border-b border-[#e3e6f0] flex items-center justify-between">
            <h2 class="text-sm font-extrabold text-slate-800">Riwayat Mutasi / Kartu Stok Terbaru</h2>
            <span class="text-[11px] text-slate-500">Menampilkan 60 transaksi terakhir</span>
        </div>
        <div class="overflow-x-auto">
            <table class="w-full text-left border-collapse text-xs">
                <thead>
                    <tr class="bg-[#f8f9fc] text-slate-600 font-bold border-b border-[#e3e6f0]">
                        <th class="py-2 px-3">Tanggal</th>
                        <th class="py-2 px-3">Sparepart</th>
                        <th class="py-2 px-3 text-center">Jenis</th>
                        <th class="py-2 px-3 text-right">Qty</th>
                        <th class="py-2 px-3 text-right">Stok Sebelum → Sesudah</th>
                        <th class="py-2 px-3">Referensi / Mesin</th>
                        <th class="py-2 px-3">Keterangan</th>
                        <th class="py-2 px-3">PIC</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($movements as $mv)
                        <tr class="border-b border-[#e3e6f0]">
                            <td class="py-1.5 px-3 font-mono text-slate-600">{{ $mv->tanggal?->format('Y-m-d') }}</td>
                            <td class="py-1.5 px-3 font-semibold text-slate-800">
                                {{ $mv->sparepart?->code }} — {{ $mv->sparepart?->nama_part }}
                            </td>
                            <td class="py-1.5 px-3 text-center">
                                @if($mv->type === 'in')
                                    <span class="px-2 py-0.5 rounded bg-emerald-100 text-emerald-700 font-bold text-[10px]">MASUK</span>
                                @elseif($mv->type === 'out')
                                    <span class="px-2 py-0.5 rounded bg-rose-100 text-rose-700 font-bold text-[10px]">KELUAR</span>
                                @else
                                    <span class="px-2 py-0.5 rounded bg-blue-100 text-blue-700 font-bold text-[10px]">SO / ADJ</span>
                                @endif
                            </td>
                            <td class="py-1.5 px-3 text-right font-mono font-bold">{{ $mv->qty }} {{ $mv->sparepart?->satuan }}</td>
                            <td class="py-1.5 px-3 text-right font-mono text-slate-600">{{ $mv->stok_sebelum }} → <b>{{ $mv->stok_sesudah }}</b></td>
                            <td class="py-1.5 px-3 text-slate-600">
                                @if($mv->reference_no)<span class="font-mono font-semibold">{{ $mv->reference_no }}</span>@endif
                                @if($mv->machine)<div class="text-[10px] text-slate-400">{{ $mv->machine->name }}</div>@endif
                            </td>
                            <td class="py-1.5 px-3 text-slate-600">{{ $mv->keterangan ?: '-' }}</td>
                            <td class="py-1.5 px-3 text-slate-500">{{ $mv->creator?->name ?: 'Sistem' }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="8" class="py-6 text-center text-slate-400">Belum ada mutasi stok.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>

{{-- Modal Tambah Sparepart --}}
<div id="sp-create-modal" class="fixed inset-0 bg-slate-900/60 z-50 hidden flex items-center justify-center p-4 overflow-y-auto">
    <div class="bg-white rounded-xl max-w-2xl w-full p-5 shadow-2xl border border-[#e3e6f0] my-auto">
        <div class="flex items-center justify-between border-b border-[#e3e6f0] pb-2.5 mb-3">
            <h3 class="text-sm font-extrabold text-[#4e73df]">Tambah Master Sparepart Mesin</h3>
            <button type="button" onclick="document.getElementById('sp-create-modal').classList.add('hidden')" class="w-7 h-7 rounded bg-slate-100 hover:bg-slate-200 font-bold">×</button>
        </div>
        <form method="POST" action="{{ route('spareparts.store') }}" class="space-y-3 text-xs">
            @csrf
            <div class="grid grid-cols-1 sm:grid-cols-3 gap-2.5">
                <div>
                    <label class="block font-bold text-slate-600 mb-1">Kode Sparepart *</label>
                    <input type="text" name="code" required placeholder="SP-001" class="w-full px-2.5 py-1.5 border border-[#d1d3e2] rounded-lg font-mono">
                </div>
                <div class="sm:col-span-2">
                    <label class="block font-bold text-slate-600 mb-1">Nama Sparepart *</label>
                    <input type="text" name="nama_part" required placeholder="Contoh: Mechanical Seal Pump Grundfos" class="w-full px-2.5 py-1.5 border border-[#d1d3e2] rounded-lg">
                </div>
            </div>
            <div class="grid grid-cols-2 sm:grid-cols-4 gap-2.5">
                <div>
                    <label class="block font-bold text-slate-600 mb-1">Kategori / Type</label>
                    <input type="text" name="type_part" placeholder="Seal / Bearing / Sensor" class="w-full px-2.5 py-1.5 border border-[#d1d3e2] rounded-lg">
                </div>
                <div>
                    <label class="block font-bold text-slate-600 mb-1">Maker / Merk</label>
                    <input type="text" name="maker" placeholder="SKF / Omron / SMC" class="w-full px-2.5 py-1.5 border border-[#d1d3e2] rounded-lg">
                </div>
                <div>
                    <label class="block font-bold text-slate-600 mb-1">Satuan *</label>
                    <input type="text" name="satuan" value="Pcs" required class="w-full px-2.5 py-1.5 border border-[#d1d3e2] rounded-lg">
                </div>
                <div>
                    <label class="block font-bold text-slate-600 mb-1">Lokasi Rak</label>
                    <input type="text" name="lokasi_rak" placeholder="Rak A-01" class="w-full px-2.5 py-1.5 border border-[#d1d3e2] rounded-lg">
                </div>
            </div>
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-2.5">
                <div>
                    <label class="block font-bold text-slate-600 mb-1">Line</label>
                    <select name="line_code" class="w-full px-2.5 py-1.5 border border-[#d1d3e2] rounded-lg">
                        <option value="ALL">ALL (Umum)</option>
                        @foreach(['PZ6', 'PZIR', 'PN1', 'PBR', 'PHC', 'PEN', 'WWTP'] as $ln)
                            <option value="{{ $ln }}">{{ $ln }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="block font-bold text-slate-600 mb-1">Mesin Terkait</label>
                    <select name="maintenance_machine_id" class="w-full px-2.5 py-1.5 border border-[#d1d3e2] rounded-lg">
                        <option value="">-- Umum / Multi Mesin --</option>
                        @foreach($machines as $mc)
                            <option value="{{ $mc->id }}">[{{ $mc->line_code }}] {{ $mc->name }}</option>
                        @endforeach
                    </select>
                </div>
            </div>
            <div class="grid grid-cols-2 sm:grid-cols-4 gap-2.5">
                <div>
                    <label class="block font-bold text-slate-600 mb-1">Stok Awal *</label>
                    <input type="number" step="0.01" min="0" name="stok_aktual" value="0" required class="w-full px-2.5 py-1.5 border border-[#d1d3e2] rounded-lg font-mono">
                </div>
                <div>
                    <label class="block font-bold text-slate-600 mb-1">Stok Minimum *</label>
                    <input type="number" step="0.01" min="0" name="qty_min" value="2" required class="w-full px-2.5 py-1.5 border border-[#d1d3e2] rounded-lg font-mono">
                </div>
                <div>
                    <label class="block font-bold text-slate-600 mb-1">Stok Maksimum</label>
                    <input type="number" step="0.01" min="0" name="qty_max" class="w-full px-2.5 py-1.5 border border-[#d1d3e2] rounded-lg font-mono">
                </div>
                <div>
                    <label class="block font-bold text-slate-600 mb-1">Harga Satuan (Rp)</label>
                    <input type="number" step="100" min="0" name="harga_satuan" value="0" class="w-full px-2.5 py-1.5 border border-[#d1d3e2] rounded-lg font-mono">
                </div>
            </div>
            <div>
                <label class="block font-bold text-slate-600 mb-1">Catatan</label>
                <input type="text" name="notes" class="w-full px-2.5 py-1.5 border border-[#d1d3e2] rounded-lg">
            </div>
            <div class="flex justify-end gap-2 pt-2">
                <button type="button" onclick="document.getElementById('sp-create-modal').classList.add('hidden')" class="px-3 py-1.5 rounded bg-slate-100 text-slate-700 font-semibold">Batal</button>
                <button type="submit" class="px-4 py-1.5 btn-epindo-green rounded-lg font-extrabold">Simpan Sparepart</button>
            </div>
        </form>
    </div>
</div>

{{-- Modal Edit Sparepart --}}
<div id="sp-edit-modal" class="fixed inset-0 bg-slate-900/60 z-50 hidden flex items-center justify-center p-4 overflow-y-auto">
    <div class="bg-white rounded-xl max-w-2xl w-full p-5 shadow-2xl border border-[#e3e6f0] my-auto">
        <div class="flex items-center justify-between border-b border-[#e3e6f0] pb-2.5 mb-3">
            <h3 class="text-sm font-extrabold text-[#4e73df]">Edit Master Sparepart <span id="sp-edit-code" class="font-mono"></span></h3>
            <button type="button" onclick="document.getElementById('sp-edit-modal').classList.add('hidden')" class="w-7 h-7 rounded bg-slate-100 hover:bg-slate-200 font-bold">×</button>
        </div>
        <form id="sp-edit-form" method="POST" action="" class="space-y-3 text-xs">
            @csrf
            @method('PATCH')
            <div>
                <label class="block font-bold text-slate-600 mb-1">Nama Sparepart *</label>
                <input type="text" id="sp-edit-nama" name="nama_part" required class="w-full px-2.5 py-1.5 border border-[#d1d3e2] rounded-lg">
            </div>
            <div class="grid grid-cols-2 sm:grid-cols-4 gap-2.5">
                <div>
                    <label class="block font-bold text-slate-600 mb-1">Kategori / Type</label>
                    <input type="text" id="sp-edit-type" name="type_part" class="w-full px-2.5 py-1.5 border border-[#d1d3e2] rounded-lg">
                </div>
                <div>
                    <label class="block font-bold text-slate-600 mb-1">Maker / Merk</label>
                    <input type="text" id="sp-edit-maker" name="maker" class="w-full px-2.5 py-1.5 border border-[#d1d3e2] rounded-lg">
                </div>
                <div>
                    <label class="block font-bold text-slate-600 mb-1">Satuan *</label>
                    <input type="text" id="sp-edit-satuan" name="satuan" required class="w-full px-2.5 py-1.5 border border-[#d1d3e2] rounded-lg">
                </div>
                <div>
                    <label class="block font-bold text-slate-600 mb-1">Lokasi Rak</label>
                    <input type="text" id="sp-edit-rak" name="lokasi_rak" class="w-full px-2.5 py-1.5 border border-[#d1d3e2] rounded-lg">
                </div>
            </div>
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-2.5">
                <div>
                    <label class="block font-bold text-slate-600 mb-1">Line</label>
                    <select id="sp-edit-line" name="line_code" class="w-full px-2.5 py-1.5 border border-[#d1d3e2] rounded-lg">
                        <option value="ALL">ALL (Umum)</option>
                        @foreach(['PZ6', 'PZIR', 'PN1', 'PBR', 'PHC', 'PEN', 'WWTP'] as $ln)
                            <option value="{{ $ln }}">{{ $ln }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="block font-bold text-slate-600 mb-1">Mesin Terkait</label>
                    <select id="sp-edit-machine" name="maintenance_machine_id" class="w-full px-2.5 py-1.5 border border-[#d1d3e2] rounded-lg">
                        <option value="">-- Umum / Multi Mesin --</option>
                        @foreach($machines as $mc)
                            <option value="{{ $mc->id }}">[{{ $mc->line_code }}] {{ $mc->name }}</option>
                        @endforeach
                    </select>
                </div>
            </div>
            <div class="grid grid-cols-3 gap-2.5">
                <div>
                    <label class="block font-bold text-slate-600 mb-1">Stok Minimum *</label>
                    <input type="number" step="0.01" min="0" id="sp-edit-min" name="qty_min" required class="w-full px-2.5 py-1.5 border border-[#d1d3e2] rounded-lg font-mono">
                </div>
                <div>
                    <label class="block font-bold text-slate-600 mb-1">Stok Maksimum</label>
                    <input type="number" step="0.01" min="0" id="sp-edit-max" name="qty_max" class="w-full px-2.5 py-1.5 border border-[#d1d3e2] rounded-lg font-mono">
                </div>
                <div>
                    <label class="block font-bold text-slate-600 mb-1">Harga Satuan (Rp)</label>
                    <input type="number" step="100" min="0" id="sp-edit-harga" name="harga_satuan" class="w-full px-2.5 py-1.5 border border-[#d1d3e2] rounded-lg font-mono">
                </div>
            </div>
            <div>
                <label class="block font-bold text-slate-600 mb-1">Catatan</label>
                <input type="text" id="sp-edit-notes" name="notes" class="w-full px-2.5 py-1.5 border border-[#d1d3e2] rounded-lg">
            </div>
            <div class="flex justify-end gap-2 pt-2">
                <button type="button" onclick="document.getElementById('sp-edit-modal').classList.add('hidden')" class="px-3 py-1.5 rounded bg-slate-100 text-slate-700 font-semibold">Batal</button>
                <button type="submit" class="px-4 py-1.5 bg-[#4e73df] hover:bg-[#3658c7] text-white rounded-lg font-extrabold">Update Sparepart</button>
            </div>
        </form>
    </div>
</div>

{{-- Modal Mutasi Stok --}}
<div id="sp-move-modal" class="fixed inset-0 bg-slate-900/60 z-50 hidden flex items-center justify-center p-4 overflow-y-auto">
    <div class="bg-white rounded-xl max-w-md w-full p-5 shadow-2xl border border-[#e3e6f0] my-auto">
        <div class="flex items-center justify-between border-b border-[#e3e6f0] pb-2.5 mb-3">
            <h3 class="text-sm font-extrabold text-slate-800">Mutasi Stok Sparepart</h3>
            <button type="button" onclick="document.getElementById('sp-move-modal').classList.add('hidden')" class="w-7 h-7 rounded bg-slate-100 hover:bg-slate-200 font-bold">×</button>
        </div>
        <div id="sp-move-title" class="text-xs font-bold text-[#4e73df] mb-3"></div>
        <form id="sp-move-form" method="POST" action="" class="space-y-3 text-xs">
            @csrf
            <div class="grid grid-cols-2 gap-2.5">
                <div>
                    <label class="block font-bold text-slate-600 mb-1">Jenis Mutasi *</label>
                    <select id="sp-move-type" name="type" class="w-full px-2.5 py-1.5 border border-[#d1d3e2] rounded-lg font-bold">
                        <option value="in">Stok Masuk (+)</option>
                        <option value="out">Stok Keluar (-)</option>
                        <option value="adjustment">Stock Opname (Set Stok)</option>
                    </select>
                </div>
                <div>
                    <label class="block font-bold text-slate-600 mb-1">Jumlah (<span id="sp-move-unit">Pcs</span>) *</label>
                    <input type="number" step="0.01" min="0.01" name="qty" required class="w-full px-2.5 py-1.5 border border-[#d1d3e2] rounded-lg font-mono font-bold">
                </div>
            </div>
            <div class="grid grid-cols-2 gap-2.5">
                <div>
                    <label class="block font-bold text-slate-600 mb-1">Tanggal *</label>
                    <input type="date" name="tanggal" value="{{ now()->toDateString() }}" required class="w-full px-2.5 py-1.5 border border-[#d1d3e2] rounded-lg">
                </div>
                <div>
                    <label class="block font-bold text-slate-600 mb-1">No. SJ / PO / SPP</label>
                    <input type="text" name="reference_no" placeholder="SJ-001 / PO-..." class="w-full px-2.5 py-1.5 border border-[#d1d3e2] rounded-lg font-mono">
                </div>
            </div>
            <div>
                <label class="block font-bold text-slate-600 mb-1">Untuk Mesin (Opsional)</label>
                <select name="maintenance_machine_id" class="w-full px-2.5 py-1.5 border border-[#d1d3e2] rounded-lg">
                    <option value="">-- Sesuai Master / Umum --</option>
                    @foreach($machines as $mc)
                        <option value="{{ $mc->id }}">[{{ $mc->line_code }}] {{ $mc->name }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label class="block font-bold text-slate-600 mb-1">Keterangan</label>
                <input type="text" name="keterangan" placeholder="Pembelian rutin / Penggantian saat PM" class="w-full px-2.5 py-1.5 border border-[#d1d3e2] rounded-lg">
            </div>
            <div class="flex justify-end gap-2 pt-2">
                <button type="button" onclick="document.getElementById('sp-move-modal').classList.add('hidden')" class="px-3 py-1.5 rounded bg-slate-100 text-slate-700 font-semibold">Batal</button>
                <button type="submit" class="px-4 py-1.5 btn-epindo-green rounded-lg font-extrabold">Simpan Mutasi</button>
            </div>
        </form>
    </div>
</div>

<script>
function openMovementModal(id, title, type, unit) {
    document.getElementById('sp-move-form').action = `{{ url('/spareparts') }}/${id}/movements`;
    document.getElementById('sp-move-title').textContent = title;
    document.getElementById('sp-move-type').value = type;
    document.getElementById('sp-move-unit').textContent = unit || 'Pcs';
    document.getElementById('sp-move-modal').classList.remove('hidden');
}
function openEditSparepartModal(sp) {
    document.getElementById('sp-edit-form').action = `{{ url('/spareparts') }}/${sp.id}`;
    document.getElementById('sp-edit-code').textContent = sp.code;
    document.getElementById('sp-edit-nama').value = sp.nama_part || '';
    document.getElementById('sp-edit-type').value = sp.type_part || '';
    document.getElementById('sp-edit-maker').value = sp.maker || '';
    document.getElementById('sp-edit-satuan').value = sp.satuan || 'Pcs';
    document.getElementById('sp-edit-rak').value = sp.lokasi_rak || '';
    document.getElementById('sp-edit-line').value = sp.line_code || 'ALL';
    document.getElementById('sp-edit-machine').value = sp.maintenance_machine_id || '';
    document.getElementById('sp-edit-min').value = sp.qty_min ?? 0;
    document.getElementById('sp-edit-max').value = sp.qty_max ?? '';
    document.getElementById('sp-edit-harga').value = sp.harga_satuan ?? 0;
    document.getElementById('sp-edit-notes').value = sp.notes || '';
    document.getElementById('sp-edit-modal').classList.remove('hidden');
}
</script>
@endsection
