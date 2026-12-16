<?php

namespace Tests\Feature;

use App\Services\InvoiceRevenueService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class InvoiceRevenueServiceTest extends TestCase
{
    use RefreshDatabase;

    public function test_returns_null_when_erp_replica_is_unavailable(): void
    {
        $this->assertNull(app(InvoiceRevenueService::class)->dppForMonth(2026, 12));
    }

    public function test_sums_valid_dpp_of_the_requested_month_only(): void
    {
        $this->makeReplicaWithInvoices();

        $this->assertSame(3_000_000.0, app(InvoiceRevenueService::class)->dppForMonth(2026, 12));
    }

    public function test_returns_zero_for_a_month_without_invoices(): void
    {
        $this->makeReplicaWithInvoices();

        $this->assertSame(0.0, app(InvoiceRevenueService::class)->dppForMonth(2026, 1));
    }

    private function makeReplicaWithInvoices(): void
    {
        foreach (['mstcustomer', 'part_all', 'laporan_spv', 'karyawan_all'] as $table) {
            Schema::create($table, function ($blueprint): void {
                $blueprint->id();
            });
        }

        Schema::create('invoice', function ($blueprint): void {
            $blueprint->id();
            $blueprint->date('tgl_invoice')->nullable();
            $blueprint->double('dpp')->nullable();
            $blueprint->timestamp('deleted_at')->nullable();
        });

        DB::table('invoice')->insert([
            ['tgl_invoice' => '2026-12-02', 'dpp' => 1_000_000, 'deleted_at' => null],
            ['tgl_invoice' => '2026-12-09', 'dpp' => 2_000_000, 'deleted_at' => null],
            ['tgl_invoice' => '2026-12-10', 'dpp' => 0, 'deleted_at' => null],
            ['tgl_invoice' => '2026-12-11', 'dpp' => null, 'deleted_at' => null],
            ['tgl_invoice' => '2026-12-12', 'dpp' => 5_000_000, 'deleted_at' => '2026-12-13 08:00:00'],
            ['tgl_invoice' => '2026-11-30', 'dpp' => 7_000_000, 'deleted_at' => null],
        ]);
    }
}
