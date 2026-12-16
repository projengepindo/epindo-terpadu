<?php
/**
 * Skrip inisialisasi tabel QA (Fase 1) untuk database SQLite lokal.
 * Membuat 10 tabel, memasukkan data awal (seeder), dan mencatat migrasi.
 * Digunakan karena PHP 7.2.19 tidak dapat menjalankan artisan (butuh PHP 8.4+).
 */

$dbPath = __DIR__ . '/../database/database.sqlite';

if (!file_exists($dbPath)) {
    die("Database SQLite tidak ditemukan: $dbPath\n");
}

$pdo = new PDO("sqlite:$dbPath");
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

echo "Koneksi database berhasil.\n";

// ------------------------------------------------------------------
// Daftar migrasi yang akan dicatat
// ------------------------------------------------------------------
$migrations = [
    '2026_12_10_200000_create_qa_programs_table',
    '2026_12_10_200001_create_qa_program_lines_table',
    '2026_12_10_200002_create_qa_color_groups_table',
    '2026_12_10_200003_create_qa_rotation_pointers_table',
    '2026_12_10_200004_create_qa_test_schedules_table',
    '2026_12_10_200005_create_qa_test_results_table',
    '2026_12_10_200006_create_qa_calibration_tools_table',
    '2026_12_10_200007_create_qa_calibration_records_table',
    '2026_12_10_200008_create_qa_calibration_certificates_table',
    '2026_12_10_200009_create_qa_spec_criteria_table',
];

$batch = 1;

// Cek batch terakhir
$row = $pdo->query("SELECT MAX(batch) as max_batch FROM migrations")->fetch();
$batch = ($row['max_batch'] ?? 0) + 1;

$now = date('Y-m-d H:i:s');

foreach ($migrations as $i => $migration) {
    // Cek apakah sudah ada
    $exists = $pdo->prepare("SELECT COUNT(*) FROM migrations WHERE migration = ?");
    $exists->execute([$migration]);
    if ($exists->fetchColumn() > 0) {
        echo "  [SKIP] $migration sudah tercatat.\n";
        continue;
    }

    $stmt = $pdo->prepare("INSERT INTO migrations (migration, batch) VALUES (?, ?)");
    $stmt->execute([$migration, $batch]);
    echo "  [OK] $migration (batch $batch)\n";
}

echo "\nMigrasi tercatat.\n";

