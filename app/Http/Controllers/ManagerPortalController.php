<?php

namespace App\Http\Controllers;

use App\Services\ManagerPortalService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\View\View;

class ManagerPortalController extends Controller
{
    public function __construct(
        private readonly ManagerPortalService $portalService,
    ) {}

    public function homeSpv(Request $request): View
    {
        $year = max(2020, min(2035, (int) $request->input('year', 2026)));
        $month = $request->filled('month') ? max(1, min(12, (int) $request->input('month'))) : null;

        $simDate = session('sim_date');
        $refDate = $simDate ? Carbon::parse($simDate)->startOfDay() : null;

        $portal = $this->portalService->build($year, $month, $refDate);

        return view('manager.home-spv', [
            'portal' => $portal,
        ]);
    }
}
