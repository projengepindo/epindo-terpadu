<?php

namespace App\Services\EngAi;

use App\Models\EngAiDocument;
use App\Models\EngAiFeedback;
use App\Models\EngAiQuery;
use App\Models\EngAiSession;
use App\Models\User;
use App\Services\EngAi\Agent\Orchestrator;
use App\Services\EngAi\Graph\OntologyQueryService;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

class EngAiService
{
    public function __construct(
        protected DeepSeekClient $client,
        protected OntologyQueryService $ontology,
        protected ?Orchestrator $orchestrator = null,
    ) {}

    public function health(): array
    {
        return [
            'configured' => $this->client->isConfigured(),
            'chat_model' => config('eng_ai.deepseek.chat_model'),
            'reasoner_model' => config('eng_ai.deepseek.reasoner_model'),
            'vector_store' => config('eng_ai.retrieval.chroma.url'),
            'vector_driver' => config('eng_ai.retrieval.driver'),
            'chroma_available' => app(ChromaClient::class)->isAvailable(),
            'ollama_available' => app(OllamaEmbeddingClient::class)->isAvailable(),
            'indexed_documents' => EngAiDocument::query()->count(),
            'embedded_documents' => EngAiDocument::query()->whereNotNull('metadata->embedded_at')->count(),
            'graph_store' => config('eng_ai.retrieval.neo4j.url'),
            'embedding' => config('eng_ai.embedding.model'),
        ];
    }

    public function ask(User $user, string $question, array $context = [], ?int $sessionId = null): array
    {
        $session = $this->resolveSession($user, $context, $sessionId);
        $evidence = $this->retrieve($question, $context);
        $graphContext = $this->ontology->contextText($question, $context['line'] ?? null);
        $messages = $this->buildMessages($question, $context, $evidence, $graphContext);

        $query = EngAiQuery::create([
            'session_id' => $session->id,
            'user_id' => $user->id,
            'question' => $question,
            'retrieved_context' => $evidence,
            'metadata' => [
                'context' => $context,
                'evidence_count' => count($evidence),
                'graph_context' => $graphContext !== '',
            ],
            'intent' => $this->detectIntent($question),
        ]);

        try {
            $result = $this->client->chat($messages, [
                'model' => ! empty($context['deep_reasoning'])
                    ? config('eng_ai.deepseek.reasoner_model')
                    : config('eng_ai.deepseek.chat_model'),
            ]);
        } catch (Throwable $e) {
            $query->delete();

            throw $e;
        }

        $query->update([
            'answer' => $result['content'],
            'tokens_prompt' => $result['prompt_tokens'],
            'tokens_completion' => $result['completion_tokens'],
            'latency_ms' => $result['latency_ms'],
            'model_used' => Str::limit((string) $result['model'], 50, ''),
            'answered_at' => now(),
        ]);

        $session->update(['last_activity_at' => now()]);

        return [
            'ok' => true,
            'query_id' => $query->id,
            'session_id' => $session->id,
            'intent' => $query->intent,
            'answer' => (string) ($result['content'] ?? ''),
            'evidence' => $evidence,
            'usage' => [
                'prompt_tokens' => $result['prompt_tokens'],
                'completion_tokens' => $result['completion_tokens'],
                'latency_ms' => $result['latency_ms'],
                'model' => $result['model'],
            ],
        ];
    }

