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
                <select name="type" required class="w-full px-3 py-2 border border-[#d1d3e2] rounded-md text-xs font-bold">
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
                <input type="text" name="location" placeholder="Ruang Meeting / Line PZ6" class="w-full px-3 py-2 border border-[#d1d3e2] rounded-md text-xs">
            </div>
        </div>

        <div>
            <label class="block text-[11px] font-bold text-slate-600 mb-1.5">Bagian / Departemen Terkait (Penerima Notifikasi)</label>
            <div class="grid grid-cols-2 sm:grid-cols-3 md:grid-cols-4 gap-2 p-3 bg-[#f8f9fc] rounded-lg border border-[#e3e6f0]">
                @foreach($departments as $dept)
                    <label class="flex items-center gap-2 text-xs text-slate-700 cursor-pointer">
                        <input type="checkbox" name="department_ids[]" value="{{ $dept->id }}" class="rounded border-slate-300">
                        <span><b>{{ $dept->code }}</b> — {{ $dept->name }}</span>
                    </label>
                @endforeach
            </div>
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
                            <th class="py-2 px-2 text-left w-40">Bagian Terkait</th>
                            <th class="py-2 px-2 text-left w-36">PIC</th>
                            <th class="py-2 px-2 text-left w-32">Due Date</th>
                        </tr>
                    </thead>
                    <tbody id="action-items-body">
                        <tr class="border-b border-[#e3e6f0]">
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
                                <select name="items[0][department_id]" class="w-full px-2 py-1 border rounded text-xs">
                                    <option value="">-- Bagian --</option>
                                    @foreach($departments as $d)
                                        <option value="{{ $d->id }}">{{ $d->code }} — {{ $d->name }}</option>
                                    @endforeach
                                </select>
                            </td>
                            <td class="p-1.5"><input type="text" name="items[0][pic_name]" placeholder="Nama PIC" class="w-full px-2 py-1 border rounded text-xs"></td>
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
    let idx = 1;
    const body = document.getElementById('action-items-body');
    const deptOpts = `@foreach($departments as $d)<option value="{{ $d->id }}">{{ $d->code }} — {{ $d->name }}</option>@endforeach`;
    document.getElementById('add-action-row')?.addEventListener('click', () => {
        const tr = document.createElement('tr');
        tr.className = 'border-b border-[#e3e6f0]';
        tr.innerHTML = `
            <td class="p-1.5"><input type="text" name="items[${idx}][topic_or_clause]" placeholder="Klausul / Topik..." class="w-full px-2 py-1 border rounded text-xs"></td>
            <td class="p-1.5"><select name="items[${idx}][category]" class="w-full px-2 py-1 border rounded text-xs"><option>Tindak Lanjut</option><option>NC Major</option><option>NC Minor</option><option>OFI</option><option>Observasi</option></select></td>
            <td class="p-1.5"><input type="text" name="items[${idx}][action_plan]" placeholder="Tindakan perbaikan..." class="w-full px-2 py-1 border rounded text-xs"></td>
            <td class="p-1.5"><select name="items[${idx}][department_id]" class="w-full px-2 py-1 border rounded text-xs"><option value="">-- Bagian --</option>${deptOpts}</select></td>
            <td class="p-1.5"><input type="text" name="items[${idx}][pic_name]" placeholder="Nama PIC" class="w-full px-2 py-1 border rounded text-xs"></td>
            <td class="p-1.5"><input type="date" name="items[${idx}][due_date]" value="{{ date('Y-m-d', strtotime('+7 days')) }}" class="w-full px-2 py-1 border rounded text-xs"></td>
        `;
        body.appendChild(tr);
        idx++;
    });
})();
</script>
@endsection
