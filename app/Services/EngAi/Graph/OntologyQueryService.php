<?php

namespace App\Services\EngAi\Graph;

use Illuminate\Support\Str;
use Throwable;

/**
 * Melintasi ontologi Neo4j untuk mengambil konteksEngineering AI Agent.
 *
 * Digunakan sebagai tambahan bukti (evidence) dalam `EngAiService::ask`:
 *  - defek → penyebab → solusi
 *  - proses → parameter standar
 *  - parameter → defek yang ditimbulkan saat out of spec
 *  - bukti dokumen yang mendukung setiap simpul
 *
 * Semua metode mengembalikan array kosong bila Neo4j tidak tersedia.
 */
class OntologyQueryService
{
    public function __construct(protected Neo4jClient $neo4j) {}

    /**
     * Cari rute defek → penyebab → solusi untuk nama defek tertentu.
     *
     * @return array<int, array{defect: array, causes: array<int, array>, solutions: array<int, array>}>
     */
    public function defectResolution(string $defectName, int $limit = 5): array
    {
        if (! $this->neo4j->isAvailable()) {
            return [];
        }

        $cypher = '
            MATCH (d:Defect {name: $defectName})
            OPTIONAL MATCH (d)-[:HAS_CAUSE]->(c:Cause)
            OPTIONAL MATCH (d)-[:HAS_SOLUTION]->(s:Solution)
            WITH d, collect(DISTINCT c) AS causes, collect(DISTINCT s) AS solutions
            RETURN d { .name, .category, .description } AS defect,
                   causes,
                   solutions
            LIMIT $limit
        ';

        try {
            $rows = $this->neo4j->rows($cypher, [
                'defectName' => $defectName,
                'limit' => $limit,
            ]);
        } catch (Throwable $e) {
            return [];
        }

        $result = [];

        foreach ($rows as $row) {
            $defect = $row['defect'] ?? null;
            $causes = $row['causes'] ?? [];
            $solutions = $row['solutions'] ?? [];

            if (! is_array($causes)) {
                $causes = [];
            }

            if (! is_array($solutions)) {
                $solutions = [];
            }

            $result[] = [
                'defect' => $this->normalizeNode($defect),
                'causes' => array_map(fn ($c) => $this->normalizeNode($c), array_filter($causes)),
                'solutions' => array_map(fn ($s) => $this->normalizeNode($s), array_filter($solutions)),
            ];
        }

        return $result;
    }

    /**
     * Cari parameter standar untuk proses tertentu.
     *
     * @return array<int, array{process: string, parameters: array<int, array}>}
     */
    public function processParameters(string $processName, int $limit = 20): array
    {
        if (! $this->neo4j->isAvailable()) {
            return [];
        }

        $cypher = '
            MATCH (p:Process {name: $processName})-[:HAS_PARAMETER]->(pr:Parameter)
            RETURN p.name AS process,
                   collect(pr { .name, .unit, .std_min, .std_max }) AS parameters
            LIMIT $limit
        ';

        try {
            $rows = $this->neo4j->rows($cypher, [
                'processName' => $processName,
                'limit' => $limit,
            ]);
        } catch (Throwable $e) {
            return [];
        }

        $result = [];

        foreach ($rows as $row) {
            $parameters = (array) ($row['parameters'] ?? []);

            $result[] = [
                'process' => $row['process'] ?? $processName,
                'parameters' => array_map(fn ($pr) => $this->normalizeNode($pr), $parameters),
            ];
        }

        return $result;
    }

    /**
     * Cari defek yang disebabkan oleh parameter out of spec pada proses.
     *
     * @return array<int, array{parameter: string, defects: array<int, array}>}
     */
    public function parameterDefects(string $processName, int $limit = 20): array
    {
        if (! $this->neo4j->isAvailable()) {
            return [];
        }

        $cypher = '
            MATCH (p:Process {name: $processName})-[:HAS_PARAMETER]->(pr:Parameter)-[r:CAUSES_DEFECT]->(d:Defect)
            RETURN pr.name AS parameter, r.condition AS condition, r.actual AS actual, r.standard AS standard,
                   collect(d { .name, .category, .description }) AS defects
            LIMIT $limit
        ';

        try {
            $rows = $this->neo4j->rows($cypher, [
                'processName' => $processName,
                'limit' => $limit,
            ]);
        } catch (Throwable $e) {
            return [];
        }

        $result = [];

        foreach ($rows as $row) {
            $defects = (array) ($row['defects'] ?? []);

            $result[] = [
                'parameter' => $row['parameter'] ?? null,
                'condition' => $row['condition'] ?? null,
                'actual' => $row['actual'] ?? null,
                'standard' => $row['standard'] ?? null,
                'defects' => array_map(fn ($d) => $this->normalizeNode($d), $defects),
            ];
        }

        return $result;
    }

