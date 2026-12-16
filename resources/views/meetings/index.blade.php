@extends('layouts.erp')

@section('title', 'Minute of Meeting & Audit ISO / Customer — EPINDO')

@section('content')
<section class="space-y-4">
    <div class="epindo-card p-4 flex flex-wrap items-center justify-between gap-3">
        <div>
            <h1 class="text-lg font-extrabold text-[#4e73df] flex items-center gap-2">
                <i data-lucide="clipboard-list" class="w-5 h-5 text-[#1cc88a]"></i>
                Minute of Meeting (MoM) &amp; Audit ISO 9001 / 14001 / Customer
            </h1>
            <p class="text-[11px] text-slate-500">
                Kelola risalah rapat, temuan audit, rencana tindak lanjut, closing aktivitas dengan bukti, serta notifikasi due date ke bagian terkait.
            </p>
        </div>
        <div class="flex flex-wrap items-center gap-2">
            <button type="button" onclick="openMomFileModal()" class="px-4 py-2 rounded-md bg-[#1cc88a] hover:bg-[#17a673] text-white text-xs font-bold flex items-center gap-1.5 shadow-xs">
                <i data-lucide="paperclip" class="w-4 h-4"></i> Buat MoM dari File
            </button>
            <a href="{{ route('meetings.create') }}" class="px-4 py-2 rounded-md bg-[#4e73df] hover:bg-[#3658c7] text-white text-xs font-bold flex items-center gap-1.5 shadow-xs">
                <i data-lucide="plus" class="w-4 h-4"></i> Buat MoM / Audit Baru
            </a>
        </div>
    </div>

    @if(session('error'))
        <div class="px-3.5 py-2.5 rounded-lg bg-rose-50 border border-rose-200 text-xs font-semibold text-rose-800">{{ session('error') }}</div>
    @endif
    @if($errors->has('mom_file') || $errors->has('type'))
        <div class="px-3.5 py-2.5 rounded-lg bg-rose-50 border border-rose-200 text-xs font-semibold text-rose-800">
            {{ $errors->first('mom_file') ?: $errors->first('type') }}
        </div>
    @endif

    {{-- Summary KPI Cards --}}
    <div class="grid grid-cols-2 sm:grid-cols-5 gap-3">
        <div class="epindo-card p-3 border-l-4 border-[#4e73df]">
            <div class="text-[10px] font-bold text-slate-500 uppercase">Total MoM &amp; Audit</div>
            <div class="text-xl font-extrabold font-mono text-slate-800">{{ $stats['total'] }}</div>
        </div>
        <div class="epindo-card p-3 border-l-4 border-amber-500">
            <div class="text-[10px] font-bold text-amber-700 uppercase">Aktivitas Open</div>
            <div class="text-xl font-extrabold font-mono text-amber-700">{{ $stats['open_actions'] }}</div>
        </div>
        <div class="epindo-card p-3 border-l-4 border-orange-500">
            <div class="text-[10px] font-bold text-orange-700 uppercase">Due Soon (H-3)</div>
            <div class="text-xl font-extrabold font-mono text-orange-700">{{ $stats['due_soon'] }}</div>
        </div>
        <div class="epindo-card p-3 border-l-4 border-[#e74a3b]">
            <div class="text-[10px] font-bold text-rose-700 uppercase">Overdue</div>
            <div class="text-xl font-extrabold font-mono text-rose-700">{{ $stats['overdue'] }}</div>
        </div>
        <div class="epindo-card p-3 border-l-4 border-[#1cc88a]">
            <div class="text-[10px] font-bold text-emerald-700 uppercase">Aktivitas Closed</div>
            <div class="text-xl font-extrabold font-mono text-emerald-700">{{ $stats['closed_actions'] }}</div>
        </div>
    </div>

    {{-- Notifikasi Aktif untuk User / Bagian --}}
    @if($unreadNotifs->isNotEmpty())
        <div class="epindo-card p-4 bg-amber-50/50 border border-amber-200 space-y-2">
            <div class="text-xs font-extrabold text-amber-800 flex items-center gap-1.5">
                <i data-lucide="bell-ring" class="w-4 h-4"></i>
                Notifikasi Meeting, Audit &amp; Due Date Aktivitas ({{ $unreadNotifs->count() }})
            </div>
            <div class="grid grid-cols-1 md:grid-cols-2 gap-2">
                @foreach($unreadNotifs->take(6) as $nf)
                    <div class="p-2.5 bg-white rounded-lg border {{ $nf->notif_type === 'overdue' ? 'border-rose-300' : 'border-amber-200' }} flex items-center justify-between gap-2">
                        <div class="min-w-0">
                            <div class="text-[11px] font-bold {{ $nf->notif_type === 'overdue' ? 'text-rose-700' : 'text-slate-800' }} truncate">{{ $nf->title }}</div>
                            <div class="text-[10px] text-slate-500 truncate">{{ $nf->message }}</div>
                        </div>
                        <form method="POST" action="{{ route('meetings.notifications.read', $nf) }}" data-no-dsig>
                            @csrf
                            <button type="submit" class="px-2 py-1 rounded bg-[#4e73df] text-white text-[10px] font-bold shrink-0">Buka</button>
                        </form>
                    </div>
                @endforeach
            </div>
        </div>
    @endif

    {{-- Filter & Daftar MoM / Audit --}}
    <div class="epindo-card p-4 space-y-3">
        <form method="GET" action="{{ route('meetings.index') }}" class="flex flex-wrap items-center gap-2">
            <select name="type" onchange="this.form.submit()" class="px-2.5 py-1.5 bg-white border border-[#d1d3e2] rounded-md text-xs font-semibold">
                <option value="">Semua Jenis</option>
                @foreach($types as $k => $lbl)
                    <option value="{{ $k }}" @selected($selectedType === $k)>{{ $lbl }}</option>
                @endforeach
            </select>
            <select name="status" onchange="this.form.submit()" class="px-2.5 py-1.5 bg-white border border-[#d1d3e2] rounded-md text-xs font-semibold">
                <option value="">Semua Status</option>
                <option value="scheduled" @selected($selectedStatus === 'scheduled')>Terjadwal</option>
                <option value="in_progress" @selected($selectedStatus === 'in_progress')>Tindak Lanjut Berjalan</option>
                <option value="closed" @selected($selectedStatus === 'closed')>Closed</option>
            </select>
            <input type="search" name="q" value="{{ $search }}" placeholder="Cari kode, judul, auditor/pimpinan..." class="flex-1 min-w-[200px] px-3 py-1.5 bg-[#f8f9fc] border border-[#d1d3e2] rounded-md text-xs">
            <button type="submit" class="px-3 py-1.5 rounded-md bg-[#4e73df] text-white text-xs font-bold">Cari</button>
        </form>

        <div class="overflow-x-auto border border-[#e3e6f0] rounded-lg">
            <table class="w-full text-[11px]">
                <thead>
                    <tr class="bg-[#f8f9fc] text-slate-600 font-bold border-b border-[#e3e6f0]">
                        <th class="py-2 px-3 text-left">Kode</th>
                        <th class="py-2 px-3 text-left">Jenis</th>
                        <th class="py-2 px-3 text-left">Judul / Topik</th>
                        <th class="py-2 px-3 text-left">Tanggal &amp; Lokasi</th>
                        <th class="py-2 px-3 text-left">Auditor / Pimpinan</th>
                        <th class="py-2 px-3 text-center">Tindak Lanjut</th>
                        <th class="py-2 px-3 text-center">Status</th>
                        <th class="py-2 px-3 text-center">Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($items as $ma)
                        @php
                            $totalAct = $ma->actionItems->count();
                            $closedAct = $ma->actionItems->where('status', 'closed')->count();
                            $overdueAct = $ma->actionItems->filter(fn ($a) => $a->isOverdue())->count();
                        @endphp
                        <tr class="border-b border-[#e3e6f0] hover:bg-slate-50">
                            <td class="py-2 px-3 font-mono font-bold text-[#4e73df]">{{ $ma->code }}</td>
                            <td class="py-2 px-3 font-semibold">{{ $ma->typeLabel() }}</td>
                            <td class="py-2 px-3 font-bold text-slate-800">{{ $ma->title }}</td>
                            <td class="py-2 px-3">
                                <div class="font-mono">{{ $ma->meeting_date->format('d/m/Y') }} {{ $ma->start_time }}</div>
                                <div class="text-[10px] text-slate-400">{{ $ma->location }}</div>
                            </td>
                            <td class="py-2 px-3">{{ $ma->auditor_or_leader ?: '-' }}</td>
                            <td class="py-2 px-3 text-center font-mono">
                                <span class="font-bold">{{ $closedAct }}/{{ $totalAct }}</span> closed
                                @if($overdueAct > 0)
                                    <span class="ml-1 px-1.5 py-0.5 rounded bg-rose-100 text-rose-700 text-[9.5px] font-bold">{{ $overdueAct }} overdue</span>
                                @endif
                            </td>
                            <td class="py-2 px-3 text-center">
                                <span class="px-2 py-0.5 rounded-full text-[10px] font-bold {{ $ma->status === 'closed' ? 'bg-emerald-100 text-emerald-700' : ($ma->status === 'scheduled' ? 'bg-blue-100 text-blue-700' : 'bg-amber-100 text-amber-800') }}">
                                    {{ strtoupper($ma->status) }}
                                </span>
                            </td>
                            <td class="py-2 px-3 text-center">
                                <a href="{{ route('meetings.show', $ma) }}" class="px-2.5 py-1 rounded bg-[#4e73df] text-white text-[10.5px] font-bold">Detail &amp; Closing</a>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="8" class="py-8 text-center text-slate-400">Belum ada data Minute of Meeting atau Audit. Klik <b>Buat MoM / Audit Baru</b> untuk memulai.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        {{ $items->links() }}
    </div>
