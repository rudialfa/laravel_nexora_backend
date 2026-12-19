<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\MapsService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use RuntimeException;

class MapsController extends Controller
{
    public function __construct(private readonly MapsService $maps) {}

    /** GET /api/v1/maps/config — aktif atau tidaknya peta, dan kunci peramban. */
    public function konfigurasi(): JsonResponse
    {
        return ApiResponse::success($this->maps->konfigurasi());
    }

    /** GET /api/v1/maps/cari?q=... */
    public function cari(Request $r): JsonResponse
    {
        $d = $r->validate(['q' => ['required', 'string', 'min:3', 'max:120']]);

        try {
            return ApiResponse::success($this->maps->cari($d['q']));
        } catch (RuntimeException $e) {
            return ApiResponse::error($e->getMessage(), 503);
        }
    }

    /** GET /api/v1/maps/titik?lat=..&lng=.. */
    public function titik(Request $r): JsonResponse
    {
        $d = $r->validate([
            'lat' => ['required', 'numeric', 'between:-11,6'],
            'lng' => ['required', 'numeric', 'between:94,142'],
        ]);

        try {
            return ApiResponse::success($this->maps->dariTitik((float) $d['lat'], (float) $d['lng']));
        } catch (RuntimeException $e) {
            return ApiResponse::error($e->getMessage(), 422);
        }
    }
}
