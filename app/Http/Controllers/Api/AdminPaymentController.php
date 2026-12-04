<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\ListAdminPayments;
use App\Http\Requests\Admin\ListWebhookLogs;
use App\Services\AdminOrderService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;

class AdminPaymentController extends Controller
{
    public function __construct(private readonly AdminOrderService $service) {}

    public function payments(ListAdminPayments $request): JsonResponse
    {
        return ApiResponse::success($this->service->listPayments($request->validated()), 'Daftar pembayaran berhasil dimuat.');
    }

    public function webhookLogs(ListWebhookLogs $request): JsonResponse
    {
        return ApiResponse::success($this->service->listWebhookLogs($request->validated()), 'Log webhook berhasil dimuat.');
    }

    public function webhookLog(int $id): JsonResponse
    {
        return ApiResponse::success($this->service->webhookLog($id), 'Detail log webhook berhasil dimuat.');
    }
}
