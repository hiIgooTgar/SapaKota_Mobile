<?php

use App\Http\Controllers\API\AuthController;

use App\Http\Controllers\API\Admin\UserController;
use App\Http\Controllers\API\Admin\InstansiController;
use App\Http\Controllers\API\Admin\KategoriLaporanController;
use App\Http\Controllers\API\Admin\LaporanController;
use App\Http\Controllers\API\Admin\LampiranLaporanController;
use App\Http\Controllers\API\Admin\StatusLogController;
use App\Http\Controllers\API\Admin\LampiranStatusLogController;
use App\Http\Controllers\API\Admin\NotifikasiController;
use App\Http\Controllers\API\Admin\PengumumanController;
use App\Http\Controllers\API\Admin\PenugasanLaporanController;
use App\Http\Controllers\API\Admin\DukunganController;

use App\Http\Controllers\API\Main\ProfileController;
use App\Http\Controllers\API\Main\WilayahController;

use App\Http\Controllers\API\Warga\InstansiController as WargaInstansiController;
use App\Http\Controllers\API\Warga\KategoriLaporanController as WargaKategoriLaporanController;
use App\Http\Controllers\API\Warga\LaporanController as WargaLaporanController;
use App\Http\Controllers\API\Warga\LampiranLaporanController as WargaLampiranLaporanController;
use App\Http\Controllers\API\Warga\PenugasanLaporanController as WargaPenugasanLaporanController;
use App\Http\Controllers\API\Warga\NotifikasiController as WargaNotifikasiController;
use App\Http\Controllers\API\Warga\PengumumanController as WargaPengumumanController;
use App\Http\Controllers\API\Warga\StatusLogController as WargaStatusLogController;
use App\Http\Controllers\API\Warga\LampiranStatusLogController as WargaLampiranStatusLogController;
use App\Http\Controllers\API\Warga\DukunganController as WargaDukunganController;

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

Route::middleware(['auth:sanctum', 'throttle:60,1'])
    ->prefix('wilayah')
    ->group(function () {
        Route::get('/provinces', [WilayahController::class, 'provinces']);
        Route::get('/regencies/{provinceCode}', [WilayahController::class, 'regencies'])
            ->where('provinceCode', '[A-Za-z0-9._-]+');
        Route::get('/districts/{regencyCode}', [WilayahController::class, 'districts'])
            ->where('regencyCode', '[A-Za-z0-9._-]+');
        Route::get('/villages/{districtCode}', [WilayahController::class, 'villages'])
            ->where('districtCode', '[A-Za-z0-9._-]+');

        Route::post('/resolve', [WilayahController::class, 'resolve']);
    });

