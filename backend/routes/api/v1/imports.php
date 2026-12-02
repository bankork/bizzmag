<?php

use App\Http\Controllers\Api\V1\Imports\ImportController;
use Illuminate\Support\Facades\Route;

/*
| Data imports (SRS §4.21): customers and the price list, owner only
| (import.run plus the owner check). Upload checks every row and saves
| nothing; commit saves all rows or none.
*/

Route::middleware(['signed-in', 'permission:import.run', 'owner'])->group(function (): void {
    Route::get('imports/templates/{type}', [ImportController::class, 'template'])->whereIn('type', ['customers', 'catalogue'])->name('imports.template');
    Route::get('imports', [ImportController::class, 'index'])->name('imports.index');
    Route::post('imports', [ImportController::class, 'store'])->middleware('throttle:imports')->name('imports.store');
    Route::get('imports/{import}', [ImportController::class, 'show'])->whereNumber('import')->name('imports.show');
    Route::get('imports/{import}/rows', [ImportController::class, 'rows'])->whereNumber('import')->name('imports.rows');
    Route::post('imports/{import}/commit', [ImportController::class, 'commit'])->whereNumber('import')->name('imports.commit');
    Route::post('imports/{import}/discard', [ImportController::class, 'discard'])->whereNumber('import')->name('imports.discard');
});
