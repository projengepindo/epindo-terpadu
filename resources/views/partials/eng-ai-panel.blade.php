{{--
    Panel Engineering AI Agent (EAA).
    Dipakai di Line Workspace (module=eng-ai) dan halaman OPAC (tab Engineering AI).

    Props:
      $eaKey     : string unik untuk id DOM
      $eaTitle   : judul panel
      $eaLine    : kode line (opsional, null = semua line)
      $eaPeriod  : periode Y-m (opsional)
      $eaScope   : label konteks tambahan (opsional)
      $eaQuick   : array pertanyaan cepat (opsional)
--}}
@php
    $eaId = 'ea-' . ($eaKey ?? 'panel');
    $eaLine = $eaLine ?? null;
    $eaPeriod = $eaPeriod ?? null;
    $eaScope = $eaScope ?? null;
    $eaQuick = $eaQuick ?? [
        'Ringkas masalah QCPC terbesar bulan ini dan akar penyebabnya',
        'Parameter proses apa yang paling sering out of spec?',
        'Apa rekomendasi perbaikan untuk defect white rust?',
        'Bandingkan NG loading bulan ini dengan bulan lalu',
    ];
    $eaContext = array_filter([
        'line' => $eaLine,
        'period' => $eaPeriod,
    ], fn ($v) => filled($v));
@endphp

