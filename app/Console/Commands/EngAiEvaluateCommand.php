<?php

namespace App\Console\Commands;

use App\Services\EngAi\EvaluationService;
use Illuminate\Console\Command;

class EngAiEvaluateCommand extends Command
{
    protected $signature = 'eng-ai:evaluate
        {--topK=10 : Jumlah teratas yang dievaluasi (recall@K)}
        {--driver= : Driver retrieval yang diuji (keyword, vector, auto)}
        {--category= : Hanya satu kategori, contoh defect_analysis}
        {--line= : Hanya satu line, contoh PZ6}
        {--compare : Bandingkan semua driver (keyword, vector, auto)}
        {--json : Output dalam format JSON}';

    protected $description = 'Evaluasi kualitas retrieval Engineering AI Agent terhadap golden set';

    public function handle(EvaluationService $evaluation): int
    {
        $topK = max(1, (int) $this->option('topK'));
        $driver = $this->option('driver') ?: null;
        $category = $this->option('category') ?: null;
        $line = $this->option('line') ?: null;

        $options = [
            'topK' => $topK,
            'category' => $category,
            'line' => $line,
        ];

        if ((bool) $this->option('compare')) {
            $result = $evaluation->compareDrivers($options);
            $this->renderComparison($result);

            return self::SUCCESS;
        }

        $options['driver'] = $driver;
        $result = $evaluation->evaluate($options);

        if (! $result['ok']) {
            $this->error($result['message']);

            return self::FAILURE;
        }

        $this->renderSingle($result, $driver);

        return self::SUCCESS;
    }

    protected function renderSingle(array $result, ?string $driver): void
    {
        $summary = $result['summary'];
        $driverLabel = $result['driver'];

        $this->info("Evaluasi golden set — driver: {$driverLabel}, topK: {$result['topK']}");
        $this->line('');

        $this->table(['Metrik', 'Nilai'], [
            ['Total kasus', $summary['total_cases']],
            ['Recall@'.$result['topK'], ($summary['recall_at_k'] * 100).'%'],
            ['Precision@'.$result['topK'], ($summary['precision_at_k'] * 100).'%'],
            ['MRR', $summary['mrr']],
            ['Keyword coverage', ($summary['keyword_coverage'] * 100).'%'],
            ['Recall hits', $summary['recall_hits'].'/'.$summary['total_cases']],
        ]);

        $this->line('');
        $this->info('Detail per kasus (terbaik → terburuk):');

        $rows = [];

        foreach ($result['cases'] as $c) {
            $rows[] = [
                '#'.$c['id'],
                $c['category'],
                $c['expected_line'] ?? '-',
                $c['difficulty'],
                $c['recall_hit'] ? 'HIT' : 'MISS',
                'rank='.$c['first_relevant_rank'] ?? '-',
                'MRR='.$c['mrr'],
                'KW='.($c['keyword_coverage'] * 100).'%',
                Str::limit($c['question'], 60),
            ];
        }

        usort($rows, fn ($a, $b) => strpos($b[4], 'HIT') <=> strpos($a[4], 'HIT'));

        $this->table(['ID', 'Kategori', 'Line', 'Tingkat', 'Hasil', 'Rank', 'MRR', 'KW%', 'Pertanyaan'], $rows);

        $misses = array_filter($result['cases'], fn ($c) => ! $c['recall_hit']);

        if ($misses !== []) {
            $this->line('');
            $this->warn('Kasus yang belum terdeteksi (miss):');

            foreach (array_slice($misses, 0, 10) as $c) {
                $this->line(
                    '  #'.$c['id'].' ['.$c['category'].'] '.Str::limit($c['question'], 100).' | expected='.implode(',', $c['expected_ids'])
                );
            }

            if (count($misses) > 10) {
                $this->line('  ... dan '.(count($misses) - 10).' kasus lain.');
            }
        }
    }

    protected function renderComparison(array $result): void
    {
        $this->info('Perbandingan driver retrieval — topK: '.$result['topK']);
        $this->line('');

        $rows = [];

        foreach ($result['drivers'] as $driver => $data) {
            if (! isset($data['summary'])) {
                continue;
            }

            $s = $data['summary'];
            $rows[] = [
                $driver,
                $s['total_cases'],
                number_format($s['recall_at_k'] * 100, 2).'%',
                number_format($s['precision_at_k'] * 100, 2).'%',
                number_format($s['mrr'], 4),
                number_format($s['keyword_coverage'] * 100, 2).'%',
                $s['recall_hits'].'/'.$s['total_cases'],
            ];
        }

        usort($rows, fn ($a, $b) => (float) str_replace('%', '', $b[2]) <=> (float) str_replace('%', '', $a[2]));

        $this->table(['Driver', 'Kasus', 'Recall@K', 'Precision@K', 'MRR', 'KW%', 'Hits'], $rows);

        $this->line('');
        $this->info('Driver terbaik berdasarkan Recall@'.$result['topK'].': '.$rows[0][0]);
    }
}
