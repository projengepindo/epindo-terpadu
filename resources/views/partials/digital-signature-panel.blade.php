@php
    $dsigService = app(\App\Services\DigitalSignatureService::class);
    $dsigMap = $dsigService->forDocument($docType, $docId);
    $dsigSlots = $slots ?? [
        'dibuat' => 'Dibuat',
        'diperiksa' => 'Diperiksa',
        'disetujui' => 'Disetujui',
        'diketahui' => 'Diketahui',
    ];
    $authUser = auth()->user();
@endphp

<div class="epindo-card p-4 space-y-3 no-print">
    <div class="flex flex-wrap items-center justify-between gap-2">
        <h3 class="text-xs font-extrabold text-[#4e73df] flex items-center gap-1.5">
            <i data-lucide="pen-tool" class="w-4 h-4 text-[#1cc88a]"></i>
            Pengesahan Tanda Tangan Digital — {{ $docLabel }}
        </h3>
        <a href="{{ route('signatures.index') }}" class="text-[11px] font-bold text-[#4e73df] hover:underline">Pusat TTD Digital ↗</a>
    </div>

    <div class="grid grid-cols-2 lg:grid-cols-4 gap-3">
        @foreach($dsigSlots as $sKey => $sLabel)
            @php $sig = $dsigMap->get($sKey); @endphp
            <div class="p-3 rounded-lg border {{ $sig ? 'border-emerald-300 bg-emerald-50/40' : 'border-[#e3e6f0] bg-[#f8f9fc]' }} flex flex-col justify-between gap-2">
                <div class="flex items-center justify-between">
                    <span class="text-[10.5px] font-extrabold text-slate-700">{{ $sLabel }}</span>
                    @if($sig)
                        <a href="{{ route('signatures.verify', $sig->signature_hash) }}" target="_blank"
                           class="px-1.5 py-0.5 rounded bg-emerald-100 text-emerald-800 font-mono text-[9px] font-bold hover:underline"
                           title="Klik untuk verifikasi">
                            ✓ #{{ $sig->shortHash() }}
                        </a>
                    @else
                        <span class="px-1.5 py-0.5 rounded bg-slate-200 text-slate-500 text-[9px] font-bold">Belum TTD</span>
                    @endif
                </div>

                @if($sig)
                    <div class="h-14 bg-white border border-emerald-200 rounded flex items-center justify-center p-1">
                        @if($sig->signature_image)
                            <img src="{{ $sig->signature_image }}" alt="TTD {{ $sig->signer_name }}" class="max-h-12 object-contain">
                        @else
                            <span class="text-[10px] font-mono text-emerald-700 font-bold">DIGITAL STAMP</span>
                        @endif
                    </div>
                    <div class="text-[10px] leading-tight">
                        <div class="font-bold text-slate-800">{{ $sig->signer_name }}</div>
                        <div class="text-slate-500">{{ $sig->signer_title }} · {{ $sig->signed_at->format('d/m/y H:i') }}</div>
                    </div>
                @else
                    <div class="h-14 border border-dashed border-slate-300 rounded flex items-center justify-center text-[10px] text-slate-400">
                        Menunggu pengesahan
                    </div>
                    @if($authUser)
                        <button type="button"
                                onclick="window.openDigitalSignModal(@js($docType), @js($docId), @js($docLabel), @js($sKey), @js($sLabel))"
                                class="w-full py-1.5 rounded bg-[#4e73df] hover:bg-[#3658c7] text-white text-[11px] font-bold transition">
                            ✍ Tanda Tangani
                        </button>
                    @endif
                @endif
            </div>
        @endforeach
    </div>
</div>

