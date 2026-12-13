<?php

namespace App\Services\EngAi\Agent;

use App\Models\EngAiSession;
use App\Models\User;
use App\Services\EngAi\EngAiService;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

/**
 * Orchestrator agen Engineering AI.
 *
 * Mengatur alur eksekusi:
 *   1. Planner → buat rencana (intent, tool, driver retrieval).
 *   2. Retrieval → ambil bukti internal (keyword/vector/fusion) dan ontologi.
 *   3. Tool execution → jalankan tool yang direncanakan (Neo4j ontology).
 *   4. Citation → gabungkan bukti retrieval dan tool result sebagai sitasi.
 *   5. DeepSeek → generate jawaban dengan prompt yang kaya bukti.
 *   6. Validator → periksa confidence dan sitasi.
 *   7. Simpan ke EngAiQuery/EngAiSession.
 */
class Orchestrator
{
    public function __construct(
        protected Planner $planner,
        protected array $tools, // key = tool name, value = Tool instance
        protected CitationFormatter $citationFormatter,
        protected AnswerValidator $validator,
        protected EngAiService $engAiService,
    ) {}

    /**
     * @param  array{intent?: string, line?: string, process?: string,
     *   parameter?: string, period?: string, deep_reasoning?: bool}  $context
     * @return array{
     *   ok: bool,
     *   query_id: int|null,
     *   session_id: int|null,
     *   intent: string,
     *   plan: array,
     *   answer: string,
     *   confidence: float,
     *   evidence: array,
     *   citations: array,
     *   tool_results: array,
     *   validation: array,
     *   usage: array,
     *   error: string|null
     * }
     */
    public function run(User $user, string $question, array $context = [], ?int $sessionId = null): array
    {
        $result = [
            'ok' => false,
            'query_id' => null,
            'session_id' => null,
            'intent' => 'general',
            'plan' => [],
            'answer' => '',
            'confidence' => 0.0,
            'evidence' => [],
            'citations' => [],
            'tool_results' => [],
            'validation' => ['valid' => false, 'score' => 0.0, 'issues' => []],
            'usage' => [],
            'error' => null,
        ];

        try {
            // 1. Planning
            $contextWithIntent = array_merge(['intent' => $this->detectIntent($question)], $context);
            $plan = $this->planner->plan($question, $contextWithIntent);

            $result['intent'] = $plan->intent;
            $result['plan'] = $plan->toArray();

            // 2. Retrieval via EngAiService (dengan driver dari plan)
            Config::set(
                'eng_ai.retrieval.driver',
                $plan->retrievalDriver
            );

            $evidence = $this->engAiService->retrieve($question, $plan->context);

            $result['evidence'] = $evidence;

            // 3. Tool execution (Neo4j ontology tools)
            $toolResults = [];
            $steps = 0;

            foreach ($plan->tools as $toolName) {
                if ($steps >= $plan->maxToolSteps) {
                    break;
                }

                $tool = $this->tools[$toolName] ?? null;

                if ($tool === null || ! $tool->isApplicable($plan->context)) {
                    continue;
                }

                $toolParams = $plan->toolParams[$toolName] ?? [];
                $toolResult = $tool->execute($toolParams);

                $toolResults[] = $toolResult;
                $steps++;
            }

            $result['tool_results'] = array_map(fn ($tr) => $tr->toArray(), $toolResults);

            // 4. Citation
            $citations = $this->citationFormatter->format($evidence, $toolResults);
            $result['citations'] = $citations;

            $citationText = $this->citationFormatter->formatText($citations);

            // 5. DeepSeek answer via EngAiService with augmented context
            $augmentedContext = array_merge($plan->context, [
                'citations' => $citations,
                'citation_text' => $citationText,
                'tool_results' => $result['tool_results'],
                'deep_reasoning' => $plan->deepReasoning,
            ]);

            $askResult = $this->engAiService->ask(
                $user,
                $question,
                $augmentedContext,
                $sessionId
            );

            if (! $askResult['ok']) {
                $result['error'] = 'DeepSeek gagal menghasilkan jawaban.';

                return $result;
            }

            $result['query_id'] = $askResult['query_id'];
            $result['session_id'] = $askResult['session_id'];
            $result['answer'] = $askResult['answer'];
            $result['usage'] = $askResult['usage'];

            // 6. Validation
            $validation = $this->validator->validate([
                'answer' => $askResult['answer'],
                'citations' => $citations,
                'confidence' => $this->estimateConfidence($evidence, $toolResults, $askResult),
                'evidence_count' => count($evidence),
            ]);

            $result['validation'] = $validation;
            $result['confidence'] = $validation['score'];
            $result['ok'] = true;

            // Restore config
            Config::set(
                'eng_ai.retrieval.driver',
                config('eng_ai.retrieval.driver', 'auto')
            );

            return $result;
        } catch (Throwable $e) {
            Log::warning('EngAi Orchestrator gagal: '.$e->getMessage());

            $result['error'] = $e->getMessage();

            // Restore config
            Config::set(
                'eng_ai.retrieval.driver',
                config('eng_ai.retrieval.driver', 'auto')
            );

            return $result;
        }
    }

    /**
     * Estimasi confidence jawaban berdasarkan evidence dan tool result.
     */
    protected function estimateConfidence(array $evidence, array $toolResults, array $askResult): float
    {
        $score = 0.4; // base

        if ($evidence !== []) {
            $score += 0.2;
        }

        if ($toolResults !== []) {
            $score += 0.2;
        }

        // DeepSeek usage tokens menandakan model berhasil merespon.
        if (isset($askResult['usage']['prompt_tokens']) && $askResult['usage']['prompt_tokens'] > 0) {
            $score += 0.2;
        }

        return min(1.0, $score);
    }

    protected function detectIntent(string $question): string
    {
        $text = Str::lower($question);

        $map = [
            'defect_analysis' => ['cacat', 'defect', 'pitting', 'roughness', 'kasar', 'gagal', 'reject', 'ng', 'korosi', 'karat'],
            'parameter_opt' => ['parameter', 'ph', 'suhu', 'temperatur', 'arus', 'current', 'konsentrasi', 'dosis', 'ampere'],
            'root_cause' => ['kenapa', 'mengapa', 'penyebab', 'akar', 'root cause', 'sebab'],
            'maintenance' => ['maintenance', 'perawatan', 'rusak', 'breakdown', 'downtime'],
        ];

        foreach ($map as $intent => $needles) {
            foreach ($needles as $needle) {
                if (Str::contains($text, $needle)) {
                    return $intent;
                }
            }
        }

        return 'general';
    }
}
