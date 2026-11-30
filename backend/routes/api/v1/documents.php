<?php

use App\Http\Controllers\Api\V1\Audit\TimelineController;
use App\Http\Controllers\Api\V1\Documents\DocumentController;
use App\Http\Controllers\Api\V1\Documents\ShareController;
use Illuminate\Support\Facades\Route;

/*
| Receipts, sharing and email (SRS §4.14), and a visit's history
| (FR-AUD-010). The share route is public: the token is the only key, it
| opens one document, and it is rate limited per address (SEC-022).
*/

Route::get('share/{token}', ShareController::class)->where('token', '[A-Za-z0-9\-_]{16,64}')->middleware('throttle:share')->name('share.show');

Route::middleware('signed-in')->group(function (): void {
    Route::get('receipts/{receipt}', [DocumentController::class, 'receipt'])->whereNumber('receipt')->middleware('permission:document.share')->name('receipts.show');
    Route::get('receipts/{receipt}/pdf', [DocumentController::class, 'receiptPdf'])->whereNumber('receipt')->middleware('permission:document.share')->name('receipts.pdf');
    Route::post('documents/share-links', [DocumentController::class, 'shareLink'])->middleware('permission:document.share')->name('documents.share-links');
    Route::post('share-links/{link}/revoke', [DocumentController::class, 'revokeLink'])->whereNumber('link')->middleware('permission:document.share')->name('share-links.revoke');
    Route::post('documents/email', [DocumentController::class, 'email'])->middleware('permission:document.share')->name('documents.email');

    Route::get('orders/{order}/timeline', TimelineController::class)->whereNumber('order')->middleware('permission:order.view_all')->name('orders.timeline');
});
