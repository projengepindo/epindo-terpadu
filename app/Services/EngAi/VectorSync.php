<?php

namespace App\Services\EngAi;

use App\Models\EngAiDocument;
use RuntimeException;

class VectorSync
{
    public function __construct(
        protected OllamaEmbeddingClient $embedder,
        protected ChromaClient $chroma,
    ) {}

    public function sync(bool $force = false, int $batch = 16): array
    {
        if (! $this->chroma->isAvailable()) {
            throw new RuntimeException('Chroma tidak dapat dihubungi di '.config('eng_ai.retrieval.chroma.url').'. Jalankan docker compose -f docker-compose.eng-ai.yml up -d chroma.');
        }

        if (! $this->embedder->isAvailable()) {
            throw new RuntimeException('Ollama tidak dapat dihubungi di '.config('eng_ai.embedding.url').'. Jalankan Ollama lalu ollama pull '.$this->embedder->model().'.');
        }

        $stats = ['documents' => 0, 'embedded' => 0, 'skipped' => 0];

        EngAiDocument::query()->orderBy('id')->chunk($batch, function ($documents) use (&$stats, $force) {
            $pending = [];

            foreach ($documents as $document) {
                $stats['documents']++;
                $metadata = (array) $document->metadata;

                $hash = $metadata['content_hash'] ?? null;
                $embeddedHash = $metadata['embedded_hash'] ?? null;

                if (! $force && filled($metadata['embedded_at'] ?? null)
                    && ($hash === null || $embeddedHash === $hash)) {
                    $stats['skipped']++;

                    continue;
                }

                $pending[] = $document;
            }

            if ($pending === []) {
                return;
            }

            $texts = array_map(fn ($document) => trim((string) $document->title.PHP_EOL.(string) $document->content), $pending);
            $embeddings = $this->embedder->embedMany($texts);

            $this->chroma->upsert(
                array_map(fn ($document) => (string) $document->id, $pending),
                $embeddings,
                $texts,
                array_map(fn ($document) => $this->metadataFor($document), $pending),
            );

            foreach ($pending as $document) {
                $metadata = (array) $document->metadata;
                $metadata['embedded_at'] = now()->toIso8601String();
                $metadata['embedded_hash'] = $metadata['content_hash'] ?? md5((string) $document->content);
                $document->update(['metadata' => $metadata]);
                $stats['embedded']++;
            }
        });

        return $stats;
    }

    protected function metadataFor(EngAiDocument $document): array
    {
        $metadata = (array) $document->metadata;

        return array_filter([
            'source_type' => (string) $document->source_type,
            'title' => mb_substr((string) $document->title, 0, 200),
            'line' => isset($metadata['line']) ? (string) $metadata['line'] : null,
            'period' => isset($metadata['period']) ? (string) $metadata['period'] : null,
            'kind' => isset($metadata['kind']) ? (string) $metadata['kind'] : null,
            'document_no' => isset($metadata['document_no']) ? (string) $metadata['document_no'] : null,
            'revision' => isset($metadata['revision']) ? (string) $metadata['revision'] : null,
            'page' => isset($metadata['page']) ? (int) $metadata['page'] : null,
            'superseded' => ! empty($metadata['superseded']) ? 1 : null,
            'credibility' => (float) $document->credibility,
        ], fn ($value) => $value !== null);
    }
}
