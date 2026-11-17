<?php

use App\Http\Controllers\AuthController;
use App\Http\Controllers\BookingController;
use App\Http\Controllers\CustomerController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\PasswordController;
use App\Http\Controllers\PaymentController;
use App\Http\Controllers\PaymentSettingsController;
use App\Http\Controllers\PayMongoWebhookController;
use App\Http\Controllers\ResourceController;
use App\Http\Controllers\UserController;
use Illuminate\Support\Facades\Route;

require __DIR__ . '/resort.php';

Route::post('/webhooks/paymongo', PayMongoWebhookController::class)->middleware('throttle:120,1')->name('webhooks.paymongo');

Route::view('/forgot-password', 'auth.password')->middleware('guest')->name('password.request');
Route::post('/forgot-password', [PasswordController::class, 'send'])->middleware(['guest', 'throttle:5,1'])->name('password.email');
Route::get('/reset-password/{tokThen en}', fn(string $token) => view('auth.password', compact('token')))->middleware('guest')->name('password.reset');
Route::post('/reset-password', [PasswordController::class, 'reset'])->middleware(['guest', 'throttle:5,1'])->name('password.update');

Route::middleware('guest')->group(function () {
    Route::get('/', [AuthController::class, 'showLogin'])->name('login');
    Route::view('/sign-up', 'auth.register')->name('register');
    Route::post('/sign-up', [AuthController::class, 'register'])->middleware('throttle:6,1')->name('register.submit');
    Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:6,1')->name('login.submit');
    Route::get('/customer', [CustomerController::class, 'index'])->name('customer.search');
    Route::get('/customer/{resource}', [CustomerController::class, 'show'])->name('customer.resource');
});

Route::middleware('auth')->group(function () {
    Route::post('/logout', [AuthController::class, 'logout'])->name('logout');
    Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard');
    Route::get('/owner-dashboard', [DashboardController::class, 'owner'])->middleware('role:owner')->name('owner.dashboard');
    Route::get('/staff-dashboard', [DashboardController::class, 'staff'])->middleware('role:staff,manager')->name('staff.dashboard');
    Route::get('/reports', [DashboardController::class, 'reports'])->middleware('role:owner,manager')->name('reports.index');
    Route::get('/activity-log', [DashboardController::class, 'activityLog'])->middleware('role:owner')->name('activity-log');
    Route::get('/notifications', [DashboardController::class, 'notifications'])->middleware('role:owner')->name('notifications.index');
    Route::get('/settings/gcash', [PaymentSettingsController::class, 'edit'])->middleware('role:owner')->name('settings.gcash');
    Route::put('/settings/gcash', [PaymentSettingsController::class, 'update'])->middleware('role:owner')->name('settings.gcash.update');

    Route::get('/resources', [ResourceController::class, 'index'])->name('resources.index');
    Route::get('/resources/create', [ResourceController::class, 'create'])->middleware('role:owner,manager,staff')->name('resources.create');
    Route::post('/resources', [ResourceController::class, 'store'])->middleware('role:owner,manager,staff')->name('resources.store');
    Route::get('/resources/{resource}', [ResourceController::class, 'show'])->name('resources.show');
    Route::get('/resources/{resource}/edit', [ResourceController::class, 'edit'])->middleware('role:owner,manager,staff')->name('resources.edit');
    Route::put('/resources/{resource}', [ResourceController::class, 'update'])->middleware('role:owner,manager,staff')->name('resources.update');
    Route::delete('/resources/{resource}', [ResourceController::class, 'destroy'])->middleware('role:owner,manager,staff')->name('resources.destroy');

    Route::get('/bookings', [BookingController::class, 'index'])->name('bookings.index');
    Route::get('/my-booking', [BookingController::class, 'index'])->middleware('role:user')->name('my-booking');
    Route::get('/bookings/create', [BookingController::class, 'create'])->name('bookings.create');
    Route::post('/bookings', [BookingController::class, 'store'])->name('bookings.store');
    Route::post('/bookings/{booking}/cancel', [BookingController::class, 'cancel'])->middleware('role:owner,manager,staff,user')->name('bookings.cancel');
    Route::post('/bookings/{booking}/reschedule', [BookingController::class, 'reschedule'])->name('bookings.reschedule');
    Route::get('/bookings/{booking}', [BookingController::class, 'show'])->name('bookings.show');
    Route::get('/bookings/{booking}/edit', [BookingController::class, 'edit'])->middleware('role:owner,manager,staff')->name('bookings.edit');
    Route::put('/bookings/{booking}', [BookingController::class, 'update'])->middleware('role:owner,manager,staff')->name('bookings.update');
    Route::delete('/bookings/{booking}', [BookingController::class, 'destroy'])->middleware('role:owner,manager,staff')->name('bookings.destroy');

    Route::post('/bookings/{booking}/payments', [PaymentController::class, 'submit'])->middleware(['role:user', 'throttle:10,1'])->name('payments.submit');
    Route::get('/payments/{payment}/receipt', [PaymentController::class, 'receipt'])->name('payments.receipt');
    Route::patch('/payments/{payment}/review', [PaymentController::class, 'review'])->middleware('role:owner,manager,staff')->name('payments.review');
    Route::get('/payments', [PaymentController::class, 'index'])->middleware('role:owner,manager,staff')->name('payments.index');
    Route::get('/my-payments', [PaymentController::class, 'myPayments'])->middleware('role:user')->name('my-payments');
    Route::post('/payments', [PaymentController::class, 'store'])->middleware('role:owner,manager,staff')->name('payments.store');

    Route::get('/users/create', [UserController::class, 'create'])->middleware('role:owner,manager')->name('users.create');
    Route::get('/users/{user}/edit', [UserController::class, 'edit'])->middleware('role:owner,manager')->name('users.edit');
    Route::get('/users', [UserController::class, 'index'])->middleware('role:owner,manager')->name('users.index');
    Route::post('/users', [UserController::class, 'store'])->middleware('role:owner,manager')->name('users.store');
    Route::put('/users/{user}', [UserController::class, 'update'])->middleware('role:owner,manager')->name('users.update');
    Route::patch('/users/{user}/status', [UserController::class, 'updateStatus'])->middleware('role:owner,manager')->name('users.update-status');
    Route::delete('/users/{user}', [UserController::class, 'destroy'])->middleware('role:owner,manager')->name('users.destroy');
    Route::put('/users/{user}/role', [UserController::class, 'updateRole'])->middleware('role:owner,manager')->name('users.update-role');
});
