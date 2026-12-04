<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\UploadLogo;
use App\Services\BrandingService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AdminBrandingController extends Controller
{
    public function __construct(private readonly BrandingService $service) {}

    /** POST /api/v1/admin/branding/logo */
    public function logo(UploadLogo $request): JsonResponse
    {
        return ApiResponse::success($this->service->updateLogo($request->user(), $request->file('logo')), 'Logo diperbarui.');
    }

    /** DELETE /api/v1/admin/branding/logo */
    public function destroyLogo(Request $request): JsonResponse
    {
        $this->service->removeLogo($request->user());

        return ApiResponse::success(null, 'Logo dihapus.');
    }
}