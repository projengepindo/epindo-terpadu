import Chart from 'chart.js/auto';
import Echo from 'laravel-echo';
import Pusher from 'pusher-js';

window.Chart = Chart;
window.Pusher = Pusher;

// Render ulang ikon Lucide setelah konten dinamis (toast/modal) ditambahkan.
// Dimuat terpisah agar bundle utama tetap ringan.
window.refreshIcons = async () => {
    const { createIcons, icons } = await import('lucide');
    createIcons({ icons });
};

// =========================================================================
// LARAVEL ECHO + REVERB — Sinkronisasi ERP Real-Time
// =========================================================================
window.Echo = new Echo({
    broadcaster: 'reverb',
    key: import.meta.env.VITE_REVERB_APP_KEY ?? 'epindo-erp',
    wsHost: import.meta.env.VITE_REVERB_HOST ?? '127.0.0.1',
    wsPort: import.meta.env.VITE_REVERB_PORT ?? 8080,
    wssPort: import.meta.env.VITE_REVERB_PORT ?? 8080,
    scheme: import.meta.env.VITE_REVERB_SCHEME ?? 'http',
    forceTLS: (import.meta.env.VITE_REVERB_SCHEME ?? 'http') === 'https',
    enabledTransports: ['ws', 'wss'],
    enabled: true,
    authEndpoint: '/broadcasting/auth',
    auth: {
        headers: {
            'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content ?? '',
        },
    },
});

const escapeHtml = (value) => String(value ?? '').replace(/[&<>"']/g, (char) => ({
    '&': '&amp;',
    '<': '&lt;',
    '>': '&gt;',
    '"': '&quot;',
    "'": '&#39;',
}[char]));

// Toast kecil di kanan bawah: muncul setiap ada data yang berubah.
window.showRealtimeChangeToast = (data) => {
    let host = document.getElementById('erp-realtime-toasts');

    if (!host) {
        host = document.createElement('div');
        host.id = 'erp-realtime-toasts';
        host.className = 'pointer-events-none fixed bottom-4 right-4 z-[100] flex w-[min(92vw,22rem)] flex-col gap-2';
        document.body.appendChild(host);
    }

    const action = escapeHtml(data.action_label || data.action || 'diperbarui');
    const label = escapeHtml(data.label || 'Data');
    const title = data.title ? `: ${escapeHtml(data.title)}` : '';
    const actor = escapeHtml(data.actor || 'Sistem');
    const ts = new Date(data.changed_at || Date.now()).toLocaleTimeString('id-ID', {
        hour: '2-digit', minute: '2-digit',
    });

    const toast = document.createElement('div');
    toast.className = 'pointer-events-auto translate-y-2 rounded-xl border border-slate-200 bg-white p-3 text-xs text-slate-700 opacity-0 shadow-lg transition duration-200';
    toast.innerHTML = `
        <div class="flex items-start gap-2">
            <span class="mt-0.5 flex h-6 w-6 shrink-0 items-center justify-center rounded-full bg-emerald-50 text-emerald-600">
                <i data-lucide="radio" class="h-3.5 w-3.5"></i>
            </span>
            <div class="min-w-0 flex-1">
                <p class="font-semibold text-slate-800">${label} ${action}${title}</p>
                <p class="mt-0.5 text-[11px] text-slate-400">oleh ${actor} &middot; ${ts} WIB</p>
            </div>
            <button type="button" class="text-slate-300 hover:text-slate-500" aria-label="Tutup">
                <i data-lucide="x" class="h-3.5 w-3.5"></i>
            </button>
        </div>`;
    toast.querySelector('button')?.addEventListener('click', () => toast.remove());
    host.prepend(toast);
    requestAnimationFrame(() => toast.classList.remove('translate-y-2', 'opacity-0'));
    window.refreshIcons?.();

    setTimeout(() => {
        toast.classList.add('translate-y-2', 'opacity-0');
        setTimeout(() => toast.remove(), 250);
    }, 6000);

    while (host.children.length > 4) {
        host.lastElementChild.remove();
    }
};