// ------------------------------------------------------------------
// Buat tabel
// ------------------------------------------------------------------
$tables = [

    // 1. qa_programs
    "CREATE TABLE IF NOT EXISTS qa_programs (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        code VARCHAR(30) NOT NULL UNIQUE,
        name VARCHAR(255) NOT NULL,
        frequency VARCHAR(50) NOT NULL,
        rule_generate TEXT,
        is_active TINYINT(1) NOT NULL DEFAULT 1,
        created_at TIMESTAMP,
        updated_at TIMESTAMP
    )",

    // 2. qa_program_lines
    "CREATE TABLE IF NOT EXISTS qa_program_lines (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        qa_program_id INTEGER NOT NULL,
        line_code VARCHAR(20) NOT NULL,
        is_active TINYINT(1) NOT NULL DEFAULT 1,
        created_at TIMESTAMP,
        updated_at TIMESTAMP,
        FOREIGN KEY (qa_program_id) REFERENCES qa_programs(id) ON DELETE CASCADE,
        UNIQUE (qa_program_id, line_code)
    )",

    // 3. qa_color_groups
    "CREATE TABLE IF NOT EXISTS qa_color_groups (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        line_code VARCHAR(20) NOT NULL,
        group_name VARCHAR(50) NOT NULL,
        is_active TINYINT(1) NOT NULL DEFAULT 1,
        sort_order INTEGER NOT NULL DEFAULT 0,
        created_at TIMESTAMP,
        updated_at TIMESTAMP,
        UNIQUE (line_code, group_name)
    )",

    // 4. qa_rotation_pointers
    "CREATE TABLE IF NOT EXISTS qa_rotation_pointers (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        qa_program_id INTEGER NOT NULL,
        qa_color_group_id INTEGER NOT NULL,
        rotation_index INTEGER NOT NULL DEFAULT 0,
        last_rotated_at TIMESTAMP,
        created_at TIMESTAMP,
        updated_at TIMESTAMP,
        FOREIGN KEY (qa_program_id) REFERENCES qa_programs(id) ON DELETE CASCADE,
        FOREIGN KEY (qa_color_group_id) REFERENCES qa_color_groups(id) ON DELETE CASCADE,
        UNIQUE (qa_program_id, qa_color_group_id)
    )",

    // 5. qa_test_schedules
    "CREATE TABLE IF NOT EXISTS qa_test_schedules (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        qa_program_id INTEGER NOT NULL,
        line_code VARCHAR(20) NOT NULL,
        qa_color_group_id INTEGER,
        part_id VARCHAR(50),
        part_name VARCHAR(100),
        test_date DATE,
        due_date DATE,
        status VARCHAR(20) NOT NULL DEFAULT 'scheduled',
        executed_at TIMESTAMP,
        executed_by INTEGER,
        notes TEXT,
        created_at TIMESTAMP,
        updated_at TIMESTAMP,
        FOREIGN KEY (qa_program_id) REFERENCES qa_programs(id) ON DELETE CASCADE,
        FOREIGN KEY (qa_color_group_id) REFERENCES qa_color_groups(id) ON DELETE SET NULL,
        FOREIGN KEY (executed_by) REFERENCES users(id) ON DELETE SET NULL
    )",

    // 6. qa_test_results
    "CREATE TABLE IF NOT EXISTS qa_test_results (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        qa_test_schedule_id INTEGER NOT NULL,
        verdict VARCHAR(20),
        white_rust_before TINYINT(1),
        red_rust_before TINYINT(1),
        actual_hours INTEGER,
        measured_mikron DECIMAL(10,2),
        min_required_mikron DECIMAL(10,2),
        notes TEXT,
        created_at TIMESTAMP,
        updated_at TIMESTAMP,
        FOREIGN KEY (qa_test_schedule_id) REFERENCES qa_test_schedules(id) ON DELETE CASCADE
    )",

    // 7. qa_calibration_tools
    "CREATE TABLE IF NOT EXISTS qa_calibration_tools (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        tool_code VARCHAR(50) NOT NULL UNIQUE,
        tool_name VARCHAR(255) NOT NULL,
        tool_type VARCHAR(50),
        calibration_type VARCHAR(20) NOT NULL,
        calibration_interval_months INTEGER NOT NULL,
        tolerance DECIMAL(10,2),
        last_calibrated_at TIMESTAMP,
        next_due_date DATE,
        is_active TINYINT(1) NOT NULL DEFAULT 1,
        created_at TIMESTAMP,
        updated_at TIMESTAMP
    )",

    // 8. qa_calibration_records
    "CREATE TABLE IF NOT EXISTS qa_calibration_records (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        qa_calibration_tool_id INTEGER NOT NULL,
        calibration_type VARCHAR(20) NOT NULL,
        certificate_no VARCHAR(100),
        calibrated_at TIMESTAMP NOT NULL,
        next_due_date DATE NOT NULL,
        result VARCHAR(20) NOT NULL,
        measured_value DECIMAL(10,2),
        notes TEXT,
        technician_id INTEGER,
        created_at TIMESTAMP,
        updated_at TIMESTAMP,
        FOREIGN KEY (qa_calibration_tool_id) REFERENCES qa_calibration_tools(id) ON DELETE CASCADE,
        FOREIGN KEY (technician_id) REFERENCES users(id) ON DELETE SET NULL
    )",

    // 9. qa_calibration_certificates
    "CREATE TABLE IF NOT EXISTS qa_calibration_certificates (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        qa_calibration_record_id INTEGER NOT NULL,
        certificate_no VARCHAR(100) NOT NULL UNIQUE,
        lab_name VARCHAR(255) NOT NULL,
        certificate_file_path VARCHAR(500),
        issue_date DATE NOT NULL,
        expiry_date DATE,
        created_at TIMESTAMP,
        updated_at TIMESTAMP,
        FOREIGN KEY (qa_calibration_record_id) REFERENCES qa_calibration_records(id) ON DELETE CASCADE
    )",

    // 10. qa_spec_criteria
    "CREATE TABLE IF NOT EXISTS qa_spec_criteria (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        part_id VARCHAR(50) NOT NULL UNIQUE,
        sst_hours INTEGER,
        cass_hours INTEGER,
        min_mikron DECIMAL(10,2),
        max_mikron DECIMAL(10,2),
        created_at TIMESTAMP,
        updated_at TIMESTAMP
    )",
];

