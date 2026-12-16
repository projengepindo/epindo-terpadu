@extends('layouts.erp')

@section('title', 'Detail Jadwal Uji QA #{{ $schedule->id }} — EPINDO')

@section('content')
@php
    $statusBadge = [
        'scheduled' => 'bg-blue-50 text-[#4e73df] border border-blue-100',
        'done' => 'bg-emerald-100 text-emerald-800 border border-emerald-100',
        'skipped' => 'bg-slate-200 text-slate-700 border border-slate-200',
    ];
    $statusLabel = [
        'scheduled' => 'Terjadwal',
        'done' => 'Selesai',
        'skipped' => 'Dilewati',
    ];
    $verdictBadge = [
        'pass' => 'bg-emerald-100 text-emerald-800 border border-emerald-100',
        'fail' => 'bg-rose-100 text-rose-800 border border-rose-100',
    ];
    $programColor = [
        'sst' => 'text-blue-700',
        'cass' => 'text-amber-700',
        'thickness' => 'text-emerald-700',
        'kalibrasi_internal' => 'text-indigo-700',
        'kalibrasi_eksternal' => 'text-purple-700',
    ];
@endphp

<div class="space-y-4">
    {{-- Page Header --}}
    <div class="flex flex-wrap items-center justify-between gap-3">
        <div>
            <h2 class="text-sm font-extrabold text-[#4e73df] flex items-center gap-1.5">
                <i data-lucide="file-text" class="w-4 h-4"></i>
                Detail Jadwal Uji QA
            </h2>
            <p class="text-[11px] text-slate-500">
                Jadwal #{{ $schedule->id }} · <strong>{{ $schedule->line_code }}</strong> ·
                <span class="{{ $programColor[$schedule->program->code ?? 'sst'] ?? 'text-slate-700'] }}">{{ ucfirst($schedule->program->name ?? '-') }}</span>
            </p>
        </div>
        <div class="flex flex-wrap items-center gap-2">
            <a href="{{ route('qa-schedule.index', request()->only(['from','to','line','program','status'])) }}"
               class="px-3 py-2 bg-white hover:bg-slate-50 text-slate-700 border border-[#d1d3e2] rounded-lg text-xs font-bold flex items-center gap-1.5 whitespace-nowrap">
                <i data-lucide="arrow-left" class="w-3.5 h-3.5"></i> Kembali
            </a>
            <a href="{{ route('qa-schedule.print-sst', $schedule) }}"
               target="_blank"
               class="px-3 py-2 bg-[#4e73df] hover:bg-[#3c5fc2] text-white rounded-lg text-xs font-bold flex items-center gap-1.5 whitespace-nowrap">
                <i data-lucide="printer" class="w-3.5 h-3.5"></i> Cetak Laporan SST
            </a>
            @if($schedule->status === 'scheduled')
                <form method="POST" action="{{ route('qa-schedule.execute', $schedule) }}" class="inline">
                    @csrf
                    <button type="submit" class="px-3 py-2 bg-emerald-600 hover:bg-emerald-700 text-white rounded-lg text-xs font-bold flex items-center gap-1.5 whitespace-nowrap" onclick="return confirm('Tandai jadwal ini sebagai selesai dieksekusi?')">
                        <i data-lucide="check-circle-2" class="w-3.5 h-3.5"></i> Tandai Selesai
                    </button>
                </form>
                <form method="POST" action="{{ route('qa-schedule.skip', $schedule) }}" class="inline">
                    @csrf
                    <button type="submit" class="px-3 py-2 bg-slate-200 hover:bg-slate-300 text-slate-700 border border-slate-200 rounded-lg text-xs font-bold flex items-center gap-1.5 whitespace-nowrap" onclick="return confirm('Lewati jadwal ini?')">
                        <i data-lucide="skip" class="w-3.5 h-3.5"></i> Skip
                    </button>
                </form>
            @endif
        </div>
    </div>

    {{-- Flash Messages --}}
    @if(session('success'))
        <div class="mb-2 px-4 py-3 rounded-lg bg-emerald-50 border-l-4 border-[#1cc88a] text-emerald-900 text-xs font-semibold flex items-center justify-between gap-2 shadow-2xs">
            <div class="flex items-center gap-2">
                <i data-lucide="check-circle-2" class="w-4 h-4 text-[#1cc88a] shrink-0"></i>
                <span>{{ session('success') }}</span>
            </div>
            <button type="button" onclick="this.parentElement.remove()" class="text-emerald-600 hover:text-emerald-900"><i data-lucide="x" class="w-4 h-4"></i></button>
        </div>
    @endif
    @if($errors->any())
        <div class="mb-2 px-4 py-3 rounded-lg bg-rose-50 border-l-4 border-[#e74a3b] text-rose-900 text-xs shadow-2xs">
            <div class="font-bold mb-1">Periksa kembali input berikut:</div>
            <ul class="list-disc list-inside space-y-0.5">
                @foreach($errors->all() as $err)
                    <li>{{ $err }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    {{-- Schedule Info Cards --}}
    <div class="grid grid-cols-2 lg:grid-cols-4 gap-3">
        <div class="bg-white rounded-xl border border-[#e3e6f0] p-3.5">
            <div class="text-[10px] font-bold uppercase text-slate-500">Line Produksi</div>
            <div class="text-lg font-extrabold font-mono text-slate-800 mt-0.5">
                <span class="px-2 py-0.5 rounded bg-blue-50 text-[#4e73df] border border-blue-100 text-[10px] font-bold">{{ $schedule->line_code }}</span>
            </div>
        </div>
        <div class="bg-white rounded-xl border border-[#e3e6f0] p-3.5">
            <div class="text-[10px] font-bold uppercase text-slate-500">Program Uji</div>
            <div class="text-lg font-extrabold font-mono {{ $programColor[$schedule->program->code ?? 'sst'] ?? 'text-slate-700'] }} mt-0.5">
                {{ $schedule->program->name ?? '-' }}
            </div>
        </div>
        <div class="bg-white rounded-xl border border-[#e3e6f0] p-3.5">
            <div class="text-[10px] font-bold uppercase text-slate-500">Grup Warna</div>
            <div class="text-lg font-extrabold font-mono text-slate-800 mt-0.5">
                {{ $schedule->colorGroup ? $schedule->colorGroup->group_name : '-' }}
            </div>
        </div>
        <div class="bg-white rounded-xl border border-[#e3e6f0] p-3.5">
            <div class="text-[10px] font-bold uppercase text-slate-500">Status</div>
            <div class="text-lg font-extrabold font-mono mt-0.5">
                <span class="px-2 py-0.5 rounded {{ $statusBadge[$schedule->status] ?? 'bg-slate-100 text-slate-600' }} text-[10px] font-bold">
                    {{ $statusLabel[$schedule->status] ?? $schedule->status }}
                </span>
            </div>
        </div>
    </div>

    {{-- Jadwal & Part Info --}}
    <div class="bg-white rounded-xl border border-[#e3e6f0] p-4 space-y-3">
        <div class="flex flex-wrap items-center justify-between gap-2">
            <div>
                <h3 class="text-xs font-extrabold uppercase text-slate-500">Informasi Jadwal</h3>
            </div>
        </div>
        <div class="grid grid-cols-2 lg:grid-cols-4 gap-3 text-[11px]">
            <div class="bg-[#f8f9fc] rounded-lg p-3">
                <div class="text-[10px] font-bold text-slate-500 uppercase">Tanggal Uji</div>
                <div class="font-mono font-bold text-slate-800">{{ $schedule->test_date->format('d-m-Y') }}</div>
            </div>
            <div class="bg-[#f8f9fc] rounded-lg p-3">
                <div class="text-[10px] font-bold text-slate-500 uppercase">Due Date</div>
                <div class="font-mono font-bold text-slate-800">
                    {{ $schedule->due_date ? $schedule->due_date->format('d-m-Y') : '-' }}
                    @if($schedule->due_date && $schedule->due_date->isPast() && $schedule->status === 'scheduled')
                        <div class="text-[10px] text-rose-600 font-bold mt-0.5">Overdue</div>
                    @endif
                </div>
            </div>
            <div class="bg-[#f8f9fc] rounded-lg p-3">
                <div class="text-[10px] font-bold text-slate-500 uppercase">Part ID</div>
                <div class="font-mono text-slate-700 break-all">{{ $schedule->part_id ?? '-' }}</div>
            </div>
            <div class="bg-[#f8f9fc] rounded-lg p-3">
                <div class="text-[10px] font-bold text-slate-500 uppercase">Nama Part</div>
                <div class="text-slate-700 break-all">{{ $schedule->part_name ?? '-' }}</div>
            </div>
        </div>
        @if($schedule->executed_at)
            <div class="grid grid-cols-2 lg:grid-cols-4 gap-3 text-[11px] mt-3">
                <div class="bg-[#f8f9fc] rounded-lg p-3">
                    <div class="text-[10px] font-bold text-slate-500 uppercase">Dieksekusi Pada</div>
                    <div class="font-mono font-bold text-slate-800">{{ $schedule->executed_at->format('d-m-Y H:i') }}</div>
                </div>
                <div class="bg-[#f8f9fc] rounded-lg p-3">
                    <div class="text-[10px] font-bold text-slate-500 uppercase">Oleh</div>
                    <div class="text-slate-700">{{ $schedule->executedBy ? $schedule->executedBy->name : '-' }}</div>
                </div>
            </div>
        @endif
        @if($schedule->notes)
            <div class="bg-amber-50 border border-amber-100 rounded-lg p-3">
                <div class="text-[10px] font-bold text-amber-800 uppercase mb-1">Catatan</div>
                <div class="text-amber-900 text-xs">{{ $schedule->notes }}</div>
            </div>
        @endif
    </div>

    {{-- Hasil Uji (Result Form or Display) --}}
    @if($schedule->result)
        {{-- Tampilkan hasil yang sudah ada --}}
        <div class="bg-white rounded-xl border border-[#e3e6f0] p-4">
            <div class="flex items-center justify-between mb-3">
                <h3 class="text-xs font-extrabold uppercase text-slate-500 flex items-center gap-1.5">
                    <i data-lucide="check-circle" class="w-3.5 h-3.5"></i> Hasil Uji
                </h3>
                <span class="{{ $verdictBadge[$schedule->result->verdict] ?? 'bg-slate-100 text-slate-600'] }} text-[10px] font-bold px-2 py-0.5">
                    {{ strtoupper($schedule->result->verdict) }}
                </span>
            </div>
            <div class="grid grid-cols-2 lg:grid-cols-4 gap-3 text-[11px]">
                <div class="bg-[#f8f9fc] rounded-lg p-3">
                    <div class="text-[10px] font-bold text-slate-500 uppercase">Verdict</div>
                    <div class="font-mono font-bold text-slate-800">{{ strtoupper($schedule->result->verdict) }}</div>
                </div>
                @if($schedule->program->code === 'sst' || $schedule->program->code === 'cass')
                    <div class="bg-[#f8f9fc] rounded-lg p-3">
                        <div class="text-[10px] font-bold text-slate-500 uppercase">White Rust</div>
                        <div class="font-mono text-slate-800">{{ $schedule->result->white_rust_before ? 'Terdeteksi' : 'Tidak Terdeteksi' }}</div>
                    </div>
                    <div class="bg-[#f8f9fc] rounded-lg p-3">
                        <div class="text-[10px] font-bold text-slate-500 uppercase">Red Rust</div>
                        <div class="font-mono text-slate-800">{{ $schedule->result->red_rust_before ? 'Terdeteksi' : 'Tidak Terdeteksi' }}</div>
                    </div>
                    <div class="bg-[#f8f9fc] rounded-lg p-3">
                        <div class="text-[10px] font-bold text-slate-500 uppercase">Jam Uji Aktual</div>
                        <div class="font-mono font-bold text-slate-800">{{ $schedule->result->actual_hours ?? '-' }} jam</div>
                    </div>
                @elseif($schedule->program->code === 'thickness')
                    <div class="bg-[#f8f9fc] rounded-lg p-3">
                        <div class="text-[10px] font-bold text-slate-500 uppercase">Ketebalan Terukur</div>
                        <div class="font-mono font-bold text-slate-800">{{ $schedule->result->measured_mikron ?? '-' }} µm</div>
                    </div>
                    <div class="bg-[#f8f9fc] rounded-lg p-3">
                        <div class="text-[10px] font-bold text-slate-500 uppercase">Mikron Minimum</div>
                        <div class="font-mono font-bold text-slate-800">{{ $schedule->result->min_required_mikron ?? '-' }} µm</div>
                    </div>
                @endif
            </div>
            @if($schedule->result->notes)
                <div class="mt-3 p-3 bg-[#f8f9fc] rounded border border-[#eef0f6]">
                    <div class="text-[10px] font-bold text-slate-500 uppercase mb-1">Catatan Hasil</div>
                    <div class="text-slate-700 text-xs whitespace-pre-wrap">{{ $schedule->result->notes }}</div>
                </div>
            @endif
        </div>
    @else
        {{-- Form input hasil uji --}}
        @if($schedule->status === 'done')
            <div class="bg-white rounded-xl border border-[#e3e6f0] p-4">
                <h3 class="text-xs font-extrabold uppercase text-slate-500 mb-3">Input Hasil Uji</h3>
                <form method="POST" action="{{ route('qa-schedule.result.store', $schedule) }}" class="space-y-3">
                    @csrf

                    <div class="grid grid-cols-2 lg:grid-cols-4 gap-3">
                        @if($schedule->program->code === 'sst' || $schedule->program->code === 'cass')
                            <div>
                                <label class="block text-[11px] font-bold text-slate-600 mb-1">White Rust Sebelum Waktu Target</label>
                                <div class="flex gap-2">
                                    <label class="flex items-center gap-1.5">
                                        <input type="checkbox" name="white_rust_before" value="1" class="accent-[#e74a3b]">
                                        <span class="text-xs text-slate-700">Terdeteksi</span>
                                    </label>
                                </div>
                                <p class="text-[10px] text-slate-400 mt-1">Centang jika ada white rust sebelum sst_hours/cass_hours.</p>
                            </div>
                            <div>
                                <label class="block text-[11px] font-bold text-slate-600 mb-1">Red Rust Sebelum Waktu Target</label>
                                <div class="flex gap-2">
                                    <label class="flex items-center gap-1.5">
                                        <input type="checkbox" name="red_rust_before" value="1" class="accent-[#e74a3b]">
                                        <span class="text-xs text-slate-700">Terdeteksi</span>
                                    </label>
                                </div>
                                <p class="text-[10px] text-slate-400 mt-1">Centang jika ada red rust sebelum sst_hours/cass_hours.</p>
                            </div>
                            <div>
                                <label class="block text-[11px] font-bold text-slate-600 mb-1">Jam Uji Aktual</label>
                                <input type="number" name="actual_hours" min="0" value="{{ old('actual_hours') }}"
                                    class="w-full px-3 py-2 bg-white border border-[#d1d3e2] rounded-lg text-xs font-semibold text-slate-700 focus:outline-none focus:border-[#4e73df]">
                                <p class="text-[10px] text-slate-400 mt-1">Jam uji aktual (bandingkan dengan sst_hours / cass_hours dari qa_spec_criteria).</p>
                            </div>
                        @elseif($schedule->program->code === 'thickness')
                            <div>
                                <label class="block text-[11px] font-bold text-slate-600 mb-1">Ketebalan Terukur (µm)</label>
                                <input type="number" name="measured_mikron" step="0.01" min="0" value="{{ old('measured_mikron') }}"
                                    class="w-full px-3 py-2 bg-white border border-[#d1d3e2] rounded-lg text-xs font-semibold text-slate-700 focus:outline-none focus:border-[#4e73df]">
                            </div>
                            <div>
                                <label class="block text-[11px] font-bold text-slate-600 mb-1">Mikron Minimum (dari part_all)</label>
                                <input type="number" name="min_required_mikron" step="0.01" min="0" value="{{ old('min_required_mikron') }}"
                                    class="w-full px-3 py-2 bg-white border border-[#d1d3e2] rounded-lg text-xs font-semibold text-slate-700 focus:outline-none focus:border-[#4e73df]">
                                <p class="text-[10px] text-slate-400 mt-1">Verdict: min(high_current, low_current) ≥ part_all.mikron.</p>
                            </div>
                        @endif

                        <div class="lg:col-span-2 flex flex-col">
                            <label class="block text-[11px] font-bold text-slate-600 mb-1">Catatan</label>
                            <textarea name="notes" rows="3" placeholder="Catatan hasil uji..."
                                class="w-full px-3 py-2 bg-white border border-[#d1d3e2] rounded-lg text-xs font-semibold text-slate-700 focus:outline-none focus:border-[#4e73df]">{{ old('notes') }}</textarea>
                        </div>
                    </div>

                    <div class="pt-3 border-t border-[#eef0f6] flex justify-end">
                        <button type="submit" class="px-4 py-2 btn-epindo-green rounded-lg text-xs font-extrabold flex items-center gap-1.5 shadow-xs transition">
                            <i data-lucide="save" class="w-3.5 h-3.5"></i> Simpan Hasil
                        </button>
                    </div>
                </form>
            </div>
        @else
            <div class="bg-white rounded-xl border border-[#e3e6f0] p-4 text-center">
                <div class="w-12 h-12 rounded-full bg-blue-50 flex items-center justify-center mx-auto mb-3">
                    <i data-lucide="clock" class="w-6 h-6 text-[#4e73df]"></i>
                </div>
                <p class="text-xs font-bold text-slate-500">Belum dieksekusi</p>
                <p class="text-[10px] text-slate-400 mt-1">Tandai jadwal ini sebagai selesai terlebih dahulu sebelum menginput hasil uji.</p>
            </div>
        @endif
    @endif

    {{-- Catatan Jadwal --}}
    @if($schedule->notes)
        <div class="bg-amber-50 border border-amber-100 rounded-lg p-3">
            <div class="text-[10px] font-bold text-amber-800 uppercase mb-1">Catatan Jadwal</div>
            <div class="text-amber-900 text-xs whitespace-pre-wrap">{{ $schedule->notes }}</div>
        </div>
    @endif
</div>

@push('scripts')
<script>
    document.addEventListener('DOMContentLoaded', () => {
        lucide.createIcons();
    });
</script>
@endpush
