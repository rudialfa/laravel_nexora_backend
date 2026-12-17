<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\PaymentService;
use App\Services\PpobService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Layanan digital (PPOB): katalog dan pesanan milik pengguna yang login. */
class PpobController extends Controller
{
    public function __construct(private readonly PpobService $ppob) {}

    /** GET /api/v1/ppob/products */
    public function products(Request $request): JsonResponse
    {
        $this->ppob->ensureEnabled();

        $f = $request->validate([
            'type'     => ['nullable', Rule::in((array) config('ppob.enabled_types', []))],
            'brand'    => ['nullable', 'string', 'max:100'],
            'category' => ['nullable', 'string', 'max:30'],
            'q'        => ['nullable', 'string', 'max:100'],
            'per_page' => ['nullable', 'integer', 'between:1,100'],
            'page'     => ['nullable', 'integer', 'min:1'],
        ]);

        $h = $this->ppob->catalog($f);

        return response()->json(['success' => true, 'message' => 'Daftar produk berhasil diambil.', 'data' => $h['items'], 'meta' => $h['meta']]);
    }

    /** GET /api/v1/ppob/brands */
    public function brands(Request $request): JsonResponse
    {
        $this->ppob->ensureEnabled();

        $f = $request->validate([
            'type'     => ['nullable', Rule::in((array) config('ppob.enabled_types', []))],
            'category' => ['nullable', 'string', 'max:30'],
        ]);

        return ApiResponse::success($this->ppob->brands($f['type'] ?? null, $f['category'] ?? null), 'Daftar merek berhasil diambil.');
    }

    /** POST /api/v1/ppob/orders */
    public function store(Request $request): JsonResponse
    {
        $this->ppob->ensureEnabled();

        $d = $request->validate([
            'product'     => ['required', 'uuid'],
            'customer_id' => ['required', 'string', 'max:50'],
            'method'      => ['nullable', 'string', 'max:30'], // dipakai bila PPOB_PAYMENT_MODE=core (qris atau bank_transfer); diabaikan pada mode snap
            'bank'        => ['nullable', 'string', 'max:20'],
        ]);

        $order = $this->ppob->createOrder($request->user(), $d);

        return ApiResponse::success($this->ppob->present($order), 'Pesanan dibuat. Selesaikan pembayaran sebelum batas waktu.', 201);
    }

    /** GET /api/v1/ppob/orders */
    public function index(Request $request): JsonResponse
    {
        $this->ppob->ensureEnabled();

        $f = $request->validate([
            'status'   => ['nullable', Rule::in(['pending_payment', 'paid', 'processing', 'success', 'failed', 'expired', 'cancelled'])],
            'per_page' => ['nullable', 'integer', 'between:1,50'],
            'page'     => ['nullable', 'integer', 'min:1'],
        ]);

        $h = $this->ppob->listForUser($request->user(), $f);

        return response()->json(['success' => true, 'message' => 'Daftar pesanan berhasil diambil.', 'data' => $h['items'], 'meta' => $h['meta']]);
    }

    /** GET /api/v1/ppob/orders/{order} */
    public function show(Request $request, string $order): JsonResponse
    {
        $this->ppob->ensureEnabled();

        return ApiResponse::success($this->ppob->present($this->ppob->findForUser($request->user(), $order)));
    }

    /** POST /api/v1/ppob/orders/{order}/cancel */
    public function cancel(Request $request, string $order): JsonResponse
    {
        $this->ppob->ensureEnabled();

        return ApiResponse::success($this->ppob->present($this->ppob->cancel($request->user(), $order)), 'Pesanan dibatalkan.');
    }
}