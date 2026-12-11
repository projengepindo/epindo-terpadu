<?php

namespace App\Providers;

use App\Models\KpiActual;
use App\Models\RepairOrder;
use App\Models\User;
use App\Observers\RealtimeObserver;
use App\Policies\RepairOrderPolicy;
use App\Policies\UserPolicy;
use App\Services\SlaCalculatorService;
use App\Support\MasterReplica;
use App\Support\ProductionConfigGuard;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(MasterReplica::class);
    }

    public function boot(): void
    {
        // Database slave dipakai bersama project lain: perintah seperti migrate:fresh
        // atau db:wipe di production akan menghapus replika ERP dan data project lain.
        DB::prohibitDestructiveCommands($this->app->isProduction());

        ProductionConfigGuard::assertSafe(
            $this->app->isProduction(),
            (bool) config('app.debug'),
            config('broadcasting.connections.reverb.secret'),
        );

        CarbonImmutable::setLocale('id');
        Date::setLocale('id');

        Gate::policy(RepairOrder::class, RepairOrderPolicy::class);
        Gate::policy(User::class, UserPolicy::class);

        // Broadcast perubahan data lokal secara real-time (WebSocket).
        $this->registerRealtimeObservers();

        // Composer layout KPI (sidebar KPI + tautan ERP).
        View::composer('layouts.app', function ($view) {
            $user = auth()->user();
            $pending = 0;

            if ($user && $user->role->canApprove()) {
                $pending = KpiActual::pendingReviewFor($user)->count();
            }

            $view->with('pendingApprovals', $pending);
        });

        // Composer layout ERP (sidebar ERP + tautan KPI).
        View::composer('layouts.erp', function ($view) {
            if (! Auth::check()) {
                return;
            }

            /** @var SlaCalculatorService $sla */
            $sla = app(SlaCalculatorService::class);
            $orders = RepairOrder::with(['jobs', 'reschedules'])->get();
            $metrics = $sla->buildDashboardMetrics($orders);

            $view->with([
                'globalAlerts' => $metrics['alerts'],
                'systemToday' => $metrics['today'],
                'demoUsers' => config('app.demo_mode') ? User::where('is_active', true)->orderBy('level')->orderBy('name')->get() : collect(),
            ]);
        });
    }

    /**
     * Daftarkan observer real-time untuk setiap model bisnis yang dipantau.
     */
    private function registerRealtimeObservers(): void
    {
        foreach (array_keys((array) config('realtime.models', [])) as $model) {
            if (class_exists($model)) {
                $model::observe(RealtimeObserver::class);
            }
        }
    }
}
