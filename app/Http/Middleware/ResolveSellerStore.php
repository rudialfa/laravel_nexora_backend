<?php

namespace App\Http\Middleware;

use App\Models\Store;
use App\Models\StoreStaff;
use App\Support\ApiResponse;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Mencari toko pengguna yang login dan menyimpannya di $request->attributes['store'].
 * Tidak ada ID toko di alamat, sehingga pengguna hanya bisa menyentuh tokonya sendiri.
 * Toko adalah toko milik pengguna, atau toko tempat ia menjadi staf aktif.
 *
 * Pemakaian di route:
 *   seller.store                   : hanya pemilik; boleh melihat walau toko ditangguhkan atau ditutup
 *   seller.store:editable          : hanya pemilik; hanya jika status toko "active"
 *   seller.store:orders.manage     : pemilik, atau staf yang punya izin itu
 *   seller.store:member            : pemilik, atau staf aktif mana pun
 *   bendera digabung, contoh seller.store:editable,orders.manage
 *
 * Atribut yang disiapkan: store, seller_role (owner|staff), store_staff (hanya untuk staf).
 */
class ResolveSellerStore
{
    public function handle(Request $request, Closure $next, string ...$flags): Response
    {
        $user    = $request->user();
        $izin    = collect($flags)->first(fn ($f) => str_contains($f, '.'));
        $anggota = in_array('member', $flags, true);

        $store = $user ? Store::query()->where('owner_id', $user->id)->first() : null;
        $staf  = null;

        if ($store === null && $user !== null) {
            $staf  = StoreStaff::query()->where('user_id', $user->id)->where('status', 'active')->with('store')->first();
            $store = $staf?->store;
        }

        if ($store === null) {
            return ApiResponse::error('Toko Anda tidak ditemukan.', 404);
        }

        if ($staf !== null) {
            if ($izin === null && ! $anggota) {
                return ApiResponse::error('Tindakan ini hanya untuk pemilik toko.', 403);
            }

            if ($izin !== null && ! in_array($izin, $staf->permissions ?? [], true)) {
                return ApiResponse::error('Anda tidak memiliki izin untuk tindakan ini.', 403);
            }
        }

        if (in_array('editable', $flags, true) && $store->status !== 'active') {
            return ApiResponse::error(
                'Toko Anda sedang tidak aktif (ditangguhkan atau ditutup), sehingga pengaturannya tidak dapat diubah. Hubungi dukungan Nexora.',
                403
            );
        }

        $request->attributes->set('store', $store);
        $request->attributes->set('seller_role', $staf === null ? 'owner' : 'staff');

        if ($staf !== null) {
            $request->attributes->set('store_staff', $staf);
        }

        return $next($request);
    }
}