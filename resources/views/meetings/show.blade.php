@extends('layouts.erp')

@section('title', "{$ma->code} — {$ma->title} — EPINDO")

@section('content')
<section class="space-y-4">
    <div class="epindo-card p-4 flex flex-wrap items-center justify-between gap-3 no-print">
        <div>
            <div class="flex items-center gap-2">
                <span class="px-2 py-0.5 rounded bg-blue-100 text-[#4e73df] font-mono text-xs font-extrabold">{{ $ma->code }}</span>
                <span class="px-2 py-0.5 rounded bg-slate-100 text-slate-700 text-xs font-bold">{{ $ma->typeLabel() }}</span>
                <span class="px-2 py-0.5 rounded-full text-xs font-bold {{ $ma->status === 'closed' ? 'bg-emerald-100 text-emerald-700' : 'bg-amber-100 text-amber-800' }}">{{ strtoupper($ma->status) }}</span>
            </div>
            <h1 class="text-lg font-extrabold text-slate-800 mt-1">{{ $ma->title }}</h1>
        </div>
        <div class="flex items-center gap-2">
            <a href="{{ route('meetings.index') }}" class="px-3 py-1.5 rounded bg-slate-100 text-slate-700 text-xs font-bold">← Daftar MoM &amp; Audit</a>
            <button type="button" onclick="window.print()" class="px-3 py-1.5 rounded bg-slate-700 text-white text-xs font-bold">🖨 Cetak</button>
        </div>
    </div>

    @if(session('success'))
        <div class="px-3 py-2 rounded-lg bg-emerald-50 border border-emerald-200 text-xs font-semibold text-emerald-800 no-print">{{ session('success') }}</div>
    @endif

    {{-- Informasi Umum --}}
    <div class="epindo-card p-4 grid grid-cols-1 md:grid-cols-3 gap-4 text-xs">
        <div>
            <div class="text-[10px] font-bold text-slate-400 uppercase">Waktu &amp; Lokasi</div>
            <div class="font-bold text-slate-800">{{ $ma->meeting_date->format('d/m/Y') }} {{ $ma->start_time }}–{{ $ma->end_time }}</div>
            <div class="text-slate-600">{{ $ma->location ?: '-' }} · Pimpinan/Auditor: <b>{{ $ma->auditor_or_leader ?: '-' }}</b></div>
        </div>
        <div>
            <div class="text-[10px] font-bold text-slate-400 uppercase">Agenda / Ruang Lingkup</div>
            <div class="text-slate-700 whitespace-pre-line">{{ $ma->agenda ?: '-' }}</div>
        </div>
        <div>
            <div class="text-[10px] font-bold text-slate-400 uppercase">Ringkasan Risalah</div>
            <div class="text-slate-700 whitespace-pre-line">{{ $ma->summary ?: '-' }}</div>
        </div>
    </div>

    {{-- Tabel Tindak Lanjut & Closing Aktivitas --}}
    <div class="epindo-card p-4 space-y-3">
        <div class="flex flex-wrap items-center justify-between gap-2">
            <h2 class="text-sm font-extrabold text-[#4e73df]">Tindak Lanjut &amp; Closing Aktivitas</h2>
            <button type="button" onclick="document.getElementById('add-item-box').classList.toggle('hidden')" class="no-print px-3 py-1.5 rounded bg-emerald-600 text-white text-xs font-bold">+ Tambah Tindak Lanjut</button>
        </div>

        <form id="add-item-box" method="POST" action="{{ route('meetings.action-items.store', $ma) }}" class="hidden p-3 bg-[#f8f9fc] rounded-lg border border-[#e3e6f0] grid grid-cols-1 md:grid-cols-6 gap-2 items-end no-print">
            @csrf
            <input type="text" name="topic_or_clause" required placeholder="Topik / Klausul" class="px-2 py-1.5 border rounded text-xs">
            <select name="category" class="px-2 py-1.5 border rounded text-xs"><option>Tindak Lanjut</option><option>NC Major</option><option>NC Minor</option><option>OFI</option><option>Observasi</option></select>
            <input type="text" name="action_plan" required placeholder="Rencana tindak lanjut" class="px-2 py-1.5 border rounded text-xs">
            <select name="department_id" class="px-2 py-1.5 border rounded text-xs"><option value="">-- Bagian --</option>@foreach($departments as $d)<option value="{{ $d->id }}">{{ $d->code }} — {{ $d->name }}</option>@endforeach</select>
            <input type="text" name="pic_name" placeholder="Nama PIC" class="px-2 py-1.5 border rounded text-xs">
            <div class="flex gap-1">
                <input type="date" name="due_date" required value="{{ date('Y-m-d', strtotime('+7 days')) }}" class="flex-1 px-2 py-1.5 border rounded text-xs">
                <button type="submit" class="px-3 py-1.5 rounded bg-[#4e73df] text-white text-xs font-bold">Simpan</button>
            </div>
        </form>

        <div class="overflow-x-auto border border-[#e3e6f0] rounded-lg">
            <table class="w-full text-[11px]">
                <thead>
                    <tr class="bg-[#f8f9fc] text-slate-600 font-bold border-b border-[#e3e6f0]">
                        <th class="py-2 px-2 text-center w-10">No</th>
                        <th class="py-2 px-2 text-left">Topik / Klausul</th>
                        <th class="py-2 px-2 text-left">Kategori</th>
                        <th class="py-2 px-2 text-left">Rencana Tindak Lanjut</th>
                        <th class="py-2 px-2 text-left">Bagian &amp; PIC</th>
                        <th class="py-2 px-2 text-center">Due Date</th>
                        <th class="py-2 px-2 text-center">Progress &amp; Status</th>
                        <th class="py-2 px-2 text-left">Catatan / Bukti Closing</th>
                        <th class="py-2 px-2 text-center no-print">Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($ma->actionItems as $item)
                        @php $over = $item->isOverdue(); $soon = $item->isDueSoon(); @endphp
                        <tr class="border-b border-[#e3e6f0]">
                            <td class="py-2 px-2 text-center font-bold">{{ $item->item_no }}</td>
                            <td class="py-2 px-2 font-semibold text-slate-800">{{ $item->topic_or_clause }}</td>
                            <td class="py-2 px-2"><span class="px-1.5 py-0.5 rounded bg-slate-100 font-bold text-[10px]">{{ $item->category }}</span></td>
                            <td class="py-2 px-2">{{ $item->action_plan }}</td>
                            <td class="py-2 px-2">
                                <div class="font-bold">{{ $item->department?->code ?? '-' }}</div>
                                <div class="text-[10px] text-slate-500">{{ $item->pic_name }}</div>
                            </td>
                            <td class="py-2 px-2 text-center font-mono {{ $over ? 'text-rose-700 font-bold' : ($soon ? 'text-amber-700 font-bold' : '') }}">
                                {{ $item->due_date->format('d/m/Y') }}
                                @if($over)<div class="text-[9px] text-rose-600">OVERDUE</div>@elseif($soon)<div class="text-[9px] text-amber-600">H-3</div>@endif
                            </td>
                            <td class="py-2 px-2 text-center">
                                <div class="font-mono font-bold">{{ $item->progress_pct }}%</div>
                                <span class="px-1.5 py-0.5 rounded-full text-[9.5px] font-bold {{ $item->status === 'closed' ? 'bg-emerald-100 text-emerald-700' : 'bg-amber-100 text-amber-800' }}">{{ strtoupper($item->status) }}</span>
                            </td>
                            <td class="py-2 px-2 text-[10.5px]">
                                {{ $item->closing_notes ?: '-' }}
                                @if($item->evidence_path)
                                    <div><a href="{{ asset('storage/'.$item->evidence_path) }}" target="_blank" class="text-[#4e73df] font-bold hover:underline">📎 Bukti Closing</a></div>
                                @endif
                            </td>
                            <td class="py-2 px-2 text-center no-print">
                                <button type="button"
                                        onclick="openCloseItemModal({{ $item->id }}, @js($item->topic_or_clause), @js($item->status), {{ $item->progress_pct }}, @js($item->closing_notes))"
                                        class="px-2.5 py-1 rounded bg-[#4e73df] text-white text-[10px] font-bold">
                                    {{ $item->status === 'closed' ? 'Edit' : 'Update / Close' }}
                                </button>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="9" class="py-6 text-center text-slate-400">Belum ada item tindak lanjut.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    {{-- Pengesahan Tanda Tangan Digital --}}
    @include('partials.digital-signature-panel', [
        'docType' => 'meeting_audit',
        'docId' => $ma->code,
        'docLabel' => "{$ma->code} — {$ma->title}",
        'slots' => [
            'dibuat' => 'Notulen / Auditor',
            'diperiksa' => 'PIC Bagian Terkait',
            'disetujui' => 'MR / QA',
            'diketahui' => 'Pimpinan / Direktur',
        ],
    ])
