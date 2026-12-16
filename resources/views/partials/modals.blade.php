@php
    $activeUser = auth()->user();
@endphp

{{-- DIGITAL SIGNATURE MODAL --}}
<div id="signature-modal" class="fixed inset-0 bg-slate-900/70 backdrop-blur-xs z-50 hidden items-center justify-center p-4 no-print">
    <div class="bg-white rounded-2xl max-w-lg w-full p-6 shadow-2xl border border-slate-200">
        <div class="flex items-center justify-between border-b border-slate-200 pb-3 mb-4">
            <div>
                <span class="text-[11px] font-mono font-bold uppercase text-blue-600">Otorisasi Digital ISO 9001</span>
                <h3 id="sig-modal-title" class="text-base font-bold text-slate-900">Tanda Tangan Digital</h3>
            </div>
            <button type="button" onclick="closeSignatureModal()" class="w-8 h-8 rounded-lg bg-slate-100 hover:bg-slate-200 text-slate-600 flex items-center justify-center">
                <i data-lucide="x" class="w-4 h-4"></i>
            </button>
        </div>

        <div class="bg-slate-50 p-3 rounded-xl border border-slate-200 mb-3 text-xs space-y-1">
            <div>Penandatangan: <b id="sig-signer-name" class="text-slate-900">{{ $activeUser->name }}</b></div>
            <div>Jabatan / Level: <b class="text-blue-700">{{ $activeUser->level?->label() ?? '-' }}</b></div>
            <div>Waktu Sistem: <span class="font-mono text-slate-600">{{ now()->format('d-m-Y H:i') }} WIB</span></div>
        </div>

        <div class="mb-2 flex items-center justify-between">
            <span class="text-xs font-semibold text-slate-700">Goreskan Tanda Tangan / Paraf:</span>
            <div class="flex gap-1.5">
                <button type="button" onclick="applyPresetSignature()" class="px-2.5 py-1 bg-blue-50 hover:bg-blue-100 text-blue-700 border border-blue-200 rounded-lg text-xs font-semibold flex items-center gap-1">
                    <i data-lucide="sparkles" class="w-3.5 h-3.5"></i> Paraf Otomatis
                </button>
                <button type="button" onclick="clearSignatureCanvas()" class="px-2.5 py-1 bg-slate-100 hover:bg-slate-200 text-slate-700 rounded-lg text-xs font-semibold">
                    Hapus
                </button>
            </div>
        </div>

        <div class="border-2 border-dashed border-slate-300 rounded-xl overflow-hidden bg-white mb-4">
            <canvas id="sig-canvas" width="450" height="145" class="sig-canvas w-full h-[145px] block"></canvas>
        </div>

        <div class="flex justify-end gap-2.5">
            <button type="button" onclick="closeSignatureModal()" class="px-4 py-2 rounded-xl text-xs font-semibold text-slate-700 bg-slate-100 hover:bg-slate-200">Batal</button>
            <button type="button" onclick="confirmSignature()" class="px-5 py-2 rounded-xl text-xs font-bold text-white bg-emerald-600 hover:bg-emerald-700 shadow flex items-center gap-1.5">
                <i data-lucide="check-circle-2" class="w-4 h-4"></i> Sahkan &amp; Bubuhkan TTD
            </button>
        </div>
    </div>
</div>