    /**
     * Cari semua defek terkait dengan suatu line produksi.
     *
     * @return array<int, array{line: string, defects: array<int, array}>}
     */
    public function lineDefects(string $lineCode, int $limit = 20): array
    {
        if (! $this->neo4j->isAvailable()) {
            return [];
        }

        $cypher = '
            MATCH (l:Line {code: $lineCode})-[:HAS_DEFECT]->(d:Defect)
            OPTIONAL MATCH (d)-[:HAS_CAUSE]->(c:Cause)
            OPTIONAL MATCH (d)-[:HAS_SOLUTION]->(s:Solution)
            RETURN l.code AS line,
                   collect(DISTINCT d { .name, .category, .description }) AS defects,
                   collect(DISTINCT c { .name, .description }) AS causes,
                   collect(DISTINCT s { .name, .description, .verification }) AS solutions
            LIMIT $limit
        ';

        try {
            $rows = $this->neo4j->rows($cypher, [
                'lineCode' => $lineCode,
                'limit' => $limit,
            ]);
        } catch (Throwable $e) {
            return [];
        }

        $result = [];

        foreach ($rows as $row) {
            $result[] = [
                'line' => $row['line'] ?? $lineCode,
                'defects' => array_map(fn ($d) => $this->normalizeNode($d), (array) ($row['defects'] ?? [])),
                'causes' => array_map(fn ($c) => $this->normalizeNode($c), array_filter((array) ($row['causes'] ?? []))),
                'solutions' => array_map(fn ($s) => $this->normalizeNode($s), array_filter((array) ($row['solutions'] ?? []))),
            ];
        }

        return $result;
    }

    /**
     * Cari defek yang cocok dengan kata kunci dalam pertanyaan pengguna.
     *
     * @return array<int, array{defect: array, causes: array<int, array>, solutions: array<int, array>}>
     */
    public function searchByQuestion(string $question, int $limit = 5): array
    {
        if (! $this->neo4j->isAvailable()) {
            return [];
        }

        $terms = collect(preg_split('/\s+/', Str::lower($question)))
            ->map(fn ($t) => trim($t, '.,;:!?()[]{}'))
            ->filter(fn ($t) => Str::length($t) >= 4)
            ->unique()
            ->take(6)
            ->values()
            ->all();

        if ($terms === []) {
            return [];
        }

        $cypher = '
            MATCH (d:Defect)
            WHERE ANY(t IN $terms WHERE toLower(d.name) CONTAINS t OR toLower(d.description) CONTAINS t)
            OPTIONAL MATCH (d)-[:HAS_CAUSE]->(c:Cause)
            OPTIONAL MATCH (d)-[:HAS_SOLUTION]->(s:Solution)
            WITH d, collect(DISTINCT c) AS causes, collect(DISTINCT s) AS solutions
            RETURN d { .name, .category, .description } AS defect,
                   causes,
                   solutions
            LIMIT $limit
        ';

        try {
            $rows = $this->neo4j->rows($cypher, [
                'terms' => $terms,
                'limit' => $limit,
            ]);
        } catch (Throwable $e) {
            return [];
        }

        $result = [];

        foreach ($rows as $row) {
            $result[] = [
                'defect' => $this->normalizeNode($row['defect'] ?? null),
                'causes' => array_map(fn ($c) => $this->normalizeNode($c), array_filter((array) ($row['causes'] ?? []))),
                'solutions' => array_map(fn ($s) => $this->normalizeNode($s), array_filter((array) ($row['solutions'] ?? []))),
            ];
        }

        return $result;
    }

    /**
     * Gabungkan semua konteks graf yang relevan dengan pertanyaan ke dalam teks
     * yang bisa dimasukkan sebagai bagian evidence dalam prompt DeepSeek.
     */
    public function contextText(string $question, ?string $line = null): string
    {
        $parts = [];

        $defects = $this->searchByQuestion($question);

        foreach ($defects as $item) {
            $defect = $item['defect'] ?? [];
            $causes = $item['causes'] ?? [];
            $solutions = $item['solutions'] ?? [];

            $parts[] = sprintf(
                'Defek: %s (%s). %s',
                $defect['name'] ?? '-',
                $defect['category'] ?? '-',
                $defect['description'] ?? ''
            );

            if ($causes !== []) {
                $parts[] = '  Penyebab: '.implode('; ', array_map(fn ($c) => $c['name'] ?? '-', $causes));
            }

            if ($solutions !== []) {
                $parts[] = '  Solusi: '.implode('; ', array_map(fn ($s) => $s['name'] ?? '-', $solutions));
            }
        }

        if ($line !== null && $line !== '') {
            $lineDefects = $this->lineDefects($line);

            foreach ($lineDefects as $ld) {
                $defects = $ld['defects'] ?? [];

                if ($defects === []) {
                    continue;
                }

                $parts[] = "\nDefek pada Line {$line}:";

                foreach ($defects as $d) {
                    $parts[] = sprintf(
                        '  - %s: %s',
                        $d['name'] ?? '-',
                        $d['description'] ?? ''
                    );
                }
            }
        }

        return $parts === [] ? '' : implode("\n", $parts);
    }

    /**
     * @param  array<string, mixed>|null  $node
     */
    protected function normalizeNode(?array $node): array
    {
        if (! is_array($node)) {
            return [];
        }

        // Neo4j membungkus properti node di dalam kunci 'properties'.
        $props = isset($node['properties']) ? (array) $node['properties'] : $node;

        return [
            'name' => $props['name'] ?? null,
            'category' => $props['category'] ?? null,
            'description' => $props['description'] ?? null,
            'unit' => $props['unit'] ?? null,
            'std_min' => $props['std_min'] ?? null,
            'std_max' => $props['std_max'] ?? null,
            'verification' => $props['verification'] ?? null,
        ];
    }
}
