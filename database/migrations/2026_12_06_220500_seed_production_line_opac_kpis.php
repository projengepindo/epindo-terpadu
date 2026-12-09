<?php

use App\Models\Department;
use App\Models\Kpi;
use App\Models\KpiPeriod;
use App\Models\KpiTarget;
use App\Models\OpacItem;
use App\Models\ProductionLine;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    public function up(): void
    {
        $prdDept = Department::where('code', 'PRD')->first();
        if (! $prdDept) {
            return;
        }

        $lines = ProductionLine::orderBy('id')->get();
        $ngOpac = OpacItem::where('section_code', 'ng_internal')
            ->whereNotNull('production_line')
            ->get()
            ->keyBy(fn ($i) => strtoupper((string) $i->production_line));

        $defaultNg = [
            'PZ6' => 0.30,
            'PZIR' => 0.25,
            'PN1' => 0.52,
            'PBR' => 1.14,
            'PHC' => 2.60,
            'PEN' => 0.19,
        ];

        $sort = 20;
        foreach ($lines as $line) {
            $code = strtoupper($line->code);
            $ngItem = $ngOpac->get($code);
            $ngDefault = $ngItem?->target_year_achievement ?? ($defaultNg[$code] ?? 1.0);

            $specs = [
                [
                    'code' => "NG-{$code}",
                    'name' => "NG Internal Line {$code}",
                    'perspective' => 'internal_process',
                    'unit' => '%',
                    'polarity' => 'min',
                    'default_target' => $ngDefault,
                    'data_source' => 'erp',
                    'formula_note' => "Persentase NG internal hasil inspeksi Line {$code} (target OPAC)",
                ],
                [
                    'code' => "OEE-{$code}",
                    'name' => "OEE Line {$code}",
                    'perspective' => 'internal_process',
                    'unit' => '%',
                    'polarity' => 'max',
                    'default_target' => 85.0,
                    'data_source' => 'erp',
                    'formula_note' => "Availability x Performance x Quality Line {$code}",
                ],
                [
                    'code' => "QCPC-{$code}",
                    'name' => "Kepatuhan Parameter QCPC Line {$code}",
                    'perspective' => 'internal_process',
                    'unit' => '%',
                    'polarity' => 'max',
                    'default_target' => 95.0,
                    'data_source' => 'erp',
                    'formula_note' => "Kepatuhan check sheet chemical, pH, temp & ampere Line {$code}",
                ],
                [
                    'code' => "5S-{$code}",
                    'name' => "Skor 5S Line {$code}",
                    'perspective' => 'learning_growth',
                    'unit' => 'poin',
                    'polarity' => 'max',
                    'default_target' => 90.0,
                    'data_source' => 'manual',
                    'formula_note' => "Skor audit 5S area Line {$code}",
                ],
                [
                    'code' => "SS-{$code}",
                    'name' => "Suggestion System Line {$code}",
                    'perspective' => 'learning_growth',
                    'unit' => 'x kejadian',
                    'polarity' => 'max',
                    'default_target' => 1.0,
                    'data_source' => 'manual',
                    'formula_note' => "Jumlah ide perbaikan (kaizen/SS) per bulan di Line {$code}",
                ],
            ];

            foreach ($specs as $spec) {
                $kpi = Kpi::updateOrCreate(
                    ['code' => $spec['code']],
                    [
                        'department_id' => $prdDept->id,
                        'production_line_id' => $line->id,
                        'name' => $spec['name'],
                        'perspective' => $spec['perspective'],
                        'unit' => $spec['unit'],
                        'polarity' => $spec['polarity'],
                        'weight' => 0,
                        'default_target' => $spec['default_target'],
                        'cap_percent' => 120,
                        'frequency' => 'monthly',
                        'data_source' => $spec['data_source'],
                        'formula_note' => $spec['formula_note'],
                        'sort_order' => $sort++,
                        'is_active' => true,
                    ]
                );

                // Seed target bulanan 2026 dari OPAC untuk NG tiap line
                if ($spec['code'] === "NG-{$code}" && is_array($ngItem?->monthly_targets)) {
                    foreach ($ngItem->monthly_targets as $m => $val) {
                        $month = (int) $m;
                        if ($month >= 1 && $month <= 12 && $val !== null) {
                            $period = KpiPeriod::forDate(2026, $month);
                            KpiTarget::updateOrCreate(
                                ['kpi_id' => $kpi->id, 'kpi_period_id' => $period->id],
                                ['target_value' => (float) $val]
                            );
                        }
                    }
                }
            }
        }
    }

    public function down(): void
    {
        $codes = [];
        foreach (['PZ6', 'PZIR', 'PN1', 'PBR', 'PHC', 'PEN'] as $c) {
            foreach (['NG', 'OEE', 'QCPC', '5S', 'SS'] as $p) {
                $codes[] = "{$p}-{$c}";
            }
        }
        Kpi::whereIn('code', $codes)->delete();
    }
};
