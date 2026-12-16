<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\EngAiQuery;
use App\Models\User;
use App\Services\EngAi\Agent\Orchestrator;
use App\Services\EngAi\Docs\DocumentTextExtractor;
use App\Services\EngAi\EngAiReportExportService;
use App\Services\EngAi\EngAiService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Throwable;

class EngAiController extends Controller
{
    public function __construct(
        protected EngAiService $service,
        protected Orchestrator $orchestrator,
    ) {}

    public function health(): JsonResponse
    {
        return response()->json(['ok' => true, 'data' => $this->service->health()]);
    }

    public function settings(\App\Services\EngAi\EngAiSettingsService $settings): JsonResponse
    {
        return response()->json(['ok' => true, 'data' => $settings->publicSummary()]);
    }

    public function updateSettings(Request $request, \App\Services\EngAi\EngAiSettingsService $settings): JsonResponse|\Illuminate\Http\RedirectResponse
    {
        $validPresets = array_keys($settings->presets());
        $validated = $request->validate([
            'preset' => ['required', 'in:'.implode(',', $validPresets)],
            'api_key' => ['nullable', 'string', 'max:300'],
        ]);

        $active = $settings->save($validated['preset'], $validated['api_key'] ?? null);
        $summary = $settings->publicSummary();

        if ($request->expectsJson()) {
            return response()->json([
                'ok' => true,
                'message' => 'Mode Engineering AI diubah ke '.$active['label'],
                'data' => $summary,
            ]);
        }

        return back()->with('status', 'Mode Engineering AI diubah ke '.$active['label'].'.');
    }

    protected function currentUser(Request $request): User
    {
        $user = $request->user() ?? Auth::user();

        if (! $user) {
            abort(401, 'Autentikasi diperlukan.');
        }

        return $user;
    }

