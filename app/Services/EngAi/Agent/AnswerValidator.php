<?php

namespace App\Services\EngAi\Agent;

/**
 * Validator dan penjamin kualitas jawaban agen.
 *
 * Memeriksa:
 *  - Apakah jawaban mengandung sitasi untuk klaim faktual.
 *  - Apakah confidence cukup di atas threshold.
 *  - Apakah tidak ada klaim di luar bukti yang diberikan.
 */
class AnswerValidator
{
    public function __construct(
        protected float $minConfidence = 0.60,
        protected bool $requireCitation = true,
    ) {}

    /**
     * @param  array<string, mixed>  $answerData
     * @return array{valid: bool, score: float, issues: array<int, string>}
     */
    public function validate(array $answerData): array
    {
        $issues = [];
        $score = 1.0;

        $answer = (string) ($answerData['answer'] ?? '');
        $citations = (array) ($answerData['citations'] ?? []);
        $confidence = (float) ($answerData['confidence'] ?? 1.0);
        $evidenceCount = (int) ($answerData['evidence_count'] ?? 0);

        if ($confidence < $this->minConfidence) {
            $issues[] = sprintf(
                'Confidence %.2f di bawah threshold %.2f.',
                $confidence,
                $this->minConfidence
            );
            $score -= 0.3;
        }

        if ($this->requireCitation && $citations === []) {
            $issues[] = 'Jawaban tidak memiliki sitasi bukti.';
            $score -= 0.4;
        }

        if ($evidenceCount === 0 && $answer !== '') {
            $issues[] = 'Jawaban dihasilkan tanpa bukti retrieved.';
            $score -= 0.3;
        }

        // Deteksi klaim angka yang tidak didukung sitasi (heuristik sederhana).
        if (preg_match_all('/\b\d+(?:[.,]\d+)?\s*(?:%|°C|A\/dm²|g\/L|detik|jam|menit)\b/', $answer, $matches) > 0) {
            if ($citations === []) {
                $issues[] = 'Klaim angka standar tanpa sitasi bukti.';
                $score -= 0.2;
            }
        }

        $score = max(0.0, min(1.0, $score));

        return [
            'valid' => $score >= $this->minConfidence && $issues === [],
            'score' => round($score, 3),
            'issues' => $issues,
        ];
    }
}
