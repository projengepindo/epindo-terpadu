<?php

namespace App\Services\EngAi;

use Generator;
use Illuminate\Http\Client\RequestException;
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
        $this->apiKey = $apiKey;
        $this->baseUrl = $baseUrl !== null ? rtrim($baseUrl, '/') : null;
        $this->model = $model;
    }

    /**
     * @return array{api_key: string, base_url: string, model: string, max_tokens: int, timeout: int}
     */
    protected function resolveRuntime(): array
    {
        $runtime = app(EngAiSettingsService::class)->active();

        return [
            'api_key' => $this->apiKey ?? $runtime['api_key'],
            'base_url' => rtrim($this->baseUrl ?? $runtime['base_url'], '/'),
            'model' => $this->model ?? $runtime['chat_model'],
            'max_tokens' => $runtime['max_tokens'],
            'timeout' => $runtime['timeout'],
        ];
    }

    public function isConfigured(): bool
    {
        return filled($this->resolveRuntime()['api_key']);
    }

    /**
     * Pesan error yang mudah dipahami pengguna untuk kegagalan API DeepSeek.
     */
    protected function friendlyHttpError(int $status, string $body = ''): string
    {
        $rt = $this->resolveRuntime();
        $model = $rt['model'];

        return match ($status) {
            401 => "API key tidak valid untuk model {$model}. Periksa API key pada pengaturan ⚡ AI di Dashboard.",
            402 => 'Saldo akun provider AI habis (Insufficient Balance). Silakan top-up atau ganti mode di Dashboard.',
            404 => "Model '{$model}' tidak ditemukan di endpoint {$rt['base_url']}. Jika memakai Ollama, jalankan: ollama pull {$model}.",
            422 => 'Permintaan ke AI ditolak (parameter tidak valid): '.mb_substr($body, 0, 200),
            429 => 'Batas permintaan AI terlampaui (rate limit). Coba lagi beberapa saat.',
            default => "AI API error ({$model}): HTTP {$status} ".mb_substr($body, 0, 200),
        };
    }

    public function chat(array $messages, array $options = []): array
    {
        $rt = $this->resolveRuntime();

        if (! filled($rt['api_key'])) {
            throw new RuntimeException('API key Engineering AI belum diset. Pilih mode atau isi API key di Dashboard.');
        }

        $payload = [
            'model' => $options['model'] ?? $rt['model'],
            'messages' => $messages,
            'temperature' => $options['temperature'] ?? (float) config('eng_ai.deepseek.temperature', 0.2),
            'max_tokens' => $options['max_tokens'] ?? $rt['max_tokens'],
            'stream' => false,
        ];

        $started = microtime(true);

        try {
            $response = Http::withToken($rt['api_key'])
                ->acceptJson()
                ->timeout($rt['timeout'])
                ->retry(2, 750, fn ($e) => ! ($e instanceof RequestException) || ! in_array($e->response->status(), [401, 402, 403, 422], true))
                ->post($rt['base_url'].'/chat/completions', $payload);
        } catch (RequestException $e) {
            throw new RuntimeException($this->friendlyHttpError($e->response->status(), $e->response->body()), 0, $e);
        }

        $latency = (int) round((microtime(true) - $started) * 1000);

        if ($response->failed()) {
            Log::warning('EngAi DeepSeek request failed', [
                'status' => $response->status(),
                'body' => mb_substr($response->body(), 0, 500),
            ]);

            throw new RuntimeException($this->friendlyHttpError($response->status(), $response->body()));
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
        $rt = $this->resolveRuntime();

        if (! filled($rt['api_key'])) {
            throw new RuntimeException('API key Engineering AI belum diset. Pilih mode atau isi API key di Dashboard.');
        }

        $payload = [
            'model' => $options['model'] ?? $rt['model'],
            'messages' => $messages,
            'temperature' => $options['temperature'] ?? (float) config('eng_ai.deepseek.temperature', 0.2),
            'max_tokens' => $options['max_tokens'] ?? $rt['max_tokens'],
            'stream' => true,
            'stream_options' => ['include_usage' => true],
        ];

        try {
            $client = Http::withToken($rt['api_key'])
                ->timeout($rt['timeout'])
                ->retry(2, 750, fn ($e) => ! ($e instanceof RequestException) || ! in_array($e->response->status(), [401, 402, 403, 422], true))
                ->withHeaders([
                    'Accept' => 'text/event-stream',
                    'Cache-Control' => 'no-cache',
                ])
                ->withOptions([
                    'stream' => true,
                ])
                ->post($rt['base_url'].'/chat/completions', $payload);
        } catch (RequestException $e) {
            throw new RuntimeException($this->friendlyHttpError($e->response->status(), $e->response->body()), 0, $e);
        }

        if ($client->failed()) {
            Log::warning('EngAi DeepSeek stream failed', [
                'status' => $client->status(),
                'body' => mb_substr($client->body(), 0, 500),
            ]);

            throw new RuntimeException($this->friendlyHttpError($client->status(), $client->body()));
        }

        $stream = $client->toPsrResponse()->getBody();
        $buffer = '';
        $accumulatedContent = '';
        $accumulatedReasoning = '';
        $promptTokens = 0;
        $completionTokens = 0;
        $model = $options['model'] ?? $rt['model'];

        while (! $stream->eof()) {
            $chunk = $stream->read(1024);
            if ($chunk === '') {
                continue;
            }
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
