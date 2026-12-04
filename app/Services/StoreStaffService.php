<?php

namespace App\Services;

use App\Models\Store;
use App\Models\StoreStaff;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

class StoreStaffService
{
    public const MAKS_STAF = 10;

    private const PESAN_TIDAK_BISA = 'Akun dengan email ini tidak dapat ditambahkan sebagai staf.';

    public function __construct(
        private readonly AuditService $audit,
        private readonly NotificationService $notifications,
    ) {
    }

    /** @return array<int, array<string, mixed>> */
    public function list(Store $store): array
    {
        return StoreStaff::query()
            ->where('store_id', $store->id)
            ->where('status', 'active')
            ->with('user')
            ->orderBy('id')
            ->get()
            ->map(fn (StoreStaff $s) => $this->present($s))
            ->values()
            ->all();
    }

    /** @param array<int, string> $izin */
    public function add(Store $store, User $pemilik, string $email, array $izin): array
    {
        $user = User::query()->where('email', Str::lower(trim($email)))->first();

        $bisa = $user !== null
            && $user->status === 'active'
            && $user->id !== $store->owner_id
            && ! $user->hasAnyRole(['admin', 'super_admin'])
            && ! Store::query()->where('owner_id', $user->id)->exists()
            && ! StoreStaff::query()->where('user_id', $user->id)->where('status', 'active')->where('store_id', '!=', $store->id)->exists();

        if (! $bisa) {
            throw ValidationException::withMessages(['email' => [self::PESAN_TIDAK_BISA]]);
        }

        $izin = $this->rapikan($izin);

        $baris = DB::transaction(function () use ($store, $pemilik, $user, $izin) {
            Store::query()->whereKey($store->id)->lockForUpdate()->first();

            $ada = StoreStaff::query()->where('store_id', $store->id)->where('user_id', $user->id)->first();

            if ($ada !== null && $ada->status === 'active') {
                throw ValidationException::withMessages(['email' => ['Akun ini sudah menjadi staf toko Anda.']]);
            }

            $aktif = StoreStaff::query()->where('store_id', $store->id)->where('status', 'active')->count();

            if ($aktif >= self::MAKS_STAF) {
                throw ValidationException::withMessages(['email' => ['Jumlah staf maksimal ' . self::MAKS_STAF . ' orang.']]);
            }

            $baris = $ada ?? new StoreStaff();
            $baris->fill([
                'store_id'    => $store->id,
                'user_id'     => $user->id,
                'permissions' => $izin,
                'status'      => 'active',
                'invited_by'  => $pemilik->id,
            ])->save();

            return $baris;
        });

        $this->catat($pemilik, 'store.staff_added', $store, ['staff_user' => $user->uuid, 'permissions' => $izin]);
        $this->beri($user, 'store.staff_added', 'Anda menjadi staf toko', "Anda kini staf toko {$store->name}. Buka aplikasi penjual untuk mulai bekerja.");

        return $this->present($baris->load('user'));
    }

    /** @param array<int, string> $izin */
    public function update(Store $store, User $pemilik, string $uuid, array $izin): array
    {
        $baris = $this->cari($store, $uuid);
        $izin  = $this->rapikan($izin);

        $baris->forceFill(['permissions' => $izin])->save();

        $this->catat($pemilik, 'store.staff_updated', $store, ['staff_user' => $uuid, 'permissions' => $izin]);
        $this->beri($baris->user, 'store.staff_updated', 'Izin Anda diperbarui', "Izin Anda di toko {$store->name} diperbarui oleh pemilik.");

        return $this->present($baris->fresh('user'));
    }

    public function remove(Store $store, User $pemilik, string $uuid): void
    {
        $baris = $this->cari($store, $uuid);

        $baris->forceFill(['status' => 'revoked'])->save();

        $this->catat($pemilik, 'store.staff_removed', $store, ['staff_user' => $uuid]);
        $this->beri($baris->user, 'store.staff_removed', 'Akses staf dicabut', "Akses Anda sebagai staf toko {$store->name} telah dicabut.");
    }

    private function cari(Store $store, string $uuid): StoreStaff
    {
        return StoreStaff::query()
            ->where('store_id', $store->id)
            ->where('status', 'active')
            ->whereHas('user', fn ($q) => $q->where('uuid', strtolower($uuid)))
            ->with('user')
            ->firstOrFail();
    }

    /**
     * @param  array<int, string>  $izin
     * @return array<int, string>
     */
    private function rapikan(array $izin): array
    {
        return array_values(array_intersect(StoreStaff::PERMISSIONS, $izin));
    }

    /** @return array<string, mixed> */
    private function present(StoreStaff $s): array
    {
        return [
            'user_id'     => $s->user->uuid,
            'name'        => $s->user->name,
            'email'       => $s->user->email,
            'permissions' => array_values($s->permissions ?? []),
            'status'      => $s->status,
            'updated_at'  => $s->updated_at?->toIso8601String(),
        ];
    }

    /** @param array<string, mixed> $properti */
    private function catat(User $pelaku, string $aksi, Store $store, array $properti): void
    {
        try {
            $this->audit->record($pelaku, $aksi, $store, $properti);
        } catch (Throwable $e) {
            report($e);
        }
    }

    private function beri(?User $user, string $tipe, string $judul, string $isi): void
    {
        try {
            $this->notifications->notify($user, 'system', $tipe, $judul, $isi, null);
        } catch (Throwable $e) {
            report($e);
        }
    }
}