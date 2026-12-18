<?php

use App\Http\Controllers\ActualController;
use App\Http\Controllers\Api\ApiController;
use App\Http\Controllers\Api\EngAiController;
use App\Http\Controllers\Api\EpiChatController;
use App\Http\Controllers\Api\EpindoTableApiController;
use App\Http\Controllers\Api\KPITerpadu\AdminAIController;
use App\Http\Controllers\ApprovalController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\CbdController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DepartmentController;
use App\Http\Controllers\DigitalSignatureController;
use App\Http\Controllers\DivisionController;
use App\Http\Controllers\DivisionDashboardController;
use App\Http\Controllers\DivisionPerformanceController;
use App\Http\Controllers\GuideController;
use App\Http\Controllers\HrdController;
use App\Http\Controllers\ImportDummyController;
use App\Http\Controllers\IncomingController;
use App\Http\Controllers\InstrumentCalibrationController;
use App\Http\Controllers\IntegrationController;
use App\Http\Controllers\KpiController;
use App\Http\Controllers\KpiTargetController;
use App\Http\Controllers\LineEaisyDashboardController;
use App\Http\Controllers\LineLoadingController;
use App\Http\Controllers\LineWorkspaceController;
use App\Http\Controllers\ManagerPortalController;
use App\Http\Controllers\MarketingController;
use App\Http\Controllers\MarketingCsoController;
use App\Http\Controllers\MeetingAuditController;
use App\Http\Controllers\NewPartEngineeringController;
use App\Http\Controllers\NewPartJigController;
use App\Http\Controllers\NewPartNegotiationController;
use App\Http\Controllers\OpacController;
use App\Http\Controllers\OpacKpiController;
use App\Http\Controllers\PeriodController;
use App\Http\Controllers\PreventiveMaintenanceController;
use App\Http\Controllers\ProcurementController;
use App\Http\Controllers\ProgressController;
use App\Http\Controllers\QaMasterItemController;
use App\Http\Controllers\QaScheduleController;
use App\Http\Controllers\ReportController;
use App\Http\Controllers\RescheduleController;
use App\Http\Controllers\SalesTargetController;
use App\Http\Controllers\SolutionAnalysisController;
use App\Http\Controllers\SparepartController;
use App\Http\Controllers\SuratPermintaanPerbaikanController;
use App\Http\Controllers\UserAuditController;
use App\Http\Controllers\UserController;
use App\Http\Controllers\UtilityController;
use App\Http\Middleware\AllowSessionOrApiKey;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| REST API ERP v1 (Session Auth OR External X-API-Key / Bearer Token)
|--------------------------------------------------------------------------
| Dipertahankan untuk kompatibilitas integrasi eksternal (Power BI, dsb).
| Aplikasi KPI kini membaca data ERP secara langsung tanpa HTTP.
*/
Route::prefix('api/v1/epindo')
    ->name('api.v1.epindo.')
    ->withoutMiddleware('auth')
    ->middleware(AllowSessionOrApiKey::class)
    ->group(function () {
        Route::get('/catalog', [EpindoTableApiController::class, 'catalog'])->name('catalog');
        Route::get('/forecast-hours', [EpindoTableApiController::class, 'forecastHours'])->name('forecast-hours');
        Route::get('/customer-incoming', [EpindoTableApiController::class, 'customerIncoming'])->name('customer-incoming');
        Route::get('/production-capacity', [EpindoTableApiController::class, 'productionCapacity'])->name('production-capacity');
        Route::get('/jig-availability', [EpindoTableApiController::class, 'jigAvailability'])->name('jig-availability');
        Route::get('/manpower', [EpindoTableApiController::class, 'manpower'])->name('manpower');
        Route::get('/maintenance-downtime', [EpindoTableApiController::class, 'maintenanceDowntime'])->name('maintenance-downtime');
        Route::get('/quality-ng', [EpindoTableApiController::class, 'qualityNg'])->name('quality-ng');
        Route::get('/qcpc-chemical', [EpindoTableApiController::class, 'qcpcChemical'])->name('qcpc-chemical');
        Route::get('/qcpc-parameters', [EpindoTableApiController::class, 'qcpcParameters'])->name('qcpc-parameters');
        Route::get('/oee-analytics', [EpindoTableApiController::class, 'oeeAnalytics'])->name('oee-analytics');
        Route::post('/epi-chat', [EpiChatController::class, 'ask'])->name('epi-chat.ask');
        Route::post('/epi-chat/tts', [EpiChatController::class, 'tts'])->name('epi-chat.tts');
        Route::post('/epi-chat/feedback', [EpiChatController::class, 'feedback'])->name('epi-chat.feedback');

    });

// Verifikasi Tanda Tangan Digital (dapat diakses untuk audit/scan hash)

/*
|----------------------------------------------------------------------
| API V1 LENGKAP — Semua Fungsi Aplikasi
|----------------------------------------------------------------------
| Autentikasi, Operator, KPI, Sales Target, Surat Permintaan Perbaikan,
| Master Data, Dashboard & Report.
*/
Route::prefix('api/v1/auth')->name('api.auth.')->group(function () {
    Route::post('/login', [ApiController::class, 'login'])->withoutMiddleware('auth')->middleware('throttle:10,1')->name('login');

    Route::middleware('auth')->group(function () {
        Route::post('/logout', [ApiController::class, 'logout'])->name('logout');
        Route::get('/me', [ApiController::class, 'me'])->name('me');
    });

});

// Verifikasi Tanda Tangan Digital (dapat diakses untuk audit/scan hash)

Route::middleware('auth')->prefix('api/v1/kpi')->name('api.kpi.')->group(function () {
    Route::get('/periods', [ApiController::class, 'kpiPeriods'])->name('periods');
    Route::get('/kpis', [ApiController::class, 'kpis'])->name('kpis');
    Route::get('/actuals', [ApiController::class, 'kpiActuals'])->name('actuals');
    Route::post('/actuals', [ApiController::class, 'kpiActualStore'])->name('actuals.store');
    Route::get('/targets', [ApiController::class, 'kpiTargets'])->name('targets');

});

// Verifikasi Tanda Tangan Digital (dapat diakses untuk audit/scan hash)

Route::middleware('auth')->prefix('api/v1/sales-target')->name('api.sales.')->group(function () {
    Route::get('/', [ApiController::class, 'salesTargets'])->name('index');
    Route::post('/', [ApiController::class, 'salesTargetStore'])->name('store');

});

// Verifikasi Tanda Tangan Digital (dapat diakses untuk audit/scan hash)

Route::middleware('auth')->prefix('api/v1/surat-perintaan-perbaikan')->name('api.spp.')->group(function () {
    Route::get('/', [ApiController::class, 'suratPermintaanPerbaikan'])->name('index');
    Route::post('/', [ApiController::class, 'suratPermintaanPerbaikanStore'])->name('store');
    Route::get('/{id}', [ApiController::class, 'suratPermintaanPerbaikanShow'])->whereNumber('id')->name('show');

});

// Verifikasi Tanda Tangan Digital (dapat diakses untuk audit/scan hash)

Route::middleware('auth')->prefix('api/v1/master')->name('api.master.')->group(function () {
    Route::get('/departments', [ApiController::class, 'departments'])->name('departments');
    Route::get('/divisions', [ApiController::class, 'divisions'])->name('divisions');
    Route::get('/users', [ApiController::class, 'users'])
        ->middleware('role:super_admin,management,division_head')
        ->name('users');

});

