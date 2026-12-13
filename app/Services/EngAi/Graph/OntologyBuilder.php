<?php

namespace App\Services\EngAi\Graph;

use App\Models\EngAiDocument;
use App\Models\MasterLineMetric;
use Carbon\CarbonImmutable;
use Throwable;

/**
 * Membangun ontologi proses metal finishing di Neo4j.
 *
 * Skema simpul:
 *  - (:Process {name, category, description})     — proses produksi (Zinc Plating, Nickel, Chromating, dst)
 *  - (:Parameter {name, unit, std_min, std_max})   — parameter proses (pH, Suhu, Arus, Konsentrasi)
 *  - (:Defect {name, category, description})       — defek (White Rust, Burnt, Adhesi Lemah, dst)
 *  - (:Cause {name, description})                  — penyebab akar (pH Terlalu Rendah, Kontaminasi, dst)
 *  - (:Solution {name, description, verification}) — tindakan perbaikan dan verifikasi
 *  - (:Chemical {name, supplier})                  — kimia bak
 *  - (:Line {code, name})                          — line produksi
 *  - (:Evidence {source_type, source_path, title}) — bukti dokumen internal/eksternal
 *
 * Skema relasi:
 *  - (:Process)-[:HAS_PARAMETER]->(:Parameter)
 *  - (:Process)-[:USES_CHEMICAL]->(:Chemical)
 *  - (:Line)-[:RUNS_PROCESS]->(:Process)
 *  - (:Parameter)-[:CAUSES_DEFECT {condition}]->(:Defect)
 *  - (:Defect)-[:HAS_CAUSE]->(:Cause)
 *  - (:Defect)-[:HAS_SOLUTION]->(:Solution)
 *  - (:Defect)-[:EVIDENCED_BY]->(:Evidence)
 *  - (:Parameter)-[:EVIDENCED_BY]->(:Evidence)
 */
class OntologyBuilder
{
    protected CarbonImmutable $runAt;

    public function __construct(protected Neo4jClient $neo4j)
    {
        $this->runAt = CarbonImmutable::now();
    }

    /**
     * Bangun ulang ontologi dari sumber internal dan eksternal.
     *
     * @return array<string, mixed>
     */
    public function build(bool $clearFirst = false): array
    {
        if (! $this->neo4j->isAvailable()) {
            return [
                'ok' => false,
                'message' => 'Neo4j tidak tersedia. Ontologi tidak dibangun.',
                'processes' => 0,
                'parameters' => 0,
                'defects' => 0,
                'causes' => 0,
                'solutions' => 0,
                'relationships' => 0,
                'evidence' => 0,
            ];
        }

        if ($clearFirst) {
            $this->clear();
        }

        $stats = [
            'ok' => true,
            'processes' => 0,
            'parameters' => 0,
            'defects' => 0,
            'causes' => 0,
            'solutions' => 0,
            'relationships' => 0,
            'evidence' => 0,
            'errors' => [],
        ];

        try {
            $this->ensureConstraints();

            // 1. Simpul inti dari domain metal finishing (knowledge statis).
            $core = $this->buildCoreDomain();
            $stats = array_merge($stats, $core);

            // 2. Hubungkan data produksi internal (QCPC, loading, laporan harian).
            $internal = $this->buildFromInternalData();
            $stats = array_merge($stats, $internal);

            // 3. Hubungkan dokumen eksternal sebagai bukti.
            $external = $this->buildFromExternalDocuments();
            $stats = array_merge($stats, $external);
        } catch (Throwable $e) {
            $stats['ok'] = false;
            $stats['errors'][] = $e->getMessage();
            Log::warning('EngAi OntologyBuilder gagal: '.$e->getMessage());
        }

        return $stats;
    }

