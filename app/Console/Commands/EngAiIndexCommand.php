<?php

namespace App\Console\Commands;

use App\Services\EngAi\InternalIndexer;
use App\Services\EngAi\VectorSync;
use Illuminate\Console\Command;
use Throwable;

class EngAiIndexCommand extends Command
{
    protected $signature = 'eng-ai:index 
        {--months=6 : Jumlah bulan riwayat yang diindeks} 
        {--line= : Batasi ke satu line, contoh PZ6} 
        {--prune : Hapus dokumen yang sudah tidak ada di sumber data} 
        {--embed : Sinkronkan dokumen ke Chroma memakai embedding Ollama} 
        {--force : Paksa embed ulang walau dokumen sudah pernah di-embed}';

    protected $description = 'Indeks data internal QCPC, loading, dan laporan harian ke knowledge base Engineering AI Agent';

    public function handle(InternalIndexer $indexer, VectorSync $vectorSync): int
    {
        $months = max(1, (int) $this->option('months'));
        $line = $this->option('line') ?: null;
        $prune = (bool) $this->option('prune');

        $this->info('Mengindeks data internal EAA: '.$months.' bulan, '.($line ? 'line '.$line : 'semua line').'.');

        $started = microtime(true);
        $stats = $indexer->indexAll($line, $months, $prune);
        $elapsed = round(microtime(true) - $started, 2);

        $this->table(['Sumber', 'Dokumen'], [
            ['QCPC (master_line_metrics)', $stats['qcpc']],
            ['Loading (loading_shifts)', $stats['loading']],
            ['Laporan harian', $stats['daily']],
            ['Dihapus saat prune', $stats['pruned'] ?? 0],
            ['Total dokumen', $stats['total_documents']],
        ]);

        $this->info('Selesai dalam '.$elapsed.' detik.');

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
