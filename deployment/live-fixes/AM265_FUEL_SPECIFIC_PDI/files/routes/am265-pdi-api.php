<?php

// This file is included inside the existing authenticated /api/v1 route group.
// Do not add a second auth system here: the controller also requires active ErpAuthUser Staff.
\Illuminate\Support\Facades\Route::prefix('staff/pdi')->name('api.v1.staff.pdi.')->group(function () {
    \Illuminate\Support\Facades\Route::get('/', [\App\Http\Controllers\Api\V1\Am265PdiStaffController::class, 'index'])->name('index');
    \Illuminate\Support\Facades\Route::get('/{id}', [\App\Http\Controllers\Api\V1\Am265PdiStaffController::class, 'show'])->whereNumber('id')->name('show');
    \Illuminate\Support\Facades\Route::post('/{id}/answers', [\App\Http\Controllers\Api\V1\Am265PdiStaffController::class, 'save'])->whereNumber('id')->name('answers');
    \Illuminate\Support\Facades\Route::post('/{id}/photos', [\App\Http\Controllers\Api\V1\Am265PdiStaffController::class, 'photo'])->whereNumber('id')->name('photos');
    \Illuminate\Support\Facades\Route::post('/{id}/submit', [\App\Http\Controllers\Api\V1\Am265PdiStaffController::class, 'submit'])->whereNumber('id')->name('submit');
});
