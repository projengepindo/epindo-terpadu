<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\EngAi\Agent\Orchestrator;
use App\Services\EngAi\EngAiService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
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
