<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\CancelAdminOrder;
use App\Http\Requests\Admin\ListAdminOrders;
use App\Services\AdminOrderService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;

class AdminOrderController extends Controller
{
    public function __construct(private readonly AdminOrderService $service) {}

    public function index(ListAdminOrders $request): JsonResponse
    {
        return ApiResponse::success($this->service->listOrders($request->validated()), 'Daftar pesanan berhasil dimuat.');
    }

    public function show(string $uuid): JsonResponse
    {
        return ApiResponse::success($this->service->detailPesanan($uuid), 'Detail pesanan berhasil dimuat.');
    }

    public function cancel(CancelAdminOrder $request, string $uuid): JsonResponse
    {
        $data = $this->service->cancel($request->user(), $uuid, (string) $request->validated('reason'));

        return ApiResponse::success($data, 'Pesanan dibatalkan dan pengembalian dana dicatat.');
    }
}
