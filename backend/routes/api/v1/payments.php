<?php

use App\Http\Controllers\Api\V1\Payments\PaymentController;
use App\Http\Controllers\Api\V1\Payments\TransferController;
use Illuminate\Support\Facades\Route;

/*
| Payments, reversals, refunds and transfer checks (SRS §4.13, §4.15, §6.6).
| Every call that moves money needs an Idempotency-Key (§7.7.4). Segregation
| of duties and the amount limits are checked by the actions.
*/

Route::middleware('signed-in')->group(function (): void {
    Route::get('orders/{order}/payments', [PaymentController::class, 'index'])->whereNumber('order')->middleware('permission:payment.record|order.view_all')->name('orders.payments.index');
    Route::post('orders/{order}/payments', [PaymentController::class, 'store'])->whereNumber('order')->middleware(['permission:payment.record', 'idempotent'])->name('orders.payments.store');
    Route::post('payments/{payment}/reverse', [PaymentController::class, 'reverse'])->whereNumber('payment')->middleware(['permission:payment.reverse', 'idempotent'])->name('payments.reverse');
    Route::post('payments/{payment}/proof', [PaymentController::class, 'attachProof'])->whereNumber('payment')->middleware('permission:payment.record')->name('payments.proof.store');
    Route::get('payments/{payment}/proof', [PaymentController::class, 'proof'])->whereNumber('payment')->middleware('permission:payment.record|order.view_all')->name('payments.proof.show');
    Route::post('orders/{order}/refunds', [PaymentController::class, 'refund'])->whereNumber('order')->middleware(['permission:refund.issue', 'idempotent'])->name('orders.refunds.store');

    Route::get('transfers', [TransferController::class, 'index'])->middleware('permission:transfer.verify')->name('transfers.index');
    Route::post('payments/{payment}/verify', [TransferController::class, 'verify'])->whereNumber('payment')->middleware(['permission:transfer.verify', 'idempotent'])->name('payments.verify');
    Route::post('payments/{payment}/reject-transfer', [TransferController::class, 'reject'])->whereNumber('payment')->middleware(['permission:transfer.verify', 'idempotent'])->name('payments.reject-transfer');
});