// Verifikasi Tanda Tangan Digital (dapat diakses untuk audit/scan hash)

Route::middleware('auth')->prefix('api/v1/report')->name('api.report.')->group(function () {
    Route::get('/dashboard', [ApiController::class, 'dashboardSummary'])->name('dashboard');
    Route::get('/kpi', [ApiController::class, 'kpiReport'])->name('kpi');

});

// Verifikasi Tanda Tangan Digital (dapat diakses untuk audit/scan hash)

/*
|--------------------------------------------------------------------------
| Autentikasi tunggal (KPI + ERP)
|--------------------------------------------------------------------------
*/
Route::middleware('guest')->withoutMiddleware('auth')->group(function () {
    Route::get('/login', [AuthController::class, 'create'])->name('login');
    Route::post('/login', [AuthController::class, 'store'])->middleware('throttle:10,1')->name('login.store');
    // Alias kompatibilitas untuk form login gaya ERP lama.
    Route::post('/login/attempt', [AuthController::class, 'store'])->middleware('throttle:10,1')->name('login.attempt');

});

// Verifikasi Tanda Tangan Digital (dapat diakses untuk audit/scan hash)

Route::post('/logout', [AuthController::class, 'destroy'])
    ->middleware('auth')
    ->name('logout');

// Beranda gabungan: dashboard KPI sebagai ringkasan eksekutif.
// Diletakkan di luar middleware auth agar tamu tetap diarahkan ke dashboard
// (yang kemudian meneruskan ke halaman login).
Route::get('/', fn () => redirect()->route('dashboard'))->name('home');

/*
|----------------------------------------------------------------------
| ERP Toggle Routes
|----------------------------------------------------------------------
*/
Route::prefix('erp')->name('erp.')->group(function () {
    Route::post('/toggle-sync-on-dashboard', [App\Http\Controllers\Erp\ErpToggleController::class, 'toggleSyncOnDashboard'])->name('toggle-sync-on-dashboard');
    Route::get('/status', [App\Http\Controllers\Erp\ErpToggleController::class, 'status'])->name('status');
});