    protected function ensureConstraints(): void
    {
        $this->neo4j->run('CREATE CONSTRAINT process_name IF NOT EXISTS FOR (p:Process) REQUIRE p.name IS UNIQUE');
        $this->neo4j->run('CREATE CONSTRAINT parameter_name IF NOT EXISTS FOR (p:Parameter) REQUIRE p.name IS UNIQUE');
        $this->neo4j->run('CREATE CONSTRAINT defect_name IF NOT EXISTS FOR (d:Defect) REQUIRE d.name IS UNIQUE');
        $this->neo4j->run('CREATE CONSTRAINT cause_name IF NOT EXISTS FOR (c:Cause) REQUIRE c.name IS UNIQUE');
        $this->neo4j->run('CREATE CONSTRAINT solution_name IF NOT EXISTS FOR (s:Solution) REQUIRE s.name IS UNIQUE');
        $this->neo4j->run('CREATE CONSTRAINT chemical_name IF NOT EXISTS FOR (c:Chemical) REQUIRE c.name IS UNIQUE');
        $this->neo4j->run('CREATE CONSTRAINT line_code IF NOT EXISTS FOR (l:Line) REQUIRE l.code IS UNIQUE');
        $this->neo4j->run('CREATE CONSTRAINT evidence_path IF NOT EXISTS FOR (e:Evidence) REQUIRE e.source_path IS UNIQUE');
    }

    protected function clear(): void
    {
        $this->neo4j->run('MATCH (n) DETACH DELETE n');
    }

