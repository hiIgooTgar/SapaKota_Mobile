<?php

use App\Http\Controllers\API\Admin\InstansiController;
use App\Http\Controllers\API\Admin\KategoriLaporanController;

use App\Http\Controllers\API\Warga\InstansiController as WargaInstansiController;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::middleware('auth:sanctum')->group(function () {
    Route::middleware('role:admin,petugas')->prefix('ops')->group(function () {
        Route::get('/instansi', [InstansiController::class, 'index']);
        Route::get('/instansi/{id}', [InstansiController::class, 'show'])->whereNumber('id');

        Route::get('/kategori-laporan', [KategoriLaporanController::class, 'index']);
        Route::get('/kategori-laporan/{id}', [KategoriLaporanController::class, 'show'])->whereNumber('id');
    });

    Route::middleware('role:admin')->prefix('admin')->group(function () {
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
});
