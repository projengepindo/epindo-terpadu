<?php

namespace Tests\Feature;

use App\Support\SyncFreshness;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class SyncFreshnessTest extends TestCase
{
    public function test_warns_when_data_was_never_synced(): void
    {
        $this->assertSame('Data belum pernah disinkronkan.', SyncFreshness::warning(null));
    }

    public function test_no_warning_when_synced_within_the_threshold(): void
    {
        Carbon::setTestNow('2026-12-11 10:00:00');

        $this->assertNull(SyncFreshness::warning(Carbon::parse('2026-12-11 08:30:00')));

        Carbon::setTestNow();
    }

    public function test_warns_when_last_sync_is_older_than_the_threshold(): void
    {
        Carbon::setTestNow('2026-12-11 10:00:00');

        $warning = SyncFreshness::warning(Carbon::parse('2026-12-11 06:00:00'));

        $this->assertNotNull($warning);
        $this->assertStringContainsString('scheduler', $warning);

        Carbon::setTestNow();
    }
}
