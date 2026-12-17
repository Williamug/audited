<?php

use Illuminate\Support\Facades\Route;
use Williamug\Audited\Http\Controllers\AuditUiController;

Route::prefix(config('audit.ui_prefix', 'audited/ui'))->group(function () {
    Route::get('audited.js', [AuditUiController::class, 'script'])->name('audited.ui.script');

    Route::get('timeline', [AuditUiController::class, 'timeline'])
        ->middleware(config('audit.ui_middleware', ['web']))
        ->name('audited.ui.timeline');

    Route::middleware(config('audit.ui_page_middleware', ['web']))->group(function () {
        Route::get('logs', [AuditUiController::class, 'logs'])->name('audited.ui.logs');
        Route::get('filters', [AuditUiController::class, 'filters'])->name('audited.ui.filters');
    });
});

if ($page = config('audit.ui_page', 'audited')) {
    Route::get($page, [AuditUiController::class, 'page'])
        ->middleware(config('audit.ui_page_middleware', ['web']))
        ->name('audited.ui.page');
}
