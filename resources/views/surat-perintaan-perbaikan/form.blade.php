@extends('layouts.erp')

@section('title', ($order ? 'Detail Surat Permintaan Perbaikan '.$order->nomor : 'Input Permintaan Perbaikan Baru').' — EPINDO ISO 9001')

@section('content')
@php
    $user = auth()->user();
    $isEdit = $order !== null;
    $pmPrefill = $pmPrefill ?? null;
    $reqDate = old('tanggal_request', $order?->tanggal_request?->format('Y-m-d') ?? $today->format('Y-m-d'));
    $commitDate = old('commitment_date', $order?->effective_commitment_date?->format('Y-m-d') ?? $reqDate);
    $jobsList = old('jobs', $order?->jobs?->map(fn($j) => [
        'jenis_pekerjaan' => $j->jenis_pekerjaan,
        'unit' => $j->unit,
        'satuan' => $j->satuan,
        'target_date' => $j->target_date->format('Y-m-d'),
        'realisasi' => $j->realisasi,
    ])->all() ?? [[
        'jenis_pekerjaan' => $pmPrefill['jenis_pekerjaan'] ?? '',
        'unit' => 1,
        'satuan' => 'Unit',
        'target_date' => $commitDate,
        'realisasi' => 0,
    ]]);
@endphp

