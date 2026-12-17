<?php

use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\PhotographerController;
use App\Http\Controllers\Api\PhotographerDashboardController;
use Illuminate\Support\Facades\Route;

Route::post('/register', [AuthController::class, 'register']);
Route::post('/login', [AuthController::class, 'login']);

// Endpoint daftar fotografer untuk halaman Beranda Klien & Detail Fotografer
Route::get('/photographers', [PhotographerController::class, 'index']);
Route::get('/photographers/{id}', [PhotographerController::class, 'show'])->whereNumber('id');

Route::prefix('photographer')->group(function () {
    Route::get('/dashboard', [PhotographerDashboardController::class, 'index']);
    Route::patch('/bookings/{id}/status', [PhotographerDashboardController::class, 'updateStatus']);

    // Profil fotografer
    Route::get('/profile', [PhotographerController::class, 'showProfile']);
    Route::match(['put', 'patch'], '/profile', [PhotographerController::class, 'updateProfile']);

    // Paket layanan
    Route::get('/packages', [PhotographerController::class, 'indexPackages']);
    Route::post('/packages', [PhotographerController::class, 'storePackage']);
    Route::match(['put', 'patch'], '/packages/{id}', [PhotographerController::class, 'updatePackage']);
    Route::delete('/packages/{id}', [PhotographerController::class, 'destroyPackage']);

    // Portofolio
    Route::get('/portfolios', [PhotographerController::class, 'indexPortfolios']);
    Route::post('/portfolios', [PhotographerController::class, 'storePortfolios']);
    Route::match(['put', 'patch'], '/portfolios/{id}', [PhotographerController::class, 'updatePortfolios']);
    Route::delete('/portfolios/{id}', [PhotographerController::class, 'destroyPortfolios']);
});