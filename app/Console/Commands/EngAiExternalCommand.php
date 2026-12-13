<?php

namespace App\Console\Commands;

use App\Services\EngAi\External\ExternalIngestor;
use App\Services\EngAi\VectorSync;
use Illuminate\Console\Command;
use Throwable;

class EngAiExternalCommand extends Command
{
    protected $signature = 'eng-ai:external
        {--dry-run : Tampilkan rencana pengambilan tanpa menyimpan ke database}
        {--embed : Sinkronkan hasil ke Chroma memakai embedding Ollama}
        {--force : Paksa fetch dan embed ulang walau sumber belum berubah}';

    protected $description = 'Ambil pengetahuan open-access eksternal (arXiv, Europe PMC, forum, TDS vendor) ke knowledge base Engineering AI Agent';

    public function handle(ExternalIngestor $ingestor, VectorSync $vectorSync): int
    {
        $config = config('eng_ai.external');

        $this->info('Mengambil pengetahuan eksternal open-access...');

        if (! (bool) ($config['enabled'] ?? false)) {
            $this->warn('Pengambilan eksternal dinonaktifkan. Isi ENG_AI_EXTERNAL_ENABLED=true di .env untuk mengaktifkan.');

            return self::SUCCESS;
        }

        $started = microtime(true);

        try {
            $stats = $ingestor->ingest($config);
        } catch (Throwable $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        $this->table(['Sumber', 'Rekor', 'Chunk'], array_map(fn ($kind, $data) => [
            $kind,
            $data['records'],
            $data['chunks'],
        ], array_keys($stats['sources']), $stats['sources']));

        $this->line('Total rekor: '.$stats['total_records']);
        $this->line('Total chunk: '.$stats['total_chunks']);
        $this->line('Waktu: '.round(microtime(true) - $started, 2).' detik.');

        if ($stats['warnings'] !== []) {
            $this->line('');
            $this->warn('Peringatan:');

            foreach ($stats['warnings'] as $warning) {
                $this->line('  - '.$warning);
            }
        }

        if ($stats['errors'] !== []) {
            $this->line('');
            $this->error('Gagal:');

            foreach ($stats['errors'] as $error) {
                $this->line('  - '.$error);
            }
        }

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
