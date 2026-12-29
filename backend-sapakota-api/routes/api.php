<?php

use App\Http\Controllers\API\AuthController;
use App\Http\Controllers\API\ProfileController;

use App\Http\Controllers\API\Admin\InstansiController;
use App\Http\Controllers\API\Admin\KategoriLaporanController;
use App\Http\Controllers\API\Admin\UserController;

use App\Http\Controllers\API\Warga\InstansiController as WargaInstansiController;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::middleware('throttle:15,1')->prefix('auth')->group(function () {
    Route::post('/register', [AuthController::class, 'register']);
    Route::post('/verify-otp', [AuthController::class, 'verifyRegisterOtp']);
    Route::post('/resend-otp', [AuthController::class, 'resendOtp']);

    Route::post('/login', [AuthController::class, 'login']);
    Route::post('/firebase', [AuthController::class, 'firebaseSync']);

    Route::post('/forgot-password', [AuthController::class, 'forgotPassword']);
    Route::post('/verify-reset-otp', [AuthController::class, 'verifyResetOtp']);
    Route::post('/reset-password', [AuthController::class, 'resetPassword']);
});

Route::middleware('auth:sanctum')->group(function () {
    Route::prefix('auth')->group(function () {
        Route::get('/me', [AuthController::class, 'me']);
        Route::post('/logout', [AuthController::class, 'logout']);
        Route::post('/logout-all', [AuthController::class, 'logoutAll']);
    });

    Route::middleware('role:admin,petugas,warga')->group(function () {
        Route::get('/profile', [ProfileController::class, 'show']);
        Route::match(['put', 'patch'], '/profile', [ProfileController::class, 'update']);
    });

    Route::middleware('role:admin,petugas')->prefix('ops')->group(function () {
        Route::get('/instansi', [InstansiController::class, 'index']);
        Route::get('/instansi/{id}', [InstansiController::class, 'show'])->whereNumber('id');

        Route::get('/kategori-laporan', [KategoriLaporanController::class, 'index']);
        Route::get('/kategori-laporan/{id}', [KategoriLaporanController::class, 'show'])->whereNumber('id');
    });

    Route::middleware('role:admin')->prefix('admin')->group(function () {
        Route::get('/users', [UserController::class, 'index']);
        Route::get('/users/{id}', [UserController::class, 'show'])->whereNumber('id');
        Route::post('/users', [UserController::class, 'store']);
        Route::match(['put', 'patch'], '/users/{id}', [UserController::class, 'update'])->whereNumber('id');
        Route::delete('/users/{id}', [UserController::class, 'destroy'])->whereNumber('id');

        Route::post('/instansi', [InstansiController::class, 'store']);
        Route::match(['put', 'patch'], '/instansi/{id}', [InstansiController::class, 'update'])->whereNumber('id');
        Route::delete('/instansi/{id}', [InstansiController::class, 'destroy'])->whereNumber('id');

        Route::post('/kategori-laporan', [KategoriLaporanController::class, 'store']);
        Route::match(['put', 'patch'], '/kategori-laporan/{id}', [KategoriLaporanController::class, 'update'])->whereNumber('id');
        Route::delete('/kategori-laporan/{id}', [KategoriLaporanController::class, 'destroy'])->whereNumber('id');
    });

    Route::middleware('role:warga')->prefix('warga')->group(function () {
        Route::get('/instansi', [WargaInstansiController::class, 'index']);
        Route::get('/instansi/{id}', [WargaInstansiController::class, 'show'])->whereNumber('id');
    });

    Route::fallback(function () {
        return response()->json([
            'success' => false,
            'error_code' => 'URL_NOT_FOUND',
            'message' => 'Alamat tautan (URL) atau titik akhir API yang diminta tidak ditemukan.',
        ], Response::HTTP_NOT_FOUND);
    });
});
