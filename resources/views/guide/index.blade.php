@extends('layouts.erp')

@section('title', 'Panduan SOP & Video Tutorial — EPINDO ISO 9001')

@section('content')
<section class="space-y-6">
    <div class="text-white rounded-xl p-5 sm:p-6 shadow-md space-y-4" style="background: linear-gradient(135deg, #4e73df 0%, #224abe 100%);">
        <div class="flex flex-wrap items-start justify-between gap-4">
            <div>
                <span class="px-2.5 py-0.5 bg-amber-500/20 text-amber-300 border border-amber-500/40 rounded-md font-mono text-[11px] font-bold uppercase">Pusat Pembelajaran &amp; SOP ISO 9001 (FES-AGA-0-007)</span>
                <h2 class="text-lg sm:text-xl font-extrabold mt-1.5">Panduan Pengisian Surat Permintaan Perbaikan &amp; Video Tutorial Berdasarkan Level User</h2>
                <p class="text-xs text-slate-300 mt-1">Pilih peran (Role) Anda di bawah ini untuk menonton simulasi layar interaktif beserta narasi suara dan membaca langkah SOP detail.</p>
            </div>
            @if(config('app.demo_mode'))
                <form id="guide-practice-form" method="POST" action="{{ route('demo.switch-user') }}">
                    @csrf
                    <input type="hidden" name="user_id" id="guide-practice-user-id" value="{{ $demoUsersByLevel->get(1)?->first()?->id }}">
                    <input type="hidden" name="redirect_to" id="guide-practice-redirect" value="/">
                    <button type="submit" class="px-4 py-2.5 bg-emerald-600 hover:bg-emerald-700 text-white rounded-xl text-xs font-extrabold shadow flex items-center gap-2 shrink-0 transition">
                        <i data-lucide="play" class="w-4 h-4"></i>
                        <span id="guide-try-role-label">Praktikkan Langsung sebagai Role Ini</span>
                    </button>
                </form>
            @endif
        </div>

        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-5 gap-2 pt-2 border-t border-slate-800">
            <button type="button" onclick="selectGuideRole('ALL')" id="grole-ALL" class="grole-btn text-left p-3 rounded-xl border border-blue-500 bg-blue-600/25 text-white transition">
                <div class="text-[10px] font-mono uppercase text-blue-300 font-bold">Alur Lengkap</div>
                <div class="text-xs font-extrabold mt-0.5">Semua Role (End-to-End)</div>
            </button>
            <button type="button" onclick="selectGuideRole('LV1')" id="grole-LV1" class="grole-btn text-left p-3 rounded-xl border border-slate-700 bg-slate-800/70 text-slate-300 hover:bg-slate-800 transition">
                <div class="text-[10px] font-mono uppercase text-sky-400 font-bold">Level 1 • Produksi</div>
                <div class="text-xs font-extrabold mt-0.5">Pembuat / Requester</div>
            </button>
            <button type="button" onclick="selectGuideRole('LV2')" id="grole-LV2" class="grole-btn text-left p-3 rounded-xl border border-slate-700 bg-slate-800/70 text-slate-300 hover:bg-slate-800 transition">
                <div class="text-[10px] font-mono uppercase text-amber-400 font-bold">Level 2 • Supervisor</div>
                <div class="text-xs font-extrabold mt-0.5">Pemeriksa (Spv. Produksi)</div>
            </button>
            <button type="button" onclick="selectGuideRole('LV3')" id="grole-LV3" class="grole-btn text-left p-3 rounded-xl border border-slate-700 bg-slate-800/70 text-slate-300 hover:bg-slate-800 transition">
                <div class="text-[10px] font-mono uppercase text-emerald-400 font-bold">Level 3 • GA / Maint</div>
                <div class="text-xs font-extrabold mt-0.5">Approval &amp; Penerima Permintaan Perbaikan</div>
            </button>
            <button type="button" onclick="selectGuideRole('LV4')" id="grole-LV4" class="grole-btn text-left p-3 rounded-xl border border-slate-700 bg-slate-800/70 text-slate-300 hover:bg-slate-800 transition">
                <div class="text-[10px] font-mono uppercase text-purple-400 font-bold">Level 4 • ISO Control</div>
                <div class="text-xs font-extrabold mt-0.5">Admin ISO / Doc Control</div>
            </button>
        </div>
    </div>

    {{-- Laporan Audit Teknis --}}
    <a href="{{ asset('audit/EPINDO-Laporan-Audit.pdf') }}" target="_blank" rel="noopener"
       class="inline-flex items-center gap-2.5 px-6 py-4 rounded-2xl border border-slate-200 bg-white shadow-sm hover:border-blue-500 hover:shadow-md transition text-slate-900 font-bold text-sm sm:text-base">
        <i data-lucide="file-text" class="w-5 h-5 text-blue-600"></i>
        <span>Laporan Audit Teknis &amp; Peta Hubungan Tabel (PDF)</span>
        <i data-lucide="external-link" class="w-4 h-4 opacity-50 shrink-0"></i>
    </a>

    {{-- Video Player + Chapter Playlist --}}
    <div class="grid grid-cols-1 lg:grid-cols-12 gap-5">
        <div class="lg:col-span-8 bg-slate-950 rounded-2xl shadow-lg border border-slate-800 overflow-hidden flex flex-col">
            <div class="px-4 py-2.5 bg-slate-900 border-b border-slate-800 flex items-center justify-between gap-2 text-xs text-white">
                <div class="flex items-center gap-2 min-w-0">
                    <span class="w-2.5 h-2.5 rounded-full bg-rose-500 animate-pulse shrink-0"></span>
                    <span id="vid-header-title" class="font-bold truncate">Video Simulasi: Alur Lengkap ISO 9001 FES-AGA-0-007</span>
                </div>
                <span id="vid-chapter-badge" class="px-2 py-0.5 bg-blue-600/30 text-blue-300 border border-blue-500/40 rounded font-mono text-[10px] font-bold shrink-0">Bab 1 / 5</span>
            </div>

            <div id="vid-player-wrapper" class="relative w-full aspect-video bg-slate-900 flex items-center justify-center overflow-hidden">
                <canvas id="tutorial-video-canvas" width="960" height="540" class="w-full h-full object-contain block cursor-pointer" onclick="toggleTutorialPlay()"></canvas>
                <div id="vid-center-overlay" onclick="toggleTutorialPlay()" class="absolute inset-0 bg-slate-950/45 flex flex-col items-center justify-center cursor-pointer transition hover:bg-slate-950/35">
                    <div class="w-16 h-16 rounded-full bg-blue-600 hover:bg-blue-500 text-white flex items-center justify-center shadow-2xl ring-4 ring-white/20">
                        <i data-lucide="play" class="w-8 h-8 ml-1"></i>
                    </div>
                    <span class="mt-3 px-3.5 py-1 bg-slate-900/90 text-white rounded-full text-xs font-bold border border-slate-700">Klik untuk Memutar Video Simulasi</span>
                </div>
                <div id="vid-subtitle-box" class="absolute bottom-3 left-4 right-4 flex justify-center pointer-events-none">
                    <div id="vid-subtitle-text" class="px-4 py-2 bg-slate-950/90 text-white text-xs sm:text-sm font-medium rounded-xl border border-slate-700/80 text-center max-w-3xl shadow-lg leading-snug"></div>
                </div>
            </div>

            <div class="bg-slate-900 px-4 py-3 border-t border-slate-800 space-y-2.5 text-white">
                <input type="range" id="vid-scrubber" min="0" max="100" step="0.1" value="0" oninput="scrubTutorialVideo(this.value)" class="w-full accent-blue-500 h-1.5 bg-slate-700 rounded-lg cursor-pointer">
                <div class="flex flex-wrap items-center justify-between gap-2 text-xs">
                    <div class="flex items-center gap-1.5">
                        <button type="button" onclick="prevTutorialChapter()" class="p-2 bg-slate-800 hover:bg-slate-700 rounded-lg text-slate-200"><i data-lucide="skip-back" class="w-4 h-4"></i></button>
                        <button type="button" onclick="toggleTutorialPlay()" class="px-3.5 py-2 bg-blue-600 hover:bg-blue-700 rounded-lg font-bold flex items-center gap-1.5">
                            <i data-lucide="play" class="w-4 h-4"></i><span id="vid-play-label">Putar</span>
                        </button>
                        <button type="button" onclick="nextTutorialChapter()" class="p-2 bg-slate-800 hover:bg-slate-700 rounded-lg text-slate-200"><i data-lucide="skip-forward" class="w-4 h-4"></i></button>
                        <span id="vid-time-display" class="ml-2 font-mono text-slate-300 text-[11px]">00:00 / 01:15</span>
                    </div>
                    <div class="flex items-center gap-2">
                        <button type="button" onclick="toggleTutorialTTS()" class="px-2.5 py-1.5 bg-emerald-600/20 text-emerald-300 border border-emerald-500/40 rounded-lg text-[11px] font-bold flex items-center gap-1.5">
                            <i data-lucide="volume-2" class="w-3.5 h-3.5"></i><span id="vid-tts-label">Suara Narasi: ON</span>
                        </button>
                        <button type="button" onclick="toggleTutorialCC()" class="px-2.5 py-1.5 bg-blue-600/30 text-blue-200 border border-blue-500/40 rounded-lg text-[11px] font-bold">CC</button>
                        <select onchange="setTutorialSpeed(this.value)" class="px-2 py-1.5 bg-slate-800 border border-slate-700 rounded-lg text-[11px] font-mono font-bold text-slate-200">
                            <option value="0.75">0.75x</option><option value="1" selected>1.0x</option><option value="1.25">1.25x</option><option value="1.5">1.5x</option>
                        </select>
                        <button type="button" onclick="toggleTutorialFullscreen()" class="p-2 bg-slate-800 hover:bg-slate-700 rounded-lg text-slate-200"><i data-lucide="maximize" class="w-4 h-4"></i></button>
                    </div>
                </div>
            </div>
        </div>

        <div class="lg:col-span-4 bg-white rounded-2xl shadow-2xs border border-slate-200 overflow-hidden flex flex-col">
            <div class="px-4 py-3 bg-slate-900 text-white flex items-center justify-between">
                <h3 class="text-xs font-extrabold uppercase tracking-wider flex items-center gap-1.5">
                    <i data-lucide="list-video" class="w-4 h-4 text-amber-400"></i> Daftar Bab Video Tutorial
                </h3>
                <span id="vid-playlist-count" class="text-[11px] font-mono text-slate-300">5 Bab</span>
            </div>
            <div id="vid-playlist-container" class="p-3 space-y-2 overflow-y-auto max-h-[410px] flex-1"></div>
        </div>
    </div>

    <div id="guide-reading-content" class="space-y-5"></div>
