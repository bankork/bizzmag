<?php

use App\Http\Controllers\Api\V1\Customers\CustomerController;
use Illuminate\Support\Facades\Route;

/*
| Registered customers (FR-CUS-001 to 009) and removal of their personal
| data (SEC-021), which is reserved for the owner.
*/

Route::middleware(['signed-in', 'permission:customer.view'])->group(function (): void {
    Route::get('customers', [CustomerController::class, 'index'])->name('customers.index');
    Route::get('customers/{customer}', [CustomerController::class, 'show'])->whereNumber('customer')->name('customers.show');
    Route::get('customers/{customer}/profile', [CustomerController::class, 'profile'])->whereNumber('customer')->name('customers.profile');
    Route::get('customers/{customer}/photo', [CustomerController::class, 'photo'])->whereNumber('customer')->name('customers.photo.show');
});

Route::middleware(['signed-in', 'permission:customer.manage'])->group(function (): void {
    Route::post('customers', [CustomerController::class, 'store'])->name('customers.store');
    Route::patch('customers/{customer}', [CustomerController::class, 'update'])->whereNumber('customer')->name('customers.update');
    Route::post('customers/{customer}/photo', [CustomerController::class, 'storePhoto'])->whereNumber('customer')->name('customers.photo.store');
    Route::delete('customers/{customer}/photo', [CustomerController::class, 'destroyPhoto'])->whereNumber('customer')->name('customers.photo.destroy');
    Route::post('customers/{customer}/anonymise', [CustomerController::class, 'anonymise'])->whereNumber('customer')->middleware('owner')->name('customers.anonymise');
});
