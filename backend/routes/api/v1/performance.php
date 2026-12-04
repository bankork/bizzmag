<?php

use App\Http\Controllers\Api\V1\Bonus\BonusCalculationController;
use App\Http\Controllers\Api\V1\Execution\ExecutionController;
use App\Http\Controllers\Api\V1\Performance\PerformanceController;
use Illuminate\Support\Facades\Route;

/*
| Staff performance (SRS §4.17). report.own: my own figures and my
| approved or paid bonuses; report.team: everyone's figures, JSON or CSV.
*/

Route::middleware('signed-in')->group(function (): void {
    Route::get('performance/mine', [PerformanceController::class, 'mine'])->middleware('permission:report.own')->name('performance.mine');
    Route::get('performance/team', [PerformanceController::class, 'team'])->middleware('permission:report.team')->name('performance.team');
    Route::get('performance/team/{employee}', [PerformanceController::class, 'person'])->whereNumber('employee')->middleware('permission:report.team')->name('performance.person');
    Route::get('performance/team/{employee}/work', [ExecutionController::class, 'ofEmployee'])->whereNumber('employee')->middleware('permission:report.team')->name('performance.person.work');
    Route::get('bonuses/mine', [BonusCalculationController::class, 'mine'])->middleware('permission:report.own')->name('bonuses.mine');
});
