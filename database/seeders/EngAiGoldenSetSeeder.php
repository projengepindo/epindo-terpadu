<?php

namespace Database\Seeders;

use App\Models\EngAiGoldenSet;
use Illuminate\Database\Seeder;

class EngAiGoldenSetSeeder extends Seeder
{
    public function run(): void
    {
        $cases = [
            // Defect analysis — QCPC parameter out of spec
            [
                'question' => 'Kenapa pH chromate sering out of spec di line PZIR?',
                'category' => 'defect_analysis',
                'expected_line' => 'PZIR',
                'expected_source_type' => 'qcpc',
                'expected_period' => '2026-12',
                'expected_keywords' => ['ph', 'chromate', 'pzir', 'out of spec'],
                'expected_answer' => 'pH chromate out of spec disebabkan parameter di luar standar.',
                'difficulty' => 'easy',
            ],
            [
                'question' => 'Cacat white rust pada SST line PZIR penyebabnya apa?',
                'category' => 'defect_analysis',
                'expected_line' => 'PZIR',
                'expected_source_type' => 'qcpc',
                'expected_period' => '2026-12',
                'expected_keywords' => ['white rust', 'sst', 'pzir', 'penyebab'],
                'difficulty' => 'medium',
            ],
            [
                'question' => 'Parameter caustic soda zinc plating di luar standar?',
                'category' => 'parameter_opt',
                'expected_line' => 'PZ6',
                'expected_source_type' => 'qcpc',
                'expected_period' => '2026-12',
                'expected_keywords' => ['caustic soda', 'zinc plating', 'standar'],
                'difficulty' => 'medium',
            ],
            [
                'question' => 'NG loading tinggi di line PZ6 bulan November?',
                'category' => 'defect_analysis',
                'expected_line' => 'PZ6',
                'expected_source_type' => 'loading',
                'expected_period' => '2026-11',
                'expected_keywords' => ['ng loading', 'tinggi', 'pz6', 'november'],
                'difficulty' => 'medium',
            ],
            [
                'question' => 'Apa yang menyebabkan defect burnt pada zinc plating?',
                'category' => 'defect_analysis',
                'expected_line' => null,
                'expected_source_type' => null,
                'expected_period' => null,
                'expected_keywords' => ['burnt', 'zinc plating', 'penyebab'],
                'difficulty' => 'easy',
            ],
            [
                'question' => 'Kenapa konsentrasi asam kromat turun di chromating?',
                'category' => 'parameter_opt',
                'expected_line' => null,
                'expected_source_type' => 'qcpc',
                'expected_period' => null,
                'expected_keywords' => ['konsentrasi', 'asam kromat', 'chromating'],
                'difficulty' => 'medium',
            ],
            [
                'question' => 'Bagaimana mengatasi poor adhesion pada nickel plating?',
                'category' => 'defect_analysis',
                'expected_line' => null,
                'expected_source_type' => null,
                'expected_period' => null,
                'expected_keywords' => ['poor adhesion', 'nickel plating', 'solusi'],
                'difficulty' => 'medium',
            ],
            [
                'question' => 'Apa standar pH zinc plating yang benar?',
                'category' => 'parameter_opt',
                'expected_line' => null,
                'expected_source_type' => null,
                'expected_period' => null,
                'expected_keywords' => ['ph', 'zinc plating', 'standar'],
                'difficulty' => 'easy',
            ],
            [
                'question' => 'Kenapa NG produksi line PBR meningkat?',
                'category' => 'defect_analysis',
                'expected_line' => 'PBR',
                'expected_source_type' => 'loading',
                'expected_period' => null,
                'expected_keywords' => ['ng', 'pbr', 'meningkat'],
                'difficulty' => 'medium',
            ],
            [
                'question' => 'Parameter suhu zinc plating di luar batas?',
                'category' => 'parameter_opt',
                'expected_line' => null,
                'expected_source_type' => 'qcpc',
                'expected_period' => null,
                'expected_keywords' => ['suhu', 'zinc plating', 'batas'],
                'difficulty' => 'easy',
            ],
            // Root cause analysis
            [
                'question' => 'Mengapa white rust berulang terjadi pada line PZIR?',
                'category' => 'root_cause',
                'expected_line' => 'PZIR',
                'expected_source_type' => 'qcpc',
                'expected_period' => '2026-12',
                'expected_keywords' => ['white rust', 'berulang', 'pzir'],
                'difficulty' => 'hard',
            ],
            [
                'question' => 'Apa akar penyebab NG loading line PZ6?',
                'category' => 'root_cause',
                'expected_line' => 'PZ6',
                'expected_source_type' => 'loading',
                'expected_period' => '2026-11',
                'expected_keywords' => ['ng loading', 'pz6', 'akar penyebab'],
                'difficulty' => 'hard',
            ],
            [
                'question' => 'Kenapa defect burnt muncul setelah ganti parameter?',
                'category' => 'root_cause',
                'expected_line' => null,
                'expected_source_type' => null,
                'expected_period' => null,
                'expected_keywords' => ['burnt', 'ganti parameter', 'penyebab'],
                'difficulty' => 'medium',
            ],
            // Maintenance
            [
                'question' => 'Perawatan apa yang diperlukan untuk bak chromating?',
                'category' => 'maintenance',
                'expected_line' => null,
                'expected_source_type' => null,
                'expected_period' => null,
                'expected_keywords' => ['perawatan', 'bak chromating'],
                'difficulty' => 'medium',
            ],
            [
                'question' => 'Jadwal pembersihan bak zinc plating?',
                'category' => 'maintenance',
                'expected_line' => null,
                'expected_source_type' => null,
                'expected_period' => null,
                'expected_keywords' => ['pembersihan', 'bak zinc plating'],
                'difficulty' => 'medium',
            ],
            // General
            [
                'question' => 'Ringkasan kualitas produksi bulan ini?',
                'category' => 'general',
                'expected_line' => null,
                'expected_source_type' => null,
                'expected_period' => null,
                'expected_keywords' => ['kualitas', 'produksi', 'bulan ini'],
                'difficulty' => 'easy',
            ],
        ];

        // Replicate cases to reach ~50 with different periods/lines
        $expanded = [];
        $periods = ['2026-10', '2026-11', '2026-12'];
        $lines = ['PZ6', 'PZIR', 'PN1', 'PBR', 'PHC', 'PEN'];

        foreach ($cases as $index => $c) {
            $expanded[] = $c;

            // Add variants for major defect categories
            if (in_array($c['category'], ['defect_analysis', 'parameter_opt', 'root_cause'], true) && $index < 10) {
                foreach (array_slice($periods, 0, 2) as $period) {
                    foreach (array_slice($lines, 0, 3) as $line) {
                        if ($c['expected_line'] !== null && $line !== $c['expected_line']) {
                            continue;
                        }

                        $variant = $c;
                        $variant['expected_line'] = $c['expected_line'] ?? $line;
                        $variant['expected_period'] = $period;
                        $variant['question'] = $c['question'].' '.$period.' '.$line;
                        $variant['difficulty'] = 'medium';
                        $expanded[] = $variant;
                    }
                }
            }
        }

        // Trim to exactly 50 active cases
        $expanded = array_slice($expanded, 0, 50);

        foreach ($expanded as $c) {
            EngAiGoldenSet::updateOrCreate(
                ['question' => $c['question']],
                [
                    'category' => $c['category'],
                    'expected_line' => $c['expected_line'],
                    'expected_source_type' => $c['expected_source_type'],
                    'expected_period' => $c['expected_period'],
                    'expected_source_ids' => $c['expected_source_ids'] ?? null,
                    'expected_keywords' => $c['expected_keywords'],
                    'expected_answer' => $c['expected_answer'] ?? null,
                    'difficulty' => $c['difficulty'],
                    'is_active' => true,
                ]
            );
        }

        echo 'Golden set seeder selesai: '.count($expanded).' kasus.'.PHP_EOL;
    }
}
