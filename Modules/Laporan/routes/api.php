<?php

use Illuminate\Support\Facades\Route;
use Modules\Laporan\Http\Controllers\DropingAir\LaporanDropingAirController;
use Modules\Laporan\Http\Controllers\Geolistrik\LaporanGeolistrikController;
use Modules\Laporan\Http\Controllers\Kekeringan\LaporanKekeringanController;
use Modules\Laporan\Http\Controllers\Kekeringan\SurveiLapanganController;
use Modules\Laporan\Http\Controllers\RiwayatPenugasanController;

Route::prefix('v1')->group(function () {
    // ─── 1. MODUL LAPORAN KEKERINGAN & KATALOG MATA AIR ───────────────────────
    // Tamu atau Warga bisa kirim laporan kekeringan (dilindungi batas 15 request/menit)
    Route::middleware('throttle:15,1')->post('laporan-kekeringan', [LaporanKekeringanController::class, 'buatLaporan']);

    // Master data pendukung droping air
    Route::get('tujuan-droping-air', [LaporanDropingAirController::class, 'daftarTujuan']);
    Route::get('status-pengaduan', [LaporanDropingAirController::class, 'daftarStatus']);

    // Katalog publik sebaran titik mata air / sumur bor hasil geolistrik
    Route::get('titik-mata-air', [LaporanGeolistrikController::class, 'katalogTitikMataAir']);

    // ─── 2. ENDPOINT YANG MEMERLUKAN AUTENTIKASI ──────────────────────────────
    Route::middleware(['auth:api,sanctum', 'user-active', 'throttle:60,1'])->group(function () {
        // Laporan Kekeringan
        Route::get('laporan-kekeringan', [LaporanKekeringanController::class, 'daftarLaporan']);
        Route::get('laporan-kekeringan/{id}', [LaporanKekeringanController::class, 'detailLaporan']);
        Route::post('laporan-kekeringan/{id}/feedback', [LaporanKekeringanController::class, 'berikanFeedback']);
        Route::post('laporan-kekeringan/{id}/tugaskan', [LaporanKekeringanController::class, 'tugaskanPetugas']);

        // Survei Lapangan Kekeringan
        Route::post('survei-lapangan', [SurveiLapanganController::class, 'simpanSurvei']);
        Route::get('survei-lapangan', [SurveiLapanganController::class, 'daftarSurvei']);
        Route::get('survei-lapangan/{id}', [SurveiLapanganController::class, 'detailSurvei']);

        // Permohonan Droping Air Bersih
        Route::post('laporan-droping-air', [LaporanDropingAirController::class, 'buatPermohonan']);
        Route::get('laporan-droping-air', [LaporanDropingAirController::class, 'daftarPermohonan']);
        Route::get('laporan-droping-air/rekap-volume', [LaporanDropingAirController::class, 'rekapVolume']);
        Route::get('laporan-droping-air/{id}', [LaporanDropingAirController::class, 'detailPermohonan']);
        Route::post('laporan-droping-air/{id}/feedback', [LaporanDropingAirController::class, 'berikanFeedback']);
        Route::post('laporan-droping-air/{id}/tugaskan', [LaporanDropingAirController::class, 'tugaskanPetugas']);
        Route::post('laporan-droping-air/{id}/survei', [LaporanDropingAirController::class, 'simpanSurvei']);

        // Permohonan & Survei Geolistrik
        Route::post('laporan-geolistrik', [LaporanGeolistrikController::class, 'buatPermohonan']);
        Route::get('laporan-geolistrik', [LaporanGeolistrikController::class, 'daftarPermohonan']);
        Route::get('laporan-geolistrik/{id}', [LaporanGeolistrikController::class, 'detailPermohonan']);
        Route::post('laporan-geolistrik/{id}/feedback', [LaporanGeolistrikController::class, 'berikanFeedback']);
        Route::post('laporan-geolistrik/{id}/tugaskan', [LaporanGeolistrikController::class, 'tugaskanPetugas']);
        Route::post('laporan-geolistrik/{id}/survei', [LaporanGeolistrikController::class, 'simpanSurvei']);

        // Riwayat Penugasan Tim Petugas
        Route::get('riwayat-penugasan', [RiwayatPenugasanController::class, 'daftarSemua']);
        Route::put('riwayat-penugasan/{id}', [RiwayatPenugasanController::class, 'perbaruiCatatan']);
        Route::delete('riwayat-penugasan/{id}', [RiwayatPenugasanController::class, 'hapusRiwayat']);
        Route::get('laporan-kekeringan/{id}/riwayat-penugasan', [RiwayatPenugasanController::class, 'perLaporanKekeringan']);
        Route::get('laporan-droping-air/{id}/riwayat-penugasan', [RiwayatPenugasanController::class, 'perLaporanDropingAir']);
        Route::get('laporan-geolistrik/{id}/riwayat-penugasan', [RiwayatPenugasanController::class, 'perLaporanGeolistrik']);
    });
});
