<?php

return [

    'deepseek' => [
        'base_url' => env('ENG_AI_DEEPSEEK_BASE_URL', 'https://api.deepseek.com'),
        'api_key' => env('ENG_AI_DEEPSEEK_API_KEY'),
        'chat_model' => env('ENG_AI_DEEPSEEK_MODEL', 'deepseek-chat'),
        'reasoner_model' => env('ENG_AI_DEEPSEEK_REASONER_MODEL', 'deepseek-reasoner'),
        'timeout' => (int) env('ENG_AI_DEEPSEEK_TIMEOUT', 90),
        'max_tokens' => (int) env('ENG_AI_DEEPSEEK_MAX_TOKENS', 1800),
        'temperature' => (float) env('ENG_AI_DEEPSEEK_TEMPERATURE', 0.2),
        'daily_token_budget' => (int) env('ENG_AI_DAILY_TOKEN_BUDGET', 200000),
    ],

    'retrieval' => [
        'driver' => env('ENG_AI_RETRIEVAL_DRIVER', 'auto'),
        'top_k' => (int) env('ENG_AI_TOP_K', 6),
        'min_credibility' => (float) env('ENG_AI_MIN_CREDIBILITY', 0.40),
        'chroma' => [
            'url' => env('ENG_AI_CHROMA_URL', 'http://127.0.0.1:8001'),
            'internal_collection' => env('ENG_AI_CHROMA_INTERNAL', 'eng_ai_internal'),
            'external_collection' => env('ENG_AI_CHROMA_EXTERNAL', 'eng_ai_external'),
        ],
        'neo4j' => [
            'url' => env('ENG_AI_NEO4J_URL', 'bolt://127.0.0.1:7687'),
            'username' => env('ENG_AI_NEO4J_USERNAME', 'neo4j'),
            'password' => env('ENG_AI_NEO4J_PASSWORD', 'password'),
        ],
    ],

    'embedding' => [
        'timeout' => (int) env('ENG_AI_EMBEDDING_TIMEOUT', 120),
        'driver' => env('ENG_AI_EMBEDDING_DRIVER', 'ollama'),
        'model' => env('ENG_AI_EMBEDDING_MODEL', 'bge-m3'),
        'url' => env('ENG_AI_OLLAMA_URL', 'http://127.0.0.1:11434'),
    ],

    // User sistem untuk klien API (X-API-Key) agar query dan feedback tercatat.
    'system_user_id' => (int) env('ENG_AI_SYSTEM_USER_ID', 0),

    'session' => [
        'max_history' => (int) env('ENG_AI_MAX_HISTORY', 12),
        'ttl_minutes' => (int) env('ENG_AI_SESSION_TTL', 240),
        'default_title' => 'Engineering konsultasi',
    ],

    'guardrails' => [
        'min_confidence' => (float) env('ENG_AI_MIN_CONFIDENCE', 0.60),
        'require_citation' => (bool) env('ENG_AI_REQUIRE_CITATION', true),
    ],

];
