<?php

namespace Tests\Feature;

use App\Models\OpacPlan;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SyncOpacMasterCommandTest extends TestCase
{
    use RefreshDatabase;

    public function test_fails_when_plan_for_the_year_is_missing(): void
    {
        $this->artisan('opac:sync-master', ['year' => 2026])
            ->expectsOutputToContain('OPAC Plan tahun 2026 belum tersedia.')
            ->assertFailed();
    }

    public function test_fails_for_a_year_before_the_sync_start_date(): void
    {
        OpacPlan::create(['year' => 2025]);

        $this->artisan('opac:sync-master', ['year' => 2025])
            ->expectsOutputToContain('Sinkronisasi dibatasi mulai tanggal')
            ->assertFailed();
    }

    public function test_schedule_runs_opac_erp_and_kpi_sync_hourly_in_order(): void
    {
        $events = collect(app(Schedule::class)->events())
            ->mapWithKeys(fn ($event) => [$this->commandName($event->command) => $event->expression]);

        $this->assertSame('0 * * * *', $events['opac:sync-master']);
        $this->assertSame('10 * * * *', $events['erp:sync']);
        $this->assertSame('20 * * * *', $events['kpi:sync-system']);
    }

    private function commandName(?string $command): ?string
    {
        if ($command === null) {
            return null;
        }

        return collect(['opac:sync-master', 'erp:sync', 'kpi:sync-system'])
            ->first(fn (string $name) => str_contains($command, $name));
    }
}
