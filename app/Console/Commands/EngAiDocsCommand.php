<?php

namespace App\Console\Commands;

use App\Services\EngAi\Docs\DocsIngestor;
use App\Services\EngAi\VectorSync;
use Illuminate\Console\Command;
use Throwable;

class EngAiDocsCommand extends Command
{
    protected $signature = 'eng-ai:docs
        {--path= : Folder dokumen (default ENG_AI_DOCS_PATH / storage/app/eng-docs)}
        {--only= : Filter jenis dokumen, contoh sop,manual,datasheet}
        {--limit=0 : Batasi jumlah file yang diproses}
        {--prune : Hapus chunk yang file sumbernya sudah tidak ada}
        {--dry-run : Tampilkan rencana tanpa menulis ke database}
        {--embed : Sinkronkan hasil ingest ke Chroma memakai embedding Ollama}
        {--force : Paksa ekstraksi dan embed ulang walau belum berubah}';

    protected $description = 'Indeks SOP, manual, datasheet, dan TDS dari folder lokal ke knowledge base Engineering AI Agent';

    public function handle(DocsIngestor $ingestor, VectorSync $vectorSync): int
    {
        $path = $this->option('path') ?: null;
        $only = array_values(array_filter(array_map(
            fn ($value) => strtolower(trim($value)),
            explode(',', (string) $this->option('only')),
        )));

        $this->info('Mengindeks dokumen internal dari '.($path ?: config('eng_ai.docs.path')).'...');

        $started = microtime(true);

        try {
            $stats = $ingestor->ingest(
                path: $path,
                only: $only,
                prune: (bool) $this->option('prune'),
                dryRun: (bool) $this->option('dry-run'),
                force: (bool) $this->option('force'),
                limit: max(0, (int) $this->option('limit')),
            );
        } catch (Throwable $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        $this->table(['Keterangan', 'Jumlah'], [
            ['File ditemukan', $stats['files']],
            ['File diindeks', $stats['indexed_files']],
            ['File tidak berubah (dilewati)', $stats['unchanged_files']],
            ['File difilter / di luar batas', $stats['skipped_files']],
            ['File gagal diekstrak', $stats['failed_files']],
            ['Chunk dokumen', $stats['chunks']],
            ['Revisi lama ditandai superseded', $stats['superseded']],
            ['Chunk dihapus (file hilang)', $stats['removed']],
            ['Mode', $stats['dry_run'] ? 'dry-run (tidak menulis)' : 'tulis'],
        ]);

        $details = array_slice($stats['details'], 0, 30);

        if ($details !== []) {
            $this->table(['File', 'Status', 'Chunk'], array_map(fn ($row) => [
                $row['file'],
                $row['status'],
                $row['chunks'],
            ], $details));

            if (count($stats['details']) > count($details)) {
                $this->line('... '.(count($stats['details']) - count($details)).' file lain tidak ditampilkan.');
            }
        }

        foreach ($stats['warnings'] as $warning) {
            $this->warn('PERINGATAN: '.$warning);
        }

        foreach ($stats['errors'] as $error) {
            $this->error('GAGAL: '.$error);
        }

        $this->info('Selesai dalam '.round(microtime(true) - $started, 2).' detik.');

        if ($this->option('embed')) {
            $this->info('Sinkron ke Chroma memakai model '.config('eng_ai.embedding.model').'...');

            try {
                $vector = $vectorSync->sync((bool) $this->option('force'));
            } catch (Throwable $e) {
                $this->warn('Sinkron vektor dilewati: '.$e->getMessage());
                $this->warn('Dokumen teks tetap tersimpan; retrieval memakai fallback keyword sampai Chroma dan Ollama siap.');

                return self::SUCCESS;
            }

            $this->table(['Vektor', 'Jumlah'], [
                ['Dokumen diperiksa', $vector['documents']],
                ['Di-embed dan di-upsert', $vector['embedded']],
                ['Dilewati (sudah ter-embed)', $vector['skipped']],
            ]);
        }

        return self::SUCCESS;
    }
}
