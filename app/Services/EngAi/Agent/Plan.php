<?php

namespace App\Services\EngAi\Agent;

/**
 * Rencana eksekusi agen yang dihasilkan Planner.
 *
 * Berisi strategi retrieval, tool yang akan dijalankan, dan parameter
 * pengontrol eksekusi agen.
 */
class Plan
{
    public string $question;

    public string $intent;

    public array $context;

    public bool $deepReasoning;

    public int $topK;

    public string $retrievalDriver;

    public float $confidenceThreshold;

    public array $tools; // daftar nama tool yang akan dijalankan

    public array $toolParams; // parameter per tool

    public bool $requireCitation;

    public int $maxToolSteps;

    public function __construct(
        string $question,
        string $intent,
        array $context,
        bool $deepReasoning = false,
        int $topK = 6,
        string $retrievalDriver = 'auto',
        float $confidenceThreshold = 0.60,
        array $tools = [],
        array $toolParams = [],
        bool $requireCitation = true,
        int $maxToolSteps = 3,
    ) {
        $this->question = $question;
        $this->intent = $intent;
        $this->context = $context;
        $this->deepReasoning = $deepReasoning;
        $this->topK = $topK;
        $this->retrievalDriver = $retrievalDriver;
        $this->confidenceThreshold = $confidenceThreshold;
        $this->tools = $tools;
        $this->toolParams = $toolParams;
        $this->requireCitation = $requireCitation;
        $this->maxToolSteps = $maxToolSteps;
    }

    public function toArray(): array
    {
        return [
            'question' => $this->question,
            'intent' => $this->intent,
            'context' => $this->context,
            'deep_reasoning' => $this->deepReasoning,
            'top_k' => $this->topK,
            'retrieval_driver' => $this->retrievalDriver,
            'confidence_threshold' => $this->confidenceThreshold,
            'tools' => $this->tools,
            'tool_params' => $this->toolParams,
            'require_citation' => $this->requireCitation,
            'max_tool_steps' => $this->maxToolSteps,
        ];
    }
}