</section>
@endsection

@push('scripts')
@php
    $demoUsersMap = [
        'ALL' => ['id' => $demoUsersByLevel->get(1)?->first()?->id, 'redirect' => '/'],
        'LV1' => ['id' => $demoUsersByLevel->get(1)?->first()?->id, 'redirect' => '/spp/baru'],
        'LV2' => ['id' => $demoUsersByLevel->get(2)?->first()?->id, 'redirect' => '/'],
        'LV3' => ['id' => $demoUsersByLevel->get(3)?->first()?->id, 'redirect' => '/'],
        'LV4' => ['id' => $demoUsersByLevel->get(4)?->first()?->id, 'redirect' => '/dashboard-keterlambatan'],
    ];
@endphp
<script>
const DEMO_USERS_BY_LEVEL = @json($demoUsersMap);

const GUIDE_ROLES = {
    ALL: {
        title: 'Alur Lengkap End-to-End (Semua Level User)',
        badge: 'Alur Kerja Terpadu ISO 9001 FES-AGA-0-007',
        summary: 'Siklus hidup Surat Permintaan Perbaikan dari pengajuan Line Produksi (Level 1), verifikasi Supervisor (Level 2), penerimaan Permintaan Perbaikan & penetapan kesanggupan tanggal oleh GA/Maintenance (Level 3), mekanisme Reschedule, hingga penutupan Serah Terima (BAST) dan cetak PDF ISO.',
        rules: [
            'Setiap permohonan wajib melewati 3 tahap otorisasi berurutan: Diminta (Lv.1) → Diperiksa (Lv.2) → Diterima (Lv.3).',
            'Kesanggupan Tanggal Perbaikan otomatis terisi sama dengan Tanggal Request sebagai default, dan ditetapkan oleh Penerima Permintaan Perbaikan (Lv.3).',
            'Jika pekerjaan melewati atau mendekati target, Penerima Permintaan Perbaikan wajib mengajukan Reschedule yang harus di-approve oleh Requester pembuat Permintaan Perbaikan.'
        ],
        steps: [
            { title: '1. Input Permintaan & Sketsa Teknis (Level 1)', desc: 'Leader Line produksi mengisi nomor Permintaan Perbaikan, daftar pekerjaan, menggambar sketsa lokasi kerusakan, dan menandatangani kolom Diminta.' },
            { title: '2. Verifikasi Supervisor (Level 2)', desc: 'Supervisor Produksi memeriksa kelengkapan analisa penyebab dan membubuhkan tanda tangan digital pada kolom Diperiksa.' },
            { title: '3. Penerimaan Permintaan Perbaikan & Kesanggupan Tanggal (Level 3)', desc: 'Manager / Leader GA-Maintenance menerima Permintaan Perbaikan, menandatangani kolom Diterima, serta menetapkan Kesanggupan Tanggal Perbaikan.' },
            { title: '4. Kontrol Progress, Reschedule & Serah Terima BAST', desc: 'Teknisi memperbarui realisasi progress & spare part. Jika terkendala, ajukan Reschedule untuk disetujui Requester hingga BAST ditutup.' }
        ],
        chapters: [
            { title: 'Bab 1: Autentikasi & Hak Akses RBAC 4 Level', durationSec: 14, scene: 'ROLE_SWITCH', subtitle: 'Sistem menggunakan autentikasi akun per level RBAC: Level 1 Pembuat, Level 2 Pemeriksa, Level 3 Penerima Permintaan Perbaikan, dan Level 4 Admin ISO.' },
            { title: 'Bab 2: Input Surat Permintaan Perbaikan & Sketsa Teknis (Lv.1)', durationSec: 16, scene: 'FORM_INPUT', subtitle: 'Level 1 mengisi formulir FES-AGA-0-007, menambahkan baris pekerjaan, menggambar sketsa teknis, dan menandatangani kolom Diminta.' },
            { title: 'Bab 3: Verifikasi & Kesanggupan Tanggal Permintaan Perbaikan (Lv.2 & Lv.3)', durationSec: 16, scene: 'COMMITMENT_DATE', subtitle: 'Setelah Level 2 memverifikasi, Level 3 (Penerima Permintaan Perbaikan) menetapkan Kesanggupan Tanggal Perbaikan langsung di Register atau Form Detail.' },
            { title: 'Bab 4: Alur Pengajuan & Approval Reschedule', durationSec: 16, scene: 'RESCHEDULE_FLOW', subtitle: 'Jika pekerjaan tertunda, Penerima Permintaan Perbaikan mengajukan Reschedule dengan alasan & bukti foto, lalu Requester menyetujuinya.' },
            { title: 'Bab 5: Dashboard Keterlambatan, BAST & Cetak PDF ISO', durationSec: 15, scene: 'DASHBOARD_PDF', subtitle: 'Pantau KPI keterlambatan secara interaktif, selesaikan BAST, dan unduh laporan Excel 5-sheet atau PDF resmi A4 Landscape.' }
        ]
    },
    LV1: {
        title: 'Level 1 — Pembuat / Requester (Leader Line Produksi)',
        badge: 'Hak Akses Level 1 • Input Permintaan Perbaikan & Approval Reschedule',
        summary: 'Leader Line produksi bertugas membuat permintaan perbaikan, melampirkan foto/sketsa kerusakan, menandatangani kolom Diminta, memutuskan Approval Reschedule, dan menandatangani penerimaan hasil kerja (BAST).',
        rules: [
            'Berwenang menandatangani kolom "Diminta" dan kolom "Diterima" pada BAST.',
            'Berhak menyetujui (Approve) atau menolak (Reject) pengajuan Reschedule khusus Permintaan Perbaikan Line-nya.'
        ],
        steps: [
            { title: '1. Buat Permintaan Baru', desc: 'Klik "+ Input Permintaan Baru", isi daftar pekerjaan, sketsa teknis, dan unggah foto kondisi awal.' },
            { title: '2. Review & Approve Reschedule', desc: 'Tinjau usulan perubahan jadwal dari GA/Maintenance melalui notifikasi atau tabel Register Permintaan Perbaikan.' }
        ],
        chapters: [
            { title: 'Bab 1: Membuat Surat Permintaan Perbaikan Baru', durationSec: 16, scene: 'FORM_INPUT', subtitle: 'Lengkapi identitas Line, daftar pekerjaan, sketsa teknis, dan bubuhkan tanda tangan digital pada kolom Diminta.' },
            { title: 'Bab 2: Melakukan Approval Pengajuan Reschedule', durationSec: 16, scene: 'RESCHEDULE_FLOW', subtitle: 'Periksa alasan kendala dan tanggal usulan baru dari Penerima Permintaan Perbaikan, lalu klik Setujui atau Tolak dengan catatan.' }
        ]
    },
    LV2: {
        title: 'Level 2 — Pemeriksa (Supervisor Produksi)',
        badge: 'Hak Akses Level 2 • Verifikasi Teknis & Kolom Diperiksa',
        summary: 'Supervisor Produksi memeriksa kejelasan deskripsi kerusakan, validitas analisa penyebab, dan membubuhkan pengesahan pada kolom Diperiksa atau mengembalikan dokumen ke status Revisi.',
        rules: [
            'Berwenang menandatangani kolom "Diperiksa" setelah kolom "Diminta" disahkan.',
            'Dapat mengembalikan permintaan ke status Revisi apabila data belum lengkap.'
        ],
        steps: [
            { title: '1. Filter Status Menunggu Pemeriksa', desc: 'Gunakan filter status pada Register Permintaan Perbaikan untuk memeriksa permintaan masuk.' },
            { title: '2. Verifikasi & TTD Diperiksa', desc: 'Buka Detail Permintaan Perbaikan dan klik Verifikasi & TTD untuk meneruskan ke Penerima Permintaan Perbaikan.' }
        ],
        chapters: [
            { title: 'Bab 1: Menyaring & Memverifikasi Permintaan Perbaikan', durationSec: 15, scene: 'ROLE_SWITCH', subtitle: 'Saring dokumen Menunggu Pemeriksa, tinjau analisa penyebab dan sketsa, lalu sahkan kolom Diperiksa.' }
        ]
    },
    LV3: {
        title: 'Level 3 — Approval & Penerima Permintaan Perbaikan (GA / Maintenance)',
        badge: 'Hak Akses Level 3 • Komitmen Tanggal, Progress & Reschedule',
        summary: 'Manager GA & Leader Maintenance menerima Permintaan Perbaikan, menetapkan Kesanggupan Tanggal Perbaikan, memperbarui realisasi progress, mencatat spare part & downtime, mengajukan Reschedule, dan mengesahkan BAST Dibuat.',
        rules: [
            'Wajib menetapkan Kesanggupan Tanggal Perbaikan (>= Tanggal Request).',
            'Wajib mengajukan Reschedule sebelum atau saat jatuh tempo jika pekerjaan terkendala.'
        ],
        steps: [
            { title: '1. Terima Permintaan Perbaikan & Tetapkan Kesanggupan', desc: 'Tanda tangani kolom Diterima dan atur Kesanggupan Tanggal Perbaikan.' },
            { title: '2. Update Progress, Spare Part & BAST', desc: 'Perbarui realisasi slider, catat jam perbaikan/downtime, spare part, paraf teknisi, dan sahkan BAST Dibuat.' }
        ],
        chapters: [
            { title: 'Bab 1: Menerima Permintaan Perbaikan & Mengatur Kesanggupan Tanggal', durationSec: 16, scene: 'COMMITMENT_DATE', subtitle: 'Tetapkan Kesanggupan Tanggal Perbaikan secara langsung pada tabel Register Permintaan Perbaikan atau Form Detail.' },
            { title: 'Bab 2: Mengajukan Reschedule & Update BAST', durationSec: 16, scene: 'RESCHEDULE_FLOW', subtitle: 'Kirim pengajuan Reschedule lengkap dengan kategori kendala dan bukti foto kepada Requester.' }
        ]
    },
    LV4: {
        title: 'Level 4 — Admin ISO / Document Control EPINDO',
        badge: 'Hak Akses Level 4 • Full Control, Audit Trail & Ekspor Laporan',
        summary: 'Admin ISO memantau kepatuhan SLA seluruh pabrik melalui Dashboard Keterlambatan, mengelola Master User RBAC, memeriksa Audit Trail permanen, serta mengekspor Excel 5-sheet dan PDF ISO 9001.',
        rules: [
            'Memiliki akses penuh lintas level termasuk manajemen akun user dan simulasi tanggal audit.',
            'Seluruh aktivitas tercatat permanen pada tabel Audit Trail beserta alamat IP.'
        ],
        steps: [
            { title: '1. Monitoring SLA & Grafik Keterlambatan', desc: 'Analisa performa tiap Line Produksi dan aging keterlambatan pada Dashboard Keterlambatan.' },
            { title: '2. Export Excel & PDF ISO 9001', desc: 'Unduh laporan Excel 5-sheet server-side dan PDF resmi A4 Landscape FES-AGA-0-007.' }
        ],
        chapters: [
            { title: 'Bab 1: Analisa Dashboard Keterlambatan & Ekspor Resmi', durationSec: 16, scene: 'DASHBOARD_PDF', subtitle: 'Pantau KPI SLA pabrik, klik batang grafik untuk filter per Line, dan unduh laporan Excel maupun PDF ISO.' }
        ]
    }
};

