<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Line {{ $profile['display'] }} - {{ $activeFeature ? $activeFeature['nav_label'] : 'Dashboard' }} - EAISY</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <script src="https://unpkg.com/lucide@latest"></script>
    <style>
        body { font-family: ui-sans-serif, system-ui, -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif; }
    </style>
</head>
<body class="bg-[#fcfcfd] text-slate-900 antialiased">
@php
    $monthsList = [
        1 => 'Januari', 2 => 'Februari', 3 => 'Maret', 4 => 'April',
        5 => 'Mei', 6 => 'Juni', 7 => 'Juli', 8 => 'Agustus',
        9 => 'September', 10 => 'Oktober', 11 => 'November', 12 => 'Desember',
    ];
    $monthName = $monthsList[$month] ?? '';
    $colorMap = [
        'blue'    => ['bg' => 'bg-blue-50',    'text' => 'text-blue-600',    'hover' => 'hover:text-blue-700'],
        'teal'    => ['bg' => 'bg-teal-50',    'text' => 'text-teal-600',    'hover' => 'hover:text-teal-700'],
        'amber'   => ['bg' => 'bg-amber-50',   'text' => 'text-amber-600',   'hover' => 'hover:text-amber-700'],
        'violet'  => ['bg' => 'bg-violet-50',  'text' => 'text-violet-600',  'hover' => 'hover:text-violet-700'],
        'emerald' => ['bg' => 'bg-emerald-50', 'text' => 'text-emerald-600', 'hover' => 'hover:text-emerald-700'],
        'sky'     => ['bg' => 'bg-sky-50',     'text' => 'text-sky-600',     'hover' => 'hover:text-sky-700'],
        'indigo'  => ['bg' => 'bg-indigo-50',  'text' => 'text-indigo-600',  'hover' => 'hover:text-indigo-700'],
    ];
    $user = auth()->user();
    $userName = $user?->name ?? 'Project Engineering';
    $initials = collect(explode(' ', trim($userName)))->filter()->take(2)->map(fn ($p) => strtoupper(substr($p, 0, 1)))->implode('') ?: 'PE';
    $counts = $live['counts'] ?? [];
    $oos = $live['oos'] ?? [];
@endphp

