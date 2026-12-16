@php
    $epiUserName = trim((string) (auth()->user()?->name ?? 'Bapak/Ibu'));
    $epiFirstName = $epiUserName !== '' ? explode(' ', $epiUserName)[0] : 'Bapak/Ibu';
    $epiHour = (int) now('Asia/Jakarta')->format('G');
    $epiSalam = match (true) {
        $epiHour >= 4 && $epiHour < 11 => 'Selamat pagi',
        $epiHour >= 11 && $epiHour < 15 => 'Selamat siang',
        $epiHour >= 15 && $epiHour < 18 => 'Selamat sore',
        default => 'Selamat malam',
    };
    $epiWelcomeSpeech = "{$epiSalam} {$epiFirstName}! Saya Epi, asisten cerdas dan ramah di P T Elektroplating Superindo. Senang sekali bisa menemani {$epiFirstName} hari ini. Ada yang bisa Epi bantu?";
    $epiChatConfig = [
        'askUrl' => route('api.v1.epindo.epi-chat.ask'),
        'ttsUrl' => route('api.v1.epindo.epi-chat.tts'),
        'feedbackUrl' => route('api.v1.epindo.epi-chat.feedback'),
        'csrf' => csrf_token(),
        'userName' => $epiUserName,
        'firstName' => $epiFirstName,
        'welcomeSpeech' => $epiWelcomeSpeech,
    ];
@endphp

