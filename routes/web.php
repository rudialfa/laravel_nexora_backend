<?php

use Illuminate\Support\Facades\Route;

// Alamat utama menampilkan web pelanggan (hasil build di public/belanja).
Route::get('/', function () {
    $berkas = public_path('belanja/index.html');
    if (! is_file($berkas)) {
        return view('welcome');
    }
    return response()->file($berkas, [
        'Content-Type'  => 'text/html; charset=UTF-8',
        'Cache-Control' => 'no-cache',
    ]);
});

// Halaman tujuan tautan email: atur ulang kata sandi dan hasil verifikasi.
Route::view('/reset-password', 'auth.reset-password');
Route::get('/verifikasi-email/{id}/{hash}', \App\Http\Controllers\Web\EmailVerificationPageController::class)
    ->middleware(['signed', 'throttle:20,1'])
    ->name('verification.web');
