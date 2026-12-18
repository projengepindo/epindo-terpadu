<?php

namespace App\Http\Controllers\EngAi;

use App\Http\Controllers\Controller;
use App\Models\EngAiDocument;
use App\Services\EngAi\Docs\DocsIngestor;
use App\Services\EngAi\EngAiService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Throwable;

class DocumentsAddController extends Controller
{
    /**
     * Tampilkan form penambahan dokumentasi Engineering AI.
     */
    public function index()
    {
        if (! auth()->user()?->hasPermissionTo('master.manage')) {
            abort(403, 'Akses ditolak. Hanya super admin yang dapat menambah dokumen.');
        }

        $kinds = ['sop', 'manual', 'datasheet', 'tds', 'other'];
        $kindLabels = [
            'sop' => 'SOP',
            'manual' => 'Manual Operasional',
            'datasheet' => 'Data Sheet',
            'tds' => 'Technical Data Sheet (TDS)',
            'other' => 'Lainnya',
        ];
        $kindDescriptions = [
            'sop' => 'Prosedur Operat Standar',
            'manual' => 'Manual operasional / buku panduan',
            'datasheet' => 'Data teknik produk / peralatan',
            'tds' => 'Technical Data Sheet vendor (kimia, coating, dll)',
            'other' => 'Dokumen engineering lainnya',
        ];

        return view('eng-ai.documents-add', [
            'kindOptions' => $kinds,
            'kindLabels' => $kindLabels,
            'kindDescriptions' => $kindDescriptions,
            'credibilityOptions' => (array) config('eng_ai.docs.credibility', []),
            'docsRoot' => (string) config('eng_ai.docs.path', storage_path('app/eng-docs')),
            'engAiHealth' => $this->getEngAiHealth(),
        ]);
    }

    /**
     * Proses penambahan dokumentasi (upload file lokal atau unduh dari URL).
     */
    public function store(Request $request)
    {
        if (! auth()->user()?->hasPermissionTo('master.manage')) {
            return response()->json([
                'ok' => false,
                'message' => 'Akses ditolak. Hanya super admin yang dapat menambah dokumen.',
            ], 403);
        }

        $validated = $request->validate([
            // Tanpa "sometimes" agar required_if benar-benar memaksa isi saat metode dipilih.
            'method' => ['required', 'in:local,external'],
            'kind' => ['required', 'in:sop,manual,datasheet,tds,other'],
            'file' => ['exclude_unless:method,local', 'required', 'file', 'mimes:pdf,docx,xlsx,xls,txt,md,csv', 'max:51200'],
            'url' => ['exclude_unless:method,external', 'required', 'url', 'max:500'],
            'title' => ['nullable', 'string', 'max:255'],
            'line' => ['nullable', 'string', 'max:100'],
            'document_no' => ['nullable', 'string', 'max:100'],
            'revision' => ['nullable', 'string', 'max:50'],
            'effective_date' => ['nullable', 'date', 'after_or_equal:2000-01-01'],
            'source' => ['nullable', 'string', 'max:255'],
        ], [
            'file.required' => 'File dokumen wajib dipilih untuk metode Lokal.',
            'file.mimes' => 'Format file harus: pdf, docx, xlsx, xls, txt, md, atau csv.',
            'file.max' => 'Ukuran file maksimal 50 MB.',
            'url.required' => 'URL wajib diisi untuk metode Eksternal.',
            'url.url' => 'Format URL tidak valid (contoh: https://vendor.com/tds/spesifikasi.pdf).',
        ]);

        $kind = (string) $validated['kind'];

        try {
            return $validated['method'] === 'local'
                ? $this->storeLocal($request, $kind)
                : $this->storeExternal($request, $kind);
        } catch (Throwable $e) {
            report($e);

            return response()->json([
                'ok' => false,
                'message' => 'Terjadi kesalahan saat mengindeks dokumen: '.$e->getMessage(),
            ], 500);
        }
    }

