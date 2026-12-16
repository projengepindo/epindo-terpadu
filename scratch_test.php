<?php
require "vendor/autoload.php";
$app = require "bootstrap/app.php";
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

$db = Illuminate\Support\Facades\DB::connection("epindo_master");
$t0 = microtime(true);
$rows = $db->select("
    SELECT DATE_FORMAT(l.tgl_input_loading, '%Y-%m') as ym, COUNT(*) as cnt, SUM(COALESCE(l.qty,0)) as qty
    FROM loading_pz6 l
    LEFT JOIN inspeksi_pz6 i ON i.id_input_loading = l.id
    WHERE l.deleted_at IS NULL
      AND l.tgl_input_loading BETWEEN '2026-01-01' AND '2026-12-31'
      AND i.id IS NULL
    GROUP BY ym
");
echo "PZ6 12m took " . round((microtime(true) - $t0) * 1000) . "ms | rows=" . count($rows) . "\n";
foreach ($rows as $r) echo json_encode($r) . "\n";
