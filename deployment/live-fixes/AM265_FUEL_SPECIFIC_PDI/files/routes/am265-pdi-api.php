<?php

use App\Http\Controllers\Api\V1\Am265PdiStaffController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth:sanctum'])->prefix('v1/staff/pdi')->name('api.v1.staff.pdi.')->group(function () {
    Route::get('/', [Am265PdiStaffController::class, 'index'])->name('index');
    Route::get('/{id}', [Am265PdiStaffController::class, 'show'])->whereNumber('id')->name('show');
    Route::post('/{id}/answers', [Am265PdiStaffController::class, 'save'])->whereNumber('id')->name('answers');
    Route::post('/{id}/submit', [Am265PdiStaffController::class, 'submit'])->whereNumber('id')->name('submit');
});
