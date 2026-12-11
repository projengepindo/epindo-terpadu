<?php

namespace Tests\Feature;

use Illuminate\Routing\Route as LaravelRoute;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/**
 * Slave tidak boleh menulis ke database master. Modul Marketing hanya membaca
 * data customer/forecast; perubahan harus lewat API milik project ERP.
 */
class MarketingMasterReadOnlyTest extends TestCase
{
    public function test_marketing_module_exposes_only_read_routes(): void
    {
        $marketingRoutes = collect(Route::getRoutes()->getRoutes())
            ->filter(fn (LaravelRoute $route): bool => str_starts_with((string) $route->getName(), 'marketing.'));

        $this->assertNotEmpty($marketingRoutes);

        $writeRoutes = $marketingRoutes
            ->filter(fn (LaravelRoute $route): bool => array_diff($route->methods(), ['GET', 'HEAD']) !== [])
            ->map(fn (LaravelRoute $route): string => $route->getName())
            ->values()
            ->all();

        $this->assertSame([], $writeRoutes);
    }

    public function test_customer_and_forecast_write_routes_are_removed(): void
    {
        foreach ([
            'marketing.customer.create',
            'marketing.customer.store',
            'marketing.customer.edit',
            'marketing.customer.update',
            'marketing.customer.destroy',
            'marketing.forecast.create',
            'marketing.forecast.store',
        ] as $name) {
            $this->assertFalse(Route::has($name), "Rute {$name} seharusnya sudah dihapus.");
        }

        foreach (['marketing.customer.index', 'marketing.customer.show', 'marketing.forecast.index'] as $name) {
            $this->assertTrue(Route::has($name), "Rute baca {$name} harus tetap ada.");
        }
    }
}
