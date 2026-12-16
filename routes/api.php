<?php

use App\Http\Controllers\Api\AiIntegrationController;
use App\Http\Controllers\Api\ApiController;
use App\Http\Controllers\Api\EngAiController;
use App\Http\Controllers\Api\IngestController;
use App\Http\Controllers\Api\KPITerpadu\AdminAIController;
use App\Http\Middleware\AllowSessionOrApiKey;
use App\Http\Middleware\EngAiAuthenticate;
use Illuminate\Support\Facades\Route;

Route::post('/ingest/{source}', [IngestController::class, 'store'])->name('api.ingest');

Route::prefix('v1/erp')->name('erp.')->group(function () {
    Route::post('/sync-now', [ApiController::class, 'erpSyncNow'])
        ->middleware([
            \Illuminate\Cookie\Middleware\EncryptCookies::class,
            \Illuminate\Session\Middleware\StartSession::class,
            AllowSessionOrApiKey::class,
        ])
        ->name('sync-now');
});

/*
|--------------------------------------------------------------------------
| EPINDO AI Integration API v1 (OpenAPI 3.1, Tool-Calling & All Modules)
|--------------------------------------------------------------------------
*/
Route::prefix('v1/ai')->name('api.v1.ai.')->group(function () {
    // Schema discovery untuk AI (OpenAI, Gemini, LangChain, n8n)
    Route::get('/openapi.json', [AiIntegrationController::class, 'openApiSpec'])->name('openapi');
    Route::get('/tools', [AiIntegrationController::class, 'toolDefinitions'])->name('tools');

    // Data & aksi terproteksi (Session atau X-API-Key / Bearer)
    Route::middleware(AllowSessionOrApiKey::class)->group(function () {
        Route::get('/context', [AiIntegrationController::class, 'context'])->name('context');
        Route::post('/ask', [AiIntegrationController::class, 'ask'])->name('ask');

        Route::get('/material-monitoring', [AiIntegrationController::class, 'materialMonitoring'])->name('material');
        Route::get('/material-trace/{line}/{part}', [AiIntegrationController::class, 'materialTrace'])->name('material.trace');

        Route::get('/opac', [AiIntegrationController::class, 'opac'])->name('opac');

        Route::get('/kpi-targets', [AiIntegrationController::class, 'kpiTargets'])->name('kpi-targets');
        Route::post('/kpi-targets', [AiIntegrationController::class, 'kpiTargetStore'])->name('kpi-targets.store');

        Route::get('/meetings-audits', [AiIntegrationController::class, 'meetingsAudits'])->name('meetings');
        Route::post('/meetings-audits', [AiIntegrationController::class, 'meetingAuditStore'])->name('meetings.store');
        Route::patch('/meetings-audits/action-items/{actionItem}', [AiIntegrationController::class, 'actionItemUpdate'])->name('meetings.action-items.update');

        Route::get('/signatures', [AiIntegrationController::class, 'signatures'])->name('signatures');
        Route::get('/signatures/verify/{hash}', [AiIntegrationController::class, 'signatureVerify'])->name('signatures.verify');
    });
});

/*
|--------------------------------------------------------------------------
| EPINDO ADMIN AI AGENT API v1 (Administrative Automation)
|--------------------------------------------------------------------------
| AI Agent untuk otomatisasi administrasi lintas divisi:
| Surat, Cuti, Laporan, Quotation, Inventaris, Maintenance, Dashboard, HRD.
*/
Route::prefix('v1/admin-ai')->name('api.v1.admin-ai.')->group(function () {
    // Schema discovery untuk AI (OpenAI, Gemini, LangChain, n8n)
    Route::get('/openapi.json', [AdminAIController::class, 'openApiSpec'])->name('openapi');
    Route::get('/tools', [AdminAIController::class, 'tools'])->name('tools');

    // Data & aksi terproteksi (Session atau X-API-Key / Bearer)
    Route::middleware(AllowSessionOrApiKey::class)->group(function () {
        Route::get('/context', [AdminAIController::class, 'context'])->name('context');
        Route::post('/ask', [AdminAIController::class, 'ask'])->name('ask');
    });
});

/*
|--------------------------------------------------------------------------
| EPINDO ENGINEERING AI AGENT API v1 (EAA)
|--------------------------------------------------------------------------
| Konsultasi engineering berbasis QCPC/process/SOP + jurnal open-access.
*/
Route::prefix('v1/eng-ai')->name('api.v1.eng-ai.')->group(function () {
    Route::get('/health', [EngAiController::class, 'health'])->name('health');
    Route::get('/openapi.json', [EngAiController::class, 'openApiSpec'])->name('openapi');
    Route::get('/context', [EngAiController::class, 'context'])->name('context');

    Route::middleware(EngAiAuthenticate::class)->group(function () {
        Route::post('/ask', [EngAiController::class, 'ask'])->name('ask');
        Route::post('/ask-agent', [EngAiController::class, 'askAgent'])->name('ask.agent');
        Route::post('/ask-agent-stream', [EngAiController::class, 'askAgentStream'])->name('ask.agent.stream');
        Route::get('/history', [EngAiController::class, 'history'])->name('history');
        Route::post('/feedback', [EngAiController::class, 'feedback'])->name('feedback');
    });
});
