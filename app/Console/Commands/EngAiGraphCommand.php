<?php

namespace App\Console\Commands;

use App\Services\EngAi\Graph\Neo4jClient;
use App\Services\EngAi\Graph\OntologyBuilder;
use Illuminate\Console\Command;

class EngAiGraphCommand extends Command
{
    protected $signature = 'eng-ai:graph
        {--clear : Hapus seluruh data ontologi sebelum membangun ulang}
        {--core-only : Bangun hanya domain inti (proses, parameter, defek, penyebab, solusi)}
        {--no-internal : Jangan membaca data produksi internal}
        {--no-external : Jangan membaca dokumen eksternal}';

    protected $description = 'Bangun ontologi proses metal finishing di Neo4j untuk Engineering AI Agent';

    public function handle(Neo4jClient $neo4j, OntologyBuilder $builder): int
    {
        if (! $neo4j->isAvailable()) {
            $this->error('Neo4j tidak dapat dihubungi. Jalankan docker compose -f docker-compose.eng-ai.yml up -d neo4j.');

            return self::FAILURE;
        }

        $this->info('Membangun ontologi proses metal finishing di Neo4j...');

        if ((bool) $this->option('clear')) {
            $this->warn('Menghapus seluruh data ontologi lama...');
            $builder->build(true);
        }

        $stats = $builder->build(clearFirst: (bool) $this->option('clear'));

        if (! $stats['ok']) {
            $this->error($stats['message'] ?? 'Ontologi gagal dibangun.');

            foreach ((array) ($stats['errors'] ?? []) as $error) {
                $this->warn('  - '.$error);
            }

            return self::FAILURE;
        }

        $this->table(['Entitas', 'Jumlah'], [
            ['Proses', $stats['processes']],
            ['Parameter', $stats['parameters']],
            ['Defek', $stats['defects']],
            ['Penyebab', $stats['causes']],
            ['Solusi', $stats['solutions']],
            ['Bukti (Evidence)', $stats['evidence']],
        ]);

        if ((array) ($stats['errors'] ?? []) !== []) {
            $this->line('');
            $this->warn('Beberapa entitas gagal:');

            foreach ($stats['errors'] as $error) {
                $this->line('  - '.$error);
            }
        }

        $this->info('Ontologi Neo4j berhasil dibangun.');

        return self::SUCCESS;
    }
}
