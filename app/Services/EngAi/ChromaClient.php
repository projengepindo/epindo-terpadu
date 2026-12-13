<?php

namespace App\Services\EngAi;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Throwable;

class ChromaClient
{
    protected string $baseUrl;

    protected string $collection;

    protected ?string $collectionId = null;

    public function __construct(?string $baseUrl = null, ?string $collection = null)
    {
        $this->baseUrl = rtrim($baseUrl ?? (string) config('eng_ai.retrieval.chroma.url', 'http://127.0.0.1:8001'), '/');
        $this->collection = $collection ?? (string) config('eng_ai.retrieval.chroma.internal_collection', 'eng_ai_internal');
    }

    public function isAvailable(): bool
    {
        return Cache::remember('eng_ai:chroma:available', 60, function () {
            try {
                return Http::timeout(3)->get($this->baseUrl.'/api/v1/heartbeat')->successful();
            } catch (Throwable) {
                return false;
            }
        });
    }

    public function collectionId(): string
    {
        if ($this->collectionId !== null) {
            return $this->collectionId;
        }

        $response = Http::timeout(10)->acceptJson()->post($this->baseUrl.'/api/v1/collections', [
            'name' => $this->collection,
            'get_or_create' => true,
            'metadata' => ['hnsw:space' => 'cosine'],
        ]);

        if ($response->failed()) {
            throw new RuntimeException('Chroma gagal membuat koleksi: HTTP '.$response->status().' '.mb_substr($response->body(), 0, 300));
        }

        $id = $response->json('id');

        if (! is_string($id) || $id === '') {
            throw new RuntimeException('Chroma tidak mengembalikan id koleksi.');
        }

        return $this->collectionId = $id;
    }

    public function upsert(array $ids, array $embeddings, array $documents, array $metadatas): int
    {
        $response = Http::timeout(120)->acceptJson()->post($this->baseUrl.'/api/v1/collections/'.$this->collectionId().'/upsert', [
            'ids' => array_values($ids),
            'embeddings' => array_values($embeddings),
            'documents' => array_values($documents),
            'metadatas' => array_values($metadatas),
        ]);

        if ($response->failed()) {
            throw new RuntimeException('Chroma upsert gagal: HTTP '.$response->status().' '.mb_substr($response->body(), 0, 300));
        }

        return count($ids);
    }

    public function query(array $embedding, int $limit = 6, ?array $where = null): array
    {
        $payload = [
            'query_embeddings' => [$embedding],
            'n_results' => $limit,
            'include' => ['documents', 'metadatas', 'distances'],
        ];

        if ($where !== null && $where !== []) {
            $payload['where'] = $where;
        }

        $response = Http::timeout(30)->acceptJson()->post($this->baseUrl.'/api/v1/collections/'.$this->collectionId().'/query', $payload);

        if ($response->failed()) {
            throw new RuntimeException('Chroma query gagal: HTTP '.$response->status().' '.mb_substr($response->body(), 0, 300));
        }

        $ids = (array) $response->json('ids.0', []);
        $documents = (array) $response->json('documents.0', []);
        $metadatas = (array) $response->json('metadatas.0', []);
        $distances = (array) $response->json('distances.0', []);

        $results = [];

        foreach ($ids as $index => $id) {
            $results[] = [
                'id' => (string) $id,
                'document' => (string) ($documents[$index] ?? ''),
                'metadata' => (array) ($metadatas[$index] ?? []),
                'distance' => isset($distances[$index]) ? (float) $distances[$index] : null,
            ];
        }

        return $results;
    }

    public function count(): int
    {
        $response = Http::timeout(10)->get($this->baseUrl.'/api/v1/collections/'.$this->collectionId().'/count');

        return $response->successful() ? (int) $response->json() : 0;
    }
}
