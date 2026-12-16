@extends('layouts.erp')

@section('title', 'Konfirmasi Isi Minute of Meeting dari File — EPINDO')

@section('content')
@php
    $oldAttendees = old('attendees', $draft['attendees'] ?? []);
    if (! is_array($oldAttendees) || count($oldAttendees) === 0) {
        $oldAttendees = [['department_id' => '', 'name' => '', 'jabatan' => '']];
    }
    $oldItems = old('items', $draft['items'] ?? []);
    if (! is_array($oldItems) || count($oldItems) === 0) {
        $oldItems = [['topic_or_clause' => '', 'category' => 'Tindak Lanjut', 'action_plan' => '', 'department_id' => '', 'pic_user_id' => '', 'pic_name' => '', 'due_date' => $draft['meeting_date'] ?? now()->toDateString()]];
    }
    $selectedDepts = array_map('intval', (array) old('department_ids', []));
@endphp

<section class="space-y-4">
    {{-- Header --}}
    <div class="epindo-card p-4 flex flex-wrap items-center justify-between gap-3">
        <div>
            <div class="flex items-center gap-2">
                <span class="px-2 py-0.5 rounded bg-emerald-100 text-emerald-800 text-[10.5px] font-extrabold uppercase">Tahap 2 · Konfirmasi Pembuat</span>
                <span class="px-2 py-0.5 rounded bg-blue-50 text-[#4e73df] font-mono text-[10.5px] font-bold">📎 {{ $payload['original_name'] }} ({{ $payload['size_kb'] }} KB)</span>
            </div>
            <h1 class="text-lg font-extrabold text-slate-800 mt-1">Periksa &amp; Konfirmasi Isi Minute of Meeting</h1>
            <p class="text-[11px] text-slate-500">
                Sistem telah membaca file lampiran (ekstraktor: <span class="font-mono">{{ $payload['extractor'] }}</span>). Silakan periksa, lengkapi, atau koreksi isi di bawah sebelum dimasukkan ke database.
            </p>
        </div>
        <a href="{{ route('meetings.index') }}" class="px-3 py-1.5 rounded bg-slate-100 hover:bg-slate-200 text-slate-700 text-xs font-bold">← Batal &amp; Kembali</a>
    </div>

    @if(! empty($payload['warnings']))
        <div class="p-3 rounded-lg bg-amber-50 border border-amber-300 text-xs text-amber-900 space-y-1">
            <div class="font-extrabold">Catatan Pembacaan File:</div>
            <ul class="list-disc list-inside space-y-0.5">
                @foreach($payload['warnings'] as $w)
                    <li>{{ $w }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    @if($errors->any())
        <div class="p-3 rounded-lg bg-rose-50 border border-rose-200 text-xs text-rose-800 space-y-1">
            <div class="font-extrabold">Periksa kembali form konfirmasi:</div>
            <ul class="list-disc list-inside">
                @foreach($errors->all() as $err)
                    <li>{{ $err }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    {{-- Preview Teks Asli File (Collapsible) --}}
    <details class="epindo-card overflow-hidden" @if(($payload['raw_text'] ?? '') !== '') open @endif>
        <summary class="px-4 py-2.5 bg-[#f8f9fc] border-b border-[#e3e6f0] cursor-pointer flex items-center justify-between text-xs font-extrabold text-slate-700">
            <span>📄 Teks Asli Hasil Pembacaan File ({{ $payload['original_name'] }}) — Klik untuk sembunyikan/tampilkan</span>
            <span class="text-[10px] font-mono text-slate-400">{{ number_format(mb_strlen($payload['raw_text'] ?? '')) }} karakter</span>
        </summary>
        <div class="p-3 bg-slate-50 max-h-56 overflow-y-auto">
            @if(($payload['raw_text'] ?? '') !== '')
                <pre class="text-[11px] font-mono text-slate-700 whitespace-pre-wrap leading-relaxed">{{ $payload['raw_text'] }}</pre>
            @else
                <p class="text-xs text-slate-400 italic">Tidak ada teks otomatis yang terbaca. File lampiran tetap akan tersimpan pada MoM ini.</p>
            @endif
        </div>
    </details>

    {{-- Form Konfirmasi Isi MoM --}}
    <form method="POST" action="{{ route('meetings.import-file.confirm') }}" class="space-y-4 text-xs" data-no-dsig>
        @csrf

        {{-- 1. Informasi Umum --}}
        <div class="epindo-card p-4 space-y-3">
            <h2 class="text-xs font-extrabold text-[#4e73df] uppercase border-b border-[#e3e6f0] pb-2">1. Informasi Umum Meeting</h2>
            <div class="grid grid-cols-1 md:grid-cols-4 gap-3">
                <div>
                    <label class="block font-bold text-slate-600 mb-1">Jenis Dokumen *</label>
                    <select name="type" required class="w-full px-2.5 py-2 border border-[#d1d3e2] rounded-lg bg-white font-semibold">
                        @foreach($types as $k => $lbl)
                            <option value="{{ $k }}" @selected(old('type', $draft['type'] ?? 'meeting') === $k)>{{ $lbl }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="md:col-span-3">
                    <label class="block font-bold text-slate-600 mb-1">Judul / Topik Meeting *</label>
                    <input type="text" name="title" required maxlength="200" value="{{ old('title', $draft['title'] ?? '') }}"
                        class="w-full px-3 py-2 border border-[#d1d3e2] rounded-lg font-bold text-slate-800">
                </div>
                <div>
                    <label class="block font-bold text-slate-600 mb-1">Tanggal Meeting *</label>
                    <input type="date" name="meeting_date" required value="{{ old('meeting_date', $draft['meeting_date'] ?? now()->toDateString()) }}"
                        class="w-full px-2.5 py-2 border border-[#d1d3e2] rounded-lg font-mono">
                </div>
                <div class="grid grid-cols-2 gap-2">
                    <div>
                        <label class="block font-bold text-slate-600 mb-1">Jam Mulai</label>
                        <input type="text" name="start_time" placeholder="09:00" maxlength="10" value="{{ old('start_time', $draft['start_time'] ?? '') }}"
                            class="w-full px-2.5 py-2 border border-[#d1d3e2] rounded-lg font-mono">
                    </div>
                    <div>
                        <label class="block font-bold text-slate-600 mb-1">Jam Selesai</label>
                        <input type="text" name="end_time" placeholder="11:00" maxlength="10" value="{{ old('end_time', $draft['end_time'] ?? '') }}"
                            class="w-full px-2.5 py-2 border border-[#d1d3e2] rounded-lg font-mono">
                    </div>
                </div>
                <div>
                    <label class="block font-bold text-slate-600 mb-1">Lokasi / Ruang</label>
                    <input type="text" name="location" maxlength="120" value="{{ old('location', $draft['location'] ?? '') }}" placeholder="Ruang Meeting Utama / Online"
                        class="w-full px-2.5 py-2 border border-[#d1d3e2] rounded-lg">
                </div>
                <div>
                    <label class="block font-bold text-slate-600 mb-1">Pimpinan / Auditor / Notulen</label>
                    <input type="text" name="auditor_or_leader" maxlength="120" value="{{ old('auditor_or_leader', $draft['auditor_or_leader'] ?? '') }}"
                        class="w-full px-2.5 py-2 border border-[#d1d3e2] rounded-lg">
                </div>
                <div class="md:col-span-2">
                    <label class="block font-bold text-slate-600 mb-1">Nama Customer (Opsional, bila MoM / Audit Customer)</label>
                    <input type="text" name="customer_name" maxlength="160" value="{{ old('customer_name', $draft['customer_name'] ?? '') }}" placeholder="mis. PT Astra Otoparts"
                        class="w-full px-2.5 py-2 border border-[#d1d3e2] rounded-lg">
                </div>
            </div>

            <div class="grid grid-cols-1 md:grid-cols-2 gap-3 pt-1">
                <div>
                    <label class="block font-bold text-slate-600 mb-1">Agenda / Ruang Lingkup</label>
                    <textarea name="agenda" rows="4" class="w-full px-3 py-2 border border-[#d1d3e2] rounded-lg">{{ old('agenda', $draft['agenda'] ?? '') }}</textarea>
                </div>
                <div>
                    <label class="block font-bold text-slate-600 mb-1">Ringkasan Risalah / Hasil Pembahasan</label>
                    <textarea name="summary" rows="4" class="w-full px-3 py-2 border border-[#d1d3e2] rounded-lg">{{ old('summary', $draft['summary'] ?? '') }}</textarea>
                </div>
            </div>
        </div>

        {{-- 2. Departemen Terkait & Peserta Hadir --}}
        <div class="epindo-card p-4 space-y-3">
            <h2 class="text-xs font-extrabold text-[#4e73df] uppercase border-b border-[#e3e6f0] pb-2">2. Departemen Terkait &amp; Peserta Hadir</h2>
            <div>
                <label class="block font-bold text-slate-600 mb-1.5">Bagian / Departemen yang Mendapat Notifikasi:</label>
                <div class="flex flex-wrap gap-2">
                    @foreach($departments as $dept)
                        <label class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-md border border-[#d1d3e2] bg-[#f8f9fc] hover:bg-blue-50 cursor-pointer">
                            <input type="checkbox" name="department_ids[]" value="{{ $dept->id }}" @checked(in_array($dept->id, $selectedDepts, true))>
                            <span class="font-bold text-slate-700">{{ $dept->code }}</span>
                            <span class="text-slate-500">{{ $dept->name }}</span>
                        </label>
                    @endforeach
                </div>
            </div>

            <div class="pt-2 space-y-2">
                <div class="flex items-center justify-between">
                    <label class="font-bold text-slate-600">Daftar Peserta Hadir:</label>
                    <button type="button" onclick="addAttendeeRow()" class="px-2.5 py-1 rounded bg-blue-50 text-[#4e73df] border border-blue-200 font-bold hover:bg-blue-100">+ Tambah Peserta</button>
                </div>
                <div id="attendees-container" class="space-y-1.5">
                    @foreach($oldAttendees as $idx => $att)
                        <div class="grid grid-cols-1 sm:grid-cols-12 gap-2 attendee-row">
                            <select name="attendees[{{ $idx }}][department_id]" class="sm:col-span-3 px-2 py-1.5 border border-[#d1d3e2] rounded-lg bg-white">
                                <option value="">-- Departemen --</option>
                                @foreach($departments as $dept)
                                    <option value="{{ $dept->id }}" @selected((string) ($att['department_id'] ?? '') === (string) $dept->id)>{{ $dept->code }} — {{ $dept->name }}</option>
                                @endforeach
                            </select>
                            <input type="text" name="attendees[{{ $idx }}][name]" value="{{ $att['name'] ?? '' }}" placeholder="Nama peserta"
                                class="sm:col-span-5 px-2.5 py-1.5 border border-[#d1d3e2] rounded-lg">
                            <input type="text" name="attendees[{{ $idx }}][jabatan]" value="{{ $att['jabatan'] ?? '' }}" placeholder="Jabatan (opsional)"
                                class="sm:col-span-3 px-2.5 py-1.5 border border-[#d1d3e2] rounded-lg">
                            <button type="button" onclick="this.closest('.attendee-row').remove()" class="sm:col-span-1 px-2 py-1.5 rounded bg-rose-50 text-rose-700 border border-rose-200 font-bold">✕</button>
                        </div>
                    @endforeach
                </div>
            </div>
        </div>

        {{-- 3. Daftar Tindak Lanjut / Action Items --}}
        <div class="epindo-card p-4 space-y-3">
            <div class="flex flex-wrap items-center justify-between gap-2 border-b border-[#e3e6f0] pb-2">
                <h2 class="text-xs font-extrabold text-[#4e73df] uppercase">3. Rencana Tindak Lanjut (Action Items)</h2>
                <button type="button" onclick="addActionItemRow()" class="px-2.5 py-1 rounded bg-blue-50 text-[#4e73df] border border-blue-200 font-bold hover:bg-blue-100">+ Tambah Baris Tindak Lanjut</button>
            </div>
            <div class="overflow-x-auto">
                <table class="w-full text-left border-collapse text-[11px]">
                    <thead>
                        <tr class="bg-[#f8f9fc] text-slate-600 font-bold border-b border-[#e3e6f0]">
                            <th class="py-2 px-2 min-w-[160px]">Topik / Klausul</th>
                            <th class="py-2 px-2 min-w-[220px]">Rencana Tindak Lanjut</th>
                            <th class="py-2 px-2 min-w-[130px]">Bagian</th>
                            <th class="py-2 px-2 min-w-[130px]">PIC</th>
                            <th class="py-2 px-2 min-w-[125px]">Due Date</th>
                            <th class="py-2 px-2 w-10 text-center">Hapus</th>
                        </tr>
                    </thead>
                    <tbody id="action-items-tbody" class="divide-y divide-[#eef0f6]">
                        @foreach($oldItems as $idx => $it)
                            <tr class="action-item-row align-top">
                                <td class="py-1.5 px-1.5">
                                    <input type="text" name="items[{{ $idx }}][topic_or_clause]" value="{{ $it['topic_or_clause'] ?? '' }}" placeholder="Topik / masalah"
                                        class="w-full px-2 py-1.5 border border-[#d1d3e2] rounded">
                                    <input type="hidden" name="items[{{ $idx }}][category]" value="{{ $it['category'] ?? 'Tindak Lanjut' }}">
                                </td>
                                <td class="py-1.5 px-1.5">
                                    <textarea name="items[{{ $idx }}][action_plan]" rows="2" placeholder="Detail tindakan perbaikan / follow up"
                                        class="w-full px-2 py-1.5 border border-[#d1d3e2] rounded">{{ $it['action_plan'] ?? '' }}</textarea>
                                </td>
                                <td class="py-1.5 px-1.5">
                                    <select name="items[{{ $idx }}][department_id]" class="w-full px-2 py-1.5 border border-[#d1d3e2] rounded bg-white">
                                        <option value="">-- Bagian --</option>
                                        @foreach($departments as $dept)
                                            <option value="{{ $dept->id }}" @selected((string) ($it['department_id'] ?? '') === (string) $dept->id)>{{ $dept->code }}</option>
                                        @endforeach
                                    </select>
                                </td>
                                <td class="py-1.5 px-1.5">
                                    <input type="text" name="items[{{ $idx }}][pic_name]" value="{{ $it['pic_name'] ?? '' }}" placeholder="Nama PIC"
                                        class="w-full px-2 py-1.5 border border-[#d1d3e2] rounded">
                                </td>
                                <td class="py-1.5 px-1.5">
                                    <input type="date" name="items[{{ $idx }}][due_date]" value="{{ $it['due_date'] ?? ($draft['meeting_date'] ?? now()->toDateString()) }}"
                                        class="w-full px-2 py-1.5 border border-[#d1d3e2] rounded font-mono">
                                </td>
                                <td class="py-1.5 px-1.5 text-center">
                                    <button type="button" onclick="this.closest('tr').remove()" class="px-2 py-1 rounded bg-rose-50 text-rose-700 border border-rose-200 font-bold">✕</button>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>

        {{-- 4. Kotak Konfirmasi Wajib oleh Pembuat --}}
        <div class="epindo-card p-4 bg-emerald-50/70 border-2 border-emerald-300 space-y-3">
            <label class="flex items-start gap-2.5 cursor-pointer select-none">
                <input type="checkbox" name="creator_confirmed" value="1" required @checked(old('creator_confirmed'))
                    class="mt-0.5 w-4 h-4 accent-emerald-600 rounded">
                <span class="text-xs text-emerald-950 leading-relaxed">
                    <b>Konfirmasi Pembuat ({{ auth()->user()?->name }}):</b>
                    Saya telah memeriksa seluruh isi Minute of Meeting di atas dan memastikan datanya sudah sesuai dengan file lampiran
                    <span class="font-mono font-bold">{{ $payload['original_name'] }}</span> untuk dimasukkan ke dalam sistem.
                </span>
            </label>

            <div class="flex flex-wrap items-center justify-end gap-2 pt-1">
                <a href="{{ route('meetings.index') }}" class="px-4 py-2 rounded-lg bg-white border border-[#d1d3e2] text-slate-600 font-bold hover:bg-slate-50">Batal</a>
                <button type="submit" class="px-5 py-2 rounded-lg bg-[#1cc88a] hover:bg-[#17a673] text-white font-extrabold flex items-center gap-1.5 shadow-xs">
                    <i data-lucide="check-circle-2" class="w-4 h-4"></i> Konfirmasi &amp; Masukkan ke Sistem
                </button>
            </div>
        </div>
    </form>
</section>

<script>
    let attendeeIdx = {{ count($oldAttendees) }};
    let itemIdx = {{ count($oldItems) }};
    const deptOptionsHtml = `@foreach($departments as $dept)<option value="{{ $dept->id }}">{{ $dept->code }} — {{ e($dept->name) }}</option>@endforeach`;
    const deptShortOptionsHtml = `@foreach($departments as $dept)<option value="{{ $dept->id }}">{{ $dept->code }}</option>@endforeach`;
    const defaultDueDate = @json($draft['meeting_date'] ?? now()->toDateString());

    function addAttendeeRow() {
        const container = document.getElementById('attendees-container');
        const idx = attendeeIdx++;
        const row = document.createElement('div');
        row.className = 'grid grid-cols-1 sm:grid-cols-12 gap-2 attendee-row';
        row.innerHTML = `
            <select name="attendees[${idx}][department_id]" class="sm:col-span-3 px-2 py-1.5 border border-[#d1d3e2] rounded-lg bg-white">
                <option value="">-- Departemen --</option>${deptOptionsHtml}
            </select>
            <input type="text" name="attendees[${idx}][name]" placeholder="Nama peserta" class="sm:col-span-5 px-2.5 py-1.5 border border-[#d1d3e2] rounded-lg">
            <input type="text" name="attendees[${idx}][jabatan]" placeholder="Jabatan (opsional)" class="sm:col-span-3 px-2.5 py-1.5 border border-[#d1d3e2] rounded-lg">
            <button type="button" onclick="this.closest('.attendee-row').remove()" class="sm:col-span-1 px-2 py-1.5 rounded bg-rose-50 text-rose-700 border border-rose-200 font-bold">✕</button>
        `;
        container.appendChild(row);
    }

    function addActionItemRow() {
        const tbody = document.getElementById('action-items-tbody');
        const idx = itemIdx++;
        const tr = document.createElement('tr');
        tr.className = 'action-item-row align-top';
        tr.innerHTML = `
            <td class="py-1.5 px-1.5">
                <input type="text" name="items[${idx}][topic_or_clause]" placeholder="Topik / masalah" class="w-full px-2 py-1.5 border border-[#d1d3e2] rounded">
                <input type="hidden" name="items[${idx}][category]" value="Tindak Lanjut">
            </td>
            <td class="py-1.5 px-1.5">
                <textarea name="items[${idx}][action_plan]" rows="2" placeholder="Detail tindakan perbaikan / follow up" class="w-full px-2 py-1.5 border border-[#d1d3e2] rounded"></textarea>
            </td>
            <td class="py-1.5 px-1.5">
                <select name="items[${idx}][department_id]" class="w-full px-2 py-1.5 border border-[#d1d3e2] rounded bg-white">
                    <option value="">-- Bagian --</option>${deptShortOptionsHtml}
                </select>
            </td>
            <td class="py-1.5 px-1.5">
                <input type="text" name="items[${idx}][pic_name]" placeholder="Nama PIC" class="w-full px-2 py-1.5 border border-[#d1d3e2] rounded">
            </td>
            <td class="py-1.5 px-1.5">
                <input type="date" name="items[${idx}][due_date]" value="${defaultDueDate}" class="w-full px-2 py-1.5 border border-[#d1d3e2] rounded font-mono">
            </td>
            <td class="py-1.5 px-1.5 text-center">
                <button type="button" onclick="this.closest('tr').remove()" class="px-2 py-1 rounded bg-rose-50 text-rose-700 border border-rose-200 font-bold">✕</button>
            </td>
        `;
        tbody.appendChild(tr);
    }
</script>
@endsection
