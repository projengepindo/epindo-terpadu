<?php

namespace App\Services\EngAi\Docs;

use App\Models\EngAiDocument;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use RuntimeException;
use Throwable;

/**
 * Ingesti SOP / manual / datasheet / TDS dari folder lokal.
 *
 * Sifat pipeline:
 *  - idempoten: file yang isinya sama dilewati (hash), file berubah di-index ulang;
 *  - bertahap: boleh mulai dari 1 file, tambah file kapan saja;
 *  - aman saat file gagal dibaca: chunk lama dipertahankan dan file dilaporkan;
 *  - version-aware: metadata revision/document_no dipakai untuk menandai superseded;
 *  - prune: hanya menghapus chunk yang file sumbernya sudah tidak ada.
 */
class DocsIngestor
{
    protected CarbonImmutable $runAt;

    public function __construct(
        protected DocumentTextExtractor $extractor,
        protected DocumentChunker $chunker,
    ) {
        $this->runAt = CarbonImmutable::now();
    }

    /**
     * @param  array<int, string>|null  $only
     * @return array<string, mixed>
     */
    public function ingest(
        ?string $path = null,
        ?array $only = null,
        bool $prune = false,
        bool $dryRun = false,
        bool $force = false,
        int $limit = 0,
    ): array {
        $root = $this->resolveRoot($path);

        $stats = [
            'root' => $root,
            'files' => 0,
            'indexed_files' => 0,
            'unchanged_files' => 0,
            'skipped_files' => 0,
            'failed_files' => 0,
            'chunks' => 0,
            'removed' => 0,
            'superseded' => 0,
            'dry_run' => $dryRun,
            'warnings' => [],
            'errors' => [],
            'details' => [],
        ];

        $manifest = $this->manifest($root);
        $seenPrefixes = [];
        $processed = 0;

        foreach ($this->files($root) as $absolute) {
            $relative = $this->relative($root, $absolute);
            $meta = $this->describe($root, $relative, $manifest);
            $kind = (string) $meta['kind'];

            if ($only !== null && $only !== [] && ! in_array($kind, $only, true)) {
                $stats['skipped_files']++;

                continue;
            }

            if ($limit > 0 && $processed >= $limit) {
                $stats['skipped_files']++;

                continue;
            }

            $processed++;
            $stats['files']++;

            $prefix = 'docs/'.$relative.'#';
            $seenPrefixes[] = $prefix;

            $fileHash = (string) md5_file($absolute);
            $existing = EngAiDocument::query()
                ->where('source_type', 'doc')
                ->where('source_path', 'like', $prefix.'%')
                ->get(['id', 'metadata']);

            if (! $force && $this->isUnchanged($existing, $fileHash)) {
                $stats['unchanged_files']++;
                $stats['details'][] = ['file' => $relative, 'status' => 'unchanged', 'chunks' => $existing->count()];

                continue;
            }

            try {
                $extraction = $this->extractor->extract($absolute);
            } catch (Throwable $e) {
                $stats['failed_files']++;
                $stats['errors'][] = $relative.': '.$e->getMessage();
                $stats['details'][] = ['file' => $relative, 'status' => 'failed', 'chunks' => 0, 'note' => $e->getMessage()];

                continue;
            }

            foreach ($extraction['warnings'] as $warning) {
                $stats['warnings'][] = $relative.': '.$warning;
            }

            $chunks = $this->chunker->chunk($extraction['pages']);

            if ($chunks === []) {
                $stats['failed_files']++;
                $stats['errors'][] = $relative.': tidak ada teks yang bisa diindeks'.($extraction['ocr'] ? ' (OCR kosong)' : '');
                $stats['details'][] = ['file' => $relative, 'status' => 'failed', 'chunks' => 0, 'note' => 'teks kosong'];

                continue;
            }

            if ($dryRun) {
                $stats['indexed_files']++;
                $stats['chunks'] += count($chunks);
                $stats['details'][] = ['file' => $relative, 'status' => 'would-index', 'chunks' => count($chunks)];

                continue;
            }

            $stored = $this->storeFile($absolute, $relative, $prefix, $meta, $fileHash, $extraction, $chunks);

            $stats['indexed_files']++;
            $stats['chunks'] += $stored;
            $stats['details'][] = ['file' => $relative, 'status' => 'indexed', 'chunks' => $stored];
        }

        if (! $dryRun) {
            $stats['superseded'] = $this->markSuperseded();

            if ($prune) {
                $stats['removed'] = $this->prune($seenPrefixes);
            }
        }

        return $stats;
    }