let vidRole = 'ALL', vidIdx = 0, vidProg = 0, vidPlaying = false, vidSpeed = 1.0, vidTTS = true, vidCC = true, vidFrame = null, vidLastTs = 0;

function selectGuideRole(key) {
    vidRole = key; vidIdx = 0; vidProg = 0; pauseTutorialVideo();
    document.querySelectorAll('.grole-btn').forEach(b => {
        b.classList.remove('border-blue-500', 'bg-blue-600/25', 'text-white');
        b.classList.add('border-slate-700', 'bg-slate-800/70', 'text-slate-300');
    });
    const el = document.getElementById(`grole-${key}`);
    if (el) { el.classList.add('border-blue-500', 'bg-blue-600/25', 'text-white'); el.classList.remove('border-slate-700', 'bg-slate-800/70', 'text-slate-300'); }

    const data = GUIDE_ROLES[key];
    document.getElementById('vid-header-title').textContent = `Video Simulasi: ${data.title}`;
    const lbl = document.getElementById('guide-try-role-label');
    if (lbl) lbl.textContent = `Praktikkan Langsung (${data.title.split('—')[0].trim()})`;

    if (DEMO_USERS_BY_LEVEL[key]) {
        const uid = document.getElementById('guide-practice-user-id');
        const red = document.getElementById('guide-practice-redirect');
        if (uid && DEMO_USERS_BY_LEVEL[key].id) uid.value = DEMO_USERS_BY_LEVEL[key].id;
        if (red) red.value = DEMO_USERS_BY_LEVEL[key].redirect;
    }

    renderPlaylist(); renderManual(); updateHUD(); drawFrame();
    window.refreshIcons();
}

