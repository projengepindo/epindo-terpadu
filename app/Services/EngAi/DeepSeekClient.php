<?php

namespace App\Services\EngAi;

use Generator;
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

    /**
     * Streaming chat menggunakan Server-Sent Events (SSE).
     *
     * @return Generator<int, array{content: string, reasoning: string|null, done: bool, prompt_tokens: int, completion_tokens: int, model: string}>
     */
    public function chatStream(array $messages, array $options = []): Generator
    {
        if (! $this->isConfigured()) {
            throw new RuntimeException('ENG_AI_DEEPSEEK_API_KEY belum diset pada .env');
        }

        $payload = [
            'model' => $options['model'] ?? $this->model,
            'messages' => $messages,
            'temperature' => $options['temperature'] ?? (float) config('eng_ai.deepseek.temperature', 0.2),
            'max_tokens' => $options['max_tokens'] ?? (int) config('eng_ai.deepseek.max_tokens', 1800),
            'stream' => true,
            'stream_options' => ['include_usage' => true],
        ];

        $client = Http::withToken($this->apiKey)
            ->timeout((int) config('eng_ai.deepseek.timeout', 90))
            ->retry(2, 750)
            ->withHeaders([
                'Accept' => 'text/event-stream',
                'Cache-Control' => 'no-cache',
            ])
            ->withOptions([
                'stream' => true,
            ])
            ->post($this->baseUrl.'/chat/completions', $payload);

        if ($client->failed()) {
            Log::warning('EngAi DeepSeek stream failed', [
                'status' => $client->status(),
                'body' => mb_substr($client->body(), 0, 500),
            ]);

            throw new RuntimeException('DeepSeek API stream error: HTTP '.$client->status());
        }

        $body = $client->body();
        $buffer = '';
        $accumulatedContent = '';
        $accumulatedReasoning = '';
        $promptTokens = 0;
        $completionTokens = 0;
        $model = $options['model'] ?? $this->model;

        foreach ($body as $chunk) {
            $buffer .= $chunk;
            $lines = explode("\n", $buffer);
            $buffer = array_pop($lines); // incomplete line stays in buffer

            foreach ($lines as $line) {
                $line = trim($line);

                if ($line === '' || $line === 'data: [DONE]') {
                    continue;
                }

                if (str_starts_with($line, 'data: ')) {
                    $jsonStr = substr($line, 6);

                    try {
                        $data = json_decode($jsonStr, true, 512, JSON_THROW_ON_ERROR);
                    } catch (\JsonException) {
                        continue;
                    }

                    if (! isset($data['choices'][0])) {
                        continue;
                    }

                    $choice = $data['choices'][0];
                    $delta = $choice['delta'] ?? [];

                    $content = (string) ($delta['content'] ?? '');
                    $reasoning = $delta['reasoning_content'] ?? null;

                    if ($content !== '') {
                        $accumulatedContent .= $content;
                    }

                    if ($reasoning !== null) {
                        $accumulatedReasoning .= $reasoning;
                    }

                    if (isset($data['usage'])) {
                        $promptTokens = (int) data_get($data, 'usage.prompt_tokens', 0);
                        $completionTokens = (int) data_get($data, 'usage.completion_tokens', 0);
                    }

                    if (isset($data['model'])) {
                        $model = $data['model'];
                    }

                    $isDone = (bool) ($choice['finish_reason'] ?? false);

                    yield [
                        'content' => $content,
                        'accumulated_content' => $accumulatedContent,
                        'reasoning' => $reasoning,
                        'accumulated_reasoning' => $accumulatedReasoning,
                        'done' => $isDone,
                        'prompt_tokens' => $promptTokens,
                        'completion_tokens' => $completionTokens,
                        'model' => $model,
                    ];

                    if ($isDone) {
                        return;
                    }
                }
            }
        }
    }
}
