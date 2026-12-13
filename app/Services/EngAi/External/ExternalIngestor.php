<?php

namespace App\Services\EngAi\External;

use App\Models\EngAiDocument;
use App\Services\EngAi\Docs\DocumentChunker;
use Carbon\CarbonImmutable;

/**
 * Ingesti pengetahuan eksternal open-access ke `eng_ai_documents`.
 *
 * Sumber yang didukung:
 *  - arxiv    : paper preprint lewat arXiv Open Access API
 *  - europepmc: artikel ilmiah lewat Europe PMC REST API
 *  - forum    : halaman forum metal finishing (URL diizinkan secara eksplisit)
 *  - tds      : Technical Data Sheet vendor (PDF dari URL)
 *
 * Sifat pipeline:
 *  - idempoten: updateOrCreate berdasarkan source_path (URL/hash), folder data
 *    tetap on-prem, hanya prompt + konteks yang keluar ke DeepSeek.
 *  - hemat: satu query per sumber per run, rate delay antar permintaan.
 *  - aman: sumber yang gagal difetch dilaporkan, tidak mengacaukan sumber lain.
 */
class ExternalIngestor
{
    protected CarbonImmutable $runAt;

    public function __construct(
        protected ArxivClient $arxiv,
        protected EuropePmcClient $europePmc,
        protected ExternalSourceFetcher $fetcher,
        protected DocumentChunker $chunker,
    ) {
        $this->runAt = CarbonImmutable::now();
    }

    /**
     * @param  array<string, mixed>  $config  Bagian 'external' dari config('eng_ai')
     * @return array<string, mixed>
     */
    public function ingest(array $config): array
    {
        if (! (bool) ($config['enabled'] ?? false)) {
            return [
                'enabled' => false,
                'sources' => [],
                'total_records' => 0,
                'total_chunks' => 0,
                'warnings' => [],
                'errors' => [],
                'details' => [],
            ];
        }

        $sources = (array) ($config['sources'] ?? []);
        $stats = [
            'enabled' => true,
            'sources' => [],
            'total_records' => 0,
            'total_chunks' => 0,
            'warnings' => [],
            'errors' => [],
            'details' => [],
        ];

        foreach ($sources as $name => $source) {
            if (! (bool) ($source['enabled'] ?? false)) {
                continue;
            }

            $kind = strtolower((string) $name);
            $credibility = (float) ($source['credibility'] ?? 0.70);
            $result = $this->ingestSource($kind, $source, $credibility);

            $stats['sources'][$kind] = $result;
            $stats['total_records'] += $result['records'];
            $stats['total_chunks'] += $result['chunks'];
            $stats['warnings'] = array_merge($stats['warnings'], $result['warnings']);
            $stats['errors'] = array_merge($stats['errors'], $result['errors']);
            $stats['details'] = array_merge($stats['details'], $result['details']);
        }

        return $stats;
    }

    /**
     * @param  array<string, mixed>  $source
     * @return array<string, mixed>
     */
    protected function ingestSource(string $kind, array $source, float $credibility): array
    {
        $result = [
            'kind' => $kind,
            'enabled' => true,
            'records' => 0,
            'chunks' => 0,
            'warnings' => [],
            'errors' => [],
            'details' => [],
        ];

        try {
            match ($kind) {
                'arxiv' => $result = array_merge($result, $this->ingestArxiv($source, $credibility)),
                'europepmc' => $result = array_merge($result, $this->ingestEuropePmc($source, $credibility)),
                'forum' => $result = array_merge($result, $this->ingestForum($source, $credibility)),
                'tds' => $result = array_merge($result, $this->ingestTds($source, $credibility)),
                default => $result['warnings'][] = "Sumber eksternal tidak dikenal: {$kind}",
            };
        } catch (Throwable $e) {
            $result['errors'][] = "{$kind}: ".$e->getMessage();
        }

        return $result;
    }

