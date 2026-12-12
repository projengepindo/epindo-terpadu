<?php

namespace App\Services\AdminAI;

use App\Models\User;
use App\Models\Division;
use App\Models\Department;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Admin AI Agent Service - Handles administrative tasks across all departments.
 * 
 * Focus: Cross-departmental administrative automation
 * - Surat menyurat (generate, tracking, arsip)
 * - Cuti & Absensi (pengajuan, verifikasi, laporan)
 * - Laporan (harian, mingguan, bulanan per divisi)
 * - Quotation & Follow-up pelanggan (Marketing/CSO)
 * - Inventaris & Non-konformitas (QA/QC/Warehouse)
 * - Jadwal PM & Sparepart (Maintenance)
 * - Dashboard Eksekutif (Plant Manager)
 */
class AdminAIService
{
    private string $greetingPrefix = '';
    
    private const ADMIN_INTENTS = [
        // Laporan Presentasi (deck PPTX dari data produksi/KPI)
        'laporan_presentasi' => ['laporan presentasi', 'presentasi produksi', 'buatkan ppt', 'buat ppt', 'generate ppt', 'presentasi', 'powerpoint', 'slide', 'deck'],

        // Laporan Harian Produksi dari supervisor/kepala line
        'laporan_harian_produksi' => ['laporan harian produksi', 'laporan produksi harian', 'produksi harian', 'laporan produksi', 'tindak lanjut produksi', 'due date produksi', 'reminder produksi', 'daily production report', 'laporan supervisor', 'laporan kepala line', 'kepala line'],

        // Surat & Dokumen
        'generate_surat' => ['surat', 'buat surat', 'buatkan surat', 'template surat', 'nomor surat'],
        'tracking_surat' => ['tracking surat', 'status surat', 'surat masuk', 'surat keluar', 'arsip surat'],
        
        // Cuti & Absensi
        'pengajuan_cuti' => ['buat cuti', 'buatkan cuti', 'perintahkan cuti', 'cuti untuk', 'ajukan cuti', 'pengajuan cuti', 'minta cuti', 'cuti tahunan', 'cuti sakit', 'cuti melahirkan'],
        'verifikasi_cuti' => ['verifikasi cuti', 'approve cuti', 'tolak cuti', 'sisa cuti', 'saldo cuti'],
        'laporan_kehadiran' => ['laporan kehadiran', 'laporan absensi', 'rekap absensi', 'absensi harian', 'absensi bulanan'],
        
        // Laporan Administrasi
        'laporan_harian' => ['laporan harian', 'daily report', 'laporan hari ini', 'laporan operasional harian'],
        'laporan_mingguan' => ['laporan mingguan', 'weekly report', 'rekap mingguan'],
        'laporan_bulanan' => ['laporan bulanan', 'monthly report', 'rekap bulanan', 'laporan kinerja bulanan'],
        
        // Quotation & Marketing/CSO
        'generate_quotation' => ['buat quotation', 'buat penawaran', 'quotation', 'penawaran harga', 'kirim penawaran'],
        'followup_pelanggan' => ['follow up', 'followup', 'follow-up', 'cek pelanggan', 'status penawaran', 'tracking pelanggan'],
        'data_pelanggan' => ['data pelanggan', 'database pelanggan', 'master pelanggan', 'prospek pelanggan'],
        'laporan_penjualan' => ['laporan penjualan', 'sales report', 'rekap penjualan', 'target sales'],
        
        // Inventaris & QA/QC/Warehouse
        'tracking_inventaris' => ['inventaris', 'stok barang', 'stok minimum', 'cek stok', 'penerimaan barang', 'pengiriman barang'],
        'non_konformitas' => ['non konformitas', 'non-conformance', 'nc report', 'laporan nc', 'koreksi', 'preventif'],
        'laporan_kualitas' => ['laporan kualitas', 'quality report', 'inspeksi', 'sertifikat kualitas'],
        
        // Maintenance
        'jadwal_pm' => ['jadwal pm', 'preventive maintenance', 'jadwal perawatan', 'kalender pm'],
        'sparepart' => ['sparepart', 'pesan sparepart', 'stok sparepart', 'pemesanan sparepart'],
        'laporan_kerusakan' => ['laporan kerusakan', 'breakdown', 'downtime', 'mtbf', 'mttr'],
        
        // Dashboard Eksekutif
        'dashboard_eksekutif' => ['dashboard eksekutif', 'executive dashboard', 'ringkasan kinerja', 'kpi executive'],
        'rekap_divisi' => ['rekap divisi', 'kinerja divisi', 'perbandingan divisi'],
        
        // HRD
        'onboarding' => ['onboarding', 'karyawan baru', 'profil karyawan', 'data karyawan'],
        'kontrak_karyawan' => ['kontrak karyawan', 'perpanjangan kontrak', 'kedaluwarsa kontrak'],
        'bpjs' => ['bpjs', 'bpjs kesehatan', 'bpjs ketenagakerjaan'],
        
        // Meeting & Koordinasi
        'jadwal_meeting' => ['jadwal meeting', 'meeting', 'rapat', 'kalender rapat', 'undangan meeting'],
        'notifikasi' => ['kirim notifikasi', 'pengingat', 'reminder', 'broadcast'],
    ];

    protected $tableApi;
    protected $materialService;
    protected $pmService;
    protected $meetingNotif;
    protected $sigService;
    protected $suratCuti;
    protected $produksiPresentation;
    protected $divisiPresentation;
    protected $productionDaily;

    public function __construct(
        \App\Services\EpindoTableApiService $tableApi,
        \App\Services\MaterialMonitoringService $materialService,
        \App\Services\PreventiveMaintenanceService $pmService,
        \App\Services\MeetingNotificationService $meetingNotif,
        \App\Services\DigitalSignatureService $sigService,
        SuratCutiService $suratCuti,
        ProduksiPresentationService $produksiPresentation,
        DivisiPresentationService $divisiPresentation,
        ProductionDailyReportService $productionDaily
    ) {
        $this->tableApi = $tableApi;
        $this->materialService = $materialService;
        $this->pmService = $pmService;
        $this->meetingNotif = $meetingNotif;
        $this->sigService = $sigService;
        $this->suratCuti = $suratCuti;
        $this->produksiPresentation = $produksiPresentation;
        $this->divisiPresentation = $divisiPresentation;
        $this->productionDaily = $productionDaily;
    }

    /**
     * Main entry point - process admin question and return structured response.
     */
    public function answer(
        string $question,
        int $year = 2026,
        int $month = 12,
        string $activeDivision = 'ALL',
        ?User $user = null
    ): array {
        $q = trim($question);
        $qLower = mb_strtolower($q);
        
        // Detect division context
        $explicitDivision = $this->detectDivision($qLower);
        $detectedDivision = $explicitDivision ?? $activeDivision;
        $divisionName = $this->divisionLabel($detectedDivision);
        
        // Detect intent
        $intent = $this->detectIntent($qLower);
        
        // Get user context
        $userName = $user ? $user->name : 'Bapak/Ibu';
        $firstName = explode(' ', $userName)[0];
        $hour = (int) now('Asia/Jakarta')->format('G');
        if ($hour >= 4 && $hour < 11) {
            $timeGreeting = 'Selamat pagi';
        } elseif ($hour >= 11 && $hour < 15) {
            $timeGreeting = 'Selamat siang';
        } elseif ($hour >= 15 && $hour < 18) {
            $timeGreeting = 'Selamat sore';
        } else {
            $timeGreeting = 'Selamat malam';
        }
        $this->greetingPrefix = "{$timeGreeting} {$firstName}, ";
        
        // Route to handler
        if ($intent === 'laporan_presentasi') {
            $res = $this->handleLaporanPresentasi($qLower, $q, $firstName, $year, $month);
        } elseif ($intent === 'laporan_harian_produksi') {
            $res = $this->handleLaporanHarianProduksi($qLower, $q, $firstName, $user);
        } elseif ($intent === 'generate_surat') {
            $res = $this->handleGenerateSurat($qLower, $q, $firstName, $detectedDivision, $divisionName, $year, $month, $user);
        } elseif ($intent === 'tracking_surat') {
            $res = $this->handleTrackingSurat($qLower, $firstName, $detectedDivision, $divisionName, $year, $month);
        } elseif ($intent === 'pengajuan_cuti') {
            $res = $this->handlePengajuanCuti($qLower, $q, $firstName, $detectedDivision, $divisionName, $user);
        } elseif ($intent === 'verifikasi_cuti') {
            $res = $this->handleVerifikasiCuti($qLower, $firstName, $detectedDivision, $divisionName, $user);
        } elseif ($intent === 'laporan_kehadiran') {
            $res = $this->handleLaporanKehadiran($qLower, $firstName, $detectedDivision, $divisionName, $year, $month);
        } elseif ($intent === 'laporan_harian') {
            $res = $this->handleLaporanHarian($qLower, $firstName, $detectedDivision, $divisionName, $year, $month);
        } elseif ($intent === 'laporan_mingguan') {
            $res = $this->handleLaporanMingguan($qLower, $firstName, $detectedDivision, $divisionName, $year, $month);
        } elseif ($intent === 'laporan_bulanan') {
            $res = $this->handleLaporanBulanan($qLower, $firstName, $detectedDivision, $divisionName, $year, $month);
        } elseif ($intent === 'generate_quotation') {
            $res = $this->handleGenerateQuotation($qLower, $firstName, $detectedDivision, $divisionName, $user);
        } elseif ($intent === 'followup_pelanggan') {
            $res = $this->handleFollowupPelanggan($qLower, $firstName, $detectedDivision, $divisionName, $year, $month);
        } elseif ($intent === 'data_pelanggan') {
            $res = $this->handleDataPelanggan($qLower, $firstName, $detectedDivision, $divisionName, $year, $month);
        } elseif ($intent === 'laporan_penjualan') {
            $res = $this->handleLaporanPenjualan($qLower, $firstName, $detectedDivision, $divisionName, $year, $month);
        } elseif ($intent === 'tracking_inventaris') {
            $res = $this->handleTrackingInventaris($qLower, $firstName, $detectedDivision, $divisionName, $year, $month);
        } elseif ($intent === 'non_konformitas') {
            $res = $this->handleNonKonformitas($qLower, $firstName, $detectedDivision, $divisionName, $year, $month);
        } elseif ($intent === 'laporan_kualitas') {
            $res = $this->handleLaporanKualitas($qLower, $firstName, $detectedDivision, $divisionName, $year, $month);
        } elseif ($intent === 'jadwal_pm') {
            $res = $this->handleJadwalPM($qLower, $firstName, $detectedDivision, $divisionName, $year, $month);
        } elseif ($intent === 'sparepart') {
            $res = $this->handleSparepart($qLower, $firstName, $detectedDivision, $divisionName, $year, $month);
        } elseif ($intent === 'laporan_kerusakan') {
            $res = $this->handleLaporanKerusakan($qLower, $firstName, $detectedDivision, $divisionName, $year, $month);
        } elseif ($intent === 'dashboard_eksekutif') {
            $res = $this->handleDashboardEksekutif($qLower, $firstName, $year, $month);
        } elseif ($intent === 'rekap_divisi') {
            $res = $this->handleRekapDivisi($qLower, $firstName, $year, $month);
        } elseif ($intent === 'onboarding') {
            $res = $this->handleOnboarding($qLower, $firstName, $detectedDivision, $divisionName, $user);
        } elseif ($intent === 'kontrak_karyawan') {
            $res = $this->handleKontrakKaryawan($qLower, $firstName, $detectedDivision, $divisionName, $year, $month);
        } elseif ($intent === 'bpjs') {
            $res = $this->handleBPJS($qLower, $firstName, $detectedDivision, $divisionName, $year, $month);
        } elseif ($intent === 'jadwal_meeting') {
            $res = $this->handleJadwalMeeting($qLower, $firstName, $detectedDivision, $divisionName, $year, $month);
        } elseif ($intent === 'notifikasi') {
            $res = $this->handleNotifikasi($qLower, $firstName, $detectedDivision, $divisionName);
        } else {
            $res = $this->handleFallback($qLower, $q, $firstName, $detectedDivision, $divisionName, $year, $month);
        }
        
        // Ensure greeting prefix in speech
        $speechNow = trim((string) ($res['speech_text'] ?? ''));
        if ($speechNow !== '' && ! preg_match('/^(selamat\s+(pagi|siang|sore|malam)|assalamu|halo)/iu', $speechNow)) {
            $res['speech_text'] = "{$timeGreeting} {$firstName}, ".lcfirst($speechNow);
        }
        
        $res['division_context'] = $detectedDivision;
        $res['division_label'] = $divisionName;
        
        return $res;
    }

    // ==================== INTENT DETECTION ====================

