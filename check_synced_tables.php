<?php
require_once 'vendor/autoload.php';
$app = require_once 'bootstrap/app.php';
$app->make('Illuminate\Contracts\Console\Kernel')->bootstrap();

use Illuminate\Support\Facades\DB;

echo "=== LOCAL DATABASE SYNCED TABLES CHECK ===\n\n";

// All tables that should have synced data
$tables = [
    // PM Tables
    'maintenance_machines' => 'Master Mesin PM',
    'maintenance_pm_plans' => 'Rencana PM',
    'maintenance_pm_executions' => 'Eksekusi PM',
    
    // SPP/Repair Orders
    'repair_orders' => 'SPP/Repair Orders',
    'repair_order_jobs' => 'SPP Jobs',
    'repair_order_spareparts' => 'SPP Spareparts',
    'repair_order_workers' => 'SPP Workers',
    'repair_order_reschedules' => 'SPP Reschedules',
    
    // KPI Tables
    'kpi_actuals' => 'KPI Actuals (synced from ERP)',
    'kpi_targets' => 'KPI Targets',
    'kpi_periods' => 'KPI Periods',
    'erp_metric_mappings' => 'ERP Metric Mappings',
    
    // Incoming
    'incoming_receipts' => 'Incoming Receipts',
    'incoming_check_cards' => 'Incoming Check Cards',
    'incoming_buffing_logs' => 'Incoming Buffing Logs',
    
    // Procurement
    'procurement_budgets' => 'Procurement Budgets',
    'procurement_budget_items' => 'Procurement Budget Items',
    'procurement_pps' => 'Procurement PPs',
    'procurement_pos' => 'Procurement POs',
    'procurement_receipts' => 'Procurement Receipts',
    'procurement_stocks' => 'Procurement Stocks',
    'procurement_suppliers' => 'Procurement Suppliers',
    
    // Marketing/CSO
    'marketing_new_parts' => 'Marketing New Parts',
    'marketing_regular_parts' => 'Marketing Regular Parts',
    'marketing_new_part_logs' => 'Marketing New Part Logs',
    
    // Master Data
    'divisions' => 'Divisions',
    'departments' => 'Departments',
    'kpis' => 'KPIs',
    'production_lines' => 'Production Lines',
    'users' => 'Users',
    
    // OPAC
    'opac_plans' => 'OPAC Plans',
    'opac_items' => 'OPAC Items',
    
    // QA
    'qa_programs' => 'QA Programs',
    'qa_program_lines' => 'QA Program Lines',
    'qa_test_schedules' => 'QA Test Schedules',
    
    // Spareparts
    'machine_spareparts' => 'Machine Spareparts',
    'sparepart_movements' => 'Sparepart Movements',
    'sparepart_stock_cards' => 'Sparepart Stock Cards',
    
    // Loading Shift
    'loading_shifts' => 'Loading Shifts',
    'loading_shift_items' => 'Loading Shift Items',
    
    // Others
    'digital_signatures' => 'Digital Signatures',
    'audit_logs' => 'Audit Logs',
    'meeting_audits' => 'Meeting Audits',
];

foreach ($tables as $table => $label) {
    try {
        $count = DB::table($table)->count();
        $status = $count > 0 ? '✅' : '⭕';
        echo sprintf("%s %-35s %s (%d records)\n", $status, $table, $label, $count);
    } catch (\Exception $e) {
        echo sprintf("❌ %-35s %s (ERROR: %s)\n", $table, $label, $e->getMessage());
    }
}

echo "\n=== DETAIL: maintenance_machines by line ===\n";
$machinesByLine = DB::table('maintenance_machines')
    ->select('line_code', DB::raw('count(*) as cnt'))
    ->groupBy('line_code')
    ->orderBy('line_code')
    ->get();
foreach ($machinesByLine as $m) {
    echo "  {$m->line_code}: {$m->cnt} mesin\n";
}

echo "\n=== DETAIL: maintenance_pm_plans by frequency ===\n";
$plansByFreq = DB::table('maintenance_pm_plans')
    ->select('frequency', DB::raw('count(*) as cnt'))
    ->groupBy('frequency')
    ->orderBy('frequency')
    ->get();
foreach ($plansByFreq as $p) {
    echo "  {$p->frequency}: {$p->cnt} plans\n";
}

echo "\n=== DETAIL: repair_orders by status & line ===\n";
$ordersByLine = DB::table('repair_orders')
    ->select('dari_line', 'status', DB::raw('count(*) as cnt'))
    ->groupBy('dari_line', 'status')
    ->orderBy('dari_line')
    ->orderBy('status')
    ->get();
foreach ($ordersByLine as $o) {
    echo "  {$o->dari_line} | {$o->status}: {$o->cnt}\n";
}

echo "\n=== DETAIL: kpi_actuals by period ===\n";
$actualsByPeriod = DB::table('kpi_actuals as ka')
    ->join('kpi_periods as kp', 'kp.id', '=', 'ka.kpi_period_id')
    ->select('kp.year', 'kp.month', DB::raw('count(*) as cnt'))
    ->groupBy('kp.year', 'kp.month')
    ->orderBy('kp.year')
    ->orderBy('kp.month')
    ->get();
foreach ($actualsByPeriod as $a) {
    echo "  {$a->year}-{$a->month}: {$a->cnt} actuals\n";
}

echo "\n=== DETAIL: erp_metric_mappings by source_type ===\n";
$mappingsByType = DB::table('erp_metric_mappings')
    ->select('source_type', DB::raw('count(*) as cnt'))
    ->groupBy('source_type')
    ->get();
foreach ($mappingsByType as $m) {
    echo "  {$m->source_type}: {$m->cnt} mappings\n";
}

echo "\n=== DETAIL: incoming_receipts by month ===\n";
$isSqlite = DB::connection()->getDriverName() === 'sqlite';
$yrExpr = $isSqlite ? "CAST(strftime('%Y', tgl_input) AS INTEGER)" : 'YEAR(tgl_input)';
$moExpr = $isSqlite ? "CAST(strftime('%m', tgl_input) AS INTEGER)" : 'MONTH(tgl_input)';
$incByMonth = DB::table('incoming_receipts')
    ->select(DB::raw("{$yrExpr} as yr"), DB::raw("{$moExpr} as mo"), DB::raw('count(*) as cnt'))
    ->groupBy('yr', 'mo')
    ->orderBy('yr')
    ->orderBy('mo')
    ->get();
foreach ($incByMonth as $i) {
    echo "  {$i->yr}-{$i->mo}: {$i->cnt} receipts\n";
}

echo "\n=== DETAIL: procurement tables ===\n";
echo "  budgets: " . DB::table('procurement_budgets')->count() . "\n";
echo "  budget_items: " . DB::table('procurement_budget_items')->count() . "\n";
echo "  pps: " . DB::table('procurement_pps')->count() . "\n";
echo "  pos: " . DB::table('procurement_pos')->count() . "\n";
echo "  receipts: " . DB::table('procurement_receipts')->count() . "\n";
echo "  stocks: " . DB::table('procurement_stocks')->count() . "\n";
echo "  suppliers: " . DB::table('procurement_suppliers')->count() . "\n";

echo "\n=== DETAIL: marketing tables ===\n";
echo "  new_parts: " . DB::table('marketing_new_parts')->count() . "\n";
echo "  regular_parts: " . DB::table('marketing_regular_parts')->count() . "\n";

echo "\n=== DONE ===\n";