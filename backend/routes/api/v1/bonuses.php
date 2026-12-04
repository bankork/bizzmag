<?php

use App\Http\Controllers\Api\V1\Bonus\BonusCalculationController;
use App\Http\Controllers\Api\V1\Bonus\BonusRuleController;
use App\Http\Controllers\Api\V1\Bonus\BonusRunController;
use Illuminate\Support\Facades\Route;

/*
| Bonuses (SRS §4.18, §6.9). bonus.configure: rules; bonus.calculate: run a
| finished period; bonus.approve: approve, void and see adjustments;
| bonus.pay: record the payout. Calculating and every decision need an
| Idempotency-Key (§7.7.4).
*/

Route::middleware('signed-in')->group(function (): void {
    $anyBonus = 'permission:bonus.configure|bonus.calculate|bonus.approve|bonus.pay';
    $reviewer = 'permission:bonus.calculate|bonus.approve|bonus.pay';

    Route::get('bonus-rules', [BonusRuleController::class, 'index'])->middleware($anyBonus)->name('bonus-rules.index');
    Route::post('bonus-rules', [BonusRuleController::class, 'store'])->middleware('permission:bonus.configure')->name('bonus-rules.store');
    Route::post('bonus-rules/preview', [BonusRuleController::class, 'preview'])->middleware('permission:bonus.configure')->name('bonus-rules.preview');
    Route::get('bonus-rules/{rule}', [BonusRuleController::class, 'show'])->whereNumber('rule')->middleware($anyBonus)->name('bonus-rules.show');
    Route::patch('bonus-rules/{rule}', [BonusRuleController::class, 'update'])->whereNumber('rule')->middleware('permission:bonus.configure')->name('bonus-rules.update');
    Route::post('bonus-rules/{rule}/activate', [BonusRuleController::class, 'activate'])->whereNumber('rule')->middleware('permission:bonus.configure')->name('bonus-rules.activate');
    Route::post('bonus-rules/{rule}/deactivate', [BonusRuleController::class, 'deactivate'])->whereNumber('rule')->middleware('permission:bonus.configure')->name('bonus-rules.deactivate');
    Route::post('bonus-rules/{rule}/calculate', [BonusRuleController::class, 'calculate'])->whereNumber('rule')->middleware(['permission:bonus.calculate', 'idempotent'])->name('bonus-rules.calculate');

    Route::get('bonus-runs', [BonusRunController::class, 'index'])->middleware($reviewer)->name('bonus-runs.index');
    Route::get('bonus-runs/{run}', [BonusRunController::class, 'show'])->whereNumber('run')->middleware($reviewer)->name('bonus-runs.show');
    Route::post('bonus-runs/{run}/approve', [BonusRunController::class, 'approve'])->whereNumber('run')->middleware(['permission:bonus.approve', 'idempotent'])->name('bonus-runs.approve');

    Route::get('bonus-calculations/{calculation}', [BonusCalculationController::class, 'show'])->whereNumber('calculation')->middleware($reviewer)->name('bonus-calculations.show');
    Route::get('bonus-calculations/{calculation}/inputs', [BonusCalculationController::class, 'inputs'])->whereNumber('calculation')->middleware($reviewer)->name('bonus-calculations.inputs');
    Route::post('bonus-calculations/{calculation}/approve', [BonusCalculationController::class, 'approve'])->whereNumber('calculation')->middleware(['permission:bonus.approve', 'idempotent'])->name('bonus-calculations.approve');
    Route::post('bonus-calculations/{calculation}/void', [BonusCalculationController::class, 'void'])->whereNumber('calculation')->middleware(['permission:bonus.approve', 'idempotent'])->name('bonus-calculations.void');
    Route::post('bonus-calculations/{calculation}/pay', [BonusCalculationController::class, 'pay'])->whereNumber('calculation')->middleware(['permission:bonus.pay', 'idempotent'])->name('bonus-calculations.pay');

    Route::get('bonus-adjustments', [BonusCalculationController::class, 'adjustments'])->middleware('permission:bonus.approve')->name('bonus-adjustments.index');
});