@once
    {{-- Modal Canvas Tanda Tangan Digital Global --}}
    <div id="dsig-modal" class="fixed inset-0 bg-slate-900/60 z-50 hidden items-center justify-center p-4 no-print">
        <div class="bg-white rounded-xl max-w-md w-full p-5 shadow-2xl border border-[#e3e6f0] space-y-3">
            <div class="flex items-start justify-between border-b border-[#e3e6f0] pb-2">
                <div>
                    <div class="text-[10px] font-bold uppercase text-[#4e73df]">Tanda Tangan Digital</div>
                    <h4 id="dsig-modal-title" class="text-sm font-extrabold text-slate-800">-</h4>
                </div>
                <button type="button" onclick="window.closeDigitalSignModal()" class="text-slate-400 hover:text-slate-700 text-lg leading-none">&times;</button>
            </div>

            <form method="POST" action="{{ route('signatures.sign') }}" id="dsig-form" class="space-y-3">
                @csrf
                <input type="hidden" name="document_type" id="dsig-doc-type">
                <input type="hidden" name="document_id" id="dsig-doc-id">
                <input type="hidden" name="document_label" id="dsig-doc-label">
                <input type="hidden" name="slot_key" id="dsig-slot-key">
                <input type="hidden" name="slot_label" id="dsig-slot-label">
                <input type="hidden" name="signature_image" id="dsig-image-input">

                <div class="text-[11px] text-slate-600">
                    Penandatangan: <b>{{ $authUser?->name ?? 'Guest' }}</b> ({{ $authUser?->job_title ?: ($authUser?->role?->label() ?? '-') }})
                </div>

                @if($authUser?->default_signature_image)
                    <div class="p-2 rounded border border-emerald-200 bg-emerald-50/50 flex items-center justify-between gap-2">
                        <div class="flex items-center gap-2">
                            <img src="{{ $authUser->default_signature_image }}" alt="TTD Profil" class="h-9 bg-white border rounded px-1">
                            <span class="text-[10.5px] font-semibold text-emerald-800">TTD profil tersedia</span>
                        </div>
                        <button type="button" id="dsig-use-saved" class="px-2.5 py-1 rounded bg-emerald-600 text-white text-[10.5px] font-bold">
                            Pakai TTD Profil
                        </button>
                    </div>
                @endif

                <div>
                    <div class="flex items-center justify-between mb-1">
                        <span class="text-[10.5px] font-bold text-slate-600">Atau gambar tanda tangan baru:</span>
                        <button type="button" id="dsig-clear" class="text-[10.5px] text-rose-600 font-bold hover:underline">Bersihkan</button>
                    </div>
                    <canvas id="dsig-canvas" width="380" height="120" class="w-full h-28 border border-dashed border-slate-300 rounded-lg bg-[#f8f9fc] cursor-crosshair touch-none"></canvas>
                </div>

                <label class="flex items-center gap-2 text-[11px] text-slate-600">
                    <input type="checkbox" name="save_as_default" value="1" class="rounded border-slate-300">
                    Simpan sebagai tanda tangan profil saya untuk modul lainnya
                </label>

                <input type="text" name="notes" placeholder="Catatan pengesahan (opsional)" class="w-full px-3 py-1.5 border border-[#d1d3e2] rounded text-xs">

                <div class="flex justify-end gap-2 pt-2 border-t border-[#e3e6f0]">
                    <button type="button" onclick="window.closeDigitalSignModal()" class="px-3 py-1.5 rounded bg-slate-100 text-slate-700 text-xs font-semibold">Batal</button>
                    <button type="submit" class="px-4 py-1.5 rounded bg-[#1cc88a] hover:bg-emerald-600 text-white text-xs font-bold">Sahkan Tanda Tangan</button>
                </div>
            </form>
        </div>
    </div>

    <script>
    (function () {
        const modal = document.getElementById('dsig-modal');
        const canvas = document.getElementById('dsig-canvas');
        if (!modal || !canvas) return;
        const ctx = canvas.getContext('2d');
        ctx.lineWidth = 2.2;
        ctx.lineCap = 'round';
        ctx.strokeStyle = '#1e293b';
        let drawing = false, hasInk = false, useSaved = false;

        const pos = (e) => {
            const r = canvas.getBoundingClientRect();
            const pt = e.touches ? e.touches[0] : e;
            return { x: (pt.clientX - r.left) * (canvas.width / r.width), y: (pt.clientY - r.top) * (canvas.height / r.height) };
        };
        const start = (e) => { drawing = true; useSaved = false; const p = pos(e); ctx.beginPath(); ctx.moveTo(p.x, p.y); };
        const move = (e) => { if (!drawing) return; e.preventDefault(); hasInk = true; const p = pos(e); ctx.lineTo(p.x, p.y); ctx.stroke(); };
        const end = () => { drawing = false; };

        canvas.addEventListener('mousedown', start); canvas.addEventListener('mousemove', move); window.addEventListener('mouseup', end);
        canvas.addEventListener('touchstart', start, { passive: false }); canvas.addEventListener('touchmove', move, { passive: false }); canvas.addEventListener('touchend', end);

        document.getElementById('dsig-clear')?.addEventListener('click', () => {
            ctx.clearRect(0, 0, canvas.width, canvas.height); hasInk = false; useSaved = false;
        });

        document.getElementById('dsig-use-saved')?.addEventListener('click', () => {
            useSaved = true;
            document.getElementById('dsig-image-input').value = '';
            document.getElementById('dsig-form').submit();
        });

        document.getElementById('dsig-form')?.addEventListener('submit', () => {
            if (!useSaved && hasInk) {
                document.getElementById('dsig-image-input').value = canvas.toDataURL('image/png');
            }
        });

        window.openDigitalSignModal = (docType, docId, docLabel, slotKey, slotLabel) => {
            document.getElementById('dsig-doc-type').value = docType;
            document.getElementById('dsig-doc-id').value = docId;
            document.getElementById('dsig-doc-label').value = docLabel;
            document.getElementById('dsig-slot-key').value = slotKey;
            document.getElementById('dsig-slot-label').value = slotLabel;
            document.getElementById('dsig-modal-title').textContent = `${slotLabel} — ${docLabel}`;
            ctx.clearRect(0, 0, canvas.width, canvas.height);
            hasInk = false; useSaved = false;
            modal.classList.remove('hidden');
            modal.classList.add('flex');
        };

        window.closeDigitalSignModal = () => {
            modal.classList.add('hidden');
            modal.classList.remove('flex');
        };
    })();
    </script>
@endonce
