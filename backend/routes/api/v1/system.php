<?php

use App\Http\Controllers\Api\V1\System\MetaController;
use App\Http\Controllers\Api\V1\System\WorkQueueController;
use Illuminate\Support\Facades\Route;

Route::get('meta', MetaController::class)->name('system.meta');

/*
| What is waiting for the signed-in person, as counts (admin shortcuts and
| menu badges). Each count follows the permission of the page it opens.
*/
Route::get('work-queue', WorkQueueController::class)->middleware('signed-in')->name('system.work-queue');