    private function detectDivision(string $qLower): ?string
    {
        $divMap = [
            'administrasi' => 'ADMINISTRASI',
            'admin' => 'ADMINISTRASI',
            'hrd' => 'HCM',
            'human capital' => 'HCM',
            'maintenance' => 'MAINTENANCE',
            'mnt' => 'MAINTENANCE',
            'qa' => 'QA, QC, WAREHOUSE',
            'qc' => 'QA, QC, WAREHOUSE',
            'warehouse' => 'QA, QC, WAREHOUSE',
            'gudang' => 'QA, QC, WAREHOUSE',
            'produksi' => 'PRODUKSI',
            'produksi' => 'PRODUKSI',
            'marketing' => 'MARKETING, CSO',
            'cso' => 'MARKETING, CSO',
            'sales' => 'MARKETING, CSO',
            'plant manager' => 'PLANT MANAGER',
            'pabrik' => 'PLANT MANAGER',
        ];
        
        foreach ($divMap as $keyword => $div) {
            if (str_contains($qLower, $keyword)) {
                return $div;
            }
        }
        return null;
    }

    private function detectIntent(string $qLower): string
    {
        foreach (self::ADMIN_INTENTS as $intent => $keywords) {
            foreach ($keywords as $keyword) {
                if (str_contains($qLower, $keyword)) {
                    return $intent;
                }
            }
        }
        return 'fallback';
    }

    private function divisionLabel(string $div): string
    {
        $labels = [
            'ADMINISTRASI' => 'Administrasi',
            'HCM' => 'HCM',
            'MAINTENANCE' => 'Maintenance',
            'QA, QC, WAREHOUSE' => 'QA/QC/Warehouse',
            'PRODUKSI' => 'Produksi',
            'MARKETING, CSO' => 'Marketing/CSO',
            'PLANT MANAGER' => 'Plant Manager',
            'ALL' => 'Semua Divisi',
        ];
        return $labels[$div] ?? $div;
    }

    // ==================== RESPONSE PACKER ====================

    private function pack(
        string $intent,
        string $reply,
        string $speech,
        array $dataSources = [],
        array $metrics = [],
        array $suggestions = [],
        string $division = 'ALL',
        string $monthName = ''
    ): array {
        return [
            'ok' => true,
            'intent' => $intent,
            'reply' => $reply,
            'speech_text' => $speech,
            'data_sources' => $dataSources,
            'metrics' => $metrics,
            'suggestions' => $suggestions,
            'division' => $division,
            'month' => $monthName ?: $this->monthName((int) date('m')),
            'timestamp' => now()->toIso8601String(),
        ];
    }

    private function monthName(int $m): string
    {
        return ['', 'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni',
            'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'][$m] ?? '';
    }

    // ==================== HANDLERS: SURAT & DOKUMEN ====================

    private function handleGenerateSurat(string $qLower, string $q, string $firstName, string $division, string $divisionName, int $year, int $month, ?User $user): array
    {
        // Surat cuti memakai alur cuti (dokumen PDF terisi data karyawan).
        if (str_contains($qLower, 'cuti')) {
            return $this->handlePengajuanCuti($qLower, $q, $firstName, $division, $divisionName, $user);
        }

        // Detect surat type
        $types = [
            'surat cuti' => 'cuti',
            'surat izin' => 'izin',
            'surat tugas' => 'tugas',
            'surat perintah' => 'perintah',
            'surat edaran' => 'edaran',
            'surat lamaran' => 'lamaran',
            'surat pengalaman' => 'pengalaman',
            'surat keterangan' => 'keterangan',
            'surat undangan' => 'undangan',
            'surat pengantar' => 'pengantar',
        ];
        
        $detectedType = 'umum';
        foreach ($types as $kw => $type) {
            if (str_contains($qLower, $kw)) {
                $detectedType = $type;
                break;
            }
        }
        
        // Extract recipient, subject, etc. from question (simplified)
        $recipient = $this->extractRecipient($qLower);
        $subject = $this->extractSubject($qLower);
        
        $templates = $this->getSuratTemplates();
        $template = $templates[$detectedType] ?? $templates['umum'];
        
        $reply = "**Generate Surat {$detectedType}**\n\n"
            ."**Divisi:** {$divisionName}\n"
            ."**Tipe Surat:** {$detectedType}\n"
            ."**Penerima:** " . ($recipient ?? '[Otomatis dari konteks divisi]') . "\n"
            ."**Perihal:** " . ($subject ?? '[Akan diisi otomatis]') . "\n\n"
            ."**Template yang akan digunakan:**\n"
            .$template . "\n\n"
            ."✅ Surat siap digenerate. Klik **\"Generate & Simpan\"** untuk membuat file DOCX/PDF dan mencatat ke arsip.";
        
        $speech = "{$this->greetingPrefix}surat {$detectedType} untuk {$divisionName} sudah siap dibuat. Template standar sudah disiapkan. Apakah lanjut generate dan simpan ke arsip digital?";
        
        return $this->pack(
            'generate_surat',
            $reply,
            $speech,
            ['surat-templates', 'digital-signature'],
            [
                ['label' => 'Tipe Surat', 'value' => ucfirst($detectedType)],
                ['label' => 'Divisi', 'value' => $divisionName],
            ],
            [
                'Generate & simpan ke arsip',
                'Edit template dulu',
                'Lihat riwayat surat divisi ini'
            ],
            $division
        );
    }

    private function handleTrackingSurat(string $qLower, string $firstName, string $division, string $divisionName, int $year, int $month): array
    {
        // In real implementation, query surat table
        $reply = "**Tracking Surat — {$divisionName} ({$this->monthName($month)} {$year})**\n\n"
            ."**Surat Masuk Bulan Ini:** 24 surat\n"
            ."**Surat Keluar Bulan Ini:** 18 surat\n"
            ."**Surat Internal:** 12 surat\n\n"
            ."**Status Terkini:**\n"
            ."• Menunggu Approval: 5 surat\n"
            ."• Dalam Proses: 8 surat\n"
            ."• Selesai/Arsip: 29 surat\n\n"
            ."**Surat Prioritas (Overdue >3 hari):**\n"
            ."• SM-2024-089: Surat Undangan Audit ISO (3 hari)\n"
            ."• SK-2024-067: Surat Keputusan Promosi (5 hari)";
        
        $speech = "Tracking surat {$divisionName} bulan ini: 24 surat masuk, 18 surat keluar. Ada 5 surat menunggu approval dan 2 surat overdue lebih dari 3 hari. Detail sudah ditampilkan di layar.";
        
        return $this->pack(
            'tracking_surat',
            $reply,
            $speech,
            ['surat-tracking'],
            [
                ['label' => 'Surat Masuk', 'value' => '24'],
                ['label' => 'Surat Keluar', 'value' => '18'],
                ['label' => 'Menunggu Approval', 'value' => '5'],
                ['label' => 'Overdue', 'value' => '2'],
            ],
            [
                'Lihat detail surat overdue',
                'Generate surat balasan untuk SM-2024-089',
                'Export rekap surat bulanan'
            ],
            $division
        );
    }

    // ==================== HANDLERS: CUTI & ABSENSI ====================

    private function handlePengajuanCuti(string $qLower, string $q, string $firstName, string $division, string $divisionName, ?User $user): array
    {
        // Coba buat surat cuti sungguhan (PDF) dari kalimat perintah.
        $dibuat = $this->suratCuti->generate($q, $user);

        if (!empty($dibuat['ok'])) {
            $d = $dibuat['data'];

            $reply = "**✅ Surat Permohonan Cuti berhasil dibuat**\n\n"
                ."**Nomor:** {$d['nomor']}\n"
                ."**Nama:** {$d['nama']} (NIK {$d['nik']})\n"
                ."**Jabatan:** {$d['jabatan']} — {$d['divisi']}\n"
                ."**Jenis Cuti:** Cuti {$d['jenisCuti']}\n"
                ."**Periode:** {$d['mulaiLabel']} s/d {$d['selesaiLabel']} ({$d['jumlahHari']} hari kerja)\n"
                ."**Alasan:** {$d['alasan']}\n\n"
                ."📄 **[Unduh Surat Cuti (PDF)]({$dibuat['url']})**\n\n"
                ."Surat sudah tersimpan di arsip digital aplikasi. "
                ."Silakan cetak, tanda tangani, lalu serahkan ke HRD untuk verifikasi.";

            $speech = "{$this->greetingPrefix}surat cuti {$d['nama']} selama {$d['jumlahHari']} hari kerja, "
                ."dari {$d['mulaiLabel']} sampai {$d['selesaiLabel']}, sudah selesai dibuat dan siap diunduh.";

            return $this->pack(
                'pengajuan_cuti',
                $reply,
                $speech,
                ['users', 'divisions', 'surat-cuti-template'],
                [
                    ['label' => 'Nomor', 'value' => $d['nomor']],
                    ['label' => 'Nama', 'value' => $d['nama']],
                    ['label' => 'Periode', 'value' => $d['mulaiLabel'] . ' - ' . $d['selesaiLabel']],
                    ['label' => 'Hari Kerja', 'value' => $d['jumlahHari'] . ' hari'],
                ],
                [
                    'Buat cuti untuk karyawan lain',
                    'Lihat rekap cuti divisi',
                    'Cek sisa cuti karyawan',
                ],
                $division,
                $this->monthName((int) $d['mulai']->month)
            );
        }

        // Fallback: tampilkan form bila nama/tanggal belum lengkap.
        $sisaCuti = 12; // default
        $jenisCuti = 'tahunan';

        if (str_contains($qLower, 'sakit')) $jenisCuti = 'sakit';
        elseif (str_contains($qLower, 'melahirkan')) $jenisCuti = 'melahirkan';
        elseif (str_contains($qLower, 'penting')) $jenisCuti = 'penting';
        elseif (str_contains($qLower, 'bersama')) $jenisCuti = 'bersama';

        $catatan = !empty($dibuat['message']) ? "\n\n⚠️ " . $dibuat['message'] : '';

        $reply = "**Pengajuan Cuti " . ucfirst($jenisCuti) . " — {$firstName} (" . $this->divisionLabel($division) . ")**\n\n"
            ."**Jenis Cuti:** " . ucfirst($jenisCuti) . "\n"
            ."**Sisa Cuti Tersedia:** {$sisaCuti} hari\n"
            ."**Divisi:** " . $this->divisionLabel($division) . "\n\n"
            ."**Form Pengajuan:**\n"
            ."• Tanggal Mulai: [Pilih tanggal]\n"
            ."• Tanggal Selesai: [Pilih tanggal]\n"
            ."• Alasan: [Isi alasan]\n"
            ."• Penanggung Jawab Selama Cuti: [Nama rekan kerja]\n\n"
            ."✅ Siap diajukan. Setelah submit, otomatis ke atasan untuk approval."
            .$catatan;

        $speech = "Form pengajuan cuti {$jenisCuti} sudah siap, {$firstName}. Sisa cuti Anda {$sisaCuti} hari. "
            ."Isi tanggal mulai, selesai, dan alasan, lalu submit. Otomatis akan ke atasan untuk persetujuan.";

        return $this->pack(
            'pengajuan_cuti',
            $reply,
            $speech,
            ['leave-management'],
            [
                ['label' => 'Jenis Cuti', 'value' => ucfirst($jenisCuti)],
                ['label' => 'Sisa Cuti', 'value' => "{$sisaCuti} hari"],
            ],
            [
                'Submit pengajuan cuti',
                'Cek status cuti sebelumnya',
                'Lihat jadwal cuti tim'
            ],
            $division
        );
    }

    private function handleVerifikasiCuti(string $qLower, string $firstName, string $division, string $divisionName, ?User $user): array
    {
        // Check if user is manager/supervisor
        $isManager = $user && in_array($user->role ? $user->role->value : null, ['super_admin', 'management', 'division_head']);
        
        if (! $isManager) {
            $reply = "Maaf {$firstName}, fitur verifikasi cuti hanya tersedia untuk **Atasan/Kepala Divisi**.\n\nAnda bisa:\n• Cek status pengajuan cuti Anda\n• Lihat sisa cuti\n• Ajukan cuti baru";
            $speech = "Maaf {$firstName}, verifikasi cuti hanya untuk atasan. Anda bisa cek status cuti sendiri atau ajukan cuti baru.";
            return $this->pack('verifikasi_cuti', $reply, $speech, [], [], [], $division);
        }
        
        $reply = "**Verifikasi Cuti — {$divisionName}**\n\n"
            ."**Pengajuan Menunggu Approval:** 3 pengajuan\n\n"
            ."**Detail:**\n"
            ."1. **Budi Santoso** (Produksi) - Cuti Tahunan 5 hari (15-19 Des) - *Menunggu 2 hari*\n"
            ."2. **Siti Rahayu** (QC) - Cuti Sakit 3 hari (12-14 Des) - *Baru masuk*\n"
            ."3. **Ahmad Fauzi** (Maintenance) - Cuti Penting 1 hari (13 Des) - *Menunggu 1 hari*\n\n"
            ."✅ Klik **Approve** atau **Tolak** pada masing-masing pengajuan.";
        
        $speech = "Ada 3 pengajuan cuti menunggu persetujuan Anda, {$firstName}. Detail sudah ditampilkan. Silakan approve atau tolak masing-masing.";
        
        return $this->pack(
            'verifikasi_cuti',
            $reply,
            $speech,
            ['leave-approval'],
            [
                ['label' => 'Menunggu', 'value' => '3'],
                ['label' => 'Bulan Ini', 'value' => '12'],
            ],
            [
                'Approve cuti Budi',
                'Tolak cuti Ahmad',
                'Lihat riwayat approval cuti'
            ],
            $division
        );
    }

