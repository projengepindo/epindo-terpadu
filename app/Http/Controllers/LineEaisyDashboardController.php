<?php

namespace App\Http\Controllers;

use App\Services\LineChecksheetLiveService;
use App\Services\LineWorkspaceService;
use Illuminate\Http\Request;
use Illuminate\View\View;

class LineEaisyDashboardController extends Controller
{
    public const FEATURES = [
        'monitoring-temperature' => [
            'nav_label' => 'Monitor Temperature',
            'card_title' => 'Monitoring Temperature Suhu',
            'description' => 'Pemantauan parameter suhu proses degreasing, anodic, plating, hingga oven sesuai Form 4.2-1D-4.',
            'cta' => 'Buka Monitoring Suhu',
            'icon' => 'thermometer',
            'color' => 'blue',
            'data_key' => 'temperature',
        ],
        'checksheet-ph' => [
            'nav_label' => 'Checksheet pH',
            'card_title' => 'Checksheet pH Chromating',
            'description' => 'Pencatatan dan monitoring nilai pH proses chromating sesuai Form 4.2-1D-4.',
            'cta' => 'Buka Checksheet pH',
            'icon' => 'flask-conical',
            'color' => 'teal',
            'data_key' => 'ph',
        ],
        'checksheet-ampere' => [
            'nav_label' => 'Checksheet Ampere',
            'card_title' => 'Checksheet Ampere',
            'description' => 'Pencatatan dan monitoring nilai ampere per proses sesuai Form 4.2-1D-4.',
            'cta' => 'Buka Checksheet Ampere',
            'icon' => 'activity',
            'color' => 'amber',
            'data_key' => 'ampere',
        ],
        'laporan-pemagnetan' => [
            'nav_label' => 'Laporan Pemagnetan',
            'card_title' => 'Laporan Pemagnetan',
            'description' => 'Pencatatan dan monitoring jumlah part jatuh pada tiap proses per shift.',
            'cta' => 'Buka Laporan Pemagnetan',
            'icon' => 'magnet',
            'color' => 'violet',
            'data_key' => 'pemagnetan',
        ],
        'autonomous-maintenance' => [
            'nav_label' => 'Autonomous Maintenance',
            'card_title' => 'Autonomous Maintenance',
            'description' => 'Checklist item check pemeliharaan mandiri (level larutan, bak proses, agitasi, dan lainnya) per proses.',
            'cta' => 'Buka Autonomous Maintenance',
            'icon' => 'clipboard-check',
            'color' => 'emerald',
            'data_key' => 'autonomous_mtc',
        ],
        'penambahan-chemical' => [
            'nav_label' => 'Penambahan Chemical',
            'card_title' => 'Penambahan Chemical',
            'description' => 'Monitoring penambahan, pemakaian chemical line, dan jurnal sinkronisasi stok ERP per shift.',
            'cta' => 'Buka Penambahan Chemical',
            'icon' => 'droplets',
            'color' => 'sky',
            'data_key' => 'penambahan_chemical',
        ],
        'verifikasi-dozing-pump' => [
            'nav_label' => 'Verifikasi Dozing Pump',
            'card_title' => 'Verifikasi Dozing Pump',
            'description' => 'Verifikasi supply, timer, standar, dan judgement kinerja dozing pump mingguan per proses.',
            'cta' => 'Buka Verifikasi Dozing Pump',
            'icon' => 'box',
            'color' => 'indigo',
            'data_key' => 'dozing_pump',
        ],
    ];

    public function __construct(
        private readonly LineWorkspaceService $workspaceService,
        private readonly LineChecksheetLiveService $liveChecksheet,
    ) {}

    public function dashboard(Request $request, string $line): View
    {
        return $this->renderPage($request, $line, 'dashboard');
    }

    public function feature(Request $request, string $line, string $feature): View
    {
        abort_unless(array_key_exists($feature, self::FEATURES), 404);

        return $this->renderPage($request, $line, $feature);
    }

    private function renderPage(Request $request, string $line, string $activeKey): View
    {
        $lineCode = $this->workspaceService->resolveLineCode($line);
        abort_if(! $lineCode, 404, "Line produksi '{$line}' tidak ditemukan.");

        $profile = LineWorkspaceService::LINE_PROFILES[$lineCode];
        $year = max(2024, min(2035, (int) $request->input('year', (int) date('Y'))));
        $month = max(1, min(12, (int) $request->input('month', (int) date('n'))));

        $live = $this->liveChecksheet->fetchForLine($lineCode, $year, $month);

        return view('lines.eaisy-dashboard', [
            'profile' => $profile,
            'allLines' => LineWorkspaceService::LINE_PROFILES,
            'features' => self::FEATURES,
            'activeKey' => $activeKey,
            'activeFeature' => $activeKey !== 'dashboard' ? self::FEATURES[$activeKey] : null,
            'year' => $year,
            'month' => $month,
            'live' => $live,
        ]);
    }
}