{{-- ======================================================================= --}}
{{-- EPI chat — Floating AI Voice Assistant (Indonesian Female Voice + Mic)  --}}
{{-- ======================================================================= --}}
<div id="epi-chat-root" class="no-print">
    {{-- Floating Launcher Button (Bottom-Right, Mobile & Desktop Friendly) --}}
    <button type="button" id="epi-chat-launcher" onclick="toggleEpiChat(true)"
        class="fixed bottom-5 right-5 z-50 flex items-center gap-2.5 pl-2.5 pr-4 py-2.5 rounded-full bg-gradient-to-r from-[#4e73df] to-[#224abe] hover:from-[#3d62cf] hover:to-[#1a3ca0] text-white shadow-[0_8px_28px_rgba(78,115,223,0.45)] border-2 border-white/90 transition transform hover:scale-105 active:scale-95"
        aria-label="Buka EPI chat">
        <span class="relative w-9 h-9 rounded-full bg-white text-[#4e73df] flex items-center justify-center shadow-sm shrink-0">
            <svg viewBox="0 0 24 24" class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="2">
                <circle cx="12" cy="8" r="4"/>
                <path d="M5 20c0-3.5 3.1-6 7-6s7 2.5 7 6"/>
                <path d="M17.5 4.5a3 3 0 0 1 2 2.8" stroke-linecap="round"/>
            </svg>
            <span class="absolute -bottom-0.5 -right-0.5 w-3 h-3 rounded-full bg-[#1cc88a] border-2 border-white"></span>
        </span>
        <span class="text-left leading-tight">
            <span class="block text-xs font-extrabold tracking-wide">EPI chat</span>
            <span class="block text-[9.5px] text-blue-100 font-medium">Tanya Suara / Ketik</span>
        </span>
    </button>

    {{-- EPI chat Drawer Panel (Responsive for Laptop & HP) --}}
    <div id="epi-chat-panel"
        class="hidden fixed bottom-3 sm:bottom-5 right-3 left-3 sm:left-auto sm:right-5 sm:w-[420px] h-[80vh] sm:h-[600px] max-h-[calc(100vh-1.5rem)] z-50 bg-white rounded-2xl shadow-[0_18px_50px_rgba(15,23,42,0.28)] border border-[#d1d3e2] flex flex-col overflow-hidden">

        {{-- Header --}}
        <div class="px-4 py-3 bg-gradient-to-r from-[#4e73df] to-[#224abe] text-white flex items-center justify-between gap-2 shrink-0">
            <div class="flex items-center gap-2.5 min-w-0">
                <div class="relative w-10 h-10 rounded-full bg-white/95 text-[#4e73df] flex items-center justify-center shadow-sm shrink-0">
                    <svg viewBox="0 0 24 24" class="w-5 h-5" fill="none" stroke="currentColor" stroke-width="2">
                        <circle cx="12" cy="8" r="4"/>
                        <path d="M5 20c0-3.5 3.1-6 7-6s7 2.5 7 6"/>
                    </svg>
                    <span id="epi-speaking-dot" class="hidden absolute -top-0.5 -right-0.5 w-3.5 h-3.5 rounded-full bg-[#1cc88a] border-2 border-white animate-ping"></span>
                </div>
                <div class="min-w-0">
                    <div class="flex items-center gap-1.5">
                        <span class="font-extrabold text-sm tracking-wide">EPI chat</span>
                        <span class="px-1.5 py-0.5 rounded bg-white/20 text-[9px] font-bold">Perempuan · 25 Th</span>
                    </div>
                    <div id="epi-context-label" class="text-[10px] text-blue-100 truncate">Asisten Cerdas, Ramah &amp; Supel — EPINDO</div>
                </div>
            </div>

            <div class="flex items-center gap-1 shrink-0">
                <button type="button" id="epi-autospeak-btn" onclick="toggleEpiAutoSpeak()"
                    class="p-1.5 rounded-lg bg-white/15 hover:bg-white/25 text-white transition" title="Suara Otomatis EPI (Aktif)">
                    <i data-lucide="volume-2" id="epi-vol-on" class="w-4 h-4"></i>
                    <i data-lucide="volume-x" id="epi-vol-off" class="w-4 h-4 hidden"></i>
                </button>
                <button type="button" onclick="stopEpiSpeaking()" id="epi-stop-voice-btn"
                    class="hidden px-2 py-1 rounded-lg bg-rose-500 hover:bg-rose-600 text-white text-[10px] font-bold transition" title="Hentikan Suara EPI">
                    ⏹ Stop
                </button>
                <button type="button" onclick="toggleEpiChat(false)"
                    class="p-1.5 rounded-lg hover:bg-white/20 text-white/90 hover:text-white transition" title="Tutup EPI chat">
                    <i data-lucide="x" class="w-4 h-4"></i>
                </button>
            </div>
        </div>

        {{-- Voice Mode Bar (Natural Indonesian Female Selector) --}}
        <div class="px-3.5 py-1.5 bg-[#f8f9fc] border-b border-[#e3e6f0] flex items-center justify-between gap-2 text-[10.5px] shrink-0">
            <span class="text-slate-500 font-semibold flex items-center gap-1">
                <span>🎙️</span> Suara:
            </span>
            <select id="epi-voice-mode" class="flex-1 max-w-[265px] px-2 py-0.5 bg-white border border-[#d1d3e2] rounded text-[10.5px] font-semibold text-slate-700 focus:outline-none focus:border-[#4e73df]">
                <option value="server" selected>Audio Natural Perempuan Indonesia (Server — Utama)</option>
                <option value="auto">Otomatis — Server lalu Browser (Edge Gadis)</option>
                <option value="browser">Suara Perangkat (Browser id-ID)</option>
            </select>
            <button type="button" id="epi-live-btn" onclick="toggleEpiLive()" class="px-2 py-0.5 rounded-full bg-white border border-[#d1d3e2] text-[10.5px] font-bold text-slate-700 hover:border-[#4e73df] transition shrink-0" title="Mode percakapan langsung: bicara tanpa menekan tombol, dan bisa menyela EPI. Disarankan memakai headset.">🗣 Percakapan Langsung</button>
            <span id="epi-voice-warning" class="hidden text-[9px] text-rose-600 flex items-center gap-1">
                ⚠ Suara Indonesia tidak terdeteksi
            </span>
        </div>

        {{-- Panduan Pasang Suara Indonesia (Microsoft Gadis) --}}
        <div id="epi-voice-guide" class="hidden px-3.5 py-2.5 bg-rose-50 border border-rose-200 rounded-xl text-[9.5px] text-rose-800 shrink-0">
            <div class="flex items-start gap-2 mb-1.5">
                <span class="text-rose-600">💡</span>
                <span class="font-semibold">Pasang Suara Indonesia Native</span>
            </div>
            <ol class="list-decimal list-inside space-y-1 mb-2">
                <li>Pengaturan Windows (Win + I) → Waktu &amp; bahasa</li>
                <li>Bahasa &amp; wilayah → Tambahkan bahasa → "Indonesia"</li>
                <li>Pasang paket suara (Speech) untuk bahasa Indonesia</li>
                <li>Refresh halaman, pilih suara "Microsoft Gadis Online"</li>
            </ol>
            <p class="mt-1">Atau pilih mode <b>"Server"</b> untuk suara Indonesia dari server.</p>
        </div>

        {{-- Chat Messages Area --}}
        <div id="epi-chat-messages" class="flex-1 overflow-y-auto p-3.5 space-y-3 bg-[#f8f9fc]">
            {{-- Initial Greeting Bubble --}}
            <div class="flex items-start gap-2">
                <div class="w-7 h-7 rounded-full bg-[#4e73df] text-white text-[10px] font-extrabold flex items-center justify-center shrink-0 mt-0.5">EPI</div>
                <div class="max-w-[88%] bg-white border border-[#e3e6f0] rounded-2xl rounded-tl-sm px-3.5 py-2.5 shadow-2xs space-y-2">
                    <p class="text-xs text-slate-700 leading-relaxed">
                        {{ $epiSalam }}, <b>{{ $epiFirstName }}</b>! 😊 Saya <b>EPI</b>, asisten perempuan (25 th) yang cerdas, ramah, dan siap menemani aktivitas <b>{{ $epiFirstName }}</b> di PT. Elektroplating Superindo.
                        Silakan ketik atau tekan tombol <b>Mikrofon 🎤</b> untuk menanyakan OEE, Preventive Maintenance, KPI/OPAC, incoming material, kepatuhan QCPC, jig, manpower, atau SPP ya!
                    </p>
                    <div class="flex items-center justify-end">
                        <button type="button" onclick="window.speakEpiText(window.__epiWelcomeSpeech)"
                            class="px-2 py-0.5 rounded bg-emerald-50 hover:bg-emerald-100 text-emerald-700 border border-emerald-200 text-[10px] font-bold transition">
                            🔊 Dengar Sapaan EPI
                        </button>
                    </div>
                    <div class="flex flex-wrap gap-1.5 pt-1">
                        <button type="button" onclick="askEpiQuick('Bagaimana OEE semua line bulan ini?')" class="px-2.5 py-1 rounded-full bg-blue-50 hover:bg-blue-100 text-[#4e73df] border border-blue-200 text-[10.5px] font-bold transition">OEE semua line?</button>
                        <button type="button" onclick="askEpiQuick('Jadwal Preventive Maintenance tanggal 15 Desember?')" class="px-2.5 py-1 rounded-full bg-emerald-50 hover:bg-emerald-100 text-emerald-800 border border-emerald-200 text-[10.5px] font-bold transition">Jadwal PM 15 Des?</button>
                        <button type="button" onclick="askEpiQuick('Ringkasan KPI sistem bulan ini?')" class="px-2.5 py-1 rounded-full bg-indigo-50 hover:bg-indigo-100 text-indigo-800 border border-indigo-200 text-[10.5px] font-bold transition">Ringkasan KPI?</button>
                        <button type="button" onclick="askEpiQuick('Kenapa produksi ada yang lambat?')" class="px-2.5 py-1 rounded-full bg-cyan-50 hover:bg-cyan-100 text-cyan-800 border border-cyan-200 text-[10.5px] font-bold transition">Kenapa produksi slow?</button>
                        <button type="button" onclick="askEpiQuick('Cek masalah kualitas QCPC di PZ6')" class="px-2.5 py-1 rounded-full bg-amber-50 hover:bg-amber-100 text-amber-800 border border-amber-200 text-[10.5px] font-bold transition">Cek QCPC PZ6</button>
                        <button type="button" onclick="askEpiQuick('Ada berapa SPP overdue dan downtime tertinggi?')" class="px-2.5 py-1 rounded-full bg-rose-50 hover:bg-rose-100 text-rose-700 border border-rose-200 text-[10.5px] font-bold transition">SPP &amp; Downtime</button>
                    </div>
                </div>
            </div>
        </div>

        {{-- Live Voice Listening Banner (Shown when Mic is active on Laptop / HP) --}}
        <div id="epi-listening-bar" class="hidden px-3.5 py-2 bg-rose-50 border-t border-rose-200 flex items-center justify-between gap-2 shrink-0">
            <div class="flex items-center gap-2 min-w-0">
                <span class="w-2.5 h-2.5 rounded-full bg-[#e74a3b] animate-ping shrink-0"></span>
                <div class="min-w-0">
                    <div id="epi-listen-title" class="text-[10.5px] font-extrabold text-rose-700">EPI mendengarkan suara Anda (Bahasa Indonesia)...</div>
                    <div id="epi-live-transcript" class="text-[11px] text-slate-700 italic truncate">Silakan berbicara sekarang...</div>
                </div>
            </div>
            <button type="button" onclick="stopEpiMic(false)" class="px-2 py-1 rounded bg-white border border-rose-300 text-rose-700 text-[10px] font-bold shrink-0">Batal</button>
        </div>

        {{-- Input Bar + Large Touch-Friendly Microphone Button --}}
        <form id="epi-chat-form" class="p-2.5 bg-white border-t border-[#e3e6f0] flex items-center gap-2 shrink-0">
            <button type="button" id="epi-mic-btn" onclick="toggleEpiMic()"
                class="w-11 h-11 rounded-full bg-[#f8f9fc] hover:bg-blue-50 text-[#4e73df] border border-[#d1d3e2] hover:border-[#4e73df] flex items-center justify-center shrink-0 transition active:scale-95"
                title="Tekan untuk bertanya lewat Mikrofon (Laptop & HP)">
                <i data-lucide="mic" class="w-5 h-5"></i>
            </button>

            <input type="text" id="epi-chat-input" autocomplete="off"
                placeholder="Tanya EPI (OEE, material customer, QCPC...)"
                class="flex-1 min-w-0 px-3.5 py-2.5 bg-[#f8f9fc] border border-[#d1d3e2] rounded-full text-xs text-slate-800 focus:outline-none focus:bg-white focus:border-[#4e73df]">

            <button type="submit" id="epi-send-btn"
                class="w-11 h-11 rounded-full bg-[#4e73df] hover:bg-[#3658c7] text-white flex items-center justify-center shrink-0 shadow-xs transition active:scale-95"
                title="Kirim pertanyaan ke EPI">
                <i data-lucide="send" class="w-4 h-4"></i>
            </button>
        </form>
    </div>

    {{-- Hidden Audio Player for Natural Server Indonesian Female MP3 --}}
    <audio id="epi-audio-player" class="hidden" playsinline></audio>
