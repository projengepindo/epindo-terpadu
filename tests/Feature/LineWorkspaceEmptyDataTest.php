<?php

namespace Tests\Feature;

use App\Services\LineWorkspaceService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LineWorkspaceEmptyDataTest extends TestCase
{
    use RefreshDatabase;

    public function test_inspection_and_customer_return_lists_stay_empty_without_data(): void
    {
        $workspace = app(LineWorkspaceService::class)->build('PZ6', 2026, 11);

        $this->assertSame([], $workspace['inspection_details']);
        $this->assertSame([], $workspace['customer_returns']);
    }

    public function test_workspace_never_contains_sample_inspection_or_claim_rows(): void
    {
        $workspace = json_encode(app(LineWorkspaceService::class)->build('PZ6', 2026, 11));

        $this->assertStringNotContainsString('KRK-2045', $workspace);
        $this->assertStringNotContainsString('EPINDO-001', $workspace);
        $this->assertStringNotContainsString('DUMMY-', $workspace);
        $this->assertStringNotContainsString('Sinar Baja Nusantara', $workspace);
    }
}