    /**
     * @return array<string, mixed>
     */
    protected function buildCoreDomain(): array
    {
        $stats = ['processes' => 0, 'parameters' => 0, 'defects' => 0, 'causes' => 0, 'solutions' => 0];

        // Proses utama yang ditemukan di data EPINDO (dari master_line_metrics & loading_shifts).
        $processes = [
            ['name' => 'Zinc Plating', 'category' => 'Electroplating', 'description' => 'Pelapisan seng sebagai proteksi karat logam.'],
            ['name' => 'Nickel Plating', 'category' => 'Electroplating', 'description' => 'Pelapisan nikel untuk dekorasi dan korosi.'],
            ['name' => 'Chromating', 'category' => 'Conversion Coating', 'description' => 'Lapisan konversi kromat untuk pelapis logam.'],
            ['name' => 'Phosphating', 'category' => 'Conversion Coating', 'description' => 'Lapisan konversi fosfat sebagai dasar cat.'],
            ['name' => 'Copper Plating', 'category' => 'Electroplating', 'description' => 'Pelapisan tembaga sebagai lapisan dasar.'],
            ['name' => 'Gold Plating', 'category' => 'Electroplating', 'description' => 'Pelapisan emas untuk kontak listrik.'],
            ['name' => 'Loading/Unloading', 'category' => 'Material Handling', 'description' => 'Pemuatan dan pembongkahan barang ke bak pelapisan.'],
        ];

        foreach ($processes as $proc) {
            try {
                $this->neo4j->run(
                    'MERGE (p:Process {name: $name})
                     SET p.category = $category, p.description = $description, p.updated_at = $updated_at',
                    [
                        'name' => $proc['name'],
                        'category' => $proc['category'],
                        'description' => $proc['description'],
                        'updated_at' => $this->runAt->toIso8601String(),
                    ]
                );
                $stats['processes']++;
            } catch (Throwable $e) {
                $stats['errors'][] = 'Process '.$proc['name'].': '.$e->getMessage();
            }
        }

        // Parameter standar per proses (dari data QCPC internal).
        $parameters = [
            ['process' => 'Zinc Plating', 'name' => 'pH', 'unit' => '-', 'std_min' => 5.0, 'std_max' => 6.0],
            ['process' => 'Zinc Plating', 'name' => 'Suhu', 'unit' => '°C', 'std_min' => 22, 'std_max' => 28],
            ['process' => 'Zinc Plating', 'name' => 'Densitas Arus', 'unit' => 'A/dm²', 'std_min' => 2, 'std_max' => 4],
            ['process' => 'Nickel Plating', 'name' => 'pH', 'unit' => '-', 'std_min' => 3.5, 'std_max' => 4.5],
            ['process' => 'Nickel Plating', 'name' => 'Suhu', 'unit' => '°C', 'std_min' => 50, 'std_max' => 60],
            ['process' => 'Nickel Plating', 'name' => 'Densitas Arus', 'unit' => 'A/dm²', 'std_min' => 3, 'std_max' => 5],
            ['process' => 'Chromating', 'name' => 'pH', 'unit' => '-', 'std_min' => 1.5, 'std_max' => 2.5],
            ['process' => 'Chromating', 'name' => 'Suhu', 'unit' => '°C', 'std_min' => 50, 'std_max' => 55],
            ['process' => 'Chromating', 'name' => 'Konsentrasi Asam Kromat', 'unit' => 'g/L', 'std_min' => 20, 'std_max' => 25],
        ];

        foreach ($parameters as $param) {
            try {
                $this->neo4j->run(
                    'MERGE (p:Process {name: $process})
                     MERGE (pr:Parameter {name: $name})
                     SET pr.unit = $unit, pr.std_min = $std_min, pr.std_max = $std_max, pr.updated_at = $updated_at
                     MERGE (p)-[:HAS_PARAMETER]->(pr)',
                    [
                        'process' => $param['process'],
                        'name' => $param['name'],
                        'unit' => $param['unit'],
                        'std_min' => (float) $param['std_min'],
                        'std_max' => (float) $param['std_max'],
                        'updated_at' => $this->runAt->toIso8601String(),
                    ]
                );
                $stats['parameters']++;
            } catch (Throwable $e) {
                $stats['errors'][] = 'Parameter '.$param['name'].'@'.$param['process'].': '.$e->getMessage();
            }
        }

        // Defek, penyebab, dan solusi umum dalam metal finishing.
        $defects = [
            ['name' => 'White Rust', 'category' => 'Korosi', 'description' => 'Korosi putih pada lapisan seng akibat kelembaban dan ventilasi buruk.'],
            ['name' => 'Burnt', 'category' => 'Kualitas Lapisan', 'description' => 'Lapisan terlihat gosong/hitam akibat arus terlalu tinggi.'],
            ['name' => 'Poor Adhesion', 'category' => 'Pengelupasan', 'description' => 'Lapisan tidak menempel kuat pada substrat.'],
            ['name' => 'Blistering', 'category' => 'Kualitas Lapisan', 'description' => 'Gelembung pada lapisan akibat gas terperangkap.'],
            ['name' => 'Rough Deposit', 'category' => 'Kualitas Lapisan', 'description' => 'Permukaan lapisan kasar tidak halus.'],
            ['name' => 'Discoloration', 'category' => 'Penampilan', 'description' => 'Warna lapisan tidak konsisten.'],
        ];

        $defectCauses = [
            'White Rust' => ['Kelembaban tinggi saat penyimpanan', 'Ventilasi buruk setelah pelapisan', 'Pengeringan tidak sempurna'],
            'Burnt' => ['Densitas arus terlalu tinggi', 'Suhu elektrolit terlalu rendah', 'Pencampuran elektrolit tidak merata'],
            'Poor Adhesion' => ['Pembersihan permukaan tidak sempurna', 'Aktivasi tidak mencukupi', 'Kontaminasi substrat'],
            'Blistering' => ['Gas terperangkap dalam lapisan', 'Suhu terlalu tinggi', 'Kemurnian elektrolit rendah'],
            'Rough Deposit' => ['Densitas arus tidak stabil', 'Kontaminasi partikel', 'Agitasi tidak mencukupi'],
            'Discoloration' => ['Kontaminasi kimia', 'Suhu bervariasi', 'Waktu pelapisan tidak konsisten'],
        ];

        $defectSolutions = [
            'White Rust' => ['Keringkan barang segera setelah pelapisan', 'Simpan dalam ruang dengan kelembaban terkontrol', 'Gunakan inhibitor korasi'],
            'Burnt' => ['Turunkan densitas arus', 'Naikkan suhu elektrolit ke standar', 'Perbaiki agitasi/pencampuran'],
            'Poor Adhesion' => ['Tingkatkan pencarian dan degreasing', 'Periksa aktivasi permukaan', 'Hindari kontaminasi setelah pembersihan'],
            'Blistering' => ['Perbaiki agitasi elektrolit', 'Turunkan suhu operasi', 'Filter elektrolit dari kotoran'],
            'Rough Deposit' => ['Stabilkan densitas arus', 'Filter partikel elektrolit', 'Tingkatkan agitasi'],
            'Discoloration' => ['Ganti/Filter elektrolit kontaminasi', 'Stabilkan suhu bak', 'Standardisasi waktu pelapisan'],
        ];

        foreach ($defects as $defect) {
            try {
                $this->neo4j->run(
                    'MERGE (d:Defect {name: $name})
                     SET d.category = $category, d.description = $description, d.updated_at = $updated_at',
                    [
                        'name' => $defect['name'],
                        'category' => $defect['category'],
                        'description' => $defect['description'],
                        'updated_at' => $this->runAt->toIso8601String(),
                    ]
                );
                $stats['defects']++;

                $causes = $defectCauses[$defect['name']] ?? [];
                foreach ($causes as $causeName) {
                    try {
                        $this->neo4j->run(
                            'MERGE (d:Defect {name: $defectName})
                             MERGE (c:Cause {name: $causeName})
                             SET c.description = $causeDesc, c.updated_at = $updated_at
                             MERGE (d)-[:HAS_CAUSE]->(c)',
                            [
                                'defectName' => $defect['name'],
                                'causeName' => $causeName,
                                'causeDesc' => 'Penyebab teridentifikasi dari data produksi dan referensi.',
                                'updated_at' => $this->runAt->toIso8601String(),
                            ]
                        );
                        $stats['causes']++;
                    } catch (Throwable $e) {
                        $stats['errors'][] = 'Cause '.$causeName.' for '.$defect['name'].': '.$e->getMessage();
                    }
                }

                $solutions = $defectSolutions[$defect['name']] ?? [];
                foreach ($solutions as $solutionName) {
                    try {
                        $this->neo4j->run(
                            'MERGE (d:Defect {name: $defectName})
                             MERGE (s:Solution {name: $solutionName})
                             SET s.description = $solutionDesc, s.verification = $verif, s.updated_at = $updated_at
                             MERGE (d)-[:HAS_SOLUTION]->(s)',
                            [
                                'defectName' => $defect['name'],
                                'solutionName' => $solutionName,
                                'solutionDesc' => 'Tindakan perbaikan standar.',
                                'verif' => 'Verifikasi melalui pemeriksaan QCPC setelah perbaikan.',
                                'updated_at' => $this->runAt->toIso8601String(),
                            ]
                        );
                        $stats['solutions']++;
                    } catch (Throwable $e) {
                        $stats['errors'][] = 'Solution '.$solutionName.' for '.$defect['name'].': '.$e->getMessage();
                    }
                }
            } catch (Throwable $e) {
                $stats['errors'][] = 'Defect '.$defect['name'].': '.$e->getMessage();
            }
        }

        return $stats;
    }