    /**
     * Tanya Engineering AI dengan orkestrasi agen lengkap:
     * planner → retrieval → tool execution (Neo4j ontology) → citation →
     * DeepSeek → validator/citation.
     *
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
    public function askAgent(
        User $user,
        string $question,
        array $context = [],
        ?int $sessionId = null
    ): array {
        if ($this->orchestrator === null) {
            return [
                'ok' => false,
                'query_id' => null,
                'session_id' => null,
                'intent' => 'general',
                'plan' => [],
                'answer' => 'Orkestrasi agen belum dikonfigurasi. Pasang Orchestrator di kontainer layanan.',
                'confidence' => 0.0,
                'evidence' => [],
                'citations' => [],
                'tool_results' => [],
                'validation' => ['valid' => false, 'score' => 0.0, 'issues' => ['orchestrator_not_configured']],
                'usage' => [],
                'error' => 'orchestrator_not_configured',
            ];
        }

        return $this->orchestrator->run($user, $question, $context, $sessionId);
    }

    public function retrieve(string $question, array $context = []): array
    {
        $topK = max(1, (int) config('eng_ai.retrieval.top_k', 6));
        $driver = (string) config('eng_ai.retrieval.driver', 'auto');

        if ($driver === 'keyword') {
            return $this->keywordRetrieve($question, $context);
        }

        $vector = [];

        try {
            $vector = $this->vectorRetrieve($question, $context, $topK);
        } catch (Throwable $e) {
            Log::warning('EngAi vector retrieval gagal', ['error' => $e->getMessage()]);
        }

        if ($driver === 'vector') {
            return $vector;
        }

        $keyword = $this->keywordRetrieve($question, $context);

        return $this->fuse($vector, $keyword, $topK);
    }

    /**
     * Gabungkan hasil vektor (Chroma) dan keyword dengan Reciprocal Rank Fusion.
     *
     * @param  array<int, array<string, mixed>>  $vector
     * @param  array<int, array<string, mixed>>  $keyword
     * @return array<int, array<string, mixed>>
     */
    protected function fuse(array $vector, array $keyword, int $topK): array
    {
        if ($vector === []) {
            return array_slice($keyword, 0, $topK);
        }

        if ($keyword === []) {
            return array_slice($vector, 0, $topK);
        }

        $merged = [];

        foreach ([$vector, $keyword] as $channel => $rows) {
            foreach ($rows as $rank => $row) {
                $key = (string) ($row['id'] ?? $row['title'] ?? '');
                $row['channels'] = array_values(array_unique(array_merge($merged[$key]['channels'] ?? [], [$channel === 0 ? 'vector' : 'keyword'])));
                $row['fused'] = round(($merged[$key]['fused'] ?? 0) + 1 / (61 + $rank), 6);
                $merged[$key] = $row;
            }
        }

        return collect($merged)
            ->sortByDesc('fused')
            ->take($topK)
            ->map(fn ($row) => array_merge($row, ['score' => round($row['fused'] * 61, 3)]))
            ->values()
            ->all();
    }

    protected function vectorRetrieve(string $question, array $context, int $topK): array
    {
        $embedder = app(OllamaEmbeddingClient::class);
        $client = app(ChromaClient::class);

        if (! $client->isAvailable() || ! $embedder->isAvailable()) {
            return [];
        }

        $embedding = $embedder->embed($question);

        $line = Str::upper((string) ($context['line'] ?? ''));

        if ($line === '') {
            foreach (['PZ6', 'PN1', 'PBR', 'PHC', 'PEN', 'PZIR'] as $code) {
                if (preg_match('/\b'.$code.'\b/i', $question) === 1) {
                    $line = $code;
                    break;
                }
            }
        }

        $rows = $client->query($embedding, max($topK * 2, 12), null);

        $rows = collect($rows)
            ->reject(fn ($row) => ! empty(((array) ($row['metadata'] ?? []))['superseded']))
            ->sortBy(function ($row) use ($line) {
                $metadata = (array) ($row['metadata'] ?? []);
                $sameLine = $line !== '' && Str::upper((string) ($metadata['line'] ?? '')) === $line;

                return ($sameLine ? 0 : 1000) + (float) ($row['distance'] ?? 1.0);
            })
            ->take($topK)
            ->values();

        return collect($rows)->map(function ($row) {
            $metadata = (array) ($row['metadata'] ?? []);

            return [
                'id' => $row['id'],
                'source' => 'internal',
                'source_type' => (string) ($metadata['source_type'] ?? 'internal'),
                'kind' => $metadata['kind'] ?? null,
                'document_no' => $metadata['document_no'] ?? null,
                'page' => $metadata['page'] ?? null,
                'title' => (string) ($metadata['title'] ?? ''),
                'snippet' => Str::limit((string) ($row['document'] ?? ''), 600),
                'credibility' => (float) ($metadata['credibility'] ?? 0.5),
                'score' => isset($row['distance']) ? round(max(0, 1 - (float) $row['distance']), 3) : 0.0,
                'vector' => true,
            ];
        })->values()->all();
    }

