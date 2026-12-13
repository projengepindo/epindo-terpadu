<?php

namespace App\Services\EngAi;

use App\Models\EngAiGoldenSet;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Str;

/**
 * Evaluasi kualitas retrieval Engineering AI Agent terhadap golden set.
 *
 * Metrik yang dihitung:
 *  - Recall@K: proporsi kasus di mana salah satu sumber yang diharapkan
 *    muncul dalam top-K hasil retrieve.
 *  - MRR (Mean Reciprocal Rank): rata-rata kebalikan peringkat sumber yang
 *    diharapkan pertama kali muncul.
 *  - Precision@K: proporsi hasil top-K yang relevan (ada dalam expected_source_ids).
 *  - Keyword coverage: proporsi kata kunci yang diharapkan muncul dalam snippets.
 *
 * Evaluasi bisa dijalankan untuk setiap driver retrieval (keyword, vector, fusion)
 * dan dibandingkan satu sama lain.
 */
class EvaluationService
{
    public function __construct(protected EngAiService $service) {}

    /**
     * @param  array{topK?: int, driver?: string|null, category?: string|null, line?: string|null}  $options
     * @return array<string, mixed>
     */
    public function evaluate(array $options = []): array
    {
        $topK = max(1, (int) ($options['topK'] ?? 10));
        $driver = $options['driver'] ?? null;
        $category = $options['category'] ?? null;
        $line = $options['line'] ?? null;

        $cases = EngAiGoldenSet::query()->active();

        if ($category !== null) {
            $cases->category($category);
        }

        if ($line !== null) {
            $cases->line($line);
        }

        $cases = $cases->orderBy('id')->get();

        if ($cases->isEmpty()) {
            return [
                'ok' => false,
                'message' => 'Tidak ada kasus golden set yang aktif.',
                'cases' => [],
                'summary' => [],
            ];
        }

        $driverLabel = $driver ?? config('eng_ai.retrieval.driver', 'auto');
        $this->setDriver($driverLabel);

        $results = [];
        $totalRecallHits = 0;
        $totalPrecisionHits = 0;
        $totalMrr = 0.0;
        $totalKeywordCoverage = 0.0;
        $totalCases = 0;

        foreach ($cases as $caseItem) {
            $result = $this->evaluateCase($caseItem, $topK);
            $results[] = $result;

            $totalCases++;
            $totalRecallHits += $result['recall_hit'] ? 1 : 0;
            $totalPrecisionHits += $result['precision_hits'];
            $totalMrr += $result['mrr'];
            $totalKeywordCoverage += $result['keyword_coverage'];
        }

        $summary = [
            'driver' => $driverLabel,
            'topK' => $topK,
            'total_cases' => $totalCases,
            'recall_at_k' => $totalCases > 0 ? round($totalRecallHits / $totalCases, 4) : 0.0,
            'precision_at_k' => $totalCases > 0 ? round($totalPrecisionHits / ($totalCases * $topK), 4) : 0.0,
            'mrr' => $totalCases > 0 ? round($totalMrr / $totalCases, 4) : 0.0,
            'keyword_coverage' => $totalCases > 0 ? round($totalKeywordCoverage / $totalCases, 4) : 0.0,
            'recall_hits' => $totalRecallHits,
        ];

        // Restore default driver after evaluation.
        $this->restoreDriver();

        return [
            'ok' => true,
            'driver' => $driverLabel,
            'topK' => $topK,
            'summary' => $summary,
            'cases' => $results,
        ];
    }

