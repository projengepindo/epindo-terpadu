<?php

namespace App\Services\EngAi;

use Illuminate\Support\Facades\Cache;

/**
 * Pengaturan runtime Engineering AI (dapat diubah langsung dari Dashboard tanpa restart server).
 */
class EngAiSettingsService
{
    public const CACHE_KEY = 'eng_ai.runtime_settings';

    /**
     * Daftar preset mode Engineering AI yang dapat dipilih di Dashboard.
     *
     * @return array<string, array<string, mixed>>
     */
    public function presets(): array
    {
        return [
            'ollama_fast' => [
                'label' => 'Ollama Cepat (qwen2.5:3b)',
                'badge' => 'Offline · Cepat',
                'base_url' => 'http://127.0.0.1:11434/v1',
                'chat_model' => 'qwen2.5:3b',
                'reasoner_model' => 'qwen2.5:3b',
                'default_api_key' => 'ollama',
                'needs_key' => false,
                'max_tokens' => 450,
                'top_k' => 3,
                'max_history' => 4,
                'retrieval_driver' => 'keyword',
                'timeout' => 120,
            ],
            'ollama_full' => [
                'label' => 'Ollama Lengkap (qwen2.5:7b)',
                'badge' => 'Offline · Detail',
                'base_url' => 'http://127.0.0.1:11434/v1',
                'chat_model' => 'qwen2.5:7b',
                'reasoner_model' => 'qwen2.5:7b',
                'default_api_key' => 'ollama',
                'needs_key' => false,
                'max_tokens' => 600,
                'top_k' => 4,
                'max_history' => 8,
                'retrieval_driver' => 'keyword',
                'timeout' => 180,
            ],
            'groq' => [
                'label' => 'Groq Cloud (llama-3.3-70b)',
                'badge' => 'Cloud Gratis · 1-2 dtk',
                'base_url' => 'https://api.groq.com/openai/v1',
                'chat_model' => 'llama-3.3-70b-versatile',
                'reasoner_model' => 'llama-3.3-70b-versatile',
                'default_api_key' => (string) env('ENG_AI_GROQ_API_KEY', ''),
                'needs_key' => true,
                'max_tokens' => 1000,
                'top_k' => 5,
                'max_history' => 8,
                'retrieval_driver' => 'keyword',
                'timeout' => 45,
            ],
            'gemini' => [
                'label' => 'Google Gemini (3.5 Flash-Lite)',
                'badge' => 'Cloud Gratis · 1-2 dtk',
                'base_url' => 'https://generativelanguage.googleapis.com/v1beta/openai',
                'chat_model' => 'gemini-3.5-flash-lite',
                'reasoner_model' => 'gemini-3.5-flash-lite',
                'default_api_key' => (string) env('ENG_AI_GEMINI_API_KEY', ''),
                'needs_key' => true,
                'max_tokens' => 1400,
                'top_k' => 6,
                'max_history' => 10,
                'retrieval_driver' => 'keyword',
                'timeout' => 60,
            ],
            'deepseek' => [
                'label' => 'DeepSeek Cloud',
                'badge' => 'Cloud · deepseek-chat',
                'base_url' => 'https://api.deepseek.com',
                'chat_model' => 'deepseek-chat',
                'reasoner_model' => 'deepseek-reasoner',
                'default_api_key' => '',
                'needs_key' => true,
                'max_tokens' => 1200,
                'top_k' => 6,
                'max_history' => 10,
                'retrieval_driver' => 'keyword',
                'timeout' => 90,
            ],
            'env_default' => [
                'label' => 'Default (.env)',
                'badge' => 'Manual .env',
                'needs_key' => false,
            ],
        ];
    }

