<?php

namespace App\Services\EngAi\External;

use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Klien Europe PMC REST API (open access biomedical / chemistry literature).
 *
 * Hanya mengambil metadata dan abstrak. Cocok untuk referensi kimia permukaan,
 * pelapisan, dan material logam yang diindeks PMC.
 */
class EuropePmcClient
{
    protected string $baseUrl = 'https://www.ebi.ac.uk/europepmc/webservices/rest/search';

    protected int $timeout = 30;

    public function __construct(?string $baseUrl = null, int $timeout = 30)
    {
        if ($baseUrl !== null) {
            $this->baseUrl = rtrim($baseUrl, '/');
        }

        $this->timeout = $timeout;
    }

    /**
     * @param  string  $query  Contoh: "electroplating zinc" OR "chromate conversion"
     * @return array<int, array{id: string, title: string, summary: string, published: string, authors: array<int, string>, url: string, doi: string|null}>
     */
    public function query(string $query, int $maxResults = 10): array
    {
        $response = Http::timeout($this->timeout)
            ->acceptJson()
            ->get($this->baseUrl, [
                'query' => $query,
                'format' => 'json',
                'pageSize' => max(1, min($maxResults, 100)),
                'resultType' => 'core',
            ]);

        if ($response->failed()) {
            throw new RuntimeException('Europe PMC query gagal: HTTP '.$response->status());
        }

        $data = $response->json() ?? [];

        $results = (array) (data_get($data, 'resultList.result') ?? []);

        return array_map(fn ($item) => $this->parseResult($item), $results);
    }

    protected function parseResult(array $item): array
    {
        $id = (string) ($item['id'] ?? '');
        $pmcid = (string) ($item['pmcid'] ?? '');

        $url = '';

        if ($pmcid !== '') {
            $url = 'https://pmc.ncbi.nlm.nih.gov/articles/'.$pmcid.'/';
        } elseif ($id !== '') {
            $url = 'https://europepmc.org/article/MED/'.$id;
        }

        $doi = (string) ($item['doi'] ?? null);

        if ($doi === '' || $doi === 'null') {
            $doi = null;
        }

        $title = trim((string) ($item['title'] ?? ''));
        $title = preg_replace('/\s+/', ' ', $title) ?? $title;

        $summary = trim((string) ($item['abstractText'] ?? ''));
        $summary = preg_replace('/\s+/', ' ', $summary) ?? $summary;

        $published = (string) ($item['firstPublicationDate'] ?? $item['pubYear'] ?? '');

        $authors = [];

        if (isset($item['authorString']) && $item['authorString'] !== '') {
            $authors = array_map('trim', explode(',', (string) $item['authorString']));
        }

        return [
            'id' => $id,
            'title' => $title,
            'summary' => $summary,
            'published' => $published,
            'authors' => array_values(array_filter($authors)),
            'url' => $url,
            'doi' => $doi,
        ];
    }
}
