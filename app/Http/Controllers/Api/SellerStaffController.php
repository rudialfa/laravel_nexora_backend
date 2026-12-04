<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Seller\StoreStaffRequest;
use App\Http\Requests\Seller\UpdateStaffRequest;
use App\Models\StoreStaff;
use App\Services\StoreStaffService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class SellerStaffController extends Controller
{
    public function __construct(private readonly StoreStaffService $service)
    {
    }

    /** Siapa saya di toko ini: pemilik (semua izin) atau staf (izin yang diberikan). */
    public function me(Request $request): JsonResponse
    {
        $store = $request->attributes->get('store');
        $staf  = $request->attributes->get('store_staff');

        return ApiResponse::success([
            'role'        => $request->attributes->get('seller_role'),
            'permissions' => $staf === null ? StoreStaff::PERMISSIONS : array_values($staf->permissions ?? []),
            'store'       => ['uuid' => $store->uuid, 'name' => $store->name, 'slug' => $store->slug, 'status' => $store->status],
        ], 'Berhasil.');
    }

    public function index(Request $request): JsonResponse
    {
        return ApiResponse::success($this->service->list($request->attributes->get('store')), 'Berhasil.');
    }

    public function store(StoreStaffRequest $request): JsonResponse
    {
        $data = $this->service->add(
            $request->attributes->get('store'),
            $request->user(),
            (string) $request->validated('email'),
            (array) $request->validated('permissions')
        );

        return ApiResponse::success($data, 'Staf ditambahkan.', 201);
    }

    public function update(UpdateStaffRequest $request, string $uuid): JsonResponse
    {
        $data = $this->service->update(
            $request->attributes->get('store'),
            $request->user(),
            $uuid,
            (array) $request->validated('permissions')
        );

        return ApiResponse::success($data, 'Izin staf diperbarui.');
    }

    public function destroy(Request $request, string $uuid): JsonResponse
    {
        $this->service->remove($request->attributes->get('store'), $request->user(), $uuid);

        return ApiResponse::success(null, 'Akses staf dicabut.');
    }
}