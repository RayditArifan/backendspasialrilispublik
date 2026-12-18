<?php

use Illuminate\Support\Facades\Route;
use Modules\AnalisisPotensiKekeringan\Http\Controllers\AnalisisPotensiKekeringanController;

Route::prefix('v1')->group(function () {
    Route::prefix('analisis-potensi-kekeringan')->group(function () {
        Route::middleware(['throttle:60,1'])->group(function () {
            Route::get('/', [AnalisisPotensiKekeringanController::class, 'index'])
                ->name('analisis-potensi-kekeringan.index');
            Route::get('/aktif', [AnalisisPotensiKekeringanController::class, 'aktif'])
                ->name('analisis-potensi-kekeringan.aktif');
            Route::get('/{kode}', [AnalisisPotensiKekeringanController::class, 'show'])
                ->name('analisis-potensi-kekeringan.show');
        });

        Route::middleware(['throttle:120,1'])->group(function () {
            Route::get('/{kode}/image', [AnalisisPotensiKekeringanController::class, 'image'])
                ->name('analisis-potensi-kekeringan.image');
        });
    });
});
