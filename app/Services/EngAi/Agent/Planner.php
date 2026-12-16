<?php

namespace App\Services\EngAi\Agent;

/**
 * Planner menentukan strategi eksekusi agen berdasarkan pertanyaan dan konteks.
 *
 * Output: Plan yang menentukan intent, driver retrieval, tool mana yang akan
 * dipanggil, dan parameter kontrol eksekusi.
 */
class Planner
{
    public function __construct(protected array $intentTools = [])
    {
        if ($this->intentTools === []) {
            $this->intentTools = [
                'defect_analysis' => ['defect_tool', 'chemistry_tool'],
                'parameter_opt' => ['chemistry_tool'],
                'root_cause' => ['defect_tool', 'root_cause_tool'],
                'maintenance' => ['maintenance_tool'],
                'general' => [],
            ];
        }
    }

    /**
     * Buat rencana eksekusi dari pertanyaan dan hasil deteksi intent.
     *
     * @param  array{intent?: string, line?: string, process?: string,
     *   parameter?: string, period?: string, deep_reasoning?: bool}  $context
     */
    public function plan(string $question, array $context): Plan
    {
        $intent = $context['intent'] ?? 'general';

        $tools = $this->intentTools[$intent] ?? [];

        $deepReasoning = (bool) ($context['deep_reasoning'] ?? false);

        $runtime = app(\App\Services\EngAi\EngAiSettingsService::class)->active();

        return new Plan(
            question: $question,
            intent: $intent,
            context: $context,
            deepReasoning: $deepReasoning,
            topK: max(1, (int) $runtime['top_k']),
            retrievalDriver: (string) $runtime['retrieval_driver'],
            confidenceThreshold: (float) config('eng_ai.guardrails.min_confidence', 0.60),
            tools: $tools,
            toolParams: $this->buildToolParams($intent, $context),
            requireCitation: (bool) config('eng_ai.guardrails.require_citation', true),
            maxToolSteps: 3,
        );
    }

    /**
     * @param  array<string, mixed>  $context
     * @return array<string, array<string, mixed>>
     */
    protected function buildToolParams(string $intent, array $context): array
    {
        $params = [];

        if (in_array('defect_tool', $this->intentTools[$intent] ?? [], true)) {
            $params['defect_tool'] = [
                'defect_name' => $context['defect_name'] ?? null,
                'line' => $context['line'] ?? null,
                'process' => $context['process'] ?? null,
            ];
        }

        if (in_array('chemistry_tool', $this->intentTools[$intent] ?? [], true)) {
            $params['chemistry_tool'] = [
                'process' => $context['process'] ?? null,
                'parameter' => $context['parameter'] ?? null,
                'line' => $context['line'] ?? null,
            ];
        }

        if (in_array('root_cause_tool', $this->intentTools[$intent] ?? [], true)) {
            $params['root_cause_tool'] = [
                'defect_name' => $context['defect_name'] ?? null,
                'line' => $context['line'] ?? null,
            ];
        }

        return $params;
    }
}
