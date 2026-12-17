@extends('layouts.erp')

@section('title', 'Portal Manager EPINDO (Home SPV) — 21 Modul Operasional & Asakai')

@section('content')
@php
    $hour = (int) now()->format('G');
    $sapaan = $hour < 11 ? 'Selamat Pagi' : ($hour < 15 ? 'Selamat Siang' : ($hour < 18 ? 'Selamat Sore' : 'Selamat Malam'));
    $monthsList = [
        1 => 'Januari', 2 => 'Februari', 3 => 'Maret', 4 => 'April',
        5 => 'Mei', 6 => 'Juni', 7 => 'Juli', 8 => 'Agustus',
        9 => 'September', 10 => 'Oktober', 11 => 'November', 12 => 'Desember',
    ];
    $ov = $portal['overall'];
    $modulesPayload = [
        'modules' => collect($portal['all_modules'])->keyBy('id')->all(),
        'asakaiSpeech' => $portal['asakai_speech'],
        'year' => $portal['year'],
        'month' => $portal['month'],
    ];
    $sectionDefs = [
        'production' => [
            'title' => 'Line Produksi & Subcon',
            'badge' => '8 Modul',
            'desc' => 'Status live OEE, kedatangan material customer, kepatuhan QCPC & NG setiap line plating.',
            'icon' => 'factory',
            'color' => 'text-[#4e73df]',
        ],
        'operations' => [
            'title' => 'Operasional, Engineering & Support',
            'badge' => '8 Modul',
            'desc' => 'Warehouse CSO, Delivery, Lab Chemical, Maintenance SPP, Utility, Quality, Purchasing & HR/GA.',
            'icon' => 'settings-2',
            'color' => 'text-cyan-600',
        ],
        'management' => [
            'title' => 'Manajemen, Asakai & Sistem',
            'badge' => '5 Modul',
            'desc' => 'Briefing pagi Asakai bersuara, Management System ISO/OPAC, Marketing Forecast, EPI chat & Pengaturan.',
            'icon' => 'compass',
            'color' => 'text-indigo-600',
        ],
    ];
@endphp

