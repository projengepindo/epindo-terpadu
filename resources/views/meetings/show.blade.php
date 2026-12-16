@extends('layouts.erp')

@section('title', "{$ma->code} — {$ma->title} — EPINDO")

@section('content')
<section class="space-y-4">
    <div class="epindo-card p-4 flex flex-wrap items-center justify-between gap-3 no-print">
        <div>
            <div class="flex flex-wrap items-center gap-2">
                <span class="px-2 py-0.5 rounded bg-blue-100 text-[#4e73df] font-mono text-xs font-extrabold">{{ $ma->code }}</span>
                <span class="px-2 py-0.5 rounded bg-slate-100 text-slate-700 text-xs font-bold">{{ $ma->typeLabel() }}</span>
                <span class="px-2 py-0.5 rounded-full text-xs font-bold {{ $ma->status === 'closed' ? 'bg-emerald-100 text-emerald-700' : 'bg-amber-100 text-amber-800' }}">{{ strtoupper($ma->status) }}</span>
                @if($ma->confirmed_by_creator_at)
                    <span class="px-2 py-0.5 rounded-full bg-emerald-50 border border-emerald-200 text-emerald-700 text-[10.5px] font-bold">
                        ✓ Dikonfirmasi Pembuat ({{ $ma->confirmed_by_creator_at->format('d/m/Y H:i') }})
                    </span>
                @endif
            </div>
            <h1 class="text-lg font-extrabold text-slate-800 mt-1">{{ $ma->title }}</h1>
        </div>
        <div class="flex flex-wrap items-center gap-2">
            @if($ma->attachment_path)
                <a href="{{ route('meetings.attachment', $ma) }}" class="px-3 py-1.5 rounded bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-bold">
                    📎 Lampiran: {{ \Illuminate\Support\Str::limit($ma->attachment_original_name ?: 'File MoM', 28) }}
                </a>
            @endif
            <a href="{{ route('meetings.index') }}" class="px-3 py-1.5 rounded bg-slate-100 text-slate-700 text-xs font-bold">← Daftar MoM &amp; Audit</a>
            <a href="{{ route('meetings.print', $ma) }}" target="_blank" class="px-3 py-1.5 rounded bg-[#4e73df] hover:bg-[#3658c7] text-white text-xs font-bold">🖨 Cetak Form MoM (FES-AHR-1-031)</a>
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
            @if($ma->customer_name)
                <div class="mt-1 inline-flex items-center gap-1 px-2 py-0.5 rounded bg-indigo-50 border border-indigo-200 text-indigo-800 font-bold text-[11px]">
                    Customer: {{ $ma->customer_name }}
                </div>
            @endif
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

    {{-- Daftar Attendance (Peserta Hadir) --}}
    @php
        $attendeesList = collect($ma->attendees ?? []);
        $attendeesByDept = $attendeesList->groupBy(fn ($a) => ($a['department_code'] ?? '') !== '' ? ($a['department_code'].' — '.($a['department_name'] ?? '')) : 'Lainnya');
        $relatedDepts = $ma->departments();
    @endphp
    <div class="epindo-card p-4 space-y-2.5 text-xs">
        <div class="flex flex-wrap items-center justify-between gap-2">
            <div class="text-[11px] font-extrabold text-[#4e73df] uppercase">
                Daftar Attendance / Peserta Hadir
                @if($attendeesList->isNotEmpty())
                    <span class="ml-1 px-2 py-0.5 rounded-full bg-blue-50 text-[#4e73df] text-[10px]">{{ $attendeesList->count() }} orang</span>
                @endif
            </div>
            @if($relatedDepts->isNotEmpty())
                <div class="flex flex-wrap gap-1">
                    @foreach($relatedDepts as $rd)
                        <span class="px-2 py-0.5 rounded bg-slate-100 text-slate-700 text-[10px] font-bold">{{ $rd->code }}</span>
                    @endforeach
                </div>
            @endif
        </div>

        @if($attendeesList->isNotEmpty() || !empty($ma->customer_attendees))
            @if(!empty($ma->customer_attendees))
                <div class="rounded-lg border border-indigo-200 bg-indigo-50/50 p-2.5">
                    <div class="text-[10.5px] font-extrabold text-indigo-800 mb-1.5">
                        Member MoM Customer — {{ $ma->customer_name ?: 'Customer' }} ({{ count($ma->customer_attendees) }})
                    </div>
                    <div class="flex flex-wrap gap-2">
                        @foreach($ma->customer_attendees as $idx => $ca)
                            <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded bg-white border border-indigo-200 text-[11px]">
                                <b class="text-indigo-700">{{ $idx + 1 }}.</b>
                                <span class="font-semibold text-slate-800">{{ $ca['name'] ?? '-' }}</span>
                                @if(!empty($ca['position']))
                                    <span class="text-[10px] text-slate-400">({{ $ca['position'] }})</span>
                                @endif
                            </span>
                        @endforeach
                    </div>
                </div>
            @endif
            @if($attendeesList->isNotEmpty())
                <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-2.5">
                    @foreach($attendeesByDept as $deptLabel => $people)
                        <div class="rounded-lg border border-[#e3e6f0] bg-[#f8f9fc] p-2.5">
                            <div class="text-[10.5px] font-extrabold text-slate-700 mb-1.5">{{ $deptLabel }} ({{ $people->count() }})</div>
                            <ul class="space-y-1">
                                @foreach($people as $p)
                                    <li class="flex items-center justify-between gap-2 text-[11px] bg-white px-2 py-1 rounded border border-slate-200/70">
                                        <span class="font-semibold text-slate-800">{{ $p['name'] ?? '-' }}</span>
                                        @if(!empty($p['jabatan']))
                                            <span class="text-[10px] text-slate-400 truncate max-w-[120px]">{{ $p['jabatan'] }}</span>
                                        @endif
                                    </li>
                                @endforeach
                            </ul>
                        </div>
                    @endforeach
                </div>
            @endif
        @else
            <div class="text-[11px] text-slate-400">Belum ada daftar peserta individu tercatat (hanya bagian terkait).</div>
        @endif
    </div>

    {{-- Poin Pembahasan & Catatan MoM (FES-AHR-1-031) --}}
    @if(!empty($ma->discussion_sections) || $ma->notes_for_epindo || $ma->notes_for_customer)
        <div class="epindo-card p-4 space-y-3 text-xs">
            <div class="text-[11px] font-extrabold text-[#4e73df] uppercase">Risalah &amp; Poin Pembahasan Meeting</div>
            @foreach($ma->discussion_sections ?? [] as $sec)
                <div class="p-3 rounded-lg border border-slate-200 bg-slate-50/60 space-y-2">
                    @if(!empty($sec['title']))
                        <div class="font-extrabold text-slate-800 text-xs">★ {{ $sec['title'] }}</div>
                    @endif
                    @if(!empty($sec['table']))
                        <div class="overflow-x-auto">
                            <table class="w-full text-[11px] border-collapse bg-white border border-slate-300">
                                @if(!empty($sec['table']['headers']))
                                    <thead>
                                        <tr class="bg-slate-100 text-slate-700 font-bold">
                                            @foreach($sec['table']['headers'] as $th)
                                                <th class="py-1.5 px-2.5 border border-slate-300 text-left">{{ $th }}</th>
                                            @endforeach
                                        </tr>
                                    </thead>
                                @endif
                                <tbody>
                                    @foreach($sec['table']['rows'] ?? [] as $tr)
                                        <tr>
                                            @foreach($tr as $td)
                                                <td class="py-1 px-2.5 border border-slate-300 font-mono">{{ $td }}</td>
                                            @endforeach
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    @endif
                    @if(!empty($sec['content']))
                        <div class="text-slate-700 whitespace-pre-line font-mono text-[11.5px] leading-relaxed">{{ $sec['content'] }}</div>
                    @endif
                </div>
            @endforeach

            @if($ma->notes_for_epindo || $ma->notes_for_customer)
                <div class="grid grid-cols-1 md:grid-cols-2 gap-3 pt-1">
                    @if($ma->notes_for_epindo)
                        <div class="p-3 rounded-lg border border-amber-200 bg-amber-50/70">
                            <div class="text-[10.5px] font-extrabold text-amber-900 uppercase mb-1">Catatan untuk Epindo</div>
                            <div class="text-slate-800 whitespace-pre-line">{{ $ma->notes_for_epindo }}</div>
                        </div>
                    @endif
                    @if($ma->notes_for_customer)
                        <div class="p-3 rounded-lg border border-indigo-200 bg-indigo-50/70">
                            <div class="text-[10.5px] font-extrabold text-indigo-900 uppercase mb-1">Catatan untuk Customer</div>
                            <div class="text-slate-800 whitespace-pre-line">{{ $ma->notes_for_customer }}</div>
                        </div>
                    @endif
                </div>
            @endif
        </div>
    @endif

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
            <select name="department_id" id="show-item-dept" class="px-2 py-1.5 border rounded text-xs"><option value="">-- Bagian --</option>@foreach($departments as $d)<option value="{{ $d->id }}">{{ $d->code }} — {{ $d->name }}</option>@endforeach</select>
            <div>
                <input type="hidden" name="pic_user_id" id="show-item-pic-uid" value="">
                <select id="show-item-pic-select" class="w-full px-2 py-1.5 border rounded text-xs bg-white">
                    <option value="">-- Pilih Bagian dulu --</option>
                    <option value="__manual__">+ Ketik manual...</option>
                </select>
                <input type="text" name="pic_name" id="show-item-pic-name" placeholder="Ketik nama PIC..." class="hidden mt-1 w-full px-2 py-1 border border-amber-400 rounded bg-amber-50 text-xs">
            </div>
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