    protected function resolveRoot(?string $path): string
    {
        $root = $path ?: (string) config('eng_ai.docs.path');

        if ($root === '' || ! is_dir($root)) {
            throw new RuntimeException('Folder dokumen tidak ditemukan: '.$root.'. Buat folder tersebut atau isi ENG_AI_DOCS_PATH.');
        }

        return rtrim(str_replace('\\', '/', $root), '/');
    }

    /**
     * @return array<int, string>
     */
    protected function files(string $root): array
    {
        $extensions = array_map('strtolower', (array) config('eng_ai.docs.extensions', []));
        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($root, RecursiveDirectoryIterator::SKIP_DOTS),
            RecursiveIteratorIterator::SELF_FIRST,
        );

        $files = [];

        foreach ($iterator as $file) {
            if (! $file->isFile()) {
                continue;
            }

            $name = $file->getFilename();

            if (str_starts_with($name, '.') || str_starts_with($name, '~$')) {
                continue;
            }

            if (strcasecmp($name, (string) config('eng_ai.docs.manifest', 'manifest.json')) === 0) {
                continue;
            }

            $extension = strtolower($file->getExtension());

            if (! in_array($extension, $extensions, true)) {
                continue;
            }

            $files[] = str_replace('\\', '/', $file->getPathname());
        }

        sort($files);