    /**
     * Hubungkan data produksi internal (QCPC, loading, laporan harian) ke ontologi.
     *
     * @return array<string, mixed>
     */
    protected function buildFromInternalData(): array
    {
        $stats = ['relationships' => 0, 'evidence' => 0];
        $lines = ['PZ6', 'PZIR', 'PN1', 'PBR', 'PHC', 'PEN'];

        // Line nodes.
        foreach ($lines as $line) {
            try {
                $this->neo4j->run(
                    'MERGE (l:Line {code: $code})
                     SET l.name = $name, l.updated_at = $updated_at',
                    [
                        'code' => $line,
                        'name' => 'Line '.$line,
                        'updated_at' => $this->runAt->toIso8601String(),
                    ]
                );
            } catch (Throwable $e) {
                $stats['errors'][] = 'Line '.$line.': '.$e->getMessage();
            }
        }

        // QCPC violations dari master_line_metrics → Defect + Parameter-Causes-Defect + Evidence.
        $metrics = MasterLineMetric::query()->get(['id', 'year', 'month', 'line', 'qcpc_top_violations', 'qcpc_overall_pct']);

        foreach ($metrics as $metric) {
            $line = $metric->line;
            $period = sprintf('%04d-%02d', $metric->year, $metric->month);
            $violations = $metric->qcpc_top_violations;

            if (is_string($violations)) {
                $violations = json_decode($violations, true);
            }

            if (! is_array($violations) || $violations === []) {
                continue;
            }

            $evidencePath = 'qcpc:'.$period.':'.$line;
            $evidenceTitle = 'QCPC '.$line.' '.$period;

            try {
                $this->neo4j->run(
                    'MERGE (l:Line {code: $line})
                     MERGE (e:Evidence {source_path: $path})
                     SET e.source_type = \'qcpc\', e.title = $title, e.period = $period, e.updated_at = $updated_at
                     MERGE (l)-[:HAS_EVIDENCE]->(e)',
                    [
                        'line' => $line,
                        'path' => $evidencePath,
                        'title' => $evidenceTitle,
                        'period' => $period,
                        'updated_at' => $this->runAt->toIso8601String(),
                    ]
                );
                $stats['evidence']++;
            } catch (Throwable $e) {
                $stats['errors'][] = 'Evidence '.$evidencePath.': '.$e->getMessage();
            }

            foreach ($violations as $violation) {
                if (! is_array($violation)) {
                    continue;
                }

                $defectName = $violation['category'] ?? $violation['parameter'] ?? 'Defek Tidak Diketahui';
                $process = $violation['process'] ?? 'Zinc Plating';
                $parameter = $violation['parameter'] ?? null;
                $standard = $violation['standard'] ?? null;
                $actual = $violation['actual'] ?? null;
                $oos = $violation['oos'] ?? null;
                $impact = $violation['impact'] ?? null;

                // Defek node.
                try {
                    $this->neo4j->run(
                        'MERGE (d:Defect {name: $name})
                         SET d.category = $category, d.description = $desc, d.updated_at = $updated_at
                         MERGE (l:Line {code: $line})
                         MERGE (e:Evidence {source_path: $path})
                         MERGE (d)-[:EVIDENCED_BY]->(e)
                         MERGE (l)-[:HAS_DEFECT]->(d)',
                        [
                            'name' => $defectName,
                            'category' => 'Internal QCPC',
                            'desc' => 'Defek terdeteksi dari pemeriksaan QCPC '.$line.' '.$period.'. Dampak: '.($impact ?? '-'),
                            'line' => $line,
                            'path' => $evidencePath,
                            'updated_at' => $this->runAt->toIso8601String(),
                        ]
                    );
                    $stats['defects']++;
                } catch (Throwable $e) {
                    $stats['errors'][] = 'Internal Defect '.$defectName.': '.$e->getMessage();
                }

                // Parameter → Defect (jika parameter dikenal).
                if ($parameter !== null && $parameter !== '-') {
                    try {
                        $this->neo4j->run(
                            'MERGE (pr:Parameter {name: $param})
                             MERGE (d:Defect {name: $defect})
                             MERGE (pr)-[r:CAUSES_DEFECT]->(d)
                             SET r.condition = $condition, r.actual = $actual, r.standard = $standard, r.oos = $oos, r.updated_at = $updated_at',
                            [
                                'param' => $parameter,
                                'defect' => $defectName,
                                'condition' => 'out_of_spec',
                                'actual' => $actual,
                                'standard' => $standard,
                                'oos' => $oos,
                                'updated_at' => $this->runAt->toIso8601String(),
                            ]
                        );
                        $stats['relationships']++;
                    } catch (Throwable $e) {
                        $stats['errors'][] = 'Param-Defect '.$parameter.'→'.$defectName.': '.$e->getMessage();
                    }
                }
            }
        }

        return $stats;
    }

