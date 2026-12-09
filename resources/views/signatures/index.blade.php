@extends('layouts.erp')

@section('title', 'Tanda Tangan Digital — EPINDO')

@section('content')
<section class="space-y-4">
    {{-- Header & Profil TTD Saya --}}
    <div class="grid grid-cols-1 lg:grid-cols-3 gap-4">
        <div class="epindo-card p-4 lg:col-span-2 space-y-3">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <div>
                    <h1 class="text-lg font-extrabold text-[#4e73df] flex items-center gap-2">
                        <i data-lucide="pen-tool" class="w-5 h-5 text-[#1cc88a]"></i>
                        Pusat Tanda Tangan Digital (Semua Modul)
                    </h1>
                    <p class="text-[11px] text-slate-500">
                        Setiap tanda tangan tercatat dengan hash HMAC SHA-256, waktu, jabatan, dan dapat diverifikasi keasliannya.
                    </p>
                </div>
                <a href="{{ route('signatures.verify') }}" target="_blank" class="px-3 py-1.5 rounded-md bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-bold flex items-center gap-1.5">
                    <i data-lucide="shield-check" class="w-3.5 h-3.5"></i> Verifikasi Hash
                </a>
            </div>

            <form method="GET" action="{{ route('signatures.index') }}" class="flex flex-wrap items-center gap-2 pt-2 border-t border-[#e3e6f0]">
                <select name="module" onchange="this.form.submit()" class="px-2.5 py-1.5 bg-white border border-[#d1d3e2] rounded-md text-xs font-semibold text-slate-700">
                    <option value="">Semua Modul</option>
                    @foreach($modules as $k => $lbl)
                        <option value="{{ $k }}" @selected($selectedModule === $k)>{{ $lbl }}</option>
                    @endforeach
                </select>
                <input type="search" name="q" value="{{ $search }}" placeholder="Cari dokumen, penandatangan, atau hash..." class="flex-1 min-w-[200px] px-3 py-1.5 bg-[#f8f9fc] border border-[#d1d3e2] rounded-md text-xs">
                <button type="submit" class="px-3 py-1.5 rounded-md bg-[#4e73df] text-white text-xs font-bold">Cari</button>
            </form>

            @if(session('success'))
                <div class="px-3 py-2 rounded-lg bg-emerald-50 border border-emerald-200 text-xs font-semibold text-emerald-800">{{ session('success') }}</div>
            @endif
        </div>

        {{-- Profil TTD Tersimpan --}}
        <div class="epindo-card p-4 space-y-2">
            <div class="flex items-center justify-between">
                <h2 class="text-xs font-extrabold text-slate-700">Tanda Tangan Profil Saya</h2>
                <span class="text-[10px] text-slate-400">{{ $user?->name }}</span>
            </div>
            @if($user?->default_signature_image)
                <div class="p-2 rounded border border-[#e3e6f0] bg-[#f8f9fc] flex items-center justify-center">
                    <img src="{{ $user->default_signature_image }}" alt="TTD Tersimpan" class="h-14 object-contain">
                </div>
            @endif
            <form method="POST" action="{{ route('signatures.profile.save') }}" id="profile-sig-form" class="space-y-2">
                @csrf
                <input type="hidden" name="signature_image" id="profile-sig-input">
                <canvas id="profile-sig-canvas" width="320" height="100" class="w-full h-24 border border-dashed border-slate-300 rounded bg-white cursor-crosshair touch-none"></canvas>
                <div class="flex items-center justify-between gap-2">
                    <button type="button" id="profile-sig-clear" class="px-2.5 py-1 rounded bg-slate-100 text-slate-600 text-[11px] font-bold">Bersihkan</button>
                    <button type="submit" class="px-3 py-1 rounded bg-[#1cc88a] hover:bg-emerald-600 text-white text-[11px] font-bold">Simpan TTD Profil</button>
                </div>
            </form>
        </div>
    </div>

    {{-- Tabel Riwayat TTD Semua Modul --}}
    <div class="epindo-card overflow-hidden">
        <div class="overflow-x-auto">
            <table class="w-full text-[11px]">
                <thead>
                    <tr class="bg-[#f8f9fc] text-slate-600 font-bold border-b border-[#e3e6f0]">
                        <th class="py-2.5 px-3 text-left">Modul</th>
                        <th class="py-2.5 px-3 text-left">Dokumen</th>
                        <th class="py-2.5 px-3 text-left">Peran / Slot</th>
                        <th class="py-2.5 px-3 text-left">Penandatangan</th>
                        <th class="py-2.5 px-3 text-center">TTD</th>
                        <th class="py-2.5 px-3 text-left">Waktu</th>
                        <th class="py-2.5 px-3 text-left">Kode Hash</th>
                        <th class="py-2.5 px-3 text-center">Status &amp; Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($signatures as $sig)
                        <tr class="border-b border-[#e3e6f0] hover:bg-slate-50">
                            <td class="py-2 px-3 font-semibold text-[#4e73df]">{{ $modules[$sig->document_type] ?? $sig->document_type }}</td>
                            <td class="py-2 px-3 font-semibold text-slate-800">{{ $sig->document_label }}</td>
                            <td class="py-2 px-3">{{ $sig->slot_label }}</td>
                            <td class="py-2 px-3">
                                <div class="font-bold text-slate-800">{{ $sig->signer_name }}</div>
                                <div class="text-[10px] text-slate-400">{{ $sig->signer_title }}</div>
                            </td>
                            <td class="py-2 px-3 text-center">
                                @if($sig->signature_image)
                                    <img src="{{ $sig->signature_image }}" alt="TTD" class="h-8 mx-auto object-contain">
                                @else
                                    <span class="text-[10px] text-slate-400 italic">Stempel Digital</span>
                                @endif
                            </td>
                            <td class="py-2 px-3 font-mono text-[10.5px]">{{ $sig->signed_at->format('d/m/Y H:i') }}</td>
                            <td class="py-2 px-3 font-mono font-bold">
                                <a href="{{ route('signatures.verify', $sig->signature_hash) }}" target="_blank" class="text-emerald-700 hover:underline">#{{ $sig->shortHash() }}</a>
                            </td>
                            <td class="py-2 px-3 text-center">
                                @if($sig->revoked_at)
                                    <span class="px-1.5 py-0.5 rounded bg-rose-100 text-rose-700 text-[10px] font-bold">Dicabut</span>
                                @else
                                    <span class="px-1.5 py-0.5 rounded bg-emerald-100 text-emerald-700 text-[10px] font-bold">SAH</span>
                                    @if($user && ($user->id === $sig->user_id || $user->levelValue() >= 4))
                                        <form method="POST" action="{{ route('signatures.revoke', $sig) }}" class="inline ml-1" onsubmit="return confirm('Cabut tanda tangan ini?')">
                                            @csrf @method('DELETE')
                                            <button type="submit" class="text-[10px] text-rose-600 hover:underline font-bold">Cabut</button>
                                        </form>
                                    @endif
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="8" class="py-8 text-center text-slate-400">Belum ada tanda tangan digital tercatat.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="p-3">{{ $signatures->links() }}</div>
    </div>