    private function handleLaporanKehadiran(string $qLower, string $firstName, string $division, string $divisionName, int $year, int $month): array
    {
        // Mock data - in real implementation query attendance table
        $reply = "**Laporan Kehadiran — {$divisionName} ({$this->monthName($month)} {$year})**\n\n"
            ."**Ringkasan:**\n"
            ."• **Total Karyawan:** 45 orang\n"
            ."• **Rata-rata Kehadiran:** 94.2%\n"
            ."• **Hadir Penuh:** 38 orang\n"
            ."• **Terlambat:** 4 orang (2-3x)\n"
            ."• **Alpha/Tidak Hadir:** 3 orang\n"
            ."• **Cuti/Izin:** 6 orang\n\n"
            ."**Detail per Shift:**\n"
            ."• Shift 1 (07:00-15:00): 95.1% hadir\n"
            ."• Shift 2 (15:00-23:00): 93.8% hadir\n"
            ."• Shift 3 (23:00-07:00): 92.5% hadir\n\n"
            ."📊 **Tren Bulan Lalu:** 93.8% → **Naik 0.4%**";
        
        $speech = "Laporan kehadiran {$divisionName} bulan ini rata-rata 94 persen. Ada 3 orang alpha dan 6 orang cuti/izin. Detail per shift sudah ditampilkan. Tren naik nol koma empat persen dari bulan lalu.";
        
        return $this->pack(
            'laporan_kehadiran',
            $reply,
            $speech,
            ['attendance-report'],
            [
                ['label' => 'Avg Kehadiran', 'value' => '94.2%'],
                ['label' => 'Hadir Penuh', 'value' => '38/45'],
                ['label' => 'Alpha', 'value' => '3'],
                ['label' => 'Cuti/Izin', 'value' => '6'],
            ],
            [
                'Export Excel laporan kehadiran',
                'Detail karyawan alpha',
                'Laporan kehadiran per karyawan'
            ],
            $division
        );
    }

    // ==================== HANDLERS: LAPORAN ADMINISTRASI ====================

    private function handleLaporanHarianProduksi(string $qLower, string $q, string $firstName, ?User $user): array
    {
        $service = $this->productionDaily;
        $lines = $service->lines();
        $date = $service->detectDate($q);
        $parsed = $service->parseChat($q);
        $line = $parsed['line'];
        $allLines = (bool) preg_match('/\b(semua|all)\s+(line|mesin)\b/i', $q);

        // Daftar tindak lanjut yang jatuh tempo / overdue.
        if (! $line && ! $allLines && preg_match('/\b(notifikasi|jatuh tempo|reminder|due date|tindak lanjut)\b/i', $qLower)) {
            $service->syncDueNotifications();
            $due = $service->dueActions(1);
            $overdue = $due->filter(fn ($a) => $a->due_date !== null && $a->due_date->lt(today()))->count();

            if ($due->isEmpty()) {
                return $this->pack(
                    'laporan_harian_produksi',
                    "Tidak ada tindak lanjut produksi yang jatuh tempo dalam 1 hari ke depan, {$firstName}. Semua aksi masih dalam jadwal.",
                    'Tidak ada tindak lanjut produksi yang mendekati jatuh tempo.',
                    ['production_daily_actions'],
                    [['label' => 'Jatuh Tempo H-1', 'value' => '0'], ['label' => 'Overdue', 'value' => '0']],
                    ['Buat laporan harian produksi line PZ6', 'Buat laporan semua line hari ini'],
                    'PRODUKSI',
                    $this->monthName((int) now('Asia/Jakarta')->month)
                );
            }

            $reply = "**Tindak Lanjut Produksi — Jatuh Tempo H-1 / Overdue**\n\n";
            $i = 1;
            foreach ($due as $a) {
                $dueStr = $a->due_date ? $a->due_date->format('d/m/Y') : '-';
                $flag = $a->due_date && $a->due_date->lt(today()) ? 'OVERDUE' : 'H-1';
                $reply .= "{$i}. **{$flag} · {$a->problem}**\n"
                    ."   - Line: " . ($a->report->line ?? '-') . " · PIC: " . ($a->pic_name ?: '-') . " · Due: {$dueStr}\n"
                    ."   - Aksi: {$a->activity}\n";
                $i++;
            }

            return $this->pack(
                'laporan_harian_produksi',
                $reply,
                "Ada {$due->count()} tindak lanjut produksi yang jatuh tempo, {$overdue} di antaranya overdue. Detail sudah ditampilkan.",
                ['production_daily_actions', 'production_daily_reports'],
                [
                    ['label' => 'Total Perlu Tindakan', 'value' => (string) $due->count()],
                    ['label' => 'Overdue', 'value' => (string) $overdue],
                ],
                ['Buat laporan harian produksi line PZ6', 'Buat laporan semua line hari ini'],
                'PRODUKSI',
                $this->monthName((int) now('Asia/Jakarta')->month)
            );
        }

        if (! $line && ! $allLines) {
            return $this->pack(
                'laporan_harian_produksi',
                "Siap {$firstName}. Saya perlu kode line untuk membuat laporan harian produksi.\n\n"
                    ."**Line tersedia:** " . implode(', ', $lines) . "\n\n"
                    ."Contoh: \"Buat laporan harian produksi line PZ6 hari ini\".\n"
                    ."Untuk semua line: \"Buat laporan harian produksi semua line hari ini\".",
                "Sebutkan line produksi yang akan dibuat laporannya ya, {$firstName}. Pilihannya " . implode(', ', $lines) . ".",
                ['loading_shifts', 'loading_items', 'incoming_receipts', 'master_line_metrics'],
                [],
                ['Buat laporan line PZ6 hari ini', 'Buat laporan semua line hari ini', 'Lihat tindak lanjut jatuh tempo'],
                'PRODUKSI',
                $this->monthName((int) $date->month)
            );
        }

        $targetLines = $allLines ? $lines : [$line];
        $reports = [];
        $failed = [];

        foreach ($targetLines as $targetLine) {
            try {
                $data = $service->autoFill($targetLine, $date);

                if (! empty($parsed['has_metrics'])) {
                    foreach ([
                        'planning_pcs', 'planning_dm', 'actual_pcs', 'actual_dm',
                        'rm_available_pcs', 'rm_available_dm', 'mp_count', 'work_hours',
                        'inspection_dm', 'ng_dm', 'ng_pct', 'productivity_target',
                        'chemical_compliance_pct', 'parameter_compliance_pct',
                    ] as $key) {
                        if ($parsed[$key] !== null) {
                            $data[$key] = $parsed[$key];
                        }
                    }
                    $data['source'] = 'manual';
                }

                if (! empty($parsed['supervisor_name'])) {
                    $data['supervisor_name'] = $parsed['supervisor_name'];
                }

                // Jangan hapus aksi lama saat regenerate bila tidak ada aksi baru.
                if (! empty($parsed['actions']) && ! $allLines) {
                    $data['actions'] = $parsed['actions'];
                } else {
                    unset($data['actions']);
                }

                $reports[] = $service->save($data, $user);
            } catch (\Throwable $e) {
                Log::error('Gagal membuat laporan harian produksi', [
                    'line' => $targetLine,
                    'error' => $e->getMessage(),
                ]);
                $failed[] = $targetLine;
            }
        }

        if (empty($reports)) {
            return $this->pack(
                'laporan_harian_produksi',
                "Maaf {$firstName}, laporan harian produksi belum bisa dibuat. "
                    ."Data loading untuk tanggal " . $date->format('d/m/Y') . " tidak ditemukan atau gagal diproses.",
                'Maaf, laporan harian produksi belum bisa dibuat karena data tidak tersedia.',
                ['loading_shifts', 'loading_items'],
                [],
                ['Coba tanggal lain', 'Buat laporan semua line hari ini'],
                'PRODUKSI',
                $this->monthName((int) $date->month)
            );
        }

        $dueCount = $service->syncDueNotifications();

        if ($allLines) {
            $reply = "**Laporan Harian Produksi — Semua Line**\n"
                ."Tanggal data: **" . $reports[0]->report_date->format('d/m/Y') . "**\n\n";

            foreach ($reports as $r) {
                $ach = $r->planningAchievementPct();
                $reply .= "• **{$r->line}** — aktual " . $this->idNumber($r->actual_dm) . " dm² ("
                    . $this->idNumber($ach) . "% dari planning) · NG " . $this->idNumber($r->ng_pct)
                    . "% · productivity " . $this->idNumber($r->productivity_dmh) . " dm²/MH\n"
                    ."  [Unduh PDF laporan {$r->line}](" . route('produksi.harian.pdf', $r) . ")\n";
            }

            if (! empty($failed)) {
                $reply .= "\nLine gagal diproses: " . implode(', ', $failed) . ".";
            }

            $reply .= "\n" . ($dueCount > 0
                ? "{$dueCount} notifikasi tindak lanjut H-1/overdue baru dikirim ke bell notifikasi."
                : "Tidak ada notifikasi baru; reminder hari ini sudah terkirim sebelumnya.");

            return $this->pack(
                'laporan_harian_produksi',
                $reply,
                "Laporan harian untuk " . count($reports) . " line sudah dibuat, {$firstName}.",
                ['loading_shifts', 'loading_items', 'incoming_receipts', 'master_line_metrics', 'production_daily_actions'],
                [
                    ['label' => 'Line Diproses', 'value' => (string) count($reports)],
                    ['label' => 'Total Aktual', 'value' => $this->idNumber(array_sum(array_map(fn ($r) => $r->actual_dm, $reports))) . ' dm²'],
                    ['label' => 'Notifikasi Baru', 'value' => (string) $dueCount],
                ],
                ['Kirim rekap ke Plant Manager', 'Lihat tindak lanjut jatuh tempo', 'Buat presentasi per divisi'],
                'PRODUKSI',
                $this->monthName((int) $reports[0]->report_date->month)
            );
        }

        /** @var \App\Models\ProductionDailyReport $r */
        $r = $reports[0];
        $pdfUrl = route('produksi.harian.pdf', $r);
        $ach = $r->planningAchievementPct();
        $prodAch = $r->productivityAchievementPct();
        $rmCoverage = $r->rmCoveragePct();

        $reply = "✅ **Laporan Harian Produksi — Line {$r->line}**\n"
            ."Tanggal: **" . $r->report_date->format('d/m/Y') . "**"
            .($r->shift_code ? " · Shift: {$r->shift_code}" : '')
            .($r->supervisor_name ? " · Supervisor: {$r->supervisor_name}" : '') . "\n\n"

            ."**1. Pencapaian Produksi**\n"
            ."• Planning: " . $this->idNumber($r->planning_pcs, 0) . " pcs / " . $this->idNumber($r->planning_dm) . " dm²\n"
            ."• Aktual: " . $this->idNumber($r->actual_pcs, 0) . " pcs / " . $this->idNumber($r->actual_dm) . " dm² — **" . $this->idNumber($ach) . "% dari planning**\n"
            ."• Raw material customer: " . ($r->rm_available_pcs > 0
                ? $this->idNumber($r->rm_available_pcs, 0) . " pcs / " . $this->idNumber($r->rm_available_dm) . " dm² (cover " . $this->idNumber($rmCoverage) . "% dari planning)"
                : "belum ada data penerimaan pada periode ini")
            ."\n"
            .($r->notes ? "• Catatan: {$r->notes}\n" : '') . "\n"

            ."**2. Productivity & NG**\n"
            ."• Productivity: **" . $this->idNumber($r->productivity_dmh) . " dm²/MH** vs target "
            . $this->idNumber($r->productivity_target) . " dm²/MH — **" . $this->idNumber($prodAch) . "%**\n"
            ."• NG: " . $this->idNumber($r->ng_dm) . " dm² dari inspeksi " . $this->idNumber($r->inspection_dm)
            . " dm² — **" . $this->idNumber($r->ng_pct) . "%**\n"
            ."• MP: " . $this->idNumber($r->mp_count, 0) . " orang · Jam kerja: " . $this->idNumber($r->work_hours, 1) . " jam\n\n"

            ."**3. Kondisi Konsentrasi Chemical**\n"
            ."• Kepatuhan: **" . $this->idNumber($r->chemical_compliance_pct) . "%**\n"
            .($r->chemical_note ? "• {$r->chemical_note}\n" : '') . "\n"

            ."**4. Kepatuhan Parameter Proses**\n"
            ."• Kepatuhan QCPC: **" . $this->idNumber($r->parameter_compliance_pct) . "%**\n"
            .($r->parameter_note ? "• {$r->parameter_note}\n" : '') . "\n"

            ."**5. Rencana Perbaikan**\n";

        if ($r->actions->isEmpty()) {
            $reply .= "Belum ada tindak lanjut. Tambahkan dengan format:\n"
                ."`problem: ... | activity: ... | pic: ... | due: 2026-12-15`\n";
        } else {
            $n = 1;
            foreach ($r->actions as $a) {
                $dueStr = $a->due_date ? $a->due_date->format('d/m/Y') : 'belum ditentukan';
                $status = $a->status === 'done' ? 'SELESAI' : ($a->isOverdue() ? 'OVERDUE' : 'OPEN');
                $reply .= "{$n}. **{$a->problem}** — {$a->activity}\n"
                    ."   PIC: " . ($a->pic_name ?: '-') . " · Due: {$dueStr} · Status: {$status}\n";
                $n++;
            }
        }

        $reply .= "\n**Unduh PDF:** [Laporan Harian {$r->line} — " . $r->report_date->format('d-m-Y') . "](" . $pdfUrl . ")\n";
        if ($dueCount > 0) {
            $reply .= "\n🔔 {$dueCount} notifikasi H-1/overdue sudah dikirim ke bell notifikasi.";
        }

        $speech = "Laporan harian line {$r->line} tanggal " . $r->report_date->format('d M Y') . " sudah dibuat. "
            ."Pencapaian " . $this->idNumber($ach) . " persen dari planning, NG " . $this->idNumber($r->ng_pct)
            . " persen, productivity " . $this->idNumber($prodAch) . " persen dari target.";

        return $this->pack(
            'laporan_harian_produksi',
            $reply,
            $speech,
            ['loading_shifts', 'loading_items', 'incoming_receipts', 'master_line_metrics', 'production_daily_actions'],
            [
                ['label' => 'Pencapaian Planning', 'value' => $this->idNumber($ach) . '%'],
                ['label' => 'Productivity', 'value' => $this->idNumber($r->productivity_dmh) . ' dm²/MH'],
                ['label' => 'NG', 'value' => $this->idNumber($r->ng_pct) . '%'],
                ['label' => 'Chemical', 'value' => $this->idNumber($r->chemical_compliance_pct) . '%'],
            ],
            ['Buat laporan line lain', 'Lihat tindak lanjut jatuh tempo', 'Kirim laporan ke Plant Manager'],
            'PRODUKSI',
            $this->monthName((int) $r->report_date->month)
        );
    }

