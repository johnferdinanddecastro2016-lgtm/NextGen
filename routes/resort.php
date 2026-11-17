<?php

use App\Http\Controllers\PublicBookingController;
use App\Http\Controllers\ResortApiController;
use Illuminate\Support\Facades\Route;

Route::redirect('/manage', '/dashboard')->middleware(['auth', 'role:owner,manager,staff'])->name('manage');
Route::prefix('api/v1')->group(function (): void {
    Route::get('session', [ResortApiController::class, 'session']);
    Route::post('login', [ResortApiController::class, 'login'])->middleware('throttle:6,1');
    Route::post('logout', [ResortApiController::class, 'logout'])->middleware('auth');
    Route::get('resources', [ResortApiController::class, 'resources']);
    Route::post('reservations', [ResortApiController::class, 'storeBooking'])->middleware(['auth', 'role:owner,manager,staff', 'throttle:10,1']);
    Route::post('lookup', [PublicBookingController::class, 'lookup'])->middleware('throttle:10,1');
    Route::post('reservation-change', [PublicBookingController::class, 'change'])->middleware('throttle:10,1');
    Route::middleware(['auth', 'role:owner,manager,staff'])->group(function (): void {
        Route::get('dashboard', [ResortApiController::class, 'dashboard']);
        Route::get('customers', [ResortApiController::class, 'customers']);
        Route::post('customers', [ResortApiController::class, 'saveCustomer']);
        Route::put('customers/{customer}', [ResortApiController::class, 'saveCustomer']);
        Route::get('bookings', [ResortApiController::class, 'bookings']);
        Route::get('bookings/{booking}', [ResortApiController::class, 'booking']);
        Route::post('bookings', [ResortApiController::class, 'storeBooking']);
        Route::patch('bookings/{booking}', [ResortApiController::class, 'updateBooking']);
        Route::get('payments', [ResortApiController::class, 'payments']);
        Route::post('payments', [ResortApiController::class, 'storePayment']);
        Route::patch('payments/{payment}', [ResortApiController::class, 'reviewPayment']);
        Route::post('resources', [ResortApiController::class, 'saveResource']);
        Route::post('resources/{resource}', [ResortApiController::class, 'saveResource']);
        Route::delete('resources/{resource}', [ResortApiController::class, 'deleteResource']);
        Route::delete('resources/{resource}/images/{image}', [ResortApiController::class, 'deleteImage']);
        Route::get('reports', [ResortApiController::class, 'reports'])->middleware('role:owner,manager');
        Route::middleware('role:owner,manager')->group(function (): void {
            Route::get('users', [ResortApiController::class, 'users']);
            Route::post('users', [ResortApiController::class, 'saveUser']);
            Route::put('users/{user}', [ResortApiController::class, 'saveUser']);
        });
        Route::middleware('role:owner')->group(function (): void {
            Route::put('settings', [ResortApiController::class, 'settings']);
            Route::get('activity', [ResortApiController::class, 'activity']);
            Route::get('notifications', [ResortApiController::class, 'notifications']);
            Route::post('notifications/{delivery}/retry', [ResortApiController::class, 'retryNotification']);
            Route::post('notifications/{delivery}/refresh', [ResortApiController::class, 'refreshNotification']);
        });
    });
});
