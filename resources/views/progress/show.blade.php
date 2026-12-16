@extends('layouts.erp')

@section('title', 'Progress & BAST '.$order->nomor.' — EPINDO ISO 9001')

@section('content')
@php
    $user = auth()->user();
    $editable = $user->canControlProgress();
    $pct = $order->progress_percent;
    $today = $systemToday ?? now();
    $minNextDate = $sla['target_date']->copy()->addDay();
    $suggestedRsDate = ($sla['target_date']->gt($today) ? $sla['target_date'] : $today)->copy()->addDays(3);
@endphp

<section class="space-y-5">
    {{-- Document Switcher --}}
    <div class="epindo-card p-4 flex flex-wrap items-center justify-between gap-3">
        <div class="flex items-center gap-3 flex-wrap flex-1">
            <label class="text-xs font-extrabold uppercase text-slate-700">Pilih SPK / SPP:</label>
            <select onchange="if(this.value) window.location.href=this.value" class="px-3.5 py-2 bg-slate-50 border border-slate-300 rounded-xl text-xs font-bold text-slate-900 min-w-[290px]">
                @foreach($allOrders as $doc)
                    <option value="{{ route('progress.show', $doc) }}" @selected($doc->id === $order->id)>
                        {{ $doc->nomor }} — Line {{ $doc->dari_line }} ({{ $doc->progress_percent }}%)
                    </option>
                @endforeach
            </select>
            <span class="px-2.5 py-1 rounded-lg text-xs font-bold border {{ $order->status->badgeClasses() }}">
                {{ $order->status->value }} • {{ $pct }}%
            </span>
        </div>

        @if(!$editable)
            <div class="text-xs font-semibold text-amber-700 bg-amber-50 border border-amber-200 px-3 py-1.5 rounded-xl">
                Mode Baca Saja: Hanya Level 3 (Penerima SPK) / Level 4 (Admin ISO) yang dapat mengupdate progress
            </div>
        @endif
    </div>

    {{-- Header Summary Card --}}
    <div class="bg-white p-5 rounded-2xl border border-slate-200 shadow-2xs flex flex-wrap items-center justify-between gap-4">
        <div>
            <div class="flex items-center gap-2 flex-wrap">
                <span class="font-mono font-extrabold text-sm text-blue-700">{{ $order->nomor }}</span>
                <span class="px-2 py-0.5 bg-slate-900 text-white rounded text-xs font-bold">Line {{ $order->dari_line }} → {{ $order->kepada }}</span>
                <span class="px-2 py-0.5 rounded border text-xs font-bold {{ $sla['badge_class'] }}">{{ $sla['label'] }}</span>
            </div>
            <h3 class="text-base font-bold text-slate-900 mt-1">{{ $order->nama_alat ?: ($order->jobs->first()?->jenis_pekerjaan ?? '-') }}</h3>
            <p class="text-xs text-slate-500 mt-0.5">Target Kesanggupan Aktif: <b>{{ $sla['target_date']->format('d-m-Y') }}</b></p>
        </div>

        <div class="flex items-center gap-3">
            @can('proposeReschedule', $order)
                @php
                    $requestPayload = [
                        'actionUrl' => route('surat-perintaan-perbaikan.reschedule.store', $order),
                        'nomor' => $order->nomor,
                        'requester' => ($order->diminta_name ?? '-').' ('.$order->dari_line.')',
                        'tanggalRequest' => $order->tanggal_request->format('d-m-Y'),
                        'currentTargetLabel' => $sla['target_date']->format('d-m-Y'),
                        'currentTargetIso' => $sla['target_date']->format('Y-m-d'),
                        'minNewDate' => $minNextDate->format('Y-m-d'),
                        'suggestedDate' => $suggestedRsDate->format('Y-m-d'),
                        'progress' => $pct,
                    ];
                @endphp
                <button type="button"
                    onclick="openRescheduleRequestModal({{ \Illuminate\Support\Js::from($requestPayload) }})"
                    class="px-3.5 py-2 bg-amber-600 hover:bg-amber-700 text-white rounded-xl text-xs font-bold flex items-center gap-1.5">
                    <i data-lucide="calendar-plus" class="w-4 h-4"></i> Ajukan Reschedule
                </button>
            @endcan

            <div class="w-44">
                <div class="flex justify-between text-xs font-bold mb-1"><span>Progress</span><span>{{ $pct }}%</span></div>
                <div class="w-full bg-slate-200 h-3 rounded-full overflow-hidden">
                    <div class="{{ $pct >= 100 ? 'bg-emerald-600' : 'bg-blue-600' }} h-full" style="width: {{ $pct }}%"></div>
                </div>
            </div>
        </div>
    </div>

    {{-- 1. Itemized Progress Sliders --}}
    <form method="POST" action="{{ route('progress.jobs.update', $order) }}" class="bg-white p-5 rounded-2xl border border-slate-200 shadow-2xs space-y-3">
        @csrf
        @method('PATCH')
        <div class="flex items-center justify-between">
            <h4 class="text-xs font-extrabold uppercase text-slate-700">1. Update Realisasi Pekerjaan per Item</h4>
            @if($editable)
                <button type="submit" class="px-4 py-1.5 bg-blue-600 hover:bg-blue-700 text-white rounded-xl text-xs font-bold">Simpan Realisasi</button>
            @endif
        </div>
        @foreach($order->jobs as $idx => $job)
            <div class="p-3.5 bg-slate-50 rounded-xl border border-slate-200 space-y-2">
                <div class="flex flex-wrap justify-between items-center gap-2">
                    <div class="font-bold text-xs text-slate-900">{{ $idx + 1 }}. {{ $job->jenis_pekerjaan }}</div>
                    <div class="flex items-center gap-2">
                        <input type="number" id="job-num-{{ $job->id }}" name="realisasi[{{ $job->id }}]" step="0.1" min="0" max="{{ $job->unit }}" value="{{ $job->realisasi }}" {{ $editable ? '' : 'disabled' }} oninput="syncSlider({{ $job->id }}, {{ $job->unit }}, this.value)" class="w-16 px-2 py-1 bg-white border border-slate-300 rounded text-xs font-bold text-center">
                        <span class="text-xs text-slate-600">/ {{ $job->unit }} {{ $job->satuan }}</span>
                        <span id="job-pct-{{ $job->id }}" class="px-2 py-0.5 bg-blue-600 text-white font-mono text-xs font-bold rounded">{{ $job->percent }}%</span>
                    </div>
                </div>
                <input type="range" id="job-rng-{{ $job->id }}" min="0" max="{{ $job->unit }}" step="{{ $job->unit <= 2 ? 0.1 : 1 }}" value="{{ $job->realisasi }}" {{ $editable ? '' : 'disabled' }} oninput="syncNum({{ $job->id }}, {{ $job->unit }}, this.value)" class="w-full accent-blue-600">
            </div>
        @endforeach
    </form>

    {{-- 2. Tindakan, Hasil Pekerjaan & Waktu + 3 & 4 Spare Part & BAST --}}
    <div class="grid grid-cols-1 lg:grid-cols-2 gap-5">
        <form method="POST" action="{{ route('progress.execution.update', $order) }}" class="bg-white p-5 rounded-2xl border border-slate-200 shadow-2xs space-y-3">
            @csrf
            @method('PATCH')
            <h4 class="text-xs font-extrabold uppercase text-slate-700">2. Tindakan, Hasil Pekerjaan &amp; Waktu Downtime</h4>
            <div>
                <label class="block text-xs font-bold text-slate-700 mb-1">Tindakan Perbaikan yang Dilakukan:</label>
                <textarea name="tindakan" rows="2" {{ $editable ? '' : 'disabled' }} class="w-full px-3 py-2 bg-slate-50 border border-slate-300 rounded-xl text-xs">{{ old('tindakan', $order->tindakan) }}</textarea>
            </div>
            <div>
                <label class="block text-xs font-bold text-slate-700 mb-1">Hasil Pekerjaan:</label>
                <textarea name="hasil_pekerjaan" rows="2" {{ $editable ? '' : 'disabled' }} class="w-full px-3 py-2 bg-slate-50 border border-slate-300 rounded-xl text-xs">{{ old('hasil_pekerjaan', $order->hasil_pekerjaan) }}</textarea>
            </div>
            <div class="grid grid-cols-2 gap-3">
                <div>
                    <label class="block text-[11px] font-bold text-slate-600 mb-1">Waktu Mulai</label>
                    <input type="datetime-local" name="started_at" value="{{ $order->started_at?->format('Y-m-d\TH:i') }}" {{ $editable ? '' : 'disabled' }} class="w-full px-2.5 py-1.5 bg-slate-50 border border-slate-300 rounded-lg text-xs">
                </div>
                <div>
                    <label class="block text-[11px] font-bold text-slate-600 mb-1">Waktu Selesai</label>
                    <input type="datetime-local" name="completed_at" value="{{ $order->completed_at?->format('Y-m-d\TH:i') }}" {{ $editable ? '' : 'disabled' }} class="w-full px-2.5 py-1.5 bg-slate-50 border border-slate-300 rounded-lg text-xs">
                </div>
                <div>
                    <label class="block text-[11px] font-bold text-slate-600 mb-1">Jumlah Waktu Perbaikan / Repair (Jam)</label>
                    <input type="number" step="0.5" min="0" name="repair_hours" value="{{ $order->effectiveRepairHours() }}" {{ $editable ? '' : 'disabled' }} class="w-full px-2.5 py-1.5 bg-slate-50 border border-slate-300 rounded-lg text-xs font-bold">
                </div>
                <div>
                    <label class="block text-[11px] font-bold text-slate-600 mb-1">
                        Jumlah Waktu Down Time (Jam)
                        @if(! $order->isStopDowntime())
                            <span class="ml-1 px-1.5 py-0.5 rounded bg-slate-100 text-slate-500 font-semibold text-[9.5px]">Bukan STOP → Repair</span>
                        @endif
                    </label>
                    @if($order->isStopDowntime())
                        <input type="number" step="0.5" min="0" name="downtime_hours" value="{{ $order->downtime_hours }}" {{ $editable ? '' : 'disabled' }} class="w-full px-2.5 py-1.5 bg-slate-50 border border-slate-300 rounded-lg text-xs font-bold text-rose-700">
                    @else
                        <input type="hidden" name="downtime_hours" value="0">
                        <input type="number" value="0" disabled class="w-full px-2.5 py-1.5 bg-slate-100 border border-slate-200 rounded-lg text-xs font-bold text-slate-400 cursor-not-allowed">
                        <p class="text-[10px] text-slate-400 mt-1">Status bukan STOP/STOP LINE — durasi dihitung sebagai Waktu Perbaikan (Repair).</p>
                    @endif
                </div>
            </div>
            <div>
                <label class="block text-[11px] font-bold text-slate-600 mb-1">Keterangan Waktu / Kendala:</label>
                <input type="text" name="time_keterangan" value="{{ $order->time_keterangan }}" {{ $editable ? '' : 'disabled' }} class="w-full px-3 py-1.5 bg-slate-50 border border-slate-300 rounded-lg text-xs">
            </div>
            @if($editable)
                <button type="submit" class="px-4 py-2 bg-blue-600 hover:bg-blue-700 text-white rounded-xl text-xs font-bold">Simpan Tindakan &amp; Waktu</button>
            @endif
        </form>

        <div class="space-y-5">
            {{-- 3. Spare Part --}}
            <div class="bg-white p-5 rounded-2xl border border-slate-200 shadow-2xs space-y-3">
                <h4 class="text-xs font-extrabold uppercase text-slate-700">3. Spare Part yang Digunakan</h4>
                @if($editable)
                    <form method="POST" action="{{ route('progress.spareparts.store', $order) }}" class="space-y-2">
                        @csrf
                        @if(isset($masterSpareparts) && $masterSpareparts->isNotEmpty())
                            <select name="machine_sparepart_id" onchange="const opt = this.options[this.selectedIndex]; if (opt.value) { this.form.nama_sparepart.value = opt.dataset.name; this.form.satuan.value = opt.dataset.unit; }"
                                class="w-full px-3 py-1.5 bg-blue-50/60 border border-blue-200 rounded-lg text-xs font-semibold text-slate-700">
                                <option value="">-- Pilih dari Master Sparepart (potong stok otomatis) atau ketik manual --</option>
                                @foreach($masterSpareparts as $msp)
                                    <option value="{{ $msp->id }}" data-name="{{ $msp->nama_part }}" data-unit="{{ $msp->satuan }}">
                                        [{{ $msp->code }}] {{ $msp->nama_part }} (Stok: {{ $msp->stok_aktual }} {{ $msp->satuan }})
                                    </option>
                                @endforeach
                            </select>
                        @endif
                        <div class="flex gap-2">
                            <input type="text" name="nama_sparepart" required placeholder="Nama Spare Part..." class="flex-1 px-3 py-1.5 bg-slate-50 border border-slate-300 rounded-lg text-xs">
                            <input type="number" step="0.1" min="0.1" name="jumlah" required placeholder="Jml" class="w-16 px-2 py-1.5 bg-slate-50 border border-slate-300 rounded-lg text-xs">
                            <input type="text" name="satuan" value="Pcs" required class="w-16 px-2 py-1.5 bg-slate-50 border border-slate-300 rounded-lg text-xs">
                            <button type="submit" class="px-3 py-1.5 bg-emerald-600 hover:bg-emerald-700 text-white rounded-lg text-xs font-bold">+</button>
                        </div>
                    </form>
                @endif
                <table class="w-full text-left border-collapse text-xs border border-slate-200">
                    <thead>
                        <tr class="bg-slate-100">
                            <th class="p-2">No</th>
                            <th class="p-2">Spare Part</th>
                            <th class="p-2">Jumlah</th>
                            @if($editable)<th class="p-2 text-center">Hapus</th>@endif
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($order->spareparts as $i => $sp)
                            <tr class="border-t border-slate-200">
                                <td class="p-2">{{ $i + 1 }}</td>
                                <td class="p-2 font-medium">{{ $sp->nama_sparepart }}</td>
                                <td class="p-2 font-bold">{{ $sp->jumlah }} {{ $sp->satuan }}</td>
                                @if($editable)
                                    <td class="p-2 text-center">
                                        <form method="POST" action="{{ route('progress.spareparts.destroy', [$order, $sp]) }}">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" class="text-rose-500 font-bold">×</button>
                                        </form>
                                    </td>
                                @endif
                            </tr>
                        @empty
                            <tr><td colspan="4" class="p-3 text-center text-slate-400">Belum ada spare part</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            {{-- 4. Pelaksana & Serah Terima (BAST) --}}
            <div class="bg-white p-5 rounded-2xl border border-slate-200 shadow-2xs space-y-3">
                <h4 class="text-xs font-extrabold uppercase text-slate-700">4. Pelaksana &amp; Serah Terima Perbaikan (BAST)</h4>
                <div class="space-y-2">
                    @foreach([1, 2, 3] as $slot)
                        @php $worker = $order->workers->firstWhere('slot', $slot); @endphp
                        <div class="flex items-center gap-2">
                            <span class="text-xs font-bold w-5">{{ $slot }}.</span>
                            <input type="text" id="worker-name-{{ $slot }}" value="{{ $worker?->nama }}" placeholder="Nama Teknisi {{ $slot }}" {{ $editable ? '' : 'disabled' }} class="flex-1 px-2.5 py-1.5 bg-slate-50 border border-slate-300 rounded-lg text-xs">
                            @if($worker?->signed)
                                <span class="px-2 py-1 bg-emerald-100 text-emerald-800 rounded text-[10px] font-bold">Signed ✓</span>
                            @endif
                            @if($editable)
                                <button type="button" onclick="signWorker({{ $slot }}, '{{ route('progress.workers.sign', [$order, $slot]) }}')" class="px-2.5 py-1 bg-slate-800 hover:bg-slate-900 text-white rounded text-[10px] font-bold">Sign</button>
                            @endif
                        </div>
                    @endforeach
                </div>

                <div class="grid grid-cols-2 gap-3 pt-2 border-t border-slate-200">
                    <div class="p-3 bg-slate-50 rounded-xl border border-slate-200 text-center">
                        <div class="text-[11px] font-bold text-slate-700">Dibuat (Penerima SPK)</div>
                        <div class="my-2 min-h-[38px] flex flex-col items-center justify-center">
                            @if($order->handover_dibuat_at)
                                @if($order->handover_dibuat_signature_path)
                                    <img src="{{ $order->publicAssetUrl($order->handover_dibuat_signature_path) }}" class="h-8 object-contain">
                                @endif
                                <span class="text-xs font-bold text-emerald-700">{{ $order->handover_dibuat_name }}</span>
                            @else
                                <span class="text-xs text-slate-400">Belum Disahkan</span>
                            @endif
                        </div>
                        @can('signHandoverDibuat', $order)
                            <button type="button" onclick="signHandover('{{ route('progress.handover.sign', [$order, 'dibuat']) }}', 'Serah Terima Perbaikan — Kolom DIBUAT')" class="w-full py-1.5 bg-blue-600 hover:bg-blue-700 text-white rounded-lg text-[11px] font-bold">Sahkan Dibuat</button>
                        @endcan
                    </div>

                    <div class="p-3 bg-slate-50 rounded-xl border border-slate-200 text-center">
                        <div class="text-[11px] font-bold text-slate-700">Diterima (User / Line)</div>
                        <div class="my-2 min-h-[38px] flex flex-col items-center justify-center">
                            @if($order->handover_diterima_at)
                                @if($order->handover_diterima_signature_path)
                                    <img src="{{ $order->publicAssetUrl($order->handover_diterima_signature_path) }}" class="h-8 object-contain">
                                @endif
                                <span class="text-xs font-bold text-emerald-700">{{ $order->handover_diterima_name }}</span>
                            @else
                                <span class="text-xs text-slate-400">Belum Diterima</span>
                            @endif
                        </div>
                        @can('signHandoverDiterima', $order)
                            <button type="button" onclick="signHandover('{{ route('progress.handover.sign', [$order, 'diterima']) }}', 'Serah Terima Perbaikan — Kolom DITERIMA & Close BAST')" class="w-full py-1.5 bg-emerald-600 hover:bg-emerald-700 text-white rounded-lg text-[11px] font-bold">Terima &amp; Close BAST</button>
                        @endcan
                    </div>
                </div>
            </div>
        </div>
    </div>