    /**
     * Ambil konfigurasi aktif (runtime override jika ada, fallback ke config/.env).
     *
     * @return array{
     *   preset: string,
     *   label: string,
     *   api_key: string,
     *   base_url: string,
     *   chat_model: string,
     *   reasoner_model: string,
     *   max_tokens: int,
     *   top_k: int,
     *   max_history: int,
     *   retrieval_driver: string,
     *   timeout: int,
     *   has_api_key: bool
     * }
     */
    public function active(): array
    {
        $saved = app()->runningUnitTests() ? null : Cache::get(self::CACHE_KEY);
        $presets = $this->presets();
        $presetKey = is_array($saved) && isset($saved['preset'], $presets[$saved['preset']])
            ? (string) $saved['preset']
            : 'env_default';

        if ($presetKey === 'env_default') {
            $apiKey = (string) config('eng_ai.deepseek.api_key', '');
            $model = (string) config('eng_ai.deepseek.chat_model', 'deepseek-chat');

            return [
                'preset' => 'env_default',
                'label' => "Default ({$model})",
                'api_key' => $apiKey,
                'base_url' => rtrim((string) config('eng_ai.deepseek.base_url', 'https://api.deepseek.com'), '/'),
                'chat_model' => $model,
                'reasoner_model' => (string) config('eng_ai.deepseek.reasoner_model', $model),
                'max_tokens' => (int) config('eng_ai.deepseek.max_tokens', 1800),
                'top_k' => (int) config('eng_ai.retrieval.top_k', 6),
                'max_history' => (int) config('eng_ai.session.max_history', 12),
                'retrieval_driver' => (string) config('eng_ai.retrieval.driver', 'auto'),
                'timeout' => (int) config('eng_ai.deepseek.timeout', 90),
                'has_api_key' => filled($apiKey),
            ];
        }

        $p = $presets[$presetKey];
        $savedKeys = is_array($saved['keys'] ?? null) ? $saved['keys'] : [];
        $apiKey = trim((string) ($savedKeys[$presetKey] ?? $p['default_api_key'] ?? ''));

        return [
            'preset' => $presetKey,
            'label' => (string) $p['label'],
            'api_key' => $apiKey,
            'base_url' => rtrim((string) $p['base_url'], '/'),
            'chat_model' => (string) $p['chat_model'],
            'reasoner_model' => (string) $p['reasoner_model'],
            'max_tokens' => (int) $p['max_tokens'],
            'top_k' => (int) $p['top_k'],
            'max_history' => (int) $p['max_history'],
            'retrieval_driver' => (string) $p['retrieval_driver'],
            'timeout' => (int) $p['timeout'],
            'has_api_key' => filled($apiKey),
        ];
    }

    /**
     * Simpan pilihan mode Engineering AI (+ API key opsional untuk mode cloud).
     *
     * @return array<string, mixed>
     */
    public function save(string $preset, ?string $apiKey = null): array
    {
        $presets = $this->presets();
        if (! isset($presets[$preset])) {
            $preset = 'env_default';
        }

        $existing = Cache::get(self::CACHE_KEY);
        $keys = is_array($existing['keys'] ?? null) ? $existing['keys'] : [];

        if ($apiKey !== null && trim($apiKey) !== '') {
            $keys[$preset] = trim($apiKey);
        }

        Cache::forever(self::CACHE_KEY, [
            'preset' => $preset,
            'keys' => $keys,
            'updated_at' => now()->toIso8601String(),
        ]);

        return $this->active();
    }

    /**
     * Informasi aman untuk ditampilkan ke UI (tanpa mengekspos isi API key).
     *
     * @return array<string, mixed>
     */
    public function publicSummary(): array
    {
        $active = $this->active();
        $saved = app()->runningUnitTests() ? null : Cache::get(self::CACHE_KEY);
        $savedKeys = is_array($saved['keys'] ?? null) ? $saved['keys'] : [];

        $presetList = [];
        foreach ($this->presets() as $key => $meta) {
            $hasKey = ! ($meta['needs_key'] ?? false)
                || filled($savedKeys[$key] ?? ($meta['default_api_key'] ?? ''));

            $presetList[$key] = [
                'key' => $key,
                'label' => $meta['label'],
                'badge' => $meta['badge'],
                'needs_key' => (bool) ($meta['needs_key'] ?? false),
                'has_key' => $hasKey,
            ];
        }

        return [
            'preset' => $active['preset'],
            'label' => $active['label'],
            'chat_model' => $active['chat_model'],
            'max_tokens' => $active['max_tokens'],
            'top_k' => $active['top_k'],
            'has_api_key' => $active['has_api_key'],
            'presets' => $presetList,
        ];
    }
}
