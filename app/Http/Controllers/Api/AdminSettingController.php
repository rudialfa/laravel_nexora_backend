<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\UpdateSetting;
use App\Services\AdminSettingService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;

class AdminSettingController extends Controller
{
    public function __construct(private readonly AdminSettingService $service) {}

    public function index(): JsonResponse
    {
        return ApiResponse::success($this->service->list(), 'Daftar pengaturan berhasil dimuat.');
    }

    public function update(UpdateSetting $request, string $name): JsonResponse
    {
        return ApiResponse::success(
            $this->service->update($request->user(), $name, $request->input('value')),
            'Pengaturan diperbarui.'
        );
    }
}