<div id="{{ $eaId }}"
    class="bg-white rounded-xl border border-[#e3e6f0] shadow-2xs overflow-hidden no-print"
    data-ask-url="{{ route('eng-ai.ask') }}"
    data-feedback-url="{{ route('eng-ai.feedback') }}"
    data-health-url="{{ route('eng-ai.health') }}"
    data-context='@json($eaContext)'>

    <div class="px-4 py-3 bg-gradient-to-r from-[#4e73df] to-[#224abe] text-white flex flex-wrap items-center justify-between gap-2">
        <div class="flex items-center gap-2 min-w-0">
            <span class="w-7 h-7 rounded-lg bg-white/20 grid place-items-center shrink-0">
                <i data-lucide="bot" class="w-4 h-4"></i>
            </span>
            <div class="min-w-0">
                <div class="text-[10px] uppercase tracking-widest text-blue-100 font-bold">Engineering AI Agent</div>
                <div class="text-sm font-extrabold truncate">{{ $eaTitle ?? 'Konsultasi Engineering' }}</div>
            </div>
        </div>
        <div class="flex items-center gap-1.5 flex-wrap">
            @if($eaLine)
                <span class="px-2 py-0.5 rounded bg-white/20 text-[10px] font-bold">Line {{ $eaLine }}</span>
            @endif
            @if($eaPeriod)
                <span class="px-2 py-0.5 rounded bg-white/20 text-[10px] font-bold font-mono">{{ $eaPeriod }}</span>
            @endif
            <span class="px-2 py-0.5 rounded bg-emerald-400/30 text-[10px] font-bold" data-ea="engine">DeepSeek + QCPC lokal</span>
            <button type="button" data-ea="reset"
                class="px-2 py-1 rounded bg-white/15 hover:bg-white/25 text-[10.5px] font-bold flex items-center gap-1">
                <i data-lucide="rotate-ccw" class="w-3 h-3"></i> Sesi baru
            </button>
        </div>
    </div>

    @if($eaScope)
        <div class="px-4 py-1.5 bg-blue-50 border-b border-blue-100 text-[10.5px] text-blue-800 font-semibold">
            Konteks: {{ $eaScope }}
        </div>
    @endif

    <div data-ea="health" class="hidden px-4 py-1.5 border-b border-[#e3e6f0] bg-[#f8f9fc] text-[10.5px] text-slate-600 flex flex-wrap items-center gap-x-2 gap-y-1"></div>

    <div class="grid grid-cols-1 lg:grid-cols-3">
        <div class="lg:col-span-2 flex flex-col border-b lg:border-b-0 lg:border-r border-[#e3e6f0]">
            <div class="px-3 py-2 border-b border-[#e3e6f0] bg-[#f8f9fc] flex flex-wrap gap-1.5" data-ea="quick">
                @foreach($eaQuick as $q)
                    <button type="button" data-ea="quick-item" data-question="{{ $q }}"
                        class="px-2 py-1 rounded-full bg-white hover:bg-blue-50 text-[#4e73df] border border-blue-200 text-[10.5px] font-bold transition">
                        {{ \Illuminate\Support\Str::limit($q, 46) }}
                    </button>
                @endforeach
            </div>

            <div data-ea="messages" class="h-[380px] overflow-y-auto p-3 space-y-3 bg-white">
                <div class="flex gap-2">
                    <span class="w-6 h-6 rounded-full bg-blue-100 text-[#4e73df] grid place-items-center shrink-0">
                        <i data-lucide="bot" class="w-3.5 h-3.5"></i>
                    </span>
                    <div class="rounded-lg rounded-tl-none bg-[#f8f9fc] border border-[#e3e6f0] px-3 py-2 text-[11.5px] text-slate-700 leading-relaxed">
                        Tanyakan masalah proses, QCPC, defect, atau parameter produksi. Saya akan menjawab memakai data internal
                        (QCPC, loading, laporan harian) dan menampilkan sumbernya sebagai <b>evidence</b>.
                        @if($eaLine)
                            <div class="mt-1 text-[10.5px] text-slate-500">Konteks line otomatis: <b>{{ $eaLine }}</b>.</div>
                        @endif
                    </div>
                </div>
            </div>

            <form data-ea="form" class="p-2.5 border-t border-[#e3e6f0] bg-white space-y-1.5">
                <div class="flex items-end gap-2">
                    <textarea data-ea="input" rows="2" maxlength="4000"
                        placeholder="Contoh: Kenapa pH chromate sering out of spec di line ini?"
                        class="flex-1 resize-none px-2.5 py-1.5 rounded-lg border border-[#d1d3e2] text-[11.5px] leading-relaxed focus:outline-none focus:ring-2 focus:ring-blue-200"></textarea>
                    <button type="submit" data-ea="send"
                        class="px-3 py-2 rounded-lg btn-epindo-blue text-xs font-bold flex items-center gap-1.5 shrink-0 disabled:opacity-60">
                        <i data-lucide="send" class="w-3.5 h-3.5"></i> Tanya
                    </button>
                </div>
                <div class="flex items-center justify-between gap-2">
                    <label class="flex items-center gap-1.5 text-[10.5px] text-slate-600 font-semibold">
                        <input type="checkbox" data-ea="deep" class="rounded border-slate-300">
                        Deep reasoning (lebih lambat, analisis mendalam)
                    </label>
                    <span data-ea="status" class="text-[10.5px] text-slate-400"></span>
                </div>
            </form>
        </div>

        <div class="p-3 space-y-2 bg-[#f8f9fc]">
            <div class="flex items-center justify-between">
                <div class="text-[10px] uppercase tracking-widest text-slate-500 font-extrabold">Evidence</div>
                <span data-ea="evidence-count" class="px-1.5 py-0.5 rounded bg-white border border-[#e3e6f0] text-[10px] font-bold text-slate-500">0</span>
            </div>
            <div data-ea="evidence" class="space-y-2 h-[440px] overflow-y-auto pr-0.5">
                <div class="text-[11px] text-slate-400 leading-relaxed">
                    Sumber internal yang dipakai model akan muncul di sini: dokumen QCPC per line/bulan,
                    agregat loading, dan laporan harian produksi.
                </div>
            </div>
            <div data-ea="usage" class="text-[10px] text-slate-400 font-mono"></div>
        </div>
    </div>
</div>

