<?php

namespace App\Services\EngAi\Agent;

use App\Services\EngAi\Graph\OntologyQueryService;

/**
 * Chemistry tool: ambil standar parameter proses dan indikasi out-of-spec
 * dari ontologi Neo4j (proses → parameter → std_min/std_max).
 */
class ChemistryTool implements Tool
{
    public function __construct(protected OntologyQueryService $ontology) {}

    public function name(): string
    {
        return 'chemistry_tool';
    }

    /**
     * @param  array<string, mixed>  $params
     */
    public function execute(array $params): ToolResult
    {
        $process = $params['process'] ?? null;
        $parameter = $params['parameter'] ?? null;
        $line = $params['line'] ?? null;

        if ($process === null && $parameter === null) {
            return new ToolResult(
                $this->name(),
                false,
                [],
                'Proses atau parameter harus disertakan.',
                0.0,
                []
            );
        }

        $citations = [];
        $data = [];

        if ($process !== null) {
            $procParams = $this->ontology->processParameters($process);

            foreach ($procParams as $pp) {
                if ($parameter !== null && strtolower((string) $pp['process']) !== strtolower($process)) {
                    continue;
                }

                $foundParams = [];

                foreach ($pp['parameters'] as $p) {
                    if ($parameter !== null && strtolower((string) ($p['name'] ?? '')) !== strtolower($parameter)) {
                        continue;
                    }

                    $foundParams[] = [
                        'name' => $p['name'],
                        'unit' => $p['unit'],
                        'std_min' => $p['std_min'],
                        'std_max' => $p['std_max'],
                    ];

                    $citations[] = [
                        'source' => 'neo4j_ontology',
                        'type' => 'parameter_standard',
                        'process' => $process,
                        'parameter' => $p['name'],
                        'std_min' => $p['std_min'],
                        'std_max' => $p['std_max'],
                    ];
                }

                if ($foundParams !== []) {
                    $data['process'] = $pp['process'];
                    $data['parameters'] = $foundParams;
                }
            }
        }

        if ($data === []) {
            return new ToolResult(
                $this->name(),
                false,
                [],
                'Tidak ada standar parameter yang ditemukan untuk proses/parameter tersebut.',
                0.3,
                $citations
            );
        }

        return new ToolResult(
            $this->name(),
            true,
            $data,
            'Standar parameter proses ditemukan dari ontologi Neo4j.',
            0.85,
            $citations
        );
    }

    public function isApplicable(array $context): bool
    {
        return isset($context['process']) || isset($context['parameter']);
    }
}
