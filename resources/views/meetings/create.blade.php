@extends('layouts.erp')

@section('title', 'Buat MoM / Audit ISO / Customer — EPINDO')

@section('content')
<section class="space-y-4">
    <div class="epindo-card p-4 flex items-center justify-between">
        <div>
            <h1 class="text-lg font-extrabold text-[#4e73df]">Buat Minute of Meeting / Laporan Audit</h1>
            <p class="text-[11px] text-slate-500">Notifikasi jadwal &amp; due date tindak lanjut akan otomatis dikirim ke seluruh bagian terkait.</p>
        </div>
        <a href="{{ route('meetings.index') }}" class="px-3 py-1.5 rounded bg-slate-100 text-slate-700 text-xs font-bold">← Kembali</a>
    </div>

    <form method="POST" action="{{ route('meetings.store') }}" class="epindo-card p-5 space-y-5">
        @csrf
        <div class="grid grid-cols-1 md:grid-cols-4 gap-3">
            <div>
                <label class="block text-[11px] font-bold text-slate-600 mb-1">Jenis Kegiatan</label>
                <select name="type" id="meeting-type-select" required class="w-full px-3 py-2 border border-[#d1d3e2] rounded-md text-xs font-bold">
                    @foreach($types as $k => $lbl)
                        <option value="{{ $k }}">{{ $lbl }}</option>
                    @endforeach
                </select>
            </div>
            <div class="md:col-span-2">
                <label class="block text-[11px] font-bold text-slate-600 mb-1">Judul Meeting / Audit</label>
                <input type="text" name="title" required placeholder="Contoh: Audit Internal ISO 9001 Q4 / Rapat Evaluasi NG PZ6" class="w-full px-3 py-2 border border-[#d1d3e2] rounded-md text-xs">
            </div>
            <div>
                <label class="block text-[11px] font-bold text-slate-600 mb-1">Pimpinan Rapat / Auditor / Customer</label>
                <input type="text" name="auditor_or_leader" placeholder="Nama Auditor / Pimpinan" class="w-full px-3 py-2 border border-[#d1d3e2] rounded-md text-xs">
            </div>
        </div>

        <div class="grid grid-cols-2 md:grid-cols-4 gap-3">
            <div>
                <label class="block text-[11px] font-bold text-slate-600 mb-1">Tanggal</label>
                <input type="date" name="meeting_date" value="{{ date('Y-m-d') }}" required class="w-full px-3 py-2 border border-[#d1d3e2] rounded-md text-xs">
            </div>
            <div>
                <label class="block text-[11px] font-bold text-slate-600 mb-1">Jam Mulai</label>
                <input type="time" name="start_time" value="09:00" class="w-full px-3 py-2 border border-[#d1d3e2] rounded-md text-xs">
            </div>
            <div>
                <label class="block text-[11px] font-bold text-slate-600 mb-1">Jam Selesai</label>
                <input type="time" name="end_time" value="11:00" class="w-full px-3 py-2 border border-[#d1d3e2] rounded-md text-xs">
            </div>
            <div>
                <label class="block text-[11px] font-bold text-slate-600 mb-1">Lokasi / Ruang / Line</label>
                <input type="text" name="location" placeholder="Lobby PT Epindo / Ruang Meeting / Line PZ6" class="w-full px-3 py-2 border border-[#d1d3e2] rounded-md text-xs">
            </div>
        </div>

        {{-- Informasi Customer & Member MoM Customer (FES-AHR-1-031) --}}
        <div id="customer-mom-panel" class="p-4 rounded-xl border border-indigo-200 bg-indigo-50/40 space-y-3">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <div>
                    <h2 class="text-xs font-extrabold text-indigo-800 uppercase">Informasi Customer &amp; Member MoM Customer</h2>
                    <p class="text-[10.5px] text-slate-500">Isi bagian ini jika meeting melibatkan Customer (akan tampil di blok tanda tangan Member MoM form cetak FES-AHR-1-031).</p>
                </div>
                <button type="button" id="add-customer-att-btn" class="px-2.5 py-1 rounded bg-indigo-600 hover:bg-indigo-700 text-white text-[11px] font-bold">+ Tambah Peserta Customer</button>
            </div>
            <div class="grid grid-cols-1 md:grid-cols-3 gap-3">
                <div>
                    <label class="block text-[11px] font-bold text-slate-700 mb-1">Nama Customer / Perusahaan</label>
                    <input type="text" name="customer_name" list="erp-customer-list" placeholder="Contoh: PT TRC / PT TRC - MUSASHI" class="w-full px-3 py-2 bg-white border border-indigo-200 rounded-md text-xs font-semibold">
                    <datalist id="erp-customer-list">
                        @foreach($erpCustomers ?? [] as $ec)
                            <option value="{{ $ec['name'] }}">{{ $ec['code'] ? $ec['code'].' — ' : '' }}{{ $ec['name'] }}</option>
                        @endforeach
                    </datalist>
                </div>
                <div class="md:col-span-2 space-y-1.5">
                    <label class="block text-[11px] font-bold text-slate-700">Peserta Hadir dari Pihak Customer (Member MoM Customer)</label>
                    <div id="customer-attendees-list" class="space-y-1.5">
                        <div class="grid grid-cols-12 gap-2 customer-att-row">
                            <input type="text" name="customer_attendees[0][name]" placeholder="Contoh: Pak Ukadis" class="col-span-6 px-2.5 py-1.5 bg-white border border-slate-300 rounded text-xs">
                            <input type="text" name="customer_attendees[0][position]" placeholder="Jabatan / Bagian (opsional)" class="col-span-5 px-2.5 py-1.5 bg-white border border-slate-300 rounded text-xs">
                            <button type="button" class="remove-customer-att col-span-1 px-2 py-1 rounded bg-rose-50 hover:bg-rose-100 text-rose-600 text-xs font-bold" title="Hapus">×</button>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <div class="space-y-3">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <label class="block text-[11px] font-bold text-slate-600">
                    Daftar Attendance — Bagian / Departemen &amp; Peserta Hadir (Penerima Notifikasi)
                </label>
                <span id="attendance-total-badge" class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full bg-blue-50 text-[#4e73df] border border-blue-200 text-[11px] font-bold">
                    0 peserta dipilih
                </span>
            </div>

            <div class="grid grid-cols-2 sm:grid-cols-3 md:grid-cols-4 gap-2 p-3 bg-[#f8f9fc] rounded-lg border border-[#e3e6f0]">
                @foreach($departments as $dept)
                    @php $pplCount = count($peopleByDept[$dept->id] ?? []); @endphp
                    <label class="flex items-center gap-2 text-xs text-slate-700 cursor-pointer">
                        <input type="checkbox"
                               name="department_ids[]"
                               value="{{ $dept->id }}"
                               data-dept-checkbox="{{ $dept->id }}"
                               data-dept-code="{{ $dept->code }}"
                               data-dept-name="{{ $dept->name }}"
                               class="dept-attendance-toggle rounded border-slate-300">
                        <span>
                            <b>{{ $dept->code }}</b> — {{ $dept->name }}
                            <span class="text-[10px] text-slate-400">({{ $pplCount }})</span>
                        </span>
                    </label>
                @endforeach
            </div>

            {{-- Panel Pilih Orang per Bagian yang Dicentang --}}
            <div id="attendance-people-container" class="hidden space-y-3">
                <div class="text-[11px] font-semibold text-slate-500">
                    Pilih 1 atau lebih peserta hadir pada masing-masing bagian yang dicentang:
                </div>
                <div id="attendance-dept-cards" class="grid grid-cols-1 md:grid-cols-2 gap-3"></div>
            </div>
            <div id="attendance-hidden-inputs"></div>
        </div>

        <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
            <div>
                <label class="block text-[11px] font-bold text-slate-600 mb-1">Agenda / Ruang Lingkup Audit</label>
                <textarea name="agenda" rows="3" placeholder="Tuliskan agenda rapat atau klausul audit..." class="w-full px-3 py-2 border border-[#d1d3e2] rounded-md text-xs"></textarea>
            </div>
            <div>
                <label class="block text-[11px] font-bold text-slate-600 mb-1">Ringkasan Risalah / Kesimpulan</label>
                <textarea name="summary" rows="3" placeholder="Ringkasan hasil meeting / audit..." class="w-full px-3 py-2 border border-[#d1d3e2] rounded-md text-xs"></textarea>
            </div>
        </div>

        {{-- Poin-Poin Pembahasan Terstruktur (Isi Form Cetak FES-AHR-1-031) --}}
        <div class="p-4 rounded-xl border border-slate-200 bg-slate-50/70 space-y-3">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <div>
                    <h2 class="text-xs font-extrabold text-[#4e73df] uppercase">Poin Pembahasan / Risalah Meeting (Isi Form Cetak FES-AHR-1-031)</h2>
                    <p class="text-[10.5px] text-slate-500">Gunakan untuk mencatat detail pembahasan (mis. Kenaikan Forecast, Kapasitas Produksi, dll.), termasuk tabel data opsional.</p>
                </div>
                <button type="button" id="add-section-btn" class="px-3 py-1 rounded bg-[#4e73df] hover:bg-[#3658c7] text-white text-[11px] font-bold">+ Tambah Poin Pembahasan</button>
            </div>
            <div id="discussion-sections-list" class="space-y-3">
                <div class="p-3 bg-white rounded-lg border border-slate-200 space-y-2 discussion-section-card" data-sec-idx="0">
                    <div class="flex items-center justify-between gap-2">
                        <span class="text-[11px] font-extrabold text-slate-600">Poin #1</span>
                        <div class="flex items-center gap-2">
                            <button type="button" class="toggle-sec-table px-2 py-0.5 rounded bg-blue-50 hover:bg-blue-100 text-[#4e73df] text-[10.5px] font-bold">+ Sisipkan Tabel Data</button>
                            <button type="button" class="remove-section-btn px-2 py-0.5 rounded bg-rose-50 hover:bg-rose-100 text-rose-600 text-[10.5px] font-bold">Hapus</button>
                        </div>
                    </div>
                    <input type="text" name="discussion_sections[0][title]" placeholder="Judul Poin — Contoh: Kenaikan forecast / kebutuhan PT TRC" class="w-full px-2.5 py-1.5 border border-slate-300 rounded text-xs font-bold">
                    <textarea name="discussion_sections[0][content]" rows="3" placeholder="Uraian / perhitungan / detail pembahasan (setiap baris baru akan tercetak rapi)..." class="w-full px-2.5 py-1.5 border border-slate-300 rounded text-xs font-mono"></textarea>
                    <div class="sec-table-box hidden p-2.5 rounded bg-blue-50/50 border border-blue-200 space-y-1.5">
                        <div class="text-[10.5px] font-bold text-blue-800">Tabel Data Opsional (pisahkan kolom dengan tanda <code class="px-1 bg-white rounded">|</code>)</div>
                        <input type="text" name="discussion_sections[0][table_headers]" placeholder="Header Kolom — Contoh: Part | Customer | Normal | Januari | Februari | Maret" class="w-full px-2 py-1 bg-white border border-blue-200 rounded text-[11px] font-mono">
                        <textarea name="discussion_sections[0][table_rows]" rows="3" placeholder="Baris data (1 baris per row) — Contoh:&#10;K0JA | TRC-MUSASHI | 128.000 | 200.000 | 200.000 | 152.000&#10;KWN | TRC-MUSASHI | 70.000 | 98.700 | 110.000 | 80.000" class="w-full px-2 py-1 bg-white border border-blue-200 rounded text-[11px] font-mono"></textarea>
                    </div>
                </div>
            </div>

            <div class="grid grid-cols-1 md:grid-cols-2 gap-3 pt-2 border-t border-slate-200">
                <div>
                    <label class="block text-[11px] font-bold text-slate-700 mb-1">Catatan untuk Epindo / Kesimpulan Internal</label>
                    <textarea name="notes_for_epindo" rows="2" placeholder="Contoh: Segera perbaiki Jig/hanger agar qty/hanger bisa menjadi standart ke 1720 pcs/hanger..." class="w-full px-3 py-2 bg-white border border-slate-300 rounded-md text-xs"></textarea>
                </div>
                <div>
                    <label class="block text-[11px] font-bold text-slate-700 mb-1">Catatan untuk Customer (Opsional)</label>
                    <textarea name="notes_for_customer" rows="2" placeholder="Kesepakatan / permintaan konfirmasi dari pihak Customer..." class="w-full px-3 py-2 bg-white border border-slate-300 rounded-md text-xs"></textarea>
                </div>
            </div>
        </div>

        {{-- Action Items --}}
        <div class="space-y-2">
            <div class="flex items-center justify-between">
                <h2 class="text-xs font-extrabold text-[#4e73df] uppercase">Daftar Tindak Lanjut &amp; Temuan (Action Items)</h2>
                <button type="button" id="add-action-row" class="px-3 py-1 rounded bg-emerald-600 text-white text-[11px] font-bold">+ Tambah Baris</button>
            </div>
            <div class="overflow-x-auto border border-[#e3e6f0] rounded-lg">
                <table class="w-full text-[11px]" id="action-items-table">
                    <thead>
                        <tr class="bg-[#f8f9fc] text-slate-600 font-bold border-b border-[#e3e6f0]">
                            <th class="py-2 px-2 text-left min-w-[160px]">Topik / Temuan / Klausul</th>
                            <th class="py-2 px-2 text-left w-32">Kategori</th>
                            <th class="py-2 px-2 text-left min-w-[200px]">Rencana Tindak Lanjut</th>
                            <th class="py-2 px-2 text-left min-w-[160px]">Bagian Terkait</th>
                            <th class="py-2 px-2 text-left min-w-[180px]">PIC (Karyawan Aktif)</th>
                            <th class="py-2 px-2 text-left w-32">Due Date</th>
                        </tr>
                    </thead>
                    <tbody id="action-items-body">
                        <tr class="border-b border-[#e3e6f0] action-item-row">
                            <td class="p-1.5"><input type="text" name="items[0][topic_or_clause]" placeholder="Klausul 8.5.1 / Topik..." class="w-full px-2 py-1 border rounded text-xs"></td>
                            <td class="p-1.5">
                                <select name="items[0][category]" class="w-full px-2 py-1 border rounded text-xs">
                                    <option>Tindak Lanjut</option>
                                    <option>NC Major</option>
                                    <option>NC Minor</option>
                                    <option>OFI</option>
                                    <option>Observasi</option>
                                </select>
                            </td>
                            <td class="p-1.5"><input type="text" name="items[0][action_plan]" placeholder="Tindakan perbaikan..." class="w-full px-2 py-1 border rounded text-xs"></td>
                            <td class="p-1.5">
                                <select name="items[0][department_id]" class="action-dept-select w-full px-2 py-1 border rounded text-xs">
                                    <option value="">-- Bagian --</option>
                                    @foreach($departments as $d)
                                        <option value="{{ $d->id }}">{{ $d->code }} — {{ $d->name }}</option>
                                    @endforeach
                                </select>
                            </td>
                            <td class="p-1.5">
                                <input type="hidden" name="items[0][pic_user_id]" class="action-pic-uid" value="">
                                <select class="action-pic-select w-full px-2 py-1 border rounded text-xs bg-white">
                                    <option value="">-- Pilih Bagian dulu --</option>
                                </select>
                                <input type="text" name="items[0][pic_name]" placeholder="Ketik nama PIC..." class="action-pic-name hidden mt-1 w-full px-2 py-1 border border-amber-400 rounded bg-amber-50 text-xs">
                            </td>
                            <td class="p-1.5"><input type="date" name="items[0][due_date]" value="{{ date('Y-m-d', strtotime('+7 days')) }}" class="w-full px-2 py-1 border rounded text-xs"></td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>

        <div class="flex justify-end gap-2 pt-3 border-t border-[#e3e6f0]">
            <a href="{{ route('meetings.index') }}" class="px-4 py-2 rounded bg-slate-100 text-slate-700 text-xs font-bold">Batal</a>
            <button type="submit" class="px-5 py-2 rounded bg-[#4e73df] hover:bg-[#3658c7] text-white text-xs font-bold">Simpan &amp; Kirim Notifikasi</button>
        </div>
    </form>
</section>

<script>
(function () {
    // === ATTENDANCE: PILIH 1 ATAU LEBIH ORANG PER BAGIAN ===
    const peopleByDept = @json($peopleByDept);
    const deptToggles = Array.from(document.querySelectorAll('.dept-attendance-toggle'));
    const peopleContainer = document.getElementById('attendance-people-container');
    const deptCardsEl = document.getElementById('attendance-dept-cards');
    const totalBadge = document.getElementById('attendance-total-badge');
    const hiddenInputsEl = document.getElementById('attendance-hidden-inputs');

    // State: Map<deptId, Map<lowerName, {name, jabatan, user_id}>>
    const selectedByDept = new Map();
    // Manual added people per dept: Map<deptId, Array<{name, jabatan, user_id}>>
    const manualByDept = new Map();

    function esc(str) {
        return String(str ?? '').replace(/[&<>"']/g, s => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[s]));
    }

    function getSelectedMap(deptId) {
        if (!selectedByDept.has(deptId)) selectedByDept.set(deptId, new Map());
        return selectedByDept.get(deptId);
    }

    function getDeptPeople(deptId) {
        const base = peopleByDept[deptId] || [];
        const extras = manualByDept.get(deptId) || [];
        return [...base, ...extras];
    }

    function syncHiddenInputs() {
        let totalPeople = 0;
        let activeDepts = 0;
        const fragments = [];
        let attIdx = 0;

        deptToggles.forEach(cb => {
            if (!cb.checked) return;
            const deptId = String(cb.value);
            const selMap = getSelectedMap(deptId);
            if (selMap.size > 0) activeDepts++;

            selMap.forEach(person => {
                totalPeople++;
                fragments.push(
                    `<input type="hidden" name="attendees[${attIdx}][department_id]" value="${esc(deptId)}">` +
                    `<input type="hidden" name="attendees[${attIdx}][name]" value="${esc(person.name)}">` +
                    `<input type="hidden" name="attendees[${attIdx}][jabatan]" value="${esc(person.jabatan || '')}">` +
                    (person.user_id ? `<input type="hidden" name="attendees[${attIdx}][user_id]" value="${esc(person.user_id)}">` : '')
                );
                attIdx++;
            });

            const cardBadge = deptCardsEl?.querySelector(`[data-dept-sel-count="${deptId}"]`);
            if (cardBadge) cardBadge.textContent = `${selMap.size} dipilih`;
        });

        if (hiddenInputsEl) hiddenInputsEl.innerHTML = fragments.join('');
        if (totalBadge) {
            totalBadge.textContent = totalPeople > 0
                ? `${totalPeople} peserta dipilih (${activeDepts} bagian)`
                : '0 peserta dipilih';
        }
    }

    function renderDeptCards() {
        const checkedDepts = deptToggles.filter(cb => cb.checked);
        if (!checkedDepts.length) {
            peopleContainer?.classList.add('hidden');
            if (deptCardsEl) deptCardsEl.innerHTML = '';
            syncHiddenInputs();
            return;
        }

        peopleContainer?.classList.remove('hidden');
        deptCardsEl.innerHTML = checkedDepts.map(cb => {
            const deptId = String(cb.value);
            const code = cb.dataset.deptCode;
            const name = cb.dataset.deptName;
            const people = getDeptPeople(deptId);
            const selMap = getSelectedMap(deptId);

            const listHtml = people.length
                ? people.map((p, idx) => {
                    const key = p.name.toLowerCase();
                    const isChecked = selMap.has(key);
                    return `
                        <label class="att-person-row flex items-start gap-2 px-2 py-1 rounded hover:bg-blue-50/60 cursor-pointer text-xs"
                               data-search="${esc((p.name + ' ' + (p.jabatan || '')).toLowerCase())}">
                            <input type="checkbox"
                                   class="att-person-cb mt-0.5 rounded border-slate-300 text-[#4e73df]"
                                   data-dept-id="${esc(deptId)}"
                                   data-person-name="${esc(p.name)}"
                                   data-person-jabatan="${esc(p.jabatan || '')}"
                                   data-person-uid="${esc(p.user_id || '')}"
                                   ${isChecked ? 'checked' : ''}>
                            <span class="min-w-0 leading-tight">
                                <span class="font-semibold text-slate-800 block">${esc(p.name)}</span>
                                ${p.jabatan ? `<span class="text-[10px] text-slate-400 block">${esc(p.jabatan)}</span>` : ''}
                            </span>
                        </label>
                    `;
                }).join('')
                : `<div class="px-2 py-3 text-[11px] text-slate-400 text-center">Belum ada daftar orang pada bagian ini. Tambahkan nama di bawah.</div>`;

            return `
                <div class="rounded-lg border border-[#d1d3e2] bg-white overflow-hidden flex flex-col" data-dept-card="${esc(deptId)}">
                    <div class="px-3 py-2 bg-[#eef2f9] border-b border-[#d1d3e2] flex items-center justify-between gap-2">
                        <div class="min-w-0">
                            <span class="text-xs font-extrabold text-[#4e73df]">${esc(code)}</span>
                            <span class="text-[11px] font-semibold text-slate-700 truncate">— ${esc(name)}</span>
                        </div>
                        <div class="flex items-center gap-1.5 shrink-0">
                            <span data-dept-sel-count="${esc(deptId)}" class="px-1.5 py-0.5 rounded bg-white border border-blue-200 text-[10px] font-bold text-[#4e73df]">${selMap.size} dipilih</span>
                            <button type="button" data-select-all="${esc(deptId)}" class="text-[10px] font-bold text-emerald-700 hover:underline">Semua</button>
                            <span class="text-slate-300">|</span>
                            <button type="button" data-clear-all="${esc(deptId)}" class="text-[10px] font-bold text-slate-500 hover:underline">Reset</button>
                        </div>
                    </div>
                    <div class="p-2 border-b border-slate-100 bg-slate-50/50">
                        <input type="text" data-filter-dept="${esc(deptId)}" placeholder="Cari nama / jabatan di ${esc(code)}..."
                               class="w-full px-2.5 py-1 text-[11px] bg-white border border-slate-200 rounded focus:border-[#4e73df] focus:outline-none">
                    </div>
                    <div class="p-1.5 max-h-48 overflow-y-auto divide-y divide-slate-50" data-dept-list="${esc(deptId)}">
                        ${listHtml}
                    </div>
                    <div class="p-2 border-t border-slate-100 bg-[#f8f9fc] flex gap-1.5">
                        <input type="text" data-manual-name="${esc(deptId)}" placeholder="Tambah nama manual..."
                               class="flex-1 px-2 py-1 text-[11px] bg-white border border-slate-200 rounded focus:border-[#4e73df] focus:outline-none">
                        <button type="button" data-add-manual="${esc(deptId)}"
                                class="px-2.5 py-1 rounded bg-[#4e73df] hover:bg-[#3658c7] text-white text-[10px] font-bold">+ Tambah</button>
                    </div>
                </div>
            `;
        }).join('');

        syncHiddenInputs();
    }

    deptToggles.forEach(cb => cb.addEventListener('change', renderDeptCards));

    deptCardsEl?.addEventListener('change', (e) => {
        const cb = e.target.closest('.att-person-cb');
        if (!cb) return;
        const deptId = cb.dataset.deptId;
        const name = cb.dataset.personName;
        const key = name.toLowerCase();
        const selMap = getSelectedMap(deptId);
        if (cb.checked) {
            selMap.set(key, {
                name,
                jabatan: cb.dataset.personJabatan || '',
                user_id: cb.dataset.personUid ? parseInt(cb.dataset.personUid, 10) : null,
            });
        } else {
            selMap.delete(key);
        }
        syncHiddenInputs();
    });

    deptCardsEl?.addEventListener('input', (e) => {
        const searchInput = e.target.closest('[data-filter-dept]');
        if (!searchInput) return;
        const deptId = searchInput.dataset.filterDept;
        const q = searchInput.value.trim().toLowerCase();
        const list = deptCardsEl.querySelector(`[data-dept-list="${deptId}"]`);
        if (!list) return;
        list.querySelectorAll('.att-person-row').forEach(row => {
            row.classList.toggle('hidden', q !== '' && !(row.dataset.search || '').includes(q));
        });
    });

    deptCardsEl?.addEventListener('click', (e) => {
        const selAll = e.target.closest('[data-select-all]');
        if (selAll) {
            const deptId = selAll.dataset.selectAll;
            const selMap = getSelectedMap(deptId);
            const list = deptCardsEl.querySelector(`[data-dept-list="${deptId}"]`);
            list?.querySelectorAll('.att-person-row:not(.hidden) .att-person-cb').forEach(cb => {
                cb.checked = true;
                selMap.set(cb.dataset.personName.toLowerCase(), {
                    name: cb.dataset.personName,
                    jabatan: cb.dataset.personJabatan || '',
                    user_id: cb.dataset.personUid ? parseInt(cb.dataset.personUid, 10) : null,
                });
            });
            syncHiddenInputs();
            return;
        }

        const clrAll = e.target.closest('[data-clear-all]');
        if (clrAll) {
            const deptId = clrAll.dataset.clearAll;
            getSelectedMap(deptId).clear();
            const list = deptCardsEl.querySelector(`[data-dept-list="${deptId}"]`);
            list?.querySelectorAll('.att-person-cb').forEach(cb => { cb.checked = false; });
            syncHiddenInputs();
            return;
        }

        const addBtn = e.target.closest('[data-add-manual]');
        if (addBtn) {
            const deptId = addBtn.dataset.addManual;
            const input = deptCardsEl.querySelector(`[data-manual-name="${deptId}"]`);
            const rawName = (input?.value || '').trim();
            if (!rawName) return;
            if (!manualByDept.has(deptId)) manualByDept.set(deptId, []);
            const exists = getDeptPeople(deptId).some(p => p.name.toLowerCase() === rawName.toLowerCase());
            if (!exists) {
                manualByDept.get(deptId).push({ name: rawName, jabatan: 'Peserta Tambahan', user_id: null });
            }
            getSelectedMap(deptId).set(rawName.toLowerCase(), { name: rawName, jabatan: 'Peserta Tambahan', user_id: null });
            renderDeptCards();
        }
    });

    // === ACTION ITEMS (PIC DINAMIS SESUAI BAGIAN) ===
    let idx = 1;
    const body = document.getElementById('action-items-body');
    const deptOpts = `@foreach($departments as $d)<option value="{{ $d->id }}">{{ $d->code }} — {{ $d->name }}</option>@endforeach`;

    function populatePicOptions(row, deptId) {
        const picSelect = row.querySelector('.action-pic-select');
        const picNameInput = row.querySelector('.action-pic-name');
        const picUidInput = row.querySelector('.action-pic-uid');
        if (!picSelect || !picNameInput) return;

        const people = deptId ? (peopleByDept[String(deptId)] || []) : [];
        if (!deptId) {
            picSelect.innerHTML = '<option value="">-- Pilih Bagian dulu --</option><option value="__manual__">+ Ketik manual...</option>';
        } else if (!people.length) {
            picSelect.innerHTML = '<option value="">-- Tidak ada karyawan --</option><option value="__manual__">+ Ketik manual...</option>';
        } else {
            picSelect.innerHTML = '<option value="">-- Pilih PIC --</option>'
                + people.map(p => `<option value="${esc(p.name)}" data-uid="${esc(p.user_id || '')}">${esc(p.name)}${p.jabatan ? ' — ' + esc(p.jabatan) : ''}</option>`).join('')
                + '<option value="__manual__">+ Ketik manual...</option>';
        }

        picNameInput.value = '';
        picNameInput.classList.add('hidden');
        if (picUidInput) picUidInput.value = '';
    }

    body?.addEventListener('change', (e) => {
        const deptSel = e.target.closest('.action-dept-select');
        if (deptSel) {
            const row = deptSel.closest('tr');
            if (row) populatePicOptions(row, deptSel.value);
            return;
        }

        const picSel = e.target.closest('.action-pic-select');
        if (picSel) {
            const row = picSel.closest('tr');
            const picNameInput = row?.querySelector('.action-pic-name');
            const picUidInput = row?.querySelector('.action-pic-uid');
            if (!picNameInput) return;

            if (picSel.value === '__manual__') {
                picNameInput.value = '';
                picNameInput.classList.remove('hidden');
                picNameInput.focus();
                if (picUidInput) picUidInput.value = '';
            } else {
                picNameInput.value = picSel.value;
                picNameInput.classList.add('hidden');
                const opt = picSel.options[picSel.selectedIndex];
                if (picUidInput) picUidInput.value = opt?.dataset?.uid || '';
            }
        }
    });

    document.getElementById('add-action-row')?.addEventListener('click', () => {
        const tr = document.createElement('tr');
        tr.className = 'border-b border-[#e3e6f0] action-item-row';
        tr.innerHTML = `
            <td class="p-1.5"><input type="text" name="items[${idx}][topic_or_clause]" placeholder="Klausul / Topik..." class="w-full px-2 py-1 border rounded text-xs"></td>
            <td class="p-1.5"><select name="items[${idx}][category]" class="w-full px-2 py-1 border rounded text-xs"><option>Tindak Lanjut</option><option>NC Major</option><option>NC Minor</option><option>OFI</option><option>Observasi</option></select></td>
            <td class="p-1.5"><input type="text" name="items[${idx}][action_plan]" placeholder="Tindakan perbaikan..." class="w-full px-2 py-1 border rounded text-xs"></td>
            <td class="p-1.5"><select name="items[${idx}][department_id]" class="action-dept-select w-full px-2 py-1 border rounded text-xs"><option value="">-- Bagian --</option>${deptOpts}</select></td>
            <td class="p-1.5">
                <input type="hidden" name="items[${idx}][pic_user_id]" class="action-pic-uid" value="">
                <select class="action-pic-select w-full px-2 py-1 border rounded text-xs bg-white"><option value="">-- Pilih Bagian dulu --</option><option value="__manual__">+ Ketik manual...</option></select>
                <input type="text" name="items[${idx}][pic_name]" placeholder="Ketik nama PIC..." class="action-pic-name hidden mt-1 w-full px-2 py-1 border border-amber-400 rounded bg-amber-50 text-xs">
            </td>
            <td class="p-1.5"><input type="date" name="items[${idx}][due_date]" value="{{ date('Y-m-d', strtotime('+7 days')) }}" class="w-full px-2 py-1 border rounded text-xs"></td>
        `;
        body.appendChild(tr);
        idx++;
    });

    // === CUSTOMER ATTENDEES ===
    let custAttIdx = 1;
    const custAttList = document.getElementById('customer-attendees-list');
    document.getElementById('add-customer-att-btn')?.addEventListener('click', () => {
        const div = document.createElement('div');
        div.className = 'grid grid-cols-12 gap-2 customer-att-row';
        div.innerHTML = `
            <input type="text" name="customer_attendees[${custAttIdx}][name]" placeholder="Nama Peserta Customer..." class="col-span-6 px-2.5 py-1.5 bg-white border border-slate-300 rounded text-xs">
            <input type="text" name="customer_attendees[${custAttIdx}][position]" placeholder="Jabatan / Bagian (opsional)" class="col-span-5 px-2.5 py-1.5 bg-white border border-slate-300 rounded text-xs">
            <button type="button" class="remove-customer-att col-span-1 px-2 py-1 rounded bg-rose-50 hover:bg-rose-100 text-rose-600 text-xs font-bold" title="Hapus">×</button>
        `;
        custAttList?.appendChild(div);
        custAttIdx++;
    });
    custAttList?.addEventListener('click', (e) => {
        const rm = e.target.closest('.remove-customer-att');
        if (!rm) return;
        const rows = custAttList.querySelectorAll('.customer-att-row');
        if (rows.length > 1) {
            rm.closest('.customer-att-row')?.remove();
        } else {
            rm.closest('.customer-att-row')?.querySelectorAll('input').forEach(inp => inp.value = '');
        }
    });

    // === DISCUSSION SECTIONS (FES-AHR-1-031) ===
    let secIdx = 1;
    const secList = document.getElementById('discussion-sections-list');
    function renumberSections() {
        secList?.querySelectorAll('.discussion-section-card').forEach((card, i) => {
            const lbl = card.querySelector('.sec-num-label');
            if (lbl) lbl.textContent = `Poin #${i + 1}`;
        });
    }
    document.getElementById('add-section-btn')?.addEventListener('click', () => {
        const card = document.createElement('div');
        card.className = 'p-3 bg-white rounded-lg border border-slate-200 space-y-2 discussion-section-card';
        card.innerHTML = `
            <div class="flex items-center justify-between gap-2">
                <span class="sec-num-label text-[11px] font-extrabold text-slate-600">Poin #${secIdx + 1}</span>
                <div class="flex items-center gap-2">
                    <button type="button" class="toggle-sec-table px-2 py-0.5 rounded bg-blue-50 hover:bg-blue-100 text-[#4e73df] text-[10.5px] font-bold">+ Sisipkan Tabel Data</button>
                    <button type="button" class="remove-section-btn px-2 py-0.5 rounded bg-rose-50 hover:bg-rose-100 text-rose-600 text-[10.5px] font-bold">Hapus</button>
                </div>
            </div>
            <input type="text" name="discussion_sections[${secIdx}][title]" placeholder="Judul Poin Pembahasan..." class="w-full px-2.5 py-1.5 border border-slate-300 rounded text-xs font-bold">
            <textarea name="discussion_sections[${secIdx}][content]" rows="3" placeholder="Uraian / perhitungan / detail pembahasan..." class="w-full px-2.5 py-1.5 border border-slate-300 rounded text-xs font-mono"></textarea>
            <div class="sec-table-box hidden p-2.5 rounded bg-blue-50/50 border border-blue-200 space-y-1.5">
                <div class="text-[10.5px] font-bold text-blue-800">Tabel Data Opsional (pisahkan kolom dengan tanda <code class="px-1 bg-white rounded">|</code>)</div>
                <input type="text" name="discussion_sections[${secIdx}][table_headers]" placeholder="Header Kolom — Contoh: Part | Normal | Januari | Februari | Maret" class="w-full px-2 py-1 bg-white border border-blue-200 rounded text-[11px] font-mono">
                <textarea name="discussion_sections[${secIdx}][table_rows]" rows="3" placeholder="Baris data (1 baris per row, pisahkan kolom dengan |)..." class="w-full px-2 py-1 bg-white border border-blue-200 rounded text-[11px] font-mono"></textarea>
            </div>
        `;
        secList?.appendChild(card);
        secIdx++;
        renumberSections();
    });
    secList?.addEventListener('click', (e) => {
        const toggleBtn = e.target.closest('.toggle-sec-table');
        if (toggleBtn) {
            const box = toggleBtn.closest('.discussion-section-card')?.querySelector('.sec-table-box');
            if (box) {
                box.classList.toggle('hidden');
                toggleBtn.textContent = box.classList.contains('hidden') ? '+ Sisipkan Tabel Data' : '− Sembunyikan Tabel';
            }
            return;
        }
        const rmBtn = e.target.closest('.remove-section-btn');
        if (rmBtn) {
            const cards = secList.querySelectorAll('.discussion-section-card');
            if (cards.length > 1) {
                rmBtn.closest('.discussion-section-card')?.remove();
                renumberSections();
            } else {
                rmBtn.closest('.discussion-section-card')?.querySelectorAll('input, textarea').forEach(el => el.value = '');
            }
        }
    });

    // Highlight Customer panel when Customer Meeting / Audit Customer selected
    const typeSelect = document.getElementById('meeting-type-select');
    const custPanel = document.getElementById('customer-mom-panel');
    function updateCustomerPanelHighlight() {
        const v = typeSelect?.value || '';
        const isCust = v === 'meeting_customer' || v === 'audit_customer';
        custPanel?.classList.toggle('ring-2', isCust);
        custPanel?.classList.toggle('ring-indigo-400', isCust);
    }
    typeSelect?.addEventListener('change', updateCustomerPanelHighlight);
    updateCustomerPanelHighlight();
})();
</script>
@endsection
