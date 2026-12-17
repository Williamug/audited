<?php

use Illuminate\Support\Facades\Route;
use Williamug\Audited\Http\Controllers\AuditUiController;

Route::prefix(config('audit.ui_prefix', 'audited/ui'))->group(function () {
    Route::get('audited.js', [AuditUiController::class, 'script'])->name('audited.ui.script');

    Route::get('timeline', [AuditUiController::class, 'timeline'])
        ->middleware(config('audit.ui_middleware', ['web']))
        ->name('audited.ui.timeline');
});