{{-- MODAL 1: PENGAJUAN RESCHEDULE (LEVEL 3 / LEVEL 4) --}}
<div id="reschedule-request-modal" class="fixed inset-0 bg-slate-900/70 backdrop-blur-xs z-50 hidden items-center justify-center p-4 overflow-y-auto no-print">
    <div class="bg-white rounded-2xl max-w-xl w-full p-6 shadow-2xl border border-slate-200 my-auto">
        <div class="flex items-center justify-between border-b border-slate-200 pb-3 mb-4">
            <div>
                <span class="text-[11px] font-mono font-bold uppercase text-amber-600">Pengajuan Perubahan Jadwal (Penerima SPK)</span>
                <h3 class="text-base font-extrabold text-slate-900">Ajukan Reschedule Tanggal Perbaikan</h3>
            </div>
            <button type="button" onclick="closeRescheduleRequestModal()" class="w-8 h-8 rounded-lg bg-slate-100 hover:bg-slate-200 text-slate-600 flex items-center justify-center">
                <i data-lucide="x" class="w-4 h-4"></i>
            </button>
        </div>

        <form id="reschedule-request-form" method="POST" action="" enctype="multipart/form-data" class="space-y-4">
            @csrf

            <div class="bg-slate-50 p-3.5 rounded-xl border border-slate-200 text-xs space-y-1.5">
                <div class="flex justify-between">
                    <span class="text-slate-500">Nomor SPK / SPP:</span>
                    <span id="rs-req-nomor" class="font-mono font-bold text-blue-700">-</span>
                </div>
                <div class="flex justify-between">
                    <span class="text-slate-500">Line Pemohon (Requester):</span>
                    <span id="rs-req-requester" class="font-bold text-slate-800">-</span>
                </div>
                <div class="flex justify-between">
                    <span class="text-slate-500">Tanggal Request Awal:</span>
                    <span id="rs-req-tgl-request" class="font-semibold text-slate-700">-</span>
                </div>
                <div class="flex justify-between">
                    <span class="text-slate-500">Kesanggupan Tanggal Saat Ini:</span>
                    <span id="rs-req-tgl-current" class="font-bold text-rose-700">-</span>
                </div>
                <div class="flex justify-between">
                    <span class="text-slate-500">Progress Pengerjaan Saat Ini:</span>
                    <span id="rs-req-progress" class="font-mono font-bold text-slate-900">0%</span>
                </div>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3.5">
                <div>
                    <label class="block text-xs font-bold text-slate-700 mb-1">Tanggal Kesanggupan Baru (Usulan) *</label>
                    <input type="date" id="rs-req-new-date" name="new_date" required onchange="updateRescheduleDiffPreview()" class="w-full px-3 py-2 bg-white border border-slate-300 rounded-xl text-xs font-bold text-blue-700">
                    <p id="rs-req-diff-hint" class="text-[11px] text-slate-500 mt-1">Pilih tanggal baru di atas tanggal target saat ini.</p>
                </div>
                <div>
                    <label class="block text-xs font-bold text-slate-700 mb-1">Kategori Kendala *</label>
                    <select name="category" required class="w-full px-3 py-2 bg-white border border-slate-300 rounded-xl text-xs font-semibold">
                        <option value="Keterlambatan Spare Part">Keterlambatan Spare Part</option>
                        <option value="Kerusakan Lebih Parah dari Estimasi">Kerusakan Lebih Parah dari Estimasi</option>
                        <option value="Antrian Produksi / Line Belum Stop">Antrian Produksi / Line Belum Stop</option>
                        <option value="Kekurangan Tenaga Teknis">Kekurangan Tenaga Teknis</option>
                        <option value="Lainnya">Lainnya</option>
                    </select>
                </div>
            </div>

            <div>
                <label class="block text-xs font-bold text-slate-700 mb-1">Alasan Detail Kendala &amp; Rencana Mitigasi *</label>
                <textarea id="rs-req-reason" name="reason" rows="3" required minlength="10" placeholder="Jelaskan kendala teknis/material dan rencana penyelesaian agar disetujui Requester..." class="w-full px-3 py-2 bg-white border border-slate-300 rounded-xl text-xs"></textarea>
            </div>

            <div>
                <label class="block text-xs font-bold text-slate-700 mb-1">Upload Bukti Foto Kendala (Opsional, maks 5MB)</label>
                <input type="file" name="evidence_photo" accept="image/*" class="block w-full text-xs text-slate-600 file:mr-3 file:py-1.5 file:px-3 file:rounded-lg file:border-0 file:text-xs file:font-bold file:bg-slate-200 file:text-slate-800 cursor-pointer">
            </div>

            <div class="flex justify-end gap-2.5 pt-3 border-t border-slate-200">
                <button type="button" onclick="closeRescheduleRequestModal()" class="px-4 py-2 rounded-xl text-xs font-semibold text-slate-700 bg-slate-100 hover:bg-slate-200">Batal</button>
                <button type="submit" class="px-5 py-2 rounded-xl text-xs font-bold text-white bg-amber-600 hover:bg-amber-700 shadow flex items-center gap-1.5">
                    <i data-lucide="send" class="w-3.5 h-3.5"></i> Kirim Pengajuan ke Requester
                </button>
            </div>
        </form>
    </div>
</div>

