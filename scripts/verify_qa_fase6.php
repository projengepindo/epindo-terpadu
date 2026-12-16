<?php
/**
 * Fase 6 - Verifikasi integritas database QA (10 tabel + data seeder).
 * Jalankan dengan: php scripts/verify_qa_fase6.php
 */

$dbPath = __DIR__ . '/../database/database.sqlite';

if (!file_exists($dbPath)) {
    die("Database tidak ditemukan: $dbPath\n");
}

$pdo = new PDO("sqlite:$dbPath");
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

$tables = [
    'qa_programs',
    'qa_program_lines',
    'qa_color_groups',
    'qa_rotation_pointers',
    'qa_test_schedules',
    'qa_test_results',
    'qa_calibration_tools',
    'qa_calibration_records',
    'qa_calibration_certificates',
    'qa_spec_criteria',
];

echo "=== FASE 6: VERIFIKASI INTEGRITAS DATABASE QA ===\n\n";

$allOk = true;

foreach ($tables as $table) {
    try {
        $count = $pdo->query("SELECT COUNT(*) FROM $table")->fetchColumn();
        $cols = $pdo->query("PRAGMA table_info($table)")->fetchAll(PDO::FETCH_COLUMN);
        echo "  [OK] $table -> $count baris, " . count($cols) . " kolom\n";
    } catch (Exception $e) {
        echo "  [ERR] $table -> " . $e->getMessage() . "\n";
        $allOk = false;
    }
}

echo "\n--- Data detail ---\n";

$progCount = $pdo->query("SELECT COUNT(*) FROM qa_programs")->fetchColumn();
echo "  Program QA: $progCount baris\n";

$cgCount = $pdo->query("SELECT COUNT(*) FROM qa_color_groups")->fetchColumn();
echo "  Color groups: $cgCount baris\n";

$plCount = $pdo->query("SELECT COUNT(*) FROM qa_program_lines")->fetchColumn();
echo "  Program lines: $plCount baris\n";

$rpCount = $pdo->query("SELECT COUNT(*) FROM qa_rotation_pointers")->fetchColumn();
echo "  Rotation pointers: $rpCount baris\n";

$ctCount = $pdo->query("SELECT COUNT(*) FROM qa_calibration_tools")->fetchColumn();
echo "  Calibration tools: $ctCount baris\n";

$scCount = $pdo->query("SELECT COUNT(*) FROM qa_spec_criteria")->fetchColumn();
echo "  Spec criteria: $scCount baris\n";

echo "\n--- Migrasi tercatat ---\n";
foreach ($pdo->query("SELECT migration FROM migrations WHERE migration LIKE '%qa_%' ORDER BY migration") as $row) {
    echo "  [OK] " . $row['migration'] . "\n";
}

echo "\n";
echo $allOk ? "=== SEMUA TABEL INTEGRITAS OK ===\n" : "=== ADA TABEL BERMASALAH ===\n";
