<?php

use App\Http\Controllers\Web\SpaController;
use Illuminate\Support\Facades\Route;

// Web pelanggan (alamat utama), web admin (/admin) dan web seller (/seller): aplikasi satu halaman.
Route::get('/', [SpaController::class, 'pelanggan']);
Route::get('/admin/{halaman?}', [SpaController::class, 'admin'])->where('halaman', '[^.]*');
Route::get('/seller/{halaman?}', [SpaController::class, 'seller'])->where('halaman', '[^.]*');

// Halaman tujuan tautan email: atur ulang kata sandi dan hasil verifikasi.
Route::view('/reset-password', 'auth.reset-password');
Route::get('/verifikasi-email/{id}/{hash}', \App\Http\Controllers\Web\EmailVerificationPageController::class)
    ->middleware(['signed', 'throttle:20,1'])
    ->name('verification.web');

// Alamat lain yang bukan milik Laravel dianggap halaman web pelanggan (misalnya /produk/abc, /keranjang, /pesanan/123).
Route::fallback([SpaController::class, 'cadangan']);