</section>

<form id="worker-sign-form" method="POST" action="" class="hidden">
    @csrf
    <input type="hidden" name="nama" id="ws-nama">
    <input type="hidden" name="signature_data" id="ws-sig">
</form>

<form id="handover-sign-form" method="POST" action="" class="hidden">
    @csrf
    <input type="hidden" name="signature_data" id="hs-sig">
</form>
    <div class="mt-4">
        @include('partials.digital-signature-panel', [
            'docType' => 'repair_order',
            'docId' => (string) $order->id,
            'docLabel' => 'SPP '.($order->order_number ?? '#'.$order->id),
        ])
    </div>
@endsection

@push('scripts')
<script>
function syncSlider(id, maxUnit, val) {
    const rng = document.getElementById(`job-rng-${id}`);
    const pct = document.getElementById(`job-pct-${id}`);
    if (rng) rng.value = val;
    if (pct) pct.textContent = `${Math.min(100, Math.round((parseFloat(val || 0) / (maxUnit || 1)) * 100))}%`;
}
function syncNum(id, maxUnit, val) {
    const num = document.getElementById(`job-num-${id}`);
    const pct = document.getElementById(`job-pct-${id}`);
    if (num) num.value = val;
    if (pct) pct.textContent = `${Math.min(100, Math.round((parseFloat(val || 0) / (maxUnit || 1)) * 100))}%`;
}
function signWorker(slot, actionUrl) {
    const nama = document.getElementById(`worker-name-${slot}`)?.value.trim() || @json(auth()->user()->name);
    window.openSignatureModal(`Paraf Pelaksana #${slot} (${nama})`, (dataUrl) => {
        const f = document.getElementById('worker-sign-form');
        f.action = actionUrl;
        document.getElementById('ws-nama').value = nama;
        document.getElementById('ws-sig').value = dataUrl;
        f.submit();
    });
}
function signHandover(actionUrl, title) {
    window.openSignatureModal(title, (dataUrl) => {
        const f = document.getElementById('handover-sign-form');
        f.action = actionUrl;
        document.getElementById('hs-sig').value = dataUrl;
        f.submit();
    });
}
</script>
@endpush
