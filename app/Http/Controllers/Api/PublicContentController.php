<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\PublicContentService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;

class PublicContentController extends Controller
{
    public function __construct(private readonly PublicContentService $service) {}

    public function pages(): JsonResponse
    {
        return ApiResponse::success($this->service->pages(), 'Daftar halaman berhasil dimuat.');
    }

    public function page(string $slug): JsonResponse
    {
        return ApiResponse::success($this->service->page($slug), 'Halaman berhasil dimuat.');
    }

    public function apps(): JsonResponse
    {
        return ApiResponse::success($this->service->apps(), 'Daftar aplikasi ekosistem berhasil dimuat.');
    }

    public function app(string $slug): JsonResponse
    {
        return ApiResponse::success($this->service->app($slug), 'Aplikasi ekosistem berhasil dimuat.');
    }

    public function sections(): JsonResponse
    {
        return ApiResponse::success($this->service->sections(), 'Bagian beranda berhasil dimuat.');
    }

    public function settings(): JsonResponse
    {
        return ApiResponse::success($this->service->settings(), 'Pengaturan berhasil dimuat.');
    }
}
