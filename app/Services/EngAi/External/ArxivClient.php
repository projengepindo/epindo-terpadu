<?php

namespace App\Services\EngAi\External;

use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Klien arXiv Open Access API (export.arxiv.org).
 *
 * Hanya mengambil metadata dan abstrak paper yang tersedia open access.
 * Tidak mengunduh PDF penuh (biaya bandwidth tinggi), kecuali TDS/vendor
 * yang diatur terpisah.
 */
class ArxivClient
{
    protected string $baseUrl = 'http://export.arxiv.org/api/query';

    protected int $timeout = 30;

    public function __construct(?string $baseUrl = null, int $timeout = 30)
    {
        if ($baseUrl !== null) {
            $this->baseUrl = rtrim($baseUrl, '/');
        }

        $this->timeout = $timeout;
    }

    /**
     * @param  string  $query  Contoh: all:"electroplating nickel" AND cat:physics
     * @return array<int, array{id: string, title: string, summary: string, published: string, authors: array<int, string>, url: string, pdf_url: string|null}>
     */
    public function query(string $query, int $maxResults = 10, int $start = 0): array
    {
        $response = Http::timeout($this->timeout)
            ->withHeaders(['Accept' => 'application/xml'])
            ->get($this->baseUrl, [
                'search_query' => $query,
                'start' => $start,
                'max_results' => $maxResults,
            ]);

        if ($response->failed()) {
            throw new RuntimeException('arXiv query gagal: HTTP '.$response->status());
        }

        $xml = simplexml_load_string($response->body());

        if ($xml === false) {
            throw new RuntimeException('arXiv mengembalikan respons yang tidak bisa diurai.');
        }

        $xml->registerXPathNamespace('atom', 'http://www.w3.org/2005/Atom');
        $xml->registerXPathNamespace('arxiv', 'http://arxiv.org/schemas/atom');

        $entries = $xml->xpath('//atom:entry') ?: [];

        return array_map(fn ($entry) => $this->parseEntry($entry), $entries);
    }

    protected function parseEntry(\SimpleXMLElement $entry): array
    {
        $id = (string) $entry->id;
        $arxivId = $this->extractArxivId($id);

        $title = trim((string) $entry->title);
        $title = preg_replace('/\s+/', ' ', $title) ?? $title;

        $summary = trim((string) $entry->summary);
        $summary = preg_replace('/\s+/', ' ', $summary) ?? $summary;

        $published = (string) $entry->published;

        $authors = [];

        foreach ($entry->author as $author) {
            $name = trim((string) $author->name);

            if ($name !== '') {
                $authors[] = $name;
            }
        }

        $url = null;
        $pdfUrl = null;

        foreach ($entry->link as $link) {
            $rel = (string) $link['rel'];
            $href = (string) $link['href'];

            if ($rel === 'alternate' || $rel === '') {
                $url = $href;
            }

            if (str_contains($href, 'arxiv.org/pdf/') && $pdfUrl === null) {
                $pdfUrl = $href;
            }
        }

        return [
            'id' => $arxivId,
            'title' => $title,
            'summary' => $summary,
            'published' => $published,
            'authors' => $authors,
            'url' => $url,
            'pdf_url' => $pdfUrl,
        ];
    }

    protected function extractArxivId(string $id): string
    {
        // http://arxiv.org/abs/2101.12345v1  ->  2101.12345
        $id = trim($id);

        if (preg_match('#/abs/([0-9]+\.[0-9]+)(?:v[0-9]+)?#', $id, $match) === 1) {
            return $match[1];
        }

        if (preg_match('#([0-9]{4}\.[0-9]{4,5})(?:v[0-9]+)?#', $id, $match) === 1) {
            return $match[1];
        }

        return $id;
    }
}
