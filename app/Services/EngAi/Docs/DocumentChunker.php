<?php

namespace App\Services\EngAi\Docs;

/**
 * Memecah teks dokumen (per halaman) menjadi chunk yang siap di-embed.
 *
 * - Blok dipisahkan baris kosong agar tabel/daftar tetap utuh bila pendek.
 * - Chunk panjang dipotong per kalimat/kata, bukan di tengah potongan biner.
 * - Overlap kecil menjaga konteks antar chunk tidak hilang.
 */
class DocumentChunker
{
    /**
     * @param  array<int, array{number: int|null, text: string}>  $pages
     * @return array<int, array{text: string, page: int|null}>
     */
    public function chunk(array $pages, ?int $target = null, ?int $overlap = null): array
    {
        $target = max(200, $target ?? (int) config('eng_ai.docs.chunk_chars', 1000));
        $overlap = max(0, min($overlap ?? (int) config('eng_ai.docs.chunk_overlap', 150), (int) floor($target / 3)));
        $minChars = max(20, (int) config('eng_ai.docs.min_chunk_chars', 80));

        $blocks = [];

        foreach ($pages as $page) {
            $pageNumber = $page['number'] ?? null;

            foreach ($this->blocks($page['text'] ?? '') as $block) {
                $blocks[] = ['text' => $block, 'page' => $pageNumber];
            }
        }

        $chunks = [];
        $buffer = '';
        $bufferPage = null;

        $push = function () use (&$buffer, &$bufferPage, &$chunks, $minChars) {
            $text = trim($buffer);

            if ($text !== '' && mb_strlen($text) >= $minChars) {
                $chunks[] = ['text' => $text, 'page' => $bufferPage];
            }

            $buffer = '';
        };

        foreach ($blocks as $block) {
            $text = $block['text'];
            $page = $block['page'];

            if ($buffer === '') {
                $bufferPage = $page;
            }

            if (mb_strlen($buffer) + mb_strlen($text) + 1 <= $target) {
                $buffer .= ($buffer === '' ? '' : "\n").$text;

                continue;
            }

            if ($buffer !== '') {
                $tail = $overlap > 0 ? trim(mb_substr($buffer, -$overlap)) : '';
                $push();

                if ($tail !== '') {
                    $buffer = $tail;
                    $bufferPage = $page;
                }
            }

            while (mb_strlen($text) > $target) {
                $slice = mb_substr($text, 0, $target);
                $cut = mb_strrpos($slice, '. ');

                if ($cut === false || $cut < (int) ($target * 0.4)) {
                    $cut = mb_strrpos($slice, ' ');
                }

                if ($cut === false || $cut < (int) ($target * 0.4)) {
                    $cut = $target;
                }

                $buffer = mb_substr($text, 0, $cut + 1);
                $bufferPage = $page;
                $push();

                $text = ltrim(mb_substr($text, $cut + 1));
            }

            $buffer = ($buffer === '' ? '' : $buffer."\n").$text;
            $bufferPage = $page;
        }

        $push();

        // Buang chunk duplikat (mis. akibat overlap blok yang sama).
        $seen = [];
        $unique = [];

        foreach ($chunks as $chunk) {
            $hash = md5($chunk['text']);

            if (isset($seen[$hash])) {
                continue;
            }

            $seen[$hash] = true;
            $unique[] = $chunk;
        }

        return $unique;
    }

    /**
     * @return array<int, string>
     */
    protected function blocks(string $text): array
    {
        $text = str_replace(["\r\n", "\r"], "\n", $text);
        $text = preg_replace('/[ \t]+\n/', "\n", $text) ?? $text;
        $text = preg_replace('/\n{3,}/', "\n\n", $text) ?? $text;

        $parts = preg_split('/\n{2,}/', trim($text)) ?: [];
        $blocks = [];

        foreach ($parts as $part) {
            $part = trim($part);

            if ($part !== '') {
                $blocks[] = $part;
            }
        }

        return $blocks;
    }
}
