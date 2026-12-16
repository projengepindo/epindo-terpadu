@php
    $lc = $ws['live_checksheet'] ?? null;
    $counts = $lc['counts'] ?? [];
    $oos = $lc['oos'] ?? [];
    $totalLiveRows = array_sum($counts);

    $eaisyFeatures = [
        'temperature' => [
            'nav_label' => 'Monitor Temperature',
            'card_title' => 'Monitoring Temperature Suhu',
            'description' => 'Pemantauan parameter suhu proses degreasing, anodic, plating, hingga oven sesuai Form 4.2-1D-4.',
            'cta' => 'Buka Monitoring Suhu',
            'icon' => 'thermometer',
            'bg' => 'bg-blue-50',
            'text' => 'text-blue-600',
            'hover' => 'hover:text-blue-700',
            'count' => $counts['temperature'] ?? 0,
            'oos' => $oos['temperature'] ?? 0,
        ],
        'ph' => [
            'nav_label' => 'Checksheet pH',
            'card_title' => 'Checksheet pH Chromating',
            'description' => 'Pencatatan dan monitoring nilai pH proses chromating sesuai Form 4.2-1D-4.',
            'cta' => 'Buka Checksheet pH',
            'icon' => 'flask-conical',
            'bg' => 'bg-teal-50',
            'text' => 'text-teal-600',
            'hover' => 'hover:text-teal-700',
            'count' => $counts['ph'] ?? 0,
            'oos' => $oos['ph'] ?? 0,
        ],
        'ampere' => [
            'nav_label' => 'Checksheet Ampere',
            'card_title' => 'Checksheet Ampere',
            'description' => 'Pencatatan dan monitoring nilai ampere per proses sesuai Form 4.2-1D-4.',
            'cta' => 'Buka Checksheet Ampere',
            'icon' => 'activity',
            'bg' => 'bg-amber-50',
            'text' => 'text-amber-600',
            'hover' => 'hover:text-amber-700',
            'count' => $counts['ampere'] ?? 0,
            'oos' => $oos['ampere'] ?? 0,
        ],
        'pemagnetan' => [
            'nav_label' => 'Laporan Pemagnetan',
            'card_title' => 'Laporan Pemagnetan',
            'description' => 'Pencatatan dan monitoring jumlah part jatuh pada tiap proses per shift.',
            'cta' => 'Buka Laporan Pemagnetan',
            'icon' => 'magnet',
            'bg' => 'bg-violet-50',
            'text' => 'text-violet-600',
            'hover' => 'hover:text-violet-700',
            'count' => $counts['pemagnetan'] ?? 0,
            'oos' => 0,
        ],
        'autonomous_mtc' => [
            'nav_label' => 'Autonomous Maintenance',
            'card_title' => 'Autonomous Maintenance',
            'description' => 'Checklist item check pemeliharaan mandiri (level larutan, bak proses, agitasi, dan lainnya) per proses.',
            'cta' => 'Buka Autonomous Maintenance',
            'icon' => 'clipboard-check',
            'bg' => 'bg-emerald-50',
            'text' => 'text-emerald-600',
            'hover' => 'hover:text-emerald-700',
            'count' => $counts['autonomous_mtc'] ?? 0,
            'oos' => 0,
        ],
        'penambahan_chemical' => [
            'nav_label' => 'Penambahan Chemical',
            'card_title' => 'Penambahan Chemical',
            'description' => 'Monitoring penambahan, pemakaian chemical line, dan jurnal sinkronisasi stok ERP per shift.',
            'cta' => 'Buka Penambahan Chemical',
            'icon' => 'droplets',
            'bg' => 'bg-sky-50',
            'text' => 'text-sky-600',
            'hover' => 'hover:text-sky-700',
            'count' => $counts['penambahan_chemical'] ?? 0,
            'oos' => 0,
        ],
        'dozing_pump' => [
            'nav_label' => 'Verifikasi Dozing Pump',
            'card_title' => 'Verifikasi Dozing Pump',
            'description' => 'Verifikasi supply, timer, standar, dan judgement kinerja dozing pump mingguan per proses.',
            'cta' => 'Buka Verifikasi Dozing Pump',
            'icon' => 'box',
            'bg' => 'bg-indigo-50',
            'text' => 'text-indigo-600',
            'hover' => 'hover:text-indigo-700',
            'count' => $counts['dozing_pump'] ?? 0,
            'oos' => $oos['dozing_pump'] ?? 0,
        ],
    ];
@endphp

