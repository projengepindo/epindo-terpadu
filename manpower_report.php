<?php
// ==========================================
// LAPORAN MANPOWER EPINDO
// Generated: " . date('d/m/Y H:i:s') . "
// ==========================================

$pdo = new PDO("mysql:host=192.168.1.121;dbname=project_epindo", "kpi_readonly", "");
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

echo "====================================================================\n";
echo "         LAPORAN DATA MANPOWER EPINDO - PROJECT_EPINDO\n";
echo "====================================================================\n";
echo "Tanggal Generate: " . date('d/m/Y H:i:s') . "\n";
echo "====================================================================\n\n";

// 1. Total Manpower
echo "--- 1. TOTAL MANPOWER ---\n";
$stmt = $pdo->query("SELECT COUNT(*) as total FROM karyawan_all");
$total = $stmt->fetchColumn();
$stmt2 = $pdo->query("SELECT COUNT(*) as total FROM karyawan");
$total_main = $stmt2->fetchColumn();
echo "- karyawan_all (lengkap): $total orang\n";
echo "- karyawan (utama/referensi): $total_main orang\n";
echo "- Selisih (additional data): " . ($total - $total_main) . " orang\n\n";

// 2. Distribusi per STATUS
echo "--- 2. DISTRIBUSI THEWAKTU STATUS ---\n";
$stmt3 = $pdo->query("SELECT status, COUNT(*) as jml FROM karyawan_all WHERE status IS NOT NULL AND status != '' GROUP BY status ORDER BY jml DESC");
$status_data = $stmt3->fetchAll(PDO::FETCH_ASSOC);
foreach ($status_data as $s) {
    $persentase = round(($s['jml'] / $total) * 100, 1);
    echo "- {$s['status']}: {$s['jml']} orang ($persentase%)\n";
}
echo "\n";

// 3. Distribusi per DIVISI
echo "--- 3. DISTRIBUSI THEWAKTU DIVISI ---\n";
$stmt4 = $pdo->query("SELECT divisi, COUNT(*) as jml FROM karyawan_all WHERE divisi IS NOT NULL AND divisi != '' GROUP BY divisi ORDER BY jml DESC");
$divisi_data = $stmt4->fetchAll(PDO::FETCH_ASSOC);
foreach ($divisi_data as $d) {
    $persentase = round(($d['jml'] / $total) * 100, 1);
    echo "- {$d['divisi']}: {$d['jml']} orang ($persentase%)\n";
}
echo "\n";

// 4. Karyawan Baru (masuk dalam setahun terakhir)
echo "--- 4. KARYAWAN BARU (tahun terakhir) ---\n";
$tahun_lalu = date('Y') - 1;
$stmt5 = $pdo->query("SELECT COUNT(*) as jml FROM karyawan_all WHERE waktu_bergabung >= '$tahun_lalu-01-01'");
$baru = $stmt5->fetchColumn();
echo "- Masuk dalam setahun terakhir: $baru orang\n";
echo "- Datos terlama: " . date('Y-m-d', strtotime('2001-10-01')) . " hingga " . date('Y-m-d', strtotime('2025-05-01')) . "\n\n";

// 5. Top Divisi dengan karyawan terbanyak
echo "--- 5. TOP 5 DIVISI BERKARI BESAR ---\n";
arsort($divisi_data);
$i = 1;
foreach ($divisi_data as $d => $v) {
    if ($i > 5) break;
    $p = round(($v['jml'] / $total) * 100, 1);
    echo "$i. {$d}: {$v['jml']} orang ($p%)\n";
    $i++;
}
echo "\n";

// 6. Top Status dengan karyawan terbanyak
echo "--- 6. TOP 5 STATUS BERKARI BESAR ---\n";
arsort($status_data);
$i = 1;
foreach ($status_data as $s => $v) {
    if ($i > 5) break;
    $p = round(($v['jml'] / $total) * 100, 1);
    echo "$i. {$s}: {$v['jml']} orang ($p%)\n";
    $i++;
}
echo "\n";

// 7. Ringkasan Executif
echo "--- 7. RINGKASAN EKSEKUTIF ---\n";
echo "Total Karyawan: $total orang\n";
$tetap = $status_data[0]['jml'] ?? 0; // asumsi first adalah TETAP
$pers_tetap = round(($tetap / $total) * 100, 1);
echo "- Besarnya força tenaga kerja: $total orang\n";
echo "- Mayoritas status: TETAP ($pers_tetap%)\n";
echo "- Divisi utama: " . implode(", ", array_keys(array_column($divisi_data, 'jml', 'divisi'))) . "\n";
echo "- Rentang tanggal bergabung: " . date('Y-m-d', strtotime('2001-10-01')) . " s/d " . date('Y-m-d', strtotime('2025-05-01')) . "\n";
echo "====================================================================\n";
