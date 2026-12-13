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
            'database' => env('ENG_AI_NEO4J_DATABASE', 'neo4j'),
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

    /*
    |----------------------------------------------------------------------
    | Fase 2 — SOP / Manual / Datasheet (dokumen internal)
    |----------------------------------------------------------------------
    | File diletakkan di storage/app/eng-docs (atau ENG_AI_DOCS_PATH).
    | Subfolder menentukan jenis dokumen: sop, manual, datasheet, tds.
    | Metadata opsional lewat manifest.json di root folder.
    */
    'docs' => [
        'path' => env('ENG_AI_DOCS_PATH') ?: storage_path('app/eng-docs'),
        'manifest' => 'manifest.json',
        'chunk_chars' => (int) env('ENG_AI_DOCS_CHUNK_CHARS', 1000),
        'chunk_overlap' => (int) env('ENG_AI_DOCS_CHUNK_OVERLAP', 150),
        'min_chunk_chars' => (int) env('ENG_AI_DOCS_MIN_CHUNK_CHARS', 80),
        'extensions' => ['pdf', 'docx', 'xlsx', 'xls', 'txt', 'md', 'csv', 'png', 'jpg', 'jpeg', 'tif', 'tiff'],
        'credibility' => [
            'sop' => 0.95,
            'manual' => 0.90,
            'datasheet' => 0.88,
            'tds' => 0.85,
            'other' => 0.75,
        ],
        'ocr' => [
            'enabled' => (bool) env('ENG_AI_OCR_ENABLED', false),
            'command' => (string) env('ENG_AI_OCR_COMMAND', 'tesseract {input} stdout -l ind+eng'),
            'pdf_to_image_command' => (string) env('ENG_AI_PDF_TO_IMAGE_COMMAND', 'pdftoppm -r 200 -png {input} {output}'),
            'min_text_chars' => (int) env('ENG_AI_OCR_MIN_TEXT_CHARS', 120),
        ],
    ],

    'external' => [
        'enabled' => (bool) env('ENG_AI_EXTERNAL_ENABLED', false),
        'rate_limit_delay_ms' => (int) env('ENG_AI_EXTERNAL_RATE_LIMIT_MS', 1000),
        'sources' => [

            'arxiv' => [
                'enabled' => (bool) env('ENG_AI_EXTERNAL_ARXIV_ENABLED', true),
                'max_results' => (int) env('ENG_AI_EXTERNAL_ARXIV_MAX_RESULTS', 10),
                'credibility' => (float) env('ENG_AI_EXTERNAL_ARXIV_CREDIBILITY', 0.75),
                'queries' => [
                    'all:"electroplating nickel"',
                    'all:"electroless nickel plating"',
                    'all:"chromate conversion coating"',
                    'all:"zinc plating"',
                    'all:"metal finishing surface treatment"',
                    'all:"copper electroplating"',
                    'all:"gold plating"',
                ],
            ],

            'europepmc' => [
                'enabled' => (bool) env('ENG_AI_EXTERNAL_EUROPE_PMC_ENABLED', true),
                'max_results' => (int) env('ENG_AI_EXTERNAL_EUROPE_PMC_MAX_RESULTS', 10),
                'credibility' => (float) env('ENG_AI_EXTERNAL_EUROPE_PMC_CREDIBILITY', 0.75),
                'queries' => [
                    '"electroplating zinc"',
                    '"chromate conversion"',
                    '"nickel plating" corrosion',
                    '"surface treatment" metal',
                ],
            ],

            'forum' => [
                'enabled' => (bool) env('ENG_AI_EXTERNAL_FORUM_ENABLED', false),
                'credibility' => (float) env('ENG_AI_EXTERNAL_FORUM_CREDIBILITY', 0.55),
                'urls' => [],
            ],

            'tds' => [
                'enabled' => (bool) env('ENG_AI_EXTERNAL_TDS_ENABLED', false),
                'credibility' => (float) env('ENG_AI_EXTERNAL_TDS_CREDIBILITY', 0.85),
                'urls' => [],
            ],
        ],
    ],

    'cache' => [
        'enabled' => (bool) env('ENG_AI_CACHE_ENABLED', true),
        'ttl' => (int) env('ENG_AI_CACHE_TTL', 3600),
        'prefix' => env('ENG_AI_CACHE_PREFIX', 'eng_ai_'),
    ],

];
