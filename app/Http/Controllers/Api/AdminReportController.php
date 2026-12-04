<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\PlatformReport;
use App\Services\PlatformReportService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;

class AdminReportController extends Controller
{
    public function __construct(private readonly PlatformReportService $service) {}

    public function platform(PlatformReport $request): JsonResponse
    {
        return ApiResponse::success($this->service->platform($request->validated()), 'Laporan platform berhasil dimuat.');
    }
}
