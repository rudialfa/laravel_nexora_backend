<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Web pelanggan (alamat utama), web admin (/admin) dan web seller (/seller) adalah aplikasi satu halaman.
 * Alamat dalamnya, misalnya /produk/abc atau /admin/pembayaran, menampilkan index.html masing-masing;
 * berkas asli (js, css, gambar) tetap dilayani langsung oleh nginx.
 */
class SpaController extends Controller
{
    public function pelanggan(): mixed
    {
        return is_file(public_path('belanja/index.html')) ? $this->tampil('belanja') : view('welcome');
    }

    public function admin(): BinaryFileResponse
    {
        return $this->tampil('admin');
    }

    public function seller(): BinaryFileResponse
    {
        return $this->tampil('seller');
    }

    /** Alamat lain yang bukan milik Laravel dianggap halaman web pelanggan. */
    public function cadangan(Request $request): BinaryFileResponse
    {
        if ($request->is('api/*', 'storage/*', 'admin/*', 'seller/*', 'belanja/*', 'up')) {
            abort(404);
        }

        return $this->tampil('belanja');
    }

    private function tampil(string $folder): BinaryFileResponse
    {
        $berkas = public_path($folder . '/index.html');

        if (! is_file($berkas)) {
            abort(404);
        }

        return response()->file($berkas, [
            'Content-Type'  => 'text/html; charset=UTF-8',
            'Cache-Control' => 'no-cache',
        ]);
    }
}