Route::middleware('auth:sanctum')->group(function () {
    Route::prefix('auth')->group(function () {
        Route::get('/me', [AuthController::class, 'me']);
        Route::post('/logout', [AuthController::class, 'logout']);
        Route::post('/logout-all', [AuthController::class, 'logoutAll']);
    });

    Route::prefix('profile')->group(function () {
        Route::get('/', [ProfileController::class, 'show']);
        Route::match(['put', 'patch', 'post'], '/', [ProfileController::class, 'update']);
        Route::match(['put', 'patch'], '/password', [ProfileController::class, 'updatePassword']);
        Route::match(['put', 'patch'], '/fcm-token', [ProfileController::class, 'updateFcmToken']);
    });

    Route::middleware('role:admin,petugas')->prefix('ops')->group(function () {
        Route::get('/instansi', [InstansiController::class, 'index']);
        Route::get('/instansi/{id}', [InstansiController::class, 'show'])->whereNumber('id');

        Route::get('/kategori-laporan', [KategoriLaporanController::class, 'index']);
        Route::get('/kategori-laporan/{id}', [KategoriLaporanController::class, 'show'])->whereNumber('id');

        Route::get('/reports', [LaporanController::class, 'index']);
        Route::get('/reports/{id}', [LaporanController::class, 'show'])->whereNumber('id');
        Route::match(['put', 'patch'], '/reports/{id}', [LaporanController::class, 'update'])->whereNumber('id');

        Route::get('/lampiran-laporan', [LampiranLaporanController::class, 'index']);
        Route::get('/lampiran-laporan/{id}', [LampiranLaporanController::class, 'show'])->whereNumber('id');
        Route::post('/lampiran-laporan', [LampiranLaporanController::class, 'store']);
        Route::match(['put', 'patch'], '/lampiran-laporan/{id}', [LampiranLaporanController::class, 'update'])->whereNumber('id');

        Route::get('/penugasan-laporan', [PenugasanLaporanController::class, 'index']);
        Route::get('/penugasan-laporan/{id}', [PenugasanLaporanController::class, 'show'])->whereNumber('id');
        Route::match(['put', 'patch'], '/penugasan-laporan/{id}', [PenugasanLaporanController::class, 'update'])->whereNumber('id');

        Route::get('/status-log', [StatusLogController::class, 'index']);
        Route::post('/status-log', [StatusLogController::class, 'store']);
        Route::get('/status-log/{id}', [StatusLogController::class, 'show'])->whereNumber('id');
        Route::match(['put', 'patch'], '/status-log/{id}', [StatusLogController::class, 'update'])->whereNumber('id');

        Route::get('/lampiran-status-log', [LampiranStatusLogController::class, 'index']);
        Route::post('/lampiran-status-log', [LampiranStatusLogController::class, 'store']);
        Route::get('/lampiran-status-log/{id}', [LampiranStatusLogController::class, 'show'])->whereNumber('id');

        Route::get('/dukungan', [DukunganController::class, 'index']);
        Route::get('/dukungan/{id}', [DukunganController::class, 'show'])->whereNumber('id');

        Route::get('/notifikasi', [NotifikasiController::class, 'index']);
        Route::get('/notifikasi/{id}', [NotifikasiController::class, 'show'])->whereNumber('id');
        Route::match(['put', 'patch'], '/notifikasi/{id}', [NotifikasiController::class, 'update'])->whereNumber('id');

        Route::get('/pengumuman', [PengumumanController::class, 'index']);
        Route::get('/pengumuman/{id}', [PengumumanController::class, 'show'])->whereNumber('id');
    });

    Route::middleware('role:admin')->prefix('admin')->group(function () {
        Route::post('/instansi', [InstansiController::class, 'store']);
        Route::match(['put', 'patch'], '/instansi/{id}', [InstansiController::class, 'update'])->whereNumber('id');
        Route::delete('/instansi/{id}', [InstansiController::class, 'destroy'])->whereNumber('id');

        Route::post('/kategori-laporan', [KategoriLaporanController::class, 'store']);
        Route::match(['put', 'patch'], '/kategori-laporan/{id}', [KategoriLaporanController::class, 'update'])->whereNumber('id');
        Route::delete('/kategori-laporan/{id}', [KategoriLaporanController::class, 'destroy'])->whereNumber('id');

        Route::get('/users', [UserController::class, 'index']);
        Route::post('/users', [UserController::class, 'store']);
        Route::get('/users/{id}', [UserController::class, 'show'])->whereNumber('id');
        Route::match(['put', 'patch'], '/users/{id}', [UserController::class, 'update'])->whereNumber('id');
        Route::delete('/users/{id}', [UserController::class, 'destroy'])->whereNumber('id');

        Route::post('/reports', [LaporanController::class, 'store']);
        Route::delete('/reports/{id}', [LaporanController::class, 'destroy'])->whereNumber('id');

        Route::delete('/lampiran-laporan/{id}', [LampiranLaporanController::class, 'destroy'])->whereNumber('id');

        Route::post('/penugasan-laporan', [PenugasanLaporanController::class, 'store']);
        Route::delete('/penugasan-laporan/{id}', [PenugasanLaporanController::class, 'destroy'])->whereNumber('id');

        Route::match(['put', 'patch'], '/lampiran-status-log/{id}', [LampiranStatusLogController::class, 'update'])->whereNumber('id');
        Route::delete('/lampiran-status-log/{id}', [LampiranStatusLogController::class, 'destroy'])->whereNumber('id');

        Route::post('/dukungan', [DukunganController::class, 'store']);
        Route::delete('/dukungan/{id}', [DukunganController::class, 'destroy'])->whereNumber('id');

        Route::post('/notifikasi', [NotifikasiController::class, 'store']);
        Route::delete('/notifikasi/{id}', [NotifikasiController::class, 'destroy'])->whereNumber('id');

        Route::post('/pengumuman', [PengumumanController::class, 'store']);
        Route::match(['put', 'patch'], '/pengumuman/{id}', [PengumumanController::class, 'update'])->whereNumber('id');
        Route::delete('/pengumuman/{id}', [PengumumanController::class, 'destroy'])->whereNumber('id');
    });

    Route::middleware('role:warga')->prefix('warga')->group(function () {
        Route::get('/instansi', [WargaInstansiController::class, 'index']);
        Route::get('/instansi/{id}', [WargaInstansiController::class, 'show'])->whereNumber('id');

        Route::get('/pengumuman', [WargaPengumumanController::class, 'index']);
        Route::get('/pengumuman/{id}', [WargaPengumumanController::class, 'show'])->whereNumber('id');

        Route::get('/kategori-laporan', [WargaKategoriLaporanController::class, 'index']);
        Route::get('/kategori-laporan/{id}', [WargaKategoriLaporanController::class, 'show'])->whereNumber('id');

        Route::get('/reports', [WargaLaporanController::class, 'index']);
        Route::get('/reports/{id}', [WargaLaporanController::class, 'show'])->whereNumber('id');
        Route::post('/reports', [WargaLaporanController::class, 'store']);
        Route::match(['put', 'patch'], '/reports/{id}', [WargaLaporanController::class, 'update'])->whereNumber('id');
        Route::delete('/reports/{id}', [WargaLaporanController::class, 'destroy'])->whereNumber('id');

        Route::get('/lampiran-laporan', [WargaLampiranLaporanController::class, 'index']);
        Route::get('/lampiran-laporan/{id}', [WargaLampiranLaporanController::class, 'show'])->whereNumber('id');
        Route::post('/lampiran-laporan', [WargaLampiranLaporanController::class, 'store']);
        Route::match(['put', 'patch'], '/lampiran-laporan/{id}', [WargaLampiranLaporanController::class, 'update'])->whereNumber('id');
        Route::delete('/lampiran-laporan/{id}', [WargaLampiranLaporanController::class, 'destroy'])->whereNumber('id');

        Route::get('/penugasan-laporan', [WargaPenugasanLaporanController::class, 'index']);
        Route::get('/penugasan-laporan/{id}', [WargaPenugasanLaporanController::class, 'show'])->whereNumber('id');

        Route::get('/status-log', [WargaStatusLogController::class, 'index']);
        Route::get('/status-log/{id}', [WargaStatusLogController::class, 'show'])->whereNumber('id');

        Route::get('/lampiran-status-log', [WargaLampiranStatusLogController::class, 'index']);
        Route::get('/lampiran-status-log/{id}', [WargaLampiranStatusLogController::class, 'show'])->whereNumber('id');

        Route::get('/dukungan', [WargaDukunganController::class, 'index']);
        Route::get('/dukungan/{id}', [WargaDukunganController::class, 'show'])->whereNumber('id');
        Route::post('/dukungan', [WargaDukunganController::class, 'store']);
        Route::delete('/dukungan/{id}', [WargaDukunganController::class, 'destroy'])->whereNumber('id');

        Route::get('/notifikasi', [WargaNotifikasiController::class, 'index']);
        Route::patch('/notifikasi/read-all', [WargaNotifikasiController::class, 'markAllAsRead']);
        Route::get('/notifikasi/{id}', [WargaNotifikasiController::class, 'show'])->whereNumber('id');
        Route::match(['put', 'patch'], '/notifikasi/{id}', [WargaNotifikasiController::class, 'update'])->whereNumber('id');
        Route::delete('/notifikasi/{id}', [WargaNotifikasiController::class, 'destroy'])->whereNumber('id');
    });

    Route::fallback(function () {
        return response()->json([
            'success' => false,
            'error_code' => 'URL_NOT_FOUND',
            'message' => 'Alamat tautan (URL) atau titik akhir API yang diminta tidak ditemukan.',
        ], Response::HTTP_NOT_FOUND);
    });
});
