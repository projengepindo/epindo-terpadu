<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Print Check Sheet pH Chromating — Line {{ $profile['display'] }}</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <style>
        @page {
            size: A4 landscape;
            margin: 6mm;
        }
        body {
            background: #f1f5f9;
            font-family: ui-sans-serif, system-ui, -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif;
        }
        .print-page {
            width: 285mm;
            margin: 10px auto;
            background: #ffffff;
            padding: 4mm;
            box-shadow: 0 2px 10px rgba(15, 23, 42, 0.08);
        }
        @media print {
            body { background: #ffffff !important; margin: 0; padding: 0; }
            .no-print { display: none !important; }
            .print-page {
                width: 100%;
                margin: 0;
                padding: 0;
                box-shadow: none;
                page-break-after: always;
            }
            .print-page:last-child { page-break-after: auto; }
            * { -webkit-print-color-adjust: exact !important; print-color-adjust: exact !important; }
        }
    </style>
</head>
<body>
    {{-- TOOLBAR CETAK --}}
    <div class="no-print sticky top-0 z-20 bg-slate-900 text-white px-5 py-3 flex flex-wrap items-center justify-between gap-3 shadow">
        <div class="text-xs sm:text-sm font-bold">
            Print Out Check Sheet pH Chromating — {{ $profile['name'] }} ({{ count($sheets) }} halaman)
        </div>
        <div class="flex items-center gap-2 flex-wrap">
            @foreach(['blue' => 'Blue', 'yellow' => 'Yellow', 'black' => 'Black', 'sealer' => 'Sealer', 'all' => 'Semua (4 Halaman)'] as $ck => $cl)
                <a href="{{ route('line.checksheet.ph-print', ['line' => $profile['slug'], 'year' => $year, 'month' => $month, 'week' => $sheets[0]['week'] ?? 1, 'chromate' => $ck]) }}"
                   class="px-3 py-1.5 rounded-lg text-xs font-bold transition {{ $chromate === $ck ? 'bg-blue-500 text-white' : 'bg-slate-700 hover:bg-slate-600 text-slate-100' }}">
                    {{ $cl }}
                </a>
            @endforeach
            <button type="button" onclick="window.print()"
                    class="px-4 py-1.5 rounded-lg bg-emerald-500 hover:bg-emerald-600 text-white text-xs font-extrabold cursor-pointer">
                🖨️ Cetak / Simpan PDF (A4 Landscape)
            </button>
            <button type="button" onclick="window.close()"
                    class="px-3 py-1.5 rounded-lg bg-slate-700 hover:bg-slate-600 text-xs font-semibold cursor-pointer">
                Tutup
            </button>
        </div>
    </div>

    @foreach($sheets as $idx => $sheet)
        <div class="print-page">
            @include('lines._chromate_ph_sheet', [
                'sheet' => $sheet,
                'profile' => $profile,
                'pageNumber' => $idx + 1,
                'pageTotal' => count($sheets),
            ])
        </div>
    @endforeach
</body>
</html>