// Muat ulang halaman yang menandai dirinya dengan [data-realtime-reload]
// setelah ada perubahan data (dengan jeda agar tidak reload beruntun).
let realtimeReloadTimer = null;
window.refreshRealtimePage = () => {
    if (!document.querySelector('[data-realtime-reload]')) {
        return;
    }

    clearTimeout(realtimeReloadTimer);
    realtimeReloadTimer = setTimeout(() => window.location.reload(), 1500);
};

// Linger badge: tampilkan status sinkron terakhir di halaman yang mendukung.
window.showErpSyncBadge = (data) => {
    const el = document.getElementById('erp-sync-badge');
    const msg = document.getElementById('erp-sync-msg');
    const ts = new Date(data.synced_at).toLocaleString('id-ID', {
        dateStyle: 'short', timeStyle: 'short',
    });

    if (el) {
        el.classList.remove('hidden');
        el.classList.add('flex', 'items-center', 'gap-2', 'bg-blue-50', 'border', 'border-blue-200',
            'text-blue-800', 'text-xs', 'px-3', 'py-1.5', 'rounded-lg');
    }
    if (msg) {
        const updated = data.updated ?? 0;
        const failed = data.failed ?? 0;
        const status = failed > 0 ? 'selesai dengan peringatan' : 'berhasil';
        msg.innerHTML = `Sinkron ERP <b>${data.period ?? '-'}</b> ${status}: ` +
            `<b>${updated}</b> data diperbarui ${failed > 0 ? `(<b>${failed}</b> gagal)` : ''} ` +
            `pada <b>${ts}</b>.`;
    }
};

// Auto-sinkron saat tombol "Sinkron Sekarang" ditekan (jika ada di halaman).
window.syncErpNow = async (periodId = null) => {
    const btn = document.getElementById('erp-sync-btn');
    const original = btn ? btn.innerHTML : '';
    if (btn) {
        btn.disabled = true;
        btn.innerHTML = '<span class="flex items-center gap-1"><i data-lucide="loader-2" class="w-4 h-4 animate-spin"></i> Sinkronisasi...</span>';
        window.refreshIcons?.();
    }

    try {
        const url = periodId
            ? `/api/v1/erp/sync-now?period_id=${encodeURIComponent(periodId)}`
            : '/api/v1/erp/sync-now';
        const res = await fetch(url, {
            method: 'POST',
            headers: {
                'Accept': 'application/json',
                'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content ?? '',
            },
        });
        const json = await res.json();
        if (!json.ok) {
            alert('Sinkronisasi gagal: ' + (json.message ?? 'terjadi kesalahan'));
        }
    } catch (e) {
        alert('Sinkronisasi gagal: ' + e.message);
    } finally {
        if (btn) {
            btn.disabled = false;
            btn.innerHTML = original;
            window.refreshIcons?.();
        }
    }
};

// Dengarkan event ERP secara real-time melalui WebSocket.
const erpChannel = window.Echo.channel('erp.sync');

// Hasil sinkronisasi periodik/manual.
erpChannel.listen('.erp.data-synced', (data) => {
    window.showErpSyncBadge(data);

    const refreshEvent = new CustomEvent('erp:synced', { detail: data });
    window.dispatchEvent(refreshEvent);
    window.refreshRealtimePage();
});

// Perubahan data lokal (simpan/ubah/hapus) — dikirim langsung oleh observer model.
erpChannel.listen('.erp.data-changed', (data) => {
    window.showRealtimeChangeToast(data);

    const changedEvent = new CustomEvent('erp:changed', { detail: data });
    window.dispatchEvent(changedEvent);
    window.refreshRealtimePage();
});

// =========================================================================
// GLOBAL SIGNATURE PAD MODAL
// =========================================================================
let sigCallback = null;
let sigDrawing = false;
let sigHasStroke = false;
let sigCanvasInit = false;