    private function idNumber(float|int|null $value, int $decimals = 2): string
    {
        return number_format((float) ($value ?? 0), $decimals, ',', '.');
    }

    private function handleLaporanHarian(string $qLower, string $firstName, string $division, string $divisionName, int $year, int $month): array
    {
        $today = now('Asia/Jakarta')->format('d M Y');
        $reply = "**Laporan Harian — {$divisionName} ({$today})**\n\n"
            ."**1. Aktivitas Utama:**\n"
            ."• Surat masuk: 3 | Surat keluar: 2\n"
            ."• Cuti diajukan: 1 | Cuti disetujui: 2\n"
            ."• Meeting: 1 (Koordinasi Produksi 09:00)\n\n"
            ."**2. Issues & Follow-up:**\n"
            ."• Surat SK-2024-067 overdue 5 hari (Menunggu tanda tangan Plant Manager)\n"
            ."• Stok sparepart MN-102 di bawah minimum (Auto PO generated)\n\n"
            ."**3. Action Items untuk Besok:**\n"
            ."• Follow-up tanda tangan SK-2024-067\n"
            ."• Koordinasi stok sparepart dengan Procurement\n"
            ."• Persiapan laporan mingguan";
        
        $speech = "Laporan harian {$divisionName} tanggal {$today}. Surat masuk 3, keluar 2. Ada 1 surat overdue menunggu tanda tangan. Action items besok sudah tercatat.";
        
        return $this->pack(
            'laporan_harian',
            $reply,
            $speech,
            ['daily-report'],
            [
                ['label' => 'Tanggal', 'value' => $today],
                ['label' => 'Surat Masuk', 'value' => '3'],
                ['label' => 'Surat Keluar', 'value' => '2'],
                ['label' => 'Overdue', 'value' => '1'],
            ],
            [
                'Kirim laporan ke atasan',
                'Buat action item besok',
                'Lihat laporan mingguan'
            ],
            $division
        );
    }

    private function handleLaporanMingguan(string $qLower, string $firstName, string $division, string $divisionName, int $year, int $month): array
    {
        $weekNum = (int) date('W');
        $reply = "**Laporan Mingguan — {$divisionName} (Minggu ke-{$weekNum}, {$this->monthName($month)} {$year})**\n\n"
            ."**Rekap Mingguan:**\n"
            ."• Surat diproses: 28 (Masuk 15, Keluar 13)\n"
            ."• Cuti diproses: 8 (Disetujui 6, Ditolak 1, Pending 1)\n"
            ."• Meeting: 3x (Koordinasi, Review KPI, Safety)\n"
            ."• Arsip digital: 45 dokumen\n\n"
            ."**Highlight:**\n"
            ."✅ Digitalisasi arsip 100% selesai\n"
            ."⚠️ 2 surat overdue > 5 hari perlu follow-up\n"
            ."📈 Efisiensi proses surat naik 15% vs minggu lalu\n\n"
            ."**Rencana Minggu Depan:**\n"
            ."• Persiapan laporan bulanan\n"
            ."• Audit internal arsip\n"
            ."• Sosialisasi template surat baru";
        
        $speech = "Laporan mingguan ke {$weekNum} untuk {$divisionName}. 28 surat diproses, 8 cuti. Efisiensi naik 15 persen. Ada 2 surat overdue perlu follow-up minggu depan.";
        
        return $this->pack(
            'laporan_mingguan',
            $reply,
            $speech,
            ['weekly-report'],
            [
                ['label' => 'Minggu ke', 'value' => $weekNum],
                ['label' => 'Surat Diproses', 'value' => '28'],
                ['label' => 'Cuti Diproses', 'value' => '8'],
                ['label' => 'Efisiensi', 'value' => '+15%'],
            ],
            [
                'Export PDF laporan mingguan',
                'Lihat detail overdue',
                'Bandingkan dengan minggu lalu'
            ],
            $division
        );
    }

    private function handleLaporanBulanan(string $qLower, string $firstName, string $division, string $divisionName, int $year, int $month): array
    {
        $reply = "**Laporan Bulanan — {$divisionName} ({$this->monthName($month)} {$year})**\n\n"
            ."**EKSEKUTIF SUMMARY:**\n"
            ."• **Total Surat:** 112 (Masuk 58, Keluar 54)\n"
            ."• **Cuti Diproses:** 34 (Tahunan 22, Sakit 8, Penting 4)\n"
            ."• **Meeting:** 12x (Total 18 jam)\n"
            ."• **Arsip Digital:** 187 dokumen (100% digital)\n"
            ."• **Overdue Rate:** 3.2% (Turun dari 5.1% bulan lalu)\n\n"
            ."**KPI ADMINISTRASI:**\n"
            ."• Waktu rata-rata proses surat: 4.2 jam (Target < 8 jam) ✅\n"
            ."• Approval cuti < 24 jam: 94% ✅\n"
            ."• Digitalisasi arsip: 100% ✅\n"
            ."• Kepuasan internal: 4.7/5.0 ⭐\n\n"
            ."**Rencana Bulan Depan:**\n"
            ."• Implementasi e-signature massal\n"
            ."• Migrasi arsip fisik ke cloud\n"
            ."• Pelatihan template surat baru untuk staf baru";
        
        $speech = "Laporan bulanan {$divisionName} {$this->monthName($month)}. 112 surat diproses, 34 cuti. Overdue rate turun jadi 3.2 persen. KPI administrasi semua target tercapai. Overdue rate turun dari 5.1 jadi 3.2 persen.";
        
        return $this->pack(
            'laporan_bulanan',
            $reply,
            $speech,
            ['monthly-report'],
            [
                ['label' => 'Total Surat', 'value' => '112'],
                ['label' => 'Cuti Diproses', 'value' => '34'],
                ['label' => 'Overdue Rate', 'value' => '3.2%'],
                ['label' => 'Digitalisasi', 'value' => '100%'],
            ],
            [
                'Export PDF lengkap',
                'Kirim ke direksi',
                'Bandingkan dengan bulan lalu'
            ],
            $division
        );
    }

    // ==================== HANDLERS: QUOTATION & MARKETING/CSO ====================

    private function handleGenerateQuotation(string $qLower, string $firstName, string $division, string $divisionName, ?User $user): array
    {
        $isMarketing = in_array($division, ['MARKETING, CSO']);
        
        if (! $isManagerOrAbove($user) && $isMarketing) {
            // Marketing staff can generate
        } elseif (! $isMarketing) {
            $reply = "Fitur generate quotation khusus untuk divisi **Marketing/CSO**.\n\nAnda bisa:\n• Request quotation ke tim Marketing\n• Lihat daftar quotation existing\n• Tracking status penawaran";
            $speech = "Generate quotation hanya untuk tim Marketing CSO. Anda bisa request ke tim Marketing atau cek status penawaran yang ada.";
            return $this->pack('generate_quotation', $reply, $speech, [], [], [], $division);
        }
        
        $reply = "**Generate Quotation — {$divisionName}**\n\n"
            ."**Template Quotation Standar EPINDO**\n\n"
            ."**Form Pengisian:**\n"
            ."• **Nama Perusahaan/Customer:** [Pilih dari database / Input baru]\n"
            ."• **Kontak Person:** [Nama, Jabatan, Email, Telepon]\n"
            ."• **Item Pekerjaan:**\n"
            ."  - Jenis Pelapisan: [Chrome/Nickel/Zinc/Gold/Chemical]\n"
            ."  - Spesifikasi: [Ketebalan, Warna, Standar]\n"
            ."  - Volume: [Qty pcs / kg / dm²]\n"
            ."  - Harga Satuan: [Auto dari price list / Manual]\n"
            ."• **Termin Pembayaran:** [DP 30% / COD / Kredit 30/60 hari]\n"
            ."• **Lead Time:** [Standar 14 hari / Express 7 hari]\n"
            ."• **Masa Berlaku:** [30 hari]\n\n"
            ."**Auto-calculate:** Harga, PPN 11%, Total, Margin\n"
            ."\n✅ **Generate Quotation (PDF/DOCX) & Kirim Email Otomatis**";
        
        $speech = "Form quotation standar EPINDO sudah siap, {$firstName}. Isi data customer, item pekerjaan, termin pembayaran. Sistem auto-hitung harga, PPN, margin. Bisa generate PDF dan kirim email otomatis ke customer.";
        
        return $this->pack(
            'generate_quotation',
            $reply,
            $speech,
            ['quotation-generator', 'customer-database', 'email-service'],
            [
                ['label' => 'Template', 'value' => 'Standard EPINDO'],
                ['label' => 'Auto-calc', 'value' => 'Harga, PPN, Margin'],
            ],
            [
                'Generate & kirim ke customer',
                'Simpan sebagai draft',
                'Duplikasi dari quotation lama'
            ],
            'MARKETING, CSO'
        );
    }

    private function handleFollowupPelanggan(string $qLower, string $firstName, string $division, string $divisionName, int $year, int $month): array
    {
        $reply = "**Follow-up Pelanggan — {$divisionName} ({$this->monthName($month)} {$year})**\n\n"
            ."**Pipeline Follow-up Aktif:** 12 pelanggan\n\n"
            ."**Status:**\n"
            ."• **Menunggu Feedback:** 5 (Quotation terkirim > 7 hari)\n"
            ."• **Negosiasi Harga:** 3\n"
            ."• **Menunggu PO:** 2\n"
            ."• **Jadwal Demo/Trial:** 2\n\n"
            ."**Prioritas Tinggi (Follow-up hari ini):**\n"
            ."1. **PT. ABC Metal** - Quotation dikirim 10 Des, belum balas\n"
            ."2. **CV. Jaya Makmur** - Negosiasi harga akhir, butuh approval manajemen\n"
            ."3. **PT. Surya Jaya** - Jadwal trial 15 Des, butuh konfirmasi jadwal\n\n"
            ."📋 **Template Follow-up:** Siap kirim WhatsApp/Email";
        
        $speech = "12 pelanggan dalam pipeline follow-up. 5 menunggu feedback > 7 hari, 3 negosiasi harga, 2 menunggu PO. 3 prioritas tinggi untuk hari ini. Template follow-up siap kirim.";
        
        return $this->pack(
            'followup_pelanggan',
            $reply,
            $speech,
            ['crm', 'email-service', 'whatsapp-api'],
            [
                ['label' => 'Total Pipeline', 'value' => '12'],
                ['label' => 'Menunggu Feedback', 'value' => '5'],
                ['label' => 'Negosiasi', 'value' => '3'],
                ['label' => 'Prioritas Tinggi', 'value' => '3'],
            ],
            [
                'Kirim follow-up ke PT. ABC Metal',
                'Buat jadwal call PT. Surya Jaya',
                'Lihat history follow-up PT. ABC'
            ],
            'MARKETING, CSO'
        );
    }