echo "\nMembuat tabel...\n";
foreach ($tables as $i => $sql) {
    $tableName = null;
    if (preg_match("/CREATE TABLE IF NOT EXISTS `?([a-z0-9_]+)`?/i", $sql, $m)) {
        $tableName = $m[1];
    } elseif (preg_match("/CREATE TABLE IF NOT EXISTS ([a-z0-9_]+)/i", $sql, $m)) {
        $tableName = $m[1];
    }
    try {
        $pdo->exec($sql);
        echo "  [OK] Tabel $tableName dibuat/verifikasi.\n";
    } catch (Exception $e) {
        echo "  [ERR] Tabel $tableName: " . $e->getMessage() . "\n";
    }
}

// ------------------------------------------------------------------
// Seed data
// ------------------------------------------------------------------
echo "\nMenambahkan data awal (seeder)...\n";

$programIds = [];
$programs = [
    ['code' => 'sst', 'name' => 'Salt Spray Test (SST)', 'frequency' => 'harian', 'rule_generate' => '1 sample per grup warna aktif per line, rotasi part round-robin dari part_all aktif (partstatus = Continue) per color1.', 'is_active' => 1],
    ['code' => 'cass', 'name' => 'Cyclic Accelerated Salt Spray (CASS)', 'frequency' => 'bulanan', 'rule_generate' => 'Dijadwalkan pada minggu terakhir bulan; due_date = hari kerja terakhir bulan (item_hari_kerja_hrd); boleh dieksekusi lebih awal dalam minggu itu.', 'is_active' => 1],
    ['code' => 'thickness', 'name' => 'Thickness Test', 'frequency' => 'harian', 'rule_generate' => '1 uji per line per hari kerja (awal shift).', 'is_active' => 1],
    ['code' => 'kalibrasi_internal', 'name' => 'Kalibrasi Internal', 'frequency' => '3_6_bulan', 'rule_generate' => 'Dari calibration_interval_months (3 atau 6 bulan) + ad-hoc abnormal.', 'is_active' => 1],
    ['code' => 'kalibrasi_eksternal', 'name' => 'Kalibrasi Eksternal', 'frequency' => 'sesuai_interval', 'rule_generate' => 'Sertifikat lab + next_due_date.', 'is_active' => 1],
];

foreach ($programs as $p) {
    $stmt = $pdo->prepare("INSERT OR IGNORE INTO qa_programs (code, name, frequency, rule_generate, is_active, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?, ?)");
    $stmt->execute([$p['code'], $p['name'], $p['frequency'], $p['rule_generate'], $p['is_active'], $now, $now]);
}

$rows = $pdo->query("SELECT id, code FROM qa_programs")->fetchAll(PDO::FETCH_KEY_PAIR);
// FETCH_KEY_PAIR menghasilkan [id => code], balik menjadi [code => id]
$programMap = array_flip($rows);

echo "  [OK] Program QA: " . count($programMap) . " baris.\n";

// Program lines
$programLines = [];
foreach (['PZ6', 'PZIR', 'PBR', 'PEN'] as $lineCode) {
    $programLines[] = [$programMap['sst'], $lineCode, 1];
}
foreach (['PN1', 'PHC'] as $lineCode) {
    $programLines[] = [$programMap['cass'], $lineCode, 1];
}
foreach (['PZ6', 'PZIR', 'PN1', 'PBR', 'PHC', 'PEN'] as $lineCode) {
    $programLines[] = [$programMap['thickness'], $lineCode, 1];
    $programLines[] = [$programMap['kalibrasi_internal'], $lineCode, 1];
    $programLines[] = [$programMap['kalibrasi_eksternal'], $lineCode, 1];
}

$stmt = $pdo->prepare("INSERT OR IGNORE INTO qa_program_lines (qa_program_id, line_code, is_active, created_at, updated_at) VALUES (?, ?, ?, ?, ?)");
foreach ($programLines as $pl) {
    $stmt->execute([$pl[0], $pl[1], $pl[2], $now, $now]);
}
echo "  [OK] Program lines: " . count($programLines) . " baris.\n";

// Color groups
$colorGroups = [
    'PZ6' => ['Blue', 'Yellow', 'Black'],
    'PZIR' => ['Blue', 'Black', 'Black Iron', 'Yellow Iron'],
    'PBR' => ['Yellow', 'Blue', 'Black', 'No Chrome'],
    'PEN' => ['Nimuden', 'Hessonic', 'Tanpa Warna'],
];