    public function ask(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'question' => ['required', 'string', 'min:8', 'max:4000'],
            'session_id' => ['nullable', 'integer'],
            'context' => ['nullable', 'array'],
            'context.line' => ['nullable', 'string', 'max:20'],
            'context.process' => ['nullable', 'string', 'max:50'],
            'context.parameter' => ['nullable', 'string', 'max:80'],
            'context.period' => ['nullable', 'string', 'max:20'],
            'context.deep_reasoning' => ['nullable', 'boolean'],
            'context.attachments' => ['nullable', 'array', 'max:5'],
            'context.attachments.*.name' => ['required_with:context.attachments', 'string', 'max:255'],
            'context.attachments.*.ext' => ['nullable', 'string', 'max:20'],
            'context.attachments.*.is_image' => ['nullable', 'boolean'],
            'context.attachments.*.extracted_text' => ['nullable', 'string', 'max:6000'],
        ]);

        try {
            $result = $this->service->ask(
                $this->currentUser($request),
                $validated['question'],
                $validated['context'] ?? [],
                isset($validated['session_id']) ? (int) $validated['session_id'] : null,
            );
        } catch (Throwable $e) {
            report($e);

            return response()->json([
                'ok' => false,
                'error' => 'ENG_AI_ERROR',
                'message' => $e->getMessage(),
            ], 502);
        }

        return response()->json($result);
    }

    public function askAgent(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'question' => ['required', 'string', 'min:8', 'max:4000'],
            'session_id' => ['nullable', 'integer'],
            'context' => ['nullable', 'array'],
            'context.line' => ['nullable', 'string', 'max:20'],
            'context.process' => ['nullable', 'string', 'max:50'],
            'context.parameter' => ['nullable', 'string', 'max:80'],
            'context.period' => ['nullable', 'string', 'max:20'],
            'context.deep_reasoning' => ['nullable', 'boolean'],
            'context.attachments' => ['nullable', 'array', 'max:5'],
            'context.attachments.*.name' => ['required_with:context.attachments', 'string', 'max:255'],
            'context.attachments.*.ext' => ['nullable', 'string', 'max:20'],
            'context.attachments.*.is_image' => ['nullable', 'boolean'],
            'context.attachments.*.extracted_text' => ['nullable', 'string', 'max:6000'],
        ]);

        try {
            $result = $this->orchestrator->run(
                $this->currentUser($request),
                $validated['question'],
                $validated['context'] ?? [],
                isset($validated['session_id']) ? (int) $validated['session_id'] : null,
            );

            if (! $result['ok']) {
                return response()->json([
                    'ok' => false,
                    'error' => 'ENG_AI_AGENT_ERROR',
                    'message' => $result['error'] ?? 'Orkestrasi agen gagal.',
                ], 502);
            }

            return response()->json($result);
        } catch (Throwable $e) {
            report($e);

            return response()->json([
                'ok' => false,
                'error' => 'ENG_AI_AGENT_ERROR',
                'message' => $e->getMessage(),
            ], 502);
        }
    }

    public function askAgentStream(Request $request)
    {
        $validated = $request->validate([
            'question' => ['required', 'string', 'min:8', 'max:4000'],
            'session_id' => ['nullable', 'integer'],
            'context' => ['nullable', 'array'],
            'context.line' => ['nullable', 'string', 'max:20'],
            'context.process' => ['nullable', 'string', 'max:50'],
            'context.parameter' => ['nullable', 'string', 'max:80'],
            'context.period' => ['nullable', 'string', 'max:20'],
            'context.deep_reasoning' => ['nullable', 'boolean'],
            'context.attachments' => ['nullable', 'array', 'max:5'],
            'context.attachments.*.name' => ['required_with:context.attachments', 'string', 'max:255'],
            'context.attachments.*.ext' => ['nullable', 'string', 'max:20'],
            'context.attachments.*.is_image' => ['nullable', 'boolean'],
            'context.attachments.*.extracted_text' => ['nullable', 'string', 'max:6000'],
        ]);

        $user = $this->currentUser($request);
        $question = $validated['question'];
        $context = $validated['context'] ?? [];
        $sessionId = isset($validated['session_id']) ? (int) $validated['session_id'] : null;

        return response()->stream(function () use ($user, $question, $context, $sessionId) {
            $orchestrator = $this->orchestrator;

            foreach ($orchestrator->runStream($user, $question, $context, $sessionId) as $chunk) {
                echo 'data: '.json_encode($chunk, JSON_UNESCAPED_UNICODE)."\n\n";
                @ob_flush();
                @flush();
            }
        }, 200, [
            'Content-Type' => 'text/event-stream',
            'Cache-Control' => 'no-cache',
            'X-Accel-Buffering' => 'no',
            'Connection' => 'keep-alive',
        ]);
    }

    /**
     * Upload gambar atau dokumen dari chat Engineering AI (terbuka untuk semua user login).
     * Mengekstrak teks/ringkasan file agar langsung dapat dibaca oleh Engineering AI.
     */
    public function uploadAttachment(Request $request, DocumentTextExtractor $extractor): JsonResponse
    {
        $user = $this->currentUser($request);

        $request->validate([
            'file' => ['required', 'file', 'mimes:pdf,docx,xlsx,xls,csv,txt,md,png,jpg,jpeg,webp', 'max:20480'],
        ], [
            'file.required' => 'Pilih file atau gambar terlebih dahulu.',
            'file.mimes' => 'Format yang didukung: PDF, DOCX, XLSX, XLS, CSV, TXT, MD, PNG, JPG, JPEG, WEBP.',
            'file.max' => 'Ukuran file maksimal 20 MB.',
        ]);

        $file = $request->file('file');
        $originalName = $file->getClientOriginalName();
        $ext = strtolower($file->getClientOriginalExtension() ?: pathinfo($originalName, PATHINFO_EXTENSION));
        $isImage = in_array($ext, ['png', 'jpg', 'jpeg', 'webp'], true);
        $sizeKb = round(($file->getSize() ?: 0) / 1024, 1);

        $safeBase = preg_replace('/[^A-Za-z0-9._\- ]/', '_', pathinfo($originalName, PATHINFO_FILENAME));
        $storedName = date('Ymd_His').'_'.Str::random(6).'_'.trim($safeBase ?: 'lampiran').'.'.$ext;
        $dir = storage_path('app/eng-ai-uploads/user_'.$user->id);

        if (! is_dir($dir) && ! @mkdir($dir, 0775, true) && ! is_dir($dir)) {
            return response()->json(['ok' => false, 'message' => 'Gagal membuat folder penyimpanan lampiran.'], 500);
        }

        $file->move($dir, $storedName);
        $fullPath = $dir.DIRECTORY_SEPARATOR.$storedName;

        $extractedText = '';
        $extractorUsed = 'none';
        $warning = null;

        try {
            if ($isImage) {
                $dims = @getimagesize($fullPath);
                $dimStr = $dims ? "{$dims[0]}x{$dims[1]} px" : 'ukuran tidak diketahui';
                $metaHeader = "[Lampiran Gambar: {$originalName} | {$dimStr} | {$sizeKb} KB]";

                // Coba OCR tesseract jika tersedia di sistem
                $ocrText = '';
                try {
                    $res = $extractor->extract($fullPath);
                    $ocrText = trim(implode("\n", array_column($res['pages'] ?? [], 'text')));
                    $extractorUsed = $res['extractor'] ?? 'ocr';
                } catch (Throwable $ocrErr) {
                    $warning = 'OCR gambar belum aktif di server; AI menerima metadata gambar & catatan pertanyaan Anda.';
                }

                $extractedText = $ocrText !== ''
                    ? $metaHeader."\nTeks terbaca dari gambar (OCR):\n".Str::limit($ocrText, 3200)
                    : $metaHeader."\n(Gambar terlampir tanpa teks OCR otomatis. Jelaskan detail visual/angka pada gambar dalam pertanyaan Anda bila diperlukan.)";
            } else {
                $res = $extractor->extract($fullPath);
                $extractorUsed = $res['extractor'] ?? $ext;
                $rawText = trim(implode("\n\n", array_map(
                    fn ($p) => ($p['number'] ? "[Hal {$p['number']}]\n" : '').trim((string) ($p['text'] ?? '')),
                    $res['pages'] ?? []
                )));
                $extractedText = $rawText !== ''
                    ? "[Lampiran Dokumen: {$originalName} | {$sizeKb} KB]\n".Str::limit($rawText, 3500)
                    : "[Lampiran Dokumen: {$originalName} | {$sizeKb} KB]\n(Tidak ada teks yang dapat diekstrak dari dokumen ini.)";
                if (! empty($res['warnings'])) {
                    $warning = implode(' ', $res['warnings']);
                }
            }
        } catch (Throwable $e) {
            $warning = $e->getMessage();
            $extractedText = "[Lampiran: {$originalName} | {$sizeKb} KB]\n(Gagal mengekstrak isi otomatis: {$e->getMessage()})";
        }

        return response()->json([
            'ok' => true,
            'attachment' => [
                'name' => $originalName,
                'ext' => $ext,
                'is_image' => $isImage,
                'size_kb' => $sizeKb,
                'extractor' => $extractorUsed,
                'extracted_text' => $extractedText,
                'preview' => Str::limit($extractedText, 180),
                'warning' => $warning,
            ],
        ]);
    }

    public function context(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'line' => ['nullable', 'string', 'max:20'],
            'process' => ['nullable', 'string', 'max:50'],
            'parameter' => ['nullable', 'string', 'max:80'],
            'period' => ['nullable', 'string', 'max:20'],
        ]);

        return response()->json([
            'ok' => true,
            'data' => [
                'line' => $validated['line'] ?? null,
                'process' => $validated['process'] ?? null,
                'parameter' => $validated['parameter'] ?? null,
                'period' => $validated['period'] ?? null,
                'hints' => [
                    'Gunakan QCPC terbaru sebagai baseline.',
                    'Sertakan periode pembanding 30 hari untuk mendeteksi drift parameter.',
                ],
                'sources' => [
                    'internal' => ['qcpc', 'process_parameters', 'sop', 'datasheet', 'history'],
                    'external' => ['arxiv', 'europe_pmc', 'forum', 'vendor_tds'],
                ],
            ],
        ]);
    }

    public function history(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'session_id' => ['nullable', 'integer'],
            'limit' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);

        return response()->json([
            'ok' => true,
            'data' => $this->service->history(
                $this->currentUser($request),
                isset($validated['session_id']) ? (int) $validated['session_id'] : null,
                (int) ($validated['limit'] ?? 30),
            ),
        ]);
    }

    public function feedback(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'query_id' => ['required', 'integer'],
            'rating' => ['required', 'in:helpful,partially,not_helpful'],
            'comment' => ['nullable', 'string', 'max:1000'],
        ]);

        try {
            $result = $this->service->feedback(
                $this->currentUser($request),
                (int) $validated['query_id'],
                $validated['rating'],
                $validated['comment'] ?? null,
            );
        } catch (Throwable $e) {
            return response()->json(['ok' => false, 'message' => $e->getMessage()], 422);
        }

        return response()->json($result);
    }

    /**
     * Ekspor hasil analisis Engineering AI menjadi file PowerPoint (.pptx) siap edit.
     */
    public function exportPptx(Request $request, EngAiQuery $engAiQuery, EngAiReportExportService $exporter): BinaryFileResponse
    {
        $user = $this->currentUser($request);
        $canViewAll = in_array($user->role?->value, ['super_admin', 'management', 'division_head'], true);
        abort_unless($canViewAll || (int) $engAiQuery->user_id === (int) $user->id, 403, 'Anda tidak memiliki akses untuk mengunduh laporan ini.');

        $engAiQuery->loadMissing('user');
        $generated = $exporter->generatePptx($engAiQuery);

        return response()
            ->download($generated['path'], $generated['filename'], [
                'Content-Type' => 'application/vnd.openxmlformats-officedocument.presentationml.presentation',
            ])
            ->deleteFileAfterSend(true);
    }

    /**
     * Ekspor hasil analisis Engineering AI menjadi PDF laporan teknis standar industri.
     */
    public function exportPdf(Request $request, EngAiQuery $engAiQuery, EngAiReportExportService $exporter): Response
    {
        $user = $this->currentUser($request);
        $canViewAll = in_array($user->role?->value, ['super_admin', 'management', 'division_head'], true);
        abort_unless($canViewAll || (int) $engAiQuery->user_id === (int) $user->id, 403, 'Anda tidak memiliki akses untuk mengunduh laporan ini.');

        $engAiQuery->loadMissing('user');
        $generated = $exporter->generatePdf($engAiQuery);

        return response($generated['binary'], 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="'.$generated['filename'].'"',
        ]);
    }

    public function openApiSpec(): JsonResponse
    {
        return response()->json([
            'openapi' => '3.1.0',
            'info' => ['title' => 'EPINDO Engineering AI Agent API', 'version' => '0.1.0'],
            'paths' => [
                '/api/v1/eng-ai/health' => ['get' => ['summary' => 'Status konfigurasi EAA']],
                '/api/v1/eng-ai/ask' => ['post' => ['summary' => 'Tanya Engineering AI Agent']],
                '/api/v1/eng-ai/context' => ['get' => ['summary' => 'Konteks engineering']],
                '/api/v1/eng-ai/history' => ['get' => ['summary' => 'Riwayat konsultasi']],
                '/api/v1/eng-ai/feedback' => ['post' => ['summary' => 'Umpan balik jawaban']],
            ],
        ]);
    }
}
