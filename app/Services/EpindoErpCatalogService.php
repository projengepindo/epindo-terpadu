<?php

namespace App\Services;

use App\Models\ProductionLine;

/**
 * Katalog pemetaan antara master data aplikasi dan tabel eksisting
 * `project_epindo`. Dipakai halaman Integrasi agar tim dapat melihat
 * tabel mana yang menyuplai KPI/OPAC.
 */
class EpindoErpCatalogService
{
    /**
     * @return array<int, array<string, mixed>>
     */
    public function lineCatalog(): array
    {
        $dbLines = ProductionLine::ordered()->get()->keyBy('code');
        $catalog = [];

        foreach (config('epindo.lines', []) as $code => $line) {
            $model = $dbLines->get($code);

            $catalog[] = [
                'code' => $code,
                'name' => $model?->name ?? ($line['name'] ?? $code),
                'erp_code' => $model?->erp_code ?? ($line['erp_code'] ?? $code),
                'aliases' => $model?->erp_aliases ?? ($line['aliases'] ?? [$code]),
                'tables' => $line['tables'] ?? [],
            ];
        }

        return $catalog;
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    public function masterTables(): array
    {
        return config('epindo.master_tables', []);
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    public function kpiSourceGroups(): array
    {
        return config('epindo.kpi_sources', []);
    }
}
