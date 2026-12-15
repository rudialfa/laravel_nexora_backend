<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\PpobOrder;
use App\Services\Iak\CallbackService;
use App\Services\PpobService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * POST /api/v1/webhooks/iak: callback status transaksi dari IAK. Tanpa login, keamanannya dari signature.
 * Akun IAK bisa dipakai bersama aplikasi lain, jadi ref_id yang bukan milik Nexora dijawab 200 tanpa tindakan.
 */
class IakWebhookController extends Controller
{
    public function __invoke(Request $request, PpobService $ppob): JsonResponse
    {
        $payload = $request->all();
        $data    = is_array($payload['data'] ?? null) ? $payload['data'] : $payload;

        try {
            $sah = app(CallbackService::class)->isSignatureValid($data);
        } catch (Throwable) {
            return response()->json(['success' => false, 'message' => 'Layanan belum dikonfigurasi.'], 503);
        }

        if (! $sah) {
            Log::warning('Callback IAK: signature tidak valid', ['ref_id' => $data['ref_id'] ?? null]);

            return response()->json(['success' => false, 'message' => 'Invalid signature.'], 403);
        }

        $ref = (string) ($data['ref_id'] ?? '');

        if ($ref === '') {
            return response()->json(['success' => false, 'message' => 'ref_id is required.'], 422);
        }

        $order = str_starts_with($ref, 'NX-') ? PpobOrder::query()->where('ref_id', $ref)->first() : null;

        if ($order === null || ! $ppob->enabled()) {
            return response()->json(['success' => true, 'message' => 'Diabaikan.']);
        }

        $ppob->applyIak($order->id, $payload);

        return response()->json(['success' => true, 'message' => 'OK']);
    }
}