$sortOrder = 0;
$stmt = $pdo->prepare("INSERT OR IGNORE INTO qa_color_groups (line_code, group_name, is_active, sort_order, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?)");
$colorGroupCount = 0;
foreach ($colorGroups as $lineCode => $groups) {
    foreach ($groups as $groupName) {
        $sortOrder++;
        $stmt->execute([$lineCode, $groupName, 1, $sortOrder, $now, $now]);
        $colorGroupCount++;
    }
}
echo "  [OK] Color groups: $colorGroupCount baris.\n";

// Rotation pointers (for SST program + color groups)
$cgRows = $pdo->query("SELECT id, line_code, group_name FROM qa_color_groups")->fetchAll();
$stmt = $pdo->prepare("INSERT OR IGNORE INTO qa_rotation_pointers (qa_program_id, qa_color_group_id, rotation_index, last_rotated_at, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?)");
$pointerCount = 0;
foreach ($cgRows as $cg) {
    $stmt->execute([$programMap['sst'], $cg['id'], 0, null, $now, $now]);
    $pointerCount++;
}
echo "  [OK] Rotation pointers: $pointerCount baris.\n";

// Spec criteria
$stmt = $pdo->prepare("INSERT OR IGNORE INTO qa_spec_criteria (part_id, sst_hours, cass_hours, min_mikron, max_mikron, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?, ?)");
$stmt->execute(['PART-DEMO-001', 96, null, 5.00, 15.00, $now, $now]);
$stmt->execute(['PART-DEMO-002', 48, 24, 8.00, 20.00, $now, $now]);
echo "  [OK] Spec criteria: 2 baris.\n";

// Calibration tools
$stmt = $pdo->prepare("INSERT OR IGNORE INTO qa_calibration_tools (tool_code, tool_name, tool_type, calibration_type, calibration_interval_months, tolerance, last_calibrated_at, next_due_date, is_active, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
$calTools = [
    ['CAL-INT-001', 'Salinometer SST', 'Alat ukur konsistensi larutan asam', 'internal', 3, 0.50, date('Y-m-d H:i:s', strtotime('-2 months')), date('Y-m-d', strtotime('+1 month')), 1],
    ['CAL-INT-002', 'Micrometer Ketebalan', 'Alat ukur ketebalan lapisan', 'internal', 6, 0.01, date('Y-m-d H:i:s', strtotime('-4 months')), date('Y-m-d', strtotime('+2 months')), 1],
    ['CAL-EXT-001', 'Oven SST Lab Eksternal', 'Oven uji korosi', 'external', 12, 1.00, date('Y-m-d H:i:s', strtotime('-8 months')), date('Y-m-d', strtotime('+4 months')), 1],
];
foreach ($calTools as $t) {
    $stmt->execute(array_merge($t, [$now, $now]));
}
echo "  [OK] Calibration tools: " . count($calTools) . " baris.\n";

// Dummy data SST trial dari form fisik SST Report
$stmt = $pdo->prepare("INSERT OR IGNORE INTO qa_test_schedules (qa_program_id, line_code, qa_color_group_id, part_id, part_name, test_date, due_date, status, executed_at, executed_by, notes, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
$sstProgramId = $programMap['sst'];
$pz6BlueGroupId = $pdo->query("SELECT id FROM qa_color_groups WHERE line_code='PZ6' AND group_name='Blue'")->fetchColumn();

$stmt->execute([
    $sstProgramId, 'PZ6', $pz6BlueGroupId, '45157-KOJG-N600', 'Clamper B Brake Hose',
    '2026-12-10', '2026-12-10', 'done', '2026-12-10 10:00:00', 1,
    'Trial SST - Data dari form fisik SST Report', $now, $now,
]);
$scheduleId = $pdo->lastInsertId();

$stmt2 = $pdo->prepare("INSERT OR IGNORE INTO qa_test_results (qa_test_schedule_id, verdict, white_rust_before, red_rust_before, actual_hours, measured_mikron, min_required_mikron, notes, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
$stmt2->execute([
    $scheduleId, 'pass', false, false, 240, null, null,
    'Standar 72 Hrs No White Rust, 240 Hrs No Red Rust. Final Judgement: PASSED.',
    $now, $now,
]);
echo "  [OK] Dummy SST trial data: 1 schedule + 1 result.\n";

echo "\n=== Fase 1 selesai: 10 tabel + model + seeder siap. ===\n";
echo "Catatan: Pastikan PHP 8.4+ terinstal untuk menjalankan artisan (migrate, seed, dll).\n";