Route::middleware('auth')->group(function () {
    Route::post('/demo/switch-user', [AuthController::class, 'demoSwitch'])->name('demo.switch-user');
    Route::post('/system/sim-date', [AuthController::class, 'setSimulationDate'])->name('system.sim-date');

    // CBD Calculator & Form Penawaran (kalkulasi harga jasa electroplating).
    Route::get('/cbd', [CbdController::class, 'index'])->name('cbd.index');
    Route::post('/cbd/new-parts/{newPart}/sync-price', [CbdController::class, 'syncNewPartPrice'])->name('cbd.new-parts.sync-price');

    /*
    |----------------------------------------------------------------------
    | DASHBOARD PERFORMA KEUANGAN DIVISI (Untung/Rugi)
    |----------------------------------------------------------------------
    | Hanya Kepala Divisi, Manajemen, dan Super Admin yang dapat mengakses.
    */
    Route::get('/division-performance', [DivisionPerformanceController::class, 'index'])->name('division-performance');

    /*
    |----------------------------------------------------------------------
    | MODUL ERP — SPP / ISO 9001 / OPAC / Line / Loading
    |----------------------------------------------------------------------
    */

    // Portal Manager Home SPV (URL ERP dipertahankan persis).
    Route::get('/manager/m/home_spv', [ManagerPortalController::class, 'homeSpv'])->name('manager.home-spv');
    Route::get('/portal-manager', [ManagerPortalController::class, 'homeSpv'])->name('manager.portal');

    // Dashboard Operasional Line (gaya EAISY: /line-pz6/dashboard + 7 modul live project_epindo).
    Route::get('/line-{line}/dashboard', [LineEaisyDashboardController::class, 'dashboard'])
        ->where('line', '(?i)(pz6|pzir|pn1|pbr|phc1|phc|pen)')
        ->name('line.eaisy.dashboard');
    Route::get('/line-{line}/{feature}', [LineEaisyDashboardController::class, 'feature'])
        ->where([
            'line' => '(?i)(pz6|pzir|pn1|pbr|phc1|phc|pen)',
            'feature' => '(monitoring-temperature|checksheet-ph|checksheet-ampere|laporan-pemagnetan|autonomous-maintenance|penambahan-chemical|verifikasi-dozing-pump)',
        ])
        ->name('line.eaisy.feature');

    // Workspace Line Produksi.
    Route::get('/home/{line}', [LineWorkspaceController::class, 'show'])
        ->where('line', '(?i)(pz6|pzir|pn1|pbr|phc1|phc|pen)')
        ->name('line.home');
    Route::get('/home/{line}/material-trace/{part}', [LineWorkspaceController::class, 'materialTrace'])
        ->where('line', '(?i)(pz6|pzir|pn1|pbr|phc1|phc|pen)')
        ->where('part', '[A-Za-z0-9\-_]+')
        ->name('line.material.trace');
    Route::get('/home/{line}/lab-chart', [LineWorkspaceController::class, 'labChart'])
        ->where('line', '(?i)(pz6|pzir|pn1|pbr|phc1|phc|pen)')
        ->name('line.lab.chart');
    Route::get('/home/{line}/checksheet-ph-print', [LineWorkspaceController::class, 'printChromatePh'])
        ->where('line', '(?i)(pz6|pzir|pn1|pbr|phc1|phc|pen)')
        ->name('line.checksheet.ph-print');
    Route::get('/home/{line}/checksheet-dozing-print', [LineWorkspaceController::class, 'printDozingPump'])
        ->where('line', '(?i)(pz6|pzir|pn1|pbr|phc1|phc|pen)')
        ->name('line.checksheet.dozing-print');
    Route::get('/home/{line}/checksheet-oven-print', [LineWorkspaceController::class, 'printOvenChecksheet'])
        ->where('line', '(?i)(pz6|pzir|pn1|pbr|phc1|phc|pen)')
        ->name('line.checksheet.oven-print');
    Route::get('/home/{line}/checksheet-pretreatment-print', [LineWorkspaceController::class, 'printPretreatmentTempChecksheet'])
        ->where('line', '(?i)(pz6|pzir|pn1|pbr|phc1|phc|pen)')
        ->name('line.checksheet.pretreatment-print');
    Route::get('/home/{line}/checksheet-pemagnetan-print', [LineWorkspaceController::class, 'printPemagnetanChecksheet'])
        ->where('line', '(?i)(pz6|pzir|pn1|pbr|phc1|phc|pen)')
        ->name('line.checksheet.pemagnetan-print');
    Route::get('/home/{line}/checksheet-water-rinse-print', [LineWorkspaceController::class, 'printWaterRinseChecksheet'])
        ->where('line', '(?i)(pz6|pzir|pn1|pbr|phc1|phc|pen)')
        ->name('line.checksheet.water-rinse-print');
    Route::get('/home/{line}/checksheet-filter-chromate-print', [LineWorkspaceController::class, 'printFilterChromateChecksheet'])
        ->where('line', '(?i)(pz6|pzir|pn1|pbr|phc1|phc|pen)')
        ->name('line.checksheet.filter-chromate-print');
    Route::get('/home/{line}/checksheet-filter-plating-print', [LineWorkspaceController::class, 'printFilterPlatingChecksheet'])
        ->where('line', '(?i)(pz6|pzir|pn1|pbr|phc1|phc|pen)')
        ->name('line.checksheet.filter-plating-print');
    Route::post('/home/{line}/checksheet', [LineWorkspaceController::class, 'storeChecksheet'])
        ->where('line', '(?i)(pz6|pzir|pn1|pbr|phc1|phc|pen)')
        ->name('line.checksheet.store');

    // Loading Shift Workflow (semua 6 line).
    Route::get('/supervisor/cari/loading_{line}', [LineLoadingController::class, 'shifts'])
        ->where('line', '(?i)(pz6|pzir|pn1|pbr|phc1|phc|pen)')
        ->name('loading.shifts');
    Route::get('/supervisor_{line}/detail/all_item', [LineLoadingController::class, 'allItems'])
        ->where('line', '(?i)(pz6|pzir|pn1|pbr|phc1|phc|pen)')
        ->name('loading.shift.items');
    Route::get('/supervisor_{line}/detail/export', [LineLoadingController::class, 'exportItems'])
        ->where('line', '(?i)(pz6|pzir|pn1|pbr|phc1|phc|pen)')
        ->name('loading.shift.export');
    Route::get('/supervisor_{line}/{shift}', [LineLoadingController::class, 'showShift'])
        ->where(['line' => '(?i)(pz6|pzir|pn1|pbr|phc1|phc|pen)', 'shift' => '[0-9]+'])
        ->name('loading.shift.show');
    Route::post('/supervisor_{line}/{shift}/notes', [LineLoadingController::class, 'updateNotes'])
        ->where(['line' => '(?i)(pz6|pzir|pn1|pbr|phc1|phc|pen)', 'shift' => '[0-9]+'])
        ->name('loading.shift.notes');
    Route::post('/supervisor_{line}/{shift}/items', [LineLoadingController::class, 'storeItem'])
        ->where(['line' => '(?i)(pz6|pzir|pn1|pbr|phc1|phc|pen)', 'shift' => '[0-9]+'])
        ->name('loading.shift.items.store');

    /*
    |----------------------------------------------------------------------
    | PREVENTIVE MAINTENANCE (PM)
    |----------------------------------------------------------------------
    | Master mesin, rencana/jadwal PM, dan input hasil eksekusi PM.
    | Rekap % PM completion menjadi sumber KPI MNT-01.
    */
    Route::prefix('preventive-maintenance')->name('preventive-maintenance.')->group(function () {
        Route::get('/', [PreventiveMaintenanceController::class, 'index'])->name('index');
        Route::get('/print', [PreventiveMaintenanceController::class, 'print'])->name('print');
        Route::get('/master-schedule-print', [PreventiveMaintenanceController::class, 'printMasterSchedule'])->name('master-schedule-print');
        Route::post('/executions', [PreventiveMaintenanceController::class, 'storeExecution'])->name('executions.store');

        // Generate schedule PM otomatis & update master checksheet mesin: HANYA role Super Admin dan Kepala Divisi.
        Route::middleware('role:super_admin,division_head')->group(function () {
            Route::post('/generate-schedule', [PreventiveMaintenanceController::class, 'generateSchedule'])->name('generate-schedule');
            Route::put('/machines/{machine}/checksheet', [PreventiveMaintenanceController::class, 'updateMachineChecksheet'])->name('machines.checksheet.update');
        });

        // Master mesin, rencana PM, edit manual jadwal, sync KPI, dan tabel mentah DB: Super Admin, Manajemen, dan Kepala Divisi.
        Route::middleware('role:super_admin,management,division_head')->group(function () {
            Route::get('/raw', [PreventiveMaintenanceController::class, 'rawTables'])->name('raw');
            Route::get('/raw/{table}/export', [PreventiveMaintenanceController::class, 'exportRawTable'])->name('raw.export');
            Route::post('/kpi-sync', [PreventiveMaintenanceController::class, 'syncKpi'])->name('kpi-sync');
            Route::post('/machines', [PreventiveMaintenanceController::class, 'storeMachine'])->name('machines.store');
            Route::post('/plans', [PreventiveMaintenanceController::class, 'storePlan'])->name('plans.store');
            Route::put('/plans/{plan}', [PreventiveMaintenanceController::class, 'updatePlan'])->name('plans.update');
            Route::post('/plans/{plan}/reschedule', [PreventiveMaintenanceController::class, 'reschedulePlan'])->name('plans.reschedule');
            Route::delete('/plans/{plan}', [PreventiveMaintenanceController::class, 'destroyPlan'])->name('plans.destroy');
            Route::put('/schedules/{schedule}', [PreventiveMaintenanceController::class, 'updateSchedule'])->name('schedules.update');
            Route::delete('/schedules/{schedule}', [PreventiveMaintenanceController::class, 'destroySchedule'])->name('schedules.destroy');
        });

    });

    // Manajemen Sparepart Mesin (Master, Stok Masuk/Keluar, Kartu Stok, Integrasi SPP).
    Route::prefix('spareparts')->name('spareparts.')->group(function () {
        Route::get('/', [SparepartController::class, 'index'])->name('index');
        Route::post('/', [SparepartController::class, 'store'])->name('store');
        Route::patch('/{sparepart}', [SparepartController::class, 'update'])->name('update');
        Route::delete('/{sparepart}', [SparepartController::class, 'destroy'])->name('destroy');
        Route::post('/{sparepart}/movements', [SparepartController::class, 'storeMovement'])->name('movements.store');
    });

    // Manajemen Pengadaan Barang Non-Chemical (Budget -> PP -> Split/Merge PO -> Gudang -> User Cek -> Stok & Pemakaian).
    Route::prefix('procurement')->name('procurement.')->group(function () {
        Route::get('/', [ProcurementController::class, 'index'])->name('index');
        Route::post('/budgets', [ProcurementController::class, 'storeBudget'])->name('budgets.store');
        Route::post('/budgets/{budget}/sign', [ProcurementController::class, 'signBudget'])->name('budgets.sign');
        Route::post('/pps', [ProcurementController::class, 'storePp'])->name('pps.store');
        Route::post('/pos', [ProcurementController::class, 'storePo'])->name('pos.store');
        Route::post('/pos/{po}/receipts', [ProcurementController::class, 'storeReceipt'])->name('receipts.store');
        Route::post('/receipts/{receipt}/user-check', [ProcurementController::class, 'userCheckReceipt'])->name('receipts.user-check');
        Route::post('/stocks/{stock}/usage', [ProcurementController::class, 'storeStockUsage'])->name('stocks.usage');
        Route::post('/suppliers', [ProcurementController::class, 'storeSupplier'])->name('suppliers.store');
    });

    // Modul Incoming Customer, Subcont Buffing Loop, Check Card OK/NG/NG Material & SLA <= 1 Hari Kerja.
    Route::prefix('incoming')->name('incoming.')->group(function () {
        Route::get('/', [IncomingController::class, 'index'])->name('index');
        Route::post('/', [IncomingController::class, 'store'])->name('store');
        Route::post('/{receipt}/verify', [IncomingController::class, 'verifyActual'])->name('verify');
        Route::post('/{receipt}/send-buffing', [IncomingController::class, 'sendToBuffing'])->name('send-buffing');
        Route::post('/{receipt}/return-buffing', [IncomingController::class, 'returnFromBuffing'])->name('return-buffing');
        Route::post('/{receipt}/inspect-buffing', [IncomingController::class, 'inspectBuffing'])->name('inspect-buffing');
        Route::post('/cards/{card}/loaded', [IncomingController::class, 'markCardLoaded'])->name('cards.loaded');
    });

    // Modul Marketing & CSO (Part Regular PO/Forecast, Kontrol CSO & Workflow New Part 6 Tahap a -> f).
    Route::prefix('marketing-cso')->name('marketing-cso.')->group(function () {
        Route::get('/', [MarketingCsoController::class, 'index'])->name('index');
        Route::get('/new-parts/pipeline', [MarketingCsoController::class, 'newPartPipeline'])->name('new-parts.pipeline');
        Route::get('/new-parts/create', [MarketingCsoController::class, 'createNewPart'])->name('new-parts.create');
        Route::post('/new-parts', [MarketingCsoController::class, 'storeNewPart'])->name('new-parts.store');
        Route::post('/new-parts/{newPart}/price', [MarketingCsoController::class, 'calculatePrice'])->name('new-parts.price');
        Route::post('/new-parts/{newPart}/quotation', [MarketingCsoController::class, 'sendQuotation'])->name('new-parts.quotation');
        Route::post('/new-parts/{newPart}/trial', [NewPartEngineeringController::class, 'recordTrial'])->name('new-parts.trial');
        Route::get('/new-parts/{newPart}/engineering', [NewPartEngineeringController::class, 'show'])->name('new-parts.engineering');
        Route::post('/new-parts/{newPart}/engineering/save', [NewPartEngineeringController::class, 'save'])->name('new-parts.engineering.save');
        Route::post('/new-parts/{newPart}/engineering/approve', [NewPartEngineeringController::class, 'approve'])->name('new-parts.engineering.approve');
        Route::post('/new-parts/{newPart}/engineering/unlock', [NewPartEngineeringController::class, 'unlock'])->name('new-parts.engineering.unlock');
        Route::post('/new-parts/{newPart}/engineering/sign-quality', [NewPartEngineeringController::class, 'signQuality'])->name('new-parts.engineering.sign-quality');
        Route::get('/new-parts/{newPart}/negotiation', [NewPartNegotiationController::class, 'show'])->name('new-parts.negotiation');
        Route::post('/new-parts/{newPart}/negotiation/save', [NewPartNegotiationController::class, 'save'])->name('new-parts.negotiation.save');
        Route::post('/new-parts/{newPart}/negotiation/sign', [NewPartNegotiationController::class, 'sign'])->name('new-parts.negotiation.sign');
        Route::post('/new-parts/{newPart}/negotiation/unlock', [NewPartNegotiationController::class, 'unlock'])->name('new-parts.negotiation.unlock');
        Route::get('/new-parts/{newPart}/jig-request', [NewPartJigController::class, 'show'])->name('new-parts.jig-request');
        Route::post('/new-parts/{newPart}/jig-request/marketing', [NewPartJigController::class, 'saveMarketing'])->name('new-parts.jig-request.marketing');
        Route::post('/new-parts/{newPart}/jig-request/engineering', [NewPartJigController::class, 'saveEngineering'])->name('new-parts.jig-request.engineering');
        Route::post('/new-parts/{newPart}/jig-request/reopen', [NewPartJigController::class, 'reopen'])->name('new-parts.jig-request.reopen');
        Route::get('/new-parts/{newPart}/jig-request/evidence', [NewPartJigController::class, 'showEvidence'])->name('new-parts.jig-request.evidence');
        Route::post('/new-parts/{newPart}/approval', [MarketingCsoController::class, 'customerApproval'])->name('new-parts.approval');
        Route::post('/new-parts/{newPart}/approval/unlock', [MarketingCsoController::class, 'unlockCustomerApproval'])->name('new-parts.approval.unlock');
        Route::post('/new-parts/{newPart}/cancel', [MarketingCsoController::class, 'cancelNewPart'])->name('new-parts.cancel');
        Route::post('/new-parts/{newPart}/restore', [MarketingCsoController::class, 'restoreNewPart'])->name('new-parts.restore');
        Route::post('/new-parts/{newPart}/promote', [MarketingCsoController::class, 'promoteToRegular'])->name('new-parts.promote');
        Route::get('/regular-parts/export-erp', [MarketingCsoController::class, 'exportRegularPartsErp'])->name('regular-parts.export-erp');
    });

    // Modul Utility (Air, Listrik, BBM) - Dashboard Biaya Utilitas Perusahaan.
    Route::prefix('utility')->name('utility.')->group(function () {
        Route::get('/', [UtilityController::class, 'index'])->name('index');
    });

    // Modul HRD & Karyawan (Replika master: Karyawan, Absensi, Cuti/Izin/Lembur, Mutasi & Training).
    Route::get('/hrd', [HrdController::class, 'index'])->name('hrd.index');

    // Verifikasi Tanda Tangan Digital (dapat diakses untuk audit/scan hash)

    // Register SPP.
    Route::get('/surat-perintaan-perbaikan', [SuratPermintaanPerbaikanController::class, 'index'])->name('surat-perintaan-perbaikan.index');
    Route::get('/api/oee-daily-analytics', [SuratPermintaanPerbaikanController::class, 'oeeDailyAnalytics'])->name('oee.daily-analytics');

    // Dashboard Keterlambatan / Machine Performance.
    Route::get('/dashboard-keterlambatan', [SuratPermintaanPerbaikanController::class, 'dashboard'])->name('dashboard.delay');
    Route::get('/dashboard-keterlambatan/mtbf-mttr', [SuratPermintaanPerbaikanController::class, 'mtbfTable'])->name('dashboard.mtbf-table');
    Route::get('/dashboard-keterlambatan/sla', [SuratPermintaanPerbaikanController::class, 'slaTable'])->name('dashboard.sla-table');

    // Ekspor Excel SPP.
    Route::get('/export/excel', [SuratPermintaanPerbaikanController::class, 'exportExcel'])->name('export.excel');

    // Repair Orders CRUD & Workflow.
    Route::prefix('surat-perintaan-perbaikan')->name('surat-perintaan-perbaikan.')->group(function () {
        Route::get('/baru', [SuratPermintaanPerbaikanController::class, 'create'])->name('create');
        Route::post('/', [SuratPermintaanPerbaikanController::class, 'store'])->name('store');
        Route::get('/{repairOrder}/detail', [SuratPermintaanPerbaikanController::class, 'edit'])->name('edit');
        Route::put('/{repairOrder}', [SuratPermintaanPerbaikanController::class, 'update'])->name('update');
        Route::delete('/{repairOrder}', [SuratPermintaanPerbaikanController::class, 'destroy'])->name('destroy');

        Route::post('/{repairOrder}/sign', [SuratPermintaanPerbaikanController::class, 'sign'])->name('sign');
        Route::post('/{repairOrder}/revision', [SuratPermintaanPerbaikanController::class, 'returnRevision'])->name('revision');
        Route::patch('/{repairOrder}/commitment', [SuratPermintaanPerbaikanController::class, 'updateCommitment'])->name('commitment');
        Route::delete('/{repairOrder}/photos/{photo}', [SuratPermintaanPerbaikanController::class, 'deletePhoto'])->name('photos.destroy');

        Route::post('/{repairOrder}/reschedule', [RescheduleController::class, 'store'])->name('reschedule.store');
        Route::post('/{repairOrder}/reschedule/decide', [RescheduleController::class, 'decide'])->name('reschedule.decide');

        Route::get('/{repairOrder}/cetak', [SuratPermintaanPerbaikanController::class, 'printPreview'])->name('print');
        Route::get('/{repairOrder}/pdf', [SuratPermintaanPerbaikanController::class, 'downloadPdf'])->name('pdf');

    });

    // Verifikasi Tanda Tangan Digital (dapat diakses untuk audit/scan hash)

    Route::get('/cetak-iso', [SuratPermintaanPerbaikanController::class, 'printIndex'])->name('print.index');

    // Progress & BAST (Tab 4).
    Route::get('/progress', [ProgressController::class, 'index'])->name('progress.index');
    Route::prefix('progress/{repairOrder}')->name('progress.')->group(function () {
        Route::get('/', [ProgressController::class, 'show'])->name('show');
        Route::patch('/jobs', [ProgressController::class, 'updateJobs'])->name('jobs.update');
        Route::patch('/execution', [ProgressController::class, 'updateExecution'])->name('execution.update');
        Route::post('/spareparts', [ProgressController::class, 'storeSparepart'])->name('spareparts.store');
        Route::delete('/spareparts/{sparepart}', [ProgressController::class, 'destroySparepart'])->name('spareparts.destroy');
        Route::post('/workers/{slot}/sign', [ProgressController::class, 'signWorker'])->name('workers.sign');
        Route::post('/handover/{slot}/sign', [ProgressController::class, 'signHandover'])->name('handover.sign');

    });

    // Verifikasi Tanda Tangan Digital (dapat diakses untuk audit/scan hash)

    // Users & Audit Trail ERP (Tab 6). Nama route dibedakan dari modul KPI.
    Route::get('/users-audit', [UserAuditController::class, 'index'])->name('users-audit.index');
    Route::post('/users-audit', [UserAuditController::class, 'store'])->name('users-audit.store');
    Route::patch('/users-audit/{user}/toggle', [UserAuditController::class, 'toggleActive'])->name('users-audit.toggle');
    Route::delete('/users-audit/{user}', [UserAuditController::class, 'destroy'])->name('users-audit.destroy');

    // Panduan & SOP.
    Route::get('/panduan', [GuideController::class, 'index'])->name('guide.index');
    Route::get('/panduan/laporan-audit', [GuideController::class, 'auditReport'])->name('guide.audit-report');

    // Engineering AI Agent (EAA) — dipakai tab UI di OPAC & Line Workspace (semua user login).
    Route::prefix('eng-ai')->name('eng-ai.')->group(function () {
        Route::post('/ask', [EngAiController::class, 'ask'])->name('ask');
        Route::post('/ask-agent', [EngAiController::class, 'askAgent'])->name('ask.agent');
        Route::post('/ask-agent-stream', [EngAiController::class, 'askAgentStream'])->name('ask.agent.stream');
        Route::post('/upload-attachment', [EngAiController::class, 'uploadAttachment'])->name('upload-attachment');
        Route::get('/history', [EngAiController::class, 'history'])->name('history');
        Route::post('/feedback', [EngAiController::class, 'feedback'])->name('feedback');
        Route::get('/health', [EngAiController::class, 'health'])->name('health');
        Route::get('/queries/{engAiQuery}/export-pptx', [EngAiController::class, 'exportPptx'])->name('export.pptx');
        Route::get('/queries/{engAiQuery}/export-pdf', [EngAiController::class, 'exportPdf'])->name('export.pdf');
        Route::get('/settings', [EngAiController::class, 'settings'])->name('settings.show');
        Route::post('/settings', [EngAiController::class, 'updateSettings'])
            ->middleware('role:super_admin,management,division_head')
            ->name('settings.update');
    });

    // Upgrade Kemampuan Engineering AI (tambah file internal / eksternal) — HANYA Super Admin.
    Route::middleware(['auth', 'role:super_admin'])->group(function () {
        Route::get('/eng-ai/documents-add', [App\Http\Controllers\EngAi\DocumentsAddController::class, 'index'])
            ->name('eng-ai.documents-add');
        Route::post('/eng-ai/documents-add', [App\Http\Controllers\EngAi\DocumentsAddController::class, 'store'])
            ->name('eng-ai.documents-add.store');
    });

    // OPAC (Form 5.6-1D) & Sistem KPI OPAC.
    Route::prefix('opac')->name('opac.')->group(function () {
        Route::get('/', [OpacController::class, 'index'])->name('index');
        Route::post('/save-actuals', [OpacController::class, 'saveActuals'])->name('actuals.save');
        Route::get('/template-csv', [OpacController::class, 'downloadTemplate'])->name('template.csv');
        Route::post('/upload-actuals', [OpacController::class, 'uploadActuals'])->name('actuals.upload');
        Route::patch('/{opacPlan}', [OpacController::class, 'updatePlan'])->name('plan.update');
        Route::patch('/{opacPlan}/items/{opacItem}', [OpacController::class, 'updateItem'])->name('items.update');
        Route::post('/{opacPlan}/bulk-month', [OpacController::class, 'bulkUpdateActuals'])->name('bulk-month');
        Route::get('/{opacPlan}/pdf', [OpacController::class, 'downloadPdf'])->name('pdf');
        Route::get('/{opacPlan}/excel', [OpacController::class, 'exportExcel'])->name('excel');

        Route::get('/kpi-sync', [OpacKpiController::class, 'index'])->name('kpi.index');
        Route::post('/{opacPlan}/sync-master', [OpacKpiController::class, 'syncMaster'])->name('kpi.sync-master');
        Route::post('/{opacPlan}/cost-down', [OpacKpiController::class, 'storeCostDown'])->name('kpi.cost-down.store');
        Route::delete('/{opacPlan}/cost-down/{costDown}', [OpacKpiController::class, 'destroyCostDown'])->name('kpi.cost-down.destroy');
        Route::post('/{opacPlan}/five-s', [OpacKpiController::class, 'storeFiveS'])->name('kpi.five-s.store');
        Route::delete('/{opacPlan}/five-s/{fiveS}', [OpacKpiController::class, 'destroyFiveS'])->name('kpi.five-s.destroy');
        Route::post('/{opacPlan}/safety', [OpacKpiController::class, 'storeSafety'])->name('kpi.safety.store');
        Route::delete('/{opacPlan}/safety/{safety}', [OpacKpiController::class, 'destroySafety'])->name('kpi.safety.destroy');
        Route::post('/{opacPlan}/suggestions', [OpacKpiController::class, 'storeSuggestion'])->name('kpi.suggestions.store');
        Route::delete('/{opacPlan}/suggestions/{suggestion}', [OpacKpiController::class, 'destroySuggestion'])->name('kpi.suggestions.destroy');

    });

    // Verifikasi Tanda Tangan Digital (dapat diakses untuk audit/scan hash)

    /*
    |----------------------------------------------------------------------
    | MODUL KPI
    |----------------------------------------------------------------------
    */

    Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard');
    Route::get('/divisi/{division}/dashboard', [DivisionDashboardController::class, 'division'])->name('divisions.dashboard');
    Route::get('/departemen/{department}/dashboard', [DivisionDashboardController::class, 'department'])->name('departments.dashboard');

    Route::get('/actuals', [ActualController::class, 'index'])->name('actuals.index');
    Route::post('/actuals', [ActualController::class, 'save'])->name('actuals.save');
    Route::post('/actuals/submit', [ActualController::class, 'submitAll'])->name('actuals.submit');
    Route::get('/actuals/template', [ActualController::class, 'template'])->name('actuals.template');
    Route::post('/actuals/import', [ActualController::class, 'import'])->name('actuals.import');
    Route::get('/actuals/{actual}/evidence', [ActualController::class, 'evidence'])->name('actuals.evidence');

    Route::prefix('kpi-target')->name('kpi-target.')->group(function () {
        Route::get('/', [KpiTargetController::class, 'index'])->name('index');
        Route::post('/', [KpiTargetController::class, 'store'])->name('store');
        Route::get('/import-template', [KpiTargetController::class, 'downloadImportTemplate'])->name('import.template');
        Route::post('/import', [KpiTargetController::class, 'importExcel'])->name('import');
        Route::get('/print-opac', [KpiTargetController::class, 'printOpac'])->name('print-opac');
        Route::get('/export-opac-excel', [KpiTargetController::class, 'exportOpacExcel'])->name('export-opac-excel');
        Route::get('/export/{year}', [KpiTargetController::class, 'exportExcel'])->name('export');

        Route::get('/{kpi}/activities', [KpiTargetController::class, 'activitiesIndex'])->name('activities.index');
        Route::post('/{kpi}/activities', [KpiTargetController::class, 'activitiesStore'])->name('activities.store');
        Route::put('/activities/{activity}', [KpiTargetController::class, 'activitiesUpdate'])->name('activities.update');
        Route::delete('/activities/{activity}', [KpiTargetController::class, 'activitiesDestroy'])->name('activities.destroy');
    });

    // Verifikasi Tanda Tangan Digital (dapat diakses untuk audit/scan hash)

    Route::get('/approvals', [ApprovalController::class, 'index'])->name('approvals.index');
    Route::post('/approvals/bulk', [ApprovalController::class, 'bulkApprove'])->name('approvals.bulk');
    Route::post('/approvals/{actual}/approve', [ApprovalController::class, 'approve'])->name('approvals.approve');
    Route::post('/approvals/{actual}/reject', [ApprovalController::class, 'reject'])->name('approvals.reject');

    Route::get('/reports', [ReportController::class, 'index'])->name('reports.index');
    Route::get('/reports/export', [ReportController::class, 'export'])->name('reports.export');
    Route::get('/reports/export-pdf', [ReportController::class, 'exportPdf'])->name('reports.exportPdf');

    /*
    |----------------------------------------------------------------------
    | Target Penjualan Bulanan (Sales Target) - Departemen Marketing
    |----------------------------------------------------------------------
    | Target penjualan ditetapkan di awal tahun dan dibagi ke masing-masing
    | bulan sebagai acuan target KPI MKT-01 (Pertumbuhan Penjualan vs Target).
    */
    Route::get('/kpi/sales-target', [SalesTargetController::class, 'index'])->name('sales-target.index');
    Route::post('/kpi/sales-target', [SalesTargetController::class, 'store'])->name('sales-target.store');
    Route::put('/kpi/sales-target/{target}', [SalesTargetController::class, 'update'])->name('sales-target.update');
    Route::post('/kpi/sales-target/distribute', [SalesTargetController::class, 'distribute'])->name('sales-target.distribute');

    /*
    |----------------------------------------------------------------------
    | Modul Marketing EPINDO
    |----------------------------------------------------------------------
    | Menampilkan dashboard marketing: master customer, forecast achievement,
    | dan target penjualan per periode.
    */
    Route::prefix('marketing')->name('marketing.')->group(function () {
        // Dashboard Utama
        Route::get('/', [MarketingController::class, 'index'])->name('index');

        // Master Customer (hanya baca; data milik master)
        Route::get('/customer', [MarketingController::class, 'customerIndex'])->name('customer.index');
        Route::get('/customer/{id}', [MarketingController::class, 'customerShow'])->name('customer.show');

        // Forecast Achievement (hanya baca; data milik master)
        Route::get('/forecast', [MarketingController::class, 'forecastIndex'])->name('forecast.index');
    });

    /*
    |----------------------------------------------------------------------
    | CSO Dashboard: Penelitian Performa Perusahaan (Sales vs Cost)
    |----------------------------------------------------------------------
    | Menampilkan ringkasan performa perusahaan bagi Chief Sales Officer:
    # - Target vs Realisasi Sales
    # - Forecast Achievement per Customer
    # - KPI MNT-01 PM Completion
    # - Net Financial Performance per Divisi
    */
    Route::get('/marketing/cso-dashboard', [MarketingController::class, 'csoDashboard'])
        ->name('cso.dashboard');

    Route::get('/marketing/karyawan', [MarketingController::class, 'karyawanTable'])
        ->name('karyawan.table');

    /*
    |----------------------------------------------------------------------
    | Master Data (read-only untuk Management & Kepala Divisi)
    |----------------------------------------------------------------------
    | Super admin tetap satu-satunya yang dapat menambah/mengubah/menghapus.
    */
    Route::middleware('role:super_admin,management,division_head')->group(function () {
        Route::resource('divisions', DivisionController::class)->only('index');
        Route::resource('departments', DepartmentController::class)->only('index');
        Route::resource('kpis', KpiController::class)->only('index');
        Route::resource('users', UserController::class)->only('index');

        Route::get('/periods', [PeriodController::class, 'index'])->name('periods.index');

    });

    // Verifikasi Tanda Tangan Digital (dapat diakses untuk audit/scan hash)

    Route::middleware('role:super_admin')->group(function () {
        Route::resource('divisions', DivisionController::class)->except('show', 'index');
        Route::resource('departments', DepartmentController::class)->except('show', 'index');
        Route::get('/kpis/import-template', [KpiController::class, 'downloadImportTemplate'])->name('kpis.import.template');
        Route::post('/kpis/import', [KpiController::class, 'importExcel'])->name('kpis.import');
        Route::resource('kpis', KpiController::class)->except('show', 'index');
        Route::resource('users', UserController::class)->except('show', 'index');

        Route::post('/periods', [PeriodController::class, 'store'])->name('periods.store');
        Route::put('/periods/{period}', [PeriodController::class, 'update'])->name('periods.update');
        Route::post('/periods/{period}/generate-targets', [PeriodController::class, 'generateTargets'])->name('periods.generate');

        Route::get('/integrations', [IntegrationController::class, 'index'])->name('integrations.index');
        Route::post('/integrations', [IntegrationController::class, 'store'])->name('integrations.store');
        Route::post('/integrations/erp/test', [IntegrationController::class, 'testErp'])->name('integrations.erp.test');
        Route::post('/integrations/erp/sync', [IntegrationController::class, 'syncErp'])->name('integrations.erp.sync');
        Route::post('/api/v1/erp/sync-now', [ApiController::class, 'erpSyncNow'])->name('api.v1.erp.sync-now');
        Route::put('/integrations/{integration}', [IntegrationController::class, 'update'])->name('integrations.update');
        Route::post('/integrations/{integration}/rotate', [IntegrationController::class, 'rotateToken'])->name('integrations.rotate');
        Route::delete('/integrations/{integration}', [IntegrationController::class, 'destroy'])->name('integrations.destroy');

        /*
        |----------------------------------------------------------------------
        | Manajemen Data Dummy & Import Data Sesungguhnya
        |----------------------------------------------------------------------
        */
        Route::get('/import-dummy', [ImportDummyController::class, 'index'])->name('import-dummy.index');
        Route::post('/import-dummy/delete', [ImportDummyController::class, 'deleteDummy'])->name('import-dummy.delete');
        Route::post('/import-dummy/import-real', [ImportDummyController::class, 'importReal'])->name('import-dummy.import-real');
    });

    // Minute of Meeting (MoM) & Audit ISO 9001, 14001, Customer
    Route::prefix('meetings-audits')->name('meetings.')->group(function () {
        Route::get('/', [MeetingAuditController::class, 'index'])->name('index');
        Route::get('/create', [MeetingAuditController::class, 'create'])->name('create');
        Route::post('/import-file/preview', [MeetingAuditController::class, 'previewImportFile'])->name('import-file.preview');
        Route::get('/import-file/confirm', [MeetingAuditController::class, 'showImportConfirm'])->name('import-file.confirm-form');
        Route::post('/import-file/confirm', [MeetingAuditController::class, 'confirmImportFile'])->name('import-file.confirm');
        Route::post('/', [MeetingAuditController::class, 'store'])->name('store');
        Route::get('/{meetingAudit}', [MeetingAuditController::class, 'show'])->name('show');
        Route::get('/{meetingAudit}/attachment', [MeetingAuditController::class, 'downloadAttachment'])->name('attachment');
        Route::get('/{meetingAudit}/print', [MeetingAuditController::class, 'print'])->name('print');
        Route::post('/{meetingAudit}/action-items', [MeetingAuditController::class, 'storeActionItem'])->name('action-items.store');
        Route::patch('/action-items/{actionItem}', [MeetingAuditController::class, 'updateActionItem'])->name('action-items.update');
        Route::post('/qa-schedule', [MeetingAuditController::class, 'storeQaSchedule'])->name('qa-schedule.store');
        Route::post('/{meetingAudit}/mr-check', [MeetingAuditController::class, 'mrCheck'])->name('mr-check');
        Route::post('/{meetingAudit}/approve', [MeetingAuditController::class, 'approve'])->name('approve');
        Route::post('/{meetingAudit}/unlock', [MeetingAuditController::class, 'unlock'])->name('unlock');
        Route::post('/notifications/{notification}/read', [MeetingAuditController::class, 'markNotificationRead'])->name('notifications.read');
    });

    // Tanda Tangan Digital terpusat untuk semua modul
    Route::prefix('signatures')->name('signatures.')->group(function () {
        Route::get('/', [DigitalSignatureController::class, 'index'])->name('index');
        Route::post('/profile', [DigitalSignatureController::class, 'saveProfile'])->name('profile.save');
        Route::post('/sign', [DigitalSignatureController::class, 'sign'])->name('sign');
        Route::delete('/{signature}', [DigitalSignatureController::class, 'revoke'])->name('revoke');
    });

    /*
    |----------------------------------------------------------------------
    | MODUL QA SCHEDULE (SST, CASS, Thickness, Kalibrasi)
    |----------------------------------------------------------------------
    | Penjadwalan dan eksekusi uji kualitas pelapisan.
    */
    Route::prefix('qa-schedule')->name('qa-schedule.')->group(function () {
        Route::get('/', [QaScheduleController::class, 'index'])->name('index');
        Route::get('/export-excel', [QaScheduleController::class, 'exportExcel'])->name('export-excel');
        Route::get('/thickness-daily', [QaScheduleController::class, 'thicknessDailyPage'])->name('thickness-daily.index');
        Route::get('/thickness-daily/search-customers', [QaScheduleController::class, 'searchThicknessCustomers'])->name('thickness-daily.search-customers');
        Route::get('/thickness-daily/search-parts', [QaScheduleController::class, 'searchThicknessParts'])->name('thickness-daily.search-parts');
        Route::post('/thickness-daily', [QaScheduleController::class, 'storeThicknessDaily'])->name('thickness-daily.store');
        Route::get('/thickness-daily/{sheetId}/print', [QaScheduleController::class, 'printThicknessDaily'])->name('thickness-daily.print');
        Route::post('/thickness-daily/{sheetId}/approve', [QaScheduleController::class, 'approveThicknessDaily'])->name('thickness-daily.approve');
        Route::post('/thickness-daily/{sheetId}/unlock', [QaScheduleController::class, 'unlockThicknessDaily'])->name('thickness-daily.unlock');
        Route::get('/thickness-daily/{sheetId}/attachment/{rowIndex}', [QaScheduleController::class, 'downloadThicknessAttachment'])->name('thickness-daily.attachment');
        Route::get('/thickness-customer-reports', [QaScheduleController::class, 'customerThicknessIndex'])->name('thickness-customer.index');
        Route::get('/thickness-customer-reports/latest-sketch', [QaScheduleController::class, 'latestCustomerThicknessSketch'])->name('thickness-customer.latest-sketch');
        Route::post('/thickness-customer-reports', [QaScheduleController::class, 'storeCustomerThickness'])->name('thickness-customer.store');
        Route::get('/thickness-customer-reports/{reportId}/print', [QaScheduleController::class, 'printCustomerThickness'])->name('thickness-customer.print');
        Route::post('/thickness-customer-reports/{reportId}/approve', [QaScheduleController::class, 'approveCustomerThickness'])->name('thickness-customer.approve');
        Route::post('/thickness-customer-reports/{reportId}/unlock', [QaScheduleController::class, 'unlockCustomerThickness'])->name('thickness-customer.unlock');
        Route::get('/thickness-customer-reports/{reportId}/sketch', [QaScheduleController::class, 'showCustomerThicknessSketch'])->name('thickness-customer.sketch');
        Route::middleware('role:super_admin,management,division_head')->group(function () {
            Route::post('/generate', [QaScheduleController::class, 'generate'])->name('generate');
            Route::post('/generate-month', [QaScheduleController::class, 'generateMonth'])->name('generate-month');
            Route::delete('/month', [QaScheduleController::class, 'destroyMonth'])->name('destroy-month');
            Route::patch('/{schedule}/schedule', [QaScheduleController::class, 'updateSchedule'])->name('schedule.update');
            Route::post('/{schedule}/reschedule', [QaScheduleController::class, 'reschedule'])->name('reschedule');
            Route::delete('/{schedule}', [QaScheduleController::class, 'destroy'])->name('destroy');
        });
        Route::get('/{schedule}', [QaScheduleController::class, 'show'])->name('show');
        Route::patch('/{schedule}/part', [QaScheduleController::class, 'updatePart'])->name('part.update');
        Route::post('/{schedule}/start', [QaScheduleController::class, 'start'])->name('start');
        Route::post('/{schedule}/execute', [QaScheduleController::class, 'execute'])->name('execute');
        Route::post('/{schedule}/result', [QaScheduleController::class, 'storeResult'])->name('result.store');
        Route::post('/{schedule}/skip', [QaScheduleController::class, 'skip'])->name('skip');
        Route::post('/{schedule}/approve', [QaScheduleController::class, 'approve'])->name('approve');
        Route::post('/{schedule}/unlock', [QaScheduleController::class, 'unlock'])->name('unlock');
        Route::get('/{schedule}/print-sst', [QaScheduleController::class, 'printSst'])->name('print-sst');
    });

    /*
    |----------------------------------------------------------------------
    | MODUL KALIBRASI EKSTERNAL (KAN) & VERIFIKASI INTERNAL ALAT UKUR
    | + TOOLS TAMBAH / KURANGI MASTER ITEM QA (KALIBRASI, ANALISA, SST, THICKNESS)
    |----------------------------------------------------------------------
    */
    Route::prefix('qa-calibration')->name('qa-calibration.')->group(function () {
        Route::post('/instruments', [InstrumentCalibrationController::class, 'storeInstrument'])->name('instruments.store');
        Route::patch('/instruments/{instrument}', [InstrumentCalibrationController::class, 'updateInstrument'])->name('instruments.update');
        Route::delete('/instruments/{instrument}', [InstrumentCalibrationController::class, 'destroyInstrument'])->name('instruments.destroy');
        Route::post('/vendors', [InstrumentCalibrationController::class, 'storeVendor'])->name('vendors.store');
        Route::post('/sync-pics', [InstrumentCalibrationController::class, 'syncPics'])->name('sync-pics');
        Route::post('/schedules/generate-year', [InstrumentCalibrationController::class, 'generateYear'])->name('schedules.generate-year');
        Route::post('/schedules/{schedule}/reschedule', [InstrumentCalibrationController::class, 'reschedule'])->name('schedules.reschedule');
        Route::post('/records/calibration', [InstrumentCalibrationController::class, 'storeCalibration'])->name('records.calibration.store');
        Route::get('/records/calibration/{record}/certificate', [InstrumentCalibrationController::class, 'downloadCertificate'])->name('records.calibration.certificate');
        Route::post('/records/calibration/{record}/approve', [InstrumentCalibrationController::class, 'approveCalibration'])->name('records.calibration.approve');
        Route::post('/records/calibration/{record}/unlock', [InstrumentCalibrationController::class, 'unlockCalibration'])->name('records.calibration.unlock');
        Route::post('/records/verification', [InstrumentCalibrationController::class, 'storeVerification'])->name('records.verification.store');
        Route::post('/records/verification-thermo', [InstrumentCalibrationController::class, 'storeThermoVerification'])->name('records.verification-thermo.store');
        Route::get('/thermo-sheets/{sheetId}/print', [InstrumentCalibrationController::class, 'printThermoVerification'])->name('thermo-sheets.print');
        Route::post('/thermo-sheets/{sheetId}/approve', [InstrumentCalibrationController::class, 'approveThermoSheet'])->name('thermo-sheets.approve');
        Route::post('/records/verification/{record}/approve', [InstrumentCalibrationController::class, 'approveVerification'])->name('records.verification.approve');
        Route::post('/records/verification/{record}/unlock', [InstrumentCalibrationController::class, 'unlockVerification'])->name('records.verification.unlock');
        Route::post('/records/verification/{record}/reviewed', [InstrumentCalibrationController::class, 'markVerificationReviewed'])->name('records.verification.reviewed');
        Route::patch('/nonconformities/{nonconformity}', [InstrumentCalibrationController::class, 'updateNonconformity'])->name('nonconformities.update');
        Route::get('/print-schedule', [InstrumentCalibrationController::class, 'printSchedule'])->name('print-schedule');
        Route::get('/export-excel', [InstrumentCalibrationController::class, 'exportExcel'])->name('export-excel');
    });

    Route::prefix('qa-master')->name('qa-master.')->group(function () {
        Route::post('/analisa', [QaMasterItemController::class, 'storeAnalisaItem'])->name('analisa.store');
        Route::patch('/analisa/{schedule}', [QaMasterItemController::class, 'updateAnalisaItem'])->name('analisa.update');
        Route::delete('/analisa/{schedule}', [QaMasterItemController::class, 'destroyAnalisaItem'])->name('analisa.destroy');
        Route::post('/sst-groups', [QaMasterItemController::class, 'storeSstGroup'])->name('sst-groups.store');
        Route::patch('/sst-groups/{colorGroup}', [QaMasterItemController::class, 'toggleSstGroup'])->name('sst-groups.toggle');
        Route::post('/program-lines/toggle', [QaMasterItemController::class, 'toggleProgramLine'])->name('program-lines.toggle');
    });

    /*
    |----------------------------------------------------------------------
    | MODUL ANALISA LARUTAN HARIAN (FES-PLB-0-002)
    |----------------------------------------------------------------------
    | Checklist analisa kimia larutan per line, sinkronisasi ERP, dan cetak.
    */
    Route::prefix('solution-analysis')->name('solution-analysis.')->group(function () {
        Route::get('/', [SolutionAnalysisController::class, 'index'])->name('index');
        Route::get('/master', [SolutionAnalysisController::class, 'master'])->name('master');
        Route::get('/print', [SolutionAnalysisController::class, 'print'])->name('print');
        Route::post('/generate', [SolutionAnalysisController::class, 'generate'])->name('generate');
        Route::post('/sync', [SolutionAnalysisController::class, 'sync'])->name('sync');
        Route::post('/sync-year', [SolutionAnalysisController::class, 'syncYear'])->name('sync-year');
        Route::post('/items/{item}/result', [SolutionAnalysisController::class, 'storeResult'])->name('items.result');
        Route::post('/items/{item}/skip', [SolutionAnalysisController::class, 'skip'])->name('items.skip');
        Route::post('/items/{item}/approve', [SolutionAnalysisController::class, 'approve'])->name('items.approve');
        Route::post('/items/{item}/unlock', [SolutionAnalysisController::class, 'unlock'])->name('items.unlock');
        Route::patch('/items/{item}/reschedule', [SolutionAnalysisController::class, 'reschedule'])
            ->middleware('role:super_admin,management,division_head')
            ->name('items.reschedule');
        Route::get('/{schedule}', [SolutionAnalysisController::class, 'show'])->name('show');
    });
});