<div class="min-h-screen flex">
    {{-- LEFT SIDEBAR (EAISY light neutral style) --}}
    <aside id="eaisy-sidebar" class="w-64 shrink-0 bg-[#fafafa] border-r border-slate-200 flex flex-col justify-between transition-all">
        <div>
            {{-- Brand Row --}}
            <div class="h-16 px-4 flex items-center justify-between border-b border-slate-100">
                <a href="{{ route('dashboard') }}" class="flex items-center gap-2.5">
                    <span class="w-8 h-8 rounded-lg bg-slate-900 text-white flex items-center justify-center font-black text-xs tracking-tight">EP</span>
                    <span class="font-bold text-sm tracking-tight text-slate-900">EAISY</span>
                </a>
                <a href="{{ route('line.home', ['line' => $profile['slug'], 'month' => $month, 'year' => $year]) }}"
                   title="Kembali ke Workspace Line EPINDO"
                   class="p-1.5 rounded-lg text-slate-500 hover:bg-slate-200/70 hover:text-slate-900 transition">
                    <i data-lucide="layout-grid" class="w-4 h-4"></i>
                </a>
            </div>

            {{-- Platform Navigation --}}
            <div class="px-3 py-4">
                <div class="px-2.5 mb-2 text-[11px] font-medium text-slate-400">Platform</div>
                <nav class="space-y-0.5">
                    <a href="{{ route('line.eaisy.dashboard', ['line' => $profile['slug'], 'year' => $year, 'month' => $month]) }}"
                       class="flex items-center gap-2.5 px-2.5 py-2 rounded-lg text-[13px] transition {{ $activeKey === 'dashboard' ? 'bg-slate-200/70 text-slate-900 font-semibold' : 'text-slate-600 hover:bg-slate-100 hover:text-slate-900' }}">
                        <i data-lucide="layout-grid" class="w-4 h-4 shrink-0"></i>
                        <span>Dashboard</span>
                    </a>

                    @foreach($features as $fKey => $fMeta)
                        @php
                            $fCount = $counts[$fMeta['data_key']] ?? 0;
                            $fOos = $oos[$fMeta['data_key']] ?? 0;
                        @endphp
                        <a href="{{ route('line.eaisy.feature', ['line' => $profile['slug'], 'feature' => $fKey, 'year' => $year, 'month' => $month]) }}"
                           class="flex items-center justify-between gap-2 px-2.5 py-2 rounded-lg text-[13px] transition {{ $activeKey === $fKey ? 'bg-slate-200/70 text-slate-900 font-semibold' : 'text-slate-600 hover:bg-slate-100 hover:text-slate-900' }}">
                            <span class="flex items-center gap-2.5 min-w-0">
                                <i data-lucide="{{ $fMeta['icon'] }}" class="w-4 h-4 shrink-0"></i>
                                <span class="truncate">{{ $fMeta['nav_label'] }}</span>
                            </span>
                            @if($fOos > 0)
                                <span class="px-1.5 py-0.5 rounded-full text-[10px] font-mono font-bold bg-rose-100 text-rose-700">{{ $fOos }}</span>
                            @elseif($fCount > 0)
                                <span class="text-[11px] font-mono text-slate-400">{{ $fCount }}</span>
                            @endif
                        </a>
                    @endforeach
                </nav>

                {{-- 6-Line Switcher --}}
                <div class="mt-6 pt-4 border-t border-slate-200/80 px-2">
                    <div class="mb-2 text-[11px] font-medium text-slate-400">Ganti Line</div>
                    <div class="grid grid-cols-3 gap-1.5">
                        @foreach($allLines as $lCode => $lProf)
                            @php
                                $targetUrl = $activeKey === 'dashboard'
                                    ? route('line.eaisy.dashboard', ['line' => $lProf['slug'], 'year' => $year, 'month' => $month])
                                    : route('line.eaisy.feature', ['line' => $lProf['slug'], 'feature' => $activeKey, 'year' => $year, 'month' => $month]);
                            @endphp
                            <a href="{{ $targetUrl }}"
                               class="text-center py-1 rounded-md text-[11px] font-semibold border transition {{ $lCode === $profile['code'] ? 'bg-slate-900 text-white border-slate-900' : 'bg-white text-slate-600 border-slate-200 hover:border-slate-400' }}">
                                {{ $lProf['display'] }}
                            </a>
                        @endforeach
                    </div>
                </div>
            </div>
        </div>

        {{-- Sidebar Footer --}}
        <div class="p-3 border-t border-slate-200/80">
            <a href="{{ route('line.home', ['line' => $profile['slug'], 'month' => $month, 'year' => $year]) }}"
               class="flex items-center justify-between gap-2 px-2 py-2 rounded-lg hover:bg-slate-100 transition">
                <div class="flex items-center gap-2.5 min-w-0">
                    <span class="w-8 h-8 rounded-lg bg-slate-200 text-slate-700 flex items-center justify-center text-xs font-bold shrink-0">{{ $initials }}</span>
                    <span class="text-xs font-semibold text-slate-800 truncate">{{ $userName }}</span>
                </div>
                <i data-lucide="chevrons-up-down" class="w-3.5 h-3.5 text-slate-400 shrink-0"></i>
            </a>
        </div>
    </aside>

    {{-- MAIN AREA --}}
    <div class="flex-1 min-w-0 flex flex-col">
        {{-- TOP HEADER BAR (64px) --}}
        <header class="h-16 bg-white border-b border-slate-200 px-6 flex items-center justify-between gap-4 shrink-0">
            <div class="flex items-center gap-3 min-w-0">
                <button type="button" onclick="document.getElementById('eaisy-sidebar').classList.toggle('hidden')"
                        class="p-1.5 rounded-lg text-slate-500 hover:bg-slate-100 hover:text-slate-900 transition" title="Toggle sidebar">
                    <i data-lucide="panel-left" class="w-4 h-4"></i>
                </button>
                <nav class="flex items-center gap-2 text-sm">
                    <a href="{{ route('line.eaisy.dashboard', ['line' => $profile['slug'], 'year' => $year, 'month' => $month]) }}"
                       class="text-slate-500 hover:text-slate-900 font-medium transition">Line {{ $profile['display'] }}</a>
                    <i data-lucide="chevron-right" class="w-3.5 h-3.5 text-slate-400"></i>
                    <span class="text-slate-900 font-semibold">{{ $activeFeature ? $activeFeature['nav_label'] : 'Dashboard' }}</span>
                </nav>
            </div>

            <div class="flex items-center gap-2.5">
                <span class="hidden sm:inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full text-[11px] font-semibold {{ !empty($live['connected']) ? 'bg-emerald-50 text-emerald-700 border border-emerald-200' : 'bg-rose-50 text-rose-700 border border-rose-200' }}">
                    <span class="w-1.5 h-1.5 rounded-full {{ !empty($live['connected']) ? 'bg-emerald-500' : 'bg-rose-500' }}"></span>
                    {{ !empty($live['connected']) ? 'Live project_epindo' : 'Offline' }}
                </span>

                <form method="GET" class="flex items-center gap-1.5">
                    <select name="month" onchange="this.form.submit()" class="px-2.5 py-1.5 bg-white border border-slate-200 rounded-lg text-xs font-medium text-slate-700 focus:outline-none focus:border-slate-400">
                        @foreach($monthsList as $mNum => $mLabel)
                            <option value="{{ $mNum }}" @selected($month === $mNum)>{{ $mLabel }}</option>
                        @endforeach
                    </select>
                    <select name="year" onchange="this.form.submit()" class="px-2.5 py-1.5 bg-white border border-slate-200 rounded-lg text-xs font-medium text-slate-700 focus:outline-none focus:border-slate-400">
                        @foreach([2025, 2026, 2027] as $yr)
                            <option value="{{ $yr }}" @selected($year === $yr)>{{ $yr }}</option>
                        @endforeach
                    </select>
                </form>
            </div>
        </header>

        {{-- MAIN CANVAS --}}
        <main class="flex-1 p-6 max-w-[1440px] w-full mx-auto space-y-6">
            @if(!empty($live['error']))
                <div class="rounded-xl bg-amber-50 border border-amber-200 px-4 py-3 text-xs text-amber-800">
                    Koneksi <code>project_epindo</code> bermasalah: <span class="font-mono">{{ $live['error'] }}</span>
                </div>
            @endif

            @if($activeKey === 'dashboard')
                @php
                    $q = $live['qcpc'] ?? [];
                    $tone = $q['status_tone'] ?? 'amber';
                    $toneBox = [
                        'emerald' => 'bg-emerald-50 border-emerald-200 text-emerald-900',
                        'amber' => 'bg-amber-50 border-amber-200 text-amber-900',
                        'rose' => 'bg-rose-50 border-rose-200 text-rose-900',
                        'slate' => 'bg-slate-50 border-slate-200 text-slate-700',
                    ][$tone] ?? 'bg-amber-50 border-amber-200 text-amber-900';
                    $toneBadge = [
                        'emerald' => 'bg-emerald-100 text-emerald-800',
                        'amber' => 'bg-amber-100 text-amber-800',
                        'rose' => 'bg-rose-100 text-rose-800',
                        'slate' => 'bg-slate-200 text-slate-700',
                    ][$tone] ?? 'bg-amber-100 text-amber-800';
                @endphp

                {{-- PAGE HEADER BANNER + QCPC SUMMARY + EVALUASI & SARAN --}}
                <div class="rounded-2xl border border-slate-200 bg-white p-6 shadow-2xs space-y-5">
                    <div class="flex flex-wrap items-center justify-between gap-3">
                        <div>
                            <h1 class="text-xl font-bold tracking-tight text-slate-900">Line {{ $profile['display'] }} Dashboard</h1>
                            <p class="mt-1 text-sm text-slate-500">
                                Pusat operasional dan monitoring elektroplating untuk Line {{ $profile['display'] }} ({{ $monthName }} {{ $year }}).
                            </p>
                        </div>
                        <a href="{{ route('line.home', ['line' => $profile['slug'], 'month' => $month, 'year' => $year, 'module' => 'upload-checksheet']) }}"
                           class="px-3.5 py-2 rounded-lg bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-bold transition">
                            + Input / Upload Check Sheet
                        </a>
                    </div>

                    <div class="grid grid-cols-2 sm:grid-cols-4 gap-3">
                        <div class="p-4 rounded-xl bg-slate-50 border border-slate-200">
                            <div class="text-xs text-slate-500 font-semibold">Kepatuhan pH</div>
                            <div class="text-2xl font-extrabold font-mono mt-0.5 {{ ($q['ph_pct'] ?? 0) < 85 ? 'text-rose-700' : (($q['ph_pct'] ?? 0) < 95 ? 'text-amber-700' : 'text-emerald-700') }}">{{ number_format((float) ($q['ph_pct'] ?? 0), 1) }}%</div>
                            <div class="text-xs font-semibold {{ ($q['ph_oos'] ?? 0) > 0 ? 'text-rose-600' : 'text-emerald-600' }}">{{ $q['ph_oos'] ?? 0 }} OOS <span class="text-slate-400 font-normal">/ {{ $q['ph_total'] ?? 0 }} cek</span></div>
                        </div>
                        <div class="p-4 rounded-xl bg-slate-50 border border-slate-200">
                            <div class="text-xs text-slate-500 font-semibold">Kepatuhan Temperature</div>
                            <div class="text-2xl font-extrabold font-mono mt-0.5 {{ ($q['temp_pct'] ?? 0) < 85 ? 'text-rose-700' : (($q['temp_pct'] ?? 0) < 95 ? 'text-amber-700' : 'text-emerald-700') }}">{{ number_format((float) ($q['temp_pct'] ?? 0), 1) }}%</div>
                            <div class="text-xs font-semibold {{ ($q['temp_oos'] ?? 0) > 0 ? 'text-rose-600' : 'text-emerald-600' }}">{{ $q['temp_oos'] ?? 0 }} OOS <span class="text-slate-400 font-normal">/ {{ $q['temp_total'] ?? 0 }} cek</span></div>
                        </div>
                        <div class="p-4 rounded-xl bg-slate-50 border border-slate-200">
                            <div class="text-xs text-slate-500 font-semibold">Kepatuhan Ampere</div>
                            <div class="text-2xl font-extrabold font-mono mt-0.5 {{ ($q['amp_pct'] ?? 0) < 85 ? 'text-rose-700' : (($q['amp_pct'] ?? 0) < 95 ? 'text-amber-700' : 'text-emerald-700') }}">{{ number_format((float) ($q['amp_pct'] ?? 0), 1) }}%</div>
                            <div class="text-xs font-semibold {{ ($q['amp_oos'] ?? 0) > 0 ? 'text-rose-600' : 'text-emerald-600' }}">{{ $q['amp_oos'] ?? 0 }} OOS <span class="text-slate-400 font-normal">/ {{ $q['amp_total'] ?? 0 }} cek</span></div>
                        </div>
                        <div class="p-4 rounded-xl bg-blue-50 border border-blue-200">
                            <div class="text-xs text-blue-700 font-semibold">Total Kepatuhan QCPC</div>
                            <div class="text-2xl font-extrabold font-mono text-blue-700 mt-0.5">{{ number_format((float) ($q['overall_pct'] ?? 0), 1) }}%</div>
                            <span class="inline-block mt-1 px-2 py-0.5 rounded-full text-[10.5px] font-bold {{ $toneBadge }}">{{ $q['status_label'] ?? 'Monitoring' }}</span>
                        </div>
                    </div>

                    @if(!empty($q['evaluations']) || !empty($q['recommendations']))
                        <div class="rounded-xl border p-4 {{ $toneBox }} grid grid-cols-1 lg:grid-cols-2 gap-4">
                            <div>
                                <div class="text-xs font-extrabold uppercase tracking-wide flex items-center gap-1.5 mb-2">
                                    <i data-lucide="bar-chart-3" class="w-3.5 h-3.5"></i>
                                    Evaluasi Kinerja QCPC — Line {{ $profile['display'] }}
                                </div>
                                <ul class="space-y-1.5 text-xs list-disc list-inside leading-relaxed">
                                    @foreach($q['evaluations'] as $ev)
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
                                    @foreach($q['recommendations'] as $recItem)
                                        <li>{{ $recItem }}</li>
                                    @endforeach
                                </ul>
                            </div>
                        </div>
                    @endif
                </div>

                {{-- 4-COLUMN FEATURE LAUNCHER GRID --}}
                <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-6">
                    @foreach($features as $fKey => $fMeta)
                        @php
                            $c = $colorMap[$fMeta['color']] ?? $colorMap['blue'];
                            $fCount = $counts[$fMeta['data_key']] ?? 0;
                            $fOos = $oos[$fMeta['data_key']] ?? 0;
                        @endphp
                        <div class="rounded-xl border border-slate-200 bg-white p-6 shadow-2xs flex flex-col justify-between hover:border-slate-300 hover:shadow-xs transition">
                            <div>
                                <div class="flex items-start justify-between gap-2">
                                    <div class="w-10 h-10 rounded-lg {{ $c['bg'] }} {{ $c['text'] }} flex items-center justify-center">
                                        <i data-lucide="{{ $fMeta['icon'] }}" class="w-5 h-5"></i>
                                    </div>
                                    <div class="flex items-center gap-1.5">
                                        <span class="px-2 py-0.5 rounded-full text-[11px] font-mono font-semibold bg-slate-100 text-slate-600">
                                            {{ $fCount }} data
                                        </span>
                                        @if($fOos > 0)
                                            <span class="px-2 py-0.5 rounded-full text-[11px] font-mono font-semibold bg-rose-100 text-rose-700">
                                                {{ $fOos }} OOS
                                            </span>
                                        @endif
                                    </div>
                                </div>
                                <h2 class="mt-4 text-base font-bold text-slate-900 leading-snug">{{ $fMeta['card_title'] }}</h2>
                                <p class="mt-2 text-xs text-slate-500 leading-relaxed">{{ $fMeta['description'] }}</p>
                            </div>

                            <div class="mt-6 pt-4 border-t border-slate-100">
                                <a href="{{ route('line.eaisy.feature', ['line' => $profile['slug'], 'feature' => $fKey, 'year' => $year, 'month' => $month]) }}"
                                   class="inline-flex items-center justify-between w-full text-xs font-semibold {{ $c['text'] }} {{ $c['hover'] }} transition">
                                    <span>{{ $fMeta['cta'] }}</span>
                                    <i data-lucide="arrow-right" class="w-3.5 h-3.5"></i>
                                </a>
                            </div>
                        </div>
                    @endforeach
                </div>
            @else
                {{-- INDIVIDUAL FEATURE DETAIL VIEW (LIVE READ-ONLY FROM project_epindo) --}}
                @php
                    $c = $colorMap[$activeFeature['color']] ?? $colorMap['blue'];
                    $dataKey = $activeFeature['data_key'];
                    $rows = $live[$dataKey] ?? [];
                    $fOos = $oos[$dataKey] ?? 0;
                @endphp

                <div class="rounded-2xl border border-slate-200 bg-white p-6 shadow-2xs flex flex-wrap items-center justify-between gap-4">
                    <div class="flex items-center gap-3.5">
                        <div class="w-11 h-11 rounded-xl {{ $c['bg'] }} {{ $c['text'] }} flex items-center justify-center shrink-0">
                            <i data-lucide="{{ $activeFeature['icon'] }}" class="w-5 h-5"></i>
                        </div>
                        <div>
                            <h1 class="text-lg font-bold text-slate-900">{{ $activeFeature['card_title'] }} — Line {{ $profile['display'] }}</h1>
                            <p class="text-xs text-slate-500 mt-0.5">{{ $activeFeature['description'] }}</p>
                        </div>
                    </div>
                    <div class="flex items-center gap-2">
                        <span class="px-3 py-1 rounded-full text-xs font-mono font-semibold bg-slate-100 text-slate-700">{{ count($rows) }} entri ({{ $monthName }} {{ $year }})</span>
                        @if($fOos > 0)
                            <span class="px-3 py-1 rounded-full text-xs font-mono font-semibold bg-rose-100 text-rose-700">{{ $fOos }} OOS / NG</span>
                        @endif
                    </div>
                </div>

                <div class="rounded-2xl border border-slate-200 bg-white shadow-2xs overflow-hidden">
                    <div class="px-5 py-3.5 border-b border-slate-100 flex flex-wrap items-center justify-between gap-3">
                        <div class="text-xs font-semibold text-slate-600">Data Live Read-Only dari <code>project_epindo</code></div>
                        <input type="search" id="eaisy-table-search" placeholder="Cari proses, parameter, part, chemical, PIC..."
                               class="w-full sm:w-72 px-3 py-1.5 border border-slate-200 rounded-lg text-xs focus:outline-none focus:border-slate-400">
                    </div>

                    <div class="overflow-x-auto">
                        @if(in_array($dataKey, ['temperature', 'ph', 'ampere'], true))
                            <table class="w-full text-left border-collapse text-xs">
                                <thead class="bg-slate-50 text-slate-600 font-semibold border-b border-slate-200">
                                    <tr>
                                        <th class="py-2.5 px-4">Waktu / Shift</th>
                                        <th class="py-2.5 px-4">Proses</th>
                                        <th class="py-2.5 px-4">Parameter</th>
                                        <th class="py-2.5 px-4 text-center">Standar</th>
                                        <th class="py-2.5 px-4 text-right">Aktual</th>
                                        <th class="py-2.5 px-4 text-center">Status</th>
                                        <th class="py-2.5 px-4">TTD</th>
                                        <th class="py-2.5 px-4">PIC</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-slate-100">
                                    @forelse($rows as $row)
                                        <tr class="eaisy-row hover:bg-slate-50/80 {{ $row['oos'] ? 'bg-rose-50/40' : '' }}">
                                            <td class="py-2.5 px-4 font-mono whitespace-nowrap">{{ $row['shift'] }} <span class="text-[10px] text-slate-400">P{{ $row['periode'] }}</span></td>
                                            <td class="py-2.5 px-4 font-semibold text-slate-900">{{ $row['proses'] }}</td>
                                            <td class="py-2.5 px-4 text-slate-600">{{ $row['parameter'] }}</td>
                                            <td class="py-2.5 px-4 text-center font-mono">{{ $row['std_min'] ?? '-' }} – {{ $row['std_max'] ?? '-' }} {{ $row['satuan'] }}</td>
                                            <td class="py-2.5 px-4 text-right font-mono font-bold {{ $row['oos'] ? 'text-rose-700' : 'text-emerald-700' }}">{{ $row['value'] !== null ? number_format($row['value'], 2, ',', '.') : '-' }} {{ $row['satuan'] }}</td>
                                            <td class="py-2.5 px-4 text-center"><span class="px-2 py-0.5 rounded-full text-[10px] font-bold {{ $row['oos'] ? 'bg-rose-100 text-rose-700' : 'bg-emerald-100 text-emerald-700' }}">{{ $row['oos'] ? 'OOS' : 'OK' }}</span></td>
                                            <td class="py-2.5 px-4 font-mono text-[11px] whitespace-nowrap">
                                                <span class="{{ $row['signed']['lead'] ? 'text-emerald-600 font-bold' : 'text-slate-300' }}">L</span>·
                                                <span class="{{ $row['signed']['spv'] ? 'text-emerald-600 font-bold' : 'text-slate-300' }}">S</span>·
                                                <span class="{{ $row['signed']['mgr'] ? 'text-emerald-600 font-bold' : 'text-slate-300' }}">M</span>
                                            </td>
                                            <td class="py-2.5 px-4 text-slate-600">{{ $row['pic'] }}</td>
                                        </tr>
                                    @empty
                                        <tr><td colspan="8" class="py-10 text-center text-slate-400">Belum ada data pada {{ $monthName }} {{ $year }} untuk Line {{ $profile['display'] }}.</td></tr>
                                    @endforelse
                                </tbody>
                            </table>
                        @elseif($dataKey === 'pemagnetan')
                            <table class="w-full text-left border-collapse text-xs">
                                <thead class="bg-slate-50 text-slate-600 font-semibold border-b border-slate-200">
                                    <tr>
                                        <th class="py-2.5 px-4">Tanggal</th>
                                        <th class="py-2.5 px-4">Shift</th>
                                        <th class="py-2.5 px-4">Proses</th>
                                        <th class="py-2.5 px-4">Daftar Part &amp; Qty</th>
                                        <th class="py-2.5 px-4 text-right">Total Qty</th>
                                        <th class="py-2.5 px-4">TTD</th>
                                        <th class="py-2.5 px-4">PIC</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-slate-100">
                                    @forelse($rows as $row)
                                        <tr class="eaisy-row hover:bg-slate-50/80">
                                            <td class="py-2.5 px-4 font-mono whitespace-nowrap">{{ $row['periode'] }}</td>
                                            <td class="py-2.5 px-4 font-mono">{{ $row['shift'] }}</td>
                                            <td class="py-2.5 px-4 font-semibold text-slate-900">{{ $row['proses'] }}</td>
                                            <td class="py-2.5 px-4">
                                                @forelse($row['parts'] as $pt)
                                                    <div>• {{ $pt['partname'] }} <span class="font-mono font-bold text-violet-600">({{ number_format($pt['qty'], 0, ',', '.') }} pcs)</span></div>
                                                @empty
                                                    <span class="text-slate-400">—</span>
                                                @endforelse
                                            </td>
                                            <td class="py-2.5 px-4 text-right font-mono font-bold">{{ number_format($row['total_qty'], 0, ',', '.') }}</td>
                                            <td class="py-2.5 px-4 font-mono text-[11px] whitespace-nowrap">
                                                <span class="{{ $row['signed']['lead'] ? 'text-emerald-600 font-bold' : 'text-slate-300' }}">L</span>·
                                                <span class="{{ $row['signed']['spv'] ? 'text-emerald-600 font-bold' : 'text-slate-300' }}">S</span>·
                                                <span class="{{ $row['signed']['mgr'] ? 'text-emerald-600 font-bold' : 'text-slate-300' }}">M</span>
                                            </td>
                                            <td class="py-2.5 px-4 text-slate-600">{{ $row['pic'] }}</td>
                                        </tr>
                                    @empty
                                        <tr><td colspan="7" class="py-10 text-center text-slate-400">Belum ada data Laporan Pemagnetan pada {{ $monthName }} {{ $year }}.</td></tr>
                                    @endforelse
                                </tbody>
                            </table>
                        @elseif($dataKey === 'autonomous_mtc')
                            <table class="w-full text-left border-collapse text-xs">
                                <thead class="bg-slate-50 text-slate-600 font-semibold border-b border-slate-200">
                                    <tr>
                                        <th class="py-2.5 px-4">Periode</th>
                                        <th class="py-2.5 px-4">Proses</th>
                                        <th class="py-2.5 px-4">Item Check</th>
                                        <th class="py-2.5 px-4">Metode &amp; Frekuensi</th>
                                        <th class="py-2.5 px-4">Standar</th>
                                        <th class="py-2.5 px-4 text-center">Status</th>
                                        <th class="py-2.5 px-4">TTD</th>
                                        <th class="py-2.5 px-4">PIC</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-slate-100">
                                    @forelse($rows as $row)
                                        <tr class="eaisy-row hover:bg-slate-50/80">
                                            <td class="py-2.5 px-4 font-mono whitespace-nowrap">{{ $row['periode'] }}</td>
                                            <td class="py-2.5 px-4 font-semibold text-slate-900">{{ $row['proses'] }}</td>
                                            <td class="py-2.5 px-4 font-bold text-slate-900">{{ $row['item_check'] }}</td>
                                            <td class="py-2.5 px-4 text-slate-600">{{ $row['metode'] }} <span class="text-slate-400">({{ $row['frekuensi'] }})</span></td>
                                            <td class="py-2.5 px-4 text-emerald-700 font-medium">{{ $row['standar'] }}</td>
                                            <td class="py-2.5 px-4 text-center"><span class="px-2 py-0.5 rounded-full text-[10px] font-bold {{ $row['checked'] ? 'bg-emerald-100 text-emerald-700' : 'bg-amber-100 text-amber-700' }}">{{ $row['checked'] ? '✓ OK' : 'Belum' }}</span></td>
                                            <td class="py-2.5 px-4 font-mono text-[11px] whitespace-nowrap">
                                                <span class="{{ $row['signed']['lead'] ? 'text-emerald-600 font-bold' : 'text-slate-300' }}">L</span>·
                                                <span class="{{ $row['signed']['spv'] ? 'text-emerald-600 font-bold' : 'text-slate-300' }}">S</span>·
                                                <span class="{{ $row['signed']['mgr'] ? 'text-emerald-600 font-bold' : 'text-slate-300' }}">M</span>
                                            </td>
                                            <td class="py-2.5 px-4 text-slate-600">{{ $row['pic'] }}</td>
                                        </tr>
                                    @empty
                                        <tr><td colspan="8" class="py-10 text-center text-slate-400">Belum ada data Autonomous Maintenance pada {{ $monthName }} {{ $year }}.</td></tr>
                                    @endforelse
                                </tbody>
                            </table>
                        @elseif($dataKey === 'penambahan_chemical')
                            <table class="w-full text-left border-collapse text-xs">
                                <thead class="bg-slate-50 text-slate-600 font-semibold border-b border-slate-200">
                                    <tr>
                                        <th class="py-2.5 px-4">Tanggal / Shift</th>
                                        <th class="py-2.5 px-4">Sumber</th>
                                        <th class="py-2.5 px-4">Proses</th>
                                        <th class="py-2.5 px-4">Chemical</th>
                                        <th class="py-2.5 px-4 text-right">Qty Terakhir</th>
                                        <th class="py-2.5 px-4 text-right">Qty Akumulasi</th>
                                        <th class="py-2.5 px-4 text-center">Sync ERP</th>
                                        <th class="py-2.5 px-4">PIC</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-slate-100">
                                    @forelse($rows as $row)
                                        <tr class="eaisy-row hover:bg-slate-50/80">
                                            <td class="py-2.5 px-4 font-mono whitespace-nowrap">{{ $row['periode'] }} <span class="text-slate-400">{{ $row['shift'] }}</span></td>
                                            <td class="py-2.5 px-4"><span class="px-2 py-0.5 rounded-full bg-sky-50 text-sky-700 font-semibold text-[10px]">{{ $row['sumber_tipe'] }}</span></td>
                                            <td class="py-2.5 px-4 font-semibold text-slate-900">{{ $row['proses'] }}</td>
                                            <td class="py-2.5 px-4 font-bold text-slate-900">{{ $row['chemical'] }}</td>
                                            <td class="py-2.5 px-4 text-right font-mono">{{ number_format($row['qty_terakhir'], 2, ',', '.') }} {{ $row['satuan'] }}</td>
                                            <td class="py-2.5 px-4 text-right font-mono font-bold text-sky-700">{{ number_format($row['qty_akumulasi'], 2, ',', '.') }} {{ $row['satuan'] }}</td>
                                            <td class="py-2.5 px-4 text-center">
                                                <span class="px-2 py-0.5 rounded-full text-[10px] font-bold {{ in_array(strtolower($row['sync_status']), ['synced', 'success'], true) ? 'bg-emerald-100 text-emerald-700' : (strtolower($row['sync_status']) === 'failed' ? 'bg-rose-100 text-rose-700' : 'bg-slate-100 text-slate-600') }}" title="{{ $row['sync_error'] ?? '' }}">{{ $row['sync_status'] }}</span>
                                            </td>
                                            <td class="py-2.5 px-4 text-slate-600">{{ $row['pic'] }}</td>
                                        </tr>
                                    @empty
                                        <tr><td colspan="8" class="py-10 text-center text-slate-400">Belum ada data Penambahan Chemical pada {{ $monthName }} {{ $year }}.</td></tr>
                                    @endforelse
                                </tbody>
                            </table>
                        @elseif($dataKey === 'dozing_pump')
                            <table class="w-full text-left border-collapse text-xs">
                                <thead class="bg-slate-50 text-slate-600 font-semibold border-b border-slate-200">
                                    <tr>
                                        <th class="py-2.5 px-4">Tanggal / Minggu</th>
                                        <th class="py-2.5 px-4">Proses</th>
                                        <th class="py-2.5 px-4">Parameter</th>
                                        <th class="py-2.5 px-4 text-center">Standar</th>
                                        <th class="py-2.5 px-4 text-right">Supply</th>
                                        <th class="py-2.5 px-4 text-center">Timer</th>
                                        <th class="py-2.5 px-4 text-center">Judge</th>
                                        <th class="py-2.5 px-4">PIC</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-slate-100">
                                    @forelse($rows as $row)
                                        <tr class="eaisy-row hover:bg-slate-50/80 {{ $row['is_ng'] ? 'bg-rose-50/40' : '' }}">
                                            <td class="py-2.5 px-4 font-mono whitespace-nowrap">{{ $row['periode'] }} <span class="text-slate-400">W{{ $row['minggu_ke'] }}</span></td>
                                            <td class="py-2.5 px-4 font-semibold text-slate-900">{{ $row['proses'] }}</td>
                                            <td class="py-2.5 px-4 text-slate-600">{{ $row['parameter'] }}</td>
                                            <td class="py-2.5 px-4 text-center font-mono">{{ $row['std_min'] ?? '-' }} – {{ $row['std_max'] ?? '-' }} {{ $row['satuan'] }}</td>
                                            <td class="py-2.5 px-4 text-right font-mono font-bold">{{ $row['supply'] !== null ? number_format($row['supply'], 2, ',', '.') : '-' }} {{ $row['satuan'] }}</td>
                                            <td class="py-2.5 px-4 text-center font-mono">{{ $row['timer'] }}</td>
                                            <td class="py-2.5 px-4 text-center"><span class="px-2 py-0.5 rounded-full text-[10px] font-bold {{ $row['is_ng'] ? 'bg-rose-100 text-rose-700' : 'bg-emerald-100 text-emerald-700' }}">{{ $row['judge'] }}</span></td>
                                            <td class="py-2.5 px-4 text-slate-600">{{ $row['pic'] }}</td>
                                        </tr>
                                    @empty
                                        <tr><td colspan="8" class="py-10 text-center text-slate-400">Belum ada data Verifikasi Dozing Pump pada {{ $monthName }} {{ $year }}.</td></tr>
                                    @endforelse
                                </tbody>
                            </table>
                        @endif
                    </div>
                </div>
            @endif
        </main>
    </div>
</div>

<script>
    if (window.lucide) { lucide.createIcons(); }
    document.getElementById('eaisy-table-search')?.addEventListener('input', function () {
        const q = this.value.trim().toLowerCase();
        document.querySelectorAll('.eaisy-row').forEach(tr => {
            tr.style.display = !q || tr.textContent.toLowerCase().includes(q) ? '' : 'none';
        });
    });
</script>
</body>
</html>