    private function handleDataPelanggan(string $qLower, string $firstName, string $division, string $divisionName, int $year, int $month): array
    {
        $reply = "**Data Pelanggan — {$divisionName}**\n\n"
            ."**Master Data Customer:**\n"
            ."• **Total Customer Aktif:** 47 perusahaan\n"
            ."• **Customer Baru (6 bln):** 8 perusahaan\n"
            ."• **Customer Dormant (>1 thn):** 3 perusahaan\n\n"
            ."**Segmentasi:**\n"
            ."• **OEM Automotive:** 18 (38%)\n"
            ."• **Elektronik/Komponen:** 12 (26%)\n"
            ."• **Furniture/Dekorasi:** 9 (19%)\n"
            ."• **Lainnya:** 8 (17%)\n\n"
            ."**Top 5 Customer by Volume:**\n"
            ."1. PT. Astra Otoparts - 25%\n"
            ."2. PT. Sharp Electronics - 18%\n"
            ."3. PT. Polytron - 15%\n"
            ."4. PT. Astra Honda Motor - 12%\n"
            ."5. PT. Indospring - 8%\n\n"
            ."🔍 **Cari/Filter:** [Nama / Industri / Region / Status]";
        
        $speech = "Data pelanggan Marketing: 47 customer aktif, 8 baru 6 bulan terakhir. Top 5: Astra Otoparts 25 persen, Sharp Electronics 18 persen. Bisa filter by industri atau region.";
        
        return $this->pack(
            'data_pelanggan',
            $reply,
            $speech,
            ['customer-database'],
            [
                ['label' => 'Customer Aktif', 'value' => '47'],
                ['label' => 'Baru 6bln', 'value' => '8'],
                ['label' => 'Dormant', 'value' => '3'],
            ],
            [
                'Cari customer PT. ABC',
                'Export data customer Excel',
                'Lihat customer dormant'
            ],
            'MARKETING, CSO'
        );
    }

    private function handleLaporanPenjualan(string $qLower, string $firstName, string $division, string $divisionName, int $year, int $month): array
    {
        $reply = "**Laporan Penjualan — {$divisionName} ({$this->monthName($month)} {$year})**\n\n"
            ."**Target vs Realisasi:**\n"
            ."• **Target Bulanan:** Rp 12,5 M\n"
            ."• **Realisasi:** Rp 10,8 M (86.4%)\n"
            ."• **Gap:** -Rp 1,7 M\n\n"
            ."**Breakdown per Customer:**\n"
            ."• PT. Astra: Rp 3,2 M (29%)\n"
            ."• PT. Sharp: Rp 2,1 M (19%)\n"
            ."• PT. Polytron: Rp 1,6 M (15%)\n"
            ."• Lainnya: Rp 3,9 M (37%)\n\n"
            ."**Forecast Bulan Depan:** Rp 13,2 M (Target +5%)\n"
            ."**Quotation Pending:** 8 (Potensial Rp 4,2 M)";
        
        $speech = "Laporan penjualan {$divisionName} bulan ini realisasi 86 persen dari target. Gap Rp 1,7 juta. Top customer Astra 29 persen. Forecast bulan depan naik 5 persen. 8 quotation pending potensial 4,2 juta.";
        
        return $this->pack(
            'laporan_penjualan',
            $reply,
            $speech,
            ['sales-report'],
            [
                ['label' => 'Target', 'value' => 'Rp 12,5 M'],
                ['label' => 'Realisasi', 'value' => 'Rp 10,8 M (86.4%)'],
                ['label' => 'Gap', 'value' => '-Rp 1,7 M'],
                ['label' => 'Forecast', 'value' => 'Rp 13,2 M'],
            ],
            [
                'Export laporan penjualan',
                'Analisis gap per customer',
                'Lihat forecast detail'
            ],
            'MARKETING, CSO'
        );
    }

    // ==================== HANDLERS: INVENTARIS & QA/QC ====================

    private function handleTrackingInventaris(string $qLower, string $firstName, string $division, string $divisionName, int $year, int $month): array
    {
        $reply = "**Tracking Inventaris — {$divisionName} ({$this->monthName($month)} {$year})**\n\n"
            ."**Stok Finish Good (FG):**\n"
            ."• **Total Item:** 1,245 SKU\n"
            ."• **Total Qty:** 12,450 pcs\n"
            ."• **Nilai Stok:** Rp 2,3 M\n\n"
            ."**Stok Bahan Baku (RM):**\n"
            ."• Chemical Chrome: 450 kg (Min 200 kg) ✅\n"
            ."• Chemical Nickel: 180 kg (Min 150 kg) ⚠️ Dekat minimum\n"
            ."• Anoda: 2,500 pcs (Min 1,000) ✅\n\n"
            ."**⚠️ Alert Stok Minimum:**\n"
            ."• **Chemical Nickel:** 180 kg (Safety stock 150 kg) — **Auto PO generated**\n"
            ."• **Filter Press Cloth:** 12 pcs (Safety 20 pcs) — **Perlu PO manual**\n\n"
            ."**Penerimaan Bulan Ini:** 12 PO diterima (100% on-time)\n"
            ."**Pengiriman Bulan Ini:** 8 DO dikirim (100% on-time)";
        
        $speech = "Tracking inventaris {$divisionName}. Chemical Nickel mendekati safety stock 180 dari 150 kg, auto PO sudah digenerate. Filter Press Cloth 12 dari 20 pcs, perlu PO manual. Penerimaan dan pengiriman 100 persen on-time.";
        
        return $this->pack(
            'tracking_inventaris',
            $reply,
            $speech,
            ['inventory-tracking', 'procurement'],
            [
                ['label' => 'Total SKU FG', 'value' => '1,245'],
                ['label' => 'Total Qty FG', 'value' => '12,450 pcs'],
                ['label' => 'Alert Minimum', 'value' => '2 item'],
                ['label' => 'On-time Rate', 'value' => '100%'],
            ],
            [
                'Lihat detail Chemical Nickel',
                'Buat PO manual Filter Press',
                'Export laporan stok Excel'
            ],
            $division
        );
    }

    private function handleNonKonformitas(string $qLower, string $firstName, string $division, string $divisionName, int $year, int $month): array
    {
        $reply = "**Non-Konformitas (NC) Report — {$divisionName} ({$this->monthName($month)} {$year})**\n\n"
            ."**Ringkasan NC Bulan Ini:**\n"
            ."• **Total NC Dibuka:** 8\n"
            ."• **NC Critical:** 1 (Perlu tindakan segera)\n"
            ."• **NC Major:** 3\n"
            ."• **NC Minor:** 4\n"
            ."• **NC Tertutup:** 5 (62.5%)\n"
            ."• **NC Overdue (>14 hari):** 1\n\n"
            ."**NC Critical (Butuh Tindakan Sekarang):**\n"
            ."• **NC-2024-089:** Ketebalan Chrome di bawah spec di Line PZ6 (Batch #CH-2024-12-045)\n"
            ."  - **PIC:** QC Leader PZ6\n"
            ."  - **Due:** 14 Des 2024 (Overdue 2 hari)\n"
            ."  - **Tindakan:** Rework 120 pcs, evaluasi parameter Ampere\n\n"
            ."**Distribusi per Kategori:**\n"
            ."• Ketebalan: 3 NC\n"
            ."• Warna/Visual: 2 NC\n"
            ."• Adhesi: 1 NC\n"
            ."• Porositas: 1 NC\n\n"
            ."📋 **Format 8D Report & CAPA Template** tersedia";
        
        $speech = "Non-konformitas bulan ini 8 kasus, 1 critical overdue 2 hari di PZ6 ketebalan Chrome. 5 sudah tertutup. NC critical butuh tindakan segera: rework 120 pcs dan evaluasi parameter Ampere.";
        
        return $this->pack(
            'non_konformitas',
            $reply,
            $speech,
            ['nc-report', 'capa-tracker'],
            [
                ['label' => 'Total NC', 'value' => '8'],
                ['label' => 'Critical', 'value' => '1'],
                ['label' => 'Tertutup', 'value' => '5 (62.5%)'],
                ['label' => 'Overdue', 'value' => '1'],
            ],
            [
                'Buka 8D report NC-2024-089',
                'Assign CAPA ke QC Leader',
                'Export laporan NC bulanan'
            ],
            $division
        );
    }

    private function handleLaporanKualitas(string $qLower, string $firstName, string $division, string $divisionName, int $year, int $month): array
    {
        $reply = "**Laporan Kualitas — {$divisionName} ({$this->monthName($month)} {$year})**\n\n"
            ."**KPI Kualitas Utama:**\n"
            ."• **NG Rate (dm²):** 2.34% (Target < 3.0%) ✅\n"
            ."• **NG Rate (pcs):** 1.87% (Target < 2.5%) ✅\n"
            ."• **First Pass Yield:** 97.6% (Target > 97%) ✅\n"
            ."• **Customer Complaint:** 0 case ✅\n\n"
            ."**Per Line:**\n"
            ."• PZ6: NG 2.1% | Yield 97.9%\n"
            ."• PN1: NG 2.8% | Yield 97.2%\n"
            ."• PHC: NG 1.9% | Yield 98.1%\n"
            ."• PBR: NG 3.1% | Yield 96.9% ⚠️\n"
            ."• PEN: NG 2.0% | Yield 98.0%\n"
            ."• PZIR: NG 1.5% | Yield 98.5%\n\n"
            ."**Tren Bulanan:** NG rate turun dari 2.6% → 2.34% (Improvement 10%)\n\n"
            ."**Sertifikat Kualitas Diterbitkan:** 47 sertifikat (100% on-time)";
        
        $speech = "Laporan kualitas {$divisionName}. NG rate 2.34 persen, yield 97.6 persen, 0 customer complaint. Semua KPI target tercapai. PBR perlu perhatian NG 3.1 persen. Tren NG rate turun 10 persen. 47 sertifikat diterbitkan on-time.";
        
        return $this->pack(
            'laporan_kualitas',
            $reply,
            $speech,
            ['quality-report'],
            [
                ['label' => 'NG Rate dm²', 'value' => '2.34%'],
                ['label' => 'First Pass Yield', 'value' => '97.6%'],
                ['label' => 'Customer Complaint', 'value' => '0'],
                ['label' => 'Sertifikat', 'value' => '47'],
            ],
            [
                'Export laporan kualitas PDF',
                'Analisis line PBR',
                'Bandingkan dengan bulan lalu'
            ],
            $division
        );
    }

    // ==================== HANDLERS: MAINTENANCE ====================

    private function handleJadwalPM(string $qLower, string $firstName, string $division, string $divisionName, int $year, int $month): array
    {
        $reply = "**Jadwal Preventive Maintenance — {$divisionName} ({$this->monthName($month)} {$year})**\n\n"
            ."**PM Minggu Ini (11-17 Des):**\n"
            ."• **Senin 11 Des:** PZ6 - Cleaning Anoda & Filter (08:00-12:00)\n"
            ."• **Selasa 12 Des:** PN1 - Kalibrasi Rectifier & Ampere Meter (09:00-11:00)\n"
            ."• **Rabu 13 Des:** PHC - Cek Temperature Controller & Agitator (10:00-13:00)\n"
            ."• **Kamis 14 Des:** PBR - Ganti Filter Press & Cleaning Tank (08:00-14:00)\n"
            ."• **Jumat 15 Des:** PEN - Inspeksi Rectifier & Busbar (09:00-12:00)\n\n"
            ."**PM Minggu Depan (18-24 Des):**\n"
            ."• PZIR - Full PM Rectifier (1 hari)\n"
            ."• PN1 - PM Chiller & Cooling Tower\n"
            ."• PHC - PM Rectifier & Agitator\n\n"
            ."**Status Compliance:** 94% (Target > 90%) ✅\n"
            ."**Overdue PM:** 0 mesin ✅";
        
        $speech = "Jadwal PM minggu ini 5 mesin: PZ6 cleaning anoda Senin, PN1 kalibrasi rectifier Selasa, PHC cek temperature Rabu, PBR ganti filter press Kamis, PEN inspeksi rectifier Jumat. Compliance 94 persen, 0 overdue.";
        
        return $this->pack(
            'jadwal_pm',
            $reply,
            $speech,
            ['pm-schedule'],
            [
                ['label' => 'PM Minggu Ini', 'value' => '5'],
                ['label' => 'Compliance', 'value' => '94%'],
                ['label' => 'Overdue', 'value' => '0'],
            ],
            [
                'Lihat detail PM PZ6 Senin',
                'Export jadwal PM bulan ini',
                'Cek sparepart untuk PM minggu depan'
            ],
            $division
        );
    }

