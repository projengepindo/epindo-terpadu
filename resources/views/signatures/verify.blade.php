<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Verifikasi Tanda Tangan Digital — EPINDO</title>
    @vite(['resources/css/app.css'])
    {!! \Illuminate\Support\Facades\Vite::fonts() !!}
</head>
<body class="bg-slate-100 min-h-screen flex items-center justify-center p-4">
    <div class="bg-white rounded-2xl shadow-lg border border-slate-200 max-w-lg w-full p-6 space-y-4">
        <div class="flex items-center justify-between border-b pb-3">
            <div>
                <div class="text-xs font-extrabold text-[#4e73df]">PT. ELEKTROPLATING SUPERINDO</div>
                <h1 class="text-lg font-extrabold text-slate-800">Verifikasi Tanda Tangan Digital</h1>
            </div>
            <a href="{{ route('signatures.index') }}" class="text-xs font-bold text-[#4e73df] hover:underline">← Pusat TTD</a>
        </div>

        <form method="GET" action="{{ route('signatures.verify') }}" class="flex gap-2">
            <input type="text" name="hash" value="{{ $hash }}" placeholder="Masukkan kode hash / awal hash..." class="flex-1 px-3 py-2 border border-slate-300 rounded-lg text-xs font-mono">
            <button type="submit" class="px-4 py-2 bg-[#4e73df] text-white rounded-lg text-xs font-bold">Cek</button>
        </form>

        @if($hash !== '')
            @if($signature)
                <div class="p-4 rounded-xl border {{ $isValid ? 'bg-emerald-50 border-emerald-300' : 'bg-rose-50 border-rose-300' }} space-y-2 text-xs">
                    <div class="font-extrabold text-sm {{ $isValid ? 'text-emerald-800' : 'text-rose-800' }}">
                        {{ $isValid ? '✅ TANDA TANGAN SAH & TERVERIFIKASI' : '⛔ TANDA TANGAN TIDAK VALID / DICABUT' }}
                    </div>
                    <div><b>Modul:</b> {{ $modules[$signature->document_type] ?? $signature->document_type }}</div>
                    <div><b>Dokumen:</b> {{ $signature->document_label }}</div>
                    <div><b>Peran:</b> {{ $signature->slot_label }}</div>
                    <div><b>Penandatangan:</b> {{ $signature->signer_name }} ({{ $signature->signer_title }})</div>
                    <div><b>Waktu:</b> {{ $signature->signed_at->format('d/m/Y H:i:s') }}</div>
                    <div class="font-mono text-[10.5px] break-all text-slate-600"><b>SHA-256 HMAC:</b> {{ $signature->signature_hash }}</div>
                    @if($signature->signature_image)
                        <div class="pt-2 border-t border-slate-200 flex justify-center bg-white rounded p-2">
                            <img src="{{ $signature->signature_image }}" alt="Tanda Tangan" class="h-16 object-contain">
                        </div>
                    @endif
                </div>
            @else
                <div class="p-4 rounded-xl bg-amber-50 border border-amber-300 text-xs text-amber-800 font-semibold">
                    Kode hash <span class="font-mono">{{ $hash }}</span> tidak ditemukan dalam sistem.
                </div>
            @endif
        @endif
    </div>
</body>
</html>
