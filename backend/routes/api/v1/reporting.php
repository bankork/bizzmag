<?php

use App\Domain\Reporting\Queries\Reports;
use App\Http\Controllers\Api\V1\Audit\AuditSearchController;
use App\Http\Controllers\Api\V1\Reporting\DashboardController;
use App\Http\Controllers\Api\V1\Reporting\ReportController;
use Illuminate\Support\Facades\Route;

/*
| The owner dashboard (dashboard.view), the financial reports
| (report.financial, JSON or CSV) and the audit search (audit.view).
| Read-only. The Needs attention list and its review flag are in billing.php
| (exceptions) for the P4 screen as well.
*/

Route::middleware('signed-in')->group(function (): void {
    Route::get('dashboard', [DashboardController::class, 'show'])->middleware('permission:dashboard.view')->name('dashboard.show');
    Route::get('reports/{report}', [ReportController::class, 'show'])->whereIn('report', Reports::NAMES)->middleware('permission:report.financial')->name('reports.show');
    Route::get('audit', [AuditSearchController::class, 'index'])->middleware('permission:audit.view')->name('audit.index');
    Route::get('audit/actions', [AuditSearchController::class, 'actions'])->middleware('permission:audit.view')->name('audit.actions');
});
