<?php

namespace App\Services\EngAi\Agent;

/**
 * Format sitasi dari evidence retrieval dan tool result untuk disisipkan
 * ke dalam prompt DeepSeek dan jawaban akhir.
 */
class CitationFormatter
{
    /**
     * @param  array<int, array<string, mixed>>  $evidence
     * @param  array<int, ToolResult>  $toolResults
     * @return array<int, array<string, mixed>>
     */
    public function format(array $evidence, array $toolResults = []): array
    {
        $citations = [];
        $index = 1;

        foreach ($evidence as $item) {
            $metadata = (array) ($item['metadata'] ?? []);

            $citations[] = [
                'id' => $index,
                'source' => $item['source_type'] ?? 'internal',
                'title' => $item['title'] ?? '',
                'snippet' => $item['snippet'] ?? '',
                'score' => $item['score'] ?? null,
                'line' => $metadata['line'] ?? null,
                'period' => $metadata['period'] ?? null,
                'kind' => $metadata['kind'] ?? null,
                'document_no' => $metadata['document_no'] ?? null,
                'page' => $metadata['page'] ?? null,
                'url' => $metadata['url'] ?? null,
            ];

            $index++;
        }

        foreach ($toolResults as $toolResult) {
            foreach ($toolResult->citations as $cite) {
                $citations[] = array_merge([
                    'id' => $index,
                    'source' => 'neo4j_ontology',
                    'tool' => $toolResult->name(),
                ], $cite);

                $index++;
            }
        }

        return $citations;
    }

    /**
     * Buat teks sitasi ringkas untuk dimasukkan ke prompt.
     */
    public function formatText(array $citations): string
    {
        if ($citations === []) {
            return '- (tidak ada bukti sitasi)';
        }

        $lines = [];

        foreach ($citations as $cite) {
            $id = $cite['id'] ?? '';
            $source = $cite['source'] ?? '';
            $title = $cite['title'] ?? $cite['defect'] ?? $cite['process'] ?? 'bukti';
            $detail = '';

            if (isset($cite['line'])) {
                $detail .= ' line='.$cite['line'];
            }

            if (isset($cite['period'])) {
                $detail .= ' periode='.$cite['period'];
            }

            if (isset($cite['std_min']) && isset($cite['std_max'])) {
                $detail .= ' standar='.$cite['std_min'].'-'.$cite['std_max'];
            }

            $lines[] = sprintf('[%d] %s (%s)%s', $id, $title, $source, $detail);
        }

        return implode(PHP_EOL, $lines);
    }
}
