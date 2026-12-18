<?php

use Illuminate\Support\Facades\Route;
use Modules\MasterData\Http\Controllers\WebGIS\GeocodingController;
use Modules\MasterData\Http\Controllers\WebGIS\KatalogDataController;
use Modules\MasterData\Http\Controllers\WebGIS\PetaSpasialController;
use Modules\MasterData\Http\Controllers\Wilayah\MasterDataController;

Route::prefix('v1')->group(function () {
    // ─── 1. MASTER DATA WILAYAH ADMINISTRATIF ────────────────────────────────
    Route::get('desa', [MasterDataController::class, 'daftarDesa']);
    Route::get('wilayah/resolve', [MasterDataController::class, 'deteksiWilayah']);

    // ─── 2. DETEKSI & PENCARIAN ALAMAT (Publik, throttle 60 req/menit) ──────
    Route::middleware(['throttle:60,1'])->group(function () {
        Route::get('geocode/koordinat-ke-alamat', [GeocodingController::class, 'koordinatKeAlamat']);
        Route::get('geocode/reverse', [GeocodingController::class, 'koordinatKeAlamat']);
        Route::get('geocode/cari-alamat', [GeocodingController::class, 'cariAlamat']);
        Route::get('geocode/search', [GeocodingController::class, 'cariAlamat']);
    });

    // ─── 3. WEBGIS FEED PETA SPASIAL (Publik untuk Leaflet/Mapbox/Frontend) ──
    Route::prefix('peta')->middleware(['throttle:60,1'])->group(function () {
        Route::get('laporan-daerah', [PetaSpasialController::class, 'laporanDaerah']);
        Route::get('agregasi', [PetaSpasialController::class, 'laporanDaerah']);
        Route::get('sebaran-kekeringan', [PetaSpasialController::class, 'sebaranKekeringan']);
        Route::get('sebaran-droping-air', [PetaSpasialController::class, 'sebaranDropingAir']);
        Route::get('sebaran-mata-air', [PetaSpasialController::class, 'sebaranMataAir']);
        Route::get('sebaran-embung', [PetaSpasialController::class, 'sebaranEmbung']);
        Route::get('poligon-kecamatan', [PetaSpasialController::class, 'poligonKecamatan']);
        Route::get('batas-kecamatan', [PetaSpasialController::class, 'batasKecamatan']);
        Route::get('poligon-kabupaten', [PetaSpasialController::class, 'poligonKabupaten']);
        Route::get('batas-kabupaten', [PetaSpasialController::class, 'batasKabupaten']);
        Route::get('poligon-desa', [PetaSpasialController::class, 'poligonDesa']);
    });

    // ─── 4. KATALOG DATA SPASIAL (Publik Geoportal + CRUD Admin/SuperAdmin) ─
    Route::get('katalog', [KatalogDataController::class, 'index']);
    Route::get('katalog/embung', [PetaSpasialController::class, 'sebaranEmbung']);
    Route::get('katalog/{id}', [KatalogDataController::class, 'show']);

    Route::middleware(['auth:api,sanctum', 'user-active', 'admin-access', 'throttle:60,1'])->group(function () {
        Route::post('katalog', [KatalogDataController::class, 'store']);
        Route::put('katalog/{id}', [KatalogDataController::class, 'update']);
        Route::delete('katalog/{id}', [KatalogDataController::class, 'destroy']);
    });
});