<section class="space-y-5">
    <div class="epindo-card overflow-hidden">
        <div class="epindo-card-header flex flex-wrap items-center justify-between gap-3">
            <div>
                <div class="flex items-center gap-2">
                    <span class="px-2 py-0.5 bg-[#4e73df] text-white font-mono text-[10px] font-bold rounded">FES-AGA-0-007</span>
                    <span class="text-xs text-slate-500 font-semibold">User Aktif: {{ $user->name }} ({{ $user->level?->label() ?? $user->role?->label() ?? 'User' }})</span>
                    @if($isEdit)
                        <span class="px-2 py-0.5 rounded border text-[10px] font-bold {{ $order->status->badgeClasses() }}">{{ $order->status->value }}</span>
                    @endif
                </div>
                <h2 class="text-base font-bold text-[#4e73df] mt-1">
                    {{ $isEdit ? "Detail & Edit Surat Permohonan: {$order->nomor}" : 'Input Surat Permohonan Perbaikan Baru' }}
                </h2>
            </div>
            <div class="flex items-center gap-2">
                @if($isEdit)
                    <a href="{{ route('progress.show', $order) }}" class="px-3 py-1.5 btn-epindo-green rounded-md text-xs font-bold">Progress &amp; BAST</a>
                    <a href="{{ route('surat-perintaan-perbaikan.print', $order) }}" class="px-3 py-1.5 bg-white hover:bg-slate-50 text-slate-700 border border-[#d1d3e2] rounded-md text-xs font-semibold">Cetak PDF ISO</a>
                @endif
                <a href="{{ route('surat-perintaan-perbaikan.index') }}" class="px-3 py-1.5 bg-white hover:bg-slate-50 text-slate-700 border border-[#d1d3e2] rounded-md text-xs font-semibold flex items-center gap-1.5">
                    <i data-lucide="arrow-left" class="w-3.5 h-3.5"></i> Kembali
                </a>
            </div>
        </div>

        @if($isEdit && $order->revision_note && $order->status === \App\Enums\RepairStatus::Revision)
            <div class="mx-6 mt-5 p-3.5 bg-rose-50 border border-rose-200 rounded-xl text-xs text-rose-800">
                <b>Catatan Revisi Supervisor:</b> {{ $order->revision_note }}
            </div>
        @endif

        @if($pmPrefill)
            <div class="mx-6 mt-5 p-3.5 bg-amber-50 border border-amber-200 rounded-xl text-xs text-amber-900 flex flex-wrap items-center justify-between gap-2">
                <div>
                    <b>Tindak Lanjut Temuan Preventive Maintenance:</b> {{ $pmPrefill['label'] }}
                </div>
                <a href="{{ route('preventive-maintenance.index') }}" class="text-[11px] font-bold text-[#4e73df] hover:underline">Kembali ke PM →</a>
            </div>
        @elseif($isEdit && $order->sourcePmExecution)
            <div class="mx-6 mt-5 p-3.5 bg-blue-50 border border-blue-200 rounded-xl text-xs text-blue-900 flex flex-wrap items-center justify-between gap-2">
                <div>
                    <b>Terhubung dengan Temuan PM:</b>
                    {{ $order->maintenanceMachine?->name ?? $order->nama_alat }}
                    @if($order->sourcePmExecution->plan)
                        · {{ $order->sourcePmExecution->plan->name }}
                    @endif
                    ({{ $order->sourcePmExecution->scheduled_date?->format('d-m-Y') }})
                </div>
                <a href="{{ route('preventive-maintenance.index') }}" class="text-[11px] font-bold text-[#4e73df] hover:underline">Lihat Modul PM →</a>
            </div>
        @endif

        <form id="spp-main-form" method="POST" action="{{ $isEdit ? route('surat-perintaan-perbaikan.update', $order) : route('surat-perintaan-perbaikan.store') }}" enctype="multipart/form-data" class="p-5 sm:p-6 space-y-6">
            @csrf
            @if($isEdit) @method('PUT') @endif

            <input type="hidden" name="sketch_data_url" id="f-sketch-data">
            <input type="hidden" name="sketch_changed" id="f-sketch-changed" value="0">
            @if(!$isEdit)
                <input type="hidden" name="diminta_signature_data" id="f-initial-diminta-sig">
                @if(old('maintenance_machine_id', $pmPrefill['maintenance_machine_id'] ?? null))
                    <input type="hidden" name="maintenance_machine_id" value="{{ old('maintenance_machine_id', $pmPrefill['maintenance_machine_id'] ?? null) }}">
                @endif
                @if(old('source_pm_execution_id', $pmPrefill['source_pm_execution_id'] ?? null))
                    <input type="hidden" name="source_pm_execution_id" value="{{ old('source_pm_execution_id', $pmPrefill['source_pm_execution_id'] ?? null) }}">
                @endif
            @endif

            {{-- 1. Identitas Surat & Kesanggupan Tanggal Perbaikan --}}
            <div class="space-y-4">
                <h3 class="text-xs font-extrabold uppercase tracking-wider text-slate-700 border-b border-slate-200 pb-2 flex items-center gap-2">
                    <span class="w-5 h-5 rounded-full bg-blue-600 text-white flex items-center justify-center text-[11px]">1</span>
                    Identitas Surat Permohonan &amp; Kesanggupan Tanggal Perbaikan
                </h3>

                <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-6 gap-3.5">
                    <div>
                        <label class="block text-xs font-bold text-slate-700 mb-1">Nomor Surat Permintaan Perbaikan *</label>
                        <input type="text" name="nomor" value="{{ old('nomor', $suggestedNomor) }}" required class="w-full px-3 py-2 bg-slate-50 border border-slate-300 rounded-xl text-xs font-mono font-bold">
                    </div>
                    <div>
                        <label class="block text-xs font-bold text-slate-700 mb-1">Tanggal Request *</label>
                        <input type="date" id="f-tanggal" name="tanggal_request" value="{{ $reqDate }}" required onchange="syncDefaultCommitDate()" class="w-full px-3 py-2 bg-slate-50 border border-slate-300 rounded-xl text-xs font-semibold">
                    </div>
                    <div>
                        <label class="block text-xs font-bold text-slate-700 mb-1">Waktu *</label>
                        <input type="time" name="waktu_request" value="{{ old('waktu_request', $order?->waktu_request ?? '08:30') }}" required class="w-full px-3 py-2 bg-slate-50 border border-slate-300 rounded-xl text-xs">
                    </div>
                    <div>
                        <label class="block text-xs font-bold text-slate-700 mb-1">Kepada *</label>
                        <select name="kepada" required class="w-full px-3 py-2 bg-slate-50 border border-slate-300 rounded-xl text-xs font-semibold">
                            @foreach(['GA', 'Maintenance', 'Engineering'] as $dept)
                                <option value="{{ $dept }}" @selected(old('kepada', $order?->kepada ?? ($pmPrefill['kepada'] ?? 'GA')) === $dept)>{{ $dept }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label class="block text-xs font-bold text-slate-700 mb-1">Dari (Line) *</label>
                        <input type="text" name="dari_line" list="line-datalist" value="{{ old('dari_line', $defaultLine) }}" required class="w-full px-3 py-2 bg-slate-50 border border-slate-300 rounded-xl text-xs font-bold">
                        <datalist id="line-datalist">
                            <option value="PZIR"><option value="PZ6"><option value="PHC"><option value="PBR"><option value="PN1"><option value="PEN">
                        </datalist>
                    </div>
                    <div class="bg-blue-50/70 p-2 rounded-xl border border-blue-200">
                        <label class="block text-[11px] font-extrabold text-blue-900 mb-1">Kesanggupan Tgl Perbaikan</label>
                        <input type="date" id="f-commitment-date" name="commitment_date" value="{{ $commitDate }}" {{ $user->canActAsReceiverSpk() ? '' : 'readonly' }} class="w-full px-2.5 py-1.5 {{ $user->canActAsReceiverSpk() ? 'bg-white' : 'bg-slate-100 cursor-not-allowed' }} border border-blue-300 rounded-lg text-xs font-bold text-blue-800">
                        <span class="block text-[10px] text-blue-700 mt-0.5 font-semibold">
                            {{ $order?->commitment_set_by_spk ? 'Ditetapkan Penerima SPK' : 'Default = Tgl Request' }}
                        </span>
                    </div>
                </div>

                {{-- 3-Stage ISO Authorization Boxes --}}
                <div class="grid grid-cols-1 md:grid-cols-3 gap-4 bg-slate-50 p-4 rounded-2xl border border-slate-200">
                    {{-- 1. Diminta --}}
                    <div class="bg-white p-3.5 rounded-xl border border-slate-200 flex flex-col justify-between">
                        <div>
                            <div class="flex items-center justify-between mb-1">
                                <span class="text-xs font-extrabold text-slate-800">1. Diminta (Pembuat)</span>
                                <span class="text-[10px] font-bold px-2 py-0.5 rounded bg-blue-50 text-blue-700">Level 1+</span>
                            </div>
                            <div id="sig-preview-diminta" class="h-16 border border-dashed border-slate-300 rounded-lg flex flex-col items-center justify-center text-[11px] text-slate-400 my-2 bg-slate-50/50">
                                @if($order?->diminta_at)
                                    @if($order->diminta_signature_path)
                                        <img src="{{ $order->publicAssetUrl($order->diminta_signature_path) }}" class="h-9 object-contain">
                                    @endif
                                    <span class="text-[10px] font-bold text-slate-800 leading-none">{{ $order->diminta_name }}</span>
                                    <span class="text-[9px] text-slate-500 font-mono">{{ $order->diminta_at->format('d-m-Y H:i') }}</span>
                                @else
                                    <span>Belum ditandatangani</span>
                                @endif
                            </div>
                        </div>
                        @if($isEdit)
                            <button type="button" {{ $user->canSignDiminta() ? '' : 'disabled' }} onclick="openOrderSign('diminta', 'Pengesahan Pembuat Permohonan (Kolom Diminta)')" class="w-full py-2 bg-blue-600 hover:bg-blue-700 disabled:bg-slate-200 disabled:text-slate-400 text-white rounded-lg text-xs font-bold">
                                Tanda Tangani "Diminta"
                            </button>
                        @else
                            <button type="button" {{ $user->canSignDiminta() ? '' : 'disabled' }} onclick="openInitialDimintaSign()" class="w-full py-2 bg-blue-600 hover:bg-blue-700 disabled:bg-slate-200 disabled:text-slate-400 text-white rounded-lg text-xs font-bold">
                                Bubuhkan TTD "Diminta" (Saat Simpan)
                            </button>
                        @endif
                    </div>

                    {{-- 2. Diperiksa --}}
                    <div class="bg-white p-3.5 rounded-xl border border-slate-200 flex flex-col justify-between">
                        <div>
                            <div class="flex items-center justify-between mb-1">
                                <span class="text-xs font-extrabold text-slate-800">2. Diperiksa (Supervisor)</span>
                                <span class="text-[10px] font-bold px-2 py-0.5 rounded bg-amber-50 text-amber-700">Level 2+</span>
                            </div>
                            <div class="h-16 border border-dashed border-slate-300 rounded-lg flex flex-col items-center justify-center text-[11px] text-slate-400 my-2 bg-slate-50/50">
                                @if($order?->diperiksa_at)
                                    @if($order->diperiksa_signature_path)
                                        <img src="{{ $order->publicAssetUrl($order->diperiksa_signature_path) }}" class="h-9 object-contain">
                                    @endif
                                    <span class="text-[10px] font-bold text-slate-800 leading-none">{{ $order->diperiksa_name }}</span>
                                    <span class="text-[9px] text-slate-500 font-mono">{{ $order->diperiksa_at->format('d-m-Y H:i') }}</span>
                                @else
                                    <span>Belum ditandatangani</span>
                                @endif
                            </div>
                        </div>
                        <div class="flex gap-1.5">
                            <button type="button" {{ ($isEdit && $user->canSignDiperiksa()) ? '' : 'disabled' }} onclick="openOrderSign('diperiksa', 'Verifikasi Supervisor (Kolom Diperiksa)')" class="flex-1 py-2 bg-amber-600 hover:bg-amber-700 disabled:bg-slate-200 disabled:text-slate-400 text-white rounded-lg text-xs font-bold">
                                Verifikasi &amp; TTD
                            </button>
                            @if($isEdit && $user->canSignDiperiksa())
                                <button type="button" onclick="promptRevision()" class="px-2.5 py-2 bg-rose-50 hover:bg-rose-100 text-rose-700 border border-rose-200 rounded-lg text-xs font-bold" title="Kembalikan Revisi">
                                    <i data-lucide="rotate-ccw" class="w-4 h-4"></i>
                                </button>
                            @endif
                        </div>
                    </div>

                    {{-- 3. Diterima --}}
                    <div class="bg-white p-3.5 rounded-xl border border-slate-200 flex flex-col justify-between">
                        <div>
                            <div class="flex items-center justify-between mb-1">
                                <span class="text-xs font-extrabold text-slate-800">3. Diterima (Penerima SPK)</span>
                                <span class="text-[10px] font-bold px-2 py-0.5 rounded bg-emerald-50 text-emerald-700">Level 3+</span>
                            </div>
                            <div class="h-16 border border-dashed border-slate-300 rounded-lg flex flex-col items-center justify-center text-[11px] text-slate-400 my-2 bg-slate-50/50">
                                @if($order?->diterima_at)
                                    @if($order->diterima_signature_path)
                                        <img src="{{ $order->publicAssetUrl($order->diterima_signature_path) }}" class="h-9 object-contain">
                                    @endif
                                    <span class="text-[10px] font-bold text-slate-800 leading-none">{{ $order->diterima_name }}</span>
                                    <span class="text-[9px] text-slate-500 font-mono">{{ $order->diterima_at->format('d-m-Y H:i') }}</span>
                                @else
                                    <span>Belum ditandatangani</span>
                                @endif
                            </div>
                        </div>
                        <button type="button" {{ ($isEdit && $user->canActAsReceiverSpk()) ? '' : 'disabled' }} onclick="openOrderSign('diterima', 'Penerimaan SPK oleh GA / Maintenance (Kolom Diterima)')" class="w-full py-2 bg-emerald-600 hover:bg-emerald-700 disabled:bg-slate-200 disabled:text-slate-400 text-white rounded-lg text-xs font-bold">
                            Terima SPK &amp; TTD "Diterima"
                        </button>
                    </div>
                </div>
            </div>

            {{-- 2. Rincian Permohonan Perbaikan --}}
            <div class="space-y-3">
                <div class="flex flex-wrap items-center justify-between gap-2 border-b border-slate-200 pb-2">
                    <h3 class="text-xs font-extrabold uppercase tracking-wider text-slate-700 flex items-center gap-2">
                        <span class="w-5 h-5 rounded-full bg-blue-600 text-white flex items-center justify-center text-[11px]">2</span>
                        Permohonan Perbaikan (Nama Alat/Equipment/Tool/Job &amp; Jenis Pekerjaan)
                    </h3>
                    <button type="button" onclick="addJobRow()" class="px-3 py-1.5 bg-blue-50 hover:bg-blue-100 text-blue-700 border border-blue-200 rounded-lg text-xs font-bold flex items-center gap-1">
                        <i data-lucide="plus" class="w-3.5 h-3.5"></i> Tambah Baris Pekerjaan
                    </button>
                </div>

                <div>
                    <label class="block text-xs font-bold text-slate-700 mb-1">1. Nama Alat / Equipment / Tool / Job :</label>
                    <input type="text" name="nama_alat" value="{{ old('nama_alat', $order?->nama_alat ?? ($pmPrefill['nama_alat'] ?? '')) }}" placeholder="Contoh: Lantai Grating & Konstruksi Line PZIR" class="w-full px-3.5 py-2 bg-slate-50 border border-slate-300 rounded-xl text-xs font-medium">
                </div>

                <div class="overflow-x-auto border border-slate-200 rounded-xl">
                    <table class="w-full text-left border-collapse text-xs">
                        <thead>
                            <tr class="bg-slate-100 text-slate-700 uppercase border-b border-slate-200">
                                <th class="py-2.5 px-3 w-12 text-center">No</th>
                                <th class="py-2.5 px-3">Jenis Pekerjaan *</th>
                                <th class="py-2.5 px-3 w-24">Unit *</th>
                                <th class="py-2.5 px-3 w-24">Satuan</th>
                                <th class="py-2.5 px-3 w-36">Target Item *</th>
                                <th class="py-2.5 px-3 w-24">Realisasi</th>
                                <th class="py-2.5 px-3 w-12 text-center">Hapus</th>
                            </tr>
                        </thead>
                        <tbody id="f-jobs-tbody" class="divide-y divide-slate-200">
                            @foreach($jobsList as $idx => $j)
                                <tr class="bg-white job-row">
                                    <td class="py-2 px-3 text-center font-bold text-slate-600 row-num">{{ $idx + 1 }}</td>
                                    <td class="py-2 px-3"><input type="text" name="jobs[{{ $idx }}][jenis_pekerjaan]" required value="{{ $j['jenis_pekerjaan'] }}" placeholder="Uraian jenis pekerjaan..." class="w-full px-2.5 py-1.5 bg-slate-50 border border-slate-300 rounded-lg text-xs"></td>
                                    <td class="py-2 px-3"><input type="number" step="0.1" min="0.1" name="jobs[{{ $idx }}][unit]" required value="{{ $j['unit'] }}" class="w-full px-2 py-1.5 bg-slate-50 border border-slate-300 rounded-lg text-xs font-bold"></td>
                                    <td class="py-2 px-3"><input type="text" name="jobs[{{ $idx }}][satuan]" required value="{{ $j['satuan'] }}" class="w-full px-2 py-1.5 bg-slate-50 border border-slate-300 rounded-lg text-xs"></td>
                                    <td class="py-2 px-3"><input type="date" name="jobs[{{ $idx }}][target_date]" required value="{{ $j['target_date'] }}" class="w-full px-2 py-1.5 bg-slate-50 border border-slate-300 rounded-lg text-xs"></td>
                                    <td class="py-2 px-3"><input type="number" step="0.1" min="0" name="jobs[{{ $idx }}][realisasi]" value="{{ $j['realisasi'] ?? 0 }}" class="w-full px-2 py-1.5 bg-slate-50 border border-slate-300 rounded-lg text-xs text-center"></td>
                                    <td class="py-2 px-3 text-center"><button type="button" onclick="removeJobRow(this)" class="text-slate-400 hover:text-rose-600"><i data-lucide="trash-2" class="w-4 h-4"></i></button></td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>

                <div>
                    <label class="block text-xs font-bold text-slate-700 mb-1">2. Detail (Jika ada gambar harap dilampirkan dengan menggunakan kertas lain) :</label>
                    <textarea name="detail" rows="2" class="w-full px-3.5 py-2 bg-slate-50 border border-slate-300 rounded-xl text-xs">{{ old('detail', $order?->detail ?? ($pmPrefill['detail'] ?? '')) }}</textarea>
                </div>
            </div>

            {{-- 3. Penyebab, Sketsa Teknis & Upload Foto --}}
            <div class="space-y-3">
                <h3 class="text-xs font-extrabold uppercase tracking-wider text-slate-700 border-b border-slate-200 pb-2 flex items-center gap-2">
                    <span class="w-5 h-5 rounded-full bg-blue-600 text-white flex items-center justify-center text-[11px]">3</span>
                    Penyebab, Sketsa Teknis &amp; Lampiran Foto (Klik Gambar untuk Layar Penuh)
                </h3>

                <div class="grid grid-cols-1 lg:grid-cols-12 gap-5">
                    <div class="lg:col-span-5 space-y-4">
                        <div>
                            <label class="block text-xs font-bold text-slate-700 mb-1">Analisa Penyebab Kerusakan:</label>
                            <textarea name="penyebab" rows="3" class="w-full px-3.5 py-2 bg-slate-50 border border-slate-300 rounded-xl text-xs">{{ old('penyebab', $order?->penyebab) }}</textarea>
                        </div>

                        <div class="bg-slate-50 p-4 rounded-2xl border border-dashed border-slate-300 space-y-3">
                            <div class="flex items-center justify-between gap-2">
                                <label class="text-xs font-extrabold text-slate-800">Upload Foto / Lampiran</label>
                                <select name="photo_category" class="px-2 py-1 bg-white border border-slate-300 rounded-lg text-[11px] font-semibold">
                                    <option value="Kondisi Awal (Before)">Kondisi Awal (Before)</option>
                                    <option value="Lampiran Gambar Teknis">Lampiran Gambar Teknis</option>
                                    <option value="Progress Lapangan">Progress Lapangan</option>
                                    <option value="Hasil Akhir (After)">Hasil Akhir (After)</option>
                                </select>
                            </div>
                            <input type="file" name="photos[]" accept="image/*" multiple class="block w-full text-xs text-slate-600 file:mr-3 file:py-1.5 file:px-3 file:rounded-xl file:border-0 file:text-xs file:font-bold file:bg-blue-600 file:text-white cursor-pointer">

                            @if($isEdit && $order->photos->isNotEmpty())
                                @php
                                    $galleryItems = $order->photos->map(fn($p) => ['src' => $p->url, 'caption' => "[{$p->category}] {$p->caption}"])->values()->all();
                                @endphp
                                <div class="grid grid-cols-2 sm:grid-cols-3 gap-2.5">
                                    @foreach($order->photos as $pIdx => $photo)
                                        <div class="relative group rounded-xl overflow-hidden border border-slate-300 bg-white aspect-video">
                                            <img src="{{ $photo->url }}" onclick='openLightbox(@json($galleryItems), {{ $pIdx }})' class="w-full h-full object-cover cursor-zoom-in" title="Klik untuk tampilan penuh">
                                            <span class="absolute bottom-1 left-1 px-1.5 py-0.5 bg-slate-900/80 text-white text-[9px] rounded">{{ $photo->category }}</span>
                                            <button type="button" onclick="deleteAttachedPhoto('{{ route('surat-perintaan-perbaikan.photos.destroy', [$order, $photo]) }}')" class="absolute top-1 right-1 w-5 h-5 bg-rose-600 text-white rounded-full text-[10px] flex items-center justify-center">×</button>
                                        </div>
                                    @endforeach
                                </div>
                            @endif
                        </div>
                    </div>

                    <div class="lg:col-span-7 bg-slate-50 p-4 rounded-2xl border border-slate-200 flex flex-col">
                        <div class="flex flex-wrap items-center justify-between gap-2 mb-2">
                            <span class="text-xs font-extrabold text-slate-800">Sketsa Teknis Kolom Penyebab</span>
                            <div class="flex flex-wrap items-center gap-1 bg-white p-1 rounded-xl border border-slate-200">
                                <button type="button" onclick="setSketchTool('pen')" id="sk-btn-pen" class="sk-tool-btn px-2 py-1 rounded-lg text-xs font-bold bg-blue-600 text-white">Pensil</button>
                                <button type="button" onclick="setSketchTool('line')" id="sk-btn-line" class="sk-tool-btn px-2 py-1 rounded-lg text-xs font-bold text-slate-600">Garis</button>
                                <button type="button" onclick="setSketchTool('rect')" id="sk-btn-rect" class="sk-tool-btn px-2 py-1 rounded-lg text-xs font-bold text-slate-600">Kotak</button>
                                <button type="button" onclick="setSketchTool('text')" id="sk-btn-text" class="sk-tool-btn px-2 py-1 rounded-lg text-xs font-bold text-slate-600">Teks</button>
                                <button type="button" onclick="setSketchTool('eraser')" id="sk-btn-eraser" class="sk-tool-btn px-2 py-1 rounded-lg text-xs font-bold text-slate-600">Hapus</button>
                                <button type="button" onclick="setSketchColor('#0F172A')" class="w-4 h-4 rounded-full bg-slate-900 border border-white ring-1 ring-slate-400 ml-1"></button>
                                <button type="button" onclick="setSketchColor('#DC2626')" class="w-4 h-4 rounded-full bg-red-600 border border-white ring-1 ring-slate-300"></button>
                                <button type="button" onclick="clearSketchCanvas()" class="px-2 py-1 rounded-lg text-[11px] font-bold text-rose-600">Reset</button>
                                <button type="button" onclick="openLightboxSingle(document.getElementById('sketch-canvas').toDataURL('image/png'), 'Sketsa Teknis Kolom Penyebab')" class="px-2 py-1 rounded-lg text-[11px] font-bold bg-slate-800 text-white">Full</button>
                            </div>
                        </div>
                        <div id="sk-text-bar" class="hidden mb-2 flex items-center gap-2 bg-blue-50 px-3 py-1.5 rounded-xl border border-blue-200">
                            <span class="text-xs font-bold text-blue-800">Teks:</span>
                            <input type="text" id="sk-text-input" value="Plating" class="flex-1 px-2 py-1 bg-white border border-blue-300 rounded text-xs">
                            <span class="text-[11px] text-blue-700">Klik kanvas untuk menempel</span>
                        </div>
                        <div class="border border-slate-300 rounded-xl overflow-hidden bg-white">
                            <canvas id="sketch-canvas" width="600" height="245" class="sketch-canvas w-full h-[235px] block"></canvas>
                        </div>
                    </div>
                </div>
            </div>

            {{-- 4. Riwayat Reschedule --}}
            @if($isEdit && $order->reschedules->isNotEmpty())
                <div class="space-y-2">
                    <h3 class="text-xs font-extrabold uppercase tracking-wider text-slate-700 border-b border-slate-200 pb-2">
                        4. Riwayat Pengajuan &amp; Approval Reschedule Dokumen Ini
                    </h3>
                    <div class="space-y-2">
                        @foreach($order->reschedules as $r)
                            <div class="p-3 bg-slate-50 border border-slate-200 rounded-xl text-xs">
                                <span class="font-mono font-bold text-slate-900">{{ $r->old_date->format('d-m-Y') }} → {{ $r->new_date->format('d-m-Y') }}</span>
                                <span class="ml-2 px-2 py-0.5 rounded border text-[10px] font-bold {{ $r->status->badgeClasses() }}">{{ $r->status->value }}</span>
                                <div class="text-slate-600 mt-1"><b>{{ $r->category }}:</b> {{ $r->reason }}</div>
                                @if($r->decision_note)
                                    <div class="text-[11px] text-emerald-800 mt-0.5">Keputusan ({{ $r->decided_by_name }}): {{ $r->decision_note }}</div>
                                @endif
                            </div>
                        @endforeach
                    </div>
                </div>
            @endif

            <div class="flex flex-wrap items-center justify-end gap-3 pt-4 border-t border-slate-200">
                <a href="{{ route('surat-perintaan-perbaikan.index') }}" class="px-5 py-2.5 rounded-xl text-xs font-bold text-slate-700 bg-slate-100 hover:bg-slate-200">Batal</a>
                <button type="submit" class="px-6 py-2.5 rounded-xl text-xs font-bold text-white bg-blue-600 hover:bg-blue-700 shadow-md flex items-center gap-2">
                    <i data-lucide="save" class="w-4 h-4"></i> Simpan Dokumen Permohonan
                </button>
            </div>
        </form>
    </div>
</section>

{{-- Hidden helper forms for Sign, Revision, Photo Delete --}}
@if($isEdit)
    <form id="sign-slot-form" method="POST" action="{{ route('surat-perintaan-perbaikan.sign', $order) }}" class="hidden">
        @csrf
        <input type="hidden" name="slot" id="sign-slot-input">
        <input type="hidden" name="signature_data" id="sign-data-input">
    </form>
    <form id="revision-form" method="POST" action="{{ route('surat-perintaan-perbaikan.revision', $order) }}" class="hidden">
        @csrf
        <input type="hidden" name="revision_note" id="revision-note-input">
    </form>
    <form id="delete-photo-form" method="POST" action="" class="hidden">
        @csrf
        @method('DELETE')
    </form>
@endif
@endsection

@push('scripts')
@php
    $existingSketchUrl = $order?->sketch_path ? $order->publicAssetUrl($order->sketch_path) : null;
@endphp
<script>
const EXISTING_SKETCH_URL = @json($existingSketchUrl);
let skTool = 'pen', skColor = '#0F172A', skDrawing = false, skStartX = 0, skStartY = 0, skSnapshot = null;

function syncDefaultCommitDate() {
    const req = document.getElementById('f-tanggal');
    const com = document.getElementById('f-commitment-date');
    if (req && com && com.hasAttribute('readonly')) {
        com.value = req.value;
    }
}

function addJobRow() {
    const tbody = document.getElementById('f-jobs-tbody');
    const idx = tbody.querySelectorAll('.job-row').length;
    const defDate = document.getElementById('f-commitment-date')?.value || '{{ $today->format("Y-m-d") }}';
    const tr = document.createElement('tr');
    tr.className = 'bg-white job-row';
    tr.innerHTML = `
        <td class="py-2 px-3 text-center font-bold text-slate-600 row-num">${idx + 1}</td>
        <td class="py-2 px-3"><input type="text" name="jobs[${idx}][jenis_pekerjaan]" required placeholder="Uraian jenis pekerjaan..." class="w-full px-2.5 py-1.5 bg-slate-50 border border-slate-300 rounded-lg text-xs"></td>
        <td class="py-2 px-3"><input type="number" step="0.1" min="0.1" name="jobs[${idx}][unit]" required value="1" class="w-full px-2 py-1.5 bg-slate-50 border border-slate-300 rounded-lg text-xs font-bold"></td>
        <td class="py-2 px-3"><input type="text" name="jobs[${idx}][satuan]" required value="Unit" class="w-full px-2 py-1.5 bg-slate-50 border border-slate-300 rounded-lg text-xs"></td>
        <td class="py-2 px-3"><input type="date" name="jobs[${idx}][target_date]" required value="${defDate}" class="w-full px-2 py-1.5 bg-slate-50 border border-slate-300 rounded-lg text-xs"></td>
        <td class="py-2 px-3"><input type="number" step="0.1" min="0" name="jobs[${idx}][realisasi]" value="0" class="w-full px-2 py-1.5 bg-slate-50 border border-slate-300 rounded-lg text-xs text-center"></td>
        <td class="py-2 px-3 text-center"><button type="button" onclick="removeJobRow(this)" class="text-slate-400 hover:text-rose-600"><i data-lucide="trash-2" class="w-4 h-4"></i></button></td>
    `;
    tbody.appendChild(tr);
    window.refreshIcons();
}

function removeJobRow(btn) {
    const tbody = document.getElementById('f-jobs-tbody');
    if (tbody.querySelectorAll('.job-row').length <= 1) {
        alert('Minimal 1 baris pekerjaan.');
        return;
    }
    btn.closest('tr').remove();
    tbody.querySelectorAll('.job-row').forEach((tr, i) => {
        tr.querySelector('.row-num').textContent = i + 1;
        tr.querySelectorAll('input').forEach(inp => {
            inp.name = inp.name.replace(/jobs\[\d+\]/, `jobs[${i}]`);
        });
    });
}

function openOrderSign(slot, title) {
    window.openSignatureModal(title, (dataUrl) => {
        document.getElementById('sign-slot-input').value = slot;
        document.getElementById('sign-data-input').value = dataUrl;
        document.getElementById('sign-slot-form').submit();
    });
}

function openInitialDimintaSign() {
    window.openSignatureModal('Pengesahan Pembuat Permohonan (Kolom Diminta)', (dataUrl) => {
        document.getElementById('f-initial-diminta-sig').value = dataUrl;
        document.getElementById('sig-preview-diminta').innerHTML = `<img src="${dataUrl}" class="h-10 object-contain"><span class="text-[10px] font-bold text-emerald-700">Siap Disahkan</span>`;
    });
}

function promptRevision() {
    const note = prompt('Masukkan catatan revisi untuk Pembuat Surat Permintaan Perbaikan:', 'Mohon lengkapi detail analisa penyebab kerusakan.');
    if (note !== null) {
        document.getElementById('revision-note-input').value = note;
        document.getElementById('revision-form').submit();
    }
}

function deleteAttachedPhoto(url) {
    if (!confirm('Hapus foto lampiran ini?')) return;
    const f = document.getElementById('delete-photo-form');
    f.action = url;
    f.submit();
}

function setSketchTool(tool) {
    skTool = tool;
    document.querySelectorAll('.sk-tool-btn').forEach(b => {
        b.classList.remove('bg-blue-600', 'text-white');
        b.classList.add('text-slate-600');
    });
    const el = document.getElementById(`sk-btn-${tool}`);
    if (el) { el.classList.add('bg-blue-600', 'text-white'); el.classList.remove('text-slate-600'); }
    document.getElementById('sk-text-bar')?.classList.toggle('hidden', tool !== 'text');
}

function setSketchColor(color) { skColor = color; if (skTool === 'eraser') setSketchTool('pen'); }
function clearSketchCanvas() {
    const c = document.getElementById('sketch-canvas');
    const ctx = c.getContext('2d');
    ctx.fillStyle = '#FFFFFF';
    ctx.fillRect(0, 0, c.width, c.height);
    document.getElementById('f-sketch-changed').value = '1';
}

document.addEventListener('DOMContentLoaded', () => {
    const canvas = document.getElementById('sketch-canvas');
    if (!canvas) return;
    const ctx = canvas.getContext('2d');
    ctx.fillStyle = '#FFFFFF';
    ctx.fillRect(0, 0, canvas.width, canvas.height);
    ctx.lineCap = 'round';
    ctx.lineJoin = 'round';

    const existingSketch = EXISTING_SKETCH_URL;
    if (existingSketch) {
        const img = new Image();
        img.onload = () => ctx.drawImage(img, 0, 0, canvas.width, canvas.height);
        img.src = existingSketch;
    }

    const pos = (e) => {
        const r = canvas.getBoundingClientRect();
        const cx = e.touches ? e.touches[0].clientX : e.clientX;
        const cy = e.touches ? e.touches[0].clientY : e.clientY;
        return { x: (cx - r.left) * (canvas.width / r.width), y: (cy - r.top) * (canvas.height / r.height) };
    };

    const start = (e) => {
        e.preventDefault();
        document.getElementById('f-sketch-changed').value = '1';
        const { x, y } = pos(e);
        if (skTool === 'text') {
            const txt = document.getElementById('sk-text-input')?.value.trim();
            if (txt) {
                ctx.fillStyle = skColor;
                ctx.font = 'bold 14px Inter, sans-serif';
                ctx.fillText(txt, x, y);
            }
            return;
        }
        skDrawing = true; skStartX = x; skStartY = y;
        skSnapshot = ctx.getImageData(0, 0, canvas.width, canvas.height);
        if (skTool === 'pen' || skTool === 'eraser') { ctx.beginPath(); ctx.moveTo(x, y); }
    };

    const move = (e) => {
        if (!skDrawing) return;
        e.preventDefault();
        const { x, y } = pos(e);
        if (skTool === 'pen') {
            ctx.strokeStyle = skColor; ctx.lineWidth = 2.2; ctx.lineTo(x, y); ctx.stroke();
        } else if (skTool === 'eraser') {
            ctx.strokeStyle = '#FFFFFF'; ctx.lineWidth = 18; ctx.lineTo(x, y); ctx.stroke();
        } else if (skTool === 'line') {
            ctx.putImageData(skSnapshot, 0, 0); ctx.strokeStyle = skColor; ctx.lineWidth = 2.2;
            ctx.beginPath(); ctx.moveTo(skStartX, skStartY); ctx.lineTo(x, y); ctx.stroke();
        } else if (skTool === 'rect') {
            ctx.putImageData(skSnapshot, 0, 0); ctx.strokeStyle = skColor; ctx.lineWidth = 2.2;
            ctx.strokeRect(skStartX, skStartY, x - skStartX, y - skStartY);
        }
    };

    const end = () => { skDrawing = false; };
    canvas.addEventListener('mousedown', start);
    canvas.addEventListener('mousemove', move);
    window.addEventListener('mouseup', end);
    canvas.addEventListener('touchstart', start, { passive: false });
    canvas.addEventListener('touchmove', move, { passive: false });
    canvas.addEventListener('touchend', end);

    document.getElementById('spp-main-form').addEventListener('submit', () => {
        if (document.getElementById('f-sketch-changed').value === '1') {
            document.getElementById('f-sketch-data').value = canvas.toDataURL('image/png');
        }
    });
});
</script>
@endpush