        return $files;
    }

    protected function relative(string $root, string $absolute): string
    {
        $absolute = str_replace('\\', '/', $absolute);
        $relative = str_starts_with($absolute, $root.'/') ? substr($absolute, strlen($root) + 1) : basename($absolute);

        return ltrim($relative, '/');
    }

    /**
     * @return array<string, mixed>
     */
    protected function describe(string $root, string $relative, array $manifest): array
    {
        $entry = $manifest[$relative] ?? $manifest[basename($relative)] ?? [];
        $basename = pathinfo($relative, PATHINFO_FILENAME);
        $folder = strtolower(strtok($relative, '/') ?: '');

        $kind = strtolower((string) ($entry['kind'] ?? ''));

        if ($kind === '') {
            $kind = array_key_exists($folder, (array) config('eng_ai.docs.credibility', [])) ? $folder : 'other';
        }

        $documentNo = trim((string) ($entry['document_no'] ?? ''));

        if ($documentNo === '' && preg_match('/\b([A-Z]{2,6}(?:[-_.][A-Z0-9]+)+)/', strtoupper($basename), $match) === 1) {
            $documentNo = $match[1];
        }

        $revision = trim((string) ($entry['revision'] ?? ''));

        if ($revision === '' && preg_match('/rev(?:isi)?[\s._-]*([0-9]+)/i', $basename, $match) === 1) {
            $revision = $match[1];
        }

        return [
            'kind' => $kind,
            'title' => trim((string) ($entry['title'] ?? '')) ?: $basename,
            'document_no' => $documentNo,
            'revision' => $revision,
            'revision_sort' => $this->revisionSort($revision),
            'effective_date' => $entry['effective_date'] ?? null,
            'line' => $entry['line'] ?? null,
            'source' => $entry['source'] ?? null,
        ];
    }

    /**
     * @param  Collection<int, EngAiDocument>  $existing
     */
    protected function isUnchanged($existing, string $fileHash): bool
    {
        if ($existing->isEmpty()) {
            return false;
        }

        $signature = $this->chunkerSignature();

        foreach ($existing as $document) {
            $meta = (array) $document->metadata;

            if (($meta['file_hash'] ?? null) !== $fileHash || ($meta['chunker'] ?? null) !== $signature) {
                return false;
            }
        }

        $chunks = (int) (((array) $existing->first()->metadata)['chunks'] ?? 0);

        return $chunks === $existing->count();
    }

    protected function chunkerSignature(): string
    {
        return implode('/', [
            (int) config('eng_ai.docs.chunk_chars', 1000),
            (int) config('eng_ai.docs.chunk_overlap', 150),
            (int) config('eng_ai.docs.min_chunk_chars', 80),
        ]);
    }

    /**
     * @param  array<string, mixed>  $meta
     * @param  array<string, mixed>  $extraction
     * @param  array<int, array{text: string, page: int|null}>  $chunks
     */
    protected function storeFile(string $absolute, string $relative, string $prefix, array $meta, string $fileHash, array $extraction, array $chunks): int
    {
        $credibility = (float) (config('eng_ai.docs.credibility')[$meta['kind']] ?? 0.75);
        $total = count($chunks);
        $stored = 0;

        foreach ($chunks as $index => $chunk) {
            $sourcePath = $prefix.'c'.($index + 1);

            $metadata = [
                'kind' => $meta['kind'],
                'file' => $relative,
                'title' => $meta['title'],
                'document_no' => $meta['document_no'] ?: null,
                'revision' => $meta['revision'] ?: null,
                'revision_sort' => $meta['revision_sort'],
                'effective_date' => $meta['effective_date'],
                'line' => $meta['line'],
                'source' => $meta['source'],
                'page' => $chunk['page'],
                'chunk' => $index + 1,
                'chunks' => $total,
                'file_hash' => $fileHash,
                'content_hash' => md5($chunk['text']),
                'chunker' => $this->chunkerSignature(),
                'extractor' => $extraction['extractor'],
                'ocr' => (bool) $extraction['ocr'],
                'superseded' => false,
                'table' => 'eng-docs',
            ];

            $title = $meta['kind'] === 'other'
                ? $meta['title']
                : strtoupper($meta['kind']).' · '.$meta['title'];

            EngAiDocument::query()->updateOrCreate(
                ['source_path' => $sourcePath],
                [
                    'source_type' => 'doc',
                    'title' => mb_substr($title.($total > 1 ? ' (bagian '.($index + 1).'/'.$total.')' : ''), 0, 255),
                    'content' => $chunk['text'],
                    'metadata' => $metadata,
                    'language' => 'id',
                    'credibility' => $credibility,
                    'indexed_at' => $this->runAt,
                ],
            );

            $stored++;
        }

        // Hapus chunk sisa dari versi file yang lebih panjang.
        EngAiDocument::query()
            ->where('source_type', 'doc')
            ->where('source_path', 'like', $prefix.'%')
            ->where('indexed_at', '<', $this->runAt)
            ->delete();

        return $stored;
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    protected function manifest(string $root): array
    {
        $file = $root.'/'.(string) config('eng_ai.docs.manifest', 'manifest.json');

        if (! is_file($file)) {
            return [];
        }

        $decoded = json_decode((string) file_get_contents($file), true);

        if (! is_array($decoded)) {
            return [];
        }

        $files = $decoded['files'] ?? $decoded;

        return is_array($files) ? $files : [];
    }

    protected function revisionSort(string $revision): float
    {
        if ($revision === '') {
            return -1.0;
        }

        if (preg_match('/([0-9]+(?:[.,][0-9]+)?)/', $revision, $match) === 1) {
            return (float) str_replace(',', '.', $match[1]);
        }

        return 0.0;
    }

    /**
     * Tandai revisi lama sebagai superseded agar tidak dikutip sebagai sumber aktif.
     */
    protected function markSuperseded(): int
    {
        $rows = EngAiDocument::query()
            ->where('source_type', 'doc')
            ->get(['id', 'metadata']);

        $groups = [];

        foreach ($rows as $row) {
            $meta = (array) $row->metadata;
            $documentNo = strtolower(trim((string) ($meta['document_no'] ?? '')));

            if ($documentNo === '') {
                continue;
            }

            $key = strtolower((string) ($meta['kind'] ?? 'other')).'|'.$documentNo;
            $groups[$key][] = ['id' => $row->id, 'meta' => $meta];
        }

        $updated = 0;

        foreach ($groups as $group) {
            if (count($group) < 2) {
                continue;
            }

            usort($group, function ($a, $b) {
                return [$b['meta']['revision_sort'] ?? -1, $b['meta']['effective_date'] ?? '', $b['id']]
                    <=> [$a['meta']['revision_sort'] ?? -1, $a['meta']['effective_date'] ?? '', $a['id']];
            });

            $winner = array_shift($group);

            if (! empty($winner['meta']['superseded'])) {
                $updated += $this->setSuperseded($winner, false);
            }

            foreach ($group as $loser) {
                if (empty($loser['meta']['superseded'])) {
                    $updated += $this->setSuperseded($loser, true);
                }
            }
        }

        return $updated;
    }

    /**
     * @param  array{id: int, meta: array<string, mixed>}  $row
     */
    protected function setSuperseded(array $row, bool $value): int
    {
        $meta = $row['meta'];
        $meta['superseded'] = $value;

        EngAiDocument::query()->whereKey($row['id'])->update(['metadata' => $meta]);

        return 1;
    }

    /**
     * @param  array<int, string>  $seenPrefixes
     */
    protected function prune(array $seenPrefixes): int
    {
        $rows = EngAiDocument::query()
            ->where('source_type', 'doc')
            ->get(['id', 'source_path']);

        $delete = [];

        foreach ($rows as $row) {
            $path = (string) $row->source_path;
            $seen = false;

            foreach ($seenPrefixes as $prefix) {
                if (str_starts_with($path, $prefix)) {
                    $seen = true;
                    break;
                }
            }

            if (! $seen) {
                $delete[] = $row->id;
            }
        }

        if ($delete === []) {
            return 0;
        }

        return EngAiDocument::query()->whereIn('id', $delete)->delete();
    }
}
