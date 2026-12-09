<?php
// Tabel Karyawan Aktif dengan Divisi Terisi EPINDO
// Filter: HANYA status TETAP/KONTRAK DIVAISA divisi tidak kosong
$pdo = new PDO("mysql:host=192.168.1.121;dbname=project_epindo", "kpi_readonly", "");
$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

// Query hanya karyawan aktif dengan divisi terisi
$stmt = $pdo->query("
    SELECT id, nik, nama, divisi, status, waktu_bergabung 
    FROM karyawan_all 
    WHERE status IN ('TETAP', 'KONTRAK') 
      AND divisi IS NOT NULL 
      AND divisi != '' 
    ORDER BY divisi, nama
");
$rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

$total = count($rows);

// Header tabel
echo "<h2>Tabel Karyawan Aktif dengan Divisi Terisi EPINDO</h2>";
echo "<p>Total data: $total orang (dari 190 total aktif, dengan divisi terisi)</p>";
echo "<table border='1' cellpadding='5' cellspacing='0' style='border-collapse: collapse; width: 100%; font-size: 12px;'>";
echo "<thead>";
echo "<tr style='background-color: #2e59d9; color: white;'>";
echo "<th style='width: 80px;'>No</th>";
echo "<th style='width: 120px;'>NIK</th>";
echo "<th style='width: 200px;'>Nama Karyawan</th>";
echo "<th style='width: 150px;'>Divisi</th>";
echo "<th style='width: 100px;'>Status</th>";
echo "<th style='width: 120px;'>Tgl Bergabung</th>";
echo "</tr>";
echo "</thead>";
echo "<tbody>";

$no = 1;
foreach ($rows as $r) {
    $warna = ($no % 2 == 1) ? '#f8f9fa' : 'white';
    echo "<tr style='background-color: $warna;'>";
    echo "<td style='padding: 3px;'>$no</td>";
    echo "<td style='padding: 3px; padding-right: 5px;'>{$r['nik']}</td>";
    echo "<td style='padding: 3px;'>{$r['nama']}</td>";
    echo "<td style='padding: 3px;'>{$r['divisi']}</td>";
    echo "<td style='padding: 3px;'>";
    if ($r['status'] == 'TETAP') echo "<span style='color: green; font-weight: bold;'>TETAP</span>";
    else if ($r['status'] == 'KONTRAK') echo "<span style='color: blue; font-weight: bold;'>KONTRAK</span>";
    else echo $r['status'];
    echo "</td>";
    echo "<td style='padding: 3px;'>{$r['waktu_bergabung']}</td>";
    echo "</tr>";
    $no++;
}

echo "</tbody>";
echo "</table>";

echo "<p><strong>Catatan:</strong> Menampilkan hanya karyawan aktif (TETAP/KONTRAK) dengan divisi yang terisi.</p>";
echo "<p>Data karyawan dengan divisi kosong telah di-filter (diasumsikan karyawan tidak aktif atau belum dialokasikan divisi).</p>";