<script>
(function () {
    const root = document.getElementById(@json($eaId));
    if (!root || root.dataset.eaReady === '1') return;
    root.dataset.eaReady = '1';

    const askUrl = root.dataset.askUrl;
    const feedbackUrl = root.dataset.feedbackUrl;
    const baseContext = JSON.parse(root.dataset.context || '{}');
    const csrf = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';

    const messages = root.querySelector('[data-ea="messages"]');
    const evidenceBox = root.querySelector('[data-ea="evidence"]');
    const evidenceCount = root.querySelector('[data-ea="evidence-count"]');
    const usageBox = root.querySelector('[data-ea="usage"]');
    const form = root.querySelector('[data-ea="form"]');
    const input = root.querySelector('[data-ea="input"]');
    const sendBtn = root.querySelector('[data-ea="send"]');
    const statusBox = root.querySelector('[data-ea="status"]');
    const deep = root.querySelector('[data-ea="deep"]');
    const healthUrl = root.dataset.healthUrl;
    const healthBox = root.querySelector('[data-ea="health"]');

    function badge(label, ok) {
        const el = document.createElement('span');
        el.className = 'px-1.5 py-0.5 rounded font-bold border ' +
            (ok ? 'bg-emerald-50 border-emerald-200 text-emerald-700' : 'bg-rose-50 border-rose-200 text-rose-700');
        el.textContent = label + (ok ? ' ✓' : ' ✗');
        return el;
    }

    async function loadHealth() {
        if (!healthUrl) return;

        try {
            const res = await fetch(healthUrl, { headers: { 'Accept': 'application/json' } });
            const payload = await res.json().catch(() => ({}));
            const h = payload.data || {};

            healthBox.innerHTML = '';
            healthBox.appendChild(badge('DeepSeek', !!h.configured));
            healthBox.appendChild(badge('Chroma', !!h.chroma_available));
            healthBox.appendChild(badge('Ollama', !!h.ollama_available));

            const docs = document.createElement('span');
            docs.className = 'text-slate-500';
            docs.textContent = (h.indexed_documents ?? 0) + ' dokumen terindeks · ' +
                (h.embedded_documents ?? 0) + ' ter-embed · driver ' + (h.vector_driver || '-');
            healthBox.appendChild(docs);

            if (h.configured === false) {
                const warn = document.createElement('span');
                warn.className = 'text-amber-700 font-bold';
                warn.textContent = 'Isi ENG_AI_DEEPSEEK_API_KEY di .env agar jawaban AI aktif; retrieval dan evidence tetap berjalan.';
                healthBox.appendChild(warn);
            }

            healthBox.classList.remove('hidden');
            if (window.lucide) window.lucide.createIcons();
        } catch (e) {
            // Status opsional: abaikan bila gagal.
        }
    }

    let sessionId = null;
    let busy = false;

    const esc = (s) => String(s == null ? '' : s);

    function bubble(text, mine) {
        const wrap = document.createElement('div');
        wrap.className = 'flex gap-2 ' + (mine ? 'justify-end' : '');

        const avatar = document.createElement('span');
        avatar.className = 'w-6 h-6 rounded-full grid place-items-center shrink-0 ' +
            (mine ? 'bg-slate-200 text-slate-600' : 'bg-blue-100 text-[#4e73df]');
        avatar.innerHTML = '<i data-lucide="' + (mine ? 'user' : 'bot') + '" class="w-3.5 h-3.5"></i>';

        const box = document.createElement('div');
        box.className = 'rounded-lg px-3 py-2 text-[11.5px] leading-relaxed whitespace-pre-wrap max-w-[85%] ' +
            (mine ? 'bg-[#4e73df] text-white rounded-tr-none' : 'bg-white border border-[#e3e6f0] text-slate-700 rounded-tl-none');
        box.textContent = text;

        if (mine) {
            wrap.appendChild(box);
            wrap.appendChild(avatar);
        } else {
            wrap.appendChild(avatar);
            wrap.appendChild(box);
        }

        messages.appendChild(wrap);
        messages.scrollTop = messages.scrollHeight;
        if (window.lucide) window.lucide.createIcons();
        return box;
    }

    function renderEvidence(items) {
        evidenceBox.innerHTML = '';
        evidenceCount.textContent = String(items.length);

        if (!items.length) {
            const empty = document.createElement('div');
            empty.className = 'text-[11px] text-slate-400';
            empty.textContent = 'Belum ada dokumen relevan yang ditemukan untuk pertanyaan ini.';
            evidenceBox.appendChild(empty);
            return;
        }

        items.forEach((item, i) => {
            const card = document.createElement('details');
            card.className = 'bg-white rounded-lg border border-[#e3e6f0] p-2 text-[10.5px]';

            const summary = document.createElement('summary');
            summary.className = 'cursor-pointer font-bold text-slate-700 flex items-start gap-1.5';
            const badge = document.createElement('span');
            badge.className = 'px-1 rounded bg-blue-50 text-[#4e73df] font-extrabold shrink-0';
            badge.textContent = '#' + (i + 1);
            const title = document.createElement('span');
            title.className = 'flex-1';
            title.textContent = esc(item.title || item.source_type || 'Dokumen');
            summary.appendChild(badge);
            summary.appendChild(title);
            card.appendChild(summary);

            const meta = document.createElement('div');
            meta.className = 'mt-1 flex flex-wrap gap-1 text-[9.5px] text-slate-500';
            meta.textContent = (item.source_type || 'internal') + ' • skor ' + (item.score ?? '-') +
                ' • kredibilitas ' + (item.credibility ?? '-');
            card.appendChild(meta);

            const body = document.createElement('div');
            body.className = 'mt-1 text-[10.5px] text-slate-600 whitespace-pre-wrap';
            body.textContent = esc(item.snippet || '');
            card.appendChild(body);

            evidenceBox.appendChild(card);
        });
    }

    function setBusy(value) {
        busy = value;
        sendBtn.disabled = value;
        statusBox.textContent = value ? 'Menganalisis… (10–40 detik)' : '';
    }

    async function ask(question) {
        if (busy || !question.trim()) return;

        bubble(question, true);
        input.value = '';
        setBusy(true);

        const thinking = bubble('Menganalisis data internal dan menyusun jawaban…', false);

        try {
            const res = await fetch(askUrl, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': csrf,
                    'X-Requested-With': 'XMLHttpRequest',
                },
                body: JSON.stringify({
                    question: question,
                    session_id: sessionId,
                    context: Object.assign({}, baseContext, deep?.checked ? { deep_reasoning: true } : {}),
                }),
            });

            const data = await res.json().catch(() => ({}));

            if (!res.ok || !data.ok) {
                thinking.textContent = data.message || ('Gagal menghubungi Engineering AI (HTTP ' + res.status + ').');
                thinking.classList.add('text-rose-700');
                return;
            }

            sessionId = data.session_id || sessionId;
            thinking.textContent = data.answer || '(jawaban kosong)';
            thinking.classList.add('whitespace-pre-wrap');

            renderEvidence(Array.isArray(data.evidence) ? data.evidence : []);

            const u = data.usage || {};
            usageBox.textContent = 'intent: ' + (data.intent || '-') +
                ' | token: ' + (u.prompt_tokens ?? '-') + '/' + (u.completion_tokens ?? '-') +
                ' | ' + (u.latency_ms ?? '-') + ' ms';

            if (data.query_id) {
                const fb = document.createElement('div');
                fb.className = 'mt-1.5 flex items-center gap-1.5';
                fb.innerHTML = '<span class="text-[10px] text-slate-400 font-semibold">Jawaban ini:</span>';
                [['helpful', 'Membantu', 'bg-emerald-50 border-emerald-200 text-emerald-700'],
                 ['partially', 'Sebagian', 'bg-amber-50 border-amber-200 text-amber-700'],
                 ['not_helpful', 'Kurang', 'bg-rose-50 border-rose-200 text-rose-700']]
                    .forEach(([rating, label, classes]) => {
                        const btn = document.createElement('button');
                        btn.type = 'button';
                        btn.className = 'px-1.5 py-0.5 rounded border text-[10px] font-bold ' + classes;
                        btn.textContent = label;
                        btn.onclick = async () => {
                            btn.disabled = true;
                            try {
                                await fetch(feedbackUrl, {
                                    method: 'POST',
                                    headers: {
                                        'Content-Type': 'application/json',
                                        'Accept': 'application/json',
                                        'X-CSRF-TOKEN': csrf,
                                    },
                                    body: JSON.stringify({ query_id: data.query_id, rating: rating }),
                                });
                                fb.innerHTML = '<span class="text-[10px] text-emerald-600 font-bold">Terima kasih, umpan balik tersimpan.</span>';
                            } catch (e) {
                                btn.disabled = false;
                            }
                        };
                        fb.appendChild(btn);
                    });
                thinking.appendChild(fb);
            }

            messages.scrollTop = messages.scrollHeight;
        } catch (e) {
            thinking.textContent = 'Koneksi ke server gagal: ' + (e.message || e);
            thinking.classList.add('text-rose-700');
        } finally {
            setBusy(false);
        }
    }

    form.addEventListener('submit', (e) => {
        e.preventDefault();
        ask(input.value);
    });

    input.addEventListener('keydown', (e) => {
        if (e.key === 'Enter' && !e.shiftKey) {
            e.preventDefault();
            ask(input.value);
        }
    });

    root.querySelectorAll('[data-ea="quick-item"]').forEach((btn) => {
        btn.addEventListener('click', () => ask(btn.dataset.question || ''));
    });

    root.querySelector('[data-ea="reset"]')?.addEventListener('click', () => {
        sessionId = null;
        messages.innerHTML = '';
        renderEvidence([]);
        usageBox.textContent = '';
        bubble('Sesi baru dimulai. Silakan ajukan pertanyaan engineering.', false);
    });

    loadHealth();
})();
</script>
