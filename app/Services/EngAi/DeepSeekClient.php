<?php

namespace App\Services\EngAi;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use RuntimeException;

class DeepSeekClient
{
    public function __construct(
        protected ?string $apiKey = null,
        protected ?string $baseUrl = null,
        protected ?string $model = null,
    ) {
        $this->apiKey ??= config('eng_ai.deepseek.api_key');
        $this->baseUrl = rtrim($baseUrl ?? config('eng_ai.deepseek.base_url', 'https://api.deepseek.com'), '/');
        $this->model ??= config('eng_ai.deepseek.chat_model', 'deepseek-chat');
    }

    public function isConfigured(): bool
    {
        return filled($this->apiKey);
    }

    public function chat(array $messages, array $options = []): array
    {
        if (! $this->isConfigured()) {
            throw new RuntimeException('ENG_AI_DEEPSEEK_API_KEY belum diset pada .env');
        }

        $payload = [
            'model' => $options['model'] ?? $this->model,
            'messages' => $messages,
            'temperature' => $options['temperature'] ?? (float) config('eng_ai.deepseek.temperature', 0.2),
            'max_tokens' => $options['max_tokens'] ?? (int) config('eng_ai.deepseek.max_tokens', 1800),
            'stream' => false,
        ];

        $started = microtime(true);

        $response = Http::withToken($this->apiKey)
            ->acceptJson()
            ->timeout((int) config('eng_ai.deepseek.timeout', 90))
            ->retry(2, 750)
            ->post($this->baseUrl.'/chat/completions', $payload);

        $latency = (int) round((microtime(true) - $started) * 1000);

        if ($response->failed()) {
            Log::warning('EngAi DeepSeek request failed', [
                'status' => $response->status(),
                'body' => mb_substr($response->body(), 0, 500),
            ]);

            throw new RuntimeException('DeepSeek API error: HTTP '.$response->status());
        }

        $data = $response->json() ?? [];

        return [
            'content' => (string) data_get($data, 'choices.0.message.content', ''),
            'reasoning' => data_get($data, 'choices.0.message.reasoning_content'),
            'prompt_tokens' => (int) data_get($data, 'usage.prompt_tokens', 0),
            'completion_tokens' => (int) data_get($data, 'usage.completion_tokens', 0),
            'latency_ms' => $latency,
            'model' => $data['model'] ?? $payload['model'],
        ];
    }
}
