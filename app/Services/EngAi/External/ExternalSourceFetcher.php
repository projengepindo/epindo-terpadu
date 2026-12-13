<?php

namespace App\Services\EngAi\External;

use App\Services\EngAi\Docs\DocumentTextExtractor;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Pengambil generik untuk forum dan vendor TDS (Technical Data Sheet).
 *
 * - Forum: mengambil halaman web, mengekstrak teks utama (judul + isi posting).
 * - TDS: mengunduh PDF dari URL vendor, mengekstrak teks lewat DocumentTextExtractor.
 *
 * Fetcher ini sengaja tidak merayapi (crawl) secara otomatis: hanya URL yang
 * secara eksplisit diizinkan di konfigurasi yang diproses, menghormati kebijakan
 * open-access dan menghindari beban berlebihan pada server pihak ketiga.
 */
class ExternalSourceFetcher
{
    protected int $timeout = 30;

    public function __construct(
        protected DocumentTextExtractor $extractor,
        int $timeout = 30,
    ) {
        $this->timeout = $timeout;
    }

    /**
     * @return array{title: string, content: string, source_type: string, fetched_at: string, error: string|null}
     */
    public function fetchForum(string $url): array
    {
        try {
            $response = Http::timeout($this->timeout)
                ->acceptHtml()
                ->withUserAgent('EPINDO-EAA/1.0 (engineering knowledge ingestion; contact: admin)')
                ->get($url);

            if ($response->failed()) {
                return $this->emptyResult('forum', 'HTTP '.$response->status());
            }

            $html = (string) $response->body();

            $title = $this->extractTitle($html);
            $content = $this->extractMainText($html);

            if (mb_strlen(trim($content)) === 0) {
                return $this->emptyResult('forum', 'Tidak ada teks yang diekstrak dari halaman.');
            }

            return [
                'title' => $title ?: basename(parse_url($url, PHP_URL_PATH) ?: $url),
                'content' => $content,
                'source_type' => 'forum',
                'fetched_at' => now()->toIso8601String(),
                'error' => null,
            ];
        } catch (Throwable $e) {
            return $this->emptyResult('forum', $e->getMessage());
        }
    }

    /**
     * @return array{title: string, content: string, source_type: string, fetched_at: string, error: string|null}
     */
    public function fetchTds(string $url): array
    {
        try {
            $response = Http::timeout($this->timeout)
                ->accept('application/pdf')
                ->withUserAgent('EPINDO-EAA/1.0 (engineering knowledge ingestion; contact: admin)')
                ->get($url);

            if ($response->failed()) {
                return $this->emptyResult('tds', 'HTTP '.$response->status());
            }

            $contentType = (string) $response->header('content-type');

            if (! str_contains($contentType, 'pdf') && ! str_ends_with(parse_url($url, PHP_URL_PATH) ?? '', '.pdf')) {
                return $this->emptyResult('tds', 'Bukan file PDF (Content-Type: '.$contentType.').');
            }

            $temp = tempnam(sys_get_temp_dir(), 'eng-ai-tds-').'.pdf';

            try {
                file_put_contents($temp, $response->body());

                $extraction = $this->extractor->extract($temp);

                $text = '';

                foreach ($extraction['pages'] as $page) {
                    $text .= $page['text']."\n\n";
                }

                $text = trim($text);

                if ($text === '') {
                    return $this->emptyResult('tds', 'PDF TDS tidak mengandung teks yang dapat diekstrak.');
                }

                return [
                    'title' => $this->guessTitleFromUrl($url),
                    'content' => $text,
                    'source_type' => 'tds',
                    'fetched_at' => now()->toIso8601String(),
                    'error' => null,
                ];
            } finally {
                @unlink($temp);
            }
        } catch (Throwable $e) {
            return $this->emptyResult('tds', $e->getMessage());
        }
    }

    protected function emptyResult(string $sourceType, string $error): array
    {
        return [
            'title' => '',
            'content' => '',
            'source_type' => $sourceType,
            'fetched_at' => now()->toIso8601String(),
            'error' => $error,
        ];
    }

    protected function extractTitle(string $html): string
    {
        if (preg_match('/<title[^>]*>(.*?)<\/title>/is', $html, $match) === 1) {
            return trim(strip_tags($match[1]));
        }

        return '';
    }

    /**
     * Ekstraksi teks utama halaman forum dengan heuristik sederhana.
     *
     * Menghapus skrip, gaya, navigasi, dan blok umum yang bukan konten posting.
     * Hasilnya bukan sempurna tetapi cukup untuk indeks pengetahuan engineering.
     */
    protected function extractMainText(string $html): string
    {
        $html = preg_replace('/<(script|style|noscript)[^>]*>.*?<\/\1>/is', '', $html) ?? $html;
        $html = preg_replace('/<(nav|header|footer|aside|menu|sidebar)[^>]*>.*?<\/\1>/is', '', $html) ?? $html;

        // Ambil isi <article> jika ada, jika tidak gunakan <body>.
        if (preg_match('/<article[^>]*>(.*?)<\/article>/is', $html, $match) === 1) {
            $body = $match[1];
        } elseif (preg_match('/<body[^>]*>(.*?)<\/body>/is', $html, $match) === 1) {
            $body = $match[1];
        } else {
            $body = $html;
        }

        $text = strip_tags($body, '<p><br><h1><h2><h3><h4><li>');
        $text = preg_replace('/<br\s*\/?>/i', "\n", $text) ?? $text;
        $text = preg_replace('/<\/p><\/li>/i', "</p>\n</li>", $text) ?? $text;
        $text = preg_replace('/<\/h[1-4]>/i', "</h>\n", $text) ?? $text;
        $text = preg_replace('/<\/li>/i', "</li>\n", $text) ?? $text;
        $text = strip_tags($text);
        $text = html_entity_decode($text, ENT_QUOTES | ENT_XML1, 'UTF-8');
        $text = preg_replace('/[ \t]+/', ' ', $text) ?? $text;
        $text = preg_replace("/\n\s*\n+/", "\n\n", $text) ?? $text;

        return trim($text);
    }

    protected function guessTitleFromUrl(string $url): string
    {
        $path = parse_url($url, PHP_URL_PATH) ?? '';
        $segments = array_filter(explode('/', $path));
        $last = end($segments) ?: false;

        if ($last === false || $last === '' || $last === 'index.pdf') {
            array_pop($segments);
            $last = end($segments) ?: 'vendor-tds';
        }

        return str_replace(['-', '_'], ' ', ucfirst($last));
    }
}