</div>

<script>
(function () {
    const cfg = {{ \Illuminate\Support\Js::from($epiChatConfig) }};
    window.__epiWelcomeSpeech = cfg.welcomeSpeech || '';
    let autoSpeak = true;
    let hasGreetedOnOpen = false;
    let recognition = null;
    let isListening = false;
    let isBusy = false;
    let currentAudioUrl = null;
    let cachedVoices = [];
    // Mode percakapan langsung (hands-free + bisa disela)
    let liveMode = false;
    let liveRec = null;
    let liveBuffer = '';
    let liveInterim = '';
    let liveTimer = null;
    let liveErrors = 0;
    let epiSpeakingFlag = false;
    let speakToken = 0;
    let currentSpeechText = '';
    let askAbort = null;
    let ttsAbort = null;

    function esc(s) {
        return String(s ?? '')
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;');
    }

    function renderMiniMarkdown(text) {
        return esc(text)
            .replace(/\*\*(.+?)\*\*/g, '<b class="text-slate-900">$1</b>')
            .replace(/\*(.+?)\*/g, '<em class="text-slate-500">$1</em>')
            .replace(/`([^`]+)`/g, '<code class="px-1 py-0.5 rounded bg-slate-100 font-mono text-[10.5px] text-rose-700">$1</code>')
            .replace(/\n/g, '<br>');
    }

    function loadBrowserVoices() {
        if (!('speechSynthesis' in window)) return [];
        cachedVoices = window.speechSynthesis.getVoices() || [];
        return cachedVoices;
    }

    if ('speechSynthesis' in window) {
        loadBrowserVoices();
        window.speechSynthesis.onvoiceschanged = loadBrowserVoices;
    }

    /**
     * Pick the most natural Indonesian Female voice available on Laptop/HP.
     * Prioritizes: Microsoft Gadis Online (Natural Neural) -> Google Bahasa Indonesia
     * -> Damayanti (iOS) -> any id-ID female voice.
     */
    function pickIndonesianFemaleVoice() {
        const voices = cachedVoices.length ? cachedVoices : loadBrowserVoices();
        const idVoices = voices.filter(v => {
            const lang = (v.lang || '').toLowerCase();
            const name = (v.name || '').toLowerCase();
            return lang.startsWith('id') || lang === 'id-id' || /indonesia/i.test(name);
        });
        if (!idVoices.length) return null;

        // Exclude male voices
        const nonMale = idVoices.filter(v => !/(ardi|andika|male|laki|pria)/i.test(v.name || ''));
        const pool = nonMale.length ? nonMale : idVoices;

        const priorityPatterns = [
            /gadis.*online|gadis.*natural|microsoft gadis/i,        // Windows Edge Neural (best)
            /gadis/i,                                                  // Microsoft Gadis
            /google bahasa indonesia|google indonesia/i,              // Google TTS
            /damayanti/i,                                              // iOS/macOS
            /wavenet|neural|female|perempuan|wanita|siti|putri|ayu/i, // Any natural female
        ];
        for (const pat of priorityPatterns) {
            const match = pool.find(v => pat.test(v.name || ''));
            if (match) return match;
        }
        return pool[0];
    }

    /**
     * Cek apakah ada suara Indonesia native di browser.
     * Jika tidak ada, tunjukkan prompt download/pasang suara.
     */
    function checkIndonesianVoiceAvailable() {
        const voice = pickIndonesianFemaleVoice();
        const warning = document.getElementById('epi-voice-warning');
        const guide = document.getElementById('epi-voice-guide');
        if (!voice) {
            if (warning) warning.classList.remove('hidden');
            if (guide) guide.classList.remove('hidden');
            return false;
        }
        if (warning) warning.classList.add('hidden');
        if (guide) guide.classList.add('hidden');
        return true;
    }

    /**
     * Panduan pasang suara Indonesia native (Microsoft Gadis) di Windows.
     */
    function showVoiceInstallGuide() {
        alert(
            'Suara Indonesia native (Microsoft Gadis) tidak ditemukan di browser ini.\n\n' +
            'CARA PASANG:\n' +
            '1. Buka Pengaturan Windows (Win + I)\n' +
            '2. Pergi ke Waktu & bahasa > Bahasa & wilayah\n' +
            '3. Klik "Tambahkan bahasa" dan cari "Indonesia"\n' +
            '4. Pasang bahasa Indonesia, lalu unduh paket suara (Speech)\n' +
            '5. Refresh halaman ini dan pilih suara "Microsoft Gadis Online"\n\n' +
            'Atau gunakan mode "Server" untuk suara Indonesia dari server.'
        );
    }

    function setSpeakingUi(active) {
        epiSpeakingFlag = active;
        if (liveMode) {
            setLiveStatus(active ? 'EPI sedang menjawab — Anda bisa menyela kapan saja' : 'EPI mendengarkan Anda — bicara saja, tanpa tombol');
        }
        document.getElementById('epi-speaking-dot')?.classList.toggle('hidden', !active);
        document.getElementById('epi-stop-voice-btn')?.classList.toggle('hidden', !active);
    }

    window.stopEpiSpeaking = function () {
        speakToken++;
        try { ttsAbort?.abort(); } catch (_e) {}
        ttsAbort = null;
        if ('speechSynthesis' in window) {
            try { window.speechSynthesis.cancel(); } catch (_e) {}
        }
        const player = document.getElementById('epi-audio-player');
        if (player) {
            // Lepas seluruh handler sebelum menghentikan audio agar onerror tidak memicu suara ganda
            player.onplay = null;
            player.onended = null;
            player.onerror = null;
            try { player.pause(); } catch (_e) {}
            player.removeAttribute('src');
            try { player.load(); } catch (_e) {}
        }
        if (currentAudioUrl) {
            URL.revokeObjectURL(currentAudioUrl);
            currentAudioUrl = null;
        }
        setSpeakingUi(false);
    };

    function normalizeEnglishForBrowserTts(text) {
        const rules = [
            [/\bchromating\b/gi, 'kromeiting'], [/\bchromate\b/gi, 'kromeit'],
            [/\byellow\b/gi, 'yelou'], [/\bblack\b/gi, 'blek'], [/\bblue\b/gi, 'blu'], [/\bclear\b/gi, 'klir'],
            [/\bsealing\b/gi, 'siling'], [/\bsealer\b/gi, 'siler'],
            [/\bpassivation\b/gi, 'pasiveisyen'], [/\bbrightener\b/gi, 'braitener'],
            [/\bdegreasing\b/gi, 'digrising'], [/\bpickling\b/gi, 'pikling'], [/\bplating\b/gi, 'pleting'],
            [/\brack\b/gi, 'rek'], [/\bbarrel\b/gi, 'berel'], [/\bchrome\b/gi, 'krom'], [/\bzinc\b/gi, 'zing'], [/\bnickel\b/gi, 'nikel'],
            [/\bpreventive\b/gi, 'priventif'], [/\bcorrective\b/gi, 'korektif'], [/\bmaintenance\b/gi, 'meintenens'],
            [/\bcheck\s*sheet\b/gi, 'cek sit'], [/\bschedule\b/gi, 'skejul'], [/\bdowntime\b/gi, 'daun taim'],
            [/\bfinish\s+good\b/gi, 'finis gud'], [/\bincoming\b/gi, 'inkaming'], [/\bquality\b/gi, 'kwaliti'],
        ];
        let out = String(text || '');
        for (const [rx, rep] of rules) out = out.replace(rx, rep);
        return out;
    }

    function speakWithBrowserFemale(text, token) {
        if (token !== undefined && token !== speakToken) return;
        if (!('speechSynthesis' in window)) {
            setSpeakingUi(false);
            return;
        }
        // Pastikan audio server benar-benar berhenti agar tidak pernah bertumpuk (double voice)
        const player = document.getElementById('epi-audio-player');
        if (player) {
            player.onplay = null;
            player.onended = null;
            player.onerror = null;
            try { player.pause(); } catch (_e) {}
        }
        const voice = pickIndonesianFemaleVoice();
        if (!voice) {
            showVoiceInstallGuide();
        }
        window.speechSynthesis.cancel();
        const utter = new SpeechSynthesisUtterance(normalizeEnglishForBrowserTts(text));
        utter.lang = 'id-ID';
        if (voice) utter.voice = voice;
        utter.rate = 1.0;
        utter.pitch = 1.02;
        utter.volume = 1.0;
        utter.onstart = () => { if (token === undefined || token === speakToken) setSpeakingUi(true); };
        utter.onend = () => { if (token === undefined || token === speakToken) setSpeakingUi(false); };
        utter.onerror = () => { if (token === undefined || token === speakToken) setSpeakingUi(false); };
        window.speechSynthesis.speak(utter);
    }

    async function speakWithServerFemale(text, token) {
        const resp = await fetch(cfg.ttsUrl, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'Accept': 'audio/mpeg, application/json',
                'X-CSRF-TOKEN': cfg.csrf,
                'X-Requested-With': 'XMLHttpRequest',
            },
            body: JSON.stringify({ text }),
            signal: ttsAbort?.signal,
        });
        if (token !== speakToken) return;
        if (!resp.ok || !(resp.headers.get('content-type') || '').includes('audio')) {
            throw new Error('Server TTS unavailable');
        }
        const blob = await resp.blob();
        if (token !== speakToken) return; // sudah disela / dibatalkan

        // Pastikan speechSynthesis browser mati total sebelum memutar MP3 server
        if ('speechSynthesis' in window) {
            try { window.speechSynthesis.cancel(); } catch (_e) {}
        }

        const player = document.getElementById('epi-audio-player');
        if (!player) throw new Error('Audio element missing');

        player.onplay = null;
        player.onended = null;
        player.onerror = null;
        try { player.pause(); } catch (_e) {}

        if (currentAudioUrl) {
            URL.revokeObjectURL(currentAudioUrl);
            currentAudioUrl = null;
        }
        currentAudioUrl = URL.createObjectURL(blob);
        player.src = currentAudioUrl;

        await new Promise((resolve, reject) => {
            player.onplay = () => {
                if (token === speakToken) setSpeakingUi(true);
            };
            player.onended = () => {
                if (token === speakToken) setSpeakingUi(false);
                resolve();
            };
            player.onerror = () => {
                if (token === speakToken) {
                    setSpeakingUi(false);
                    reject(new Error('Audio playback failed'));
                } else {
                    resolve();
                }
            };
            const playPromise = player.play();
            if (playPromise && typeof playPromise.catch === 'function') {
                playPromise.catch((err) => reject(err));
            }
        });
    }

    window.speakEpiText = async function (text) {
        if (!text) return;
        window.stopEpiSpeaking();

        const token = speakToken;
        currentSpeechText = text;
        ttsAbort = new AbortController();
        const mode = document.getElementById('epi-voice-mode')?.value || 'server';

        if (mode === 'browser') {
            speakWithBrowserFemale(text, token);
            return;
        }

        // Mode Server / Auto: putar suara neural id-ID-GadisNeural dari server.
        // Fallback ke browser hanya terjadi 1 kali jika server benar-benar gagal & token masih aktif.
        try {
            setSpeakingUi(true);
            await speakWithServerFemale(text, token);
        } catch (err) {
            if (token !== speakToken) return;
            if (err && err.name === 'AbortError') return;
            speakWithBrowserFemale(text, token);
        }
    };

    window.toggleEpiAutoSpeak = function () {
        autoSpeak = !autoSpeak;
        document.getElementById('epi-vol-on')?.classList.toggle('hidden', !autoSpeak);
        document.getElementById('epi-vol-off')?.classList.toggle('hidden', autoSpeak);
        if (!autoSpeak) window.stopEpiSpeaking();
    };

    function updateContextBanner() {
        const lbl = document.getElementById('epi-context-label');
        if (!lbl) return;
        const ctx = typeof window.getEpindoActiveContext === 'function' ? window.getEpindoActiveContext() : null;
        if (ctx) {
            lbl.textContent = `Scope aktif: ${ctx.line === 'ALL' ? 'Semua 6 Line' : 'Line ' + ctx.line} • Bln ${ctx.month}/${ctx.year}`;
        }
    }

    window.toggleEpiChat = function (open) {
        const panel = document.getElementById('epi-chat-panel');
        const launcher = document.getElementById('epi-chat-launcher');
        if (!panel || !launcher) return;
        const shouldOpen = typeof open === 'boolean' ? open : panel.classList.contains('hidden');
        panel.classList.toggle('hidden', !shouldOpen);
        launcher.classList.toggle('hidden', shouldOpen);
        if (shouldOpen) {
            updateContextBanner();
            document.getElementById('epi-chat-input')?.focus();
            if (autoSpeak && !hasGreetedOnOpen && cfg.welcomeSpeech) {
                hasGreetedOnOpen = true;
                window.speakEpiText(cfg.welcomeSpeech);
            }
        } else {
            window.stopEpiMic(false);
            window.stopEpiSpeaking();
        }
    };

    function appendUserBubble(text) {
        const box = document.getElementById('epi-chat-messages');
        if (!box) return;
        const div = document.createElement('div');
        div.className = 'flex justify-end';
        div.innerHTML = `<div class="max-w-[85%] bg-[#4e73df] text-white rounded-2xl rounded-tr-sm px-3.5 py-2 text-xs shadow-2xs leading-relaxed">${esc(text)}</div>`;
        box.appendChild(div);
        box.scrollTop = box.scrollHeight;
    }

    function appendTypingBubble() {
        const box = document.getElementById('epi-chat-messages');
        if (!box) return null;
        const div = document.createElement('div');
        div.id = 'epi-typing-indicator';
        div.className = 'flex items-start gap-2';
        div.innerHTML = `
            <div class="w-7 h-7 rounded-full bg-[#4e73df] text-white text-[10px] font-extrabold flex items-center justify-center shrink-0">EPI</div>
            <div class="bg-white border border-[#e3e6f0] rounded-2xl rounded-tl-sm px-3.5 py-2 text-xs text-slate-400 animate-pulse">
                EPI sedang menganalisa data API EPINDO...
            </div>
        `;
        box.appendChild(div);
        box.scrollTop = box.scrollHeight;
        return div;
    }

    function appendEpiBubble(data) {
        const box = document.getElementById('epi-chat-messages');
        if (!box) return;

        const highlightsHtml = (data.highlights || []).length ? `
            <div class="grid grid-cols-2 gap-1.5 pt-1">
                ${data.highlights.map(h => `
                    <div class="px-2 py-1 rounded bg-[#f8f9fc] border border-[#e3e6f0]">
                        <div class="text-[9px] text-slate-500 font-semibold">${esc(h.label)}</div>
                        <div class="text-[11px] font-mono font-extrabold text-slate-800">${esc(h.value)}</div>
                    </div>
                `).join('')}
            </div>
        ` : '';

        const apisHtml = (data.apis_used || []).map(a => `<span class="px-1.5 py-0.5 rounded bg-slate-100 text-slate-500 font-mono text-[9px]">API: ${esc(a)}</span>`).join(' ');

        const suggHtml = (data.suggested_questions || []).length ? `
            <div class="flex flex-wrap gap-1 pt-1">
                ${data.suggested_questions.map(sq => `<button type="button" data-epi-suggest="${esc(sq)}" class="epi-suggest-btn px-2 py-0.5 rounded-full bg-blue-50 hover:bg-blue-100 text-[#4e73df] border border-blue-200 text-[10px] font-bold transition">${esc(sq)}</button>`).join('')}
            </div>
        ` : '';

        const div = document.createElement('div');
        div.className = 'flex items-start gap-2';
        div.innerHTML = `
            <div class="w-7 h-7 rounded-full bg-[#4e73df] text-white text-[10px] font-extrabold flex items-center justify-center shrink-0 mt-0.5">EPI</div>
            <div class="max-w-[88%] bg-white border border-[#e3e6f0] rounded-2xl rounded-tl-sm px-3.5 py-2.5 shadow-2xs space-y-2">
                <div class="text-xs text-slate-700 leading-relaxed">${renderMiniMarkdown(data.reply || '')}</div>
                ${highlightsHtml}
                <div class="flex flex-wrap items-center justify-between gap-1.5 pt-1 border-t border-slate-100">
                    <div class="flex flex-wrap items-center gap-1">${apisHtml}
                        ${data.interaction_id ? `
                            <button type="button" data-vote="1" class="epi-fb-btn px-1.5 py-0.5 rounded bg-slate-50 hover:bg-emerald-50 text-slate-500 hover:text-emerald-700 border border-slate-200 text-[10px]" title="Jawaban membantu">👍</button>
                            <button type="button" data-vote="-1" class="epi-fb-btn px-1.5 py-0.5 rounded bg-slate-50 hover:bg-amber-50 text-slate-500 hover:text-amber-700 border border-slate-200 text-[10px]" title="Koreksi / Ajari EPI">👎 Ajari</button>
                        ` : ''}
                    </div>
                    <button type="button" class="epi-replay-btn px-2 py-0.5 rounded bg-emerald-50 hover:bg-emerald-100 text-emerald-700 border border-emerald-200 text-[10px] font-bold transition">
                        🔊 Dengar Suara EPI
                    </button>
                </div>
                ${suggHtml}
            </div>
        `;

        div.querySelector('.epi-replay-btn')?.addEventListener('click', () => window.speakEpiText(data.speech_text || data.reply));
        div.querySelectorAll('.epi-fb-btn').forEach(btn => {
            btn.addEventListener('click', async () => {
                const vote = Number(btn.dataset.vote);
                let correction = null;
                if (vote < 0) {
                    correction = prompt('Ajari EPI jawaban atau info yang benar (opsional):');
                    if (correction === null) return;
                }
                await fetch(cfg.feedbackUrl, {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': cfg.csrf, 'X-Requested-With': 'XMLHttpRequest' },
                    body: JSON.stringify({ interaction_id: data.interaction_id, vote, correction }),
                }).catch(() => {});
                btn.textContent = vote > 0 ? '👍 Tercatat' : '✓ Dipelajari';
                btn.disabled = true;
            });
        });
        div.querySelectorAll('.epi-suggest-btn').forEach(btn => {
            btn.addEventListener('click', () => window.askEpiQuick(btn.dataset.epiSuggest));
        });

        box.appendChild(div);
        box.scrollTop = box.scrollHeight;
    }

    async function sendEpiQuestion(questionText) {
        const text = String(questionText || '').trim();
        if (!text) return;
        if (isBusy && !liveMode) return;
        try { askAbort?.abort(); } catch (_e) {}
        askAbort = new AbortController();

        isBusy = true;
        window.stopEpiSpeaking();
        appendUserBubble(text);
        const typing = appendTypingBubble();

        const ctx = typeof window.getEpindoActiveContext === 'function'
            ? window.getEpindoActiveContext()
            : { year: {{ (int) now('Asia/Jakarta')->year }}, month: {{ (int) now('Asia/Jakarta')->month }}, line: 'ALL', date_from: '', date_to: '' };

        try {
            const resp = await fetch(cfg.askUrl, {
                signal: askAbort.signal,
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': cfg.csrf,
                    'X-Requested-With': 'XMLHttpRequest',
                },
                body: JSON.stringify({
                    message: text,
                    year: ctx.year,
                    month: ctx.month,
                    line: ctx.line,
                    date_from: ctx.date_from || null,
                    date_to: ctx.date_to || null,
                }),
            });
            typing?.remove();
            if (!resp.ok) throw new Error('HTTP ' + resp.status);
            const data = await resp.json();
            appendEpiBubble(data);
            if ((autoSpeak || liveMode) && data.speech_text) {
                window.speakEpiText(data.speech_text);
            }
        } catch (err) {
            if (err && err.name === 'AbortError') { typing?.remove(); return; }
            typing?.remove();
            appendEpiBubble({
                reply: 'Maaf, EPI mengalami kendala koneksi ke server API. Silakan coba lagi ya.',
                speech_text: 'Maaf, Epi mengalami kendala koneksi. Silakan coba lagi ya.',
                apis_used: [],
                highlights: [],
                suggested_questions: ['Bagaimana OEE semua line bulan ini?'],
            });
        } finally {
            isBusy = false;
        }
    }

    window.askEpiQuick = function (q) {
        const input = document.getElementById('epi-chat-input');
        if (input) input.value = '';
        sendEpiQuestion(q);
    };

    // =========================================================================
    // MICROPHONE SPEECH-TO-TEXT (Laptop Chrome/Edge & HP Android/iOS Safari)
    // =========================================================================
    function setMicUi(listening) {
        isListening = listening;
        const btn = document.getElementById('epi-mic-btn');
        const bar = document.getElementById('epi-listening-bar');
        if (btn) {
            btn.className = listening
                ? 'w-11 h-11 rounded-full bg-[#e74a3b] text-white border border-rose-600 flex items-center justify-center shrink-0 animate-pulse shadow-md transition'
                : 'w-11 h-11 rounded-full bg-[#f8f9fc] hover:bg-blue-50 text-[#4e73df] border border-[#d1d3e2] hover:border-[#4e73df] flex items-center justify-center shrink-0 transition active:scale-95';
        }
        bar?.classList.toggle('hidden', !listening);
    }

    window.stopEpiMic = function (submitTranscript) {
        if (liveMode) stopLiveMode();
        if (recognition) {
            try {
                if (submitTranscript) {
                    recognition.stop();
                } else {
                    recognition.abort();
                }
            } catch (_e) {}
        }
        setMicUi(false);
    };

    window.toggleEpiMic = function () {
        if (liveMode) { stopLiveMode(); return; }
        if (isListening) {
            window.stopEpiMic(true);
            return;
        }

        const SpeechRec = window.SpeechRecognition || window.webkitSpeechRecognition;
        if (!SpeechRec) {
            appendEpiBubble({
                reply: 'Browser ini belum mendukung perekaman suara Web Speech. Gunakan **Google Chrome / Microsoft Edge** di Laptop atau **Chrome Android / Safari iOS** di HP, atau ketik pertanyaan langsung di kolom chat.',
                speech_text: '',
                apis_used: [],
                highlights: [],
                suggested_questions: [],
            });
            return;
        }

        window.stopEpiSpeaking();

        let finalText = '';
        recognition = new SpeechRec();
        recognition.lang = 'id-ID';
        recognition.interimResults = true;
        recognition.continuous = false;
        recognition.maxAlternatives = 1;

        const liveEl = document.getElementById('epi-live-transcript');
        if (liveEl) liveEl.textContent = 'Silakan berbicara dalam Bahasa Indonesia...';

        recognition.onstart = () => setMicUi(true);

        recognition.onresult = (event) => {
            let interim = '';
            for (let i = event.resultIndex; i < event.results.length; i++) {
                const tr = event.results[i][0].transcript;
                if (event.results[i].isFinal) {
                    finalText += tr + ' ';
                } else {
                    interim += tr;
                }
            }
            const combined = (finalText + interim).trim();
            if (liveEl && combined) liveEl.textContent = `"${combined}"`;
            const input = document.getElementById('epi-chat-input');
            if (input && combined) input.value = combined;
        };

        recognition.onerror = (event) => {
            setMicUi(false);
            let msg = 'Mikrofon tidak dapat menangkap suara. Coba klik tombol mikrofon lagi ya.';
            if (event.error === 'not-allowed' || event.error === 'service-not-allowed') {
                msg = 'Izin mikrofon ditolak browser. Mohon aktifkan izin mikrofon pada pengaturan situs browser (untuk akses dari HP melalui jaringan lokal, pastikan menggunakan **HTTPS** atau akses via `localhost`).';
            } else if (event.error === 'no-speech') {
                msg = 'Suara belum terdeteksi. Silakan tekan tombol mikrofon dan berbicara lebih dekat ke mic Laptop/HP.';
            }
            appendEpiBubble({
                reply: msg,
                speech_text: '',
                apis_used: [],
                highlights: [],
                suggested_questions: [],
            });
        };

        recognition.onend = () => {
            setMicUi(false);
            const input = document.getElementById('epi-chat-input');
            const toSend = (finalText || input?.value || '').trim();
            if (toSend) {
                if (input) input.value = '';
                sendEpiQuestion(toSend);
            }
        };

        try {
            recognition.start();
        } catch (_e) {
            setMicUi(false);
        }
    };

    // =========================================================================
    // MODE PERCAKAPAN LANGSUNG: mic selalu aktif, kalimat dikirim otomatis saat
    // Anda berhenti bicara, dan Anda bisa menyela EPI (EPI langsung diam).
    // =========================================================================
    const STOP_WORDS = /^(stop|berhenti|diam|tunggu|sebentar|cukup|tunggu dulu|sebentar dulu|oke stop|ya stop)[.!? ]*$/i;

    function normWords(s) {
        return String(s).toLowerCase().replace(/[^a-z0-9\s]/g, ' ').split(/\s+/).filter(w => w.length > 2);
    }

    // Cegah EPI menyela dirinya sendiri: abaikan hasil yang mirip teks yang sedang diucapkan.
    function isEcho(heard) {
        if (!currentSpeechText) return false;
        const spoken = new Set(normWords(currentSpeechText));
        const words = normWords(heard);
        if (!words.length) return false;
        return words.filter(w => spoken.has(w)).length / words.length >= 0.7;
    }

    function setLiveStatus(title, transcript) {
        const t = document.getElementById('epi-listen-title');
        if (t) t.textContent = title;
        const l = document.getElementById('epi-live-transcript');
        if (l && transcript !== undefined) l.textContent = transcript;
    }

    function setLiveBtn(on) {
        const b = document.getElementById('epi-live-btn');
        if (!b) return;
        b.className = on
            ? 'px-2 py-0.5 rounded-full bg-[#e74a3b] border border-rose-600 text-[10.5px] font-bold text-white animate-pulse shrink-0'
            : 'px-2 py-0.5 rounded-full bg-white border border-[#d1d3e2] text-[10.5px] font-bold text-slate-700 hover:border-[#4e73df] transition shrink-0';
        b.textContent = on ? '🗣 Percakapan: AKTIF' : '🗣 Percakapan Langsung';
    }

    function flushLive() {
        const text = (liveBuffer + ' ' + liveInterim).trim();
        liveBuffer = '';
        liveInterim = '';
        if (!text) return;
        if (STOP_WORDS.test(text)) {
            setLiveStatus('EPI mendengarkan Anda — silakan lanjutkan', '"' + text + '" → EPI berhenti');
            return;
        }
        setLiveStatus('EPI memproses ucapan Anda...', '"' + text + '"');
        sendEpiQuestion(text);
    }

    function launchLiveRec() {
        if (!liveMode) return;
        const SpeechRec = window.SpeechRecognition || window.webkitSpeechRecognition;
        liveRec = new SpeechRec();
        liveRec.lang = 'id-ID';
        liveRec.continuous = true;
        liveRec.interimResults = true;
        liveRec.maxAlternatives = 1;

        liveRec.onstart = () => {
            liveErrors = 0;
            setMicUi(true);
            if (!epiSpeakingFlag) setLiveStatus('EPI mendengarkan Anda — bicara saja, tanpa tombol', 'Silakan berbicara...');
        };

        liveRec.onresult = (event) => {
            let finals = '';
            let interim = '';
            for (let i = event.resultIndex; i < event.results.length; i++) {
                const tr = event.results[i][0].transcript;
                if (event.results[i].isFinal) finals += tr + ' ';
                else interim += tr;
            }
            const heard = (finals + interim).trim();
            if (!heard) return;

            if (epiSpeakingFlag) {
                if (heard.length < 3 || isEcho(heard)) return; // gema suara EPI sendiri
                // Disela: EPI langsung berhenti dan mendengarkan.
                window.stopEpiSpeaking();
                try { askAbort?.abort(); } catch (_e) {}
                setLiveStatus('Anda menyela — EPI berhenti dan mendengarkan', '');
            }

            if (finals) liveBuffer = (liveBuffer + ' ' + finals).trim();
            liveInterim = interim;
            setLiveStatus('EPI mendengarkan Anda...', '"' + (liveBuffer + ' ' + liveInterim).trim() + '"');

            clearTimeout(liveTimer);
            // Jawab otomatis 5 detik setelah penanya berhenti bicara.
            liveTimer = setTimeout(flushLive, 5000);
        };

        liveRec.onerror = (event) => {
            if (event.error === 'not-allowed' || event.error === 'service-not-allowed') {
                stopLiveMode();
                appendEpiBubble({
                    reply: 'Izin mikrofon ditolak browser, jadi mode percakapan langsung dimatikan. Aktifkan izin mikrofon pada pengaturan situs (akses dari HP perlu **HTTPS** atau `localhost`).',
                    speech_text: '', apis_used: [], highlights: [], suggested_questions: [],
                });
                return;
            }
            if (event.error === 'network' && ++liveErrors > 5) {
                stopLiveMode();
                appendEpiBubble({
                    reply: 'Pengenalan suara browser tidak bisa terhubung (butuh internet). Mode percakapan langsung dimatikan.',
                    speech_text: '', apis_used: [], highlights: [], suggested_questions: [],
                });
            }
        };

        // Browser menghentikan recognition setiap beberapa saat; nyalakan lagi otomatis.
        liveRec.onend = () => {
            if (liveMode) setTimeout(launchLiveRec, 300);
        };

        try { liveRec.start(); } catch (_e) { if (liveMode) setTimeout(launchLiveRec, 600); }
    }

    function stopLiveMode() {
        liveMode = false;
        clearTimeout(liveTimer);
        liveBuffer = '';
        liveInterim = '';
        if (liveRec) {
            liveRec.onend = null;
            try { liveRec.abort(); } catch (_e) {}
            liveRec = null;
        }
        setMicUi(false);
        setLiveBtn(false);
        setLiveStatus('EPI mendengarkan suara Anda (Bahasa Indonesia)...', 'Silakan berbicara sekarang...');
    }

    window.toggleEpiLive = function () {
        if (liveMode) { stopLiveMode(); return; }

        const SpeechRec = window.SpeechRecognition || window.webkitSpeechRecognition;
        if (!SpeechRec) {
            appendEpiBubble({
                reply: 'Browser ini belum mendukung pengenalan suara. Gunakan **Google Chrome / Microsoft Edge** untuk mode percakapan langsung.',
                speech_text: '', apis_used: [], highlights: [], suggested_questions: [],
            });
            return;
        }
        if (isListening && recognition) { try { recognition.abort(); } catch (_e) {} }

        liveMode = true;
        liveErrors = 0;
        setLiveBtn(true);
        document.getElementById('epi-listening-bar')?.classList.remove('hidden');
        setLiveStatus('EPI mendengarkan Anda — bicara saja, tanpa tombol', 'Tip: pakai headset agar suara EPI tidak terdengar mic.');
        launchLiveRec();
    };

    document.addEventListener('DOMContentLoaded', () => {
        document.getElementById('epi-chat-form')?.addEventListener('submit', (e) => {
            e.preventDefault();
            const input = document.getElementById('epi-chat-input');
            const q = input?.value?.trim() || '';
            if (!q) return;
            input.value = '';
            sendEpiQuestion(q);
        });
    });
})();
</script>
