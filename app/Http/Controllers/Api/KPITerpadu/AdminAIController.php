<?php

namespace App\Http\Controllers\Api\KPITerpadu;

use App\Http\Controllers\Controller;
use App\Models\ProductionDailyReport;
use App\Services\AdminAI\AdminAIService;
use App\Services\AdminAI\ProductionDailyReportService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class AdminAIController extends Controller
{
    public function __construct(protected AdminAIService $ai)
    {
    }

    // ==================== WEB (session + CSRF) ====================

    /**
     * POST /admin-ai/ask — endpoint chat dari resources/views/admin-ai/chat.blade.php.
     * Response JSON: {ok, intent, reply, speech_text, metrics, suggestions, division, month, timestamp}
     */
    public function askWeb(Request $request): JsonResponse
    {
        return $this->handleAsk($request);
    }

    /**
     * GET /admin-ai/surat/{file} — unduh PDF surat dari storage/app/surat.
     */
    public function downloadSurat(string $file): BinaryFileResponse
    {
        $name = basename($file);
        $path = Storage::disk('local')->path('surat/' . $name);

        abort_unless(is_file($path), 404, 'File surat tidak ditemukan.');

        return response()->download($path, $name);
    }

    /**
     * GET /admin-ai/presentasi/{file} — unduh PPTX dari storage/app/presentasi.
     */
    public function downloadPresentasi(string $file): BinaryFileResponse
    {
        $name = basename($file);
        $path = Storage::disk('local')->path('presentasi/' . $name);

        abort_unless(is_file($path), 404, 'File presentasi tidak ditemukan.');

        return response()->download($path, $name);
    }

    /**
     * GET /admin-ai/laporan-produksi/{report} (name: produksi.harian.pdf)
     * Unduh PDF laporan harian produksi; dibuat ulang otomatis bila belum ada.
     */
    public function downloadLaporanProduksi(ProductionDailyReport $report): BinaryFileResponse
    {
        $slug = 'Laporan_Harian_' . $report->line . '_' . $report->report_date->format('Y-m-d');
        $path = Storage::disk('local')->path('laporan-produksi/' . $slug . '.pdf');

        if (! is_file($path)) {
            $result = app(ProductionDailyReportService::class)->generatePdf($report);

            if (! ($result['ok'] ?? false)) {
                abort(500, 'Gagal membuat PDF: ' . ($result['message'] ?? 'unknown error'));
            }

            $path = $result['path'];
        }

        return response()->download($path, basename($path));
    }

    // ==================== API v1 (session atau X-API-Key) ====================

    /**
     * POST /api/v1/admin-ai/ask
     */
    public function ask(Request $request): JsonResponse
    {
        return $this->handleAsk($request);
    }

    /**
     * GET /api/v1/admin-ai/context — konteks user, periode, dan kapabilitas agent.
     */
    public function context(Request $request): JsonResponse
    {
        return response()->json([
            'ok' => true,
            'user' => $request->user()?->only(['id', 'name', 'email']),
            'division' => $request->query('division', 'ALL'),
            'period' => [
                'year' => (int) date('Y'),
                'month' => (int) date('n'),
                'month_name' => now('Asia/Jakarta')->translatedFormat('F'),
            ],
            'production_lines' => app(ProductionDailyReportService::class)->lines(),
            'capabilities' => [
                'laporan_presentasi', 'laporan_harian_produksi', 'generate_surat', 'tracking_surat',
                'pengajuan_cuti', 'verifikasi_cuti', 'laporan_kehadiran', 'laporan_harian',
                'laporan_mingguan', 'laporan_bulanan', 'generate_quotation', 'followup_pelanggan',
                'data_pelanggan', 'laporan_penjualan', 'tracking_inventaris', 'non_konformitas',
                'laporan_kualitas', 'jadwal_pm', 'sparepart', 'laporan_kerusakan',
                'dashboard_eksekutif', 'rekap_divisi', 'onboarding', 'kontrak_karyawan',
                'bpjs', 'jadwal_meeting', 'notifikasi',
            ],
        ]);
    }

    /**
     * GET /api/v1/admin-ai/tools — deskripsi tool untuk integrasi agent eksternal.
     */
    public function tools(): JsonResponse
    {
        return response()->json([
            'ok' => true,
            'tools' => [
                ['name' => 'admin_ai_ask', 'method' => 'POST', 'endpoint' => '/api/v1/admin-ai/ask',
                    'description' => 'Ajukan perintah administrasi dalam bahasa natural (surat, cuti, laporan, quotation, inventaris, PM, dashboard, HRD, meeting).',
                    'payload' => ['message' => 'string (required)', 'year' => 'int', 'month' => 'int 1-12', 'division' => 'string']],
                ['name' => 'admin_ai_context', 'method' => 'GET', 'endpoint' => '/api/v1/admin-ai/context',
                    'description' => 'Konteks user aktif, periode berjalan, daftar line produksi, dan kapabilitas agent.'],
                ['name' => 'download_laporan_produksi', 'method' => 'GET', 'endpoint' => '/admin-ai/laporan-produksi/{report}',
                    'description' => 'Unduh PDF laporan harian produksi per line.'],
                ['name' => 'download_surat', 'method' => 'GET', 'endpoint' => '/admin-ai/surat/{file}',
                    'description' => 'Unduh PDF surat yang digenerate.'],
                ['name' => 'download_presentasi', 'method' => 'GET', 'endpoint' => '/admin-ai/presentasi/{file}',
                    'description' => 'Unduh deck PPTX presentasi produksi/divisi.'],
            ],
        ]);
    }

    /**
     * GET /api/v1/admin-ai/openapi.json — skema OpenAPI untuk AI eksternal.
     */
    public function openApiSpec(): JsonResponse
    {
        return response()->json([
            'openapi' => '3.0.3',
            'info' => [
                'title' => 'EPINDO Admin AI Agent API',
                'version' => '1.0.0',
                'description' => 'Otomatisasi administrasi lintas divisi: surat, cuti, laporan, quotation, inventaris, maintenance, dashboard, HRD, meeting.',
            ],
            'paths' => [
                '/api/v1/admin-ai/ask' => [
                    'post' => [
                        'summary' => 'Kirim perintah administrasi bahasa natural',
                        'requestBody' => [
                            'required' => true,
                            'content' => [
                                'application/json' => [
                                    'schema' => [
                                        'type' => 'object',
                                        'required' => ['message'],
                                        'properties' => [
                                            'message' => ['type' => 'string'],
                                            'year' => ['type' => 'integer'],
                                            'month' => ['type' => 'integer', 'minimum' => 1, 'maximum' => 12],
                                            'division' => ['type' => 'string'],
                                        ],
                                    ],
                                ],
                            ],
                        ],
                        'responses' => [
                            '200' => ['description' => 'Hasil intent + reply + metrics + suggestions'],
                        ],
                    ],
                ],
                '/api/v1/admin-ai/context' => [
                    'get' => ['summary' => 'Konteks user & kapabilitas agent', 'responses' => ['200' => ['description' => 'OK']]],
                ],
                '/api/v1/admin-ai/tools' => [
                    'get' => ['summary' => 'Daftar tool agent', 'responses' => ['200' => ['description' => 'OK']]],
                ],
            ],
        ]);
    }

    // ==================== SHARED ====================

    private function handleAsk(Request $request): JsonResponse
    {
        $data = $request->validate([
            'message' => 'required|string|max:2000',
            'year' => 'nullable|integer',
            'month' => 'nullable|integer|between:1,12',
            'division' => 'nullable|string|max:50',
        ]);

        try {
            $result = $this->ai->answer(
                $data['message'],
                (int) ($data['year'] ?? now()->year),
                (int) ($data['month'] ?? now()->month),
                $data['division'] ?? 'ALL',
                $request->user(),
            );

            return response()->json($result);
        } catch (\Throwable $e) {
            report($e);

            return response()->json([
                'ok' => false,
                'message' => 'Terjadi kesalahan internal: ' . $e->getMessage(),
                'intent' => 'error',
            ], 500);
        }
    }
}
