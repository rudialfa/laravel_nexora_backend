<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\PpobOrder;
use App\Services\AdminPpobService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Pengelolaan layanan digital (PPOB) oleh admin. */
class AdminPpobController extends Controller
{
    public function __construct(private readonly AdminPpobService $service) {}

    public function summary(): JsonResponse
    {
        return ApiResponse::success($this->service->summary(), 'Ringkasan layanan digital berhasil dimuat.');
    }

    public function orders(Request $request): JsonResponse
    {
        $f = $request->validate([
            'q'             => ['nullable', 'string', 'max:100'],
            'status'        => ['nullable', Rule::in(['pending_payment', 'paid', 'processing', 'success', 'failed', 'expired', 'cancelled'])],
            'refund_status' => ['nullable', Rule::in([PpobOrder::REFUND_NONE, PpobOrder::REFUND_PENDING, PpobOrder::REFUND_COMPLETED, PpobOrder::REFUND_FAILED])],
            'stuck'         => ['nullable', 'boolean'],
            'from'          => ['nullable', 'date_format:Y-m-d'],
            'to'            => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
            'per_page'      => ['nullable', 'integer', 'min:1', 'max:100'],
            'page'          => ['nullable', 'integer', 'min:1'],
        ]);

        return ApiResponse::success($this->service->listOrders($f), 'Daftar pesanan digital berhasil dimuat.');
    }

    public function order(string $uuid): JsonResponse
    {
        return ApiResponse::success($this->service->detail($uuid), 'Detail pesanan digital berhasil dimuat.');
    }

    public function recheck(string $uuid): JsonResponse
    {
        return ApiResponse::success($this->service->recheck($uuid), 'Status pesanan diperiksa ulang.');
    }

    public function completeRefund(Request $request, string $uuid): JsonResponse
    {
        $d = $request->validate(['reference' => ['required', 'string', 'min:3', 'max:100']], [
            'reference.required' => 'Nomor referensi pengembalian wajib diisi.',
            'reference.min'      => 'Nomor referensi minimal 3 karakter.',
        ]);

        return ApiResponse::success($this->service->completeRefund($request->user(), $uuid, $d['reference']), 'Pengembalian dana dicatat selesai.');
    }

    public function retryRefund(string $uuid): JsonResponse
    {
        return ApiResponse::success($this->service->retryRefund($uuid), 'Refund dicoba ulang.');
    }

    public function failRefund(Request $request, string $uuid): JsonResponse
    {
        $d = $request->validate(['reason' => ['required', 'string', 'min:5', 'max:250']], [
            'reason.required' => 'Alasan kegagalan wajib diisi.',
            'reason.min'      => 'Alasan kegagalan minimal 5 karakter.',
        ]);

        return ApiResponse::success($this->service->failRefund($request->user(), $uuid, $d['reason']), 'Pengembalian dana ditandai gagal.');
    }

    public function products(Request $request): JsonResponse
    {
        $f = $request->validate([
            'q'           => ['nullable', 'string', 'max:100'],
            'type'        => ['nullable', 'string', 'max:30'],
            'brand'       => ['nullable', 'string', 'max:100'],
            'status'      => ['nullable', Rule::in(['active', 'inactive'])],
            'visible'     => ['nullable', 'boolean'],
            'price_state' => ['nullable', Rule::in(['none', 'below', 'ok'])],
            'per_page'    => ['nullable', 'integer', 'min:1', 'max:100'],
            'page'        => ['nullable', 'integer', 'min:1'],
        ]);

        return ApiResponse::success($this->service->listProducts($f), 'Daftar produk digital berhasil dimuat.');
    }

    public function updateProduct(Request $request, string $uuid): JsonResponse
    {
        $d = $request->validate([
            'price'      => ['sometimes', 'nullable', 'integer', 'min:0', 'max:100000000'],
            'is_visible' => ['sometimes', 'boolean'],
        ]);

        return ApiResponse::success($this->service->updateProduct($uuid, $d), 'Produk digital diperbarui.');
    }
}