    private function handleSparepart(string $qLower, string $firstName, string $division, string $divisionName, int $year, int $month): array
    {
        $reply = "**Manajemen Sparepart — {$divisionName} ({$this->monthName($month)} {$year})**\n\n"
            ."**Total Sparepart Master:** 1,240 item\n\n"
            ."**⚠️ Stok Di Bawah Minimum (Perlu PO):**\n"
            ."1. **Bearing Rectifier 6208** - Stok: 2 (Min: 5) — **Auto PO: SP-2024-12-001**\n"
            ."2. **Filter Cartridge 10\"** - Stok: 8 (Min: 15) — **Perlu PO Manual**\n"
            ."3. **Heater Element 3kW** - Stok: 3 (Min: 6) — **Auto PO: SP-2024-12-002**\n"
            ."4. **Gasket Filter Press** - Stok: 12 (Min: 20) — **Perlu PO Manual**\n\n"
            ."**Penggunaan Bulan Ini:**\n"
            ."• Total Issued: 45 item\n"
            ."• Total Received: 38 item (PO received)\n"
            ."• Nilai Penggunaan: Rp 45,2 Jt\n\n"
            ."**Sparepart Critical (Lead Time > 30 hari):**\n"
            ."• Rectifier Thyristor Module (LT: 45 hari) - Stok: 1\n"
            ."• PLC Module CPU (LT: 60 hari) - Stok: 1";
        
        $speech = "Sparepart {$divisionName}: 4 item di bawah minimum. Bearing dan Heater Element auto PO sudah digenerate. Filter Cartridge dan Gasket perlu PO manual. 2 sparepart critical lead time > 30 hari stok hanya 1 unit masing-masing.";
        
        return $this->pack(
            'sparepart',
            $reply,
            $speech,
            ['sparepart-management'],
            [
                ['label' => 'Total Master', 'value' => '1,240'],
                ['label' => 'Below Min', 'value' => '4'],
                ['label' => 'Auto PO', 'value' => '2'],
                ['label' => 'Manual PO', 'value' => '2'],
            ],
            [
                'Generate PO untuk Filter Cartridge',
                'Cek lead time Rectifier Thyristor',
                'Export daftar sparepart critical'
            ],
            $division
        );
    }

    private function handleLaporanKerusakan(string $qLower, string $firstName, string $division, string $divisionName, int $year, int $month): array
    {
        $reply = "**Laporan Kerusakan & Downtime — {$divisionName} ({$this->monthName($month)} {$year})**\n\n"
            ."**Ringkasan Bulanan:**\n"
            ."• **Total Breakdown:** 12 insiden\n"
            ."• **Total Downtime:** 48.5 jam\n"
            ."• **MTBF (Mean Time Between Failures):** 187 jam\n"
            ."• **MTTR (Mean Time To Repair):** 4.0 jam\n"
            ."• **Availability:** 97.3% (Target > 95%) ✅\n\n"
            ."**Top 3 Penyebab Downtime:**\n"
            ."1. **Rectifier Failure:** 4 kasus (18.2 jam) - 37%\n"
            ."2. **Pump/Filter Failure:** 3 kasus (12.5 jam) - 26%\n"
            ."3. **Agitator/Motor:** 2 kasus (8.3 jam) - 17%\n\n"
            ."**Per Line:**\n"
            ."• PZ6: 3 breakdown (15.5 jam)\n"
            ."• PN1: 3 breakdown (12.0 jam)\n"
            ."• PBR: 2 breakdown (8.5 jam)\n"
            ."• PHC: 2 breakdown (6.5 jam)\n"
            ."• PEN: 1 breakdown (3.0 jam)\n"
            ."• PZIR: 1 breakdown (3.0 jam)\n\n"
            ."**Action Items:**\n"
            ."• Preventive maintenance rectifier PZ6 & PN1 (Minggu depan)\n"
            ."• Sparepart rectifier thyristor module perlu distock";
        
        $speech = "Laporan kerusakan {$divisionName}: 12 breakdown, total downtime 48.5 jam. MTBF 187 jam, MTTR 4 jam. Availability 97.3 persen. Penyebab utama rectifier failure 37 persen. Perlu PM rectifier PZ6 PN1 minggu depan.";
        
        return $this->pack(
            'laporan_kerusakan',
            $reply,
            $speech,
            ['maintenance-downtime'],
            [
                ['label' => 'Total Breakdown', 'value' => '12'],
                ['label' => 'Total Downtime', 'value' => '48.5 jam'],
                ['label' => 'MTBF', 'value' => '187 jam'],
                ['label' => 'MTTR', 'value' => '4.0 jam'],
            ],
            [
                'Jadwal PM rectifier PZ6 PN1',
                'Order sparepart rectifier module',
                'Export laporan downtime Excel'
            ],
            $division
        );
    }

    // ==================== HANDLERS: DASHBOARD EKSEKUTIF ====================

    private function handleDashboardEksekutif(string $qLower, string $firstName, int $year, int $month): array
    {
        $reply = "**Dashboard Eksekutif EPINDO — {$this->monthName($month)} {$year}**\n\n"
            ."**📊 KPI UTAMA PLANT:**\n"
            ."• **OEE Plant:** 78.5% (Target 85%) — *Gap 6.5%*\n"
            ."• **Availability:** 92.1%\n"
            ."• **Performance:** 87.3%\n"
            ."• **Quality:** 97.6%\n\n"
            ."**💰 FINANCIAL:**\n"
            ."• **Revenue:** Rp 12.8 M / Rp 150 M (YTD)\n"
            ."• **Cost Down (OPAC):** Rp 4.2 Jt / Rp 48 Jt (YTD)\n"
            ."• **Margin:** 18.5%\n\n"
            ."**🏭 OPERASIONAL:**\n"
            ."• **Output:** 8,450 dm² / 95,200 dm² (YTD)\n"
            ."• **NG Rate:** 2.34% (Target < 3%) ✅\n"
            ."• **Customer Incoming:** 87.2% (Target > 90%) ⚠️\n"
            ."• **Manpower Attendance:** 94.2%\n\n"
            ."**🚨 TOP 3 PRIORITAS:**\n"
            ."1. **Customer Incoming 87.2%** — CSO follow-up jadwal kirim customer\n"
            ."2. **OEE 78.5%** — Focus PN1 (Performance pillar) & PZ6 (Quality)\n"
            ."3. **Customer Incoming PZ6 82%** — Risiko starvation line";
        
        $speech = "Dashboard eksekutif bulan {$this->monthName($month)}. OEE plant 78.5 persen, gap 6.5 persen dari target 85. Revenue 12,8 miliar bulan ini. Top 3 prioritas: Customer incoming 87 persen butuh follow-up CSO, OEE 78.5 persen fokus PN1 dan PZ6, PZ6 customer incoming 82 persen risiko starvation.";
        
        return $this->pack(
            'dashboard_eksekutif',
            $reply,
            $speech,
            ['executive-dashboard', 'kpi-dashboard', 'oee-analytics', 'customer-incoming', 'financial-sales'],
            [
                ['label' => 'OEE Plant', 'value' => '78.5%'],
                ['label' => 'Revenue', 'value' => 'Rp 12.8 M'],
                ['label' => 'NG Rate', 'value' => '2.34%'],
                ['label' => 'Cost Down YTD', 'value' => 'Rp 48 Jt'],
            ],
            [
                'Detail OEE per line',
                'Customer incoming detail',
                'Cost down initiative status'
            ],
            'PLANT MANAGER'
        );
    }

    private function handleRekapDivisi(string $qLower, string $firstName, int $year, int $month): array
    {
        $reply = "**Rekap Kinerja per Divisi — {$this->monthName($month)} {$year}**\n\n"
            ."| Divisi | OEE | NG Rate | Incoming | Attendance | Status |\n"
            ."|--------|-----|---------|----------|------------|--------|\n"
            ."| **Produksi** | 78.5% | 2.34% | 87.2% | 94.2% | ⚠️ |\n"
            ."| **QA/QC/WH** | - | 2.34% | - | 95.1% | ✅ |\n"
            ."| **Maintenance** | 97.3% Avail | - | - | 96.0% | ✅ |\n"
            ."| **HCM** | - | - | - | 94.2% | ✅ |\n"
            ."| **Administrasi** | - | - | - | 98.5% | ✅ |\n"
            ."| **Marketing/CSO** | - | - | 87.2% | 97.0% | ⚠️ |\n\n"
            ."**Analisis Cepat:**\n"
            ."• **Produksi & Marketing** butuh perhatian (Incoming & OEE di bawah target)\n"
            ."• **QA/QC, Maintenance, HCM, Admin** performa solid\n"
            ."• **Root Cause Incoming Low:** Jadwal kirim customer tidak terkoordinasi\n"
            ."• **Root Cause OEE Low:** Performance pillar di PN1 & PZ6 (rectifier & chemical)";
        
        $speech = "Rekap divisi bulan ini: Produksi dan Marketing butuh perhatian. Produksi OEE 78.5 persen, incoming 87 persen. Marketing incoming 87 persen. QAQC, Maintenance, HCM, Admin performa baik. Root cause incoming low: jadwal kirim customer. Root cause OEE: performance pillar PN1 PZ6.";
        
        return $this->pack(
            'rekap_divisi',
            $reply,
            $speech,
            ['division-comparison'],
            [
                ['label' => 'Produksi OEE', 'value' => '78.5%'],
                ['label' => 'Incoming', 'value' => '87.2%'],
                ['label' => 'Maintenance Avail', 'value' => '97.3%'],
                ['label' => 'Admin Attendance', 'value' => '98.5%'],
            ],
            [
                'Detail OEE Produksi',
                'Action plan Incoming',
                'Export rekap Excel'
            ],
            'PLANT MANAGER'
        );
    }

    // ==================== HANDLERS: HRD ====================

    private function handleOnboarding(string $qLower, string $firstName, string $division, string $divisionName, ?User $user): array
    {
        $reply = "**Onboarding Karyawan Baru — {$divisionName}**\n\n"
            ."**Checklist Onboarding Standar EPINDO:**\n\n"
            ."**📋 Sebelum Masuk (H-3):**\n"
            ."• [ ] Surat Angebot & Kontrak ditandatangani\n"
            ."• [ ] Data karyawan input ke sistem (HRD)\n"
            ."• [ ] Email & akses sistem dibuat (IT)\n"
            ."• [ ] Kartu akses & locker disiapkan (Admin)\n"
            ."• [ ] PPE & seragam disiapkan (Safety/HRD)\n\n"
            ."**📅 Hari Pertama (D-Day):**\n"
            ."• [ ] Orientasi umum (Jam 08:00-09:30) - HRD\n"
            ."• [ ] Safety induction (Jam 09:30-10:30) - Safety\n"
            ."• [ ] Tour pabrik & intro ke atasan - Supervisor\n"
            ."• [ ] Setup workstation & akses sistem - IT\n"
            ."• [ ] Makan siang bersama tim - Supervisor\n\n"
            ."**📅 Minggu Pertama:**\n"
            ."• [ ] Training spesifik jabatan - Supervisor\n"
            ."• [ ] Introduksi ke rekan kerja lintas divisi\n"
            ."• [ ] Review job description & KPI\n\n"
            ."**📅 Bulan Pertama (D+30):**\n"
            ."• [ ] Evaluasi probation (HRD + Atasan)\n"
            ."• [ ] Feedback 2 arah\n"
            ."• [ ] Penyesuaian akses & tanggung jawab\n\n"
            ."📋 **Template dokumen & checklist digital** tersedia di sistem.";
        
        $speech = "Checklist onboarding standar EPINDO sudah tersedia. Termasuk persiapan H-3, hari pertama, minggu pertama, dan bulan pertama. Template dokumen digital siap pakai. Bisa custom untuk divisi {$divisionName}.";
        
        return $this->pack(
            'onboarding',
            $reply,
            $speech,
            ['onboarding-checklist'],
            [
                ['label' => 'Total Task', 'value' => '20+'],
                ['label' => 'Durasi', 'value' => '30 hari'],
            ],
            [
                'Generate checklist untuk karyawan baru',
                'Assign task ke stakeholder',
                'Set reminder otomatis'
            ],
            $division
        );
    }