</section>

{{-- Modal Upload File Minute of Meeting -> Preview & Konfirmasi Pembuat --}}
<div id="mom-file-upload-modal" class="fixed inset-0 bg-slate-900/60 z-50 {{ $errors->has('mom_file') ? 'flex' : 'hidden' }} items-center justify-center p-4">
    <div class="bg-white rounded-xl max-w-lg w-full p-5 shadow-2xl border border-[#e3e6f0] space-y-4">
        <div class="flex items-start justify-between gap-2 border-b border-[#e3e6f0] pb-3">
            <div>
                <h2 class="text-sm font-extrabold text-[#4e73df] flex items-center gap-1.5">
                    <i data-lucide="file-up" class="w-4 h-4 text-[#1cc88a]"></i>
                    Buat Minute of Meeting dari File Lampiran
                </h2>
                <p class="text-[11px] text-slate-500 mt-0.5">
                    Unggah file MoM, sistem akan membaca isinya lalu menampilkan halaman konfirmasi untuk diperiksa pembuat sebelum disimpan.
                </p>
            </div>
            <button type="button" onclick="closeMomFileModal()" class="text-slate-400 hover:text-slate-700 text-xl leading-none">&times;</button>
        </div>

        <form method="POST" action="{{ route('meetings.import-file.preview') }}" enctype="multipart/form-data" class="space-y-3 text-xs" data-no-dsig>
            @csrf
            <div>
                <label class="block font-bold text-slate-700 mb-1">Jenis Dokumen *</label>
                <select name="type" required class="w-full px-3 py-2 border border-[#d1d3e2] rounded-lg bg-white font-semibold text-slate-700 focus:outline-none focus:border-[#4e73df]">
                    @foreach($types as $k => $lbl)
                        <option value="{{ $k }}" @selected(old('type', 'meeting') === $k)>{{ $lbl }}</option>
                    @endforeach
                </select>
            </div>

            <div>
                <label class="block font-bold text-slate-700 mb-1">Lampiran File MoM *</label>
                <input type="file" name="mom_file" required
                    accept=".pdf,.docx,.xlsx,.xls,.csv,.txt,.md,.jpg,.jpeg,.png"
                    class="w-full px-3 py-2 border border-dashed border-[#4e73df]/60 rounded-lg bg-blue-50/40 text-xs file:mr-3 file:py-1 file:px-3 file:rounded file:border-0 file:text-xs file:font-bold file:bg-[#4e73df] file:text-white hover:file:bg-[#3658c7]">
                <p class="text-[10.5px] text-slate-500 mt-1">
                    Format didukung: <b>PDF, DOCX, XLSX/XLS, CSV, TXT, JPG/PNG</b> (maks. 15 MB).
                </p>
            </div>

            <div class="p-2.5 rounded-lg bg-emerald-50 border border-emerald-200 text-[11px] text-emerald-900">
                <b>Alur 2 Tahap:</b> File belum langsung masuk database. Setelah klik lanjut, Anda akan melihat preview hasil ekstraksi untuk diedit &amp; dikonfirmasi terlebih dahulu.
            </div>

            <div class="flex justify-end gap-2 pt-1">
                <button type="button" onclick="closeMomFileModal()" class="px-3.5 py-2 rounded-lg border border-[#d1d3e2] text-slate-600 font-bold hover:bg-slate-50">Batal</button>
                <button type="submit" class="px-4 py-2 rounded-lg bg-[#1cc88a] hover:bg-[#17a673] text-white font-extrabold flex items-center gap-1.5">
                    <i data-lucide="scan-text" class="w-3.5 h-3.5"></i> Baca &amp; Konfirmasi Isi File →
                </button>
            </div>
        </form>
    </div>
</div>

<script>
    function openMomFileModal() {
        const m = document.getElementById('mom-file-upload-modal');
        if (!m) return;
        m.classList.remove('hidden');
        m.classList.add('flex');
    }
    function closeMomFileModal() {
        const m = document.getElementById('mom-file-upload-modal');
        if (!m) return;
        m.classList.add('hidden');
        m.classList.remove('flex');
    }
</script>
@endsection
