<?php

use App\Http\Controllers\Api\V1\Closing\ClosingController;
use Illuminate\Support\Facades\Route;

/*
| End of day (SRS §4.16). People close their own day with closing.submit;
| approvers see everyone's and approve or return them with closing.approve;
| only the owner reopens an approved one (closing.reopen). Submitting and
| every decision need an Idempotency-Key (§7.7.4).
*/

Route::middleware('signed-in')->group(function (): void {
    Route::get('closings/mine', [ClosingController::class, 'mine'])->middleware('permission:closing.submit')->name('closings.mine');
    Route::get('closings/pos-total', [ClosingController::class, 'posTotal'])->middleware('permission:closing.approve')->name('closings.pos-total');
    Route::get('closings', [ClosingController::class, 'index'])->middleware('permission:closing.approve')->name('closings.index');
    Route::get('closings/{closing}', [ClosingController::class, 'show'])->whereNumber('closing')->middleware('permission:closing.submit|closing.approve')->name('closings.show');
    Route::patch('closings/{closing}', [ClosingController::class, 'save'])->whereNumber('closing')->middleware('permission:closing.submit')->name('closings.save');
    Route::post('closings/{closing}/submit', [ClosingController::class, 'submit'])->whereNumber('closing')->middleware(['permission:closing.submit', 'idempotent'])->name('closings.submit');
    Route::post('closings/{closing}/approve', [ClosingController::class, 'approve'])->whereNumber('closing')->middleware(['permission:closing.approve', 'idempotent'])->name('closings.approve');
    Route::post('closings/{closing}/return', [ClosingController::class, 'return'])->whereNumber('closing')->middleware(['permission:closing.approve', 'idempotent'])->name('closings.return');
    Route::post('closings/{closing}/reopen', [ClosingController::class, 'reopen'])->whereNumber('closing')->middleware(['permission:closing.reopen', 'owner', 'idempotent'])->name('closings.reopen');
});