    /**
     * Bandingkan beberapa driver retrieval sekaligus.
     *
     * @return array<string, mixed>
     */
    public function compareDrivers(array $options = []): array
    {
        $drivers = ['keyword', 'vector', 'auto'];
        $results = [];

        foreach ($drivers as $driver) {
            $results[$driver] = $this->evaluate(array_merge($options, ['driver' => $driver]));
        }

        return [
            'ok' => true,
            'topK' => $options['topK'] ?? 10,
            'drivers' => $results,
            'summary' => collect($results)->map(fn ($r) => $r['summary'] ?? null)->filter()->toArray(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    protected function evaluateCase(EngAiGoldenSet $caseItem, int $topK): array
    {
        $context = [];

        if ($caseItem->expected_line !== null) {
            $context['line'] = $caseItem->expected_line;
        }

        $evidence = $this->service->retrieve($caseItem->question, $context);

        $expectedIds = array_map(fn ($id) => (string) $id, $caseItem->expected_source_ids ?? []);
        $expectedSourceType = $caseItem->expected_source_type;
        $expectedLine = $caseItem->expected_line;
        $expectedPeriod = $caseItem->expected_period;
        $expectedKeywords = array_map('strtolower', $caseItem->expected_keywords ?? []);

        $retrievedIds = array_map(fn ($item) => (string) ($item['id'] ?? ''), $evidence);
        $retrievedSnippets = array_map(fn ($item) => Str::lower((string) ($item['snippet'] ?? '')), $evidence);

        // Hitung relevansi setiap retrieved item: cocok dengan expected_ids atau
        // cocok dengan metadata (source_type + line + period).
        $isRelevant = [];

        foreach ($evidence as $rank => $item) {
            $id = (string) ($item['id'] ?? '');
            $metadata = (array) ($item['metadata'] ?? []);
            $itemSourceType = (string) ($item['source_type'] ?? '');

            $matchById = $expectedIds !== [] && in_array($id, $expectedIds, true);

            $matchByMeta = $expectedSourceType !== null
                && $itemSourceType === $expectedSourceType
                && ($expectedLine === null || Str::upper((string) ($metadata['line'] ?? '')) === Str::upper($expectedLine))
                && ($expectedPeriod === null || (string) ($metadata['period'] ?? '') === $expectedPeriod);

            $isRelevant[$rank] = $matchById || $matchByMeta;
        }

        // Recall@K: apakah ada item relevan dalam top-K.
        $recallHit = false;
        $firstRelevantRank = null;

        foreach ($isRelevant as $rank => $relevant) {
            if ($relevant) {
                $recallHit = true;

                if ($firstRelevantRank === null) {
                    $firstRelevantRank = $rank + 1;
                }
            }
        }

        // Precision@K: berapa banyak retrieved yang relevan.
        $precisionHits = 0;

        foreach ($isRelevant as $relevant) {
            if ($relevant) {
                $precisionHits++;
            }
        }

        // MRR.
        $mrr = $firstRelevantRank !== null ? 1.0 / $firstRelevantRank : 0.0;

        // Keyword coverage: proporsi expected_keywords yang muncul dalam snippets.
        $keywordCoverage = 0.0;

        if ($expectedKeywords !== []) {
            $matchedKeywords = 0;

            foreach ($expectedKeywords as $keyword) {
                foreach ($retrievedSnippets as $snippet) {
                    if (str_contains($snippet, $keyword)) {
                        $matchedKeywords++;
                        break;
                    }
                }
            }

            $keywordCoverage = $matchedKeywords / count($expectedKeywords);
        }

        return [
            'id' => $caseItem->id,
            'question' => $caseItem->question,
            'category' => $caseItem->category,
            'expected_line' => $caseItem->expected_line,
            'difficulty' => $caseItem->difficulty,
            'recall_hit' => $recallHit,
            'first_relevant_rank' => $firstRelevantRank,
            'mrr' => round($mrr, 4),
            'precision_hits' => $precisionHits,
            'keyword_coverage' => round($keywordCoverage, 4),
            'expected_ids' => $expectedIds,
            'expected_source_type' => $expectedSourceType,
            'expected_line' => $expectedLine,
            'retrieved_ids' => $retrievedIds,
            'retrieved' => array_slice($evidence, 0, $topK),
        ];
    }

    protected function setDriver(string $driver): void
    {
        // EngAiService membaca config('eng_ai.retrieval.driver') pada setiap pemanggilan retrieve.
        Config::set('eng_ai.retrieval.driver', $driver);
    }

    protected function restoreDriver(): void
    {
        Config::set('eng_ai.retrieval.driver', config('eng_ai.retrieval.driver', 'auto'));
    }

    /**
     * Hitung jumlah kasus golden set aktif per kategori.
     *
     * @return array<string, int>
     */
    public function caseStats(): array
    {
        $stats = [];

        foreach (EngAiGoldenSet::query()->active()->get()->groupBy('category') as $category => $cases) {
            $stats[$category] = $cases->count();
        }

        return $stats;
    }
}
