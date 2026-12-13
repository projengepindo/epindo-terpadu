<?php

namespace App\Services\EngAi\Agent;

use App\Services\EngAi\Graph\OntologyQueryService;

/**
 * Root cause tool: gabungkan analisa defek dan parameter untuk menemukan
 * akar penyebab masalah proses.
 */
class RootCauseTool implements Tool
{
    public function __construct(protected OntologyQueryService $ontology) {}

    public function name(): string
    {
        return 'root_cause_tool';
    }

    /**
     * @param  array<string, mixed>  $params
     */
    public function execute(array $params): ToolResult
    {
        $defectName = $params['defect_name'] ?? null;
        $process = $params['process'] ?? null;
        $line = $params['line'] ?? null;

        $citations = [];
        $data = [];

        // 1. Defek → penyebab → solusi
        if ($defectName !== null) {
            $resolutions = $this->ontology->defectResolution($defectName);

            foreach ($resolutions as $resolution) {
                $defect = $resolution['defect'] ?? [];
                $causes = $resolution['causes'] ?? [];
                $solutions = $resolution['solutions'] ?? [];

                $data['defect_analysis'] = [
                    'defect' => $defect['name'] ?? null,
                    'category' => $defect['category'] ?? null,
                    'description' => $defect['description'] ?? null,
                    'possible_causes' => array_map(fn ($c) => $c['name'] ?? null, $causes),
                    'possible_solutions' => array_map(fn ($s) => $s['name'] ?? null, $solutions),
                ];

                $citations[] = [
                    'source' => 'neo4j_ontology',
                    'type' => 'root_cause_defect',
                    'defect' => $defect['name'] ?? null,
                ];
            }
        }

        // 2. Proses → parameter standar (basis pembanding out-of-spec)
        if ($process !== null) {
            $procParams = $this->ontology->processParameters($process);

            foreach ($procParams as $pp) {
                $data['process_standards'][$pp['process']] = array_map(
                    fn ($p) => [
                        'name' => $p['name'],
                        'unit' => $p['unit'],
                        'std_min' => $p['std_min'],
                        'std_max' => $p['std_max'],
                    ],
                    $pp['parameters']
                );

                $citations[] = [
                    'source' => 'neo4j_ontology',
                    'type' => 'root_cause_parameter',
                    'process' => $process,
                    'parameter_count' => count($pp['parameters']),
                ];
            }
        }

        // 3. Line → defek yang tercatat
        if ($line !== null) {
            $lineDefects = $this->ontology->lineDefects($line);

            foreach ($lineDefects as $ld) {
                $defects = $ld['defects'] ?? [];

                if ($defects !== []) {
                    $data['line_defect_history'] = [
                        'line' => $ld['line'],
                        'recorded_defects' => array_map(fn ($d) => $d['name'] ?? null, $defects),
                    ];

                    $citations[] = [
                        'source' => 'neo4j_ontology',
                        'type' => 'root_cause_line',
                        'line' => $line,
                        'defect_count' => count($defects),
                    ];
                }
            }
        }

        if ($data === []) {
            return new ToolResult(
                $this->name(),
                false,
                [],
                'Tidak cukup informasi untuk analisa akar penyebab.',
                0.3,
                $citations
            );
        }

        return new ToolResult(
            $this->name(),
            true,
            $data,
            'Analisa akar penyebab dari ontologi Neo4j selesai.',
            0.80,
            $citations
        );
    }

    public function isApplicable(array $context): bool
    {
        return isset($context['defect_name']) || isset($context['process']) || isset($context['line']);
    }
}
