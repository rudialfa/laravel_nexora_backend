<?php

namespace App\Services;

use App\Models\Dispute;
use App\Models\Order;
use App\Models\Refund;
use App\Models\Store;
use App\Models\StoreStaff;
use App\Models\User;
use App\Models\Withdrawal;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Hapus akun atas permintaan pemilik akun. Data pribadi dianonimkan dan akun dihapus lunak.
 * Pesanan, keuangan, ulasan dan percakapan tetap ada sebagai catatan, dengan nama "Pengguna Terhapus".
 */
class AccountDeletionService
{
    private const PESANAN_AKTIF = [
        Order::STATUS_PENDING_PAYMENT, Order::STATUS_PAID, Order::STATUS_PROCESSING, Order::STATUS_PACKED,
        Order::STATUS_SHIPPED, Order::STATUS_IN_TRANSIT, Order::STATUS_DELIVERED,
    ];

    private const KOMPLAIN_AKTIF = [Dispute::STATUS_OPEN, Dispute::STATUS_UNDER_REVIEW, Dispute::STATUS_APPROVED];

    public function __construct(
        private readonly AuditService $audit,
        private readonly ProfileService $profile,
    ) {
    }

    /** @return array<int, string> alasan akun belum boleh dihapus; kosong berarti boleh */
    public function blockers(User $user): array
    {
        $pesan = [];

        $pesananSaya = Order::query()->where('user_id', $user->id);

        if ((clone $pesananSaya)->whereIn('status', self::PESANAN_AKTIF)->exists()) {
            $pesan[] = 'Masih ada pesanan yang sedang berjalan sebagai pembeli.';
        }

        $komplainSaya = Dispute::query()->where('user_id', $user->id)->whereIn('status', self::KOMPLAIN_AKTIF)->exists();
        $refundSaya   = Refund::query()->where('status', Refund::STATUS_PENDING)->whereIn('order_id', (clone $pesananSaya)->select('id'))->exists();

        if ($komplainSaya || $refundSaya) {
            $pesan[] = 'Masih ada komplain atau pengembalian dana yang belum selesai.';
        }

        $toko = Store::query()->where('owner_id', $user->id)->first();

        if ($toko !== null) {
            $pesananToko = Order::query()->where('store_id', $toko->id);

            if ((clone $pesananToko)->whereIn('status', self::PESANAN_AKTIF)->exists()) {
                $pesan[] = 'Masih ada pesanan aktif di toko Anda.';
            }

            if (Dispute::query()->where('store_id', $toko->id)->whereIn('status', self::KOMPLAIN_AKTIF)->exists()
                || Refund::query()->where('status', Refund::STATUS_PENDING)->whereIn('order_id', (clone $pesananToko)->select('id'))->exists()) {
                $pesan[] = 'Masih ada komplain atau pengembalian dana yang belum selesai di toko Anda.';
            }

            if (Withdrawal::query()->where('store_id', $toko->id)->whereIn('status', [Withdrawal::STATUS_PENDING, Withdrawal::STATUS_APPROVED])->exists()) {
                $pesan[] = 'Masih ada penarikan dana yang sedang diproses.';
            }

            if ($this->adaSaldo($toko)) {
                $pesan[] = 'Saldo dompet toko masih ada. Tarik dana lebih dulu.';
            }
        }

        return $pesan;
    }

    public function delete(User $user, string $password, Request $request): void
    {
        if (! Hash::check($password, (string) $user->password)) {
            throw ValidationException::withMessages(['password' => ['Password salah.']]);
        }

        if ($user->hasAnyRole(['admin', 'super_admin'])) {
            throw ValidationException::withMessages(['account' => ['Akun admin tidak dapat dihapus sendiri.']]);
        }

        DB::transaction(function () use ($user, $request) {
            $akun = User::query()->whereKey($user->id)->lockForUpdate()->firstOrFail();

            $pesan = $this->blockers($akun);

            if ($pesan !== []) {
                throw ValidationException::withMessages(['account' => $pesan]);
            }

            $emailLama = $akun->email;
            $toko      = Store::query()->where('owner_id', $akun->id)->first();

            $this->audit->record($akun, 'account.deleted', $akun, ['had_store' => $toko !== null]);

            if ($toko !== null) {
                $toko->forceFill(['status' => 'closed', 'is_open' => false])->save();
                StoreStaff::query()->where('store_id', $toko->id)->where('status', 'active')->update(['status' => 'revoked']);
            }

            StoreStaff::query()->where('user_id', $akun->id)->where('status', 'active')->update(['status' => 'revoked']);

            try {
                $this->profile->removeAvatar($akun, $request);
            } catch (Throwable $e) {
                report($e);
            }

            $akun->addresses()->withTrashed()->forceDelete();
            $akun->deviceTokens()->delete();
            $akun->cartItems()->delete();
            $akun->notifications()->delete();
            $akun->notificationSettings()->delete();
            $akun->wishlistProducts()->detach();

            $diikuti = $akun->followedStores()->pluck('stores.id');
            $akun->followedStores()->detach();

            Store::query()->whereIn('id', $diikuti)->get()->each(
                fn (Store $s) => $s->forceFill(['followers_count' => $s->followers()->count()])->save()
            );

            $akun->tokens()->delete();
            DB::table('sessions')->where('user_id', $akun->id)->delete();
            DB::table('password_reset_tokens')->where('email', $emailLama)->delete();

            $akun->forceFill([
                'name'              => 'Pengguna Terhapus',
                'email'             => 'terhapus-' . $akun->uuid . '@nexora.invalid',
                'phone'             => null,
                'avatar_path'       => null,
                'birth_date'        => null,
                'gender'            => null,
                'email_verified_at' => null,
                'phone_verified_at' => null,
                'remember_token'    => null,
                'password'          => Str::random(64),
            ])->save();

            $akun->syncRoles([]);
            $akun->delete();
        });
    }

    /** Saldo diperiksa lewat kolom dompet yang bernama available atau pending, apa pun penamaannya. */
    private function adaSaldo(Store $toko): bool
    {
        $dompet = $toko->wallet;

        if ($dompet === null) {
            return false;
        }

        foreach ($dompet->getAttributes() as $kolom => $nilai) {
            if (preg_match('/available|pending/i', (string) $kolom) && is_numeric($nilai) && (float) $nilai > 0) {
                return true;
            }
        }

        return false;
    }
}