<?php

use App\Http\Controllers\ErpToggleController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| ERP Toggle Routes
|--------------------------------------------------------------------------
*/

Route::prefix('erp')->name('erp.')->group(function () {
    Route::post('/toggle-sync-on-dashboard', [ErpToggleController::class, 'toggleSyncOnDashboard'])
        ->name('toggle-sync-on-dashboard');
    Route::get('/status', [ErpToggleController::class, 'status'])
        ->name('status');
});
