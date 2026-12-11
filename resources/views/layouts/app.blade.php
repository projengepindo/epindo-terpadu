<!DOCTYPE html>
<html lang="id" class="h-full bg-slate-100">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    <title>@yield('title', 'Dashboard') · {{ config('app.name') }}</title>
    <link rel="icon" type="image/svg+xml" href="{{ asset('images/epindo-logo.svg') }}">

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    <script src="https://cdn.tailwindcss.com"></script>
    <script>
        tailwind.config = {
            theme: {
                extend: {
                    fontFamily: { sans: ['Inter', 'ui-sans-serif', 'system-ui', 'sans-serif'] },
                },
            },
        };
    </script>
    <script defer src="https://cdn.jsdelivr.net/npm/alpinejs@3.14.1/dist/cdn.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.4/dist/chart.umd.min.js"></script>
    <style>[x-cloak] { display: none !important; }</style>
</head>
<body class="h-full font-sans text-slate-800 antialiased">
<div x-data="{ sidebar: false }" class="min-h-full">
    <div x-show="sidebar" x-cloak @click="sidebar = false"
         class="fixed inset-0 z-30 bg-slate-900/50 lg:hidden"></div>

    <aside x-cloak
           :class="sidebar ? 'translate-x-0' : '-translate-x-full lg:translate-x-0'"
           class="fixed inset-y-0 left-0 z-40 flex w-64 flex-col bg-slate-900 text-slate-300 transition-transform duration-200">
        <div class="flex items-center gap-3 px-5 py-5">
            <x-epindo-logo class="h-10 w-10" />
            <div>
                <p class="text-sm font-semibold text-white">{{ config('app.name') }}</p>
                <p class="text-[11px] text-slate-400">ERP · OPAC · KPI Terintegrasi</p>
            </div>
        </div>

        @php $user = auth()->user(); @endphp

        <nav class="flex-1 space-y-1 overflow-y-auto px-3 pb-4">
            @php
                $divCode = $user->division?->code;
                $deptCode = $user->department?->code;
                $isSuperAdmin = $user->isSuperAdmin();
                $isMKT = $divCode === 'MKT-CSO';
                $isMKTDept = $deptCode === 'MKT';
                $canInputKpi = $user->role->canInput();
                $canApprove = $user->role->canApprove();
                $canManageMaster = $user->canManageMaster();
                $canViewMaster = $user->canViewMaster();
                $isCompanyWide = $isSuperAdmin || $user->role->hasCompanyWideView();
                $sidebarDivisions = \App\Models\Division::with(['departments' => fn ($q) => $q->where('is_active', true)->orderBy('sort_order')])
                    ->where('is_active', true)
                    ->orderBy('sort_order')
                    ->get();
                $dashOpen = request()->routeIs('dashboard', 'division-performance');
            @endphp

            <!-- Performa Perusahaan -->
            <p class="px-3 pb-1 pt-5 text-[11px] font-semibold uppercase tracking-wider text-slate-500">Performa Perusahaan</p>

            <div x-data="{ open: {{ $dashOpen ? 'true' : 'false' }} }" class="space-y-0.5">
                <div class="flex items-center justify-between rounded-lg {{ request()->routeIs('dashboard') ? 'bg-slate-800 text-white' : 'hover:bg-slate-800/60 hover:text-white' }}">
                    <a href="{{ route('dashboard') }}" class="flex flex-1 items-center gap-3 px-3 py-2 text-sm font-medium">
                        <span class="h-1.5 w-1.5 rounded-full bg-emerald-400"></span> Dashboard
                    </a>
                    @if ($user->isSuperAdmin() || $user->isManagement() || $user->isDivisionHead())
                        <button type="button" @click="open = !open" class="px-2.5 py-2 text-slate-400 hover:text-white" title="Submenu Dashboard">
                            <svg class="h-3.5 w-3.5 transition-transform" :class="open ? 'rotate-90' : ''" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M8.25 4.5l7.5 7.5-7.5 7.5"/>
                            </svg>
                        </button>
                    @endif
                </div>

                @if ($user->isSuperAdmin() || $user->isManagement() || $user->isDivisionHead())
                    <div x-show="open" x-cloak class="ml-4 space-y-0.5 border-l border-slate-700/80 pl-2">
                        <a href="{{ route('division-performance') }}"
                           class="flex items-center gap-2.5 rounded-lg px-3 py-1.5 text-xs font-medium {{ request()->routeIs('division-performance') ? 'bg-slate-800 text-white' : 'text-slate-400 hover:bg-slate-800/60 hover:text-white' }}">
                            <span class="h-1.5 w-1.5 rounded-full bg-emerald-400"></span> Performa Divisi
                        </a>
                    </div>
                @endif
            </div>

            @if ($canInputKpi)
                <a href="{{ route('actuals.index') }}"
                   class="flex items-center gap-3 rounded-lg px-3 py-2 text-sm font-medium {{ request()->routeIs('actuals.*') ? 'bg-slate-800 text-white' : 'hover:bg-slate-800/60 hover:text-white' }}">
                    <span class="h-1.5 w-1.5 rounded-full bg-sky-400"></span> Input Realisasi
                </a>
            @endif

            @if ($isCompanyWide || $isMKT || $isMKTDept)
                <a href="{{ route('sales-target.index') }}"
                   class="flex items-center gap-3 rounded-lg px-3 py-2 text-sm font-medium {{ request()->routeIs('sales-target.*') ? 'bg-slate-800 text-white' : 'hover:bg-slate-800/60 hover:text-white' }}">
                    <span class="h-1.5 w-1.5 rounded-full bg-indigo-400"></span> Target Penjualan
                </a>
            @endif

            @if ($canApprove)
                <a href="{{ route('approvals.index') }}"
                   class="flex items-center justify-between gap-3 rounded-lg px-3 py-2 text-sm font-medium {{ request()->routeIs('approvals.*') ? 'bg-slate-800 text-white' : 'hover:bg-slate-800/60 hover:text-white' }}">
                    <span class="flex items-center gap-3"><span class="h-1.5 w-1.5 rounded-full bg-amber-400"></span> Persetujuan</span>
                    @if (($pendingApprovals ?? 0) > 0)
                        <span class="rounded-full bg-amber-400 px-2 py-0.5 text-[11px] font-semibold text-slate-900">{{ $pendingApprovals }}</span>
                    @endif
                </a>
            @endif

            <a href="{{ route('reports.index') }}"
               class="flex items-center gap-3 rounded-lg px-3 py-2 text-sm font-medium {{ request()->routeIs('reports.*') ? 'bg-slate-800 text-white' : 'hover:bg-slate-800/60 hover:text-white' }}">
                <span class="h-1.5 w-1.5 rounded-full bg-violet-400"></span> Laporan
            </a>

            <a href="{{ route('kpi-target.index') }}"
               class="flex items-center gap-3 rounded-lg px-3 py-2 text-sm font-medium {{ request()->routeIs('kpi-target.*') ? 'bg-slate-800 text-white' : 'hover:bg-slate-800/60 hover:text-white' }}">
                <span class="h-1.5 w-1.5 rounded-full bg-teal-400"></span> Target KPI &amp; OPAC
            </a>

            <a href="{{ route('signatures.index') }}"
               class="flex items-center gap-3 rounded-lg px-3 py-2 text-sm font-medium {{ request()->routeIs('signatures.*') ? 'bg-slate-800 text-white' : 'hover:bg-slate-800/60 hover:text-white' }}">
                <span class="h-1.5 w-1.5 rounded-full bg-emerald-300"></span> Tanda Tangan Digital
            </a>

            <a href="{{ route('meetings.index') }}"
               class="flex items-center gap-3 rounded-lg px-3 py-2 text-sm font-medium {{ request()->routeIs('meetings.*') ? 'bg-slate-800 text-white' : 'hover:bg-slate-800/60 hover:text-white' }}">
                <span class="h-1.5 w-1.5 rounded-full bg-orange-300"></span> MoM &amp; Audit ISO
            </a>

            <a href="{{ route('guide.index') }}"
               class="flex items-center gap-3 rounded-lg px-3 py-2 text-sm font-medium {{ request()->routeIs('guide.*') ? 'bg-slate-800 text-white' : 'hover:bg-slate-800/60 hover:text-white' }}">
                <span class="h-1.5 w-1.5 rounded-full bg-slate-400"></span> Panduan &amp; SOP
            </a>

            <!-- Divisi & Departemen -->
            <p class="px-3 pb-1 pt-5 text-[11px] font-semibold uppercase tracking-wider text-slate-500">Divisi &amp; Departemen</p>

            @foreach ($sidebarDivisions as $sDiv)
                @php
                    $isDivActive = request()->routeIs('divisions.dashboard') && (int) request()->route('division')?->id === (int) $sDiv->id;
                    $isDeptInDivActive = request()->routeIs('departments.dashboard') && $sDiv->departments->contains('id', (int) request()->route('department')?->id);
                    $divOpen = $isDivActive || $isDeptInDivActive;
                @endphp
                <div x-data="{ open: {{ $divOpen ? 'true' : 'false' }} }" class="space-y-0.5">
                    <div class="flex items-center justify-between rounded-lg {{ $isDivActive ? 'bg-slate-800 text-white' : 'hover:bg-slate-800/60 hover:text-white' }}">
                        <a href="{{ route('divisions.dashboard', $sDiv) }}" class="flex flex-1 items-center gap-2.5 px-3 py-2 text-sm font-medium min-w-0">
                            <span class="h-1.5 w-1.5 shrink-0 rounded-full bg-cyan-400"></span>
                            <span class="truncate">{{ $sDiv->name }}</span>
                        </a>
                        @if ($sDiv->departments->isNotEmpty())
                            <button type="button" @click="open = !open" class="px-2.5 py-2 text-slate-400 hover:text-white" title="Daftar Departemen">
                                <svg class="h-3.5 w-3.5 transition-transform" :class="open ? 'rotate-90' : ''" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M8.25 4.5l7.5 7.5-7.5 7.5"/>
                                </svg>
                            </button>
                        @endif
                    </div>

                    @if ($sDiv->departments->isNotEmpty())
                        <div x-show="open" x-cloak class="ml-4 space-y-0.5 border-l border-slate-700/80 pl-2">
                            @foreach ($sDiv->departments as $sDept)
                                @php
                                    $isDeptActive = request()->routeIs('departments.dashboard') && (int) request()->route('department')?->id === (int) $sDept->id;
                                @endphp
                                <a href="{{ route('departments.dashboard', $sDept) }}"
                                   class="flex items-center gap-2 rounded-lg px-2.5 py-1.5 text-xs {{ $isDeptActive ? 'bg-slate-800 font-semibold text-white' : 'text-slate-400 hover:bg-slate-800/60 hover:text-white' }}">
                                    <span class="font-mono text-[10px] text-slate-500">{{ $sDept->code }}</span>
                                    <span class="truncate">{{ $sDept->name }}</span>
                                </a>
                            @endforeach
                        </div>
                    @endif
                </div>
            @endforeach

            @if ($canViewMaster)
                <p class="px-3 pb-1 pt-5 text-[11px] font-semibold uppercase tracking-wider text-slate-500">Master Data</p>

                <a href="{{ route('divisions.index') }}"
                   class="flex items-center gap-3 rounded-lg px-3 py-2 text-sm {{ request()->routeIs('divisions.*') ? 'bg-slate-800 text-white' : 'hover:bg-slate-800/60 hover:text-white' }}">Divisi</a>
                <a href="{{ route('departments.index') }}"
                   class="flex items-center gap-3 rounded-lg px-3 py-2 text-sm {{ request()->routeIs('departments.*') ? 'bg-slate-800 text-white' : 'hover:bg-slate-800/60 hover:text-white' }}">Departemen</a>
                <a href="{{ route('kpis.index') }}"
                   class="flex items-center gap-3 rounded-lg px-3 py-2 text-sm {{ request()->routeIs('kpis.*') ? 'bg-slate-800 text-white' : 'hover:bg-slate-800/60 hover:text-white' }}">KPI</a>
                <a href="{{ route('periods.index') }}"
                   class="flex items-center gap-3 rounded-lg px-3 py-2 text-sm {{ request()->routeIs('periods.*') ? 'bg-slate-800 text-white' : 'hover:bg-slate-800/60 hover:text-white' }}">Periode</a>
                <a href="{{ route('users.index') }}"
                   class="flex items-center gap-3 rounded-lg px-3 py-2 text-sm {{ request()->routeIs('users.*') ? 'bg-slate-800 text-white' : 'hover:bg-slate-800/60 hover:text-white' }}">Pengguna</a>
            @endif

            @if ($canManageMaster)
                <p class="px-3 pb-1 pt-5 text-[11px] font-semibold uppercase tracking-wider text-slate-500">Administrasi Sistem</p>

                <a href="{{ route('integrations.index') }}"
                   class="flex items-center gap-3 rounded-lg px-3 py-2 text-sm {{ request()->routeIs('integrations.*') ? 'bg-slate-800 text-white' : 'hover:bg-slate-800/60 hover:text-white' }}">Integrasi</a>
                @unless (app()->isProduction())
                    <a href="{{ route('import-dummy.index') }}"
                       class="flex items-center gap-3 rounded-lg px-3 py-2 text-sm {{ request()->routeIs('import-dummy.*') ? 'bg-slate-800 text-white' : 'hover:bg-slate-800/60 hover:text-white' }}">Import Data</a>
                @endunless
            @endif
        </nav>

        <div class="border-t border-slate-800 p-4">
            <div class="flex items-center gap-3">
                <div class="flex h-9 w-9 items-center justify-center rounded-full bg-slate-700 text-sm font-semibold text-white">
                    {{ strtoupper(substr($user->name, 0, 1)) }}
                </div>
                <div class="min-w-0 flex-1">
                    <p class="truncate text-sm font-medium text-white">{{ $user->name }}</p>
                    <p class="truncate text-[11px] text-slate-400">{{ $user->role->label() }}</p>
                </div>
                <form method="POST" action="{{ route('logout') }}">
                    @csrf
                    <button class="rounded-lg p-2 text-slate-400 hover:bg-slate-800 hover:text-white" title="Keluar">
                        <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke-width="1.8" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M15.75 9V5.25A2.25 2.25 0 0013.5 3h-6a2.25 2.25 0 00-2.25 2.25v13.5A2.25 2.25 0 007.5 21h6a2.25 2.25 0 002.25-2.25V15M12 9l-3 3m0 0l3 3m-3-3h12.75"/>
                        </svg>
                    </button>
                </form>
            </div>
        </div>
    </aside>

    <div class="lg:pl-64">
        <header class="sticky top-0 z-20 border-b border-slate-200 bg-white/80 backdrop-blur">
            <div class="flex items-center justify-between gap-4 px-4 py-3 sm:px-6">
                <div class="flex items-center gap-3">
                    <button @click="sidebar = !sidebar" class="rounded-lg p-2 text-slate-500 hover:bg-slate-100 lg:hidden">
                        <svg class="h-5 w-5" fill="none" viewBox="0 0 24 24" stroke-width="1.8" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M3.75 6.75h16.5M3.75 12h16.5m-16.5 5.25h16.5"/>
                        </svg>
                    </button>
                    <div>
                        <h1 class="text-base font-semibold text-slate-900">@yield('title', 'Dashboard')</h1>
                        @hasSection('subtitle')
                            <p class="text-xs text-slate-500">@yield('subtitle')</p>
                        @endif
                    </div>
                </div>

                <div class="hidden items-center gap-2 text-xs text-slate-500 sm:flex">
                    <span class="rounded-full bg-slate-100 px-3 py-1 font-medium text-slate-600">
                        {{ $user->department?->name ?? $user->division?->name ?? 'Perusahaan' }}
                    </span>
                    <span>{{ now()->locale('id')->translatedFormat('l, d F Y') }}</span>
                </div>
            </div>
        </header>

        <main class="mx-auto w-full max-w-7xl p-4 sm:p-6 lg:p-8">
            @if (session('status'))
                <div class="mb-5 flex items-start gap-3 rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800">
                    <span class="mt-0.5 h-2 w-2 shrink-0 rounded-full bg-emerald-500"></span>
                    <div>{{ session('status') }}</div>
                </div>
            @endif

            @if (session('warning'))
                <div class="mb-5 flex items-start gap-3 rounded-xl border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-900">
                    <span class="mt-0.5 h-2 w-2 shrink-0 rounded-full bg-amber-500"></span>
                    <div>{{ session('warning') }}</div>
                </div>
            @endif

            @if ($errors->any())
                <div class="mb-5 rounded-xl border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-800">
                    <p class="font-semibold">Ada yang perlu diperbaiki:</p>
                    <ul class="mt-1 list-inside list-disc space-y-0.5">
                        @foreach ($errors->all() as $error)
                            <li>{{ $error }}</li>
                        @endforeach
                    </ul>
                </div>
            @endif

            @yield('content')
        </main>
    </div>
</div>

{{-- Notifikasi real-time perubahan data (diisi oleh resources/js/app.js). --}}
<div id="erp-realtime-toasts"
     class="pointer-events-none fixed bottom-4 right-4 z-[100] flex w-[min(92vw,22rem)] flex-col gap-2"></div>

@include('partials.digital-signature-gate')
@stack('scripts')
</body>
</html>
