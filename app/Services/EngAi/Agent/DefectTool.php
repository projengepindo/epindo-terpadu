<?php

namespace App\Services\EngAi\Agent;

use App\Services\EngAi\Graph\OntologyQueryService;

/**
 * Defect tool: analisa defek → penyebab → solusi dari ontologi Neo4j.
 */
class DefectTool implements Tool
{
    public function __construct(protected OntologyQueryService $ontology) {}

    public function name(): string
    {
        return 'defect_tool';
    }

    /**
     * @param  array<string, mixed>  $params
     */
    public function execute(array $params): ToolResult
    {
        $defectName = $params['defect_name'] ?? null;
        $line = $params['line'] ?? null;

        if ($defectName === null && $line === null) {
            return new ToolResult(
                $this->name(),
                false,
                [],
                'Nama defek atau line harus disertakan.',
                0.0,
                []
            );
        }

        $citations = [];
        $data = [];

        if ($defectName !== null) {
            $resolutions = $this->ontology->defectResolution($defectName);

            foreach ($resolutions as $resolution) {
                $defect = $resolution['defect'] ?? [];
                $causes = $resolution['causes'] ?? [];
                $solutions = $resolution['solutions'] ?? [];

                $data['defects'][] = [
                    'name' => $defect['name'] ?? null,
                    'category' => $defect['category'] ?? null,
                    'description' => $defect['description'] ?? null,
                    'causes' => array_map(fn ($c) => $c['name'] ?? null, $causes),
                    'solutions' => array_map(fn ($s) => $s['name'] ?? null, $solutions),
                ];

                $citations[] = [
                    'source' => 'neo4j_ontology',
                    'type' => 'defect_resolution',
                    'defect' => $defect['name'] ?? null,
                    'causes_count' => count($causes),
                    'solutions_count' => count($solutions),
                ];
            }
        }

        if ($line !== null) {
            $lineDefects = $this->ontology->lineDefects($line);

            foreach ($lineDefects as $ld) {
                $defects = $ld['defects'] ?? [];

                foreach ($defects as $d) {
                    $data['line_defects'][] = [
                        'line' => $ld['line'],
                        'defect' => $d['name'] ?? null,
                        'description' => $d['description'] ?? null,
                        'causes' => array_map(fn ($c) => $c['name'] ?? null, $ld['causes'] ?? []),
                        'solutions' => array_map(fn ($s) => $s['name'] ?? null, $ld['solutions'] ?? []),
                    ];
                }
            }
        }

        if ($data === []) {
            return new ToolResult(
                $this->name(),
                false,
                [],
                'Tidak ada informasi defek yang ditemukan dalam ontologi.',
                0.3,
                $citations
            );
        }

        return new ToolResult(
            $this->name(),
            true,
            $data,
            'Informasi defek, penyebab, dan solusi ditemukan dari ontologi Neo4j.',
            0.85,
            $citations
        );
    }

    public function isApplicable(array $context): bool
    {
        return isset($context['defect_name']) || isset($context['line']);
    }
}
