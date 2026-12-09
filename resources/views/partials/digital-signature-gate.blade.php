@auth
@php $gateUser = auth()->user(); @endphp
<div id="dsig-gate-modal" class="fixed inset-0 bg-slate-900/65 z-[70] hidden items-center justify-center p-4 no-print">
    <div class="bg-white rounded-xl max-w-md w-full p-5 shadow-2xl border border-[#e3e6f0] space-y-3">
        <div class="flex items-start justify-between border-b border-[#e3e6f0] pb-2">
            <div>
                <div class="text-[10px] font-extrabold uppercase text-[#4e73df]">Otorisasi Tanda Tangan Digital</div>
                <h4 id="dsig-gate-title" class="text-sm font-extrabold text-slate-800">Konfirmasi Simpan Data</h4>
            </div>
            <button type="button" id="dsig-gate-close" class="text-slate-400 hover:text-slate-700 text-lg leading-none">&times;</button>
        </div>

        <div class="text-[11px] text-slate-600 bg-[#f8f9fc] p-2.5 rounded-lg border border-[#e3e6f0]">
            <div>Penandatangan: <b>{{ $gateUser->name }}</b> ({{ $gateUser->job_title ?: ($gateUser->role?->label() ?? 'User') }})</div>
            <div class="text-[10px] text-slate-400 mt-0.5">Setiap penyimpanan data akan dicatat dengan hash tanda tangan digital &amp; audit trail.</div>
        </div>

        @if($gateUser->default_signature_image)
            <div class="p-2.5 rounded-lg border border-emerald-200 bg-emerald-50/60 flex items-center justify-between gap-2">
                <img src="{{ $gateUser->default_signature_image }}" alt="TTD Profil" class="h-10 bg-white border rounded px-1.5">
                <button type="button" id="dsig-gate-use-profile" class="px-3 py-1.5 rounded-md bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-bold shadow-xs">
                    ✍ Pakai TTD Profil &amp; Simpan
                </button>
            </div>
        @endif

        <div>
            <div class="flex items-center justify-between mb-1">
                <span class="text-[10.5px] font-bold text-slate-600">Gambar tanda tangan untuk mengesahkan penyimpanan:</span>
                <button type="button" id="dsig-gate-clear" class="text-[10px] text-rose-600 font-bold hover:underline">Bersihkan</button>
            </div>
            <canvas id="dsig-gate-canvas" width="380" height="115" class="w-full h-28 border border-dashed border-slate-300 rounded-lg bg-[#f8f9fc] cursor-crosshair touch-none"></canvas>
        </div>

        <label class="flex items-center gap-2 text-[11px] text-slate-600">
            <input type="checkbox" id="dsig-gate-save-default" class="rounded border-slate-300" @checked(! $gateUser->default_signature_image)>
            Simpan sebagai TTD profil saya untuk input data berikutnya
        </label>

        <div id="dsig-gate-err" class="hidden text-[11px] text-rose-600 font-semibold"></div>

        <div class="flex justify-end gap-2 pt-2 border-t border-[#e3e6f0]">
            <button type="button" id="dsig-gate-cancel" class="px-3 py-1.5 rounded bg-slate-100 text-slate-700 text-xs font-semibold">Batal</button>
            <button type="button" id="dsig-gate-confirm" class="px-4 py-1.5 rounded bg-[#4e73df] hover:bg-[#3658c7] text-white text-xs font-bold">Sahkan &amp; Simpan Data</button>
        </div>
    </div>
</div>