<div class="space-y-6" id="manager-portal-root">
    {{-- =================================================================== --}}
    {{-- 1. HERO EXECUTIVE COMMAND BANNER (EYE-CATCHING & COMMUNICATIVE)     --}}
    {{-- =================================================================== --}}
    <div class="relative overflow-hidden rounded-2xl bg-gradient-to-br from-[#2e59d9] via-[#4e73df] to-[#224abe] text-white shadow-[0_14px_38px_rgba(46,89,217,0.32)] p-5 sm:p-6">
        {{-- Subtle Decorative Shapes --}}
        <div class="pointer-events-none absolute -top-20 -right-20 w-72 h-72 rounded-full bg-white/10 blur-2xl"></div>
        <div class="pointer-events-none absolute -bottom-24 left-1/3 w-80 h-80 rounded-full bg-cyan-300/15 blur-3xl"></div>

        <div class="relative z-10 space-y-5">
            <div class="flex flex-wrap items-start justify-between gap-4">
                <div class="space-y-1.5 max-w-2xl">
                    <div class="inline-flex items-center gap-2 px-2.5 py-1 rounded-full bg-white/15 backdrop-blur-xs border border-white/25 text-[10.5px] font-bold tracking-wide">
                        <span class="w-2 h-2 rounded-full bg-[#1cc88a] animate-pulse"></span>
                        PORTAL MANAGER EPINDO EAISY • 21 MODUL TERINTEGRASI
                    </div>
                    <h1 class="text-xl sm:text-2xl font-extrabold tracking-tight">
                        {{ $sapaan }}, {{ auth()->user()->name }} 👋
                    </h1>
                    <p class="text-xs sm:text-[13px] text-blue-100 leading-relaxed">
                        Pantau kesehatan <b>6 Line Plating</b>, pasokan <b>Material Customer</b>, kepatuhan <b>QCPC</b>, <b>SPP Maintenance</b>, hingga briefing pagi <b>Asakai</b> dalam satu layar interaktif — cukup klik kartu modul atau tanya langsung lewat suara ke <b>EPI chat</b>.
                    </p>
                </div>

                {{-- Period Selector + Quick Voice Asakai & EPI Actions --}}
                <div class="flex flex-wrap items-center gap-2">
                    <form method="GET" action="{{ route('manager.home-spv') }}" class="flex items-center gap-1.5 bg-white/15 backdrop-blur-xs border border-white/25 rounded-lg px-2.5 py-1.5">
                        <span class="text-[11px] font-semibold text-blue-100">Bulan:</span>
                        <select name="month" onchange="this.form.submit()" class="bg-transparent text-white text-xs font-extrabold focus:outline-none cursor-pointer">
                            @foreach($monthsList as $mNum => $mLabel)
                                <option value="{{ $mNum }}" class="text-slate-800" @selected($portal['month'] === $mNum)>{{ $mLabel }} {{ $portal['year'] }}</option>
                            @endforeach
                        </select>
                    </form>

                    <button type="button" onclick="playAsakaiBriefing()"
                        class="px-3.5 py-2 rounded-lg bg-[#1cc88a] hover:bg-[#17a673] text-white text-xs font-extrabold flex items-center gap-1.5 shadow-md transition active:scale-95">
                        <i data-lucide="volume-2" class="w-4 h-4"></i>
                        Bacakan Asakai (EPI)
                    </button>

                    <button type="button" onclick="toggleEpiChat(true)"
                        class="px-3.5 py-2 rounded-lg bg-white text-[#4e73df] hover:bg-blue-50 text-xs font-extrabold flex items-center gap-1.5 shadow-md transition active:scale-95">
                        <i data-lucide="mic" class="w-4 h-4"></i>
                        Tanya EPI chat
                    </button>
                </div>
            </div>

            {{-- 4 Glassmorphic Live Plant Pulse Cards --}}
            <div class="grid grid-cols-2 lg:grid-cols-4 gap-3">
                <a href="{{ route('surat-perintaan-perbaikan.index') }}" class="group p-3.5 rounded-xl bg-white/12 hover:bg-white/20 backdrop-blur-xs border border-white/20 transition">
                    <div class="flex items-center justify-between text-[10.5px] font-bold text-blue-100 uppercase">
                        <span>Plant OEE ({{ $portal['month_name'] }})</span>
                        <i data-lucide="gauge" class="w-4 h-4 text-blue-200 group-hover:scale-110 transition"></i>
                    </div>
                    <div class="text-2xl font-extrabold font-mono mt-1">{{ number_format($ov['oee'], 1) }}%</div>
                    <div class="text-[10.5px] text-blue-100/90 mt-0.5">
                        A {{ number_format($ov['availability'], 0) }}% • P {{ number_format($ov['performance'], 0) }}% • Q {{ number_format($ov['quality'], 1) }}%
                    </div>
                </a>

                <div onclick="openPortalModule('warehouse-cso')" class="cursor-pointer group p-3.5 rounded-xl bg-white/12 hover:bg-white/20 backdrop-blur-xs border border-white/20 transition">
                    <div class="flex items-center justify-between text-[10.5px] font-bold text-blue-100 uppercase">
                        <span>Material Customer</span>
                        <i data-lucide="truck" class="w-4 h-4 text-cyan-200 group-hover:scale-110 transition"></i>
                    </div>
                    <div class="text-2xl font-extrabold font-mono mt-1">{{ number_format($portal['avg_incoming_pct'], 1) }}%</div>
                    <div class="text-[10.5px] text-blue-100/90 mt-0.5">
                        {{ $portal['starving_lines_count'] > 0 ? $portal['starving_lines_count'].' line berisiko slow (tunggu cust.)' : 'Pasokan customer stabil' }}
                    </div>
                </div>

                <div onclick="openPortalModule('quality')" class="cursor-pointer group p-3.5 rounded-xl bg-white/12 hover:bg-white/20 backdrop-blur-xs border border-white/20 transition">
                    <div class="flex items-center justify-between text-[10.5px] font-bold text-blue-100 uppercase">
                        <span>Kepatuhan QCPC</span>
                        <i data-lucide="flask-conical" class="w-4 h-4 text-amber-200 group-hover:scale-110 transition"></i>
                    </div>
                    <div class="text-2xl font-extrabold font-mono mt-1">{{ number_format($portal['overall_qcpc_pct'], 1) }}%</div>
                    <div class="text-[10.5px] text-blue-100/90 mt-0.5">
                        Chemical, pH, Temp &amp; Ampere (4.2-1D-4)
                    </div>
                </div>

                <div onclick="openPortalModule('asakai')" class="cursor-pointer group p-3.5 rounded-xl bg-white/12 hover:bg-white/20 backdrop-blur-xs border border-white/20 transition">
                    <div class="flex items-center justify-between text-[10.5px] font-bold text-blue-100 uppercase">
                        <span>Safety • 5S • SPP</span>
                        <i data-lucide="shield-check" class="w-4 h-4 text-emerald-200 group-hover:scale-110 transition"></i>
                    </div>
                    <div class="text-2xl font-extrabold font-mono mt-1">{{ number_format($portal['safety_pct'], 0) }}% <span class="text-sm font-bold text-blue-100">/ {{ number_format($portal['five_s_score'], 1) }}</span></div>
                    <div class="text-[10.5px] text-blue-100/90 mt-0.5">
                        {{ $portal['overdue_spp_count'] }} SPP Overdue • {{ $portal['total_downtime_hours'] }} Jam Downtime
                    </div>
                </div>
            </div>
        </div>
    </div>

    {{-- =================================================================== --}}
    {{-- 2. SMART COMMUNICATIVE PLANT ALERTS STRIP                           --}}
    {{-- =================================================================== --}}
    @if(!empty($portal['smart_alerts']))
        <div class="grid grid-cols-1 md:grid-cols-3 gap-3">
            @foreach($portal['smart_alerts'] as $al)
                @php
                    $alClasses = match ($al['severity']) {
                        'rose' => 'bg-rose-50 border-rose-200 border-l-rose-500 text-rose-900',
                        'amber' => 'bg-amber-50 border-amber-200 border-l-amber-500 text-amber-900',
                        default => 'bg-indigo-50 border-indigo-200 border-l-indigo-500 text-indigo-900',
                    };
                    $alIcon = match ($al['severity']) {
                        'rose' => 'alert-octagon',
                        'amber' => 'flask-conical',
                        default => 'wrench',
                    };
                @endphp
                <div onclick="{{ $al['line'] !== 'ALL' ? "openPortalModule('".strtolower($al['line'] === 'PHC' ? 'phc1' : $al['line'])."')" : "openPortalModule('maintenance')" }}"
                    class="cursor-pointer rounded-xl border border-l-4 {{ $alClasses }} px-4 py-3 flex items-start gap-3 hover:shadow-sm transition">
                    <i data-lucide="{{ $alIcon }}" class="w-4 h-4 shrink-0 mt-0.5"></i>
                    <div class="min-w-0">
                        <div class="text-xs font-extrabold leading-snug">{{ $al['title'] }}</div>
                        <div class="text-[11px] opacity-85 leading-snug mt-0.5">{{ $al['detail'] }}</div>
                    </div>
                </div>
            @endforeach
        </div>
    @endif

    {{-- =================================================================== --}}
    {{-- 3. INTERACTIVE SEARCH & CATEGORY FILTER BAR                         --}}
    {{-- =================================================================== --}}
    <div class="bg-white rounded-xl border border-[#e3e6f0] p-3.5 shadow-2xs flex flex-wrap items-center justify-between gap-3">
        <div class="flex items-center gap-1.5 flex-wrap" id="portal-cat-filters">
            <button type="button" data-portal-cat="all" class="portal-cat-btn px-3 py-1.5 rounded-lg text-xs font-bold bg-[#4e73df] text-white border border-[#4e73df] transition">
                Semua Modul (21)
            </button>
            <button type="button" data-portal-cat="production" class="portal-cat-btn px-3 py-1.5 rounded-lg text-xs font-bold bg-[#f8f9fc] text-slate-600 border border-[#d1d3e2] hover:border-[#4e73df] hover:text-[#4e73df] transition">
                Line Produksi &amp; Subcon (8)
            </button>
            <button type="button" data-portal-cat="operations" class="portal-cat-btn px-3 py-1.5 rounded-lg text-xs font-bold bg-[#f8f9fc] text-slate-600 border border-[#d1d3e2] hover:border-[#4e73df] hover:text-[#4e73df] transition">
                Operasional &amp; Plant (8)
            </button>
            <button type="button" data-portal-cat="management" class="portal-cat-btn px-3 py-1.5 rounded-lg text-xs font-bold bg-[#f8f9fc] text-slate-600 border border-[#d1d3e2] hover:border-[#4e73df] hover:text-[#4e73df] transition">
                Manajemen &amp; Asakai (5)
            </button>
        </div>

        <div class="relative w-full sm:w-72">
            <i data-lucide="search" class="w-4 h-4 text-slate-400 absolute left-3 top-1/2 -translate-y-1/2"></i>
            <input type="text" id="portal-search-input" placeholder="Cari modul (PZ6, Chemical, Asakai...)"
                class="w-full pl-9 pr-3 py-1.5 bg-[#f8f9fc] border border-[#d1d3e2] rounded-lg text-xs text-slate-700 focus:outline-none focus:bg-white focus:border-[#4e73df]">
        </div>
    </div>

    {{-- =================================================================== --}}
    {{-- 4. ALL 21 MODULES — 3 ORGANIZED INTERACTIVE SECTIONS                --}}
    {{-- =================================================================== --}}
    @foreach($sectionDefs as $secKey => $sec)
        <section class="portal-section space-y-3" data-section-cat="{{ $secKey }}">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <div class="flex items-center gap-2">
                    <i data-lucide="{{ $sec['icon'] }}" class="w-4 h-4 {{ $sec['color'] }}"></i>
                    <h2 class="text-sm font-extrabold text-slate-800">{{ $sec['title'] }}</h2>
                    <span class="px-2 py-0.5 rounded-full bg-slate-100 text-slate-600 border border-slate-200 text-[10px] font-bold">{{ $sec['badge'] }}</span>
                </div>
                <p class="text-[11px] text-slate-500">{{ $sec['desc'] }}</p>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
                @foreach($portal['sections'][$secKey] as $mod)
                    <div data-portal-card="1"
                        data-cat="{{ $mod['category'] }}"
                        data-search="{{ strtolower($mod['title'].' '.$mod['subtitle'].' '.$mod['code'].' '.$mod['hint']) }}"
                        onclick="{{ !empty($mod['open_epi_directly']) ? 'toggleEpiChat(true)' : "openPortalModule('".$mod['id']."')" }}"
                        class="group cursor-pointer bg-white rounded-xl border border-[#e3e6f0] hover:border-[#4e73df]/60 shadow-2xs hover:shadow-[0_10px_28px_rgba(78,115,223,0.14)] hover:-translate-y-1 transition-all duration-200 overflow-hidden flex flex-col justify-between">

                        {{-- Top Accent Strip --}}
                        <div class="h-1.5 w-full bg-gradient-to-r {{ $mod['gradient'] }}"></div>

                        <div class="p-4 space-y-3 flex-1 flex flex-col justify-between">
                            {{-- Icon + Title + Live Metric --}}
                            <div class="space-y-2.5">
                                <div class="flex items-start justify-between gap-2">
                                    <div class="flex items-center gap-2.5 min-w-0">
                                        <div class="w-11 h-11 rounded-xl bg-gradient-to-br {{ $mod['gradient'] }} text-white flex items-center justify-center shadow-sm shrink-0 group-hover:scale-105 transition">
                                            <i data-lucide="{{ $mod['icon'] }}" class="w-5 h-5"></i>
                                        </div>
                                        <div class="min-w-0">
                                            <div class="text-sm font-extrabold text-slate-800 group-hover:text-[#4e73df] transition truncate">{{ $mod['title'] }}</div>
                                            <div class="text-[10.5px] text-slate-500 leading-tight line-clamp-1">{{ $mod['subtitle'] }}</div>
                                        </div>
                                    </div>
                                </div>

                                {{-- Primary Metric + Live Status Pill --}}
                                <div class="flex items-end justify-between gap-2 pt-1">
                                    <div>
                                        <div class="text-[9.5px] font-bold uppercase tracking-wider text-slate-400">{{ $mod['primary_label'] }}</div>
                                        <div class="text-xl font-extrabold font-mono text-slate-900 leading-none mt-0.5">{{ $mod['primary_metric'] }}</div>
                                    </div>
                                    <span class="px-2 py-0.5 rounded-md border text-[9.5px] font-bold {{ $mod['status_badge'] }} shrink-0">
                                        {{ $mod['status_label'] }}
                                    </span>
                                </div>

                                {{-- Communicative Plain-Indonesian Hint --}}
                                <p class="text-[11px] text-slate-600 bg-[#f8f9fc] border border-[#e3e6f0] rounded-lg px-2.5 py-1.5 leading-snug">
                                    {{ $mod['hint'] }}
                                </p>
                            </div>

                            {{-- 3 Mini Stat Chips --}}
                            <div class="grid grid-cols-3 gap-1.5 pt-1 border-t border-slate-100">
                                @foreach($mod['mini_stats'] as $ms)
                                    <div class="text-center rounded bg-slate-50 py-1 px-1">
                                        <div class="text-[8.5px] font-semibold text-slate-400 uppercase truncate">{{ $ms['label'] }}</div>
                                        <div class="text-[10.5px] font-mono font-extrabold text-slate-700 truncate">{{ $ms['value'] }}</div>
                                    </div>
                                @endforeach
                            </div>
                        </div>
                    </div>
                @endforeach
            </div>
        </section>
    @endforeach