    protected function keywordRetrieve(string $question, array $context = []): array
    {
        $topK = max(1, (int) config('eng_ai.retrieval.top_k', 6));

        $terms = collect(preg_split('/\s+/', Str::lower($question)))
            ->map(fn ($term) => trim($term, '.,;:!?()[]{}'))
            ->filter(fn ($term) => Str::length($term) >= 4)
            ->reject(fn ($term) => in_array($term, ['yang', 'dengan', 'pada', 'untuk', 'dari', 'atau', 'juga', 'adalah', 'sering', 'bulan', 'tahun', 'data', 'hasil', 'masalah', 'penyebabnya', 'penyebab', 'tinggi', 'rendah'], true))
            ->unique()
            ->take(8)
            ->values();

        if ($terms->isEmpty()) {
            return [];
        }

        $documents = EngAiDocument::query()
            ->orderByDesc('credibility')
            ->limit(400)
            ->get();

        $detectedLine = Str::upper((string) ($context['line'] ?? ''));

        if ($detectedLine === '') {
            foreach (['PZ6', 'PN1', 'PBR', 'PHC', 'PEN', 'PZIR'] as $code) {
                if (preg_match('/\b'.$code.'\b/i', $question) === 1) {
                    $detectedLine = $code;
                    break;
                }
            }
        }

        $scored = $documents->map(function (EngAiDocument $document) use ($terms, $detectedLine) {
            $metadata = (array) $document->metadata;
            $docLine = Str::upper((string) ($metadata['line'] ?? ''));
            $haystack = Str::lower((string) $document->title.' '.(string) $document->content);
            $score = 0.0;

            foreach ($terms as $term) {
                $score += substr_count($haystack, $term);
            }

            if ($detectedLine !== '' && $docLine === $detectedLine) {
                $score += 8.0;
            }

            $period = (string) ($metadata['period'] ?? '');

            if (preg_match('/(\d{4})-(\d{2})$/', $period, $match) === 1) {
                $monthsAgo = (now()->year - (int) $match[1]) * 12 + (now()->month - (int) $match[2]);
                $score += max(0, 6 - max(0, $monthsAgo)) * 0.5;
            }

            $score += (float) $document->credibility;

            return ['document' => $document, 'score' => $score];
        })
            ->filter(fn ($row) => $row['score'] > 0)
            ->sortByDesc('score')
            ->values();

        $selected = [];
        $perLine = [];

        foreach ($scored as $row) {
            $metadata = (array) $row['document']->metadata;
            $key = $row['document']->source_type.'|'.($metadata['line'] ?? '-');

            $perLine[$key] = ($perLine[$key] ?? 0) + 1;

            if ($perLine[$key] > 2) {
                continue;
            }

            $metadata = (array) $row['document']->metadata;

            $selected[] = [
                'id' => $row['document']->id,
                'source' => 'internal',
                'source_type' => $row['document']->source_type,
                'metadata' => $metadata,
                'title' => $row['document']->title,
                'snippet' => Str::limit((string) $row['document']->content, 600),
                'credibility' => (float) $row['document']->credibility,
                'score' => round($row['score'], 3),
            ];

            if (count($selected) >= $topK) {
                break;
            }
        }

        return $selected;
    }

