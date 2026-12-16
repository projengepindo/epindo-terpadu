<?php

namespace App\Services\EngAi\Graph;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Throwable;

/**
 * Klien Neo4j melalui HTTP Transactional API.
 *
 * Neo4j 5 Community masih menyediakan endpoint
 *   POST /db/{database}/tx/commit
 * yang cukup untuk operasi tulis dan baca ontologi tanpa perlu perpustakaan
 * Driver Bolt resmi. Semua operasi dilindungi try/catch sehingga aplikasi
 * tetap berjalan meski Neo4j belum dioperasikan.
 */
class Neo4jClient
{
    protected string $baseUrl;

    protected string $username;

    protected string $password;

    protected string $database = 'neo4j';

    protected int $timeout = 15;

    public function __construct(
        ?string $baseUrl = null,
        ?string $username = null,
        ?string $password = null,
        ?string $database = null,
        int $timeout = 15,
    ) {
        $this->baseUrl = rtrim($baseUrl ?? (string) config('eng_ai.retrieval.neo4j.url', 'bolt://127.0.0.1:7687'), '/');

        // Konversi bolt:// → http:// untuk HTTP Transactional API.
        if (str_starts_with($this->baseUrl, 'bolt://')) {
            $this->baseUrl = 'http://'.substr($this->baseUrl, 7);
        }

        // Default port HTTP Neo4j adalah 7474, bukan 7687 (Bolt).
        if (! str_contains($this->baseUrl, ':') || parse_url($this->baseUrl, PHP_URL_PORT) === null) {
            $this->baseUrl = rtrim($this->baseUrl, '/').':7474';
        }

        $this->username = $username ?? (string) config('eng_ai.retrieval.neo4j.username', 'neo4j');
        $this->password = $password ?? (string) config('eng_ai.retrieval.neo4j.password', 'password');
        $this->database = $database ?? (string) config('eng_ai.retrieval.neo4j.database', 'neo4j');
        $this->timeout = $timeout;
    }

    public function isAvailable(): bool
    {
        return Cache::remember('eng_ai:neo4j:available', 120, function (): bool {
            try {
                $response = Http::connectTimeout(1)
                    ->timeout(2)
                    ->withBasicAuth($this->username, $this->password)
                    ->get($this->baseUrl.'/db/'.$this->database.'/tx');

                return $response->successful();
            } catch (Throwable) {
                return false;
            }
        });
    }

    /**
     * @param  array<string, mixed>  $params
     * @return array<string, mixed>
     */
    public function run(string $cypher, array $params = []): array
    {
        $response = Http::timeout($this->timeout)
            ->withBasicAuth($this->username, $this->password)
            ->acceptJson()
            ->post($this->baseUrl.'/db/'.$this->database.'/tx/commit', [
                'statements' => [
                    [
                        'statement' => $cypher,
                        'parameters' => $params,
                    ],
                ],
            ]);

        if ($response->failed()) {
            throw new RuntimeException(
                'Neo4j query gagal: HTTP '.$response->status().' '.mb_substr($response->body(), 0, 300)
            );
        }

        $data = $response->json() ?? [];

        return (array) (data_get($data, 'results.0.data') ?? []);
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function rows(string $cypher, array $params = []): array
    {
        $data = $this->run($cypher, $params);
        $rows = [];

        foreach ($data as $item) {
            $row = (array) ($item['row'] ?? []);
            $columns = (array) ($item['columns'] ?? []);

            if ($columns === []) {
                $rows[] = $row;

                continue;
            }

            $mapped = [];

            foreach ($columns as $index => $column) {
                $value = $row[$index] ?? null;
                $mapped[$column] = $this->normalizeValue($value);
            }

            $rows[] = $mapped;
        }

        return $rows;
    }

    /**
     * Normalisasi nilai hasil Neo4j: node diubah menjadi properti datar,
     * array node diubah menjadi kumpulan properti.
     */
    protected function normalizeValue(mixed $value): mixed
    {
        if (is_array($value) && isset($value['properties'])) {
            return $this->nodeProperties($value);
        }

        if (is_array($value)) {
            // Bisa berupa array node (dari collect dalam Cypher).
            $hasProperties = false;

            foreach ($value as $item) {
                if (is_array($item) && isset($item['properties'])) {
                    $hasProperties = true;

                    break;
                }
            }

            if ($hasProperties) {
                return array_map(fn ($item) => is_array($item) && isset($item['properties']) ? $this->nodeProperties($item) : $item, $value);
            }
        }

        return $value;
    }

    /**
     * Ekstrak properti node dari hasil Neo4j.
     *
     * Neo4j mengembalikan node sebagai array dengan kunci 'properties', 'labels', 'id'.
     */
    protected function nodeProperties(mixed $node): array
    {
        if (! is_array($node)) {
            return [];
        }

        return (array) ($node['properties'] ?? $node);
    }
}