    /**
     * @param  array<string, mixed>  $source
     * @return array<string, mixed>
     */
    protected function ingestArxiv(array $source, float $credibility): array
    {
        $stats = ['records' => 0, 'chunks' => 0, 'warnings' => [], 'errors' => [], 'details' => []];
        $queries = (array) ($source['queries'] ?? ['all:electroplating']);
        $maxResults = max(1, (int) ($source['max_results'] ?? 10));

        foreach ($queries as $query) {
            try {
                $records = $this->arxiv->query((string) $query, $maxResults);
            } catch (Throwable $e) {
                $stats['errors'][] = "arxiv[{$query}]: ".$e->getMessage();

                continue;
            }

            foreach ($records as $record) {
                $stored = $this->storeExternal(
                    kind: 'arxiv',
                    sourcePath: 'external:arxiv:'.$record['id'],
                    title: $record['title'],
                    content: $record['title']."\n\nAbstrak:\n".$record['summary'],
                    metadata: [
                        'external_id' => $record['id'],
                        'url' => $record['url'],
                        'query' => $query,
                        'fetched_at' => $this->runAt->toIso8601String(),
                        'authors' => $record['authors'],
                        'published' => $record['published'],
                        'pdf_url' => $record['pdf_url'] ?? null,
                    ],
                    credibility: $credibility,
                );

                $stats['records']++;
                $stats['chunks'] += $stored;
                $stats['details'][] = [
                    'kind' => 'arxiv',
                    'id' => $record['id'],
                    'title' => $record['title'],
                    'chunks' => $stored,
                ];
            }

            // Hemat: jeda singkat antar query agar tidak membebani arXiv.
            usleep(max(0, (int) ($source['rate_limit_delay_ms'] ?? 1000)) * 1000);
        }

        return $stats;
    }

    /**
     * @param  array<string, mixed>  $source
     * @return array<string, mixed>
     */
    protected function ingestEuropePmc(array $source, float $credibility): array
    {
        $stats = ['records' => 0, 'chunks' => 0, 'warnings' => [], 'errors' => [], 'details' => []];
        $queries = (array) ($source['queries'] ?? ['electroplating']);
        $maxResults = max(1, (int) ($source['max_results'] ?? 10));

        foreach ($queries as $query) {
            try {
                $records = $this->europePmc->query((string) $query, $maxResults);
            } catch (Throwable $e) {
                $stats['errors'][] = "europepmc[{$query}]: ".$e->getMessage();

                continue;
            }

            foreach ($records as $record) {
                $stored = $this->storeExternal(
                    kind: 'europepmc',
                    sourcePath: 'external:europepmc:'.$record['id'],
                    title: $record['title'],
                    content: $record['title']."\n\nAbstrak:\n".$record['summary'],
                    metadata: [
                        'external_id' => $record['id'],
                        'url' => $record['url'],
                        'query' => $query,
                        'fetched_at' => $this->runAt->toIso8601String(),
                        'authors' => $record['authors'],
                        'published' => $record['published'],
                        'doi' => $record['doi'] ?? null,
                    ],
                    credibility: $credibility,
                );

                $stats['records']++;
                $stats['chunks'] += $stored;
                $stats['details'][] = [
                    'kind' => 'europepmc',
                    'id' => $record['id'],
                    'title' => $record['title'],
                    'chunks' => $stored,
                ];
            }

            usleep(max(0, (int) ($source['rate_limit_delay_ms'] ?? 1000)) * 1000);
        }

        return $stats;
    }

    /**
     * @param  array<string, mixed>  $source
     * @return array<string, mixed>
     */
    protected function ingestForum(array $source, float $credibility): array
    {
        $stats = ['records' => 0, 'chunks' => 0, 'warnings' => [], 'errors' => [], 'details' => []];
        $urls = (array) ($source['urls'] ?? []);

        foreach ($urls as $url) {
            $fetched = $this->fetcher->fetchForum((string) $url);

            if ($fetched['error'] !== null || trim($fetched['content']) === '') {
                $stats['errors'][] = "forum[{$url}]: ".$fetched['error'] ?? 'kosong';

                continue;
            }

            $stored = $this->storeExternal(
                kind: 'forum',
                sourcePath: 'external:forum:'.md5((string) $url),
                title: $fetched['title'],
                content: $fetched['content'],
                metadata: [
                    'external_id' => md5((string) $url),
                    'url' => $url,
                    'query' => null,
                    'fetched_at' => $fetched['fetched_at'],
                    'authors' => [],
                    'published' => null,
                ],
                credibility: $credibility,
            );

            $stats['records']++;
            $stats['chunks'] += $stored;
            $stats['details'][] = [
                'kind' => 'forum',
                'id' => md5((string) $url),
                'title' => $fetched['title'],
                'chunks' => $stored,
            ];

            usleep(max(0, (int) ($source['rate_limit_delay_ms'] ?? 1000)) * 1000);
        }

        return $stats;
    }