    protected function buildMessages(string $question, array $context, array $evidence, string $graphContext = ''): array
    {
        $rules = [
            'Anda adalah Engineering AI Agent (EAA) EPINDO, ahli metal finishing (elektroplating nikel, krom, seng, tembaga, emas) dan problem solving manufaktur.',
            'Jawab dalam Bahasa Indonesia yang jelas, ringkas, dan teknis.',
            'Gunakan hanya bukti internal dan pengetahuan eksternal yang diberikan. Bila bukti kurang, nyatakan keterbatasannya dan sebutkan data yang perlu diambil.',
            'Bedakan secara eksplisit temuan internal (QCPC, parameter proses, SOP) dari referensi eksternal (jurnal, forum, TDS).',
            'Struktur jawaban: Ringkasan, Analisis Akar Masalah, Rencana Tindakan (prioritas, PIC, cara verifikasi), Pencegahan, Referensi.',
            'Jangan mengarang angka, standar, atau sitasi. Sitasi hanya dari bukti yang diberikan.',
            'Tolak dengan sopan pertanyaan di luar domain engineering dan operasional EPINDO.',
        ];

        $contextLines = collect($context)
            ->filter(fn ($value) => ! is_null($value) && $value !== '')
            ->map(fn ($value, $key) => '- '.$key.': '.(is_scalar($value) ? $value : json_encode($value)))
            ->implode(PHP_EOL);

        $evidenceText = collect($evidence)
            ->map(fn ($item, $index) => '['.($index + 1).'] ('.$item['source_type'].') '.$item['title'].' - '.$item['snippet'])
            ->implode(PHP_EOL);

        $parts = [
            'KONTEKS OPERASIONAL:',
            $contextLines !== '' ? $contextLines : '- (tidak ada konteks tambahan)',
            '',
            'BUKTI INTERNAL TERINDEKS:',
            $evidenceText !== '' ? $evidenceText : '- (belum ada dokumen terindeks; tandai jawaban sebagai hipotesis)',
            '',
            'ONTOLOGI PROSES (GRAF NEO4J):',
            $graphContext !== '' ? $graphContext : '- (Neo4j belum tersedia atau tidak ada defek yang cocok)',
            '',
            'PERTANYAAN ENGINEERING:',
            $question,
        ];

        return [
            ['role' => 'system', 'content' => implode(PHP_EOL, $rules)],
            ['role' => 'user', 'content' => implode(PHP_EOL, $parts)],
        ];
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

    protected function resolveSession(User $user, array $context, ?int $sessionId): EngAiSession
    {
        if ($sessionId) {
            $existing = EngAiSession::query()
                ->where('user_id', $user->id)
                ->find($sessionId);

            if ($existing) {
                return $existing;
            }
        }

        return EngAiSession::create([
            'user_id' => $user->id,
            'title' => Str::limit((string) ($context['title'] ?? config('eng_ai.session.default_title')), 120, ''),
            'context' => $context,
            'status' => 'active',
            'last_activity_at' => now(),
        ]);
    }

    public function history(User $user, ?int $sessionId = null, int $limit = 30): array
    {
        return EngAiQuery::query()
            ->where('user_id', $user->id)
            ->when($sessionId, fn ($query) => $query->where('session_id', $sessionId))
            ->latest()
            ->limit($limit)
            ->get()
            ->reverse()
            ->values()
            ->map(fn (EngAiQuery $item) => [
                'id' => $item->id,
                'session_id' => $item->session_id,
                'question' => $item->question,
                'answer' => $item->answer,
                'intent' => $item->intent,
                'created_at' => $item->created_at ? $item->created_at->toIso8601String() : null,
                'usage' => [
                    'prompt_tokens' => $item->tokens_prompt,
                    'completion_tokens' => $item->tokens_completion,
                    'latency_ms' => $item->latency_ms,
                    'model' => $item->model_used,
                ],
            ])
            ->all();
    }

    public function feedback(User $user, int $queryId, string $rating, ?string $comment = null): array
    {
        $allowed = ['helpful', 'partially', 'not_helpful'];

        if (! in_array($rating, $allowed, true)) {
            throw new \InvalidArgumentException('Rating harus salah satu dari: '.implode(', ', $allowed));
        }

        $query = EngAiQuery::query()
            ->where('user_id', $user->id)
            ->findOrFail($queryId);

        $feedback = EngAiFeedback::create([
            'query_id' => $query->id,
            'user_id' => $user->id,
            'rating' => $rating,
            'comment' => $comment,
        ]);

        return ['ok' => true, 'feedback_id' => $feedback->id];
    }
}
