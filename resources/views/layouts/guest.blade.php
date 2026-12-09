<!DOCTYPE html>
<html lang="id" class="h-full bg-slate-950">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    <title>@yield('title', 'Masuk') · {{ config('app.name') }}</title>
    <link rel="icon" type="image/svg+xml" href="{{ asset('images/epindo-logo.svg') }}">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    <script src="https://cdn.tailwindcss.com"></script>
    <script>
        tailwind.config = { theme: { extend: { fontFamily: { sans: ['Inter', 'ui-sans-serif', 'system-ui', 'sans-serif'] } } } };
    </script>
</head>
<body class="h-full font-sans text-slate-800 antialiased">
<div class="flex min-h-full">
    <div class="relative hidden w-1/2 flex-col justify-between overflow-hidden bg-slate-900 p-12 lg:flex">
        <div class="absolute -right-24 -top-24 h-96 w-96 rounded-full bg-emerald-500/20 blur-3xl"></div>
        <div class="absolute -bottom-32 -left-16 h-96 w-96 rounded-full bg-sky-500/10 blur-3xl"></div>

        <div class="relative flex items-center gap-3">
            <x-epindo-logo class="h-11 w-11" />
            <div>
                <p class="text-sm font-semibold text-white">{{ config('app.name') }}</p>
                <p class="text-[11px] text-slate-400">ERP · OPAC · KPI Terintegrasi</p>
            </div>
        </div>

        <div class="relative max-w-md">
            <h2 class="text-3xl font-semibold leading-tight text-white">Ukur kinerja tiap divisi &amp; departemen secara terukur.</h2>
            <p class="mt-4 text-sm leading-relaxed text-slate-400">
                KPI berbobot, target per periode, alur persetujuan berjenjang, dan dashboard yang
                siap dipakai untuk review manajemen bulanan.
            </p>
            <ul class="mt-8 space-y-3 text-sm text-slate-300">
                <li class="flex items-center gap-3"><span class="h-1.5 w-1.5 rounded-full bg-emerald-400"></span> 5 divisi · 12 departemen · 109 KPI elektroplating</li>
                <li class="flex items-center gap-3"><span class="h-1.5 w-1.5 rounded-full bg-emerald-400"></span> Skor otomatis dengan cap pencapaian dan grade A–E</li>
                <li class="flex items-center gap-3"><span class="h-1.5 w-1.5 rounded-full bg-emerald-400"></span> Integrasi ERP, mesin, dan import data</li>
            </ul>
        </div>

        <p class="relative text-xs text-slate-500">© {{ date('Y') }} PT Elektroplating Superindo (EPINDO)</p>
    </div>

    <div class="flex w-full items-center justify-center bg-slate-100 px-4 py-10 lg:w-1/2">
        <div class="w-full max-w-sm">
            <div class="mb-8 lg:hidden">
                <div class="flex items-center gap-3">
                    <x-epindo-logo class="h-10 w-10" />
                    <p class="text-sm font-semibold text-slate-900">{{ config('app.name') }}</p>
                </div>
            </div>

            @yield('content')
        </div>
    </div>
</div>
</body>
</html>
