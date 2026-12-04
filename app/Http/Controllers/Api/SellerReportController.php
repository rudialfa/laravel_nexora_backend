<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Report\LowStockRequest;
use App\Http\Requests\Report\ReportOrdersRequest;
use App\Http\Requests\Report\ReportProductsRequest;
use App\Http\Requests\Report\ReportSalesRequest;
use App\Models\Store;
use App\Services\SellerDashboardService;
use App\Services\SellerReportService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Dashboard dan laporan untuk toko seller yang login. */
class SellerReportController extends Controller
{
    public function __construct(
        private readonly SellerDashboardService $dashboard,
        private readonly SellerReportService $laporan,
    ) {}

    /** GET /api/v1/seller/dashboard */
    public function dashboard(Request $request): JsonResponse
    {
        return ApiResponse::success($this->dashboard->summary($this->toko($request)));
    }

    /** GET /api/v1/seller/reports/sales */
    public function sales(ReportSalesRequest $request): JsonResponse
    {
        return ApiResponse::success($this->laporan->sales($this->toko($request), $request->validated()));
    }

    /** GET /api/v1/seller/reports/products */
    public function products(ReportProductsRequest $request): JsonResponse
    {
        $hasil = $this->laporan->products($this->toko($request), $request->validated());

        return response()->json(['success' => true, 'message' => 'Laporan produk berhasil diambil.', 'data' => $hasil['items'], 'meta' => $hasil['meta']]);
    }

    /** GET /api/v1/seller/reports/orders (format=csv mengunduh berkas) */
    public function orders(ReportOrdersRequest $request): JsonResponse|StreamedResponse
    {
        $toko = $this->toko($request);

        if (($request->validated('format') ?? 'json') === 'csv') {
            return $this->laporan->exportCsv($toko, $request->validated());
        }

        $hasil = $this->laporan->orders($toko, $request->validated());

        return response()->json(['success' => true, 'message' => 'Laporan pesanan berhasil diambil.', 'data' => $hasil['items'], 'meta' => $hasil['meta']]);
    }

    /** GET /api/v1/seller/reports/low-stock */
    public function lowStock(LowStockRequest $request): JsonResponse
    {
        $hasil = $this->laporan->lowStock($this->toko($request), $request->validated());

        return response()->json(['success' => true, 'message' => 'Daftar stok menipis berhasil diambil.', 'data' => $hasil['items'], 'meta' => $hasil['meta']]);
    }

    private function toko(Request $request): Store
    {
        return Store::query()->where('owner_id', $request->user()->id)->firstOrFail();
    }
}
