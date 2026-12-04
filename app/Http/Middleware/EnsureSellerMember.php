<?php

namespace App\Http\Middleware;

use App\Models\StoreStaff;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Lolos jika pengguna punya role seller atau menjadi staf aktif di sebuah toko.
 * Izin yang lebih rinci diperiksa oleh seller.store (mis. seller.store:orders.manage).
 */
class EnsureSellerMember
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        $boleh = $user !== null && (
            $user->hasRole('seller')
            || StoreStaff::query()->where('user_id', $user->id)->where('status', 'active')->exists()
        );

        if (! $boleh) {
            abort(403);
        }

        return $next($request);
    }
}