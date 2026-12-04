<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\ListAdminProductsRequest;
use App\Http\Requests\Admin\ListAdminStoresRequest;
use App\Http\Requests\Admin\ListAdminUsersRequest;
use App\Http\Requests\Admin\ListAuditLogsRequest;
use App\Http\Requests\Admin\ModerationReasonRequest;
use App\Http\Requests\Admin\SetCommissionRequest;
use App\Services\AdminModerationService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Moderasi pengguna, toko, dan produk oleh admin, serta log audit. */
class AdminModerationController extends Controller
{
    public function __construct(private readonly AdminModerationService $moderasi) {}

    public function users(ListAdminUsersRequest $request): JsonResponse
    {
        return $this->daftar('Daftar pengguna berhasil diambil.', $this->moderasi->listUsers($request->validated()));
    }

    public function showUser(string $user): JsonResponse
    {
        return ApiResponse::success($this->moderasi->userDetail($user));
    }

    public function suspendUser(ModerationReasonRequest $request, string $user): JsonResponse
    {
        return ApiResponse::success($this->moderasi->suspendUser($request->user(), $user, trim($request->validated('reason'))), 'Akun ditangguhkan.');
    }

    public function restoreUser(Request $request, string $user): JsonResponse
    {
        return ApiResponse::success($this->moderasi->restoreUser($request->user(), $user), 'Akun dipulihkan.');
    }

    public function stores(ListAdminStoresRequest $request): JsonResponse
    {
        return $this->daftar('Daftar toko berhasil diambil.', $this->moderasi->listStores($request->validated()));
    }

    public function showStore(string $store): JsonResponse
    {
        return ApiResponse::success($this->moderasi->storeDetail($store));
    }

    public function suspendStore(ModerationReasonRequest $request, string $store): JsonResponse
    {
        return ApiResponse::success($this->moderasi->suspendStore($request->user(), $store, trim($request->validated('reason'))), 'Toko ditangguhkan.');
    }

    public function closeStore(ModerationReasonRequest $request, string $store): JsonResponse
    {
        return ApiResponse::success($this->moderasi->closeStore($request->user(), $store, trim($request->validated('reason'))), 'Toko ditutup.');
    }

    public function restoreStore(Request $request, string $store): JsonResponse
    {
        return ApiResponse::success($this->moderasi->restoreStore($request->user(), $store), 'Toko dipulihkan.');
    }

    public function setCommission(SetCommissionRequest $request, string $store): JsonResponse
    {
        $tarif = $request->validated()['commission_rate'];

        return ApiResponse::success($this->moderasi->setCommission($request->user(), $store, $tarif === null ? null : (float) $tarif), 'Komisi toko diperbarui.');
    }

    public function products(ListAdminProductsRequest $request): JsonResponse
    {
        return $this->daftar('Daftar produk berhasil diambil.', $this->moderasi->listProducts($request->validated()));
    }

    public function showProduct(string $product): JsonResponse
    {
        return ApiResponse::success($this->moderasi->productDetail($product));
    }

    public function featureProduct(Request $request, string $product): JsonResponse
    {
        return ApiResponse::success($this->moderasi->featureProduct($request->user(), $product), 'Produk dijadikan unggulan.');
    }

    public function unfeatureProduct(Request $request, string $product): JsonResponse
    {
        return ApiResponse::success($this->moderasi->unfeatureProduct($request->user(), $product), 'Produk dilepas dari unggulan.');
    }

    public function suspendProduct(ModerationReasonRequest $request, string $product): JsonResponse
    {
        return ApiResponse::success($this->moderasi->suspendProduct($request->user(), $product, trim($request->validated('reason'))), 'Produk ditangguhkan.');
    }

    public function restoreProduct(Request $request, string $product): JsonResponse
    {
        return ApiResponse::success($this->moderasi->restoreProduct($request->user(), $product), 'Produk dipulihkan.');
    }

    public function logs(ListAuditLogsRequest $request): JsonResponse
    {
        return $this->daftar('Log audit berhasil diambil.', $this->moderasi->logs($request->validated()));
    }

    /** @param  array{items: array<int, array<string, mixed>>, meta: array<string, int>}  $hasil */
    private function daftar(string $pesan, array $hasil): JsonResponse
    {
        return response()->json(['success' => true, 'message' => $pesan, 'data' => $hasil['items'], 'meta' => $hasil['meta']]);
    }
}