function ensureSigCanvas() {
    const c = document.getElementById('sig-canvas');
    if (!c || sigCanvasInit) return c;
    sigCanvasInit = true;
    const ctx = c.getContext('2d');
    ctx.lineCap = 'round';
    ctx.lineJoin = 'round';
    ctx.strokeStyle = '#0F172A';
    ctx.lineWidth = 2.4;

    const getPos = (e) => {
        const r = c.getBoundingClientRect();
        const cx = e.touches ? e.touches[0].clientX : e.clientX;
        const cy = e.touches ? e.touches[0].clientY : e.clientY;
        return {
            x: (cx - r.left) * (c.width / r.width),
            y: (cy - r.top) * (c.height / r.height),
        };
    };

    const down = (e) => {
        e.preventDefault();
        sigDrawing = true;
        sigHasStroke = true;
        const { x, y } = getPos(e);
        ctx.beginPath();
        ctx.moveTo(x, y);
    };
    const move = (e) => {
        if (!sigDrawing) return;
        e.preventDefault();
        const { x, y } = getPos(e);
        ctx.lineTo(x, y);
        ctx.stroke();
    };
    const up = () => { sigDrawing = false; };

    c.addEventListener('mousedown', down);
    c.addEventListener('mousemove', move);
    window.addEventListener('mouseup', up);
    c.addEventListener('touchstart', down, { passive: false });
    c.addEventListener('touchmove', move, { passive: false });
    c.addEventListener('touchend', up);
    return c;
}

window.clearSignatureCanvas = () => {
    const c = document.getElementById('sig-canvas');
    if (!c) return;
    c.getContext('2d').clearRect(0, 0, c.width, c.height);
    sigHasStroke = false;
};

window.applyPresetSignature = () => {
    const c = ensureSigCanvas();
    if (!c) return;
    window.clearSignatureCanvas();
    const ctx = c.getContext('2d');
    const signerName = document.getElementById('sig-signer-name')?.textContent || 'EPINDO';
    ctx.strokeStyle = '#0F172A';
    ctx.lineWidth = 2.4;
    ctx.beginPath();
    ctx.moveTo(95, 92);
    ctx.bezierCurveTo(125, 34, 155, 108, 195, 62);
    ctx.bezierCurveTo(222, 28, 250, 98, 288, 66);
    ctx.quadraticCurveTo(328, 45, 365, 76);
    ctx.stroke();
    ctx.font = 'italic bold 16px Times New Roman, serif';
    ctx.fillStyle = '#1E293B';
    ctx.fillText(signerName, 140, 122);
    sigHasStroke = true;
};

window.openSignatureModal = (title, callback) => {
    ensureSigCanvas();
    sigCallback = callback;
    const titleEl = document.getElementById('sig-modal-title');
    if (titleEl) titleEl.textContent = title;
    window.clearSignatureCanvas();
    const modal = document.getElementById('signature-modal');
    if (modal) {
        modal.classList.remove('hidden');
        modal.classList.add('flex');
    }
    window.refreshIcons();
};

window.closeSignatureModal = () => {
    const modal = document.getElementById('signature-modal');
    if (modal) {
        modal.classList.add('hidden');
        modal.classList.remove('flex');
    }
    sigCallback = null;
};

window.confirmSignature = () => {
    const c = document.getElementById('sig-canvas');
    if (!c) return;
    if (!sigHasStroke) {
        alert('Silakan goreskan tanda tangan atau klik Paraf Otomatis terlebih dahulu.');
        return;
    }
    const dataUrl = c.toDataURL('image/png');
    const cb = sigCallback;
    window.closeSignatureModal();
    if (typeof cb === 'function') cb(dataUrl);
};

// =========================================================================
// FULL-SCREEN LIGHTBOX VIEWER
// =========================================================================
let lbItems = [];
let lbIndex = 0;
let lbScale = 1;
let lbRotateDeg = 0;
let lbPanX = 0;
let lbPanY = 0;
let lbDragging = false;
let lbDragX = 0;
let lbDragY = 0;

function applyLbTransform() {
    const img = document.getElementById('lb-image');
    if (!img) return;
    img.style.transform = `translate(${lbPanX}px, ${lbPanY}px) scale(${lbScale}) rotate(${lbRotateDeg}deg)`;
    const lbl = document.getElementById('lb-zoom-label');
    if (lbl) lbl.textContent = `${Math.round(lbScale * 100)}%`;
}