</section>

<script>
(function () {
    const canvas = document.getElementById('profile-sig-canvas');
    if (!canvas) return;
    const ctx = canvas.getContext('2d');
    ctx.lineWidth = 2.2;
    ctx.lineCap = 'round';
    ctx.strokeStyle = '#1e293b';
    let drawing = false, hasInk = false;

    const pos = (e) => {
        const r = canvas.getBoundingClientRect();
        const pt = e.touches ? e.touches[0] : e;
        return { x: (pt.clientX - r.left) * (canvas.width / r.width), y: (pt.clientY - r.top) * (canvas.height / r.height) };
    };
    const start = (e) => { drawing = true; const p = pos(e); ctx.beginPath(); ctx.moveTo(p.x, p.y); };
    const move = (e) => { if (!drawing) return; e.preventDefault(); hasInk = true; const p = pos(e); ctx.lineTo(p.x, p.y); ctx.stroke(); };
    const end = () => { drawing = false; };

    canvas.addEventListener('mousedown', start); canvas.addEventListener('mousemove', move); window.addEventListener('mouseup', end);
    canvas.addEventListener('touchstart', start, { passive: false }); canvas.addEventListener('touchmove', move, { passive: false }); canvas.addEventListener('touchend', end);

    document.getElementById('profile-sig-clear')?.addEventListener('click', () => {
        ctx.clearRect(0, 0, canvas.width, canvas.height); hasInk = false;
    });
    document.getElementById('profile-sig-form')?.addEventListener('submit', (e) => {
        if (!hasInk) { e.preventDefault(); alert('Silakan gambar tanda tangan Anda di kotak terlebih dahulu.'); return; }
        document.getElementById('profile-sig-input').value = canvas.toDataURL('image/png');
    });
})();
</script>
@endsection
