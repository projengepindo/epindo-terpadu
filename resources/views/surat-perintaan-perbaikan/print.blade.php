@extends('layouts.erp')

@section('title', 'Cetak ISO 9001 '.$order->nomor.' — EPINDO')

@section('content')
<section class="space-y-4">
    <div class="epindo-card p-4 flex flex-wrap items-center justify-between gap-3 no-print">
        <div class="flex items-center gap-3 flex-wrap">
            <label class="text-xs font-extrabold uppercase text-slate-700">Dokumen ISO 9001:</label>
            <select onchange="if(this.value) window.location.href=this.value" class="px-3.5 py-2 bg-slate-50 border border-slate-300 rounded-xl text-xs font-bold text-slate-900 min-w-[290px]">
                @foreach($allOrders as $doc)
                    <option value="{{ route('surat-perintaan-perbaikan.print', ['repairOrder' => $doc, 'appendix' => $includeAppendix ? 1 : 0]) }}" @selected($doc->id === $order->id)>
                        {{ $doc->nomor }} — Dari: {{ $doc->dari_line }} ({{ $doc->tanggal_request->format('d-m-Y') }})
                    </option>
                @endforeach
            </select>

            <form method="GET" action="{{ route('surat-perintaan-perbaikan.print', $order) }}">
                <label class="flex items-center gap-2 text-xs font-semibold text-slate-700 bg-slate-100 px-3 py-2 rounded-xl cursor-pointer">
                    <input type="hidden" name="appendix" value="0">
                    <input type="checkbox" name="appendix" value="1" @checked($includeAppendix) onchange="this.form.submit()" class="rounded text-blue-600">
                    <span>Sertakan Halaman 2 (Riwayat Reschedule &amp; Foto)</span>
                </label>
            </form>
        </div>

        <div class="flex items-center gap-2">
            <a href="{{ route('surat-perintaan-perbaikan.pdf', ['repairOrder' => $order, 'appendix' => $includeAppendix ? 1 : 0]) }}" class="px-4 py-2.5 bg-rose-600 hover:bg-rose-700 text-white rounded-xl text-xs font-bold shadow flex items-center gap-1.5 transition">
                <i data-lucide="file-down" class="w-4 h-4"></i><span>Unduh PDF Server (A4)</span>
            </a>
            <button type="button" onclick="window.print()" class="px-5 py-2.5 bg-blue-600 hover:bg-blue-700 text-white rounded-xl text-xs font-bold shadow flex items-center gap-2 transition">
                <i data-lucide="printer" class="w-4 h-4"></i><span>Cetak Printer (A4)</span>
            </button>
        </div>
    </div>

    <div class="overflow-x-auto pb-8">
        <div id="iso-print-area" class="iso-paper shadow-xl border border-slate-300">
            @include('surat-perintaan-perbaikan.partials.iso-sheet', ['order' => $order, 'sla' => $sla, 'includeAppendix' => $includeAppendix, 'isPdf' => false])
        </div>
    </div>
</section>
@endsection
