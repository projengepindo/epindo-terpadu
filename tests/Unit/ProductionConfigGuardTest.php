<?php

namespace Tests\Unit;

use App\Support\ProductionConfigGuard;
use PHPUnit\Framework\TestCase;
use RuntimeException;

class ProductionConfigGuardTest extends TestCase
{
    public function test_non_production_environment_accepts_example_configuration(): void
    {
        ProductionConfigGuard::assertSafe(false, true, ProductionConfigGuard::DEFAULT_REVERB_SECRET);

        $this->addToAssertionCount(1);
    }

    public function test_production_rejects_debug_mode(): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('APP_DEBUG');

        ProductionConfigGuard::assertSafe(true, true, 'a-random-secret');
    }

    public function test_production_rejects_example_reverb_secret(): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('REVERB_APP_SECRET');

        ProductionConfigGuard::assertSafe(true, false, ProductionConfigGuard::DEFAULT_REVERB_SECRET);
    }

    public function test_production_accepts_hardened_configuration(): void
    {
        ProductionConfigGuard::assertSafe(true, false, 'a-random-secret');

        $this->addToAssertionCount(1);
    }
}
