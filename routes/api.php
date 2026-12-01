<?php

use App\Http\Controllers\Api\ClinicApiController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->middleware('throttle:60,1')->group(function () {
    Route::get('/health', [ClinicApiController::class, 'health'])->name('api.v1.health');
    Route::get('/queue-monitor', [ClinicApiController::class, 'queueMonitor'])->name('api.v1.queue_monitor');
    Route::get('/complaints', [ClinicApiController::class, 'complaints'])->name('api.v1.complaints');
    Route::get('/doctors', [ClinicApiController::class, 'doctors'])->name('api.v1.doctors');
    Route::get('/booking/slots', [ClinicApiController::class, 'bookedSlots'])->name('api.v1.booking.slots');

    Route::post('/auth/login', [ClinicApiController::class, 'login'])
        ->middleware('throttle:10,1')
        ->name('api.v1.auth.login');

    Route::post('/bookings', [ClinicApiController::class, 'storeBooking'])->name('api.v1.bookings.store');
    Route::get('/bookings/history', [ClinicApiController::class, 'bookingHistory'])->name('api.v1.bookings.history');
});
