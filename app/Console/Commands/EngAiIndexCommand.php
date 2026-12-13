<?php

namespace App\Console\Commands;

use App\Services\EngAi\InternalIndexer;
use Illuminate\Console\Command;

class EngAiIndexCommand extends Command
{
    protected $signature = 'eng-ai:index 
        {--months=6 : Jumlah bulan riwayat yang diindeks} 
        {--line= : Batasi ke satu line, contoh PZ6} 
        {--prune : Hapus dokumen yang sudah tidak ada di sumber data}';

    protected $description = 'Indeks data internal QCPC, loading, dan laporan harian ke knowledge base Engineering AI Agent';

    public function handle(InternalIndexer $indexer): int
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

        return self::SUCCESS;
    }
}
