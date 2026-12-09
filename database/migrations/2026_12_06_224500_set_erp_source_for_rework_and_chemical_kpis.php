<?php

use App\Models\Kpi;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    public function up(): void
    {
        Kpi::where('code', 'PRD-04')->update([
            'data_source' => 'erp',
            'formula_note' => 'ERP Return Part (part_returns.quantity_dm2 / surat_jalans.quantity_dm2 x 100)',
        ]);

        Kpi::where('code', 'PRD-06')->update([
            'data_source' => 'erp',
            'formula_note' => 'ERP Konsumsi Chemical Actual vs Standard (usage_chemical / master_line_metrics)',
        ]);
    }

    public function down(): void
    {
        Kpi::where('code', 'PRD-04')->update(['data_source' => 'manual']);
        Kpi::where('code', 'PRD-06')->update(['data_source' => 'manual']);
    }
};