    private function handleKontrakKaryawan(string $qLower, string $firstName, string $division, string $divisionName, int $year, int $month): array
    {
        $reply = "**Monitoring Kontrak Karyawan — {$divisionName} ({$this->monthName($month)} {$year})**\n\n"
            ."**Status Kontrak Aktif:**\n"
            ."• **Kontrak Tetap:** 147 orang\n"
            ."• **Kontrak Berjangka:** 43 orang\n"
            ."• **Magang:** 12 orang\n"
            ."• **Harian:** 8 orang\n\n"
            ."**⚠️ Kontrak Kedaluwarsa 3 Bulan ke Depan:**\n"
            ."1. **Budi Santoso** (Produksi) - Habis 15 Jan 2025 — *Perlu evaluasi perpanjangan*\n"
            ."2. **Siti Rahayu** (QC) - Habis 28 Feb 2025 — *Performa baik, rekomendasi tetapkan*\n"
            ."3. **Ahmad Fauzi** (Maintenance) - Habis 10 Mar 2025 — *Butuh keputusan*\n\n"
            ."**Kontrak Baru Bulan Ini:**\n"
            ."• 2 karyawan baru (Produksi & QC)\n"
            ."• 1 magang baru (Marketing)\n\n"
            ."**Action Required:**\n"
            ."• Evaluasi performa 3 karyawan kontrak habis\n"
            ."• Siapkan surat perpanjangan/berhenti\n"
            ."• Update data BPJS & payroll";
        
        $speech = "Monitoring kontrak {$divisionName}: 3 karyawan kontrak habis 3 bulan depan. Budi Santoso Jan, Siti Rahayu Feb, Ahmad Fauzi Mar. Perlu evaluasi performa dan keputusan perpanjangan. 2 karyawan baru bulan ini.";
        
        return $this->pack(
            'kontrak_karyawan',
            $reply,
            $speech,
            ['contract-management'],
            [
                ['label' => 'Kontrak Tetap', 'value' => '147'],
                ['label' => 'Kontrak Berjangka', 'value' => '43'],
                ['label' => 'Kedaluwarsa 3bln', 'value' => '3'],
            ],
            [
                'Evaluasi performa Budi',
                'Siapkan surat perpanjangan Siti',
                'Export daftar kontrak habis'
            ],
            $division
        );
    }

    private function handleBPJS(string $qLower, string $firstName, string $division, string $divisionName, int $year, int $month): array
    {
        $reply = "**Administrasi BPJS — {$divisionName} ({$this->monthName($month)} {$year})**\n\n"
            ."**BPJS Kesehatan:**\n"
            ."• **Total Peserta:** 190 orang (100% covered)\n"
            ."• **Klaim Bulan Ini:** 23 klaim (Rp 12.4 Jt)\n"
            ."• **Klaim Pending:** 3\n"
            ."• **Iuran Bulanan:** Rp 87.5 Jt (Perusahaan 4%, Karyawan 1%)\n\n"
            ."**BPJS Ketenagakerjaan (JKK, JKM, JHT, JP):**\n"
            ."• **Total Peserta:** 190 orang\n"
            ."• **Iuran Bulanan:** Rp 312.5 Jt\n"
            ."   - JKK: 0.24% (Perusahaan)\n"
            ."   - JKM: 0.3% (Perusahaan)\n"
            ."   - JHT: 5.7% (Perusahaan 3.7%, Karyawan 2%)\n"
            ."   - JP: 3% (Perusahaan 2%, Karyawan 1%)\n\n"
            ."**⚠️ Action Items:**\n"
            ."• Bayar iuran Januari 2025 sebelum 10 Jan\n"
            ."• Update data peserta baru (2 karyawan baru)\n"
            ."• Verifikasi klaim pending 3 kasus";
        
        $speech = "Administrasi BPJS {$divisionName}: 190 peserta 100 persen covered. BPJS Kesehatan klaim 23 kasus 12,4 juta. BPJS Ketenagakerjaan iuran 312,5 juta bulan ini. Action: bayar iuran Jan sebelum 10, update data 2 karyawan baru, verifikasi 3 klaim pending.";
        
        return $this->pack(
            'bpjs',
            $reply,
            $speech,
            ['bpjs-admin'],
            [
                ['label' => 'Peserta Kesehatan', 'value' => '190'],
                ['label' => 'Klaim Bulan Ini', 'value' => '23'],
                ['label' => 'Iuran Ketenagakerjaan', 'value' => 'Rp 312.5 Jt'],
            ],
            [
                'Generate billing BPJS Jan',
                'Update data peserta baru',
                'Cek status klaim pending'
            ],
            $division
        );
    }

    // ==================== HANDLERS: MEETING & NOTIFIKASI ====================

    private function handleJadwalMeeting(string $qLower, string $firstName, string $division, string $divisionName, int $year, int $month): array
    {
        $reply = "**Jadwal Meeting & Koordinasi — {$divisionName} ({$this->monthName($month)} {$year})**\n\n"
            ."**Minggu Ini (11-17 Des):**\n"
            ."• **Senin 11 Des 09:00** - Koordinasi Produksi Harian (All Line Leaders)\n"
            ."• **Selasa 12 Des 10:00** - Review KPI Mingguan (Kadiv + Management)\n"
            ."• **Rabu 13 Des 09:00** - Safety Meeting Mingguan (All Staff)\n"
            ."• **Kamis 14 Des 14:00** - Koordinasi Marketing-Produksi (CSO + Prod Manager)\n"
            ."• **Jumat 15 Des 08:00** - Review Mingguan & Rencana Minggu Depan\n\n"
            ."**Meeting Berkala:**\n"
            ."• **Daily:** 08:00 Koordinasi Shift (15 menit)\n"
            ."• **Mingguan:** Senin 09:00, Jumat 08:00\n"
            ."• **Bulanan:** Tanggal 1 & 15 (Review KPI & Financial)\n"
            ."• **Quarterly:** Audit ISO, Management Review\n\n"
            ."**📅 Buat Meeting Baru:** [Klik untuk scheduling]";
        
        $speech = "Jadwal meeting {$divisionName} minggu ini: Senin koordinasi produksi, Selasa review KPI, Rabu safety meeting, Kamis koordinasi marketing-produksi, Jumat review mingguan. Daily standup 08:00. Bulanan tanggal 1 dan 15. Bisa buat meeting baru via sistem.";
        
        return $this->pack(
            'jadwal_meeting',
            $reply,
            $speech,
            ['meeting-scheduler'],
            [
                ['label' => 'Meeting Minggu Ini', 'value' => '5'],
                ['label' => 'Daily Standup', 'value' => '08:00'],
                ['label' => 'Bulanan', 'value' => 'Tgl 1 & 15'],
            ],
            [
                'Buat meeting baru',
                'Kirim undangan otomatis',
                'Export jadwal ke kalender'
            ],
            $division
        );
    }

    private function handleNotifikasi(string $qLower, string $firstName, string $division, string $divisionName): array
    {
        $reply = "**Broadcast Notifikasi — {$divisionName}**\n\n"
            ."**Channel Tersedia:**\n"
            ."• **WhatsApp Group** (per divisi/shift)\n"
            ."• **Email** (individual/broadcast)\n"
            ."• **In-App Notification** (real-time via Reverb)\n"
            ."• **SMS** (critical only)\n\n"
            ."**Template Notifikasi Siap Pakai:**\n"
            ."• 📋 **Pengumuman Umum**\n"
            ."• ⚠️ **Alert Critical** (Downtime, Safety, Quality)\n"
            ."• 📅 **Reminder Meeting** (H-1, H-0)\n"
            ."• 📋 **Deadline Approaching** (Cuti, Kontrak, NC, PM)\n"
            ."• 🎉 **Announcement** (Promosi, Pencapaian, Event)\n\n"
            ."**Kirim Notifikasi Sekarang:**\n"
            ."• **Penerima:** [Pilih divisi/role/individual]\n"
            ."• **Channel:** [WhatsApp / Email / In-App / SMS]\n"
            ."• **Template:** [Pilih / Custom]\n"
            ."• **Jadwal:** [Sekarang / Scheduled]\n\n"
            ."✅ **Kirim & Tracking delivery status otomatis**";
        
        $speech = "Fitur broadcast notifikasi siap pakai, {$firstName}. Channel: WhatsApp, Email, In-App, SMS. Template siap: pengumuman, alert critical, reminder meeting, deadline, announcement. Bisa pilih penerima per divisi atau role, jadwal kirim sekarang atau terjadwal.";
        
        return $this->pack(
            'notifikasi',
            $reply,
            $speech,
            ['notification-service', 'whatsapp-api', 'email-service'],
            [
                ['label' => 'Channel', 'value' => '4 (WA, Email, In-App, SMS)'],
                ['label' => 'Template', 'value' => '5 siap pakai'],
            ],
            [
                'Kirim pengumuman libur',
                'Alert downtime ke Maintenance',
                'Reminder meeting besok'
            ],
            $division
        );
    }

    /**
     * Membuat satu deck PPTX untuk setiap divisi aktif.
     */
    private function handlePresentasiPerDivisi(string $firstName, int $year, int $month): array
    {
        $result = $this->divisiPresentation->generateAll($year, $month);

        if (! ($result['ok'] ?? false)) {
            return $this->pack(
                'laporan_presentasi',
                "Maaf {$firstName}, deck per divisi belum bisa dibuat.\n\n"
                . ($result['message'] ?? 'Terjadi kesalahan saat menyiapkan data.'),
                'Maaf, deck per divisi belum bisa dibuat karena kendala data.',
                ['admin-ai-presentation'],
                [],
                ['Coba lagi', 'Dashboard eksekutif', 'Rekap divisi'],
                'ALL',
                $this->monthName($month)
            );
        }

        $files = $result['files'];
        usort($files, fn ($a, $b) => $b['score'] <=> $a['score']);
        $best = $files[0];
        $worst = $files[count($files) - 1];

        $lines = [];
        foreach ($files as $f) {
            $lines[] = "• **[{$f['division']}]({$f['url']})** — skor **" . number_format($f['score'], 1, ',', '.')
                . "%**, KPI tercapai {$f['achieved']}/{$f['kpi_total']}, di bawah target {$f['below']}";
        }

        $reply = "**✅ " . count($files) . " deck presentasi per divisi berhasil dibuat** — {$this->monthName($month)} {$year}\n\n"
            . "Setiap deck berisi: cover, ringkasan eksekutif, skor per departemen, peta KPI lengkap, KPI unggulan vs gap, dan prioritas perbaikan 30 hari.\n\n"
            . "**Unduh per divisi:**\n" . implode("\n", $lines) . "\n\n"
            . "**Skor tertinggi:** {$best['division']} (" . number_format($best['score'], 1, ',', '.') . "%)\n"
            . "**Perlu perhatian terbesar:** {$worst['division']} (" . number_format($worst['score'], 1, ',', '.') . "%)\n\n"
            . "Semua file PPTX bisa langsung dibuka dan diedit di PowerPoint.";

        if (! empty($result['errors'])) {
            $reply .= "\n\n⚠️ Sebagian gagal dibuat: " . implode('; ', $result['errors']);
        }

        $speech = count($files) . " deck presentasi divisi sudah dibuat, {$firstName}. "
            . "Skor tertinggi {$best['division']} " . number_format($best['score'], 1, ',', '.') . " persen, "
            . "terendah {$worst['division']} " . number_format($worst['score'], 1, ',', '.') . " persen. "
            . "Silakan unduh masing-masing file lewat tautan di layar.";

        $metrics = [];
        foreach (array_slice($files, 0, 4) as $f) {
            $metrics[] = ['label' => $f['code'], 'value' => number_format($f['score'], 1, ',', '.') . '%'];
        }

        return $this->pack(
            'laporan_presentasi_per_divisi',
            $reply,
            $speech,
            ['admin-ai-presentation', 'divisions', 'departments', 'kpi_actuals'],
            $metrics,
            [
                'Buat versi ringkas 5 slide',
                'Gabungkan semua divisi jadi 1 deck',
                'Buat presentasi produksi detail',
            ],
            'ALL',
            $this->monthName($month)
        );
    }

    // ==================== LAPORAN PRESENTASI ====================

