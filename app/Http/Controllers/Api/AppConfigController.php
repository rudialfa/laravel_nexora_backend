<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\AppConfigService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;

class AppConfigController extends Controller
{
    /** GET /api/v1/app-config */
    public function show(AppConfigService $service): JsonResponse
    {
        return ApiResponse::success($service->build(), 'Konfigurasi aplikasi berhasil dimuat.');
    }
}