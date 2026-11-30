<?php

use App\Http\Controllers\Api\V1\Billing\BillController;
use App\Http\Controllers\Api\V1\Billing\DiscountApprovalController;
use App\Http\Controllers\Api\V1\Billing\ExceptionController;
use App\Http\Controllers\Api\V1\Billing\InvoiceController;
use Illuminate\Support\Facades\Route;

/*
| Bills (SRS §4.9 to §4.12). Finalising needs an Idempotency-Key, and with
| an exception also invoice.finalise_with_exception, checked by the action.
| Only the requester may withdraw a discount request, and an approver's own
| cap must cover the discount; the actions check both. There is no route
| that changes an invoice or adds or removes a line (FR-INV-012).
*/

Route::middleware('signed-in')->group(function (): void {
    Route::get('orders/{order}/reconciliation', [BillController::class, 'reconciliation'])->whereNumber('order')->middleware('permission:reconciliation.view')->name('orders.reconciliation');
    Route::get('orders/{order}/invoice-preview', [BillController::class, 'preview'])->whereNumber('order')->middleware('permission:invoice.view')->name('orders.invoice-preview');
    Route::post('orders/{order}/discounts', [BillController::class, 'discount'])->whereNumber('order')->middleware('permission:discount.apply')->name('orders.discounts.store');
    Route::post('discounts/{discount}/remove', [BillController::class, 'removeDiscount'])->whereNumber('discount')->middleware('permission:discount.apply')->name('discounts.remove');
    Route::post('order-items/{orderItem}/reconciliation-decision', [BillController::class, 'decideCancelledWork'])->whereNumber('orderItem')->middleware('permission:execution.correct')->name('order-items.reconciliation-decision');
    Route::post('orders/{order}/finalise', [BillController::class, 'finalise'])->whereNumber('order')->middleware(['permission:invoice.finalise|invoice.finalise_with_exception', 'idempotent'])->name('orders.finalise');

    Route::post('approvals/{approvalRequest}/approve', [DiscountApprovalController::class, 'approve'])->whereNumber('approvalRequest')->middleware('permission:discount.approve')->name('approvals.approve');
    Route::post('approvals/{approvalRequest}/reject', [DiscountApprovalController::class, 'reject'])->whereNumber('approvalRequest')->middleware('permission:discount.approve')->name('approvals.reject');
    Route::post('approvals/{approvalRequest}/withdraw', [DiscountApprovalController::class, 'withdraw'])->whereNumber('approvalRequest')->middleware('permission:discount.apply')->name('approvals.withdraw');

    Route::get('invoices', [InvoiceController::class, 'index'])->middleware('permission:invoice.view')->name('invoices.index');
    Route::get('invoices/{invoice}', [InvoiceController::class, 'show'])->whereNumber('invoice')->middleware('permission:invoice.view')->name('invoices.show');
    Route::get('invoices/{invoice}/pdf', [InvoiceController::class, 'pdf'])->whereNumber('invoice')->middleware('permission:document.share')->name('invoices.pdf');

    Route::get('exceptions', [ExceptionController::class, 'index'])->middleware('permission:dashboard.view')->name('exceptions.index');
    Route::post('exceptions/review', [ExceptionController::class, 'review'])->middleware('permission:dashboard.view')->name('exceptions.review');
});