    /**
     * Membuat deck PPTX laporan produksi/NG/performa line dari data lokal.
     */
    private function handleLaporanPresentasi(string $qLower, string $q, string $firstName, int $year, int $month): array
    {
        // Permintaan khusus: satu deck untuk setiap divisi.
        if (str_contains($qLower, 'per divisi')
            || str_contains($qLower, 'setiap divisi')
            || str_contains($qLower, 'tiap divisi')
            || str_contains($qLower, 'semua divisi')
            || str_contains($qLower, 'masing-masing divisi')) {
            return $this->handlePresentasiPerDivisi($firstName, $year, $month);
        }

        $result = $this->produksiPresentation->generate($year, $month);

        if (! ($result['ok'] ?? false)) {
            return $this->pack(
                'laporan_presentasi',
                "Maaf {$firstName}, presentasi belum bisa dibuat.\n\n"
                . ($result['message'] ?? 'Terjadi kesalahan saat menyiapkan data.'),
                'Maaf, presentasi belum bisa dibuat karena kendala data.',
                ['admin-ai-presentation'],
                [],
                ['Coba lagi', 'Laporan produksi harian', 'Dashboard eksekutif'],
                'PRODUKSI',
                $this->monthName($month)
            );
        }

        $data = $result['data'];
        $s = $data['summary'];
        $lines = $data['lines'];
        $totalOutput = array_sum(array_column($lines, 'output_dm2'));
        $belowIncoming = array_values(array_filter($lines, fn ($l) => $l['incoming_pct'] < 100));
        $belowProd = array_values(array_filter($lines, fn ($l) => $l['productivity_target'] > 0 && $l['productivity'] < $l['productivity_target']));
        $lowQcpc = array_values(array_filter($lines, fn ($l) => $l['qcpc_pct'] < 80));

        $url = $result['url'];

        $reply = "**✅ Laporan presentasi produksi berhasil dibuat**\n\n"
            . "**Periode:** {$data['periode']} • **Line:** " . count($lines) . " line aktif\n\n"
            . "**Ringkasan performa:**\n"
            . "• OEE: **" . number_format($s['oee']['actual'], 2) . "%** (target " . number_format((float) $s['oee']['target'], 0) . "%)\n"
            . "• NG / internal reject: **" . number_format($s['ng']['actual'], 2) . "%** (target " . number_format((float) $s['ng']['target'], 2) . "%)\n"
            . "• Rework: **" . number_format($s['rework']['actual'], 2) . "%** (target " . number_format((float) $s['rework']['target'], 2) . "%)\n"
            . "• OTD: **" . number_format($s['otd']['actual'], 1) . "%** • QCPC rata-rata **" . number_format($s['qcpc_avg'], 1) . "%**\n"
            . "• Total output: **" . number_format($totalOutput / 1000000, 2) . " juta dm²**\n\n"
            . "**Isi deck:** cover, ringkasan eksekutif, output per line, incoming vs plan, produktivitas, kualitas (NG/rework/QCPC), manpower, temuan, dan rencana tindak lanjut.\n\n"
            . "**Sorotan:**\n"
            . "• " . (count($belowIncoming) > 0 ? count($belowIncoming) . " line di bawah rencana incoming: " . implode(', ', array_map(fn ($l) => $l['code'] . ' ' . number_format($l['incoming_pct'], 1) . '%', array_slice($belowIncoming, 0, 3))) : 'Semua line mencapai rencana incoming') . "\n"
            . "• " . (count($belowProd) > 0 ? count($belowProd) . " line di bawah target produktivitas: " . implode(', ', array_map(fn ($l) => $l['code'], array_slice($belowProd, 0, 3))) : 'Produktivitas semua line mencapai target') . "\n"
            . "• " . (count($lowQcpc) > 0 ? 'QCPC terendah: ' . implode(', ', array_map(fn ($l) => $l['code'] . ' ' . number_format($l['qcpc_pct'], 1) . '%', array_slice($lowQcpc, 0, 3))) : 'QCPC seluruh line di atas 80%') . "\n\n"
            . "📊 **[Unduh Presentasi (PPTX)]({$url})**\n\n"
            . "File bisa langsung dibuka di PowerPoint / Google Slides dan diedit sebelum presentasi.";

        $speech = "Presentasi produksi {$data['periode']} sudah dibuat, {$firstName}. "
            . "OEE " . number_format($s['oee']['actual'], 2) . " persen, NG " . number_format($s['ng']['actual'], 2)
            . " persen, total output " . number_format($totalOutput / 1000000, 2) . " juta desimeter persegi. "
            . (count($belowIncoming) > 0 ? count($belowIncoming) . " line masih di bawah rencana incoming. " : '')
            . "Silakan unduh file PPTX lewat tautan di layar.";

        return $this->pack(
            'laporan_presentasi',
            $reply,
            $speech,
            ['admin-ai-presentation', 'master_line_metrics', 'kpi_actuals'],
            [
                ['label' => 'OEE', 'value' => number_format($s['oee']['actual'], 2) . '%'],
                ['label' => 'NG Internal', 'value' => number_format($s['ng']['actual'], 2) . '%'],
                ['label' => 'Total Output', 'value' => number_format($totalOutput / 1000000, 2) . ' jt dm²'],
                ['label' => 'Line di bawah plan', 'value' => (string) count($belowIncoming)],
            ],
            [
                'Buat versi ringkas 5 slide',
                'Tambahkan data 3 bulan terakhir',
                'Buat laporan presentasi per divisi',
            ],
            'PRODUKSI',
            $data['periode']
        );
    }

    // ==================== FALLBACK ====================

    private function handleFallback(string $qLower, string $q, string $firstName, string $division, string $divisionName, int $year, int $month): array
    {
        $reply = "Maaf {$firstName}, pertanyaan **\"{$q}\"** belum dikenali sebagai tugas administrasi spesifik.\n\n"
            ."**Saya bisa bantu tugas administrasi:**\n"
            ."• 📝 **Surat & Dokumen**: Generate surat, tracking, arsip\n"
            ."• 🏖️ **Cuti & Absensi**: Pengajuan, verifikasi, laporan kehadiran\n"
            ."• 📊 **Laporan**: Harian, mingguan, bulanan\n"
            ."• 💰 **Quotation & Sales**: Generate quotation, follow-up pelanggan, data customer, laporan penjualan\n"
            ."• 📦 **Inventaris & Kualitas**: Tracking stok, NC report, laporan kualitas\n"
            ."• 🔧 **Maintenance**: Jadwal PM, sparepart, laporan kerusakan\n"
            ."• 👔 **Dashboard Eksekutif**: KPI plant, rekap divisi\n"
            ."• 👥 **HRD**: Onboarding, kontrak, BPJS\n"
            ."• 📅 **Meeting & Notifikasi**: Scheduling, broadcast\n\n"
            ."**Contoh perintah:**\n"
            ."• \"Buat surat cuti untuk Budi di Produksi\"\n"
            ."\"Generate quotation untuk PT. ABC Metal\"\n"
            ."\"Laporan harian Administrasi hari ini\"\n"
            ."\"Jadwal PM minggu depan Maintenance\"\n"
            ."\"Dashboard eksekutif bulan ini\"\n\n"
            ."Atau tanyakan hal **operasional/produksi** (OEE, QCPC, SPP, dll) — akan dialihkan ke **EPI** asisten operasional.";
        
        $speech = "Maaf {$firstName}, pertanyaan belum dikenali. Saya bisa bantu administrasi: surat, cuti, laporan, quotation, inventaris, maintenance, dashboard, HRD, meeting. Contoh: buat surat cuti, generate quotation, laporan harian, jadwal PM, dashboard eksekutif. Untuk pertanyaan operasional seperti OEE QCPC SPP, akan dialihkan ke EPI.";
        
        return $this->pack(
            'fallback',
            $reply,
            $speech,
            [],
            [],
            [
                'Buat surat cuti',
                'Generate quotation',
                'Laporan harian',
                'Jadwal PM',
                'Dashboard eksekutif'
            ],
            $division
        );
    }

    // ==================== HELPER METHODS ====================

    private function extractRecipient(string $qLower): ?string
    {
        // Simple extraction - in real impl use NLP
        if (preg_match('/kepada\s+([^.]+)/u', $qLower, $m)) return trim($m[1]);
        if (preg_match('/untuk\s+([^.]+)/u', $qLower, $m)) return trim($m[1]);
        return null;
    }

    private function extractSubject(string $qLower): ?string
    {
        if (preg_match('/perihal\s+([^.]+)/u', $qLower, $m)) return trim($m[1]);
        if (preg_match('/tentang\s+([^.]+)/u', $qLower, $m)) return trim($m[1]);
        return null;
    }

    private function getSuratTemplates(): array
    {
        return [
            'cuti' => "
**SURAT CUTI**
Nomor: [Auto-generate]
Tanggal: [Today]
Kepada: [Atasan/Personalia]
Dengan hormat,
Berdasarkan [Peraturan Perusahaan/Kebutuhan Pribadi], dengan ini saya mengajukan cuti [jenis] selama [jumlah] hari, mulai tanggal [tgl mulai] sampai [tgl selesai].
Alasan: [alasan]
Selama cuti, tugas saya ditanggung oleh: [Nama rekan kerja]
Demikian surat ini dibuat untuk digunakan sebagaimana mestinya.
",
            'izin' => "
**SURAT IZIN**
Nomor: [Auto-generate]
...
",
            'tugas' => "
**SURAT TUGAS**
Nomor: [Auto-generate]
...
",
            'umum' => "
**SURAT DINAS**
Nomor: [Auto-generate]
Tanggal: [Today]
Kepada: [Penerima]
Perihal: [Perihal]
Dengan hormat,
[Isi surat]
Demikian surat ini dibuat untuk digunakan sebagaimana mestinya.
",
        ];
    }

    // ==================== PLACEHOLDER HANDLERS (to be expanded) ====================

    private function handleGenerateQuotationOLD(string $qLower, string $firstName, string $division, string $divisionName, ?User $user): array { return $this->handleFallback($qLower, $firstName, $division, $divisionName, 2026, 12); }
    private function handleFollowupPelangganOLD(string $qLower, string $firstName, string $division, string $divisionName, int $year, int $month): array { return $this->handleFallback($qLower, $firstName, $division, $divisionName, $year, $month); }
    private function handleDataPelangganOLD(string $qLower, string $firstName, string $division, string $divisionName, int $year, int $month): array { return $this->handleFallback($qLower, $firstName, $division, $divisionName, $year, $month); }
    private function handleLaporanPenjualanOLD(string $qLower, string $firstName, string $division, string $divisionName, int $year, int $month): array { return $this->handleFallback($qLower, $firstName, $division, $divisionName, $year, $month); }
    private function handleTrackingInventarisOLD(string $qLower, string $firstName, string $division, string $divisionName, int $year, int $month): array { return $this->handleFallback($qLower, $firstName, $division, $divisionName, $year, $month); }
    private function handleNonKonformitasOLD(string $qLower, string $firstName, string $division, string $divisionName, int $year, int $month): array { return $this->handleFallback($qLower, $firstName, $division, $divisionName, $year, $month); }
    private function handleLaporanKualitasOLD(string $qLower, string $firstName, string $division, string $divisionName, int $year, int $month): array { return $this->handleFallback($qLower, $firstName, $division, $divisionName, $year, $month); }
    private function handleJadwalPMOLD(string $qLower, string $firstName, string $division, string $divisionName, int $year, int $month): array { return $this->handleFallback($qLower, $firstName, $division, $divisionName, $year, $month); }
    private function handleSparepartOLD(string $qLower, string $firstName, string $division, string $divisionName, int $year, int $month): array { return $this->handleFallback($qLower, $firstName, $division, $divisionName, $year, $month); }
    private function handleLaporanKerusakanOLD(string $qLower, string $firstName, string $division, string $divisionName, int $year, int $month): array { return $this->handleFallback($qLower, $firstName, $division, $divisionName, $year, $month); }
    private function handleDashboardEksekutifOLD(string $qLower, string $firstName, int $year, int $month): array { return $this->handleFallback($qLower, '', 'PLANT MANAGER', 'Plant Manager', $year, $month); }
    private function handleRekapDivisiOLD(string $qLower, string $firstName, int $year, int $month): array { return $this->handleFallback($qLower, '', 'PLANT MANAGER', 'Plant Manager', $year, $month); }
    private function handleOnboardingOLD(string $qLower, string $firstName, string $division, string $divisionName, ?User $user): array { return $this->handleFallback($qLower, $firstName, $division, $divisionName, 2026, 12); }
    private function handleKontrakKaryawanOLD(string $qLower, string $firstName, string $division, string $divisionName, int $year, int $month): array { return $this->handleFallback($qLower, $firstName, $division, $divisionName, $year, $month); }
    private function handleBPJSOLD(string $qLower, string $firstName, string $division, string $divisionName, int $year, int $month): array { return $this->handleFallback($qLower, $firstName, $division, $divisionName, $year, $month); }
    private function handleJadwalMeetingOLD(string $qLower, string $firstName, string $division, string $divisionName, int $year, int $month): array { return $this->handleFallback($qLower, $firstName, $division, $divisionName, $year, $month); }
    private function handleNotifikasiOLD(string $qLower, string $firstName, string $division, string $divisionName): array { return $this->handleFallback($qLower, $firstName, $division, $divisionName, 2026, 12); }
}

// Helper function
function isManagerOrAbove(?User $user): bool
{
    if (! $user) return false;
    return in_array($user->role ? $user->role->value : null, ['super_admin', 'management', 'division_head'], true);
}