(function () {
    const peopleByDept = @json($peopleByDept ?? []);
    const deptSel = document.getElementById('show-item-dept');
    const picSel = document.getElementById('show-item-pic-select');
    const picName = document.getElementById('show-item-pic-name');
    const picUid = document.getElementById('show-item-pic-uid');
    const esc = (s) => String(s ?? '').replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));

    deptSel?.addEventListener('change', () => {
        const people = deptSel.value ? (peopleByDept[String(deptSel.value)] || []) : [];
        if (!deptSel.value) {
            picSel.innerHTML = '<option value="">-- Pilih Bagian dulu --</option><option value="__manual__">+ Ketik manual...</option>';
        } else if (!people.length) {
            picSel.innerHTML = '<option value="">-- Tidak ada karyawan --</option><option value="__manual__">+ Ketik manual...</option>';
        } else {
            picSel.innerHTML = '<option value="">-- Pilih PIC --</option>'
                + people.map(p => `<option value="${esc(p.name)}" data-uid="${esc(p.user_id || '')}">${esc(p.name)}${p.jabatan ? ' — ' + esc(p.jabatan) : ''}</option>`).join('')
                + '<option value="__manual__">+ Ketik manual...</option>';
        }
        picName.value = '';
        picName.classList.add('hidden');
        if (picUid) picUid.value = '';
    });

    picSel?.addEventListener('change', () => {
        if (picSel.value === '__manual__') {
            picName.value = '';
            picName.classList.remove('hidden');
            picName.focus();
            if (picUid) picUid.value = '';
        } else {
            picName.value = picSel.value;
            picName.classList.add('hidden');
            const opt = picSel.options[picSel.selectedIndex];
            if (picUid) picUid.value = opt?.dataset?.uid || '';
        }
    });
})();
</script>
@endsection