function renderLb() {
    const item = lbItems[lbIndex];
    if (!item) return;
    document.getElementById('lb-image').src = item.src;
    document.getElementById('lb-caption').textContent = item.caption || 'Dokumentasi Gambar';
    document.getElementById('lb-counter').textContent = `${lbIndex + 1} / ${lbItems.length}`;
    document.getElementById('lb-prev-btn')?.classList.toggle('hidden', lbItems.length <= 1);
    document.getElementById('lb-next-btn')?.classList.toggle('hidden', lbItems.length <= 1);
    applyLbTransform();
}

window.lbResetView = () => {
    lbScale = 1; lbRotateDeg = 0; lbPanX = 0; lbPanY = 0;
    applyLbTransform();
};
window.lbZoom = (d) => { lbScale = Math.min(4, Math.max(0.4, lbScale + d)); applyLbTransform(); };
window.lbRotate = (deg) => { lbRotateDeg = (lbRotateDeg + deg) % 360; applyLbTransform(); };
window.lbNavigate = (dir) => {
    if (!lbItems.length) return;
    lbIndex = (lbIndex + dir + lbItems.length) % lbItems.length;
    window.lbResetView();
    renderLb();
};
window.lbDownloadCurrent = () => {
    const item = lbItems[lbIndex];
    if (!item) return;
    const a = document.createElement('a');
    a.href = item.src;
    a.download = `EPINDO_Dokumentasi_${lbIndex + 1}.png`;
    a.click();
};
window.openLightbox = (items, idx = 0) => {
    if (!items || !items.length) return;
    lbItems = items;
    lbIndex = idx;
    window.lbResetView();
    renderLb();
    const m = document.getElementById('lightbox-modal');
    if (m) { m.classList.remove('hidden'); m.classList.add('flex'); }
    window.refreshIcons();
};
window.openLightboxSingle = (src, caption = 'Dokumentasi Gambar') => window.openLightbox([{ src, caption }], 0);
window.closeLightbox = () => {
    const m = document.getElementById('lightbox-modal');
    if (m) { m.classList.add('hidden'); m.classList.remove('flex'); }
};

// =========================================================================
// RESCHEDULE MODALS (GLOBAL HELPERS)
// =========================================================================
window.openRescheduleRequestModal = (data) => {
    const form = document.getElementById('reschedule-request-form');
    if (!form) return;
    form.action = data.actionUrl;
    document.getElementById('rs-req-nomor').textContent = data.nomor;
    document.getElementById('rs-req-requester').textContent = data.requester;
    document.getElementById('rs-req-tgl-request').textContent = data.tanggalRequest;
    document.getElementById('rs-req-tgl-current').textContent = data.currentTargetLabel;
    document.getElementById('rs-req-progress').textContent = `${data.progress}%`;
    const dateInput = document.getElementById('rs-req-new-date');
    dateInput.min = data.minNewDate;
    dateInput.value = data.suggestedDate;
    dateInput.dataset.currentIso = data.currentTargetIso;
    document.getElementById('rs-req-reason').value = '';
    window.updateRescheduleDiffPreview();

    const m = document.getElementById('reschedule-request-modal');
    m.classList.remove('hidden');
    m.classList.add('flex');
    window.refreshIcons();
};

window.closeRescheduleRequestModal = () => {
    const m = document.getElementById('reschedule-request-modal');
    if (m) { m.classList.add('hidden'); m.classList.remove('flex'); }
};

window.updateRescheduleDiffPreview = () => {
    const input = document.getElementById('rs-req-new-date');
    const hint = document.getElementById('rs-req-diff-hint');
    if (!input || !hint || !input.value || !input.dataset.currentIso) return;
    const d1 = new Date(`${input.dataset.currentIso}T00:00:00`);
    const d2 = new Date(`${input.value}T00:00:00`);
    const diff = Math.round((d2 - d1) / (1000 * 60 * 60 * 24));
    if (diff > 0) {
        hint.textContent = `Perpanjangan waktu +${diff} hari kalender dari target saat ini.`;
        hint.className = 'text-[11px] text-amber-700 font-bold mt-1';
    } else {
        hint.textContent = 'Peringatan: Tanggal baru harus lebih lambat dari target saat ini.';
        hint.className = 'text-[11px] text-rose-600 font-bold mt-1';
    }
};