{{-- MODAL 2: APPROVAL RESCHEDULE (LEVEL 1 REQUESTER / LEVEL 4 ADMIN ISO) --}}
<div id="reschedule-approval-modal" class="fixed inset-0 bg-slate-900/70 backdrop-blur-xs z-50 hidden items-center justify-center p-4 overflow-y-auto no-print">
    <div class="bg-white rounded-2xl max-w-xl w-full p-6 shadow-2xl border border-slate-200 my-auto">
        <div class="flex items-center justify-between border-b border-slate-200 pb-3 mb-4">
            <div>
                <span class="text-[11px] font-mono font-bold uppercase text-purple-600">Persetujuan Perubahan Jadwal (Requester)</span>
                <h3 class="text-base font-extrabold text-slate-900">Approval Pengajuan Reschedule SPK</h3>
            </div>
            <button type="button" onclick="closeRescheduleApprovalModal()" class="w-8 h-8 rounded-lg bg-slate-100 hover:bg-slate-200 text-slate-600 flex items-center justify-center">
                <i data-lucide="x" class="w-4 h-4"></i>
            </button>
        </div>

        <form id="reschedule-approval-form" method="POST" action="" class="space-y-4">
            @csrf
            <input type="hidden" name="decision" id="rs-app-decision-input">

            <div class="bg-purple-50/70 border border-purple-200 rounded-xl p-3.5 text-xs space-y-2">
                <div class="flex justify-between items-center">
                    <span class="font-mono font-bold text-blue-800 text-sm" id="rs-app-nomor">-</span>
                    <span class="px-2 py-0.5 bg-purple-600 text-white rounded font-bold text-[10px]" id="rs-app-category">-</span>
                </div>
                <div class="text-slate-700" id="rs-app-job">-</div>
                <div class="text-[11px] text-slate-500">Diajukan oleh: <b id="rs-app-proposed-by">-</b> pada <span id="rs-app-proposed-at">-</span></div>
            </div>

            <div class="grid grid-cols-3 gap-2 items-center bg-slate-50 p-3.5 rounded-xl border border-slate-200 text-center">
                <div>
                    <div class="text-[10px] font-bold uppercase text-slate-500">Kesanggupan Lama</div>
                    <div id="rs-app-old-date" class="text-sm font-extrabold text-rose-700 font-mono mt-0.5">-</div>
                </div>
                <div class="flex flex-col items-center">
                    <span id="rs-app-days-added" class="px-2 py-0.5 bg-amber-100 text-amber-800 rounded-full text-[10px] font-extrabold">+0 Hari</span>
                    <i data-lucide="arrow-right" class="w-4 h-4 text-slate-400 mt-1"></i>
                </div>
                <div>
                    <div class="text-[10px] font-bold uppercase text-slate-500">Usulan Tanggal Baru</div>
                    <div id="rs-app-new-date" class="text-sm font-extrabold text-emerald-700 font-mono mt-0.5">-</div>
                </div>
            </div>

            <div>
                <div class="text-xs font-bold text-slate-700 mb-1">Alasan Kendala &amp; Mitigasi Penerima SPK:</div>
                <div id="rs-app-reason" class="p-3 bg-slate-50 border border-slate-200 rounded-xl text-xs text-slate-700 leading-relaxed">-</div>
            </div>

            <div id="rs-app-photo-box" class="hidden">
                <div class="text-xs font-bold text-slate-700 mb-1">Lampiran Foto Kendala:</div>
                <img id="rs-app-photo-img" src="" onclick="openLightboxSingle(this.src, 'Bukti Foto Kendala Reschedule')" class="max-h-36 rounded-xl border border-slate-300 cursor-zoom-in">
            </div>

            <div id="rs-app-readonly-msg" class="hidden p-3 bg-amber-50 border border-amber-200 rounded-xl text-xs text-amber-800 font-semibold">
                Mode Baca Saja: Hanya Requester pembuat SPK terkait atau Admin ISO (Level 4) yang berwenang memutuskan pengajuan ini.
            </div>

            <div id="rs-app-decision-buttons" class="space-y-4">
                <div>
                    <label class="block text-xs font-bold text-slate-700 mb-1">Catatan Keputusan Requester *</label>
                    <input type="text" id="rs-app-note" name="decision_note" placeholder="Contoh: Disetujui, pastikan tidak mengganggu jadwal produksi shift 1..." class="w-full px-3 py-2 bg-white border border-slate-300 rounded-xl text-xs">
                </div>

                <div class="flex flex-wrap justify-end gap-2.5 pt-3 border-t border-slate-200">
                    <button type="button" onclick="closeRescheduleApprovalModal()" class="px-4 py-2 rounded-xl text-xs font-semibold text-slate-700 bg-slate-100 hover:bg-slate-200">Tutup</button>
                    <button type="button" onclick="submitRescheduleDecision('Rejected')" class="px-4 py-2 rounded-xl text-xs font-bold text-white bg-rose-600 hover:bg-rose-700 flex items-center gap-1.5">
                        <i data-lucide="x-circle" class="w-3.5 h-3.5"></i> Tolak Reschedule
                    </button>
                    <button type="button" onclick="submitRescheduleDecision('Approved')" class="px-5 py-2 rounded-xl text-xs font-bold text-white bg-emerald-600 hover:bg-emerald-700 shadow flex items-center gap-1.5">
                        <i data-lucide="check-circle-2" class="w-3.5 h-3.5"></i> Setujui Reschedule (Approve)
                    </button>
                </div>
            </div>
        </form>
    </div>
