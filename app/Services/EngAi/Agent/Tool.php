<?php

namespace App\Services\EngAi\Agent;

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
