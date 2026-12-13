<?php

namespace App\Services\EngAi\Agent;

/**
 * Maintenance tool: rekomendasi perawatan berdasarkan kategori masalah.
 * Saat ini menyediakan pedoman umum dari ontologi knowledge base internal.
 */
class MaintenanceTool implements Tool
{
    public function name(): string
    {
        return 'maintenance_tool';
    }

    /**
     * @param  array<string, mixed>  $params
     */
    public function execute(array $params): ToolResult
    {
        $process = $params['process'] ?? null;
        $line = $params['line'] ?? null;

        $maintenanceGuide = [
            'chromating' => [
                'rutin' => 'Periksa pH dan konsentrasi asam kromat setiap shift.',
                'harian' => 'Verifikasi suhu bak 50-55°C dan filtrasi elektrolit.',
                'mingguan' => 'Cari kontaminasi partikel dan ganti filtrasi jika perlu.',
                'verifikasi' => 'Uji coba pelapis pada sampel uji setelah perawatan.',
            ],
            'zinc_plating' => [
                'rutin' => 'Periksa pH 5.0-6.0 dan densitas arus 2-4 A/dm².',
                'harian' => 'Verifikasi suhu 22-28°C dan agitasi elektrolit.',
                'mingguan' => 'Bershiapkan anode dan katode, periksa kontak listrik.',
                'verifikasi' => 'Uji aerasi dan ketebalan lapisan.',
            ],
            'nickel_plating' => [
                'rutin' => 'Periksa pH 3.5-4.5 dan suhu 50-60°C.',
                'harian' => 'Verifikasi densitas arus dan agitasi.',
                'mingguan' => 'Filter elektrolit dan periksa organik yang terlarut.',
                'verifikasi' => 'Uji kehalusan dan densitas lapisan.',
            ],
        ];

        $citations = [];
        $data = [];

        if ($process !== null) {
            $key = strtolower(str_replace(' ', '_', $process));

            if (isset($maintenanceGuide[$key])) {
                $data[$process] = $maintenanceGuide[$key];

                $citations[] = [
                    'source' => 'internal_knowledge',
                    'type' => 'maintenance_guide',
                    'process' => $process,
                ];
            } else {
                $data[$process] = [
                    'rutin' => 'Ikuti SOP perawatan mesin yang berlaku di line.',
                    'harian' => 'Cek suhu, pH, dan konsentrasi elektrolit sesuai standar.',
                    'verifikasi' => 'Catat hasil pemeriksaan ke laporan harian produksi.',
                ];

                $citations[] = [
                    'source' => 'internal_knowledge',
                    'type' => 'maintenance_generic',
                    'process' => $process,
                ];
            }
        } else {
            $data['umum'] = [
                'rutin' => 'Lakukan pemeriksaan parameter proses setiap shift.',
                'harian' => 'Verifikasi kelengkapan laporan harian produksi dan QCPC.',
                'mingguan' => 'Review trend defek dan parameter dari ontologi proses.',
                'verifikasi' => 'Bandingkan aktual dengan standar parameter proses.',
            ];

            $citations[] = [
                'source' => 'internal_knowledge',
                'type' => 'maintenance_general',
            ];
        }

        return new ToolResult(
            $this->name(),
            true,
            $data,
            'Rekomendasi perawatan proses tersedia.',
            0.75,
            $citations
        );
    }

    public function isApplicable(array $context): bool
    {
        return true;
    }
}