<script>
(function () {
    const modal = document.getElementById('dsig-gate-modal');
    const canvas = document.getElementById('dsig-gate-canvas');
    if (!modal || !canvas) return;

    const ctx = canvas.getContext('2d');
    ctx.lineWidth = 2.2;
    ctx.lineCap = 'round';
    ctx.strokeStyle = '#1e293b';

    let pendingForm = null;
    let pendingSubmitter = null;
    let drawing = false;
    let hasInk = false;
    const hasProfileSig = @json((bool) $gateUser->default_signature_image);
    const signUrl = @json(route('signatures.sign'));
    const csrf = document.querySelector('meta[name="csrf-token"]')?.content || @json(csrf_token());

    const pos = (e) => {
        const r = canvas.getBoundingClientRect();
        const pt = e.touches ? e.touches[0] : e;
        return { x: (pt.clientX - r.left) * (canvas.width / r.width), y: (pt.clientY - r.top) * (canvas.height / r.height) };
    };
    const start = (e) => { drawing = true; const p = pos(e); ctx.beginPath(); ctx.moveTo(p.x, p.y); };
    const move = (e) => { if (!drawing) return; e.preventDefault(); hasInk = true; const p = pos(e); ctx.lineTo(p.x, p.y); ctx.stroke(); };
    const end = () => { drawing = false; };

    canvas.addEventListener('mousedown', start);
    canvas.addEventListener('mousemove', move);
    window.addEventListener('mouseup', end);
    canvas.addEventListener('touchstart', start, { passive: false });
    canvas.addEventListener('touchmove', move, { passive: false });
    canvas.addEventListener('touchend', end);

    const errBox = document.getElementById('dsig-gate-err');
    const showErr = (msg) => { errBox.textContent = msg; errBox.classList.remove('hidden'); };
    const clearErr = () => { errBox.textContent = ''; errBox.classList.add('hidden'); };

    const closeModal = () => {
        modal.classList.add('hidden');
        modal.classList.remove('flex');
        pendingForm = null;
        pendingSubmitter = null;
        clearErr();
    };

    document.getElementById('dsig-gate-close').onclick = closeModal;
    document.getElementById('dsig-gate-cancel').onclick = closeModal;
    document.getElementById('dsig-gate-clear').onclick = () => {
        ctx.clearRect(0, 0, canvas.width, canvas.height);
        hasInk = false;
        clearErr();
    };

    function detectModule(action) {
        if (/opac/i.test(action)) return 'opac';
        if (/kpi-target/i.test(action)) return 'kpi_target';
        if (/approvals/i.test(action)) return 'kpi_approval';
        if (/checksheet/i.test(action)) return 'checksheet';
        if (/progress|repair|spp/i.test(action)) return 'repair_order';
        if (/cbd/i.test(action)) return 'cbd';
        return 'input_data';
    }

    async function authorizeAndSubmit(useSavedProfile) {
        if (!pendingForm) return;
        clearErr();

        if (!useSavedProfile && !hasInk) {
            showErr(hasProfileSig
                ? 'Silakan gambar tanda tangan atau klik "Pakai TTD Profil & Simpan".'
                : 'Silakan gambar tanda tangan Anda di kotak terlebih dahulu.');
            return;
        }

        const btn = document.getElementById('dsig-gate-confirm');
        const btnProf = document.getElementById('dsig-gate-use-profile');
        if (btn) btn.disabled = true;
        if (btnProf) btnProf.disabled = true;

        const action = pendingForm.getAttribute('action') || window.location.pathname;
        const docTitle = document.getElementById('dsig-gate-title').textContent || document.title;

        try {
            const resp = await fetch(signUrl, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': csrf,
                    'X-Requested-With': 'XMLHttpRequest',
                },
                body: JSON.stringify({
                    document_type: detectModule(action),
                    document_id: window.location.pathname + window.location.search,
                    document_label: docTitle.slice(0, 180),
                    slot_key: 'input_' + Date.now(),
                    slot_label: 'Input Data',
                    signature_image: useSavedProfile ? null : canvas.toDataURL('image/png'),
                    save_as_default: document.getElementById('dsig-gate-save-default')?.checked || false,
                }),
            });

            if (!resp.ok) throw new Error('HTTP ' + resp.status);
            const data = await resp.json();

            const hidden = document.createElement('input');
            hidden.type = 'hidden';
            hidden.name = '_dsig_hash';
            hidden.value = data.signature?.short_hash || 'SIGNED';
            pendingForm.appendChild(hidden);

            const formToSubmit = pendingForm;
            const submitter = pendingSubmitter;
            closeModal();

            if (submitter && submitter.name) {
                const subInput = document.createElement('input');
                subInput.type = 'hidden';
                subInput.name = submitter.name;
                subInput.value = submitter.value || '1';
                formToSubmit.appendChild(subInput);
            }
            HTMLFormElement.prototype.submit.call(formToSubmit);
        } catch (e) {
            showErr('Gagal mengesahkan tanda tangan digital (' + e.message + ').');
        } finally {
            if (btn) btn.disabled = false;
            if (btnProf) btnProf.disabled = false;
        }
    }

    document.getElementById('dsig-gate-confirm').onclick = () => authorizeAndSubmit(false);
    document.getElementById('dsig-gate-use-profile')?.addEventListener('click', () => authorizeAndSubmit(true));

    document.addEventListener('submit', (e) => {
        const form = e.target;
        if (!(form instanceof HTMLFormElement) || e.defaultPrevented) return;
        const method = (form.getAttribute('method') || 'GET').toUpperCase();
        if (method === 'GET') return;
        if (form.dataset.noDsig !== undefined || form.querySelector('input[name="_dsig_hash"]')) return;

        const action = form.getAttribute('action') || '';
        const methodOverride = (form.querySelector('input[name="_method"]')?.value || '').toUpperCase();
        if (methodOverride === 'DELETE' || /\/(logout|login|signatures|switch-user|sim-date)/i.test(action)) return;

        e.preventDefault();
        pendingForm = form;
        pendingSubmitter = e.submitter || null;
        const btnText = (pendingSubmitter?.innerText || '').trim();
        const title = btnText ? `${btnText} — ${document.title.split('—')[0].trim()}` : document.title;
        document.getElementById('dsig-gate-title').textContent = title;
        ctx.clearRect(0, 0, canvas.width, canvas.height);
        hasInk = false;
        clearErr();
        modal.classList.remove('hidden');
        modal.classList.add('flex');
    });
})();
</script>
@endauth
