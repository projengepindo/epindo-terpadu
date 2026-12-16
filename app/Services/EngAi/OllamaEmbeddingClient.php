<?php

namespace App\Services\EngAi;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Throwable;

class OllamaEmbeddingClient
{
    protected string $baseUrl;

    protected string $model;

    public function __construct(?string $baseUrl = null, ?string $model = null)
    {
        $this->baseUrl = rtrim($baseUrl ?? (string) config('eng_ai.embedding.url', 'http://127.0.0.1:11434'), '/');
        $this->model = $model ?? (string) config('eng_ai.embedding.model', 'bge-m3');
    }

    public function isAvailable(): bool
    {
        return Cache::remember('eng_ai:ollama:available', 60, function (): bool {
            try {
                return Http::connectTimeout(1)->timeout(2)->get($this->baseUrl.'/api/tags')->successful();
            } catch (Throwable) {
                return false;
            }
        });
    }

    public function model(): string
    {
        return $this->model;
    }

    public function embed(string $text): array
    {
        $embeddings = $this->embedMany([$text]);

        return $embeddings[0] ?? [];
    }

    public function embedMany(array $texts): array
    {
        if ($texts === []) {
            return [];
        }

        $response = Http::timeout((int) config('eng_ai.embedding.timeout', 120))
            ->acceptJson()
            ->post($this->baseUrl.'/api/embed', [
                'model' => $this->model,
                'input' => array_values($texts),
            ]);

        if ($response->failed()) {
            throw new RuntimeException('Ollama embedding gagal: HTTP '.$response->status().' '.mb_substr($response->body(), 0, 300));
        }

        $embeddings = $response->json('embeddings');

        if (! is_array($embeddings) || count($embeddings) !== count($texts)) {
            throw new RuntimeException('Respons embedding tidak lengkap dari Ollama.');
        }

        return array_map(fn ($vector) => array_map(fn ($value) => (float) $value, (array) $vector), $embeddings);
    }
}
