<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\EpindoTableApiService;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class EpindoTableApiController extends Controller
{
    public function __construct(
        private readonly EpindoTableApiService $apiService,
    ) {}

    public function catalog(): JsonResponse
    {
        return response()->json($this->apiService->catalog());
    }

    public function forecastHours(Request $request): JsonResponse
    {
        [$year, $month, $line] = $this->extractParams($request);

        return response()->json($this->apiService->forecastAndHours($year, $month, $line));
    }

    public function customerIncoming(Request $request): JsonResponse
    {
        [$year, $month, $line] = $this->extractParams($request);

        return response()->json($this->apiService->customerIncoming($year, $month, $line));
    }

    public function productionCapacity(Request $request): JsonResponse
    {
        [$year, $month, $line] = $this->extractParams($request);

        return response()->json($this->apiService->productionCapacity($year, $month, $line));
    }

    public function jigAvailability(Request $request): JsonResponse
    {
        [$year, $month, $line] = $this->extractParams($request);

        return response()->json($this->apiService->jigAvailability($year, $month, $line));
    }

    public function manpower(Request $request): JsonResponse
    {
        [$year, $month, $line] = $this->extractParams($request);

        return response()->json($this->apiService->manpower($year, $month, $line));
    }

    public function maintenanceDowntime(Request $request): JsonResponse
    {
        [$year, $month, $line] = $this->extractParams($request);

        return response()->json($this->apiService->maintenanceDowntime(
            $year,
            $month,
            $line,
            $request->string('date_from')->toString() ?: null,
            $request->string('date_to')->toString() ?: null
        ));
    }

    public function qualityNg(Request $request): JsonResponse
    {
        [$year, $month, $line] = $this->extractParams($request);

        return response()->json($this->apiService->qualityNg($year, $month, $line));
    }

    public function qcpcChemical(Request $request): JsonResponse
    {
        [$year, $month, $line] = $this->extractParams($request);

        return response()->json($this->apiService->qcpcChemical($year, $month, $line));
    }

    public function qcpcParameters(Request $request): JsonResponse
    {
        [$year, $month, $line] = $this->extractParams($request);

        return response()->json($this->apiService->qcpcParameters($year, $month, $line));
    }

    public function oeeAnalytics(Request $request): JsonResponse
    {
        $year = $request->filled('year') ? (int) $request->input('year') : 2026;
        $month = $request->filled('month')
            ? (int) $request->input('month')
            : ($request->filled('oee_month') ? (int) $request->input('oee_month') : null);
        $line = $request->string('line')->toString() ?: 'ALL';
        $dateFrom = $request->string('date_from')->toString() ?: null;
        $dateTo = $request->string('date_to')->toString() ?: null;

        $simDate = session('sim_date');
        $refDate = $simDate ? Carbon::parse($simDate)->startOfDay() : null;

        return response()->json($this->apiService->oeeAnalytics($year, $month, $line, $dateFrom, $dateTo, $refDate));
    }

    /**
     * @return array{0: int, 1: int, 2: string}
     */
    private function extractParams(Request $request): array
    {
        $year = max(2020, min(2035, (int) $request->input('year', 2026)));
        $rawMonth = $request->input('month', $request->input('oee_month', 11));
        $month = max(1, min(12, (int) $rawMonth));
        $line = $request->string('line')->toString() ?: 'ALL';

        return [$year, $month, $line];
    }
}
