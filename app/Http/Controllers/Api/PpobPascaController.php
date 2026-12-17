<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\PpobInquiry;
use App\Services\PascaService;
use App\Services\PpobService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Layanan tagihan (pascabayar): daftar layanan, cek tagihan, dan pesanan. */
class PpobPascaController extends Controller
{
    public function __construct(private readonly PpobService $ppob, private readonly PascaService $pasca) {}

    /** GET /api/v1/ppob/pasca/products */
    public function products(Request $request): JsonResponse
    {
        $this->ppob->ensureEnabled();

        $f = $request->validate([
            'category' => ['nullable', Rule::in((array) config('ppob.pasca.categories', []))],
            'q'        => ['nullable', 'string', 'max:100'],
            'per_page' => ['nullable', 'integer', 'between:1,100'],
            'page'     => ['nullable', 'integer', 'min:1'],
        ]);

        $h = $this->pasca->products($f);

        return response()->json(['success' => true, 'message' => 'Daftar layanan berhasil diambil.', 'data' => $h['items'], 'meta' => $h['meta']]);
    }

    /** POST /api/v1/ppob/pasca/inquiry */
    public function inquiry(Request $request): JsonResponse
    {
        $this->ppob->ensureEnabled();

        $d = $request->validate([
            'product'     => ['required', 'string', 'max:60'],
            'customer_id' => ['required', 'string', 'max:40'],
            'month'       => ['nullable', 'integer', 'between:1,12'],
            'year'        => ['nullable', 'integer', 'between:2020,2100'],
        ]);

        return ApiResponse::success($this->pasca->inquire($request->user(), $d), 'Tagihan ditemukan.');
    }

    /** POST /api/v1/ppob/pasca/orders */
    public function store(Request $request): JsonResponse
    {
        $this->ppob->ensureEnabled();

        $d = $request->validate([
            'inquiry' => ['required', 'uuid'],
            'method'  => ['nullable', 'string', 'max:30'],
            'bank'    => ['nullable', 'string', 'max:20'],
        ]);

        $cek = PpobInquiry::query()->where('user_id', $request->user()->id)->where('uuid', $d['inquiry'])->firstOrFail();

        $order = $this->ppob->createPascaOrder($request->user(), $cek, $d);

        return ApiResponse::success($this->ppob->present($order), 'Pesanan dibuat. Selesaikan pembayaran sebelum batas waktu.', 201);
    }
}