</div>

{{-- ======================================================================= --}}
{{-- EXECUTIVE MODULE QUICK-BRIEF MODAL (INTERACTIVE & VOICE-ENABLED)        --}}
{{-- ======================================================================= --}}
<div id="portal-module-modal" class="hidden fixed inset-0 z-50 bg-slate-900/55 backdrop-blur-[2px] flex items-center justify-center p-3 sm:p-5">
    <div class="bg-white rounded-2xl shadow-2xl border border-[#e3e6f0] w-full max-w-2xl max-h-[90vh] overflow-hidden flex flex-col">
        {{-- Modal Header --}}
        <div id="pm-header" class="px-5 py-4 bg-gradient-to-r from-[#4e73df] to-[#224abe] text-white flex items-center justify-between gap-3">
            <div class="min-w-0">
                <div id="pm-code" class="text-[10px] font-mono font-bold uppercase tracking-widest text-blue-100">MODUL EPINDO</div>
                <h3 id="pm-title" class="text-base sm:text-lg font-extrabold truncate">Ringkasan Modul</h3>
            </div>
            <button type="button" onclick="closePortalModal()" class="p-1.5 rounded-lg bg-white/15 hover:bg-white/25 text-white transition">
                <i data-lucide="x" class="w-4 h-4"></i>
            </button>
        </div>

        {{-- Modal Body --}}
        <div class="p-5 overflow-y-auto space-y-4">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <span id="pm-problem-badge" class="px-2.5 py-1 rounded-md border text-[11px] font-bold bg-blue-50 text-[#4e73df] border-blue-200"></span>
                <span id="pm-status-badge" class="px-2.5 py-1 rounded-md border text-[11px] font-bold"></span>
            </div>

            {{-- Dynamic KPI Grid --}}
            <div id="pm-kpis" class="grid grid-cols-2 sm:grid-cols-3 gap-2.5"></div>

            {{-- Communicative Diagnosis --}}
            <div class="rounded-xl bg-[#f8f9fc] border border-[#e3e6f0] p-3.5">
                <div class="text-[10px] font-extrabold uppercase tracking-wider text-slate-500 mb-1">Analisa Komunikatif Saat Ini</div>
                <p id="pm-diagnosis" class="text-xs text-slate-700 leading-relaxed"></p>
            </div>

            {{-- Optional QCPC Violations Table --}}
            <div id="pm-violations-wrap" class="hidden space-y-1.5">
                <div class="text-[10px] font-extrabold uppercase tracking-wider text-rose-700">Temuan Out-of-Spec (QCPC) Utama</div>
                <div id="pm-violations" class="overflow-x-auto"></div>
            </div>

            {{-- Priority Recommended Action --}}
            <div class="rounded-xl bg-emerald-50/70 border border-emerald-200 p-3.5">
                <div class="text-[10px] font-extrabold uppercase tracking-wider text-emerald-700 mb-1">Saran Tindakan Prioritas</div>
                <div id="pm-action-title" class="text-xs font-extrabold text-slate-800"></div>
                <p id="pm-action-detail" class="text-[11.5px] text-slate-600 mt-0.5 leading-snug"></p>
            </div>
        </div>

        {{-- Modal Footer Actions --}}
        <div class="px-5 py-3.5 bg-[#f8f9fc] border-t border-[#e3e6f0] flex flex-wrap items-center justify-between gap-2">
            <div class="flex items-center gap-2 flex-wrap">
                <button type="button" id="pm-asakai-voice-btn" class="hidden px-3 py-2 rounded-lg bg-[#1cc88a] hover:bg-[#17a673] text-white text-xs font-bold flex items-center gap-1.5 transition">
                    <i data-lucide="volume-2" class="w-4 h-4"></i> Bacakan Briefing Asakai
                </button>
                <button type="button" id="pm-ask-epi-btn" class="px-3 py-2 rounded-lg bg-white hover:bg-blue-50 text-[#4e73df] border border-[#4e73df] text-xs font-bold flex items-center gap-1.5 transition">
                    <i data-lucide="mic" class="w-3.5 h-3.5"></i> Tanya EPI (Suara)
                </button>
                <a id="pm-api-link" href="#" target="_blank" class="px-3 py-2 rounded-lg bg-white hover:bg-slate-100 text-slate-600 border border-[#d1d3e2] text-xs font-mono font-bold transition">
                    JSON API ↗
                </a>
                <a id="pm-secondary-link" href="#" class="hidden px-3.5 py-2 rounded-lg bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-extrabold items-center gap-1.5 shadow-xs transition">
                    <i data-lucide="calendar-check-2" class="w-3.5 h-3.5"></i>
                    <span id="pm-secondary-label">Buka Modul</span> →
                </a>
            </div>
            <a id="pm-open-link" href="#" class="px-4 py-2 rounded-lg btn-epindo-blue text-xs font-extrabold flex items-center gap-1.5 shadow-xs transition">
                <span id="pm-open-label">Buka Halaman Modul</span> →
            </a>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script>
