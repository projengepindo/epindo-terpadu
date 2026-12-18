<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', config('app.name').' — Sistem Permohonan Perbaikan ISO 9001 (FES-AGA-0-007)')</title>
    <link rel="icon" type="image/svg+xml" href="{{ asset('images/epindo-logo.svg') }}">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="min-h-screen bg-[#f8f9fc] text-[#5a5c69]">

    @auth
        @php
            $user = auth()->user();
            $alerts = $globalAlerts ?? ['overdue' => collect(), 'due_soon' => collect(), 'pending_reschedule' => collect(), 'total_count' => 0];
            $today = $systemToday ?? now();
            $isProductionFullscreen = request()->routeIs('line.*', 'loading.*');
            $navLink = fn (bool $active) => $active
                ? 'sidebar-link flex items-center justify-between px-4 py-3 text-[13px] font-bold text-white bg-white/15 border-l-4 border-white transition'
                : 'sidebar-link flex items-center justify-between px-4 py-3 text-[13px] font-medium text-white/85 hover:text-white hover:bg-white/10 border-l-4 border-transparent transition';
        @endphp

        <div class="min-h-screen flex">
            {{-- MOBILE / FULLSCREEN SIDEBAR BACKDROP --}}
            <div id="mobile-sidebar-backdrop" onclick="toggleMobileSidebar(false)" class="fixed inset-0 bg-slate-900/50 z-40 hidden {{ $isProductionFullscreen ? '' : 'lg:hidden' }} no-print"></div>

            {{-- LEFT ROYAL BLUE EPINDO SIDEBAR --}}
            <aside id="epindo-sidebar" class="epindo-sidebar w-56 shrink-0 flex flex-col justify-between fixed {{ $isProductionFullscreen ? '' : 'lg:sticky' }} top-0 left-0 h-screen z-50 -translate-x-full {{ $isProductionFullscreen ? '' : 'lg:translate-x-0' }} transition-transform duration-200 no-print select-none shadow-lg">
                <div class="flex flex-col flex-1 overflow-y-auto">
                    {{-- Brand Header (Matching EPINDO Portal) --}}
                    <a href="{{ route('surat-perintaan-perbaikan.index') }}" class="h-16 px-4 flex items-center gap-3 border-b border-white/15 shrink-0">
                        <x-epindo-logo class="h-9 w-9" />
                        <div class="sidebar-brand-text leading-tight">
                            <div class="text-white font-extrabold text-sm tracking-wider">EPINDO</div>
                            <div class="text-[10px] text-blue-100/80 font-mono">ERP &amp; KPI · FES-AGA-0-007</div>
                        </div>
                    </a>

                    {{-- Navigation Menu --}}
                    <nav class="py-3 space-y-0.5 flex-1">
                        <p class="px-4 pb-1 text-[10px] uppercase tracking-wider text-white/50 sidebar-label">Performa Perusahaan</p>

                        <a href="{{ route('dashboard') }}" class="{{ $navLink(request()->routeIs('dashboard')) }}" title="Dashboard KPI Perusahaan">
                            <span class="flex items-center gap-3 min-w-0">
                                <i data-lucide="gauge" class="w-4 h-4 shrink-0 text-white/80"></i>
                                <span class="sidebar-label truncate">Dashboard KPI</span>
                            </span>
                            <i data-lucide="chevron-right" class="sidebar-chevron w-3.5 h-3.5 text-white/60 shrink-0"></i>
                        </a>

                        <a href="{{ route('division-performance') }}" class="{{ $navLink(request()->routeIs('division-performance')) }}" title="Performa Keuangan Divisi">
                            <span class="flex items-center gap-3 min-w-0">
                                <i data-lucide="pie-chart" class="w-4 h-4 shrink-0 text-white/80"></i>
                                <span class="sidebar-label truncate">Performa Divisi</span>
                            </span>
                            <i data-lucide="chevron-right" class="sidebar-chevron w-3.5 h-3.5 text-white/60 shrink-0"></i>
                        </a>

                        <a href="{{ route('kpi-target.index') }}" class="{{ $navLink(request()->routeIs('kpi-target.*')) }}" title="Input Target KPI Tahunan & Print OPAC">
                            <span class="flex items-center gap-3 min-w-0">
                                <i data-lucide="table-2" class="w-4 h-4 shrink-0 text-white/80"></i>
                                <span class="sidebar-label truncate">Target KPI &amp; OPAC</span>
                            </span>
                            <i data-lucide="chevron-right" class="sidebar-chevron w-3.5 h-3.5 text-white/60 shrink-0"></i>
                        </a>

                        <a href="{{ route('signatures.index') }}" class="{{ $navLink(request()->routeIs('signatures.*')) }}" title="Pusat Tanda Tangan Digital & Verifikasi">
                            <span class="flex items-center gap-3 min-w-0">
                                <i data-lucide="pen-tool" class="w-4 h-4 shrink-0 text-white/80"></i>
                                <span class="sidebar-label truncate">Tanda Tangan Digital</span>
                            </span>
                            <i data-lucide="chevron-right" class="sidebar-chevron w-3.5 h-3.5 text-white/60 shrink-0"></i>
                        </a>

                        <a href="{{ route('meetings.index') }}" class="{{ $navLink(request()->routeIs('meetings.*')) }}" title="Minute of Meeting & Audit ISO 9001 / 14001 / Customer">
                            <span class="flex items-center gap-3 min-w-0">
                                <i data-lucide="clipboard-list" class="w-4 h-4 shrink-0 text-white/80"></i>
                                <span class="sidebar-label truncate">MoM &amp; Audit ISO</span>
                            </span>
                            <i data-lucide="chevron-right" class="sidebar-chevron w-3.5 h-3.5 text-white/60 shrink-0"></i>
                        </a>

                        @if ($user->role?->canInput())
                            <a href="{{ route('actuals.index') }}" class="{{ $navLink(request()->routeIs('actuals.*')) }}" title="Input Realisasi KPI Departemen">
                                <span class="flex items-center gap-3 min-w-0">
                                    <i data-lucide="clipboard-pen" class="w-4 h-4 shrink-0 text-white/80"></i>
                                    <span class="sidebar-label truncate">Input Realisasi KPI</span>
                                </span>
                                <i data-lucide="chevron-right" class="sidebar-chevron w-3.5 h-3.5 text-white/60 shrink-0"></i>
                            </a>
                        @endif

                        @if ($user->role?->canApprove())
                            <a href="{{ route('approvals.index') }}" class="{{ $navLink(request()->routeIs('approvals.*')) }}" title="Persetujuan Realisasi KPI">
                                <span class="flex items-center gap-3 min-w-0">
                                    <i data-lucide="check-check" class="w-4 h-4 shrink-0 text-white/80"></i>
                                    <span class="sidebar-label truncate">Persetujuan KPI</span>
                                </span>
                                <i data-lucide="chevron-right" class="sidebar-chevron w-3.5 h-3.5 text-white/60 shrink-0"></i>
                            </a>
                        @endif

                        <a href="{{ route('reports.index') }}" class="{{ $navLink(request()->routeIs('reports.*')) }}" title="Laporan KPI (PDF/CSV)">
                            <span class="flex items-center gap-3 min-w-0">
                                <i data-lucide="file-bar-chart" class="w-4 h-4 shrink-0 text-white/80"></i>
                                <span class="sidebar-label truncate">Laporan KPI</span>
                            </span>
                            <i data-lucide="chevron-right" class="sidebar-chevron w-3.5 h-3.5 text-white/60 shrink-0"></i>
                        </a>

                        <div class="my-2 mx-4 border-t border-white/15"></div>
                        <p class="px-4 pb-1 text-[10px] uppercase tracking-wider text-white/50 sidebar-label">Divisi Produksi</p>

                        <a href="{{ route('manager.home-spv') }}" class="{{ $navLink(request()->routeIs('manager.*')) }}" title="Portal Manager Home SPV (21 Modul)">
                            <span class="flex items-center gap-3 min-w-0">
                                <i data-lucide="layout-grid" class="w-4 h-4 shrink-0 text-white/80"></i>
                                <span class="sidebar-label truncate">Portal Manager</span>
                            </span>
                            <i data-lucide="chevron-right" class="sidebar-chevron w-3.5 h-3.5 text-white/60 shrink-0"></i>
                        </a>

                        <a href="{{ route('line.home', ['line' => 'pz6']) }}" class="{{ $navLink(request()->routeIs('line.*')) }}" title="Workspace 6 Line Produksi (20 Modul)">
                            <span class="flex items-center gap-3 min-w-0">
                                <i data-lucide="factory" class="w-4 h-4 shrink-0 text-white/80"></i>
                                <span class="sidebar-label truncate">Line Produksi (6)</span>
                            </span>
                            <i data-lucide="chevron-right" class="sidebar-chevron w-3.5 h-3.5 text-white/60 shrink-0"></i>
                        </a>

                        <a href="{{ route('surat-perintaan-perbaikan.index') }}" class="{{ $navLink(request()->routeIs('surat-perintaan-perbaikan.index')) }}" title="Surat Permintaan Perbaikan">
                            <span class="flex items-center gap-3 min-w-0">
                                <i data-lucide="clipboard-list" class="w-4 h-4 shrink-0 text-white/80"></i>
                                <span class="sidebar-label truncate">Surat Permintaan Perbaikan</span>
                            </span>
                            <i data-lucide="chevron-right" class="sidebar-chevron w-3.5 h-3.5 text-white/60 shrink-0"></i>
                        </a>

                        @can('create', \App\Models\RepairOrder::class)
                            <a href="{{ route('surat-perintaan-perbaikan.create') }}" class="{{ $navLink(request()->routeIs('surat-perintaan-perbaikan.create', 'surat-perintaan-perbaikan.edit')) }}" title="Form Permohonan Perbaikan">
                                <span class="flex items-center gap-3 min-w-0">
                                    <i data-lucide="file-plus-2" class="w-4 h-4 shrink-0 text-white/80"></i>
                                    <span class="sidebar-label truncate">Form Permohonan</span>
                                </span>
                                <i data-lucide="chevron-right" class="sidebar-chevron w-3.5 h-3.5 text-white/60 shrink-0"></i>
                            </a>
                        @endcan

                        <a href="{{ route('utility.index') }}" class="{{ $navLink(request()->routeIs('utility.*')) }}" title="Dashboard Utility (Air, Listrik, Solar & CNG)">
                            <span class="flex items-center gap-3 min-w-0">
                                <i data-lucide="zap" class="w-4 h-4 shrink-0 text-white/80"></i>
                                <span class="sidebar-label truncate">Dashboard Utility</span>
                            </span>
                            <i data-lucide="chevron-right" class="sidebar-chevron w-3.5 h-3.5 text-white/60 shrink-0"></i>
                        </a>

                        <a href="{{ route('opac.index') }}" class="{{ $navLink(request()->routeIs('opac.index')) }}" title="Laporan OPAC Update (Form 5.6-1D)">
                            <span class="flex items-center gap-3 min-w-0">
                                <i data-lucide="target" class="w-4 h-4 shrink-0 text-white/80"></i>
                                <span class="sidebar-label truncate">Laporan OPAC</span>
                            </span>
                            <i data-lucide="chevron-right" class="sidebar-chevron w-3.5 h-3.5 text-white/60 shrink-0"></i>
                        </a>

                        <a href="{{ route('opac.kpi.index') }}" class="{{ $navLink(request()->routeIs('opac.kpi.*')) }}" title="Sistem KPI OPAC & Sync Server Induk">
                            <span class="flex items-center gap-3 min-w-0">
                                <i data-lucide="database" class="w-4 h-4 shrink-0 text-white/80"></i>
                                <span class="sidebar-label truncate">KPI OPAC &amp; Sync</span>
                            </span>
                            <i data-lucide="chevron-right" class="sidebar-chevron w-3.5 h-3.5 text-white/60 shrink-0"></i>
                        </a>

                        <a href="{{ route('print.index') }}" class="{{ $navLink(request()->routeIs('surat-perintaan-perbaikan.print', 'print.index')) }}" title="Cetak Form ISO 9001 PDF">
                            <span class="flex items-center gap-3 min-w-0">
                                <i data-lucide="printer" class="w-4 h-4 shrink-0 text-white/80"></i>
                                <span class="sidebar-label truncate">Cetak PDF ISO</span>
                            </span>
                            <i data-lucide="chevron-right" class="sidebar-chevron w-3.5 h-3.5 text-white/60 shrink-0"></i>
                        </a>

                        <div class="my-2 mx-4 border-t border-white/15"></div>
                        <p class="px-4 pb-1 text-[10px] uppercase tracking-wider text-white/50 sidebar-label">Divisi Maintenance</p>

                        <a href="{{ route('dashboard.delay') }}" class="{{ $navLink(request()->routeIs('dashboard.delay')) }}" title="Machine Performance">
                            <span class="flex items-center gap-3 min-w-0">
                                <i data-lucide="bar-chart-3" class="w-4 h-4 shrink-0 text-white/80"></i>
                                <span class="sidebar-label truncate">Machine Performance</span>
                            </span>
                            <i data-lucide="chevron-right" class="sidebar-chevron w-3.5 h-3.5 text-white/60 shrink-0"></i>
                        </a>

                        <a href="{{ route('preventive-maintenance.index') }}" class="{{ $navLink(request()->routeIs('preventive-maintenance.*')) }}" title="Preventive Maintenance (PM Terjadwal & % Completion)">
                            <span class="flex items-center gap-3 min-w-0">
                                <i data-lucide="calendar-check" class="w-4 h-4 shrink-0 text-white/80"></i>
                                <span class="sidebar-label truncate">Preventive Maintenance</span>
                            </span>
                            <i data-lucide="chevron-right" class="sidebar-chevron w-3.5 h-3.5 text-white/60 shrink-0"></i>
                        </a>

                        <a href="{{ route('spareparts.index') }}" class="{{ $navLink(request()->routeIs('spareparts.*')) }}" title="Manajemen Stok & Mutasi Sparepart Mesin">
                            <span class="flex items-center gap-3 min-w-0">
                                <i data-lucide="package-search" class="w-4 h-4 shrink-0 text-white/80"></i>
                                <span class="sidebar-label truncate">Manajemen Sparepart</span>
                            </span>
                            <i data-lucide="chevron-right" class="sidebar-chevron w-3.5 h-3.5 text-white/60 shrink-0"></i>
                        </a>

                        <div class="my-2 mx-4 border-t border-white/15"></div>
                        <p class="px-4 pb-1 text-[10px] uppercase tracking-wider text-white/50 sidebar-label">Divisi QA</p>

                        @php
                            $qaActiveTab = request()->routeIs('qa-schedule.*') ? request()->query('tab', 'sst') : null;
                        @endphp
                        <div class="px-4 pt-1 pb-0.5 text-[9px] font-bold uppercase tracking-wider text-blue-200/80 sidebar-label">
                            Pengujian &amp; Analisa Larutan
                        </div>
                        <a href="{{ route('qa-schedule.index', ['tab' => 'sst']) }}" class="{{ $navLink($qaActiveTab === 'sst') }}" title="SST — Schedule, In Progress &amp; List Hasil SST">
                            <span class="flex items-center gap-3 min-w-0">
                                <i data-lucide="flask-conical" class="w-4 h-4 shrink-0 text-white/80"></i>
                                <span class="sidebar-label truncate">SST</span>
                            </span>
                            <i data-lucide="chevron-right" class="sidebar-chevron w-3.5 h-3.5 text-white/60 shrink-0"></i>
                        </a>
                        <a href="{{ route('qa-schedule.index', ['tab' => 'thickness']) }}" class="{{ $navLink($qaActiveTab === 'thickness') }}" title="Thickness — Schedule, Hasil &amp; Status">
                            <span class="flex items-center gap-3 min-w-0">
                                <i data-lucide="ruler" class="w-4 h-4 shrink-0 text-white/80"></i>
                                <span class="sidebar-label truncate">Thickness</span>
                            </span>
                            <i data-lucide="chevron-right" class="sidebar-chevron w-3.5 h-3.5 text-white/60 shrink-0"></i>
                        </a>
                        <a href="{{ route('qa-schedule.index', ['tab' => 'cass']) }}" class="{{ $navLink($qaActiveTab === 'cass') }}" title="CASS Test — Schedule, In Progress &amp; List Hasil">
                            <span class="flex items-center gap-3 min-w-0">
                                <i data-lucide="test-tube-2" class="w-4 h-4 shrink-0 text-white/80"></i>
                                <span class="sidebar-label truncate">CASS Test</span>
                            </span>
                            <i data-lucide="chevron-right" class="sidebar-chevron w-3.5 h-3.5 text-white/60 shrink-0"></i>
                        </a>
                        <a href="{{ route('qa-schedule.index', ['tab' => 'analisa']) }}" class="{{ $navLink($qaActiveTab === 'analisa' || request()->routeIs('solution-analysis.*')) }}" title="Analisa Chemical — Schedule, Hasil &amp; List Hasil Analisa">
                            <span class="flex items-center gap-3 min-w-0">
                                <i data-lucide="beaker" class="w-4 h-4 shrink-0 text-white/80"></i>
                                <span class="sidebar-label truncate">Analisa Chemical</span>
                            </span>
                            <i data-lucide="chevron-right" class="sidebar-chevron w-3.5 h-3.5 text-white/60 shrink-0"></i>
                        </a>
                        <a href="{{ route('qa-schedule.index', ['tab' => 'kalibrasi']) }}" class="{{ $navLink($qaActiveTab === 'kalibrasi' || request()->routeIs('qa-calibration.*')) }}" title="Kalibrasi Eksternal &amp; Verifikasi Internal Alat Ukur (FES-PQA-0-002)">
                            <span class="flex items-center gap-3 min-w-0">
                                <i data-lucide="gauge" class="w-4 h-4 shrink-0 text-white/80"></i>
                                <span class="sidebar-label truncate">Kalibrasi &amp; Verifikasi</span>
                            </span>
                            <i data-lucide="chevron-right" class="sidebar-chevron w-3.5 h-3.5 text-white/60 shrink-0"></i>
                        </a>

                        <div class="px-4 pt-2 pb-0.5 text-[9px] font-bold uppercase tracking-wider text-blue-200/80 sidebar-label">
                            Audit &amp; Meeting
                        </div>
                        <a href="{{ route('qa-schedule.index', ['tab' => 'audit']) }}" class="{{ $navLink($qaActiveTab === 'audit') }}" title="Audit — Schedule, Progress &amp; Hasil Audit">
                            <span class="flex items-center gap-3 min-w-0">
                                <i data-lucide="shield-check" class="w-4 h-4 shrink-0 text-white/80"></i>
                                <span class="sidebar-label truncate">Audit (ISO / Cust.)</span>
                            </span>
                            <i data-lucide="chevron-right" class="sidebar-chevron w-3.5 h-3.5 text-white/60 shrink-0"></i>
                        </a>
                        <a href="{{ route('qa-schedule.index', ['tab' => 'meeting']) }}" class="{{ $navLink($qaActiveTab === 'meeting') }}" title="Meeting Internal &amp; Meeting Eksternal">
                            <span class="flex items-center gap-3 min-w-0">
                                <i data-lucide="users" class="w-4 h-4 shrink-0 text-white/80"></i>
                                <span class="sidebar-label truncate">Meeting Int. &amp; Eks.</span>
                            </span>
                            <i data-lucide="chevron-right" class="sidebar-chevron w-3.5 h-3.5 text-white/60 shrink-0"></i>
                        </a>

                        <div class="my-2 mx-4 border-t border-white/15"></div>
                        <p class="px-4 pb-1 text-[10px] uppercase tracking-wider text-white/50 sidebar-label">Purchasing (Adm.)</p>

                        <a href="{{ route('progress.index') }}" class="{{ $navLink(request()->routeIs('progress.*')) }}" title="Progress, Sparepart & BAST">
                            <span class="flex items-center gap-3 min-w-0">
                                <i data-lucide="wrench" class="w-4 h-4 shrink-0 text-white/80"></i>
                                <span class="sidebar-label truncate">Progress &amp; Sparepart</span>
                            </span>
                            <i data-lucide="chevron-right" class="sidebar-chevron w-3.5 h-3.5 text-white/60 shrink-0"></i>
                        </a>

                        <a href="{{ route('procurement.index') }}" class="{{ $navLink(request()->routeIs('procurement.*')) }}" title="Manajemen Pengadaan Barang (PR, PO & Budget ERP)">
                            <span class="flex items-center gap-3 min-w-0">
                                <i data-lucide="shopping-cart" class="w-4 h-4 shrink-0 text-white/80"></i>
                                <span class="sidebar-label truncate">Pengadaan Barang</span>
                            </span>
                            <i data-lucide="chevron-right" class="sidebar-chevron w-3.5 h-3.5 text-white/60 shrink-0"></i>
                        </a>

                        <div class="my-2 mx-4 border-t border-white/15"></div>
                        <p class="px-4 pb-1 text-[10px] uppercase tracking-wider text-white/50 sidebar-label">Divisi Marketing &amp; CSO</p>

                        <a href="{{ route('incoming.index') }}" class="{{ $navLink(request()->routeIs('incoming.*')) }}" title="Incoming Customer, Subcont Buffing & Check Card">
                            <span class="flex items-center gap-3 min-w-0">
                                <i data-lucide="package-check" class="w-4 h-4 shrink-0 text-white/80"></i>
                                <span class="sidebar-label truncate">Incoming &amp; Buffing</span>
                            </span>
                            <i data-lucide="chevron-right" class="sidebar-chevron w-3.5 h-3.5 text-white/60 shrink-0"></i>
                        </a>

                        @if($user->canViewCbdAndPartPrice())
                            <a href="{{ route('cbd.index') }}" class="{{ $navLink(request()->routeIs('cbd.*')) }}" title="CBD Calculator & Form Penawaran">
                                <span class="flex items-center gap-3 min-w-0">
                                    <i data-lucide="calculator" class="w-4 h-4 shrink-0 text-white/80"></i>
                                    <span class="sidebar-label truncate">CBD Calculator</span>
                                </span>
                                <i data-lucide="chevron-right" class="sidebar-chevron w-3.5 h-3.5 text-white/60 shrink-0"></i>
                            </a>
                        @endif

                        <a href="{{ route('marketing-cso.index') }}" class="{{ $navLink(request()->routeIs('marketing-cso.*')) }}" title="Marketing (Part Regular & New Part) dan Kontrol CSO">
                            <span class="flex items-center gap-3 min-w-0">
                                <i data-lucide="briefcase" class="w-4 h-4 shrink-0 text-white/80"></i>
                                <span class="sidebar-label truncate">Marketing &amp; CSO</span>
                            </span>
                            <i data-lucide="chevron-right" class="sidebar-chevron w-3.5 h-3.5 text-white/60 shrink-0"></i>
                        </a>

                        <div class="my-2 mx-4 border-t border-white/15"></div>
                        <p class="px-4 pb-1 text-[10px] uppercase tracking-wider text-white/50 sidebar-label">Divisi HRD &amp; GA</p>

                        <a href="{{ route('hrd.index') }}" class="{{ $navLink(request()->routeIs('hrd.*')) }}" title="HRD, Master Karyawan, Absensi, Cuti & Lembur">
                            <span class="flex items-center gap-3 min-w-0">
                                <i data-lucide="users" class="w-4 h-4 shrink-0 text-white/80"></i>
                                <span class="sidebar-label truncate">HRD &amp; Karyawan</span>
                            </span>
                            <i data-lucide="chevron-right" class="sidebar-chevron w-3.5 h-3.5 text-white/60 shrink-0"></i>
                        </a>

                        <a href="{{ route('users-audit.index') }}" class="{{ $navLink(request()->routeIs('users-audit.*')) }}" title="Master Karyawan / User & Audit">
                            <span class="flex items-center gap-3 min-w-0">
                                <i data-lucide="users" class="w-4 h-4 shrink-0 text-white/80"></i>
                                <span class="sidebar-label truncate">Karyawan &amp; Audit</span>
                            </span>
                            <i data-lucide="chevron-right" class="sidebar-chevron w-3.5 h-3.5 text-white/60 shrink-0"></i>
                        </a>

                        <a href="{{ route('guide.index') }}" class="{{ $navLink(request()->routeIs('guide.*')) }}" title="Panduan SOP & Video Tutorial">
                            <span class="flex items-center gap-3 min-w-0">
                                <i data-lucide="play-circle" class="w-4 h-4 shrink-0 text-white/80"></i>
                                <span class="sidebar-label truncate">Panduan &amp; SOP</span>
                            </span>
                            <i data-lucide="chevron-right" class="sidebar-chevron w-3.5 h-3.5 text-white/60 shrink-0"></i>
                        </a>

                        <div class="my-2 mx-4 border-t border-white/15"></div>
                        <p class="px-4 pb-1 text-[10px] uppercase tracking-wider text-white/50 sidebar-label">AI Assistant</p>

                        <a href="{{ route('admin-ai.chat') }}" class="{{ $navLink(request()->routeIs('admin-ai.*')) }}" title="Admin AI Agent — Asisten Administrasi Lintas Divisi">
                            <span class="flex items-center gap-3 min-w-0">
                                <i data-lucide="bot" class="w-4 h-4 shrink-0 text-white/80"></i>
                                <span class="sidebar-label truncate">Admin AI</span>
                            </span>
                            <i data-lucide="chevron-right" class="sidebar-chevron w-3.5 h-3.5 text-white/60 shrink-0"></i>
                        </a>
                    </nav>
                </div>

                {{-- Circular Collapse Button at Bottom (Exact SB Admin 2 / EPINDO Style) --}}
                <div class="py-4 flex justify-center border-t border-white/15">
                    <button type="button" onclick="toggleDesktopSidebar()" class="{{ $isProductionFullscreen ? 'hidden' : 'hidden lg:flex' }} w-10 h-10 rounded-full bg-white/20 hover:bg-white/30 text-white items-center justify-center transition" title="Kecilkan / Lebarkan Menu">
                        <i data-lucide="chevron-left" class="sidebar-toggle-icon w-4 h-4 transition-transform duration-200"></i>
                    </button>
                    <button type="button" onclick="toggleMobileSidebar(false)" class="flex {{ $isProductionFullscreen ? '' : 'lg:hidden' }} w-10 h-10 rounded-full bg-white/20 hover:bg-white/30 text-white items-center justify-center">
                        <i data-lucide="x" class="w-4 h-4"></i>
                    </button>
                </div>
            </aside>

            {{-- RIGHT CONTENT COLUMN --}}
            <div class="flex-1 flex flex-col min-w-0">
                {{-- CLEAN WHITE TOPBAR (Matching EPINDO Portal) --}}
                <header class="h-16 bg-white border-b border-[#e3e6f0] shadow-[0_0.15rem_1.75rem_0_rgba(58,59,69,0.08)] sticky top-0 z-30 px-4 sm:px-6 flex items-center justify-between gap-3 no-print">
                    <div class="flex items-center gap-3 min-w-0">
                        <button type="button" onclick="toggleMobileSidebar(true)" class="{{ $isProductionFullscreen ? '' : 'lg:hidden' }} p-2 rounded-lg text-[#4e73df] hover:bg-slate-100" title="Buka Menu Utama ERP">
                            <i data-lucide="menu" class="w-5 h-5"></i>
                        </button>

                        <div class="hidden sm:flex items-center gap-2 min-w-0">
                            <span class="text-xs font-bold text-[#4e73df] bg-blue-50 border border-blue-100 px-2.5 py-1 rounded-md truncate">
                                PT. Elektroplating Superindo
                            </span>
                            <span class="hidden md:inline text-[11px] text-slate-400 truncate">{{ $user->level?->hint() }}</span>
                        </div>
                    </div>

                    <div class="flex items-center gap-2.5 sm:gap-3.5 shrink-0">
                        {{-- System / Simulation Date --}}
                        @if($user->isAdminIso() || config('app.demo_mode'))
                            <form method="POST" action="{{ route('system.sim-date') }}" class="hidden md:flex items-center gap-1.5 bg-[#f8f9fc] border border-[#d1d3e2] px-2.5 py-1 rounded-md text-xs">
                                <i data-lucide="calendar" class="w-3.5 h-3.5 text-[#4e73df]"></i>
                                <input type="date" name="sim_date" value="{{ $today->format('Y-m-d') }}" onchange="this.form.submit()" class="bg-transparent text-slate-700 font-mono text-[11px] font-semibold focus:outline-none">
                            </form>
                        @endif

                        {{-- Demo User Switcher --}}
                        @if(config('app.demo_mode') && ($demoUsers ?? collect())->isNotEmpty())
                            <form method="POST" action="{{ route('demo.switch-user') }}" class="hidden xl:flex items-center">
                                @csrf
                                <select name="user_id" onchange="this.form.submit()" class="bg-[#f8f9fc] text-slate-700 border border-[#d1d3e2] rounded-md px-2.5 py-1.5 text-[11px] font-semibold focus:outline-none focus:border-[#4e73df]">
                                    @foreach($demoUsers as $du)
                                        <option value="{{ $du->id }}" @selected($du->id === $user->id)>
                                            [Lv.{{ $du->levelValue() }}] {{ $du->name }}
                                        </option>
                                    @endforeach
                                </select>
                            </form>
                        @endif

                        {{-- EPI chat Topbar Shortcut (Matching EPINDO Live Chat placement) --}}
                        <button type="button" onclick="toggleEpiChat(true)" class="flex items-center gap-1.5 px-2.5 py-1.5 rounded-lg bg-blue-50 hover:bg-blue-100 text-[#4e73df] border border-blue-200 font-bold text-xs transition" title="Tanya EPI chat (Suara & Teks)">
                            <i data-lucide="message-circle-question" class="w-4 h-4"></i>
                            <span class="hidden sm:inline">EPI chat</span>
                            <span class="w-2 h-2 rounded-full bg-[#1cc88a]"></span>
                        </button>

                        {{-- Notification Bell (SLA + Meeting/Audit + Kalibrasi + Due Date) --}}
                        @php
                            $meetingNotifs = app(\App\Services\MeetingNotificationService::class)->unreadForUser($user, $today);
                            try {
                                $calibAlerts = app(\App\Services\InstrumentCalibrationService::class)->calibrationAlertSummary($today);
                            } catch (\Throwable) {
                                $calibAlerts = ['overdue_count' => 0, 'due_7d_count' => 0, 'due_30d_count' => 0, 'total_urgent' => 0, 'top_items' => []];
                            }
                            try {
                                $newPartAlerts = app(\App\Services\NewPartWorkflowService::class)->pendingActionAlerts($user);
                            } catch (\Throwable) {
                                $newPartAlerts = [];
                            }
                            $totalBell = $alerts['total_count'] + $meetingNotifs->count() + ($calibAlerts['total_urgent'] > 0 ? 1 : 0) + count($newPartAlerts);
                        @endphp
                        <div class="relative" id="notif-wrapper">
                            <button type="button" onclick="toggleNotifDropdown()" class="relative flex items-center gap-1.5 px-2.5 py-1.5 rounded-lg text-[#4e73df] hover:bg-blue-50 font-bold text-xs transition" title="Notifikasi SLA, Meeting/Audit & Due Date">
                                <i data-lucide="bell" class="w-4 h-4"></i>
                                <span class="hidden sm:inline">Notifikasi</span>
                                @if($totalBell > 0)
                                    <span class="px-1.5 py-0.5 bg-[#e74a3b] text-white font-mono text-[10px] font-extrabold rounded-full leading-none">
                                        {{ $totalBell }}
                                    </span>
                                @endif
                            </button>

                            <div id="notif-dropdown" class="hidden absolute right-0 mt-2 w-[330px] sm:w-[400px] bg-white text-slate-800 rounded-lg shadow-xl border border-[#e3e6f0] overflow-hidden z-50">
                                <div class="px-4 py-3 bg-[#4e73df] text-white flex items-center justify-between">
                                    <span class="text-xs font-bold flex items-center gap-1.5">
                                        <i data-lucide="bell-ring" class="w-4 h-4"></i> Peringatan SLA, MoM/Audit &amp; Due Date
                                    </span>
                                    <span class="text-[10px] font-mono text-blue-100">{{ $today->format('d-m-Y') }}</span>
                                </div>
                                <div class="max-h-[400px] overflow-y-auto divide-y divide-slate-100">
                                    @if(($calibAlerts['total_urgent'] ?? 0) > 0 || ($calibAlerts['due_30d_count'] ?? 0) > 0)
                                        <div class="p-3 bg-indigo-50/70">
                                            <div class="flex items-center justify-between gap-2 mb-1.5">
                                                <span class="text-[10px] font-extrabold uppercase text-indigo-900">
                                                    Kalibrasi &amp; Verifikasi Alat Ukur
                                                </span>
                                                <a href="{{ route('qa-schedule.index', ['tab' => 'kalibrasi']) }}" class="text-[10px] font-bold text-[#4e73df] hover:underline">
                                                    Buka Hub →
                                                </a>
                                            </div>
                                            <div class="flex flex-wrap gap-1.5 mb-2 text-[10px] font-mono">
                                                @if(($calibAlerts['overdue_count'] ?? 0) > 0)
                                                    <span class="px-1.5 py-0.5 rounded bg-rose-100 text-rose-800 font-bold">Overdue: {{ $calibAlerts['overdue_count'] }}</span>
                                                @endif
                                                @if(($calibAlerts['due_7d_count'] ?? 0) > 0)
                                                    <span class="px-1.5 py-0.5 rounded bg-amber-100 text-amber-800 font-bold">≤7 Hari: {{ $calibAlerts['due_7d_count'] }}</span>
                                                @endif
                                                @if(($calibAlerts['due_30d_count'] ?? 0) > 0)
                                                    <span class="px-1.5 py-0.5 rounded bg-blue-100 text-blue-800 font-bold">8–30 Hari: {{ $calibAlerts['due_30d_count'] }}</span>
                                                @endif
                                            </div>
                                            @if(!empty($calibAlerts['top_items']))
                                                <div class="space-y-1.5">
                                                    @foreach($calibAlerts['top_items'] as $ci)
                                                        <div class="p-2 bg-white rounded border {{ $ci['severity'] === 'overdue' ? 'border-rose-200' : 'border-amber-200' }} flex items-center justify-between gap-2">
                                                            <div class="min-w-0">
                                                                <div class="font-bold text-[11px] {{ $ci['severity'] === 'overdue' ? 'text-rose-700' : 'text-slate-800' }} truncate">
                                                                    [{{ $ci['code'] }}] {{ $ci['name'] }}
                                                                </div>
                                                                <div class="text-[10px] text-slate-500">
                                                                    {{ $ci['type'] }} · Due {{ $ci['due_date'] }}
                                                                    @if($ci['days_diff'] < 0)
                                                                        (lewat {{ abs($ci['days_diff']) }} hari)
                                                                    @else
                                                                        (H-{{ $ci['days_diff'] }})
                                                                    @endif
                                                                </div>
                                                            </div>
                                                            <a href="{{ route('qa-schedule.index', ['tab' => 'kalibrasi']) }}" class="px-2 py-1 bg-indigo-600 text-white rounded text-[10px] font-bold shrink-0">Cek</a>
                                                        </div>
                                                    @endforeach
                                                </div>
                                            @endif
                                        </div>
                                    @endif
                                    @if(!empty($newPartAlerts))
                                        <div class="p-3 bg-emerald-50/70">
                                            <div class="flex items-center justify-between gap-2 mb-1.5">
                                                <span class="text-[10px] font-extrabold uppercase text-emerald-900">
                                                    Handoff New Part ({{ count($newPartAlerts) }})
                                                </span>
                                                <a href="{{ route('marketing-cso.new-parts.pipeline') }}" class="text-[10px] font-bold text-[#4e73df] hover:underline">
                                                    Pipeline →
                                                </a>
                                            </div>
                                            <div class="space-y-1.5">
                                                @foreach($newPartAlerts as $npa)
                                                    <div class="p-2 bg-white rounded border {{ $npa['severity'] === 'rose' ? 'border-rose-200' : 'border-emerald-200' }} flex items-center justify-between gap-2">
                                                        <div class="min-w-0">
                                                            <div class="font-bold text-[11px] {{ $npa['severity'] === 'rose' ? 'text-rose-700' : 'text-slate-800' }} truncate">
                                                                [{{ $npa['code'] }}] {{ $npa['title'] }}
                                                            </div>
                                                            <div class="text-[10px] text-slate-500 truncate">{{ $npa['message'] }}</div>
                                                        </div>
                                                        <a href="{{ $npa['url'] }}" class="px-2 py-1 bg-emerald-700 text-white rounded text-[10px] font-bold shrink-0">Buka</a>
                                                    </div>
                                                @endforeach
                                            </div>
                                        </div>
                                    @endif
                                    @if($meetingNotifs->isNotEmpty())
                                        <div class="p-3 bg-amber-50/70">
                                            <div class="text-[10px] font-extrabold uppercase text-amber-800 mb-2">Meeting, Audit &amp; Due Date ({{ $meetingNotifs->count() }})</div>
                                            <div class="space-y-2">
                                                @foreach($meetingNotifs as $mn)
                                                    <div class="p-2.5 bg-white rounded border {{ str_contains($mn->notif_type, 'overdue') ? 'border-rose-300' : 'border-amber-200' }} flex items-center justify-between gap-2">
                                                        <div class="min-w-0">
                                                            <div class="font-bold text-[11px] {{ str_contains($mn->notif_type, 'overdue') ? 'text-rose-700' : 'text-slate-800' }} truncate">{{ $mn->title }}</div>
                                                            <div class="text-[10px] text-slate-500 truncate">{{ $mn->message }}</div>
                                                        </div>
                                                        <form method="POST" action="{{ route('meetings.notifications.read', $mn) }}" data-no-dsig>
                                                            @csrf
                                                            <button type="submit" class="px-2 py-1 bg-[#4e73df] text-white rounded text-[10px] font-bold shrink-0">Buka</button>
                                                        </form>
                                                    </div>
                                                @endforeach
                                            </div>
                                        </div>
                                    @endif
                                    @if($totalBell === 0)
                                        <div class="p-6 text-center text-xs text-slate-400">Semua pekerjaan sesuai jadwal.</div>
                                    @else
                                        @if($alerts['overdue']->isNotEmpty())
                                            <div class="p-3 bg-rose-50/60">
                                                <div class="text-[10px] font-extrabold uppercase text-[#e74a3b] mb-2">SPK Overdue ({{ $alerts['overdue']->count() }})</div>
                                                <div class="space-y-2">
                                                    @foreach($alerts['overdue'] as $item)
                                                        <div class="p-2.5 bg-white rounded border border-rose-200 flex items-center justify-between gap-2">
                                                            <div class="min-w-0">
                                                                <div class="font-mono font-bold text-[#e74a3b] text-[11px]">{{ $item['order']->nomor }} ({{ $item['order']->dari_line }})</div>
                                                                <div class="text-[10px] font-semibold text-slate-600">{{ $item['sla']['label'] }}</div>
                                                            </div>
                                                            <a href="{{ route('surat-perintaan-perbaikan.edit', $item['order']) }}" class="px-2 py-1 bg-slate-100 hover:bg-slate-200 text-slate-700 rounded text-[10px] font-bold">Detail</a>
                                                        </div>
                                                    @endforeach
                                                </div>
                                            </div>
                                        @endif
                                        @if($alerts['pending_reschedule']->isNotEmpty())
                                            <div class="p-3 bg-purple-50/60">
                                                <div class="text-[10px] font-extrabold uppercase text-purple-700 mb-2">Menunggu Approval Reschedule ({{ $alerts['pending_reschedule']->count() }})</div>
                                                <div class="space-y-2">
                                                    @foreach($alerts['pending_reschedule'] as $item)
                                                        @php $prs = $item['order']->pendingReschedule(); @endphp
                                                        <div class="p-2.5 bg-white rounded border border-purple-200 flex items-center justify-between gap-2">
                                                            <div class="min-w-0">
                                                                <div class="font-mono font-bold text-purple-800 text-[11px]">{{ $item['order']->nomor }}</div>
                                                                <div class="text-[10px] text-slate-600">Usulan: <b>{{ $prs?->new_date->format('d-m-Y') }}</b></div>
                                                            </div>
                                                            <a href="{{ route('surat-perintaan-perbaikan.index', ['sla' => 'PENDING_RESCHEDULE']) }}" class="px-2 py-1 bg-[#4e73df] text-white rounded text-[10px] font-bold">Review</a>
                                                        </div>
                                                    @endforeach
                                                </div>
                                            </div>
                                        @endif
                                    @endif
                                </div>
                            </div>
                        </div>

                        <div class="h-7 w-px bg-[#e3e6f0]"></div>

                        {{-- User Profile & Logout (Matching Right Corner "SUDADI") --}}
                        <div class="flex items-center gap-2.5">
                            <div class="text-right leading-tight">
                                <div class="text-xs font-bold uppercase text-slate-600">{{ $user->name }}</div>
                                <div class="text-[10px] text-[#4e73df] font-semibold">{{ $user->level?->shortLabel() }}</div>
                            </div>
                            <div class="w-8 h-8 rounded-full bg-[#4e73df] text-white font-bold text-xs flex items-center justify-center uppercase shrink-0">
                                {{ mb_substr($user->name, 0, 2) }}
                            </div>
                            <form method="POST" action="{{ route('logout') }}">
                                @csrf
                                <button type="submit" class="p-1.5 text-slate-400 hover:text-[#e74a3b] hover:bg-rose-50 rounded-lg transition" title="Keluar / Logout">
                                    <i data-lucide="log-out" class="w-4 h-4"></i>
                                </button>
                            </form>
                        </div>
                    </div>
                </header>

                {{-- OVERDUE ALERT STRIP (SUBTLE CLEAN STYLE) --}}
                @if($alerts['overdue']->isNotEmpty() || $alerts['pending_reschedule']->isNotEmpty())
                    <div class="bg-rose-50/90 border-b border-rose-200 px-4 sm:px-6 py-2 no-print">
                        <div class="flex flex-wrap items-center justify-between gap-2 text-xs">
                            <div class="flex items-center gap-2 text-rose-700 font-semibold">
                                <span class="status-dot status-dot-red"></span>
                                <span>
                                    Peringatan ({{ $today->format('d-m-Y') }}):
                                    @if($alerts['overdue']->isNotEmpty())
                                        {{ $alerts['overdue']->count() }} SPK melewati Kesanggupan Tanggal
                                    @endif
                                    @if($alerts['overdue']->isNotEmpty() && $alerts['pending_reschedule']->isNotEmpty()) • @endif
                                    @if($alerts['pending_reschedule']->isNotEmpty())
                                        {{ $alerts['pending_reschedule']->count() }} Reschedule menunggu Approval
                                    @endif
                                </span>
                            </div>
                            <a href="{{ route('dashboard.delay') }}" class="text-[11px] font-bold text-[#4e73df] hover:underline">Lihat Dashboard SLA →</a>
                        </div>
                    </div>
                @endif

                {{-- FLASH MESSAGES --}}
                @if(session('success') || session('error') || $errors->any())
                    <div class="px-4 sm:px-6 pt-4 no-print">
                        @if(session('success'))
                            <div class="mb-2 px-4 py-3 rounded-lg bg-emerald-50 border-l-4 border-[#1cc88a] text-emerald-900 text-xs font-semibold flex items-center justify-between gap-2 shadow-2xs">
                                <div class="flex items-center gap-2">
                                    <i data-lucide="check-circle-2" class="w-4 h-4 text-[#1cc88a] shrink-0"></i>
                                    <span>{{ session('success') }}</span>
                                </div>
                                <button type="button" onclick="this.parentElement.remove()" class="text-emerald-600 hover:text-emerald-900"><i data-lucide="x" class="w-4 h-4"></i></button>
                            </div>
                        @endif
                        @if(session('error'))
                            <div class="mb-2 px-4 py-3 rounded-lg bg-rose-50 border-l-4 border-[#e74a3b] text-rose-900 text-xs font-semibold flex items-center justify-between gap-2 shadow-2xs">
                                <div class="flex items-center gap-2">
                                    <i data-lucide="alert-triangle" class="w-4 h-4 text-[#e74a3b] shrink-0"></i>
                                    <span>{{ session('error') }}</span>
                                </div>
                                <button type="button" onclick="this.parentElement.remove()" class="text-rose-600 hover:text-rose-900"><i data-lucide="x" class="w-4 h-4"></i></button>
                            </div>
                        @endif
                        @if($errors->any())
                            <div class="mb-2 px-4 py-3 rounded-lg bg-rose-50 border-l-4 border-[#e74a3b] text-rose-900 text-xs shadow-2xs">
                                <div class="font-bold mb-1">Periksa kembali input berikut:</div>
                                <ul class="list-disc list-inside space-y-0.5">
                                    @foreach($errors->all() as $err)
                                        <li>{{ $err }}</li>
                                    @endforeach
                                </ul>
                            </div>
                        @endif
                    </div>
                @endif

                {{-- MAIN PAGE CONTENT --}}
                <main class="flex-1 {{ $isProductionFullscreen ? 'p-3 sm:p-4' : 'p-4 sm:p-6' }}">
                    @yield('content')
                </main>

                <footer class="px-6 py-3 bg-white border-t border-[#e3e6f0] text-center text-[11px] text-slate-400 no-print">
                    Copyright &copy; {{ date('Y') }} PT. Elektroplating Superindo — ISO 9001 Control System (FES-AGA-0-007)
                </footer>
            </div>
        </div>

        @include('partials.modals')
        @include('partials.epi-chat')
    @include('partials.digital-signature-gate')
    @else
        @yield('content')
    @endauth

    <script>
        function toggleDesktopSidebar() {
            const sb = document.getElementById('epindo-sidebar');
            if (!sb) return;
            sb.classList.toggle('collapsed');
            localStorage.setItem('epindo_sidebar_collapsed', sb.classList.contains('collapsed') ? '1' : '0');
        }
        function toggleMobileSidebar(open) {
            const sb = document.getElementById('epindo-sidebar');
            const bd = document.getElementById('mobile-sidebar-backdrop');
            if (!sb || !bd) return;
            if (open) {
                sb.classList.remove('-translate-x-full');
                bd.classList.remove('hidden');
            } else {
                sb.classList.add('-translate-x-full');
                bd.classList.add('hidden');
            }
        }
        document.addEventListener('DOMContentLoaded', () => {
            if (localStorage.getItem('epindo_sidebar_collapsed') === '1' && window.innerWidth >= 1024) {
                document.getElementById('epindo-sidebar')?.classList.add('collapsed');
            }
        });
    </script>
    {{-- Notifikasi real-time perubahan data (diisi oleh resources/js/app.js). --}}
    <div id="erp-realtime-toasts"
         class="pointer-events-none fixed bottom-4 right-4 z-[100] flex w-[min(92vw,22rem)] flex-col gap-2"></div>

    @stack('scripts')
</body>
</html>
