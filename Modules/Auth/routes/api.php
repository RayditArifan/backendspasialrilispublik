<?php

use Illuminate\Support\Facades\Route;
use Modules\Auth\Http\Controllers\AuthController;
use Modules\Auth\Http\Controllers\LogAktivitasController;
use Modules\Auth\Http\Controllers\ProfileController;
use Modules\Auth\Http\Controllers\UserManagementController;

Route::prefix('v1')->group(function () {
    // Registrasi & Login
    Route::middleware('throttle:register')->post('register', [AuthController::class, 'daftar']);
    Route::middleware('throttle:login')->post('login', [AuthController::class, 'masuk']);

    // Password Reset
    Route::middleware('throttle:forgot-password')->post('password/forgot', [AuthController::class, 'lupaPassword']);
    Route::middleware('throttle:reset-password')->post('password/reset', [AuthController::class, 'aturUlangPassword']);

    // Endpoint Terautentikasi (Profil & Sesi)
    Route::middleware(['auth:api,sanctum', 'user-active', 'throttle:60,1'])->group(function () {
        Route::get('me', [AuthController::class, 'profilSaya']);
        Route::post('logout', [AuthController::class, 'keluar']);
        Route::get('profile', [ProfileController::class, 'lihatProfil']);
        Route::put('profile', [ProfileController::class, 'perbaruiProfil']);
    });

    // Alias Kompatibilitas Endpoint Frontend
    Route::middleware('throttle:register')->post('auth/register', [AuthController::class, 'daftar']);
    Route::middleware('throttle:login')->post('auth/login', [AuthController::class, 'masuk']);
    Route::middleware(['auth:api,sanctum', 'user-active', 'throttle:60,1'])->group(function () {
        Route::get('auth/me', [AuthController::class, 'profilSaya']);
        Route::post('auth/logout', [AuthController::class, 'keluar']);
    });

    // Manajemen Pengguna & Log Audit (Bisa diakses oleh Admin BPBD dan Super Admin)
    Route::middleware(['auth:api,sanctum', 'user-active', 'admin-access', 'throttle:60,1'])->prefix('admin')->group(function () {
        Route::get('users', [UserManagementController::class, 'daftarPengguna']);
        Route::post('users', [UserManagementController::class, 'tambahPengguna']);
        Route::get('users/{user}', [UserManagementController::class, 'detailPengguna']);
        Route::put('users/{user}', [UserManagementController::class, 'perbaruiPengguna']);
        Route::delete('users/{user}', [UserManagementController::class, 'hapusPengguna']);

        // Alias tunggal untuk toleransi typo (admin/user)
        Route::get('user', [UserManagementController::class, 'daftarPengguna']);
        Route::post('user', [UserManagementController::class, 'tambahPengguna']);
        Route::get('user/{user}', [UserManagementController::class, 'detailPengguna']);
        Route::put('user/{user}', [UserManagementController::class, 'perbaruiPengguna']);
        Route::delete('user/{user}', [UserManagementController::class, 'hapusPengguna']);

        // Log Aktivitas Audit Keamanan
        Route::get('log-aktivitas', [LogAktivitasController::class, 'daftarLog']);
    });
});
