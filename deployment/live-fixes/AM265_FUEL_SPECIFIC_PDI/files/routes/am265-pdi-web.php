<?php

use App\Http\Controllers\Web\Am265PdiSaleController;
use App\Http\Controllers\Web\Am265PdiInspectionController;
use Illuminate\Support\Facades\Route;

Route::middleware(['web', 'auth:web'])->prefix('erp/pdi-sale')->name('erp.am265.pdi-sale.')->group(function () {
    Route::get('/', [Am265PdiSaleController::class, 'index'])->name('index');
    Route::get('/create', [Am265PdiSaleController::class, 'create'])->name('create');
    Route::get('/preview', [Am265PdiSaleController::class, 'preview'])->name('preview');
    Route::post('/', [Am265PdiSaleController::class, 'store'])->name('store');
    Route::get('/{order}', [Am265PdiSaleController::class, 'show'])->whereNumber('order')->name('show');
    Route::post('/{order}/assign', [Am265PdiSaleController::class, 'assign'])->whereNumber('order')->name('assign');
    Route::post('/{order}/review', [Am265PdiSaleController::class, 'review'])->whereNumber('order')->name('review');
    Route::get('/{order}/inspection', [Am265PdiInspectionController::class, 'show'])->whereNumber('order')->name('inspection');
    Route::post('/{order}/inspection', [Am265PdiInspectionController::class, 'save'])->whereNumber('order')->name('inspection.save');
    Route::get('/{order}/print', [Am265PdiSaleController::class, 'print'])->whereNumber('order')->name('print');
});