    /**
     * Hubungkan dokumen eksternal (arXiv, Europe PMC, forum, TDS) sebagai bukti ontologi.
     *
     * @return array<string, mixed>
     */
    protected function buildFromExternalDocuments(): array
    {
        $stats = ['evidence' => 0];
        $docs = EngAiDocument::query()->where('source_type', 'external')->get(['id', 'source_path', 'title', 'content', 'metadata']);

        foreach ($docs as $doc) {
            $metadata = (array) $doc->metadata;
            $kind = $metadata['kind'] ?? 'external';
            $url = $metadata['url'] ?? null;
            $title = $doc->title;

            try {
                $this->neo4j->run(
                    'MERGE (e:Evidence {source_path: $path})
                     SET e.source_type = \'external\', e.kind = $kind, e.title = $title, e.url = $url,
                         e.source_path = $path, e.updated_at = $updated_at',
                    [
                        'path' => (string) $doc->source_path,
                        'kind' => $kind,
                        'title' => $title,
                        'url' => $url,
                        'updated_at' => $this->runAt->toIso8601String(),
                    ]
                );
                $stats['evidence']++;
            } catch (Throwable $e) {
                $stats['errors'][] = 'External Evidence '.$doc->source_path.': '.$e->getMessage();
            }
        }

        return $stats;
    }
}
