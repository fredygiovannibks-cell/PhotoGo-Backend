<?php

use App\Http\Controllers\Api\AdminController;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\BookingController;
use App\Http\Controllers\Api\ChatController;
use App\Http\Controllers\Api\PackageController;
use App\Http\Controllers\Api\PaymentController;
use App\Http\Controllers\Api\PayoutController;
use App\Http\Controllers\Api\PhotoDeliveryController;
use App\Http\Controllers\Api\PhotographerController;
use App\Http\Controllers\Api\PortfolioController;
use App\Http\Controllers\Api\ReviewController;
use App\Http\Controllers\Api\ScheduleBlockController;
use Illuminate\Support\Facades\Route;

// 1. Autentikasi & webhook publik
Route::post('/register', [AuthController::class, 'register']);
Route::post('/login', [AuthController::class, 'login']);
Route::post('/payments/webhook', [PaymentController::class, 'webhook']);

// 2. Pencarian, detail, ketersediaan, & ulasan fotografer publik
Route::get('/photographers', [PhotographerController::class, 'index']);
Route::get('/photographers/{id}', [PhotographerController::class, 'show'])->whereNumber('id');
Route::get('/photographers/{id}/availability', [PhotographerController::class, 'availability'])->whereNumber('id');
Route::get('/photographers/{id}/reviews', [ReviewController::class, 'index'])->whereNumber('id');

// Endpoint terautentikasi Sanctum
Route::middleware('auth:sanctum')->group(function (): void {
    Route::get('/me', [AuthController::class, 'me']);
    Route::post('/logout', [AuthController::class, 'logout']);

    // 3. Manajemen portofolio, paket, jadwal, saldo, & pencairan dana (khusus role photographer)
    Route::middleware('role:photographer')->prefix('photographer')->group(function (): void {
        Route::get('/dashboard', [PhotographerController::class, 'dashboard']);
        Route::match(['put', 'patch'], '/bookings/{id}/status', [PhotographerController::class, 'updateBookingStatus'])
            ->whereNumber('id');
        Route::get('/profile', [PhotographerController::class, 'getProfile']);
        Route::match(['put', 'patch'], '/profile', [PhotographerController::class, 'updateProfile']);

        Route::get('/portfolios', [PortfolioController::class, 'index']);
        Route::post('/portfolios', [PortfolioController::class, 'store']);
        Route::delete('/portfolios/{id}', [PortfolioController::class, 'destroy'])->whereNumber('id');

        Route::get('/packages', [PackageController::class, 'index']);
        Route::post('/packages', [PackageController::class, 'store']);
        Route::match(['put', 'patch'], '/packages/{id}', [PackageController::class, 'update'])->whereNumber('id');
        Route::delete('/packages/{id}', [PackageController::class, 'destroy'])->whereNumber('id');

        Route::post('/schedule-blocks', [ScheduleBlockController::class, 'store']);

        Route::get('/balance', [PayoutController::class, 'balance']);
        Route::get('/payouts', [PayoutController::class, 'index']);
        Route::post('/payouts', [PayoutController::class, 'store']);
    });

    // 4. Pemesanan, pembayaran, pengiriman foto, & ulasan
    Route::middleware('role')->prefix('bookings')->group(function (): void {
        Route::post('/', [BookingController::class, 'store'])->middleware('role:client');
        Route::get('/', [BookingController::class, 'index']);
        Route::get('/{id}', [BookingController::class, 'show'])->whereNumber('id');
        Route::post('/{id}/cancel', [BookingController::class, 'cancel'])->whereNumber('id');

        // Pembayaran digital
        Route::post('/{booking}/pay', [PaymentController::class, 'pay'])->whereNumber('booking')->middleware('role:client');
        Route::get('/{booking}/payment-status', [PaymentController::class, 'status'])->whereNumber('booking');

        // Pengiriman foto & penyelesaian booking
        Route::post('/{booking}/start', [PhotoDeliveryController::class, 'start'])->whereNumber('booking')->middleware('role:photographer');
        Route::post('/{booking}/deliveries', [PhotoDeliveryController::class, 'store'])->whereNumber('booking')->middleware('role:photographer');
        Route::get('/{booking}/deliveries', [PhotoDeliveryController::class, 'index'])->whereNumber('booking');
        Route::post('/{booking}/complete', [PhotoDeliveryController::class, 'complete'])->whereNumber('booking')->middleware('role:client');

        // Ulasan & rating
        Route::post('/{booking}/reviews', [ReviewController::class, 'store'])->whereNumber('booking')->middleware('role:client');
    });

    // 5. Endpoint Admin (verifikasi fotografer & proses pencairan dana)
    Route::middleware('role:admin')->prefix('admin')->group(function (): void {
        Route::get('/photographers', [AdminController::class, 'photographers']);
        Route::post('/photographers/{photographerProfile}/verify', [AdminController::class, 'verifyPhotographer'])->whereNumber('photographerProfile');

        Route::get('/payouts', [AdminController::class, 'payouts']);
        Route::post('/payouts/{payout}/process', [AdminController::class, 'processPayout'])->whereNumber('payout');
    });

    // 6. Real-Time Chat
    Route::middleware('role')->prefix('conversations')->group(function (): void {
        Route::post('/', [ChatController::class, 'storeConversation']);
        Route::get('/', [ChatController::class, 'indexConversations']);
        Route::get('/{conversation}/messages', [ChatController::class, 'indexMessages'])->whereNumber('conversation');
        Route::post('/{conversation}/messages', [ChatController::class, 'storeMessage'])->whereNumber('conversation');
    });
});