</div>

{{-- FULL-SCREEN LIGHTBOX VIEWER --}}
<div id="lightbox-modal" class="fixed inset-0 w-screen h-screen bg-slate-950/95 z-50 hidden flex-col select-none no-print">
    <div class="flex flex-wrap items-center justify-between gap-3 px-4 sm:px-6 py-3 bg-slate-900/90 border-b border-slate-800 text-white z-10">
        <div class="flex items-center gap-3 min-w-0">
            <span id="lb-counter" class="px-2.5 py-1 bg-blue-600 rounded-lg font-mono text-xs font-bold shrink-0">1 / 1</span>
            <div class="truncate">
                <h4 id="lb-caption" class="text-sm font-bold truncate">Dokumentasi Gambar</h4>
                <p class="text-[11px] text-slate-400 truncate">Gunakan scroll / tombol zoom &amp; geser gambar</p>
            </div>
        </div>
        <div class="flex items-center gap-1.5 sm:gap-2 flex-wrap">
            <button type="button" onclick="lbZoom(-0.25)" class="px-3 py-2 bg-slate-800 hover:bg-slate-700 rounded-xl text-xs font-semibold"><i data-lucide="zoom-out" class="w-4 h-4"></i></button>
            <span id="lb-zoom-label" class="px-2.5 py-1.5 bg-slate-800 rounded-lg font-mono text-xs font-bold min-w-[54px] text-center">100%</span>
            <button type="button" onclick="lbZoom(0.25)" class="px-3 py-2 bg-slate-800 hover:bg-slate-700 rounded-xl text-xs font-semibold"><i data-lucide="zoom-in" class="w-4 h-4"></i></button>
            <button type="button" onclick="lbResetView()" class="px-3 py-2 bg-slate-800 hover:bg-slate-700 rounded-xl text-xs font-semibold">Reset</button>
            <button type="button" onclick="lbRotate(-90)" class="px-3 py-2 bg-slate-800 hover:bg-slate-700 rounded-xl text-xs font-semibold"><i data-lucide="rotate-ccw" class="w-4 h-4"></i></button>
            <button type="button" onclick="lbRotate(90)" class="px-3 py-2 bg-slate-800 hover:bg-slate-700 rounded-xl text-xs font-semibold"><i data-lucide="rotate-cw" class="w-4 h-4"></i></button>
            <button type="button" onclick="lbDownloadCurrent()" class="px-3.5 py-2 bg-emerald-600 hover:bg-emerald-700 rounded-xl text-xs font-bold flex items-center gap-1.5"><i data-lucide="download" class="w-4 h-4"></i><span class="hidden sm:inline">Unduh</span></button>
            <button type="button" onclick="closeLightbox()" class="px-3.5 py-2 bg-rose-600 hover:bg-rose-700 rounded-xl text-xs font-bold flex items-center gap-1.5"><i data-lucide="x" class="w-4 h-4"></i><span class="hidden sm:inline">Tutup</span></button>
        </div>
    </div>

    <div id="lb-viewport" class="flex-1 relative overflow-hidden flex items-center justify-center cursor-grab active:cursor-grabbing">
        <img id="lb-image" src="" alt="Full View" draggable="false" class="max-w-[92vw] max-h-[82vh] object-contain transition-transform duration-100 select-none shadow-2xl">
        <button type="button" onclick="lbNavigate(-1)" id="lb-prev-btn" class="absolute left-3 sm:left-6 top-1/2 -translate-y-1/2 w-11 h-11 rounded-full bg-slate-800/80 hover:bg-blue-600 text-white border border-slate-600 flex items-center justify-center shadow-lg transition">
            <i data-lucide="chevron-left" class="w-5 h-5"></i>
        </button>
        <button type="button" onclick="lbNavigate(1)" id="lb-next-btn" class="absolute right-3 sm:right-6 top-1/2 -translate-y-1/2 w-11 h-11 rounded-full bg-slate-800/80 hover:bg-blue-600 text-white border border-slate-600 flex items-center justify-center shadow-lg transition">
            <i data-lucide="chevron-right" class="w-5 h-5"></i>
        </button>
    </div>
</div>