    /**
     * Simpan dokumen hasil upload ke folder {docsRoot}/{kind}/ lalu indeks.
     */
    protected function storeLocal(Request $request, string $kind)
    {
        $file = $request->file('file');

        if ($file === null) {
            return response()->json([
                'ok' => false,
                'message' => 'File dokumen tidak ditemukan. Silakan pilih file terlebih dahulu.',
            ], 422);
        }

        // Nama file dibersihkan agar aman di semua filesystem.
        $original = $file->getClientOriginalName();
        $safeName = preg_replace('/[^A-Za-z0-9._\- ]/', '_', pathinfo($original, PATHINFO_FILENAME));
        $extension = strtolower($file->getClientOriginalExtension() ?: ($file->getClientOriginalName() ? pathinfo($original, PATHINFO_EXTENSION) : 'bin'));
        $fileName = trim($safeName !== '' ? $safeName : 'dokumen-'.time()).($extension !== '' ? '.'.$extension : '');

        $targetDir = storage_path('app/eng-docs/'.$kind);

        if (! is_dir($targetDir) && ! @mkdir($targetDir, 0775, true) && ! is_dir($targetDir)) {
            return response()->json([
                'ok' => false,
                'message' => "Gagal membuat folder penyimpanan: {$targetDir}",
            ], 500);
        }

        $file->move($targetDir, $fileName);
        $filePath = $targetDir.DIRECTORY_SEPARATOR.$fileName;
        $relative = $kind.'/'.$fileName;

        // Catat metadata ke manifest.json agar terbaca DocsIngestor.
        $this->updateManifest(storage_path('app/eng-docs'), $fileName, $request, $kind);

        $stats = $this->runIngestor(storage_path('app/eng-docs'), $kind);

        return response()->json([
            'ok' => true,
            'message' => "Dokumen '{$fileName}' berhasil diindeks ke knowledge base Engineering AI ({$kind}).",
            'file' => $fileName,
            'kind' => $kind,
            'path' => str_replace('\\', '/', $filePath),
            'address' => 'storage/app/eng-docs/'.$relative,
            'indexed_files' => $stats['indexed_files'] ?? 0,
            'chunks' => $stats['chunks'] ?? 0,
            'credibility' => (float) (config('eng_ai.docs.credibility')[$kind] ?? 0.75),
        ]);
    }

    /**
     * Unduh dokumen dari URL eksternal ke folder {docsRoot}/{kind}/ lalu indeks.
     */
    protected function storeExternal(Request $request, string $kind)
    {
        $url = (string) $request->input('url');

        $response = Http::timeout(60)
            ->withUserAgent('EPINDO-EAA/1.0 (engineering knowledge ingestion; contact: admin)')
            ->get($url);

        if ($response->failed()) {
            return response()->json([
                'ok' => false,
                'message' => "Gagal mengunduh dokumen dari URL (HTTP {$response->status()}). Pastikan URL dapat diakses dari server.",
            ], 422);
        }

        $contentType = strtolower((string) $response->header('content-type'));
        $isPdfUrl = str_ends_with(strtolower(parse_url($url, PHP_URL_PATH) ?? ''), '.pdf');
        $isPdf = str_contains($contentType, 'pdf') || $isPdfUrl;
        $isTextOrHtml = str_contains($contentType, 'text/html') || str_contains($contentType, 'text/plain') || str_contains($contentType, 'text/markdown');

        if (! $isPdf && ! $isTextOrHtml) {
            return response()->json([
                'ok' => false,
                'message' => "URL harus mengarah ke PDF atau halaman teks/HTML (Content-Type: {$contentType}).",
            ], 422);
        }

        $targetDir = storage_path('app/eng-docs/'.$kind);

        if (! is_dir($targetDir) && ! @mkdir($targetDir, 0775, true) && ! is_dir($targetDir)) {
            return response()->json([
                'ok' => false,
                'message' => "Gagal membuat folder penyimpanan: {$targetDir}",
            ], 500);
        }

        $fileName = $this->fileNameFromUrl($url, $request);
        if (! $isPdf) {
            $fileName = preg_replace('/\.pdf$/i', '', $fileName).'.txt';
            $body = (string) $response->body();
            if (str_contains($contentType, 'html')) {
                $body = preg_replace('/<(script|style|noscript)\b[^>]*>.*?<\/\1>/is', ' ', $body) ?? $body;
                $body = html_entity_decode(strip_tags($body), ENT_QUOTES | ENT_HTML5, 'UTF-8');
                $body = preg_replace('/[ \t]+/', ' ', $body) ?? $body;
                $body = preg_replace('/\n{3,}/', "\n\n", trim($body)) ?? trim($body);
            }
            $fileContent = "Sumber Eksternal: {$url}\n\n".Str::limit($body, 120000, '');
        } else {
            $fileContent = $response->body();
        }

        $filePath = $targetDir.DIRECTORY_SEPARATOR.$fileName;
        file_put_contents($filePath, $fileContent);
        $relative = $kind.'/'.$fileName;

        $this->updateManifest(storage_path('app/eng-docs'), $fileName, $request, $kind, $url);

        $stats = $this->runIngestor(storage_path('app/eng-docs'), $kind);

        if (($stats['chunks'] ?? 0) === 0) {
            @unlink($filePath);

            return response()->json([
                'ok' => false,
                'message' => 'PDF berhasil diunduh tetapi tidak mengandung teks yang dapat diekstrak (kemungkinan hasil scan). Gunakan PDF bertext atau aktifkan OCR.',
            ], 422);
        }

        return response()->json([
            'ok' => true,
            'message' => "Dokumen dari URL berhasil diunduh dan diindeks ke knowledge base ({$kind}).",
            'file' => $fileName,
            'kind' => $kind,
            'url' => $url,
            'path' => str_replace('\\', '/', $filePath),
            'address' => 'storage/app/eng-docs/'.$relative,
            'indexed_files' => $stats['indexed_files'] ?? 0,
            'chunks' => $stats['chunks'] ?? 0,
            'credibility' => (float) (config('eng_ai.docs.credibility')[$kind] ?? 0.75),
        ]);
    }

