<?php

namespace App\Services\EngAi\Agent;

/**
 * Hasil eksekusi satu tool agen.
 */
class ToolResult
{
    public string $tool;

    public bool $success;

    public array $data;

    public string $message;

    public float $confidence;

    public array $citations;

    public function __construct(
        string $tool,
        bool $success,
        array $data = [],
        string $message = '',
        float $confidence = 1.0,
        array $citations = [],
    ) {
        $this->tool = $tool;
        $this->success = $success;
        $this->data = $data;
        $this->message = $message;
        $this->confidence = $confidence;
        $this->citations = $citations;
    }

    public function toArray(): array
    {
        return [
            'tool' => $this->tool,
            'success' => $this->success,
            'data' => $this->data,
            'message' => $this->message,
            'confidence' => $this->confidence,
            'citations' => $this->citations,
        ];
    }
}

/**
 * Antarmuka setiap tool agen Engineering AI.
 */
interface Tool
{
    public function name(): string;

    /**
     * @param  array<string, mixed>  $params
     */
    public function execute(array $params): ToolResult;

    public function isApplicable(array $context): bool;
}