function renderPlaylist() {
    const chs = GUIDE_ROLES[vidRole].chapters;
    document.getElementById('vid-playlist-count').textContent = `${chs.length} Bab`;
    document.getElementById('vid-playlist-container').innerHTML = chs.map((c, i) => `
        <button type="button" onclick="selectChapter(${i}, true)" class="w-full text-left p-3 rounded-xl border transition flex items-start gap-3 ${i === vidIdx ? 'bg-blue-50 border-blue-400' : 'bg-slate-50 hover:bg-slate-100 border-slate-200'}">
            <div class="w-7 h-7 rounded-lg ${i === vidIdx ? 'bg-blue-600 text-white' : 'bg-slate-200 text-slate-700'} font-mono font-extrabold text-xs flex items-center justify-center shrink-0 mt-0.5">${i === vidIdx && vidPlaying ? '▶' : i + 1}</div>
            <div class="min-w-0 flex-1">
                <div class="text-xs font-extrabold ${i === vidIdx ? 'text-blue-900' : 'text-slate-800'} leading-snug">${c.title}</div>
                <div class="text-[11px] text-slate-500 mt-1">${c.subtitle}</div>
            </div>
        </button>
    `).join('');
}

function renderManual() {
    const d = GUIDE_ROLES[vidRole];
    document.getElementById('guide-reading-content').innerHTML = `
        <div class="bg-white rounded-2xl border border-slate-200 shadow-2xs p-5 sm:p-6 space-y-5">
            <div class="border-b border-slate-200 pb-4">
                <span class="px-2.5 py-1 bg-blue-50 text-blue-800 border border-blue-200 rounded-lg text-[11px] font-bold">${d.badge}</span>
                <h3 class="text-base sm:text-lg font-extrabold text-slate-900 mt-2">Panduan Baca Terstruktur (SOP): ${d.title}</h3>
                <p class="text-xs sm:text-sm text-slate-600 mt-1 leading-relaxed">${d.summary}</p>
            </div>
            <div class="bg-amber-50/70 border border-amber-200 rounded-xl p-4 space-y-2">
                <h4 class="text-xs font-extrabold uppercase text-amber-900">Aturan Validasi &amp; Wewenang ISO 9001</h4>
                <ul class="list-disc list-inside text-xs text-amber-950 space-y-1">${d.rules.map(r => `<li>${r}</li>`).join('')}</ul>
            </div>
            <div class="grid grid-cols-1 md:grid-cols-2 gap-3.5">
                ${d.steps.map(s => `<div class="p-4 bg-slate-50 rounded-xl border border-slate-200"><div class="text-xs font-extrabold text-blue-800">${s.title}</div><p class="text-xs text-slate-600 mt-1.5 leading-relaxed">${s.desc}</p></div>`).join('')}
            </div>
        </div>`;
}

