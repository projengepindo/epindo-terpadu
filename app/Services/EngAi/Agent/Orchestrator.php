<?php

namespace App\Services\EngAi\Agent;

use App\Models\EngAiQuery;
use App\Models\EngAiSession;
use App\Models\User;
use App\Services\EngAi\DeepSeekClient;
use App\Services\EngAi\EngAiService;
use Generator;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\Cache;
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

            // Check cache first
            $cacheEnabled = (bool) config('eng_ai.cache.enabled', true);
            $cacheKey = null;
            $cachedResult = null;

            if ($cacheEnabled) {
                $cacheKey = $this->buildCacheKey($question, $plan->context);
                $cachedResult = Cache::get($cacheKey);
                if ($cachedResult !== null) {
                    $result = array_merge($result, $cachedResult);
                    $result['ok'] = true;
                    $result['cached'] = true;
                    $result['cache_key'] = $cacheKey;

                    // Restore config
                    Config::set(
                        'eng_ai.retrieval.driver',
                        config('eng_ai.retrieval.driver', 'auto')
                    );

                    return $result;
                }
            }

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

            // Store in cache
            if ($cacheEnabled && $cacheKey !== null) {
                $cacheData = [
                    'ok' => $result['ok'],
                    'query_id' => $result['query_id'],
                    'session_id' => $result['session_id'],
                    'intent' => $result['intent'],
                    'plan' => $result['plan'],
                    'answer' => $result['answer'],
                    'confidence' => $result['confidence'],
                    'evidence' => $result['evidence'],
                    'citations' => $result['citations'],
                    'tool_results' => $result['tool_results'],
                    'validation' => $result['validation'],
                    'usage' => $result['usage'],
                    'error' => null,
                ];
                Cache::put($cacheKey, $cacheData, (int) config('eng_ai.cache.ttl', 3600));
                $result['cache_key'] = $cacheKey;
                $result['cached'] = false;
            }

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

    /**
     * Build cache key from question and context.
     */
    protected function buildCacheKey(string $question, array $context): string
    {
        $prefix = (string) config('eng_ai.cache.prefix', 'eng_ai_');
        $contextKey = md5(json_encode($context));
        $questionKey = md5($question);

        return $prefix.$questionKey.'_'.$contextKey;
    }

    /**
     * Streaming version of run() - yields chunks as they arrive from DeepSeek.
     *
     * @param  array{intent?: string, line?: string, process?: string,
     *   parameter?: string, period?: string, deep_reasoning?: bool}  $context
     * @return Generator<int, array{chunk: string, accumulated: string, done: bool, citations: array, tool_results: array, evidence: array, query_id: int|null, session_id: int|null, intent: string, plan: array, validation: array|null, usage: array|null, error: string|null}>
     */
    public function runStream(User $user, string $question, array $context = [], ?int $sessionId = null): Generator
    {
        $plan = null;
        $evidence = [];
        $toolResults = [];
        $citations = [];
        $citationText = '';
        $queryId = null;
        $sessionIdResult = null;
        $intent = 'general';
        $planArray = [];
        $usage = null;
        $error = null;

        try {
            // 1. Planning
            $contextWithIntent = array_merge(['intent' => $this->detectIntent($question)], $context);
            $plan = $this->planner->plan($question, $contextWithIntent);

            $intent = $plan->intent;
            $planArray = $plan->toArray();

            yield [
                'chunk' => '',
                'accumulated' => '',
                'done' => false,
                'citations' => [],
                'tool_results' => [],
                'evidence' => [],
                'query_id' => null,
                'session_id' => null,
                'intent' => $intent,
                'plan' => $planArray,
                'validation' => null,
                'usage' => null,
                'error' => null,
                'stage' => 'planning_done',
            ];

            // 2. Retrieval
            Config::set('eng_ai.retrieval.driver', $plan->retrievalDriver);
            $evidence = $this->engAiService->retrieve($question, $plan->context);

            yield [
                'chunk' => '',
                'accumulated' => '',
                'done' => false,
                'citations' => [],
                'tool_results' => [],
                'evidence' => $evidence,
                'query_id' => null,
                'session_id' => null,
                'intent' => $intent,
                'plan' => $planArray,
                'validation' => null,
                'usage' => null,
                'error' => null,
                'stage' => 'retrieval_done',
            ];

            // 3. Tool execution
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

            // 4. Citation
            $citations = $this->citationFormatter->format($evidence, $toolResults);
            $citationText = $this->citationFormatter->formatText($citations);

            yield [
                'chunk' => '',
                'accumulated' => '',
                'done' => false,
                'citations' => $citations,
                'tool_results' => array_map(fn ($tr) => $tr->toArray(), $toolResults),
                'evidence' => $evidence,
                'query_id' => null,
                'session_id' => null,
                'intent' => $intent,
                'plan' => $planArray,
                'validation' => null,
                'usage' => null,
                'error' => null,
                'stage' => 'tools_done',
            ];

            // 5. DeepSeek streaming
            $augmentedContext = array_merge($plan->context, [
                'citations' => $citations,
                'citation_text' => $citationText,
                'tool_results' => array_map(fn ($tr) => $tr->toArray(), $toolResults),
                'deep_reasoning' => $plan->deepReasoning,
            ]);

            // Build messages for streaming
            $messages = $this->engAiService->buildMessages($question, $plan->context, $evidence, $citationText);

            // Get the orchestrator's EngAiService to access DeepSeekClient for streaming
            // We need to call the stream method directly on DeepSeekClient
            // But EngAiService doesn't expose it - we'll create a session first, then stream
            $session = $this->engAiService->resolveSession($user, $plan->context, $sessionId);

            // Create a placeholder query to get query_id
            $query = EngAiQuery::create([
                'session_id' => $session->id,
                'user_id' => $user->id,
                'question' => $question,
                'retrieved_context' => $evidence,
                'metadata' => [
                    'context' => $plan->context,
                    'evidence_count' => count($evidence),
                    'graph_context' => $citationText !== '',
                ],
                'intent' => $intent,
            ]);

            $queryId = $query->id;
            $sessionIdResult = $session->id;

            // Stream from DeepSeek
            $deepSeekClient = App::make(DeepSeekClient::class);
            $accumulatedAnswer = '';
            $finalUsage = null;
            $finalModel = null;

            $rt = app(\App\Services\EngAi\EngAiSettingsService::class)->active();

            foreach ($deepSeekClient->chatStream($messages, [
                'model' => $plan->deepReasoning
                    ? $rt['reasoner_model']
                    : $rt['chat_model'],
            ]) as $chunk) {
                $accumulatedAnswer .= $chunk['content'];

                yield [
                    'chunk' => $chunk['content'],
                    'accumulated' => $accumulatedAnswer,
                    'done' => $chunk['done'],
                    'citations' => $citations,
                    'tool_results' => array_map(fn ($tr) => $tr->toArray(), $toolResults),
                    'evidence' => $evidence,
                    'query_id' => $queryId,
                    'session_id' => $sessionIdResult,
                    'intent' => $intent,
                    'plan' => $planArray,
                    'validation' => null,
                    'usage' => $chunk['done'] ? [
                        'prompt_tokens' => $chunk['prompt_tokens'],
                        'completion_tokens' => $chunk['completion_tokens'],
                        'model' => $chunk['model'],
                    ] : null,
                    'error' => null,
                    'stage' => $chunk['done'] ? 'stream_done' : 'streaming',
                ];

                if ($chunk['done']) {
                    $finalUsage = [
                        'prompt_tokens' => $chunk['prompt_tokens'],
                        'completion_tokens' => $chunk['completion_tokens'],
                        'model' => $chunk['model'],
                    ];
                    $finalModel = $chunk['model'];
                }
            }

            // 6. Validation on complete answer
            $validation = $this->validator->validate([
                'answer' => $accumulatedAnswer,
                'citations' => $citations,
                'confidence' => $this->estimateConfidence($evidence, $toolResults, ['usage' => $finalUsage]),
                'evidence_count' => count($evidence),
            ]);

            // Update query with full answer
            $query->update([
                'answer' => $accumulatedAnswer,
                'tokens_prompt' => $finalUsage['prompt_tokens'] ?? 0,
                'tokens_completion' => $finalUsage['completion_tokens'] ?? 0,
                'model_used' => $finalModel,
                'answered_at' => now(),
            ]);

            $session->update(['last_activity_at' => now()]);

            // Final yield with validation
            yield [
                'chunk' => '',
                'accumulated' => $accumulatedAnswer,
                'done' => true,
                'citations' => $citations,
                'tool_results' => array_map(fn ($tr) => $tr->toArray(), $toolResults),
                'evidence' => $evidence,
                'query_id' => $queryId,
                'session_id' => $sessionIdResult,
                'intent' => $intent,
                'plan' => $planArray,
                'validation' => $validation,
                'usage' => $finalUsage,
                'error' => null,
                'stage' => 'complete',
            ];

            // Restore config
            Config::set(
                'eng_ai.retrieval.driver',
                config('eng_ai.retrieval.driver', 'auto')
            );

        } catch (Throwable $e) {
            Log::warning('EngAi Orchestrator stream gagal: '.$e->getMessage());

            $error = $e->getMessage();

            yield [
                'chunk' => '',
                'accumulated' => '',
                'done' => true,
                'citations' => $citations,
                'tool_results' => array_map(fn ($tr) => $tr->toArray(), $toolResults),
                'evidence' => $evidence,
                'query_id' => $queryId,
                'session_id' => $sessionIdResult,
                'intent' => $intent,
                'plan' => $planArray,
                'validation' => null,
                'usage' => null,
                'error' => $error,
                'stage' => 'error',
            ];

            // Restore config
            Config::set(
                'eng_ai.retrieval.driver',
                config('eng_ai.retrieval.driver', 'auto')
            );
        }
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
                if (preg_match('/\b'.preg_quote($needle, '/').'\b/u', $text) === 1) {
                    return $intent;
                }
            }
        }

        return 'general';
    }
}
