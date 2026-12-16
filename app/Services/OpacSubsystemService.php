<?php

namespace App\Services;

use App\Models\OpacPlan;

class OpacSubsystemService
{
    /**
     * Agregasi 4 subsistem KPI bawaan ke OPAC monthly_actuals:
     *  - Cost Down (Row 3)
     *  - Audit 5S (Row 4)
     *  - Safety K3 (Row 5)
     *  - Suggestion System (Row 6)
     */
    public function recalculate(OpacPlan $plan): void
    {
        $plan->load(['items', 'costDowns', 'fiveSAudits', 'safetyRecords', 'suggestions']);
        $headcount = max(1, (int) ($plan->active_headcount ?: 292));

        // 3. Cost Down (SUM saving_juta per month)
        $costItem = $plan->items->firstWhere('section_code', 'cost_down');
        if ($costItem) {
            $grouped = $plan->costDowns->groupBy('month');
            $actuals = [];
            for ($m = 1; $m <= 12; $m++) {
                $rows = $grouped->get($m);
                $actuals[(string) $m] = ($rows && $rows->isNotEmpty())
                    ? round((float) $rows->sum('saving_juta'), 2)
                    : null;
            }
            $costItem->update(['monthly_actuals' => $actuals]);
        }

        // 4. 5S (AVG avg_score per month)
        $fiveSItem = $plan->items->firstWhere('section_code', '5s');
        if ($fiveSItem) {
            $grouped = $plan->fiveSAudits->groupBy('month');
            $actuals = [];
            for ($m = 1; $m <= 12; $m++) {
                $rows = $grouped->get($m);
                $actuals[(string) $m] = ($rows && $rows->isNotEmpty())
                    ? round((float) $rows->avg('avg_score'), 2)
                    : null;
            }
            $fiveSItem->update(['monthly_actuals' => $actuals]);
        }

        // 5. Safety (%) (AVG safety_score_pct per month)
        $safetyItem = $plan->items->firstWhere('section_code', 'safety');
        if ($safetyItem) {
            $grouped = $plan->safetyRecords->groupBy('month');
            $actuals = [];
            for ($m = 1; $m <= 12; $m++) {
                $rows = $grouped->get($m);
                $actuals[(string) $m] = ($rows && $rows->isNotEmpty())
                    ? round((float) $rows->avg('safety_score_pct'), 1)
                    : null;
            }
            $safetyItem->update(['monthly_actuals' => $actuals]);
        }

        // 6. Suggestion System (SUM idea_count of Approved/Implemented / active_headcount)
        $ssItem = $plan->items->firstWhere('section_code', 'ss');
        if ($ssItem) {
            $grouped = $plan->suggestions->whereIn('status', ['Approved', 'Implemented'])->groupBy('month');
            $actuals = [];
            for ($m = 1; $m <= 12; $m++) {
                $rows = $grouped->get($m);
                $actuals[(string) $m] = ($rows && $rows->isNotEmpty())
                    ? round(((int) $rows->sum('idea_count')) / $headcount, 2)
                    : null;
            }
            $ssItem->update(['monthly_actuals' => $actuals]);
        }
    }

    /**
     * Tabel inspeksi per line, dibaca dari config/epindo.php agar sesuai
     * penamaan tabel eksisting project_epindo.
     *
     * @return array<string, string>
     */
}