function selectChapter(i, auto = false) {
    const chs = GUIDE_ROLES[vidRole].chapters;
    vidIdx = Math.max(0, Math.min(chs.length - 1, i));
    vidProg = 0; renderPlaylist(); updateHUD(); drawFrame();
    if (auto) playTutorialVideo();
}
function toggleTutorialPlay() { vidPlaying ? pauseTutorialVideo() : playTutorialVideo(); }
function playTutorialVideo() {
    vidPlaying = true;
    document.getElementById('vid-center-overlay').classList.add('hidden');
    document.getElementById('vid-play-label').textContent = 'Jeda';
    renderPlaylist();
    if (vidTTS && vidProg < 0.15) speak(GUIDE_ROLES[vidRole].chapters[vidIdx].subtitle);
    vidLastTs = performance.now();
    vidFrame = requestAnimationFrame(tick);
}
function pauseTutorialVideo() {
    vidPlaying = false;
    document.getElementById('vid-center-overlay')?.classList.remove('hidden');
    const lbl = document.getElementById('vid-play-label');
    if (lbl) lbl.textContent = 'Putar';
    if (vidFrame) cancelAnimationFrame(vidFrame);
    if ('speechSynthesis' in window) window.speechSynthesis.cancel();
    renderPlaylist();
}
function prevTutorialChapter() { selectChapter(vidIdx - 1, vidPlaying); }
function nextTutorialChapter() {
    const chs = GUIDE_ROLES[vidRole].chapters;
    if (vidIdx + 1 < chs.length) selectChapter(vidIdx + 1, vidPlaying);
    else { pauseTutorialVideo(); vidProg = 1; updateHUD(); drawFrame(); }
}
function scrubTutorialVideo(val) {
    const chs = GUIDE_ROLES[vidRole].chapters;
    const total = chs.reduce((a, b) => a + b.durationSec, 0);
    const t = (parseFloat(val) / 100) * total;
    let acc = 0;
    for (let i = 0; i < chs.length; i++) {
        if (t <= acc + chs[i].durationSec || i === chs.length - 1) {
            vidIdx = i; vidProg = Math.min(1, Math.max(0, (t - acc) / chs[i].durationSec)); break;
        }
        acc += chs[i].durationSec;
    }
    renderPlaylist(); updateHUD(); drawFrame();
}
function setTutorialSpeed(s) { vidSpeed = parseFloat(s) || 1; }
function toggleTutorialTTS() {
    vidTTS = !vidTTS;
    document.getElementById('vid-tts-label').textContent = vidTTS ? 'Suara Narasi: ON' : 'Suara Narasi: OFF';
    if (!vidTTS && 'speechSynthesis' in window) window.speechSynthesis.cancel();
}
function toggleTutorialCC() { vidCC = !vidCC; document.getElementById('vid-subtitle-box').classList.toggle('hidden', !vidCC); }
function toggleTutorialFullscreen() {
    const w = document.getElementById('vid-player-wrapper');
    if (!document.fullscreenElement) w.requestFullscreen?.().catch(() => {});
    else document.exitFullscreen?.();
}
function speak(txt) {
    if (!('speechSynthesis' in window)) return;
    try { window.speechSynthesis.cancel(); const u = new SpeechSynthesisUtterance(txt); u.lang = 'id-ID'; u.rate = Math.min(1.3, vidSpeed); window.speechSynthesis.speak(u); } catch (e) {}
}
function updateHUD() {
    const chs = GUIDE_ROLES[vidRole].chapters, ch = chs[vidIdx];
    document.getElementById('vid-chapter-badge').textContent = `Bab ${vidIdx + 1} / ${chs.length}`;
    document.getElementById('vid-subtitle-text').textContent = ch.subtitle;
    const total = chs.reduce((a, b) => a + b.durationSec, 0);
    const before = chs.slice(0, vidIdx).reduce((a, b) => a + b.durationSec, 0);
    const cur = before + vidProg * ch.durationSec;
    const fmt = s => `${String(Math.floor(s / 60)).padStart(2, '0')}:${String(Math.floor(s % 60)).padStart(2, '0')}`;
    document.getElementById('vid-time-display').textContent = `${fmt(cur)} / ${fmt(total)}`;
    document.getElementById('vid-scrubber').value = total > 0 ? ((cur / total) * 100).toFixed(1) : 0;
}
function tick(ts) {
    if (!vidPlaying) return;
    const dt = (ts - vidLastTs) / 1000; vidLastTs = ts;
    const chs = GUIDE_ROLES[vidRole].chapters;
    vidProg += (dt * vidSpeed) / chs[vidIdx].durationSec;
    if (vidProg >= 1) {
        if (vidIdx + 1 < chs.length) {
            vidIdx++; vidProg = 0; renderPlaylist();
            if (vidTTS) speak(chs[vidIdx].subtitle);
        } else { vidProg = 1; updateHUD(); drawFrame(); pauseTutorialVideo(); return; }
    }
    updateHUD(); drawFrame(); vidFrame = requestAnimationFrame(tick);
}
function drawFrame() {
    const c = document.getElementById('tutorial-video-canvas');
    if (!c) return;
    const ctx = c.getContext('2d'), w = c.width, h = c.height, ch = GUIDE_ROLES[vidRole].chapters[vidIdx], p = vidProg;
    ctx.fillStyle = '#0F172A'; ctx.fillRect(0, 0, w, h);
    ctx.fillStyle = '#1E293B'; ctx.fillRect(24, 18, w - 48, 44);
    ctx.fillStyle = '#3B82F6'; ctx.fillRect(38, 28, 24, 24);
    ctx.fillStyle = '#FFFFFF'; ctx.font = 'bold 14px Inter, sans-serif';
    ctx.fillText('EPINDO ISO 9001 • Laravel 13 • FES-AGA-0-007', 74, 45);
    ctx.fillStyle = '#F8FAFC'; ctx.fillRect(24, 72, w - 48, h - 140);
    ctx.fillStyle = '#0F172A'; ctx.font = 'bold 18px Inter, sans-serif';
    ctx.fillText(ch.title, 52, 114);

    if (ch.scene === 'RESCHEDULE_FLOW') {
        ctx.fillStyle = '#FFFBEB'; ctx.fillRect(52, 140, 390, 200);
        ctx.fillStyle = '#92400E'; ctx.font = 'bold 14px Inter, sans-serif';
        ctx.fillText('1. Pengajuan Penerima Permintaan Perbaikan (Lv.3)', 70, 172);
        ctx.fillText('Usulan: 22-11-2026 → 06-12-2026 (+14 Hr)', 70, 210);
        ctx.fillStyle = p > 0.5 ? '#ECFDF5' : '#F5F3FF'; ctx.fillRect(500, 140, 400, 200);
        ctx.fillStyle = p > 0.5 ? '#065F46' : '#5B21B6';
        ctx.fillText(p > 0.5 ? '2. ✓ APPROVED oleh Requester (Lv.1)' : '2. ⏳ Menunggu Review Requester...', 520, 172);
    } else if (ch.scene === 'DASHBOARD_PDF') {
        const bars = [{ l: 'PZIR', h: 120, c: '#E11D48' }, { l: 'PZ6', h: 95, c: '#F59E0B' }, { l: 'PHC', h: 145, c: '#10B981' }, { l: 'PEN', h: 160, c: '#10B981' }];
        bars.forEach((b, i) => {
            const bh = b.h * Math.min(1, p * 1.4);
            ctx.fillStyle = b.c; ctx.fillRect(80 + i * 110, 325 - bh, 60, bh);
            ctx.fillStyle = '#1E293B'; ctx.font = 'bold 12px Inter, sans-serif'; ctx.fillText(b.l, 94 + i * 110, 345);
        });
        ctx.fillStyle = '#FFFFFF'; ctx.strokeStyle = '#0F172A'; ctx.strokeRect(540, 145, 355, 195); ctx.fillRect(540, 145, 355, 195);
        ctx.fillStyle = '#0F172A'; ctx.font = 'bold 13px Times New Roman, serif'; ctx.fillText('SURAT PERMINTAAN PERBAIKAN', 605, 178);
        ctx.font = '12px Inter, sans-serif'; ctx.fillText('✓ Export Excel (.xlsx) 5-Sheet Server-Side', 562, 222);
        ctx.fillText('✓ PDF A4 Landscape DomPDF Resmi ISO 9001', 562, 252);
    } else {
        const steps = ['Lv.1 Diminta', 'Lv.2 Diperiksa', 'Lv.3 Diterima & SLA', 'Progress & BAST'];
        const active = Math.min(3, Math.floor(p * 4));
        steps.forEach((s, i) => {
            ctx.fillStyle = i <= active ? '#2563EB' : '#E2E8F0';
            ctx.fillRect(52 + i * 215, 165, 195, 110);
            ctx.fillStyle = i <= active ? '#FFFFFF' : '#334155';
            ctx.font = 'bold 14px Inter, sans-serif';
            ctx.fillText(s, 72 + i * 215, 225);
        });
    }
}

document.addEventListener('DOMContentLoaded', () => selectGuideRole('ALL'));
</script>
@endpush
