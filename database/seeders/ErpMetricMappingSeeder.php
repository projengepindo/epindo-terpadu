<?php

namespace Database\Seeders;

use App\Models\ErpMetricMapping;
use App\Models\Kpi;
use Illuminate\Database\Seeder;

/**
 * Pemetaan KPI ke tabel ERP project_epindo (read-only).
 *
 * Format spesifikasi:
 * - table, date_column, value_column, aggregation
 * - filters: [column, operator, value] dengan placeholder
 *   {year}, {month}, {period}, {date_start}, {date_end}, {line}
 * - joins: [table, first, second, type]
 *
 * KPI tanpa pemetaan tetap dapat diisi manual atau lewat import CSV.
 */
class ErpMetricMappingSeeder extends Seeder
{
    public function run(): void
    {
        $kpiIds = Kpi::pluck('id', 'code');

        foreach ($this->mappings() as $kpiCode => $mapping) {
            $kpiId = $kpiIds[$kpiCode] ?? null;

            if ($kpiId === null) {
                continue;
            }

            ErpMetricMapping::updateOrCreate(
                ['kpi_id' => $kpiId],
                [
                    'source_type' => $mapping['source_type'] ?? 'sql',
                    'code' => 'ERP-'.$kpiCode,
                    'description' => $mapping['description'] ?? null,
                    'unit' => $mapping['unit'] ?? null,
                    'numerator' => $mapping['numerator'] ?? ['type' => 'api'],
                    'denominator' => $mapping['denominator'] ?? null,
                    'api_endpoint' => $mapping['api_endpoint'] ?? null,
                    'api_scope' => $mapping['api_scope'] ?? null,
                    'api_line' => $mapping['api_line'] ?? null,
                    'api_field' => $mapping['api_field'] ?? null,
                    'api_aggregate' => $mapping['api_aggregate'] ?? null,
                    'result_type' => $mapping['result_type'] ?? 'value',
                    'result_multiplier' => $mapping['multiplier'] ?? 1,
                    'result_divisor' => $mapping['divisor'] ?? 1,
                    'is_active' => $mapping['is_active'] ?? true,
                ],
            );
        }
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    private function mappings(): array
    {
        $delivery = [
            'numerator' => [
                'table' => 'item_laporan_cso',
                // Berdasarkan ERD project_epindo, item_laporan_cso.id_laporan
                // berelasi ke laporan_spv (bukan laporan_cso).
                'date_column' => 'laporan_spv.tgl_start',
                'value_column' => 'item_laporan_cso.nilai_delivery_persentase',
                'aggregation' => 'avg',
                'joins' => [
                    [
                        'table' => 'laporan_spv',
                        'first' => 'item_laporan_cso.id_laporan',
                        'second' => 'laporan_spv.id',
                        'type' => 'inner',
                    ],
                ],
            ],
            'result_type' => 'value',
            'unit' => '%',
            'description' => 'Rata-rata persentase delivery dari laporan SPV (item_laporan_cso).',
        ];

        $lineProductivity = [];

        foreach (config('epindo.lines', []) as $lineCode => $lineConfig) {
            $erpLine = $lineConfig['erp_code'] ?? $lineCode;
            $lineProductivity['PRD-'.$lineCode] = [
                'numerator' => [
                    'table' => 'laporan_qc_productivity',
                    'date_column' => 'created_at',
                    'value_column' => 'productivity_dm_mh',
                    'aggregation' => 'avg',
                    'filters' => [
                        ['column' => 'line', 'operator' => '=', 'value' => $erpLine],
                    ],
                ],
                'result_type' => 'value',
                'unit' => 'dm/man-hour',
                'description' => 'Rata-rata productivity DM/MH line '.$erpLine.' dari ERP QC.',
            ];
        }

        return array_merge([
            'MKT-01' => [
                'numerator' => [
                    'table' => 'invoice',
                    'date_column' => 'tgl_invoice',
                    'value_column' => 'total_amount',
                    'aggregation' => 'sum',
                ],
                'denominator' => [
                    'table' => 'kapasitas_target_sales',
                    'value_column' => 'target_sales',
                    'aggregation' => 'sum',
                    'filters' => [
                        ['column' => 'bulan', 'operator' => '=', 'value' => '{month}'],
                        ['column' => 'tahun', 'operator' => '=', 'value' => '{year}'],
                    ],
                ],
                'result_type' => 'percent',
                'unit' => '%',
                'description' => 'Nilai invoice bulan berjalan dibanding target sales ERP.',
            ],

            'CSO-01' => $delivery + ['description' => 'Rata-rata OTD dari laporan CSO.'],
            'CSO-02' => [
                'numerator' => [
                    'table' => 'incoming_laporan_cso',
                    'date_column' => 'laporan_cso.tgl_laporan',
                    'value_column' => 'incoming_laporan_cso.persentase_pencapaian',
                    'aggregation' => 'avg',
                    'joins' => [
                        [
                            'table' => 'laporan_cso',
                            'first' => 'incoming_laporan_cso.id_laporan_cso',
                            'second' => 'laporan_cso.id',
                            'type' => 'inner',
                        ],
                    ],
                ],
                'result_type' => 'value',
                'unit' => '%',
                'description' => 'Rata-rata pencapaian plan produksi CSO.',
            ],

            'PRD-02' => [
                'numerator' => [
                    'table' => 'isi_laporan_spv',
                    'date_column' => 'laporan_spv.tgl_start',
                    'value_column' => 'isi_laporan_spv.dmh_realisasi',
                    'aggregation' => 'sum',
                    'joins' => [
                        [
                            'table' => 'laporan_spv',
                            'first' => 'isi_laporan_spv.id_laporan',
                            'second' => 'laporan_spv.id',
                            'type' => 'inner',
                        ],
                    ],
                ],
                'denominator' => [
                    'table' => 'isi_laporan_spv',
                    'date_column' => 'laporan_spv.tgl_start',
                    'value_column' => 'isi_laporan_spv.dmh_line',
                    'aggregation' => 'sum',
                    'joins' => [
                        [
                            'table' => 'laporan_spv',
                            'first' => 'isi_laporan_spv.id_laporan',
                            'second' => 'laporan_spv.id',
                            'type' => 'inner',
                        ],
                    ],
                ],
                'result_type' => 'percent',
                'unit' => '%',
                'description' => 'DMH realisasi dibanding DMH line dari laporan SPV.',
            ],
            'PRD-03' => [
                'numerator' => [
                    'table' => 'inspeksi',
                    'date_column' => 'created_at',
                    'value_column' => 'part_ng',
                    'aggregation' => 'sum',
                ],
                'denominator' => [
                    'table' => 'inspeksi',
                    'date_column' => 'created_at',
                    'value_column' => 'jml_inspeksi',
                    'aggregation' => 'sum',
                ],
                'result_type' => 'percent',
                'unit' => '%',
                'description' => 'Part NG dibanding total inspeksi ERP.',
            ],
            'PRD-07' => [
                'numerator' => [
                    'table' => 'laporan_qc_productivity',
                    'date_column' => 'created_at',
                    'value_column' => 'productivity_dm_mh',
                    'aggregation' => 'avg',
                ],
                'result_type' => 'value',
                'unit' => 'dm/man-hour',
                'description' => 'Rata-rata productivity DM/MH seluruh line dari ERP QC.',
            ],

            'ENG-02' => [
                'numerator' => [
                    'table' => 'air',
                    'date_column' => 'tgl',
                    'value_column' => 'total_total',
                    'aggregation' => 'sum',
                ],
                'result_type' => 'value',
                'unit' => 'm³',
                'description' => 'Total pemakaian air proses dari meter ERP.',
            ],

            'QA-07' => [
                'numerator' => [
                    'table' => 'laporan_qc_delivery_claim',
                    'date_column' => 'created_at',
                    'value_column' => 'claim_ppm',
                    'aggregation' => 'avg',
                ],
                'result_type' => 'value',
                'unit' => 'PPM',
                'description' => 'Rata-rata claim PPM dari laporan QC delivery/claim.',
            ],

            'INC-01' => $delivery + ['description' => 'OTD untuk departemen Incoming/FG & Delivery.'],

            'PUR-04' => [
                'numerator' => [
                    'table' => 'inspeksi_incoming_subcon',
                    'date_column' => 'tgl_sj',
                    'value_column' => 'jml_ng',
                    'aggregation' => 'sum',
                ],
                'denominator' => [
                    'table' => 'inspeksi_incoming_subcon',
                    'date_column' => 'tgl_sj',
                    'value_column' => 'qty_sj',
                    'aggregation' => 'sum',
                ],
                'result_type' => 'percent',
                'unit' => '%',
                'description' => 'Jumlah NG incoming subcon dibanding qty surat jalan.',
            ],
        ], $lineProductivity, $this->apiMappings());
    }

    /**
     * Pemetaan KPI ke REST API ERP EPINDO (aplikasi ERP di port 8000).
     *
     * Endpoint yang didukung: lihat config/erp.php bagian api.endpoints.
     * Setiap KPI hanya boleh punya satu mapping, sehingga entri di sini
     * menggantikan mapping SQL untuk KPI yang sama.
     *
     * @return array<string, array<string, mixed>>
     */
    private function apiMappings(): array
    {
        $api = function (
            string $endpoint,
            string $scope,
            ?string $line,
            string $field,
            ?string $aggregate,
            string $description,
        ): array {
            return [
                'source_type' => 'api',
                'api_endpoint' => $endpoint,
                'api_scope' => $scope,
                'api_line' => $line,
                'api_field' => $field,
                'api_aggregate' => $aggregate,
                'numerator' => ['type' => 'api'],
                'result_type' => 'value',
                'unit' => '%',
                'description' => $description,
            ];
        };

        $mappings = [
            'CSO-02' => $api(
                'customer-incoming', 'summary', null, 'avg_incoming_pct', null,
                'Rata-rata pencapaian kedatangan material customer (API ERP).',
            ),
            'CSO-06' => $api(
                'customer-incoming', 'summary', null, 'lines_starving_count', null,
                'Jumlah line dengan risiko kekurangan material (API ERP).',
            ),
            'INC-02' => $api(
                'customer-incoming', 'summary', null, 'avg_incoming_pct', null,
                'Akurasi/pencapaian penerimaan raw material customer (API ERP).',
            ),
            'PRD-01' => $api(
                'oee-analytics', 'overall', null, 'oee', null,
                'OEE keseluruhan (Availability x Performance x Quality) dari API ERP.',
            ),
            'PRD-02' => $api(
                'production-capacity', 'summary', null, 'avg_efficiency_pct', null,
                'Rata-rata efisiensi kapasitas/loading line dari API ERP.',
            ),
            'PRD-03' => $api(
                'quality-ng', 'summary', null, 'avg_ng_actual_pct', null,
                'Rata-rata NG internal aktual dari inspeksi ERP.',
            ),
            'PRD-05' => $api(
                'qcpc-parameters', 'record', null, 'overall_qcpc_pct', 'avg',
                'Rata-rata kepatuhan parameter proses (pH, suhu, ampere) QCPC.',
            ),
            'PRD-07' => $api(
                'production-capacity', 'summary', null, 'avg_performance_pct', null,
                'Rata-rata pencapaian produktivitas OPAC (aktual/target) seluruh line.',
            ),
            'ENG-01' => $api(
                'maintenance-downtime', 'summary', null, 'avg_availability_pct', null,
                'Rata-rata availability mesin/line dari data maintenance ERP.',
            ),
            'MNT-02' => $api(
                'maintenance-downtime', 'summary', null, 'total_downtime_hours', null,
                'Total downtime abnormality + SPP pada periode (API ERP).',
            ),
            'QA-02' => $api(
                'quality-ng', 'summary', null, 'avg_ng_actual_pct', null,
                'Rata-rata reject/NG internal dari inspeksi ERP.',
            ),
            'QA-03' => $api(
                'qcpc-parameters', 'record', null, 'overall_qcpc_pct', 'avg',
                'Kepatuhan monitoring CTQ/parameter proses dari QCPC.',
            ),
        ];

        $lineTargets = ['PZ6', 'PZIR', 'PN1', 'PBR', 'PHC', 'PEN'];

        foreach ($lineTargets as $line) {
            $mappings['PRD-'.$line] = $api(
                'production-capacity', 'record', $line, 'opac_prod_actual', null,
                'Produktivitas OPAC aktual line '.$line.' (DM²/MH) dari API ERP.',
            );
            $mappings['PRD-'.$line]['unit'] = 'dm²/man-hour';
        }

        return $mappings;
    }
}
