{{-- Floating Popup Daftar Nama Part (tidak terpotong oleh overflow-x-auto tabel Excel) --}}
<div id="qa-part-floating-popup"
     class="hidden fixed z-[9999] bg-white border-2 border-[#1F3864] rounded-lg shadow-2xl overflow-hidden"
     style="width:460px; max-width:92vw;">
    <div class="px-3 py-1.5 bg-[#1F3864] text-white flex items-center justify-between gap-2 text-[10px] font-bold">
        <span>
            Pilih Nama Part · Line {{ $schedule->line_code }}{{ $schedule->colorGroup ? ' · '.$schedule->colorGroup->group_name : '' }}
            (<span id="qa-part-popup-count">{{ count($availableParts ?? []) }}</span>)
        </span>
        <button type="button" onclick="closeQaPartPopup()" class="text-white/80 hover:text-white font-extrabold text-xs leading-none">×</button>
    </div>
    <div class="p-1.5 bg-slate-50 border-b border-slate-200">
        <input type="text" id="qa-part-popup-filter" autocomplete="off"
               placeholder="Filter cepat: ID / Nama Part / Part No / Customer..."
               oninput="renderQaPartPopupList(this.value)"
               class="w-full px-2.5 py-1 bg-white border border-slate-300 rounded text-[11px] focus:outline-none focus:border-[#4e73df]">
    </div>
    <div id="qa-part-popup-list" class="max-h-64 overflow-y-auto divide-y divide-slate-100"></div>
</div>

