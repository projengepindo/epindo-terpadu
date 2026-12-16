<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\EpiChatService;
use App\Services\EpiTtsService;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Throwable;

class EpiChatController extends Controller
{
    public function __construct(
        private readonly EpiChatService $chatService,
        private readonly EpiTtsService $ttsService,
    ) {}

    /**
     * Handle natural-language Indonesian question for EPI chat.
     */
    public function ask(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'message' => ['required', 'string', 'max:600'],
            'year' => ['nullable', 'integer', 'min:2020', 'max:2035'],
            'month' => ['nullable', 'integer', 'min:1', 'max:12'],
            'line' => ['nullable', 'string', 'max:12'],
            'date_from' => ['nullable', 'string', 'max:15'],
            'date_to' => ['nullable', 'string', 'max:15'],
        ]);

        $simDate = session('sim_date');
        $refDate = $simDate ? Carbon::parse($simDate)->startOfDay() : null;

        $result = $this->chatService->answer(
            question: $validated['message'],
            year: (int) ($validated['year'] ?? 2026),
            month: (int) ($validated['month'] ?? 11),
            activeLine: (string) ($validated['line'] ?? 'ALL'),
            dateFrom: $validated['date_from'] ?? null,
            dateTo: $validated['date_to'] ?? null,
            referenceDate: $refDate,
            userName: (string) (Auth::user()?->name ?? ''),
            user: Auth::user(),
        );

        return response()->json($result);
    }

    /**
     * Synthesize authentic Indonesian female voice audio (`audio/mpeg`, `id-ID`)
     * for natural playback on both Laptop and Mobile HP browsers (with automatic client-side fallback).
     */
    public function tts(Request $request): Response|JsonResponse|BinaryFileResponse
    {
        $validated = $request->validate([
            'text' => ['required', 'string', 'max:800'],
        ]);

        $clean = trim((string) preg_replace('/\s+/', ' ', strip_tags($validated['text'])));
        if ($clean === '') {
            return response()->json(['ok' => false, 'message' => 'Teks kosong.'], 422);
        }

        try {
            $mp3Path = $this->ttsService->synthesize($clean);

            return response()->file($mp3Path, [
                'Content-Type' => 'audio/mpeg',
                'Cache-Control' => 'private, max-age=300',
            ]);
        } catch (Throwable $e) {
            Log::warning('EpiTts controller error: '.$e->getMessage());

            return response()->json(['ok' => false, 'fallback' => true, 'error' => $e->getMessage()], 503);
        }
    }

    public function feedback(Request $request, \App\Services\EpiLearningService $learning): JsonResponse
    {
        $validated = $request->validate([
            'interaction_id' => ['required', 'integer', 'min:1'],
            'vote' => ['required', 'integer', 'in:-1,1'],
            'correction' => ['nullable', 'string', 'max:600'],
        ]);

        $learning->recordFeedback(
            (int) $validated['interaction_id'],
            (int) $validated['vote'],
            $validated['correction'] ?? null,
            Auth::user(),
        );

        return response()->json(['ok' => true]);
    }
}