</section>

{{-- Modal Update Progress & Closing Aktivitas --}}
<div id="close-item-modal" class="fixed inset-0 bg-slate-900/60 z-50 hidden items-center justify-center p-4 no-print">
    <div class="bg-white rounded-xl max-w-md w-full p-5 shadow-2xl border border-[#e3e6f0] space-y-3">
        <div class="flex items-center justify-between border-b pb-2">
            <h3 id="ci-title" class="text-sm font-extrabold text-[#4e73df]">Update &amp; Closing Aktivitas</h3>
            <button type="button" onclick="closeItemModal()" class="text-slate-400 text-lg">&times;</button>
        </div>
        <form id="ci-form" method="POST" action="" enctype="multipart/form-data" class="space-y-3">
            @csrf @method('PATCH')
            <div class="grid grid-cols-2 gap-2">
                <div>
                    <label class="block text-[11px] font-bold text-slate-600 mb-1">Status</label>
                    <select name="status" id="ci-status" class="w-full px-2.5 py-1.5 border rounded text-xs font-bold">
                        <option value="open">Open</option>
                        <option value="in_progress">In Progress</option>
                        <option value="closed">Closed (Selesai)</option>
                    </select>
                </div>
                <div>
                    <label class="block text-[11px] font-bold text-slate-600 mb-1">Progress (%)</label>
                    <input type="number" name="progress_pct" id="ci-pct" min="0" max="100" class="w-full px-2.5 py-1.5 border rounded text-xs font-mono">
                </div>
            </div>
            <div>
                <label class="block text-[11px] font-bold text-slate-600 mb-1">Catatan Tindak Lanjut / Closing</label>
                <textarea name="closing_notes" id="ci-notes" rows="3" class="w-full px-2.5 py-1.5 border rounded text-xs"></textarea>
            </div>
            <div>
                <label class="block text-[11px] font-bold text-slate-600 mb-1">Upload Bukti Closing (Foto / PDF, opsional)</label>
                <input type="file" name="evidence" class="w-full text-xs">
            </div>
            <div class="flex justify-end gap-2 pt-2 border-t">
                <button type="button" onclick="closeItemModal()" class="px-3 py-1.5 rounded bg-slate-100 text-xs font-bold">Batal</button>
                <button type="submit" class="px-4 py-1.5 rounded bg-[#1cc88a] text-white text-xs font-bold">Simpan Closing</button>
            </div>
        </form>
    </div>
</div>

<script>
window.openCloseItemModal = (id, title, status, pct, notes) => {
    const f = document.getElementById('ci-form');
    f.action = @json(route('meetings.action-items.update', ['actionItem' => '__ID__'])).replace('__ID__', id);
    document.getElementById('ci-title').textContent = title;
    document.getElementById('ci-status').value = status;
    document.getElementById('ci-pct').value = pct;
    document.getElementById('ci-notes').value = notes || '';
    const m = document.getElementById('close-item-modal');
    m.classList.remove('hidden'); m.classList.add('flex');
};
window.closeItemModal = () => {
    const m = document.getElementById('close-item-modal');
    m.classList.add('hidden'); m.classList.remove('flex');
};
</script>
@endsection
