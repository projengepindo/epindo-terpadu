<?php

namespace App\Services\EngAi;

use App\Models\EngAiDocument;
use App\Models\EngAiFeedback;
use App\Models\EngAiQuery;
use App\Models\EngAiSession;
use App\Models\User;
use App\Services\EngAi\Agent\Orchestrator;
use App\Services\EngAi\Graph\OntologyQueryService;
use App\Services\LineChecksheetLiveService;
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
        $rt = app(EngAiSettingsService::class)->active();

        return [
            'configured' => $this->client->isConfigured(),
            'preset' => $rt['preset'],
            'label' => $rt['label'],
            'chat_model' => $rt['chat_model'],
            'reasoner_model' => $rt['reasoner_model'],
            'vector_store' => config('eng_ai.retrieval.chroma.url'),
            'vector_driver' => $rt['retrieval_driver'],
            'chroma_available' => app(ChromaClient::class)->isAvailable(),
            'ollama_available' => app(OllamaEmbeddingClient::class)->isAvailable(),
            'indexed_documents' => EngAiDocument::query()->count(),
            'embedded_documents' => EngAiDocument::query()->whereNotNull('metadata->embedded_at')->count(),
            'erp_tables_accessible' => count(app(ErpUniversalQueryService::class)->listTables()),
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

        $rt = app(EngAiSettingsService::class)->active();

        try {
            $result = $this->client->chat($messages, [
                'model' => ! empty($context['deep_reasoning'])
                    ? $rt['reasoner_model']
                    : $rt['chat_model'],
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
        $rt = app(EngAiSettingsService::class)->active();
        $topK = max(1, (int) ($rt['top_k'] ?? config('eng_ai.retrieval.top_k', 6)));
        $driver = (string) ($rt['retrieval_driver'] ?? config('eng_ai.retrieval.driver', 'auto'));
        $attachments = $this->buildAttachmentEvidence($context);
        $docCatalog = $this->retrieveDocCatalog($question, $context);
        $erpTables = $this->retrieveErpTables($question, $context);
        $live = $this->retrieveLiveChecksheet($question, $context);
        $liveCombined = array_merge($attachments, $docCatalog, $erpTables, $live);
        $limit = max($topK, count($attachments) + count($docCatalog) + 2);

        if ($driver === 'keyword') {
            $results = $this->keywordRetrieve($question, $context);

            // Jika pertanyaan spesifik tentang dokumen/TDS/SOP/manual, dahulukan hasil dokumen sebelum live_checksheet
            if ($this->isDocumentFocusedQuestion($question)) {
                $docResults = array_values(array_filter($results, fn ($r) => ($r['source_type'] ?? '') === 'doc'));
                $otherResults = array_values(array_filter($results, fn ($r) => ($r['source_type'] ?? '') !== 'doc'));

                return array_slice(array_merge($attachments, $docCatalog, $docResults, $live, $otherResults), 0, $limit);
            }

            return array_slice(array_merge($liveCombined, $results), 0, $limit);
        }

        $vector = [];

        try {
            $vector = $this->vectorRetrieve($question, $context, $topK);
        } catch (Throwable $e) {
            Log::warning('EngAi vector retrieval gagal', ['error' => $e->getMessage()]);
        }

        if ($driver === 'vector') {
            return array_slice(array_merge($liveCombined, $vector), 0, $limit);
        }

        $keyword = $this->keywordRetrieve($question, $context);
        $fused = $this->fuse($vector, $keyword, $topK);

        return array_slice(array_merge($liveCombined, $fused), 0, $limit);
    }

    /**
     * Ubah file/gambar yang dilampirkan user di chat menjadi evidence prioritas #1.
     *
     * @param  array<string, mixed>  $context
     * @return array<int, array<string, mixed>>
     */
    protected function buildAttachmentEvidence(array $context): array
    {
        $items = $context['attachments'] ?? [];
        if (! is_array($items) || $items === []) {
            return [];
        }

        $evidence = [];
        foreach (array_slice($items, 0, 5) as $idx => $att) {
            if (! is_array($att) || empty($att['name'])) {
                continue;
            }
            $isImg = ! empty($att['is_image']);
            $text = trim((string) ($att['extracted_text'] ?? ''));
            if ($text === '') {
                continue;
            }
            $evidence[] = [
                'id' => 'attachment-'.$idx,
                'source' => 'user_upload',
                'source_type' => $isImg ? 'uploaded_image' : 'uploaded_file',
                'title' => ($isImg ? 'Lampiran Gambar: ' : 'Lampiran File: ').(string) $att['name'],
                'snippet' => Str::limit($text, 2400),
                'credibility' => 0.99,
                'score' => 100.0,
            ];
        }

        return $evidence;
    }

    /**
     * Deteksi apakah pertanyaan fokus menanyakan dokumen terindeks (TDS, SOP, Manual, Datasheet).
     */
    protected function isDocumentFocusedQuestion(string $question): bool
    {
        return preg_match('/\b(tds|sop|manual|datasheet|data\s*sheet|dokumen|prosedur|make[\s-]?up|dosis|atstrip|dipsol|lanthane|envirozin|inhibitor|stripping|bright\s*nickel|semi\s*bright|degreasing|anodic|cathodic)\b/i', $question) === 1;
    }

    /**
     * Jika user bertanya daftar dokumen/TDS/SOP/Manual apa saja yang diketahui AI,
     * berikan katalog ringkas seluruh dokumen terindeks (unik per file/judul).
     *
     * @param  array<string, mixed>  $context
     * @return array<int, array<string, mixed>>
     */
    protected function retrieveDocCatalog(string $question, array $context = []): array
    {
        $isCatalogQuery = preg_match('/(apa\s+saja|daftar|list|semua|berapa|punya).*\b(tds|sop|manual|datasheet|dokumen)\b|\b(tds|sop|manual|datasheet|dokumen)\b.*(apa\s+saja|yang\s+kamu\s+tahu|yang\s+ada|terindeks|tersedia|sudah\s+diupload)/i', $question) === 1;

        if (! $isCatalogQuery) {
            return [];
        }

        $docs = EngAiDocument::query()
            ->where('source_type', 'doc')
            ->orderByDesc('id')
            ->get(['title', 'metadata']);

        if ($docs->isEmpty()) {
            return [];
        }

        $unique = [];
        foreach ($docs as $d) {
            $meta = (array) $d->metadata;
            if (! empty($meta['superseded'])) {
                continue;
            }
            $file = (string) ($meta['file'] ?? $d->title);
            if (isset($unique[$file])) {
                $unique[$file]['chunks']++;
                continue;
            }
            $kind = strtoupper((string) ($meta['kind'] ?? 'DOC'));
            $title = trim((string) ($meta['title'] ?? preg_replace('/\s*\(bagian\s+\d+\/\d+\)\s*$/i', '', (string) $d->title)));
            $line = strtoupper(trim((string) ($meta['line'] ?? '')));
            $unique[$file] = [
                'kind' => $kind,
                'title' => $title,
                'file' => basename($file),
                'line' => $line !== '' ? $line : 'Umum',
                'chunks' => 1,
            ];
        }

        $lines = ['Daftar lengkap '.count($unique).' dokumen internal/TDS yang sudah terindeks di Engineering AI:'];
        $i = 1;
        foreach ($unique as $u) {
            $lines[] = sprintf('%d. [%s] %s (file: %s, line: %s, %d bagian)', $i++, $u['kind'], $u['title'], $u['file'], $u['line'], $u['chunks']);
        }

        return [[
            'id' => 'eng-ai-doc-catalog',
            'source' => 'internal',
            'source_type' => 'doc_catalog',
            'title' => 'Katalog '.count($unique).' Dokumen Terindeks (TDS / SOP / Manual)',
            'snippet' => implode("\n", $lines),
            'credibility' => 0.99,
            'score' => 99.5,
        ]];
    }

    /**
     * Ambil bukti live (read-only) dari tabel-tabel ERP `project_epindo` yang relevan
     * dengan pertanyaan pengguna (mendukung seluruh tabel di database ERP).
     *
     * @return array<int, array<string, mixed>>
     */
    protected function retrieveErpTables(string $question, array $context = []): array
    {
        try {
            return app(ErpUniversalQueryService::class)->buildAiEvidence($question, $context);
        } catch (Throwable $e) {
            Log::warning('EngAi universal ERP retrieval gagal', [
                'error' => $e->getMessage(),
            ]);

            return [];
        }
    }

    /**
     * Ambil ringkasan data checksheet live (read-only) dari `project_epindo`
     * berdasarkan line & periode aktif di konteks atau pertanyaan.
     *
     * @return array<int, array<string, mixed>>
     */
    protected function retrieveLiveChecksheet(string $question, array $context = []): array
    {
        $line = Str::upper(trim((string) ($context['line'] ?? '')));

        if ($line === '' && preg_match('/\b(PZ6|PZIR|PN1|PBR|PHC|PEN)\b/i', $question, $m) === 1) {
            $line = Str::upper($m[1]);
        }

        if ($line === '') {
            return [];
        }

        $year = (int) now()->year;
        $month = (int) now()->month;
        $period = (string) ($context['period'] ?? '');

        if (preg_match('/^(\d{4})-(\d{2})/', $period, $pm) === 1) {
            $year = (int) $pm[1];
            $month = (int) $pm[2];
        }

        try {
            return app(LineChecksheetLiveService::class)->buildAiEvidence($line, $year, $month);
        } catch (Throwable $e) {
            Log::warning('EngAi live checksheet retrieval gagal', [
                'line' => $line,
                'period' => sprintf('%04d-%02d', $year, $month),
                'error' => $e->getMessage(),
            ]);

            return [];
        }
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

        $shortAllow = ['tds', 'sop', 'ph', 'ng', 'oee', 'jig', 'hcl', 'ppm', 'dm2'];
        $stopWords = [
            'yang', 'dengan', 'pada', 'untuk', 'dari', 'atau', 'juga', 'adalah', 'sering', 'bulan',
            'tahun', 'data', 'hasil', 'masalah', 'penyebabnya', 'penyebab', 'tinggi', 'rendah',
            'apa', 'saja', 'kamu', 'tahu', 'anda', 'bisa', 'ada', 'ini', 'itu', 'dan', 'tidak',
            'bagaimana', 'berapa', 'tolong', 'jelaskan', 'sebutkan', 'sudah', 'baru', 'upload',
        ];

        $terms = collect(preg_split('/[^a-z0-9\-]+/i', Str::lower($question)))
            ->map(fn ($term) => trim($term, '-'))
            ->filter(fn ($term) => Str::length($term) >= 3 || in_array($term, $shortAllow, true))
            ->reject(fn ($term) => in_array($term, $stopWords, true))
            ->unique()
            ->take(10)
            ->values();

        if ($terms->isEmpty()) {
            return [];
        }

        $documents = EngAiDocument::query()
            ->orderByDesc('credibility')
            ->limit(500)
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

        $docFocused = $this->isDocumentFocusedQuestion($question);
        $qLower = Str::lower($question);

        $scored = $documents->map(function (EngAiDocument $document) use ($terms, $detectedLine, $docFocused, $qLower) {
            $metadata = (array) $document->metadata;
            if (! empty($metadata['superseded'])) {
                return ['document' => $document, 'score' => 0.0];
            }

            $docLine = Str::upper((string) ($metadata['line'] ?? ''));
            $docKind = Str::lower((string) ($metadata['kind'] ?? ''));
            $haystack = Str::lower((string) $document->title.' '.(string) ($metadata['file'] ?? '').' '.(string) $document->content);
            $score = 0.0;
            $matchedTerms = 0;

            foreach ($terms as $term) {
                $cnt = substr_count($haystack, $term);
                if ($cnt > 0) {
                    $matchedTerms++;
                    $score += min(6, $cnt) * 2.5;
                }
            }

            if ($matchedTerms > 0) {
                $score += 6.0;
            }

            if ($docFocused && $document->source_type === 'doc') {
                $score += 10.0;
                if ($docKind !== '' && str_contains($qLower, $docKind)) {
                    $score += 8.0;
                }
            }

            if ($detectedLine !== '' && $docLine === $detectedLine) {
                $score += 5.0;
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

    public function buildMessages(string $question, array $context, array $evidence, string $graphContext = ''): array
    {
        $rules = [
            'Anda adalah Engineering AI Agent (EAA) EPINDO, ahli metal finishing (elektroplating nikel, krom, seng, tembaga, emas) dan problem solving manufaktur.',
            'Jawab dalam Bahasa Indonesia yang jelas, ringkas, dan teknis.',
            'Gunakan hanya bukti internal dan pengetahuan eksternal yang diberikan. Bila bukti kurang, nyatakan keterbatasannya dan sebutkan data yang perlu diambil.',
            'Bedakan secara eksplisit temuan internal (live ERP project_epindo, live checksheet, QCPC, parameter proses, SOP) dari referensi eksternal (jurnal, forum, TDS).',
            'Struktur jawaban: Ringkasan, Analisis Akar Masalah, Rencana Tindakan (prioritas, PIC, cara verifikasi), Pencegahan, Referensi.',
            'Jangan mengarang angka, standar, atau sitasi. Sitasi hanya dari bukti yang diberikan.',
            'Tolak dengan sopan pertanyaan di luar domain engineering dan operasional EPINDO.',
        ];

        $contextLines = collect($context)
            ->except(['citations', 'citation_text', 'tool_results', 'deep_reasoning', 'attachments'])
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
                if (preg_match('/\b'.preg_quote($needle, '/').'\b/u', $text) === 1) {
                    return $intent;
                }
            }
        }

        return 'general';
    }

    public function resolveSession(User $user, array $context, ?int $sessionId): EngAiSession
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
