<?php

use App\Http\Controllers\API\Admin\InstansiController;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

Route::middleware('auth:sanctum')->group(function () {
    Route::middleware('role:admin,petugas')->prefix('ops')->group(function () {
        Route::get('/instansi', [InstansiController::class, 'index']);
        Route::get('/instansi/{id}', [InstansiController::class, 'show'])->whereNumber('id');
    });
    Route::middleware('role:admin')->prefix('admin')->group(function () {
        Route::post('/instansi', [InstansiController::class, 'store']);
        Route::match(['put', 'patch'], '/instansi/{id}', [InstansiController::class, 'update'])->whereNumber('id');
        Route::delete('/instansi/{id}', [InstansiController::class, 'destroy'])->whereNumber('id');
    });
});
