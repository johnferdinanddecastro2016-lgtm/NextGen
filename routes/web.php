<?php

use App\Http\Controllers\AuthController;
use App\Http\Controllers\BookingController;
use App\Http\Controllers\CustomerController;
use App\Http\Controllers\CustomerNotificationController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\GuestController;
use App\Http\Controllers\PasswordController;
use App\Http\Controllers\PaymentController;
use App\Http\Controllers\PaymentSettingsController;
use App\Http\Controllers\PayMongoWebhookController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\ResortSettingsController;
use App\Http\Controllers\ResourceController;
use App\Http\Controllers\UserController;
use Illuminate\Support\Facades\Route;

require __DIR__.'/resort.php';

Route::post('/webhooks/paymongo', PayMongoWebhookController::class)->middleware('throttle:120,1')->name('webhooks.paymongo');

Route::view('/forgot-password', 'auth.password')->middleware('guest')->name('password.request');
Route::post('/forgot-password', [PasswordController::class, 'send'])->middleware(['guest', 'throttle:5,1'])->name('password.email');
Route::get('/reset-password/{token}', fn (string $token) => view('auth.password', compact('token')))->middleware('guest')->name('password.reset');
Route::post('/reset-password', [PasswordController::class, 'reset'])->middleware(['guest', 'throttle:5,1'])->name('password.update');

Route::middleware('guest')->group(function () {
    Route::get('/', [AuthController::class, 'showLogin'])->name('login');
    Route::get('/login', [AuthController::class, 'showLogin']);
    Route::view('/sign-up', 'auth.register')->name('register');
    Route::post('/sign-up', [AuthController::class, 'register'])->middleware('throttle:6,1')->name('register.submit');
    Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:6,1')->name('login.submit');
    Route::get('/login/otp', [AuthController::class, 'showOtp'])->name('login.otp');
    Route::post('/login/otp', [AuthController::class, 'verifyOtp'])->middleware('throttle:10,1')->name('login.otp.verify');
    Route::post('/login/otp/resend', [AuthController::class, 'resendOtp'])->middleware('throttle:6,1')->name('login.otp.resend');
});

Route::redirect('/customer', '/book-now')->name('customer.search');
Route::get('/reservation', [CustomerController::class, 'reservation'])->name('customer.reservation');
Route::post('/reservation/lookup', [CustomerController::class, 'lookup'])->middleware('throttle:10,1')->name('customer.reservation.lookup');
Route::post('/reservation/change', [CustomerController::class, 'change'])->middleware('throttle:10,1')->name('customer.reservation.change');
Route::get('/customer/{resource}', [CustomerController::class, 'show'])->name('customer.resource');

Route::middleware('auth')->group(function () {
    Route::middleware('role:owner')->group(function () {
        Route::get('/account-settings', [ProfileController::class, 'edit'])->name('account.edit');
        Route::put('/account-settings/email', [ProfileController::class, 'updateEmail'])->middleware('throttle:6,1')->name('account.email');
        Route::put('/account-settings/password', [ProfileController::class, 'updatePassword'])->middleware('throttle:6,1')->name('account.password');
    });
    Route::get('/home', [ResourceController::class, 'index'])->name('home');
    Route::get('/settings/resort', [ResortSettingsController::class, 'edit'])->middleware('role:owner')->name('settings.resort');
    Route::put('/settings/resort', [ResortSettingsController::class, 'update'])->middleware('role:owner')->name('settings.resort.update');
    Route::middleware('role:user')->group(function () {
        Route::get('/book-now', [CustomerController::class, 'book'])->name('customer.book');
        Route::post('/book-now', [CustomerController::class, 'requestBooking'])->middleware('throttle:10,1')->name('customer.book.store');
        Route::get('/my-profile', [ProfileController::class, 'edit'])->name('profile.edit');
        Route::put('/my-profile', [ProfileController::class, 'update'])->name('profile.update');
        Route::put('/profile/password', [ProfileController::class, 'updatePassword'])->name('profile.password');
        Route::match(['POST', 'PUT'], '/profile/photo', [ProfileController::class, 'updatePhoto'])->name('profile.photo.update');
        Route::get('/profile/photo', [ProfileController::class, 'photo'])->name('profile.photo');
        Route::get('/my-notifications', [CustomerNotificationController::class, 'index'])->name('customer.notifications');
        Route::patch('/my-notifications/{notification}/read', [CustomerNotificationController::class, 'read'])->name('customer.notifications.read');
    });
    Route::middleware('role:owner,manager,staff')->group(function () {
        Route::get('/guests', [GuestController::class, 'index'])->name('guests.index');
        Route::post('/guests', [GuestController::class, 'store'])->name('guests.store');
        Route::get('/guests/{customer}/edit', [GuestController::class, 'edit'])->name('guests.edit');
        Route::put('/guests/{customer}', [GuestController::class, 'update'])->name('guests.update');
        Route::get('/payments/unread-count', [PaymentController::class, 'unreadCount'])->name('payments.unread-count');
    });
    Route::post('/payments/{payment}/refund', [PaymentController::class, 'refund'])->middleware('role:owner')->name('payments.refund');
    Route::put('/settings/bank', [PaymentSettingsController::class, 'updateBank'])->middleware('role:owner')->name('settings.bank.update');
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
    Route::get('/bookings/create', [BookingController::class, 'create'])->middleware('role:owner,manager,staff')->name('bookings.create');
    Route::post('/bookings', [BookingController::class, 'store'])->middleware('role:owner,manager,staff')->name('bookings.store');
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