    /**
     * @param  array<string, mixed>  $source
     * @return array<string, mixed>
     */
    protected function ingestTds(array $source, float $credibility): array
    {
        $stats = ['records' => 0, 'chunks' => 0, 'warnings' => [], 'errors' => [], 'details' => []];
        $urls = (array) ($source['urls'] ?? []);

        foreach ($urls as $url) {
            $fetched = $this->fetcher->fetchTds((string) $url);

            if ($fetched['error'] !== null || trim($fetched['content']) === '') {
                $stats['errors'][] = "tds[{$url}]: ".$fetched['error'] ?? 'kosong';

                continue;
            }

            $stored = $this->storeExternal(
                kind: 'tds',
                sourcePath: 'external:tds:'.md5((string) $url),
                title: $fetched['title'],
                content: $fetched['content'],
                metadata: [
                    'external_id' => md5((string) $url),
                    'url' => $url,
                    'query' => null,
                    'fetched_at' => $fetched['fetched_at'],
                    'authors' => [],
                    'published' => null,
                ],
                credibility: $credibility,
            );

            $stats['records']++;
            $stats['chunks'] += $stored;
            $stats['details'][] = [
                'kind' => 'tds',
                'id' => md5((string) $url),
                'title' => $fetched['title'],
                'chunks' => $stored,
            ];

            usleep(max(0, (int) ($source['rate_limit_delay_ms'] ?? 1000)) * 1000);
        }

        return $stats;
    }

    /**
     * @param  array<string, mixed>  $metadata
     */
    protected function storeExternal(string $kind, string $sourcePath, string $title, string $content, array $metadata, float $credibility): int
    {
        $chunks = $this->chunker->chunk([
            ['number' => null, 'text' => $content],
        ]);

        if ($chunks === []) {
            return 0;
        }

        $total = count($chunks);
        $stored = 0;

        foreach ($chunks as $index => $chunk) {
            $chunkPath = $sourcePath.'#c'.($index + 1);
            $contentHash = md5($chunk['text']);

            $existing = EngAiDocument::query()->where('source_path', $chunkPath)->first();

            if ($existing && (string) $existing->content === $chunk['text']) {
                $previous = (array) $existing->metadata;

                foreach (['embedded_at', 'embedded_hash'] as $key) {
                    if (filled($previous[$key] ?? null)) {
                        $metadata[$key] = $previous[$key];
                    }
                }

                $metadata['content_hash'] = $contentHash;

                EngAiDocument::query()->whereKey($existing->id)->update([
                    'metadata' => $metadata,
                    'indexed_at' => $this->runAt,
                ]);

                $stored++;

                continue;
            }

            $chunkMetadata = $metadata;
            $chunkMetadata['chunk'] = $index + 1;
            $chunkMetadata['chunks'] = $total;
            $chunkMetadata['kind'] = $kind;
            $chunkMetadata['superseded'] = false;
            $chunkMetadata['table'] = 'external';
            $chunkMetadata['content_hash'] = $contentHash;

            EngAiDocument::query()->updateOrCreate(
                ['source_path' => $chunkPath],
                [
                    'source_type' => 'external',
                    'title' => mb_substr($title.($total > 1 ? ' (bagian '.($index + 1).'/'.$total.')' : ''), 0, 255),
                    'content' => $chunk['text'],
                    'metadata' => $chunkMetadata,
                    'language' => 'id',
                    'credibility' => $credibility,
                    'indexed_at' => $this->runAt,
                ],
            );

            $stored++;
        }

        // Hapus chunk sisa dari versi fetch sebelumnya yang lebih panjang.
        EngAiDocument::query()
            ->where('source_type', 'external')
            ->where('source_path', 'like', $sourcePath.'#c%')
            ->where('indexed_at', '<', $this->runAt)
            ->delete();

        return $stored;
    }
}