    /**
     * Jalankan DocsIngestor untuk satu jenis dokumen.
     *
     * @return array<string, mixed>
     */
    protected function runIngestor(string $root, string $kind): array
    {
        try {
            return app(DocsIngestor::class)->ingest(
                path: $root,
                only: [$kind],
                prune: false,
                dryRun: false,
                force: false,
                limit: 0,
            );
        } catch (Throwable $e) {
            report($e);

            return ['indexed_files' => 0, 'chunks' => 0, 'errors' => [$e->getMessage()]];
        }
    }

    /**
     * Perbarui manifest.json dengan metadata dokumen.
     */
    protected function updateManifest(string $root, string $fileName, Request $request, string $kind, ?string $url = null): void
    {
        $manifestFile = $root.'/manifest.json';
        $manifest = [];

        if (is_file($manifestFile)) {
            $decoded = json_decode((string) file_get_contents($manifestFile), true);
            $manifest = is_array($decoded) ? $decoded : [];

            if (! isset($manifest['files']) || ! is_array($manifest['files'])) {
                $manifest['files'] = [];
            }
        }

        $manifest['files'][$fileName] = array_merge($manifest['files'][$fileName] ?? [], array_filter([
            'kind' => $kind,
            'document_no' => $request->filled('document_no') ? $request->string('document_no')->trim() : null,
            'revision' => $request->filled('revision') ? $request->string('revision')->trim() : null,
            'effective_date' => $request->filled('effective_date') ? $request->string('effective_date')->trim() : null,
            'line' => $request->filled('line') ? $request->string('line')->trim() : null,
            'title' => $request->filled('title') ? $request->string('title')->trim() : null,
            'source' => $request->filled('source') ? $request->string('source')->trim() : ($url !== null ? 'external_url' : null),
            'url' => $url,
        ], fn ($v) => $v !== null && $v !== ''));

        file_put_contents($manifestFile, json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
    }

    /**
     * Susun nama file dari URL.
     */
    protected function fileNameFromUrl(string $url, Request $request): string
    {
        $path = parse_url($url, PHP_URL_PATH) ?? '';
        $base = basename($path);

        if ($base === '' || $base === '/' || ! str_ends_with(strtolower($base), '.pdf')) {
            $base = ($request->filled('title') ? Str::slug($request->string('title')) : 'tds-'.Str::random(6)).'.pdf';
        }

        return preg_replace('/[^A-Za-z0-9._\- ]/', '_', $base);
    }

    /**
     * Health status EAA untuk panel info form.
     *
     * @return array<string, mixed>
     */
    protected function getEngAiHealth(): array
    {
        try {
            return app(EngAiService::class)->health();
        } catch (Throwable $e) {
            return [
                'configured' => false,
                'indexed_documents' => EngAiDocument::query()->where('source_type', 'doc')->count(),
                'embedded_documents' => 0,
                'vector_driver' => 'auto',
            ];
        }
    }
}
