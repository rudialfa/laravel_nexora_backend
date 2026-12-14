<?php

use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return view('welcome');
});

// Halaman tujuan tautan email: atur ulang kata sandi dan hasil verifikasi.
Route::view('/reset-password', 'auth.reset-password');
Route::get('/verifikasi-email/{id}/{hash}', \App\Http\Controllers\Web\EmailVerificationPageController::class)
    ->middleware(['signed', 'throttle:20,1'])
    ->name('verification.web');
