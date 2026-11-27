<?php

use App\Http\Controllers\AdminController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\EnquiryController;
use App\Http\Controllers\WhatsAppMessageController;
use App\Http\Controllers\WhatsAppWebhookController;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return view('booking-index');
});

Route::get('/banquet-hall', function () {
    return view('banquet-hall');
})->name('banquet-hall');

Route::get('/rooms', [EnquiryController::class, 'rooms'])->name('rooms');

Route::get('/decoration', function () {
    return view('decoration');
})->name('decoration');

Route::get('/catering', function () {
    return view('catering');
})->name('catering');

Route::get('/combined-enquiry', function () {
    return view('combined-enquiry');
})->name('combined-enquiry');

Route::post('/enquiries', [EnquiryController::class, 'store'])->name('enquiries.store');
Route::get('/webhooks/whatsapp', [WhatsAppWebhookController::class, 'verify']);
Route::post('/webhooks/whatsapp', [WhatsAppWebhookController::class, 'receive']);
Route::get('/banquet-hall/availability', [EnquiryController::class, 'banquetAvailability'])->name('banquet.availability');
Route::get('/rooms/availability', [EnquiryController::class, 'roomAvailability'])->name('rooms.availability');

Route::middleware('guest')->group(function () {
    Route::get('/login', [AuthController::class, 'showLogin'])->name('login');
    Route::post('/login', [AuthController::class, 'login'])->name('login.store');
    Route::get('/register', [AuthController::class, 'showRegister'])->name('register');
    Route::post('/register', [AuthController::class, 'register'])->name('register.store');
});

Route::post('/logout', [AuthController::class, 'logout'])->middleware('auth')->name('logout');

Route::middleware('auth')->group(function () {
    Route::get('/admin/whatsapp', [WhatsAppMessageController::class, 'index'])->name('admin.whatsapp.index');
    Route::post('/admin/whatsapp/{message}/retry', [WhatsAppMessageController::class, 'retry'])->name('admin.whatsapp.retry');
    Route::get('/admin', [AdminController::class, 'index'])->name('admin.dashboard');
    Route::patch('/admin/enquiries/{enquiry}', [AdminController::class, 'updateEnquiry'])->name('admin.enquiries.update');
    Route::post('/admin/enquiries/{enquiry}/bookings', [AdminController::class, 'storeBooking'])->name('admin.bookings.store');
    Route::post('/admin/bookings', [AdminController::class, 'storeManualBooking'])->name('admin.bookings.manual-store');
    Route::patch('/admin/bookings/{booking}', [AdminController::class, 'updateBooking'])->name('admin.bookings.update');
    Route::post('/admin/room-tariffs', [AdminController::class, 'storeRoomTariff'])->name('admin.room-tariffs.store');
});