@if($lc)
    <div class="space-y-5" id="eaisy-checksheet-root">
        @if(!empty($lc['error']))
            <div class="rounded-xl bg-amber-50 border border-amber-200 px-4 py-3 text-xs text-amber-800">
                Gagal memuat data live dari <code>project_epindo</code>: <span class="font-mono">{{ $lc['error'] }}</span>
            </div>
        @endif

        {{-- EAISY-STYLE DASHBOARD BANNER CARD --}}
        @php
            $qcpcLive = $lc['qcpc'] ?? [];
            $hasLiveQcpc = (($qcpcLive['ph_total'] ?? 0) + ($qcpcLive['temp_total'] ?? 0) + ($qcpcLive['amp_total'] ?? 0)) > 0;
            $phPct = $hasLiveQcpc ? (float) ($qcpcLive['ph_pct'] ?? 0) : (float) ($apis['qcpc_parameters']['ph_pct'] ?? 0);
            $phOos = $hasLiveQcpc ? (int) ($qcpcLive['ph_oos'] ?? 0) : (int) ($apis['qcpc_parameters']['ph_oos'] ?? 0);
            $tempPct = $hasLiveQcpc ? (float) ($qcpcLive['temp_pct'] ?? 0) : (float) ($apis['qcpc_parameters']['temp_pct'] ?? 0);
            $tempOos = $hasLiveQcpc ? (int) ($qcpcLive['temp_oos'] ?? 0) : (int) ($apis['qcpc_parameters']['temp_oos'] ?? 0);
            $ampPct = $hasLiveQcpc ? (float) ($qcpcLive['amp_pct'] ?? 0) : (float) ($apis['qcpc_parameters']['amp_pct'] ?? 0);
            $ampOos = $hasLiveQcpc ? (int) ($qcpcLive['amp_oos'] ?? 0) : (int) ($apis['qcpc_parameters']['amp_oos'] ?? 0);
            $overallQcpcPct = $hasLiveQcpc ? (float) ($qcpcLive['overall_pct'] ?? 0) : (float) ($apis['qcpc_parameters']['overall_qcpc_pct'] ?? 0);
            $tone = $qcpcLive['status_tone'] ?? 'amber';
            $toneClasses = [
                'emerald' => 'bg-emerald-50 border-emerald-200 text-emerald-800',
                'amber' => 'bg-amber-50 border-amber-200 text-amber-900',
                'rose' => 'bg-rose-50 border-rose-200 text-rose-900',
                'slate' => 'bg-slate-50 border-slate-200 text-slate-700',
            ][$tone] ?? 'bg-amber-50 border-amber-200 text-amber-900';
            $badgeClasses = [
                'emerald' => 'bg-emerald-100 text-emerald-800',
                'amber' => 'bg-amber-100 text-amber-800',
                'rose' => 'bg-rose-100 text-rose-800',
                'slate' => 'bg-slate-200 text-slate-700',
            ][$tone] ?? 'bg-amber-100 text-amber-800';
        @endphp

        <div class="rounded-2xl border border-slate-200 bg-white p-5 sm:p-6 shadow-2xs space-y-4">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <div>
                    <div class="flex items-center gap-2.5 flex-wrap">
                        <h2 class="text-lg font-bold tracking-tight text-slate-900">Line {{ $prof['display'] }} Dashboard</h2>
                        <span class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full text-[11px] font-semibold {{ !empty($lc['connected']) ? 'bg-emerald-50 text-emerald-700 border border-emerald-200' : 'bg-rose-50 text-rose-700 border border-rose-200' }}">
                            <span class="w-1.5 h-1.5 rounded-full {{ !empty($lc['connected']) ? 'bg-emerald-500' : 'bg-rose-500' }}"></span>
                            {{ !empty($lc['connected']) ? 'Live project_epindo ('.$totalLiveRows.' data)' : 'Offline' }}
                        </span>
                    </div>
                    <p class="mt-1 text-xs sm:text-sm text-slate-500">
                        Pusat operasional dan monitoring elektroplating untuk Line {{ $prof['display'] }} ({{ $ws['month_name'] }} {{ $ws['year'] }}).
                    </p>
                </div>

                <div class="flex items-center gap-2">
                    <button type="button" id="lcs-back-btn" onclick="showLiveCsView('dashboard')"
                            class="hidden px-3 py-1.5 rounded-lg border border-slate-200 bg-slate-50 hover:bg-slate-100 text-slate-700 text-xs font-semibold items-center gap-1.5 transition">
                        <i data-lucide="arrow-left" class="w-3.5 h-3.5"></i> Kembali ke Dashboard
                    </button>
                    <a href="{{ route('line.home', ['line' => $prof['slug'], 'month' => $ws['month'], 'year' => $ws['year'], 'module' => 'upload-checksheet']) }}"
                       class="px-3 py-1.5 btn-epindo-green rounded-lg text-xs font-bold">
                        + Input / Upload Check Sheet
                    </a>
                </div>
            </div>

            {{-- RINGKASAN KEPATUHAN QCPC (DI ATAS DASHBOARD) --}}
            <div class="grid grid-cols-2 sm:grid-cols-4 gap-3 pt-1">
                <div class="p-3.5 rounded-xl bg-slate-50 border border-slate-200">
                    <div class="text-[11px] text-slate-500 font-semibold">Kepatuhan pH</div>
                    <div class="text-2xl font-extrabold font-mono mt-0.5 {{ $phPct < 85 ? 'text-rose-700' : ($phPct < 95 ? 'text-amber-700' : 'text-emerald-700') }}">
                        {{ number_format($phPct, 1) }}%
                    </div>
                    <div class="text-[11px] font-semibold {{ $phOos > 0 ? 'text-rose-600' : 'text-emerald-600' }}">
                        {{ $phOos }} OOS @if($hasLiveQcpc)<span class="text-slate-400 font-normal">/ {{ $qcpcLive['ph_total'] }} cek</span>@endif
                    </div>
                </div>
                <div class="p-3.5 rounded-xl bg-slate-50 border border-slate-200">
                    <div class="text-[11px] text-slate-500 font-semibold">Kepatuhan Temperature</div>
                    <div class="text-2xl font-extrabold font-mono mt-0.5 {{ $tempPct < 85 ? 'text-rose-700' : ($tempPct < 95 ? 'text-amber-700' : 'text-emerald-700') }}">
                        {{ number_format($tempPct, 1) }}%
                    </div>
                    <div class="text-[11px] font-semibold {{ $tempOos > 0 ? 'text-rose-600' : 'text-emerald-600' }}">
                        {{ $tempOos }} OOS @if($hasLiveQcpc)<span class="text-slate-400 font-normal">/ {{ $qcpcLive['temp_total'] }} cek</span>@endif
                    </div>
                </div>
                <div class="p-3.5 rounded-xl bg-slate-50 border border-slate-200">
                    <div class="text-[11px] text-slate-500 font-semibold">Kepatuhan Ampere</div>
                    <div class="text-2xl font-extrabold font-mono mt-0.5 {{ $ampPct < 85 ? 'text-rose-700' : ($ampPct < 95 ? 'text-amber-700' : 'text-emerald-700') }}">
                        {{ number_format($ampPct, 1) }}%
                    </div>
                    <div class="text-[11px] font-semibold {{ $ampOos > 0 ? 'text-rose-600' : 'text-emerald-600' }}">
                        {{ $ampOos }} OOS @if($hasLiveQcpc)<span class="text-slate-400 font-normal">/ {{ $qcpcLive['amp_total'] }} cek</span>@endif
                    </div>
                </div>
                <div class="p-3.5 rounded-xl bg-blue-50 border border-blue-200">
                    <div class="text-[11px] text-[#4e73df] font-semibold">Total Kepatuhan QCPC</div>
                    <div class="text-2xl font-extrabold font-mono text-[#4e73df] mt-0.5">
                        {{ number_format($overallQcpcPct, 1) }}%
                    </div>
                    <div class="mt-0.5">
                        <span class="inline-block px-2 py-0.5 rounded-full text-[10px] font-bold {{ $badgeClasses }}">
                            {{ $qcpcLive['status_label'] ?? 'Monitoring' }}
                        </span>
                    </div>
                </div>
            </div>

            {{-- EVALUASI & SARAN OTOMATIS --}}
            @if(!empty($qcpcLive['evaluations']) || !empty($qcpcLive['recommendations']))
                <div class="rounded-xl border p-4 {{ $toneClasses }} grid grid-cols-1 lg:grid-cols-2 gap-4">
                    <div>
                        <div class="text-xs font-extrabold uppercase tracking-wide flex items-center gap-1.5 mb-2">
                            <i data-lucide="bar-chart-3" class="w-3.5 h-3.5"></i>
                            Evaluasi Kinerja QCPC — Line {{ $prof['display'] }}
                        </div>
                        <ul class="space-y-1.5 text-xs list-disc list-inside leading-relaxed">
                            @foreach($qcpcLive['evaluations'] as $ev)
                                <li>{{ $ev }}</li>
                            @endforeach
                        </ul>
                    </div>
                    <div class="lg:border-l lg:border-current/15 lg:pl-4">
                        <div class="text-xs font-extrabold uppercase tracking-wide flex items-center gap-1.5 mb-2">
                            <i data-lucide="lightbulb" class="w-3.5 h-3.5"></i>
                            Saran &amp; Tindak Lanjut Perbaikan
                        </div>
                        <ul class="space-y-1.5 text-xs list-disc list-inside leading-relaxed">
                            @foreach($qcpcLive['recommendations'] as $recItem)
                                <li>{{ $recItem }}</li>
                            @endforeach
                        </ul>
                    </div>
                </div>
            @endif
        </div>

        {{-- PINTASAN PRINT OUT FORM CHECK SHEET ISO (URUTAN PROSES, UKURAN SERAGAM) --}}
        @php
            $printShortcuts = [
                [
                    'step' => '01',
                    'stage' => 'Pre-Treatment',
                    'label' => 'Degreasing / Anodic / Cathodic',
                    'url' => route('line.checksheet.pretreatment-print', ['line' => $prof['slug'], 'month' => $ws['month'], 'year' => $ws['year'], 'proc' => 'all']),
                    'bg' => '#2563eb',
                ],
                [
                    'step' => '02',
                    'stage' => 'Plating',
                    'label' => 'Filter Plating (No. 1–3)',
                    'url' => route('line.checksheet.filter-plating-print', ['line' => $prof['slug'], 'month' => $ws['month'], 'year' => $ws['year'], 'filter' => 'all']),
                    'bg' => '#4f46e5',
                ],
                [
                    'step' => '03',
                    'stage' => 'Chromate & Sealer',
                    'label' => 'pH Chromate & Sealer',
                    'url' => route('line.checksheet.ph-print', ['line' => $prof['slug'], 'month' => $ws['month'], 'year' => $ws['year'], 'chromate' => 'blue']),
                    'bg' => '#0d9488',
                ],
                [
                    'step' => '04',
                    'stage' => 'Chromate',
                    'label' => 'Filter Chromate (Yellow & Black)',
                    'url' => route('line.checksheet.filter-chromate-print', ['line' => $prof['slug'], 'month' => $ws['month'], 'year' => $ws['year'], 'filter' => 'all']),
                    'bg' => '#ca8a04',
                ],
                [
                    'step' => '05',
                    'stage' => 'Drying',
                    'label' => 'Oven 1–5',
                    'url' => route('line.checksheet.oven-print', ['line' => $prof['slug'], 'month' => $ws['month'], 'year' => $ws['year'], 'oven' => 'all']),
                    'bg' => '#ea580c',
                ],
                [
                    'step' => '06',
                    'stage' => 'Bilas Lintas Proses',
                    'label' => 'Water Rinse (01–18)',
                    'url' => route('line.checksheet.water-rinse-print', ['line' => $prof['slug'], 'month' => $ws['month'], 'year' => $ws['year']]),
                    'bg' => '#0284c7',
                ],
                [
                    'step' => '07',
                    'stage' => 'Kontrol Chemical',
                    'label' => 'Verifikasi Dozing Pump',
                    'url' => route('line.checksheet.dozing-print', ['line' => $prof['slug'], 'month' => $ws['month'], 'year' => $ws['year']]),
                    'bg' => '#059669',
                ],
                [
                    'step' => '08',
                    'stage' => 'Kontrol Bak Proses',
                    'label' => 'Laporan Pemagnetan',
                    'url' => route('line.checksheet.pemagnetan-print', ['line' => $prof['slug'], 'month' => $ws['month'], 'year' => $ws['year']]),
                    'bg' => '#7c3aed',
                ],
            ];
        @endphp
        <div class="rounded-xl border border-slate-200 bg-white p-4 shadow-2xs space-y-3">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <div class="flex items-center gap-2 text-xs font-extrabold text-slate-800">
                    <span class="w-7 h-7 rounded-lg bg-emerald-50 text-emerald-700 inline-flex items-center justify-center">🖨</span>
                    <span>Print Out Check Sheet ({{ $ws['month_name'] }} {{ $ws['year'] }})</span>
                </div>
                <span class="text-[10.5px] font-semibold text-slate-400">Urutan proses: Pre-Treatment → Plating → Chromate → Drying → Pendukung</span>
            </div>
            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-2">
                @foreach($printShortcuts as $ps)
                    <a href="{{ $ps['url'] }}"
                       target="_blank"
                       title="{{ $ps['step'] }} · {{ $ps['stage'] }} — {{ $ps['label'] }}"
                       style="background:{{ $ps['bg'] }}; color:#ffffff;"
                       class="w-full h-full min-h-[56px] px-3 py-2 rounded-lg flex items-center gap-2.5 hover:opacity-90 transition shadow-2xs">
                        <span class="w-6 h-6 rounded-md bg-white/20 text-[10px] font-mono font-extrabold inline-flex items-center justify-center shrink-0">
                            {{ $ps['step'] }}
                        </span>
                        <span class="min-w-0 flex-1 leading-snug">
                            <span class="block text-[9.5px] uppercase tracking-wide text-white/80 font-semibold">{{ $ps['stage'] }}</span>
                            <span class="block text-[11px] font-bold">🖨 {{ $ps['label'] }}</span>
                        </span>
                    </a>
                @endforeach
            </div>
        </div>

        {{-- VIEW 1: EAISY 4-COLUMN LAUNCHER CARDS (DEFAULT) --}}
        <div id="lcs-dashboard-grid" class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-5">
            @foreach($eaisyFeatures as $fKey => $fMeta)
                <div class="rounded-xl border border-slate-200 bg-white p-5 shadow-2xs flex flex-col justify-between hover:border-slate-300 hover:shadow-xs transition">
                    <div>
                        <div class="flex items-start justify-between gap-2">
                            <div class="w-10 h-10 rounded-lg {{ $fMeta['bg'] }} {{ $fMeta['text'] }} flex items-center justify-center shrink-0">
                                <i data-lucide="{{ $fMeta['icon'] }}" class="w-5 h-5"></i>
                            </div>
                            <div class="flex items-center gap-1 flex-wrap justify-end">
                                <span class="px-2 py-0.5 rounded-full text-[10.5px] font-mono font-semibold bg-slate-100 text-slate-600">
                                    {{ $fMeta['count'] }} data
                                </span>
                                @if($fMeta['oos'] > 0)
                                    <span class="px-2 py-0.5 rounded-full text-[10.5px] font-mono font-semibold bg-rose-100 text-rose-700">
                                        {{ $fMeta['oos'] }} OOS
                                    </span>
                                @endif
                            </div>
                        </div>
                        <h3 class="mt-4 text-[15px] font-bold text-slate-900 leading-snug">{{ $fMeta['card_title'] }}</h3>
                        <p class="mt-2 text-xs text-slate-500 leading-relaxed">{{ $fMeta['description'] }}</p>
                    </div>

                    <div class="mt-5 pt-3.5 border-t border-slate-100">
                        <button type="button" onclick="showLiveCsView('{{ $fKey }}')"
                                class="inline-flex items-center justify-between w-full text-xs font-semibold {{ $fMeta['text'] }} {{ $fMeta['hover'] }} transition cursor-pointer">
                            <span>{{ $fMeta['cta'] }}</span>
                            <i data-lucide="arrow-right" class="w-3.5 h-3.5"></i>
                        </button>
                    </div>
                </div>
            @endforeach
        </div>

        {{-- VIEW 2: FEATURE DETAIL PANEL (SHOWN WHEN A CARD IS CLICKED) --}}
        <div id="lcs-detail-wrapper" class="hidden space-y-3">
            {{-- Quick Switcher Tabs + Search --}}
            <div class="flex flex-wrap items-center justify-between gap-2">
                <div class="flex flex-wrap gap-1.5">
                    @foreach($eaisyFeatures as $tKey => $tMeta)
                        <button type="button" onclick="showLiveCsView('{{ $tKey }}')" data-lcs-tab="{{ $tKey }}"
                            class="lcs-tab-btn px-3 py-1.5 rounded-lg text-[11px] font-semibold border transition flex items-center gap-1.5 bg-white text-slate-700 border-slate-200 hover:bg-slate-50">
                            <span>{{ $tMeta['nav_label'] }}</span>
                            <span class="px-1.5 py-0.2 rounded-full text-[10px] font-mono bg-slate-100 text-slate-600">{{ $tMeta['count'] }}</span>
                            @if($tMeta['oos'] > 0)
                                <span class="px-1.5 py-0.2 rounded-full text-[9.5px] font-mono bg-rose-500 text-white">{{ $tMeta['oos'] }}</span>
                            @endif
                        </button>
                    @endforeach
                </div>
                <input type="search" id="live-cs-search" placeholder="Cari proses / parameter / part / chemical..."
                       class="w-full sm:w-64 px-3 py-1.5 border border-slate-200 rounded-lg text-xs focus:outline-none focus:border-slate-400">
            </div>

            {{-- 1, 2, 3: Temperature / pH / Ampere — Grafik per Proses + Garis Standar QCPC + Tombol Lihat Tabel --}}
            @php
                $lcsChartsPayload = [];
                $paramPalette = [
                    'temperature' => ['line' => '#2563eb', 'fill' => 'rgba(37, 99, 235, 0.08)'],
                    'ph'          => ['line' => '#0d9488', 'fill' => 'rgba(13, 148, 136, 0.08)'],
                    'ampere'      => ['line' => '#d97706', 'fill' => 'rgba(217, 119, 6, 0.08)'],
                ];
            @endphp

            @foreach(['temperature' => 'Temperature', 'ph' => 'pH', 'ampere' => 'Ampere'] as $paramKey => $paramLabel)
                @php
                    $groupedProcs = collect($lc[$paramKey] ?? [])
                        ->groupBy(fn ($r) => $r['proses'] ?: 'Lainnya')
                        ->sortBy(fn ($rows, $name) => sprintf('%06d-%s', (int) ($rows->first()['urutan'] ?? 9999), $name));
                @endphp
                <div id="lcs-pane-{{ $paramKey }}" class="lcs-pane hidden space-y-4">
                    @if($paramKey === 'temperature')
                        <div class="flex flex-wrap items-center justify-between gap-2 bg-slate-50 border border-slate-200 rounded-xl px-3.5 py-2.5">
                            <div class="text-xs text-slate-700">
                                <strong class="text-slate-900">Form Check Sheet Oven 1–5 (FES-{{ strtoupper($prof['code'] ?? 'PZ6') }}-0-008-0225)</strong> — Grafik Temperatur + Air Blower &amp; Pintu Oven (Autonomous MTC)
                            </div>
                            <div class="flex items-center gap-1.5 flex-wrap">
                                @foreach([1, 2, 3, 4, 5] as $ovNum)
                                    <a href="{{ route('line.checksheet.oven-print', ['line' => $prof['slug'], 'month' => $ws['month'], 'year' => $ws['year'], 'oven' => $ovNum]) }}"
                                        target="_blank"
                                        class="px-2.5 py-1 rounded-lg bg-white hover:bg-blue-50 text-slate-700 hover:text-blue-700 border border-slate-300 text-[11px] font-bold">
                                        Oven {{ $ovNum }}
                                    </a>
                                @endforeach
                                <a href="{{ route('line.checksheet.oven-print', ['line' => $prof['slug'], 'month' => $ws['month'], 'year' => $ws['year'], 'oven' => 'all']) }}"
                                    target="_blank"
                                    class="px-3 py-1.5 rounded-lg bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-bold inline-flex items-center gap-1.5">
                                    🖨 Print Semua Oven (1–5)
                                </a>
                            </div>
                        </div>
                        <div class="flex flex-wrap items-center justify-between gap-2 bg-blue-50/60 border border-blue-200 rounded-xl px-3.5 py-2.5">
                            <div class="text-xs text-slate-700">
                                <strong class="text-slate-900">Form Check Sheet Degreasing, Anodic 1, Cathodic &amp; Anodic 2 (FES-{{ strtoupper($prof['code'] ?? 'PZ6') }}-0-001..004-0225)</strong> — Grafik Temperatur (50–70 °C) + Autonomous MTC
                            </div>
                            <div class="flex items-center gap-1.5 flex-wrap">
                                @foreach(['degreasing' => 'Degreasing', 'anodic1' => 'Anodic 1', 'cathodic' => 'Cathodic', 'anodic2' => 'Anodic 2'] as $pk => $pLbl)
                                    <a href="{{ route('line.checksheet.pretreatment-print', ['line' => $prof['slug'], 'month' => $ws['month'], 'year' => $ws['year'], 'proc' => $pk]) }}"
                                        target="_blank"
                                        class="px-2.5 py-1 rounded-lg bg-white hover:bg-blue-50 text-slate-700 hover:text-blue-700 border border-slate-300 text-[11px] font-bold">
                                        {{ $pLbl }}
                                    </a>
                                @endforeach
                                <a href="{{ route('line.checksheet.pretreatment-print', ['line' => $prof['slug'], 'month' => $ws['month'], 'year' => $ws['year'], 'proc' => 'all']) }}"
                                    target="_blank"
                                    class="px-3 py-1.5 rounded-lg bg-blue-600 hover:bg-blue-700 text-white text-xs font-bold inline-flex items-center gap-1.5">
                                    🖨 Print Semua (4 Form)
                                </a>
                            </div>
                        </div>
                    @endif
                    @if($paramKey === 'ph' && !empty($ws['ph_sheets_all']))
                        @php
                            $activeChromate = request('chromate', 'blue');
                            if (! in_array($activeChromate, ['blue', 'yellow', 'black', 'sealer'], true)) {
                                $activeChromate = 'blue';
                            }
                            $activePhSheet = $ws['ph_sheets_all'][$activeChromate] ?? ($ws['ph_sheet'] ?? null);
                            $phWeeks = $activePhSheet['weeks'] ?? [];
                            $selectedPhWeek = $activePhSheet['week'] ?? 1;
                        @endphp
                        <div class="rounded-xl border border-slate-200 bg-white p-4 space-y-3 shadow-2xs">
                            <div class="flex flex-wrap items-center justify-between gap-2">
                                <div class="flex items-center gap-1.5 flex-wrap">
                                    <span class="text-xs font-extrabold text-slate-800 mr-1">Form Check Sheet pH:</span>
                                    @foreach([
                                        'blue' => ['label' => 'Blue Trivalent', 'cls' => 'bg-blue-600 text-white border-blue-600'],
                                        'yellow' => ['label' => 'Yellow Trivalent', 'cls' => 'bg-amber-500 text-white border-amber-500'],
                                        'black' => ['label' => 'Black Trivalent', 'cls' => 'bg-slate-900 text-white border-slate-900'],
                                        'sealer' => ['label' => 'Sealer Black', 'cls' => 'bg-teal-600 text-white border-teal-600'],
                                    ] as $ck => $cm)
                                        <button type="button" onclick="showChromateForm('{{ $ck }}')" data-chromate-btn="{{ $ck }}" data-active-cls="{{ $cm['cls'] }}"
                                            class="chromate-tab-btn px-3 py-1 rounded-lg text-xs font-bold border transition cursor-pointer {{ $activeChromate === $ck ? $cm['cls'] : 'bg-white text-slate-700 border-slate-200 hover:bg-slate-50' }}">
                                            {{ $cm['label'] }}
                                        </button>
                                    @endforeach
                                </div>

                                <div class="flex items-center gap-2 flex-wrap">
                                    <form method="GET" action="{{ route('line.home', ['line' => $prof['slug']]) }}" class="flex items-center gap-1.5">
                                        <input type="hidden" name="month" value="{{ $ws['month'] }}">
                                        <input type="hidden" name="year" value="{{ $ws['year'] }}">
                                        <input type="hidden" name="module" value="checksheet">
                                        <input type="hidden" name="open_tab" value="ph">
                                        <input type="hidden" name="chromate" id="ph-week-chromate-input" value="{{ $activeChromate }}">
                                        <select name="ph_week" onchange="this.form.submit()" class="px-2.5 py-1 bg-white border border-slate-200 rounded-lg text-xs font-semibold text-slate-700">
                                            @foreach($phWeeks as $wNum => $wMeta)
                                                <option value="{{ $wNum }}" @selected($selectedPhWeek === $wNum)>{{ $wMeta['label'] }}</option>
                                            @endforeach
                                        </select>
                                    </form>

                                    <a id="ph-print-single-link" target="_blank"
                                       href="{{ route('line.checksheet.ph-print', ['line' => $prof['slug'], 'year' => $ws['year'], 'month' => $ws['month'], 'week' => $selectedPhWeek, 'chromate' => $activeChromate]) }}"
                                       data-base-url="{{ route('line.checksheet.ph-print', ['line' => $prof['slug'], 'year' => $ws['year'], 'month' => $ws['month'], 'week' => $selectedPhWeek]) }}"
                                       class="px-3 py-1 rounded-lg bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-bold inline-flex items-center gap-1 transition">
                                        🖨️ Print Form Ini
                                    </a>
                                    <a target="_blank"
                                       href="{{ route('line.checksheet.ph-print', ['line' => $prof['slug'], 'year' => $ws['year'], 'month' => $ws['month'], 'week' => $selectedPhWeek, 'chromate' => 'all']) }}"
                                       class="px-3 py-1 rounded-lg bg-slate-800 hover:bg-slate-900 text-white text-xs font-bold inline-flex items-center gap-1 transition">
                                        🖨️ Print Semua (Blue, Yellow, Black, Sealer)
                                    </a>
                                </div>
                            </div>

                            @foreach(['blue', 'yellow', 'black', 'sealer'] as $ck)
                                <div id="chromate-form-pane-{{ $ck }}" class="chromate-form-pane overflow-x-auto {{ $activeChromate === $ck ? '' : 'hidden' }}">
                                    <div class="min-w-[1050px]">
                                        @include('lines._chromate_ph_sheet', [
                                            'sheet' => $ws['ph_sheets_all'][$ck],
                                            'profile' => $prof,
                                            'pageNumber' => 1,
                                            'pageTotal' => 1,
                                        ])
                                    </div>
                                </div>
                            @endforeach
                        </div>
                    @elseif($groupedProcs->isEmpty())
                        <div class="rounded-xl border border-slate-200 bg-white py-10 text-center text-xs text-slate-400">
                            Belum ada data {{ $paramLabel }} untuk Line {{ $prof['display'] }} pada {{ $ws['month_name'] }} {{ $ws['year'] }}.
                        </div>
                    @else
                        <div class="flex flex-wrap items-center justify-between gap-2 text-xs text-slate-600">
                            <div class="flex items-center gap-3 flex-wrap">
                                <span class="font-bold text-slate-800">{{ $groupedProcs->count() }} Proses — {{ $paramLabel }}</span>
                                <span class="inline-flex items-center gap-1 text-[11px]"><span class="w-4 h-0.5 inline-block border-t-2 border-dashed border-red-600"></span> Std Atas &amp; Bawah (QCPC)</span>
                                <span class="inline-flex items-center gap-1 text-[11px]"><span class="w-2.5 h-2.5 rounded-full inline-block bg-rose-500"></span> OOS</span>
                            </div>
                        </div>

                        <div class="grid grid-cols-1 lg:grid-cols-2 gap-4">
                            @foreach($groupedProcs as $procName => $procRows)
                                @php
                                    $cardId = $paramKey.'-'.md5($procName);
                                    $firstRow = $procRows->first();
                                    $stdMin = $firstRow['std_min'] ?? null;
                                    $stdMax = $firstRow['std_max'] ?? null;
                                    $satuan = $firstRow['satuan'] ?? '';
                                    $procOos = $procRows->where('oos', true)->count();
                                    $chrono = $procRows->reverse()->values();
                                    $lcsChartsPayload[$paramKey][] = [
                                        'canvasId' => 'lcs-chart-'.$cardId,
                                        'proc' => $procName,
                                        'unit' => $satuan,
                                        'color' => $paramPalette[$paramKey]['line'],
                                        'fill' => $paramPalette[$paramKey]['fill'],
                                        'labels' => $chrono->map(fn ($r) => substr($r['shift'], 0, 5).' '.substr($r['shift'], 11, 5).' P'.$r['periode'])->all(),
                                        'fullTimes' => $chrono->map(fn ($r) => $r['shift'].' (P'.$r['periode'].')')->all(),
                                        'values' => $chrono->map(fn ($r) => $r['value'])->all(),
                                        'stdMin' => $chrono->map(fn ($r) => $r['std_min'])->all(),
                                        'stdMax' => $chrono->map(fn ($r) => ($r['std_max'] !== null && $r['std_max'] > 0) ? $r['std_max'] : null)->all(),
                                        'oos' => $chrono->map(fn ($r) => (bool) $r['oos'])->all(),
                                        'pics' => $chrono->map(fn ($r) => $r['pic'])->all(),
                                    ];
                                @endphp
                                <div class="lcs-proc-card rounded-xl border border-slate-200 bg-white shadow-2xs overflow-hidden flex flex-col" data-proc-search="{{ strtolower($procName.' '.$paramLabel.' '.($firstRow['parameter'] ?? '')) }}">
                                    <div class="px-4 py-3 border-b border-slate-100 flex flex-wrap items-center justify-between gap-2 bg-slate-50/70">
                                        <div class="min-w-0">
                                            <div class="text-sm font-bold text-slate-900 truncate flex items-center gap-1.5">
                                                @if(($firstRow['urutan'] ?? 9999) < 9999)
                                                    <span class="px-1.5 py-0.5 rounded bg-slate-200/80 text-slate-700 font-mono text-[10px]">#{{ $firstRow['urutan'] }}</span>
                                                @endif
                                                <span class="truncate">{{ $procName }}</span>
                                            </div>
                                            <div class="text-[11px] text-slate-500 flex items-center gap-2 flex-wrap mt-0.5">
                                                <span class="font-mono">Std QCPC: <b>{{ $stdMin ?? '-' }} – {{ $stdMax ?? '-' }} {{ $satuan }}</b></span>
                                                <span>• {{ $procRows->count() }} cek</span>
                                                <span class="px-1.5 py-0.2 rounded-full text-[10px] font-bold {{ $procOos > 0 ? 'bg-rose-100 text-rose-700' : 'bg-emerald-100 text-emerald-700' }}">
                                                    {{ $procOos }} OOS
                                                </span>
                                            </div>
                                        </div>
                                        <button type="button"
                                                onclick="toggleProcTable('{{ $cardId }}', this)"
                                                class="px-2.5 py-1 rounded-lg border border-slate-200 bg-white hover:bg-slate-100 text-slate-700 text-[11px] font-semibold transition shrink-0 cursor-pointer">
                                            Lihat Tabel
                                        </button>
                                    </div>

                                    {{-- Grafik Proses --}}
                                    <div id="lcs-chart-wrap-{{ $cardId }}" class="p-3.5 h-[220px] relative">
                                        <canvas id="lcs-chart-{{ $cardId }}"></canvas>
                                    </div>

                                    {{-- Tabel Khusus Proses Ini (Hidden by default) --}}
                                    <div id="lcs-table-wrap-{{ $cardId }}" class="hidden overflow-x-auto max-h-[260px] border-t border-slate-100">
                                        <table class="w-full text-left border-collapse text-[11px]">
                                            <thead class="sticky top-0 bg-slate-50 z-10">
                                                <tr class="text-slate-600 font-semibold border-b border-slate-200">
                                                    <th class="py-2 px-2.5">Waktu / Shift</th>
                                                    <th class="py-2 px-2.5 text-center">Standar</th>
                                                    <th class="py-2 px-2.5 text-right">Aktual</th>
                                                    <th class="py-2 px-2.5 text-center">Status</th>
                                                    <th class="py-2 px-2.5">TTD</th>
                                                    <th class="py-2 px-2.5">PIC</th>
                                                </tr>
                                            </thead>
                                            <tbody class="divide-y divide-slate-100">
                                                @foreach($procRows as $row)
                                                    <tr class="hover:bg-slate-50 {{ $row['oos'] ? 'bg-rose-50/40' : '' }}">
                                                        <td class="py-1.5 px-2.5 font-mono whitespace-nowrap">{{ $row['shift'] }} <span class="text-[9.5px] text-slate-400">P{{ $row['periode'] }}</span></td>
                                                        <td class="py-1.5 px-2.5 text-center font-mono">{{ $row['std_min'] ?? '-' }} – {{ $row['std_max'] ?? '-' }} {{ $row['satuan'] }}</td>
                                                        <td class="py-1.5 px-2.5 text-right font-mono font-bold {{ $row['oos'] ? 'text-rose-700' : 'text-emerald-700' }}">{{ $row['value'] !== null ? number_format($row['value'], 2, ',', '.') : '-' }} {{ $row['satuan'] }}</td>
                                                        <td class="py-1.5 px-2.5 text-center">
                                                            <span class="px-1.5 py-0.5 rounded-full text-[9.5px] font-bold {{ $row['oos'] ? 'bg-rose-100 text-rose-700' : 'bg-emerald-100 text-emerald-700' }}">{{ $row['oos'] ? 'OOS' : 'OK' }}</span>
                                                        </td>
                                                        <td class="py-1.5 px-2.5 font-mono text-[10px] whitespace-nowrap">
                                                            <span class="{{ $row['signed']['lead'] ? 'text-emerald-600 font-bold' : 'text-slate-300' }}">L</span>·
                                                            <span class="{{ $row['signed']['spv'] ? 'text-emerald-600 font-bold' : 'text-slate-300' }}">S</span>·
                                                            <span class="{{ $row['signed']['mgr'] ? 'text-emerald-600 font-bold' : 'text-slate-300' }}">M</span>
                                                        </td>
                                                        <td class="py-1.5 px-2.5 text-slate-600 truncate max-w-[110px]">{{ $row['pic'] }}</td>
                                                    </tr>
                                                @endforeach
                                            </tbody>
                                        </table>
                                    </div>
                                </div>
                            @endforeach
                        </div>
                    @endif
                </div>
            @endforeach

            {{-- 4. Laporan Pemagnetan --}}
            <div id="lcs-pane-pemagnetan" class="lcs-pane hidden space-y-3">
                <div class="flex flex-wrap items-center justify-between gap-2 bg-violet-50/70 border border-violet-200 rounded-xl px-3.5 py-2.5">
                    <div class="text-xs text-slate-700">
                        <strong class="text-slate-900">Form Laporan Pemagnetan (FES-{{ strtoupper($prof['code'] ?? 'PZ6') }}-0-013-0225)</strong> — 35 Tangki Proses × Senin–Sabtu (Shift 1–3) dari Data Pemagnetan &amp; Autonomous MTC
                    </div>
                    <a href="{{ route('line.checksheet.pemagnetan-print', ['line' => $prof['slug'], 'month' => $ws['month'], 'year' => $ws['year']]) }}"
                        target="_blank"
                        style="background:#7c3aed; color:#ffffff;"
                        class="px-3 py-1.5 rounded-lg text-xs font-bold inline-flex items-center gap-1.5 hover:opacity-90">
                        🖨 Print Laporan Pemagnetan (1 Lembar A4)
                    </a>
                </div>
                <div class="overflow-x-auto max-h-[460px] border border-slate-200 rounded-xl bg-white">
                <table class="w-full text-left border-collapse text-xs">
                    <thead class="sticky top-0 bg-slate-50 z-10">
                        <tr class="text-slate-600 font-semibold border-b border-slate-200">
                            <th class="py-2.5 px-3">Tanggal</th>
                            <th class="py-2.5 px-3">Shift</th>
                            <th class="py-2.5 px-3">Proses</th>
                            <th class="py-2.5 px-3">Daftar Part &amp; Qty</th>
                            <th class="py-2.5 px-3 text-right">Total Qty</th>
                            <th class="py-2.5 px-3">TTD</th>
                            <th class="py-2.5 px-3">PIC</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @forelse($lc['pemagnetan'] as $row)
                            <tr class="lcs-row hover:bg-slate-50">
                                <td class="py-2 px-3 font-mono whitespace-nowrap">{{ $row['periode'] }}</td>
                                <td class="py-2 px-3 font-mono text-[11px]">{{ $row['shift'] }}</td>
                                <td class="py-2 px-3 font-semibold text-slate-900">{{ $row['proses'] }}</td>
                                <td class="py-2 px-3">
                                    @forelse($row['parts'] as $pt)
                                        <div class="text-[11px]">• {{ $pt['partname'] }} <span class="font-mono font-bold text-violet-600">({{ number_format($pt['qty'], 0, ',', '.') }} pcs)</span></div>
                                    @empty
                                        <span class="text-slate-400">—</span>
                                    @endforelse
                                </td>
                                <td class="py-2 px-3 text-right font-mono font-bold">{{ number_format($row['total_qty'], 0, ',', '.') }}</td>
                                <td class="py-2 px-3 text-[10.5px] font-mono whitespace-nowrap">
                                    <span class="{{ $row['signed']['lead'] ? 'text-emerald-600 font-bold' : 'text-slate-300' }}">L</span>·
                                    <span class="{{ $row['signed']['spv'] ? 'text-emerald-600 font-bold' : 'text-slate-300' }}">S</span>·
                                    <span class="{{ $row['signed']['mgr'] ? 'text-emerald-600 font-bold' : 'text-slate-300' }}">M</span>
                                </td>
                                <td class="py-2 px-3 text-slate-600">{{ $row['pic'] }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="7" class="py-8 text-center text-slate-400">Belum ada data Laporan Pemagnetan untuk Line {{ $prof['display'] }} pada {{ $ws['month_name'] }} {{ $ws['year'] }}.</td></tr>
                        @endforelse
                    </tbody>
                </table>
                </div>
            </div>

            {{-- 5. Autonomous Maintenance --}}
            <div id="lcs-pane-autonomous_mtc" class="lcs-pane hidden overflow-x-auto max-h-[460px] border border-slate-200 rounded-xl bg-white">
                <table class="w-full text-left border-collapse text-xs">
                    <thead class="sticky top-0 bg-slate-50 z-10">
                        <tr class="text-slate-600 font-semibold border-b border-slate-200">
                            <th class="py-2.5 px-3">Periode</th>
                            <th class="py-2.5 px-3">Proses</th>
                            <th class="py-2.5 px-3">Item Check</th>
                            <th class="py-2.5 px-3">Metode &amp; Frekuensi</th>
                            <th class="py-2.5 px-3">Standar</th>
                            <th class="py-2.5 px-3 text-center">Checked</th>
                            <th class="py-2.5 px-3">TTD</th>
                            <th class="py-2.5 px-3">PIC</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @forelse($lc['autonomous_mtc'] as $row)
                            <tr class="lcs-row hover:bg-slate-50">
                                <td class="py-2 px-3 font-mono whitespace-nowrap">{{ $row['periode'] }}</td>
                                <td class="py-2 px-3 font-semibold text-slate-900">{{ $row['proses'] }}</td>
                                <td class="py-2 px-3 font-bold text-slate-900">{{ $row['item_check'] }}</td>
                                <td class="py-2 px-3 text-slate-600">{{ $row['metode'] }} <span class="text-[10px] text-slate-400">({{ $row['frekuensi'] }})</span></td>
                                <td class="py-2 px-3 text-emerald-700 font-medium">{{ $row['standar'] }}</td>
                                <td class="py-2 px-3 text-center">
                                    <span class="px-2 py-0.5 rounded-full text-[10px] font-bold {{ $row['checked'] ? 'bg-emerald-100 text-emerald-700' : 'bg-amber-100 text-amber-700' }}">{{ $row['checked'] ? '✓ OK' : 'Belum' }}</span>
                                </td>
                                <td class="py-2 px-3 text-[10.5px] font-mono whitespace-nowrap">
                                    <span class="{{ $row['signed']['lead'] ? 'text-emerald-600 font-bold' : 'text-slate-300' }}">L</span>·
                                    <span class="{{ $row['signed']['spv'] ? 'text-emerald-600 font-bold' : 'text-slate-300' }}">S</span>·
                                    <span class="{{ $row['signed']['mgr'] ? 'text-emerald-600 font-bold' : 'text-slate-300' }}">M</span>
                                </td>
                                <td class="py-2 px-3 text-slate-600">{{ $row['pic'] }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="8" class="py-8 text-center text-slate-400">Belum ada data Autonomous Maintenance untuk Line {{ $prof['display'] }} pada {{ $ws['month_name'] }} {{ $ws['year'] }}.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            {{-- 6. Penambahan Chemical --}}
            <div id="lcs-pane-penambahan_chemical" class="lcs-pane hidden overflow-x-auto max-h-[460px] border border-slate-200 rounded-xl bg-white">
                <table class="w-full text-left border-collapse text-xs">
                    <thead class="sticky top-0 bg-slate-50 z-10">
                        <tr class="text-slate-600 font-semibold border-b border-slate-200">
                            <th class="py-2.5 px-3">Tanggal / Shift</th>
                            <th class="py-2.5 px-3">Sumber</th>
                            <th class="py-2.5 px-3">Proses</th>
                            <th class="py-2.5 px-3">Chemical</th>
                            <th class="py-2.5 px-3 text-right">Qty Terakhir</th>
                            <th class="py-2.5 px-3 text-right">Qty Akumulasi</th>
                            <th class="py-2.5 px-3 text-center">Sync ERP</th>
                            <th class="py-2.5 px-3">PIC</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @forelse($lc['penambahan_chemical'] as $row)
                            <tr class="lcs-row hover:bg-slate-50">
                                <td class="py-2 px-3 font-mono whitespace-nowrap">{{ $row['periode'] }} <span class="text-[10px] text-slate-400">{{ $row['shift'] }}</span></td>
                                <td class="py-2 px-3"><span class="px-2 py-0.5 rounded-full bg-sky-50 text-sky-700 font-semibold text-[10px]">{{ $row['sumber_tipe'] }}</span></td>
                                <td class="py-2 px-3 font-semibold text-slate-900">{{ $row['proses'] }}</td>
                                <td class="py-2 px-3 font-bold text-slate-900">{{ $row['chemical'] }}</td>
                                <td class="py-2 px-3 text-right font-mono">{{ number_format($row['qty_terakhir'], 2, ',', '.') }} {{ $row['satuan'] }}</td>
                                <td class="py-2 px-3 text-right font-mono font-bold text-sky-700">{{ number_format($row['qty_akumulasi'], 2, ',', '.') }} {{ $row['satuan'] }}</td>
                                <td class="py-2 px-3 text-center">
                                    <span class="px-2 py-0.5 rounded-full text-[10px] font-bold {{ in_array(strtolower($row['sync_status']), ['synced', 'success'], true) ? 'bg-emerald-100 text-emerald-700' : (strtolower($row['sync_status']) === 'failed' ? 'bg-rose-100 text-rose-700' : 'bg-slate-100 text-slate-600') }}" title="{{ $row['sync_error'] ?? '' }}">
                                        {{ $row['sync_status'] }}
                                    </span>
                                </td>
                                <td class="py-2 px-3 text-slate-600">{{ $row['pic'] }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="8" class="py-8 text-center text-slate-400">Belum ada data Penambahan Chemical untuk Line {{ $prof['display'] }} pada {{ $ws['month_name'] }} {{ $ws['year'] }}.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            {{-- 7. Verifikasi Dozing Pump (Form FES-PZ6-0-009-0225 + Print Out 1 Lembar + Tabel Mentah) --}}
            @php
                $dozingSheet = app(\App\Services\LineChecksheetLiveService::class)->buildDozingPumpSheet($prof['code'] ?? 'PZ6', (int) $ws['year'], (int) $ws['month']);
            @endphp
            <div id="lcs-pane-dozing_pump" class="lcs-pane hidden space-y-3">
                <div class="flex flex-wrap items-center justify-between gap-2 bg-slate-50 border border-slate-200 rounded-xl px-3.5 py-2.5">
                    <div class="text-xs text-slate-700">
                        <strong class="text-slate-900">{{ $dozingSheet['form_code'] }}</strong> — Laporan Verifikasi Supply Mesin Dozing Pump Chromate (1 Lembar Mingguan · Minggu Ke 1 s/d Ke 5)
                    </div>
                    <div class="flex items-center gap-2">
                        <button type="button"
                            onclick="const t=document.getElementById('dozing-raw-table'); t.classList.toggle('hidden'); this.textContent = t.classList.contains('hidden') ? 'Lihat Tabel Detail' : 'Sembunyikan Tabel Detail';"
                            class="px-3 py-1.5 rounded-lg bg-white hover:bg-slate-100 text-slate-700 border border-slate-300 text-xs font-bold">
                            Lihat Tabel Detail
                        </button>
                        <a href="{{ route('line.checksheet.dozing-print', ['line' => $prof['slug'], 'month' => $ws['month'], 'year' => $ws['year']]) }}"
                            target="_blank"
                            class="px-3 py-1.5 rounded-lg bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-bold inline-flex items-center gap-1.5">
                            🖨 Print Out (1 Lembar A4)
                        </a>
                    </div>
                </div>

                <div class="overflow-x-auto border border-slate-200 rounded-xl bg-white p-3">
                    @include('lines._dozing_pump_sheet', ['sheet' => $dozingSheet])
                </div>

                <div id="dozing-raw-table" class="hidden overflow-x-auto max-h-[420px] border border-slate-200 rounded-xl bg-white">
                    <table class="w-full text-left border-collapse text-xs">
                    <thead class="sticky top-0 bg-slate-50 z-10">
                        <tr class="text-slate-600 font-semibold border-b border-slate-200">
                            <th class="py-2.5 px-3">Tanggal / Minggu</th>
                            <th class="py-2.5 px-3">Proses</th>
                            <th class="py-2.5 px-3">Parameter</th>
                            <th class="py-2.5 px-3 text-center">Standar</th>
                            <th class="py-2.5 px-3 text-right">Supply</th>
                            <th class="py-2.5 px-3 text-center">Timer</th>
                            <th class="py-2.5 px-3 text-center">Judge</th>
                            <th class="py-2.5 px-3">PIC</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @forelse($lc['dozing_pump'] as $row)
                            <tr class="lcs-row hover:bg-slate-50 {{ $row['is_ng'] ? 'bg-rose-50/40' : '' }}">
                                <td class="py-2 px-3 font-mono whitespace-nowrap">{{ $row['periode'] }} <span class="text-[10px] text-slate-400">W{{ $row['minggu_ke'] }}</span></td>
                                <td class="py-2 px-3 font-semibold text-slate-900">{{ $row['proses'] }}</td>
                                <td class="py-2 px-3 text-slate-600">{{ $row['parameter'] }}</td>
                                <td class="py-2 px-3 text-center font-mono">{{ $row['std_min'] ?? '-' }} – {{ $row['std_max'] ?? '-' }} {{ $row['satuan'] }}</td>
                                <td class="py-2 px-3 text-right font-mono font-bold">{{ $row['supply'] !== null ? number_format($row['supply'], 2, ',', '.') : '-' }} {{ $row['satuan'] }}</td>
                                <td class="py-2 px-3 text-center font-mono">{{ $row['timer'] }}</td>
                                <td class="py-2 px-3 text-center">
                                    <span class="px-2 py-0.5 rounded-full text-[10px] font-bold {{ $row['is_ng'] ? 'bg-rose-100 text-rose-700' : 'bg-emerald-100 text-emerald-700' }}">{{ $row['judge'] }}</span>
                                </td>
                                <td class="py-2 px-3 text-slate-600">{{ $row['pic'] }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="8" class="py-8 text-center text-slate-400">Belum ada data Verifikasi Dozing Pump untuk Line {{ $prof['display'] }} pada {{ $ws['month_name'] }} {{ $ws['year'] }}.</td></tr>
                        @endforelse
                    </tbody>
                </table>
                </div>
            </div>
        </div>
    </div>

    <script>
        const LCS_CHARTS_DATA = @json($lcsChartsPayload);
        const lcsChartInstances = {};

        function renderLcsChartsForKey(key) {
            if (!LCS_CHARTS_DATA[key]) return;
            if (!window.Chart) {
                if (!document.getElementById('lcs-chartjs-cdn')) {
                    const s = document.createElement('script');
                    s.id = 'lcs-chartjs-cdn';
                    s.src = 'https://cdn.jsdelivr.net/npm/chart.js@4.4.3/dist/chart.umd.min.js';
                    s.onload = () => renderLcsChartsForKey(key);
                    document.head.appendChild(s);
                }
                return;
            }
            LCS_CHARTS_DATA[key].forEach(cfg => {
                if (lcsChartInstances[cfg.canvasId]) {
                    lcsChartInstances[cfg.canvasId].resize();
                    return;
                }
                const canvas = document.getElementById(cfg.canvasId);
                if (!canvas) return;

                const allNums = [...cfg.values, ...cfg.stdMin, ...cfg.stdMax].filter(v => v !== null && !isNaN(v));
                const minVal = allNums.length ? Math.min(...allNums) : 0;
                const maxVal = allNums.length ? Math.max(...allNums) : 100;
                const pad = Math.max((maxVal - minVal) * 0.15, 1);

                const datasets = [
                    {
                        label: 'Aktual (' + cfg.unit + ')',
                        data: cfg.values,
                        borderColor: cfg.color,
                        backgroundColor: cfg.fill,
                        borderWidth: 2,
                        tension: 0.25,
                        fill: false,
                        pointRadius: cfg.oos.map(isOos => isOos ? 4.5 : 2.5),
                        pointBackgroundColor: cfg.oos.map(isOos => isOos ? '#e11d48' : '#10b981'),
                        pointBorderColor: cfg.oos.map(isOos => isOos ? '#be123c' : '#059669'),
                    },
                ];

                if (cfg.stdMax.some(v => v !== null)) {
                    datasets.push({
                        label: 'Std Atas QCPC (Max)',
                        data: cfg.stdMax,
                        borderColor: '#dc2626',
                        borderWidth: 1.8,
                        borderDash: [6, 4],
                        pointRadius: 0,
                        fill: false,
                    });
                }

                if (cfg.stdMin.some(v => v !== null)) {
                    datasets.push({
                        label: 'Std Bawah QCPC (Min)',
                        data: cfg.stdMin,
                        borderColor: '#dc2626',
                        borderWidth: 1.8,
                        borderDash: [6, 4],
                        pointRadius: 0,
                        fill: false,
                    });
                }

                lcsChartInstances[cfg.canvasId] = new Chart(canvas, {
                    type: 'line',
                    data: { labels: cfg.labels, datasets },
                    options: {
                        responsive: true,
                        maintainAspectRatio: false,
                        interaction: { mode: 'index', intersect: false },
                        plugins: {
                            legend: { display: false },
                            tooltip: {
                                callbacks: {
                                    title: items => cfg.fullTimes[items[0].dataIndex] || items[0].label,
                                    afterBody: items => {
                                        const idx = items[0].dataIndex;
                                        return [
                                            'Status: ' + (cfg.oos[idx] ? 'OOS' : 'OK'),
                                            'PIC: ' + (cfg.pics[idx] || '-'),
                                        ];
                                    },
                                },
                            },
                        },
                        scales: {
                            x: {
                                ticks: { font: { size: 9 }, maxRotation: 0, autoSkip: true, maxTicksLimit: 7 },
                                grid: { display: false },
                            },
                            y: {
                                suggestedMin: Math.floor((minVal - pad) * 10) / 10,
                                suggestedMax: Math.ceil((maxVal + pad) * 10) / 10,
                                ticks: { font: { size: 10 } },
                                grid: { color: '#f1f5f9' },
                            },
                        },
                    },
                });
            });
        }

        function toggleProcTable(cardId, btn) {
            const chartWrap = document.getElementById('lcs-chart-wrap-' + cardId);
            const tableWrap = document.getElementById('lcs-table-wrap-' + cardId);
            if (!chartWrap || !tableWrap) return;

            const showingTable = !tableWrap.classList.contains('hidden');
            if (showingTable) {
                tableWrap.classList.add('hidden');
                chartWrap.classList.remove('hidden');
                btn.textContent = 'Lihat Tabel';
                lcsChartInstances['lcs-chart-' + cardId]?.resize();
            } else {
                chartWrap.classList.add('hidden');
                tableWrap.classList.remove('hidden');
                btn.textContent = 'Lihat Grafik';
            }
        }

        function showLiveCsView(key) {
            const grid = document.getElementById('lcs-dashboard-grid');
            const detail = document.getElementById('lcs-detail-wrapper');
            const backBtn = document.getElementById('lcs-back-btn');

            if (key === 'dashboard') {
                grid?.classList.remove('hidden');
                detail?.classList.add('hidden');
                backBtn?.classList.add('hidden');
                backBtn?.classList.remove('inline-flex');
                return;
            }

            grid?.classList.add('hidden');
            detail?.classList.remove('hidden');
            backBtn?.classList.remove('hidden');
            backBtn?.classList.add('inline-flex');

            document.querySelectorAll('.lcs-pane').forEach(el => el.classList.add('hidden'));
            document.getElementById('lcs-pane-' + key)?.classList.remove('hidden');

            document.querySelectorAll('.lcs-tab-btn').forEach(b => {
                const active = b.dataset.lcsTab === key;
                b.className = 'lcs-tab-btn px-3 py-1.5 rounded-lg text-[11px] font-semibold border transition flex items-center gap-1.5 ' +
                    (active ? 'bg-slate-900 text-white border-slate-900' : 'bg-white text-slate-700 border-slate-200 hover:bg-slate-50');
            });

            requestAnimationFrame(() => renderLcsChartsForKey(key));
        }

        function showChromateForm(key) {
            document.querySelectorAll('.chromate-form-pane').forEach(el => el.classList.add('hidden'));
            document.getElementById('chromate-form-pane-' + key)?.classList.remove('hidden');
            document.querySelectorAll('.chromate-tab-btn').forEach(btn => {
                const isActive = btn.dataset.chromateBtn === key;
                const activeCls = btn.dataset.activeCls || 'bg-slate-900 text-white border-slate-900';
                btn.className = 'chromate-tab-btn px-3 py-1 rounded-lg text-xs font-bold border transition cursor-pointer ' +
                    (isActive ? activeCls : 'bg-white text-slate-700 border-slate-200 hover:bg-slate-50');
            });
            const inp = document.getElementById('ph-week-chromate-input');
            if (inp) inp.value = key;
            const printLink = document.getElementById('ph-print-single-link');
            if (printLink && printLink.dataset.baseUrl) {
                const sep = printLink.dataset.baseUrl.includes('?') ? '&' : '?';
                printLink.href = printLink.dataset.baseUrl + sep + 'chromate=' + encodeURIComponent(key);
            }
        }

        document.getElementById('live-cs-search')?.addEventListener('input', function () {
            const q = this.value.trim().toLowerCase();
            document.querySelectorAll('.lcs-proc-card').forEach(card => {
                const hay = (card.dataset.procSearch || card.textContent).toLowerCase();
                card.style.display = !q || hay.includes(q) ? '' : 'none';
            });
            document.querySelectorAll('.lcs-row').forEach(tr => {
                tr.style.display = !q || tr.textContent.toLowerCase().includes(q) ? '' : 'none';
            });
        });

        @if(request('open_tab'))
            document.addEventListener('DOMContentLoaded', () => showLiveCsView(@json(request('open_tab'))));
        @endif
    </script>
@endif
