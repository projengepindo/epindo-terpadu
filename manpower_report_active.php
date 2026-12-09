<?php
// ==========================================
// LAPORAN MANPOWER ACTIVE EPINDO - HANYA KARYAWAN AKTIF
// Filters: HANYA status TETAP dan KONTRAK (diasumsikan "aktif")
// Generated: " . date('d/m/Y H:i:s') . "
// ==========================================

$pdo = new PDO("mysql:host=192.168.1.121;dbname=project_epindo", "kpi_readonly", "");
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

echo "====================================================================\n";
echo "         LAPORAN MANPOWER AKTIF EPINDO - HANYA TETAP & KONTRAK\n";
echo "====================================================================\n";
echo "Tanggal Generate: " . date('d/m/Y H:i:s') . "\n";
echo "Filter: HANYA Status TETAP dan KONTRAK (diasumsikan aktif)\n";
echo "====================================================================\n\n";

// 1. Total Manpower (hanya status TETAP & KONTRAK)
echo "--- 1. TOTAL MANPOWER AKTIF ---\n";
$stmt = $pdo->query("SELECT COUNT(*) as total FROM karyawan_all WHERE status IN ('TETAP', 'KONTRAK')");
$total_aktif = $stmt->fetchColumn();
$stmt2 = $pdo->query("SELECT COUNT(*) as total FROM karyawan_all");
$total_semua = $stmt2->fetchColumn();
echo "- Karyawan Aktif (TETAP + KONTRAK): $total_aktif orang\n";
echo "- Total Semua Karyawan (semua status): $total_semua orang\n";
echo "- Karyawan Non-aktif (MAGANG, HARIAN, OUTSOURCING, PKL): " . ($total_semua - $total_aktif) . " orang\n";
echo "- Persentase Aktif: " . round(($total_aktif / $total_semua) * 100, 1) . "%\n\n";

// 2. Distribusi per STATUS (hanya TETAP & KONTRAK)
echo "--- 2. DISTRIBUSI STATUS AKTIF ---\n";
$stmt3 = $pdo->query("SELECT status, COUNT(*) as jml FROM karyawan_all WHERE status IN ('TETAP', 'KONTRAK') GROUP BY status ORDER BY jml DESC");
$status_data = $stmt3->fetchAll(PDO::FETCH_ASSOC);
foreach ($status_data as $s) {
    $persentase = round(($s['jml'] / $total_aktif) * 100, 1);
    echo "- {$s['status']}: {$s['jml']} orang ($persentase% dari aktif)\n";
}
echo "- Jumlah Non-aktif (diluar filter): " . count(array_diff(['MAGANG','HARIAN','OUTSOURCING','PKL'], array_column($status_data, 'status'))) . " jenis status\n\n";

// 3. Distribusi per DIVISI (hanya karyawan aktif)
echo "--- 3. DISTRIBUSI DIVISI BERKARYAWAN AKTIF ---\n";
$stmt4 = $pdo->query("SELECT divisi, COUNT(*) as jml FROM karyawan_all WHERE status IN ('TETAP', 'KONTRAK') AND divisi IS NOT NULL AND divisi != '' GROUP BY divisi ORDER BY jml DESC");
$divisi_data = $stmt4->fetchAll(PDO::FETCH_ASSOC);
foreach ($divisi_data as $d) {
    $persentase = round(($d['jml'] / $total_aktif) * 100, 1);
    echo "- {$d['divisi']}: {$d['jml']} orang ($persentase% dari aktif)\n";
}
echo "\n";

// 4. Ringkasan
echo "--- 4. RINGKASAN EKSEKUTIF ---\n";
echo "Total Karyawan Aktif: $total_aktif orang\n";
$tetap_aktif = $status_data[0]['jml'] ?? 0;
$kontrak_aktif = $status_data[1]['jml'] ?? 0;
echo "- Status TETAP: $tetap_aktif orang (" . round(($tetap_aktif / $total_aktif) * 100, 1) . "%)\n";
echo "- Status KONTRAK: $kontrak_aktif orang (" . round(($kontrak_aktif / $total_aktif) * 100, 1) . "%)\n";
echo "- Divisi Utama: " . implode(", ", array_keys(array_column($divisi_data, 'jml', 'divisi'))) . "\n";
echo "====================================================================\n";