(function () {
    const data = {{ \Illuminate\Support\Js::from($modulesPayload) }};
    let activeMod = null;

    function esc(s) {
        return String(s ?? '')
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;');
    }

    window.playAsakaiBriefing = function () {
        if (typeof window.toggleEpiChat === 'function') {
            window.toggleEpiChat(true);
        }
        if (typeof window.speakEpiText === 'function' && data.asakaiSpeech) {
            window.speakEpiText(data.asakaiSpeech);
        }
    };

    window.openPortalModule = function (id) {
        const mod = data.modules[id];
        if (!mod) return;
        if (mod.open_epi_directly) {
            if (typeof window.toggleEpiChat === 'function') window.toggleEpiChat(true);
            return;
        }
        activeMod = mod;
        const brief = mod.brief || {};

        const hdr = document.getElementById('pm-header');
        hdr.className = 'px-5 py-4 bg-gradient-to-r ' + mod.gradient + ' text-white flex items-center justify-between gap-3';
        document.getElementById('pm-code').textContent = `${mod.code} • ${mod.subtitle}`;
        document.getElementById('pm-title').textContent = brief.headline || mod.title;
        document.getElementById('pm-problem-badge').textContent = brief.problem_label || mod.subtitle;

        const st = document.getElementById('pm-status-badge');
        st.className = 'px-2.5 py-1 rounded-md border text-[11px] font-bold ' + mod.status_badge;
        st.textContent = mod.status_label;

        document.getElementById('pm-kpis').innerHTML = (brief.kpis || []).map(k => `
            <div class="p-2.5 rounded-lg bg-[#f8f9fc] border border-[#e3e6f0]">
                <div class="text-[9.5px] font-semibold text-slate-500">${esc(k.label)}</div>
                <div class="text-sm font-extrabold font-mono text-slate-900 mt-0.5">${esc(k.value)}</div>
            </div>
        `).join('');

        document.getElementById('pm-diagnosis').textContent = brief.diagnosis || mod.hint;
        document.getElementById('pm-action-title').textContent = brief.top_action || '';
        document.getElementById('pm-action-detail').textContent = brief.top_action_detail || '';

        const vWrap = document.getElementById('pm-violations-wrap');
        const viols = brief.violations || [];
        if (viols.length > 0) {
            vWrap.classList.remove('hidden');
            document.getElementById('pm-violations').innerHTML = `
                <table class="w-full text-left border-collapse text-[10.5px] border border-rose-200 rounded">
                    <thead>
                        <tr class="bg-rose-50 text-rose-900 font-bold border-b border-rose-200">
                            <th class="py-1.5 px-2">Parameter</th>
                            <th class="py-1.5 px-2">Standar QCPC</th>
                            <th class="py-1.5 px-2">Aktual / OOS</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-rose-100 text-slate-700">
                        ${viols.map(v => `
                            <tr>
                                <td class="py-1 px-2 font-bold">${esc(v.parameter)} <span class="text-slate-400 font-normal">(${esc(v.process || '')})</span></td>
                                <td class="py-1 px-2 font-mono">${esc(v.standard)}</td>
                                <td class="py-1 px-2 font-mono font-bold text-rose-700">${esc(v.actual)} (${v.oos}/${v.total})</td>
                            </tr>
                        `).join('')}
                    </tbody>
                </table>
            `;
        } else {
            vWrap.classList.add('hidden');
        }

        const asakaiBtn = document.getElementById('pm-asakai-voice-btn');
        if (mod.id === 'asakai') {
            asakaiBtn.classList.remove('hidden');
            asakaiBtn.onclick = () => {
                window.closePortalModal();
                window.playAsakaiBriefing();
            };
        } else {
            asakaiBtn.classList.add('hidden');
        }

        document.getElementById('pm-ask-epi-btn').onclick = () => {
            window.closePortalModal();
            if (typeof window.toggleEpiChat === 'function') window.toggleEpiChat(true);
            if (typeof window.askEpiQuick === 'function' && mod.epi_prompt) {
                window.askEpiQuick(mod.epi_prompt);
            }
        };

        document.getElementById('pm-api-link').href = mod.api_url || '#';
        document.getElementById('pm-open-link').href = mod.target_url || '#';
        document.getElementById('pm-open-label').textContent = mod.target_label || 'Buka Halaman Modul';

        const secondaryLink = document.getElementById('pm-secondary-link');
        if (secondaryLink) {
            if (mod.secondary_url) {
                secondaryLink.href = mod.secondary_url;
                document.getElementById('pm-secondary-label').textContent = mod.secondary_label || 'Buka Modul';
                secondaryLink.classList.remove('hidden');
                secondaryLink.classList.add('inline-flex');
            } else {
                secondaryLink.classList.add('hidden');
                secondaryLink.classList.remove('inline-flex');
            }
        }

        document.getElementById('portal-module-modal').classList.remove('hidden');
    };

    window.closePortalModal = function () {
        document.getElementById('portal-module-modal')?.classList.add('hidden');
    };

    // Category filter + Live search across all 21 modules
    let activeCat = 'all';

    function applyPortalFilters() {
        const q = (document.getElementById('portal-search-input')?.value || '').trim().toLowerCase();
        document.querySelectorAll('.portal-section').forEach(sec => {
            const secCat = sec.dataset.sectionCat;
            let visibleInSec = 0;
            sec.querySelectorAll('[data-portal-card="1"]').forEach(card => {
                const catOk = activeCat === 'all' || card.dataset.cat === activeCat;
                const searchOk = !q || (card.dataset.search || '').includes(q);
                const show = catOk && searchOk;
                card.classList.toggle('hidden', !show);
                if (show) visibleInSec++;
            });
            sec.classList.toggle('hidden', visibleInSec === 0);
        });
    }

    document.addEventListener('DOMContentLoaded', () => {
        document.querySelectorAll('.portal-cat-btn').forEach(btn => {
            btn.addEventListener('click', () => {
                activeCat = btn.dataset.portalCat;
                document.querySelectorAll('.portal-cat-btn').forEach(b => {
                    const isAct = b.dataset.portalCat === activeCat;
                    b.className = 'portal-cat-btn px-3 py-1.5 rounded-lg text-xs font-bold border transition ' + (
                        isAct
                            ? 'bg-[#4e73df] text-white border-[#4e73df]'
                            : 'bg-[#f8f9fc] text-slate-600 border-[#d1d3e2] hover:border-[#4e73df] hover:text-[#4e73df]'
                    );
                });
                applyPortalFilters();
            });
        });

        document.getElementById('portal-search-input')?.addEventListener('input', applyPortalFilters);

        document.getElementById('portal-module-modal')?.addEventListener('click', (e) => {
            if (e.target.id === 'portal-module-modal') window.closePortalModal();
        });
        document.addEventListener('keydown', (e) => {
            if (e.key === 'Escape') window.closePortalModal();
        });
    });
})();
</script>
@endpush