window.openRescheduleApprovalModal = (data) => {
    const form = document.getElementById('reschedule-approval-form');
    if (!form) return;
    form.action = data.actionUrl;
    document.getElementById('rs-app-nomor').textContent = `${data.nomor} — Line ${data.line}`;
    document.getElementById('rs-app-category').textContent = data.category;
    document.getElementById('rs-app-job').textContent = data.jobTitle;
    document.getElementById('rs-app-proposed-by').textContent = data.proposedBy;
    document.getElementById('rs-app-proposed-at').textContent = data.proposedAt;
    document.getElementById('rs-app-old-date').textContent = data.oldDate;
    document.getElementById('rs-app-new-date').textContent = data.newDate;
    document.getElementById('rs-app-days-added').textContent = `+${data.daysAdded} Hari`;
    document.getElementById('rs-app-reason').textContent = data.reason;
    document.getElementById('rs-app-note').value = '';

    const photoBox = document.getElementById('rs-app-photo-box');
    const photoImg = document.getElementById('rs-app-photo-img');
    if (data.evidenceUrl) {
        photoBox.classList.remove('hidden');
        photoImg.src = data.evidenceUrl;
    } else {
        photoBox.classList.add('hidden');
    }

    const actions = document.getElementById('rs-app-decision-buttons');
    const readonlyMsg = document.getElementById('rs-app-readonly-msg');
    if (data.canDecide) {
        actions.classList.remove('hidden');
        readonlyMsg.classList.add('hidden');
    } else {
        actions.classList.add('hidden');
        readonlyMsg.classList.remove('hidden');
    }

    const m = document.getElementById('reschedule-approval-modal');
    m.classList.remove('hidden');
    m.classList.add('flex');
    window.refreshIcons();
};

window.closeRescheduleApprovalModal = () => {
    const m = document.getElementById('reschedule-approval-modal');
    if (m) { m.classList.add('hidden'); m.classList.remove('flex'); }
};

window.submitRescheduleDecision = (decision) => {
    const note = document.getElementById('rs-app-note')?.value.trim();
    if (!note || note.length < 5) {
        alert('Harap isi catatan keputusan Requester minimal 5 karakter.');
        return;
    }
    document.getElementById('rs-app-decision-input').value = decision;
    document.getElementById('reschedule-approval-form').submit();
};

window.toggleNotifDropdown = () => {
    document.getElementById('notif-dropdown')?.classList.toggle('hidden');
};

// Bootstrap events
document.addEventListener('DOMContentLoaded', () => {
    window.refreshIcons();

    const vp = document.getElementById('lb-viewport');
    if (vp) {
        vp.addEventListener('wheel', (e) => {
            e.preventDefault();
            window.lbZoom(e.deltaY < 0 ? 0.15 : -0.15);
        }, { passive: false });
        vp.addEventListener('mousedown', (e) => {
            if (e.target.closest('button')) return;
            lbDragging = true;
            lbDragX = e.clientX - lbPanX;
            lbDragY = e.clientY - lbPanY;
        });
        window.addEventListener('mousemove', (e) => {
            if (!lbDragging) return;
            lbPanX = e.clientX - lbDragX;
            lbPanY = e.clientY - lbDragY;
            applyLbTransform();
        });
        window.addEventListener('mouseup', () => { lbDragging = false; });
        window.addEventListener('keydown', (e) => {
            if (document.getElementById('lightbox-modal')?.classList.contains('hidden')) return;
            if (e.key === 'Escape') window.closeLightbox();
            if (e.key === 'ArrowLeft') window.lbNavigate(-1);
            if (e.key === 'ArrowRight') window.lbNavigate(1);
        });
    }

    document.addEventListener('click', (e) => {
        const wrap = document.getElementById('notif-wrapper');
        const dd = document.getElementById('notif-dropdown');
        if (wrap && dd && !wrap.contains(e.target)) {
            dd.classList.add('hidden');
        }
    });
});