// Verifikasi Tanda Tangan Digital (dapat diakses untuk audit/scan hash)
// Wajib login (gerbang global). Hapus komentar ->withoutMiddleware('auth') bila butuh scan QR publik lagi.
Route::get('/verify-signature/{hash?}', [DigitalSignatureController::class, 'verify'])
    // ->withoutMiddleware('auth')
    ->name('signatures.verify');

/*
|--------------------------------------------------------------------------
| ADMIN AI AGENT CHAT INTERFACE
|--------------------------------------------------------------------------
*/
Route::middleware('auth')->group(function () {
    Route::get('/admin-ai', fn () => view('admin-ai.chat'))->name('admin-ai.chat');
    Route::get('/admin-ai/chat', fn () => view('admin-ai.chat'))->name('admin-ai.chat.alias');

    // Pakai session web + CSRF, bukan group "api" (yang tidak punya session).
    Route::post('/admin-ai/ask', [AdminAIController::class, 'askWeb'])->name('admin-ai.ask');
    Route::get('/admin-ai/surat/{file}', [AdminAIController::class, 'downloadSurat'])
        ->where('file', '.+')
        ->name('admin-ai.surat.download');

    Route::get('/admin-ai/presentasi/{file}', [AdminAIController::class, 'downloadPresentasi'])
        ->where('file', '.+')
        ->name('admin-ai.presentasi.download');

    Route::get('/admin-ai/laporan-produksi/{report}', [AdminAIController::class, 'downloadLaporanProduksi'])
        ->name('produksi.harian.pdf');
});
