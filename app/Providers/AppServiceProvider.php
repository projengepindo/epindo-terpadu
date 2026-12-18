<?php

namespace App\Providers;

use App\Enums\RepairStatus;
use App\Models\KpiActual;
use App\Models\RepairOrder;
use App\Models\User;
use App\Observers\RealtimeObserver;
use App\Policies\RepairOrderPolicy;
use App\Policies\UserPolicy;
use App\Services\EngAi\Agent\AnswerValidator;
use App\Services\EngAi\Agent\ChemistryTool;
use App\Services\EngAi\Agent\CitationFormatter;
use App\Services\EngAi\Agent\DefectTool;
use App\Services\EngAi\Agent\MaintenanceTool;
use App\Services\EngAi\Agent\Orchestrator;
use App\Services\EngAi\Agent\Planner;
use App\Services\EngAi\Agent\RootCauseTool;
use App\Services\EngAi\DeepSeekClient;
use App\Services\EngAi\EngAiService;
use App\Services\EngAi\Graph\OntologyQueryService;
use App\Services\SlaCalculatorService;
use App\Support\MasterReplica;
use App\Support\ProductionConfigGuard;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // Satu instance per siklus request, agar hasil deteksi replika di-cache (lihat MasterReplica::detect).
        $this->app->singleton(MasterReplica::class);

        // Engineering AI Agent — orkestrasi, planner, tools, dan validator.
        $this->app->singleton(ChemistryTool::class, function ($app) {
            return new ChemistryTool($app->make(OntologyQueryService::class));
        });

        $this->app->singleton(DefectTool::class, function ($app) {
            return new DefectTool($app->make(OntologyQueryService::class));
        });

        $this->app->singleton(RootCauseTool::class, function ($app) {
            return new RootCauseTool($app->make(OntologyQueryService::class));
        });

        $this->app->singleton(MaintenanceTool::class, function ($app) {
            return new MaintenanceTool;
        });

        $this->app->singleton(CitationFormatter::class, function () {
            return new CitationFormatter;
        });

        $this->app->singleton(AnswerValidator::class, function ($app) {
            return new AnswerValidator(
                (float) config('eng_ai.guardrails.min_confidence', 0.60),
                (bool) config('eng_ai.guardrails.require_citation', true),
            );
        });

        $this->app->singleton(Planner::class, function () {
            return new Planner;
        });

        $this->app->singleton(Orchestrator::class, function ($app) {
            // Kunci harus sama dengan nama tool yang dipakai Planner (mis. 'defect_tool').
            $tools = [];
            foreach ([ChemistryTool::class, DefectTool::class, RootCauseTool::class, MaintenanceTool::class] as $toolClass) {
                $tool = $app->make($toolClass);
                $tools[$tool->name()] = $tool;
            }

            return new Orchestrator(
                $app->make(Planner::class),
                $tools,
                $app->make(CitationFormatter::class),
                $app->make(AnswerValidator::class),
                $app->make(EngAiService::class),
            );
        });

        // Pasang Orchestrator ke EngAiService untuk dukungan askAgent().
        $this->app->singleton(EngAiService::class, function ($app) {
            return new EngAiService(
                $app->make(DeepSeekClient::class),
                $app->make(OntologyQueryService::class),
            );
        });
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

            if ($user && $user->hasPermissionTo('kpi.approve')) {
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
            $today = $sla->referenceDate();

            // Hanya muat order yang belum selesai agar tidak membaca seluruh riwayat historis.
            // Tidak di-cache karena berisi koleksi model Eloquent (hindari masalah serialisasi cache SQLite).
            $orders = RepairOrder::query()
                ->where('status', '!=', RepairStatus::Completed)
                ->with(['jobs', 'reschedules'])
                ->get();

            $alerts = $sla->buildDashboardMetrics($orders, $today)['alerts'];

            $demoUsers = config('app.demo_mode')
                ? User::where('is_active', true)->orderBy('level')->orderBy('name')->get()
                : collect();

            $view->with([
                'globalAlerts' => $alerts,
                'systemToday' => $today,
                'demoUsers' => $demoUsers,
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