@push('scripts')
<script>
    const qaAvailableParts = {{ \Illuminate\Support\Js::from($availableParts ?? []) }};
    let qaActivePopupAnchor = null;
    let qaActivePopupTarget = 'sst';

    function qaPartEscapeHtml(str) {
        return String(str ?? '')
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;');
    }

    function toggleQaPartPicker() {
        const panel = document.getElementById('qa-part-picker-panel');
        if (!panel) return;
        panel.classList.toggle('hidden');
        if (!panel.classList.contains('hidden')) {
            const search = document.getElementById('qa-part-search-input');
            if (search) {
                search.focus();
                if (qaAvailableParts.length) {
                    openQaPartPopup(search, 'switch', true);
                }
            }
        } else {
            closeQaPartPopup();
        }
    }

    function positionQaPartPopup(anchorEl) {
        const popup = document.getElementById('qa-part-floating-popup');
        if (!popup || !anchorEl) return;
        const rect = anchorEl.getBoundingClientRect();
        const popupWidth = Math.min(460, window.innerWidth - 16);
        let left = rect.left;
        if (left + popupWidth > window.innerWidth - 8) {
            left = Math.max(8, window.innerWidth - popupWidth - 8);
        }
        const spaceBelow = window.innerHeight - rect.bottom;
        const top = spaceBelow >= 240 ? (rect.bottom + 4) : Math.max(8, rect.top - 320);
        popup.style.width = popupWidth + 'px';
        popup.style.left = left + 'px';
        popup.style.top = top + 'px';
    }

    function openQaPartPopup(anchorEl, targetType, showAll = false, focusFilter = false) {
        if (!qaAvailableParts.length || !anchorEl) return;
        const popup = document.getElementById('qa-part-floating-popup');
        const filterInput = document.getElementById('qa-part-popup-filter');
        if (!popup) return;

        qaActivePopupAnchor = anchorEl;
        qaActivePopupTarget = targetType || 'sst';

        const query = showAll ? '' : String(anchorEl.value || '').trim();
        if (filterInput) {
            filterInput.value = query;
        }
        renderQaPartPopupList(query);
        positionQaPartPopup(anchorEl);
        popup.classList.remove('hidden');

        if (focusFilter && filterInput) {
            setTimeout(() => filterInput.focus(), 10);
        }
    }

    function closeQaPartPopup() {
        const popup = document.getElementById('qa-part-floating-popup');
        if (popup) popup.classList.add('hidden');
    }

    function renderQaPartPopupList(query) {
        const listEl = document.getElementById('qa-part-popup-list');
        const countEl = document.getElementById('qa-part-popup-count');
        if (!listEl) return;

        const q = String(query || '').trim().toLowerCase();
        const matches = q === ''
            ? qaAvailableParts
            : qaAvailableParts.filter((p) => {
                const hay = `${p.part_id} ${p.partname} ${p.partno} ${p.part_code} ${p.customer_name} ${p.spec}`.toLowerCase();
                return hay.includes(q);
            });

        if (countEl) countEl.textContent = String(matches.length);

        if (!matches.length) {
            listEl.innerHTML = '<div class="px-3 py-4 text-center text-[11px] text-slate-400">Tidak ada part yang cocok untuk line &amp; warna ini.</div>';
            return;
        }

        const shown = matches.slice(0, 60);
        listEl.innerHTML = shown.map((pt, idx) => `
            <button type="button" data-pidx="${idx}"
                    class="qa-part-popup-item w-full text-left px-3 py-2 hover:bg-blue-50 flex items-start justify-between gap-2 text-[11px] transition">
                <div class="min-w-0">
                    <div class="font-bold text-slate-900 truncate">${qaPartEscapeHtml(pt.partname)}</div>
                    <div class="text-[10px] text-slate-500 truncate">
                        ID: <span class="font-mono font-bold text-slate-700">${qaPartEscapeHtml(pt.part_id)}</span>
                        ${pt.partno ? ' · No: <span class="font-mono">' + qaPartEscapeHtml(pt.partno) + '</span>' : ''}
                        ${pt.customer_name ? ' · ' + qaPartEscapeHtml(pt.customer_name) : ''}
                    </div>
                    ${pt.spec ? '<div class="text-[9.5px] text-slate-500 truncate">' + qaPartEscapeHtml(pt.spec) + '</div>' : ''}
                </div>
                ${pt.mikron ? '<span class="shrink-0 px-1.5 py-0.5 rounded bg-emerald-50 border border-emerald-200 text-emerald-800 font-mono font-bold text-[9.5px]">' + qaPartEscapeHtml(pt.mikron) + ' µm</span>' : ''}
            </button>
        `).join('') + (matches.length > 60 ? '<div class="px-3 py-1.5 text-center text-[10px] text-slate-400 bg-slate-50">Menampilkan 60 dari ' + matches.length + ' part — ketik kata kunci lebih spesifik.</div>' : '');

        listEl.querySelectorAll('.qa-part-popup-item').forEach((btn) => {
            btn.addEventListener('click', () => {
                const pt = shown[Number(btn.getAttribute('data-pidx'))];
                if (pt) applySelectedQaPart(pt, qaActivePopupTarget);
                closeQaPartPopup();
            });
        });
    }

    function applySelectedQaPart(pt, targetType) {
        if (targetType === 'switch') {
            const searchEl = document.getElementById('qa-part-search-input');
            const idEl = document.getElementById('qa-switch-part-id');
            const nameEl = document.getElementById('qa-switch-part-name');
            const noEl = document.getElementById('qa-switch-part-no');
            const cusEl = document.getElementById('qa-switch-customer');
            const specEl = document.getElementById('qa-switch-spec');
            const mikEl = document.getElementById('qa-switch-mikron');
            const prevEl = document.getElementById('qa-part-selected-preview');

            if (searchEl) searchEl.value = pt.partname || '';
            if (idEl) idEl.value = pt.part_id || '';
            if (nameEl) nameEl.value = pt.partname || '';
            if (noEl) noEl.value = pt.partno || pt.part_code || '';
            if (cusEl) cusEl.value = pt.customer_name || '';
            if (specEl) specEl.value = pt.spec || '';
            if (mikEl) mikEl.value = pt.mikron || '';

            if (prevEl) {
                prevEl.textContent = `Terpilih: [${pt.part_id}] ${pt.partname}` +
                    (pt.partno ? ` · Part No: ${pt.partno}` : '') +
                    (pt.customer_name ? ` · Customer: ${pt.customer_name}` : '') +
                    (pt.spec ? ` · Spec: ${pt.spec}` : '') +
                    (pt.mikron ? ` · Min: ${pt.mikron} µm` : '');
                prevEl.classList.remove('hidden');
            }
            return;
        }

        const formId = targetType === 'cass'
            ? 'qa-report-form-cass'
            : (targetType === 'thickness' ? 'qa-report-form-thickness' : 'qa-report-form-sst');
        const form = document.getElementById(formId);
        if (!form) return;

        const setField = (name, val) => {
            const el = form.querySelector(`[name="${name}"]`);
            if (el && val !== undefined && val !== null) {
                el.value = val;
            }
        };

        setField('selected_part_id', pt.part_id || '');
        setField('part_name', pt.partname || '');
        setField('part_no', pt.partno || pt.part_code || pt.part_id || '');
        if (pt.customer_name) setField('customer_name', pt.customer_name);
        if (pt.spec) setField('plating_spec', pt.spec);
        if (pt.mikron) {
            setField('min_required_mikron', pt.mikron);
            const stdPrefix = targetType === 'cass' ? 'Ni / Cr ≥ ' : (targetType === 'thickness' ? 'Min ≥ ' : 'Zn ≥ ');
            setField('thickness_standard', `${stdPrefix}${pt.mikron} µm`);
        }

        const infoIdEl = document.getElementById('qa-info-part-id');
        const infoNameEl = document.getElementById('qa-info-part-name');
        if (infoIdEl && pt.part_id) infoIdEl.textContent = pt.part_id;
        if (infoNameEl && pt.partname) infoNameEl.textContent = pt.partname;

        if (targetType === 'thickness' && typeof recalcThicknessTable === 'function') {
            recalcThicknessTable();
        }
    }

    function validateQaPartSwitch() {
        const idEl = document.getElementById('qa-switch-part-id');
        const nameEl = document.getElementById('qa-switch-part-name');
        if (!idEl?.value || !nameEl?.value) {
            alert('Pilih terlebih dahulu nama part dari popup daftar sistem.');
            return false;
        }
        return true;
    }

    document.addEventListener('keydown', (evt) => {
        if (evt.key === 'Escape') {
            closeQaPartPopup();
        }
    });

    document.addEventListener('click', (evt) => {
        const popup = document.getElementById('qa-part-floating-popup');
        if (!popup || popup.classList.contains('hidden')) return;
        const t = evt.target;
        if (t.closest('#qa-part-floating-popup')) return;
        if (qaActivePopupAnchor && (t === qaActivePopupAnchor || t.closest('button[onclick*="openQaPartPopup"]'))) return;
        closeQaPartPopup();
    });

    window.addEventListener('resize', () => {
        const popup = document.getElementById('qa-part-floating-popup');
        if (popup && !popup.classList.contains('hidden') && qaActivePopupAnchor) {
            positionQaPartPopup(qaActivePopupAnchor);
        }
    });

    window.addEventListener('scroll', () => {
        const popup = document.getElementById('qa-part-floating-popup');
        if (popup && !popup.classList.contains('hidden') && qaActivePopupAnchor) {
            positionQaPartPopup(qaActivePopupAnchor);
        }
    }, true);

    function previewSstImg(input, imgId, placeholderId) {
        const file = input.files && input.files[0];
        if (!file) return;
        const reader = new FileReader();
        reader.onload = (e) => {
            const img = document.getElementById(imgId);
            const ph = document.getElementById(placeholderId);
            if (img) {
                img.src = e.target.result;
                img.classList.remove('hidden');
            }
            if (ph) ph.classList.add('hidden');
        };
        reader.readAsDataURL(file);
    }

    function updateQaFinalStatusBadge(val, badgeId) {
        const el = document.getElementById(badgeId);
        if (!el) return;
        el.classList.remove(
            'bg-emerald-50', 'text-emerald-800', 'border-emerald-300',
            'bg-rose-50', 'text-rose-800', 'border-rose-300',
            'bg-amber-50', 'text-amber-800', 'border-amber-300'
        );
        if (val === 'OK') {
            el.classList.add('bg-emerald-50', 'text-emerald-800', 'border-emerald-300');
            el.textContent = 'Status saat disimpan: SELESAI — OK (PASSED)';
        } else if (val === 'NG') {
            el.classList.add('bg-rose-50', 'text-rose-800', 'border-rose-300');
            el.textContent = 'Status saat disimpan: SELESAI — NG (FAIL)';
        } else {
            el.classList.add('bg-amber-50', 'text-amber-800', 'border-amber-300');
            el.textContent = 'Status saat disimpan: IN PROGRESS (belum ada Final Judgement)';
        }
    }

    function recalcThicknessTable() {
        const rows = document.querySelectorAll('tr[data-thk-row]');
        if (!rows.length) return;
        const minReqEl = document.getElementById('thk-min-required');
        const minReq = minReqEl ? parseFloat(String(minReqEl.value).replace(',', '.')) : NaN;
        let allVals = [];

        rows.forEach((tr) => {
            const inputs = tr.querySelectorAll('.thk-val-input');
            const nums = [];
            inputs.forEach((inp) => {
                const raw = String(inp.value || '').trim().replace(',', '.');
                if (raw !== '' && !isNaN(Number(raw))) {
                    const n = parseFloat(raw);
                    nums.push(n);
                    allVals.push(n);
                }
            });
            const minCell = tr.querySelector('.thk-row-min');
            const avgCell = tr.querySelector('.thk-row-avg');
            const maxCell = tr.querySelector('.thk-row-max');
            if (nums.length) {
                const rMin = Math.min(...nums);
                const rMax = Math.max(...nums);
                const rAvg = nums.reduce((a, b) => a + b, 0) / nums.length;
                if (minCell) minCell.textContent = rMin.toFixed(2);
                if (avgCell) avgCell.textContent = rAvg.toFixed(2);
                if (maxCell) maxCell.textContent = rMax.toFixed(2);
            } else {
                if (minCell) minCell.textContent = '-';
                if (avgCell) avgCell.textContent = '-';
                if (maxCell) maxCell.textContent = '-';
            }
        });

        const sMinEl = document.getElementById('thk-summary-min');
        const sAvgEl = document.getElementById('thk-summary-avg');
        const sMaxEl = document.getElementById('thk-summary-max');
        const sHintEl = document.getElementById('thk-summary-hint');

        if (allVals.length) {
            const gMin = Math.min(...allVals);
            const gMax = Math.max(...allVals);
            const gAvg = allVals.reduce((a, b) => a + b, 0) / allVals.length;
            if (sMinEl) sMinEl.textContent = gMin.toFixed(2);
            if (sAvgEl) sAvgEl.textContent = gAvg.toFixed(2);
            if (sMaxEl) sMaxEl.textContent = gMax.toFixed(2);
            if (sHintEl && !isNaN(minReq)) {
                const ok = gMin >= minReq;
                sHintEl.textContent = ok ? 'MEMENUHI (≥ ' + minReq + ')' : 'KURANG (< ' + minReq + ')';
                sHintEl.style.color = ok ? '#065f46' : '#be123c';
            }
        } else {
            if (sMinEl) sMinEl.textContent = '-';
            if (sAvgEl) sAvgEl.textContent = '-';
            if (sMaxEl) sMaxEl.textContent = '-';
            if (sHintEl) {
                sHintEl.textContent = '—';
                sHintEl.style.color = '';
            }
        }
    }

    document.addEventListener('DOMContentLoaded', () => {
        lucide.createIcons();
        recalcThicknessTable();
    });
</script>
@endpush
