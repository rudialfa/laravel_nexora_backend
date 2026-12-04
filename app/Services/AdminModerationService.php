<?php

namespace App\Services;

use App\Models\ActivityLog;
use App\Models\Order;
use App\Models\Product;
use App\Models\Setting;
use App\Models\Store;
use App\Models\User;
use App\Models\Wallet;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Moderasi oleh admin: pengguna, toko, dan produk. Setiap tindakan dicatat di log audit,
 * dan alasan serta status sebelumnya disimpan di log itu (tidak ada kolom tambahan).
 */
class AdminModerationService
{
    public const MAKS_UNGGULAN = 20;

    public const PESAN_DIRI_SENDIRI = 'Anda tidak dapat memoderasi akun Anda sendiri.';
    public const PESAN_HANYA_SUPER  = 'Hanya super admin yang dapat memoderasi admin.';

    public function __construct(
        private readonly AuditService $audit,
        private readonly NotificationService $notifikasi,
    ) {}

    // ---------------------------------------------------------------- PENGGUNA

    /**
     * @param  array<string, mixed>  $f
     * @return array{items: array<int, array<string, mixed>>, meta: array<string, int>}
     */
    public function listUsers(array $f): array
    {
        $q = User::query()->with('roles')->orderByDesc('id');

        if (filled($f['q'] ?? null)) {
            $like = $this->like($f['q']);

            $q->where(function ($w) use ($like) {
                $w->whereRaw("lower(name) like ? escape '!'", [$like])
                    ->orWhereRaw("lower(email) like ? escape '!'", [$like])
                    ->orWhereRaw("lower(coalesce(phone, '')) like ? escape '!'", [$like]);
            });
        }

        if (filled($f['role'] ?? null)) {
            $q->role($f['role']);
        }

        if (filled($f['status'] ?? null)) {
            $q->where('status', $f['status']);
        }

        $hal = $q->paginate((int) ($f['per_page'] ?? 15), ['*'], 'page', (int) ($f['page'] ?? 1));

        return ['items' => $hal->getCollection()->map(fn(User $u) => $this->presentUser($u))->values()->all(), 'meta' => $this->meta($hal)];
    }

    /** @return array<string, mixed> */
    public function userDetail(string $uuid): array
    {
        return $this->presentUserDetail($this->findUser($uuid));
    }

    /** @return array<string, mixed> */
    public function suspendUser(User $admin, string $uuid, string $alasan): array
    {
        $target = $this->findUser($uuid);

        $this->periksaHak($admin, $target);

        if ($target->status === 'suspended') {
            $this->tolak('user', 'Akun ini sudah ditangguhkan.');
        }

        DB::transaction(function () use ($admin, $target, $alasan) {
            $awal = $target->status;

            $target->forceFill(['status' => 'suspended'])->save();
            $target->tokens()->delete();

            $this->audit->record($admin, 'admin.user.suspended', $target, ['reason' => $alasan, 'previous_status' => $awal]);

            // Seller yang ditangguhkan: tokonya ikut disembunyikan.
            $toko = Store::query()->where('owner_id', $target->id)->where('status', 'active')->first();

            if ($toko !== null) {
                $toko->forceFill(['status' => 'suspended'])->save();

                $this->audit->record($admin, 'admin.store.suspended', $toko, ['reason' => $alasan, 'previous_status' => 'active', 'via_user' => true]);
            }
        });

        return $this->presentUserDetail($target->fresh());
    }

    /** @return array<string, mixed> */
    public function restoreUser(User $admin, string $uuid): array
    {
        $target = $this->findUser($uuid);

        $this->periksaHak($admin, $target);

        if ($target->status !== 'suspended') {
            $this->tolak('user', 'Akun ini tidak sedang ditangguhkan.');
        }

        DB::transaction(function () use ($admin, $target) {
            $target->forceFill(['status' => 'active'])->save();

            $this->audit->record($admin, 'admin.user.restored', $target, []);

            // Toko dipulihkan hanya jika ia ditangguhkan oleh penangguhan akun ini, bukan oleh tindakan terpisah.
            $toko = Store::query()->where('owner_id', $target->id)->where('status', 'suspended')->first();
            $log  = $toko === null ? null : $this->logTerakhir($toko, ['admin.store.suspended', 'admin.store.closed', 'admin.store.restored']);

            if ($toko !== null && $log?->action === 'admin.store.suspended' && (bool) (($log->properties ?? [])['via_user'] ?? false)) {
                $toko->forceFill(['status' => 'active'])->save();

                $this->audit->record($admin, 'admin.store.restored', $toko, ['via_user' => true]);
            }
        });

        return $this->presentUserDetail($target->fresh());
    }

    // -------------------------------------------------------------------- TOKO

    /**
     * @param  array<string, mixed>  $f
     * @return array{items: array<int, array<string, mixed>>, meta: array<string, int>}
     */
    public function listStores(array $f): array
    {
        $q = Store::query()->with('owner')->withCount('products')->orderByDesc('id');

        if (filled($f['q'] ?? null)) {
            $like = $this->like($f['q']);

            $q->where(function ($w) use ($like) {
                $w->whereRaw("lower(name) like ? escape '!'", [$like])->orWhereRaw("lower(slug) like ? escape '!'", [$like]);
            });
        }

        if (filled($f['status'] ?? null)) {
            $q->where('status', $f['status']);
        }

        $hal = $q->paginate((int) ($f['per_page'] ?? 15), ['*'], 'page', (int) ($f['page'] ?? 1));

        return ['items' => $hal->getCollection()->map(fn(Store $s) => $this->presentStore($s))->values()->all(), 'meta' => $this->meta($hal)];
    }

    /** @return array<string, mixed> */
    public function storeDetail(string $uuid): array
    {
        return $this->presentStore($this->findStore($uuid), true);
    }

    /** @return array<string, mixed> */
    public function suspendStore(User $admin, string $uuid, string $alasan): array
    {
        $toko = $this->findStore($uuid);

        if ($toko->status !== 'active') {
            $this->tolak('store', 'Hanya toko yang sedang aktif yang dapat ditangguhkan.');
        }

        return $this->ubahToko($admin, $toko, 'suspended', 'admin.store.suspended', $alasan, 'store.suspended', 'Toko ditangguhkan', "Toko Anda ditangguhkan oleh admin. Alasan: {$alasan}");
    }

    /** @return array<string, mixed> */
    public function closeStore(User $admin, string $uuid, string $alasan): array
    {
        $toko = $this->findStore($uuid);

        if ($toko->status === 'closed') {
            $this->tolak('store', 'Toko ini sudah ditutup.');
        }

        return $this->ubahToko($admin, $toko, 'closed', 'admin.store.closed', $alasan, 'store.closed', 'Toko ditutup', "Toko Anda ditutup oleh admin. Alasan: {$alasan}");
    }

    /** @return array<string, mixed> */
    public function restoreStore(User $admin, string $uuid): array
    {
        $toko = $this->findStore($uuid);

        if (! in_array($toko->status, ['suspended', 'closed'], true)) {
            $this->tolak('store', 'Toko ini tidak sedang ditangguhkan atau ditutup.');
        }

        return $this->ubahToko($admin, $toko, 'active', 'admin.store.restored', null, 'store.restored', 'Toko dipulihkan', 'Toko Anda sudah dipulihkan dan dapat berjualan kembali.');
    }

    /** @return array<string, mixed> */
    public function setCommission(User $admin, string $uuid, ?float $tarif): array
    {
        $toko = $this->findStore($uuid);
        $lama = $toko->commission_rate === null ? null : (float) $toko->commission_rate;
        $baru = $tarif === null ? null : round($tarif, 2);

        DB::transaction(function () use ($admin, $toko, $lama, $baru) {
            $toko->forceFill(['commission_rate' => $baru])->save();

            $this->audit->record($admin, 'admin.store.commission_changed', $toko, ['old' => $lama, 'new' => $baru]);
        });

        return $this->presentStore($toko->fresh(), true);
    }

    // ------------------------------------------------------------------ PRODUK

    /**
     * @param  array<string, mixed>  $f
     * @return array{items: array<int, array<string, mixed>>, meta: array<string, int>}
     */
    public function listProducts(array $f): array
    {
        $q = Product::query()->with('store')->orderByDesc('id');

        if (filled($f['q'] ?? null)) {
            $like = $this->like($f['q']);

            $q->where(function ($w) use ($like) {
                $w->whereRaw("lower(name) like ? escape '!'", [$like])->orWhereRaw("lower(slug) like ? escape '!'", [$like]);
            });
        }

        if (filled($f['status'] ?? null)) {
            $q->where('status', $f['status']);
        }

        if (filled($f['featured'] ?? null)) {
            $q->where('is_featured', filter_var($f['featured'], FILTER_VALIDATE_BOOLEAN));
        }

        if (filled($f['store'] ?? null)) {
            $q->whereHas('store', fn($w) => $w->where('uuid', strtolower($f['store'])));
        }

        $hal = $q->paginate((int) ($f['per_page'] ?? 15), ['*'], 'page', (int) ($f['page'] ?? 1));

        return ['items' => $hal->getCollection()->map(fn(Product $p) => $this->presentProduct($p))->values()->all(), 'meta' => $this->meta($hal)];
    }

    /** @return array<string, mixed> */
    public function productDetail(string $uuid): array
    {
        return $this->presentProduct($this->findProduct($uuid), true);
    }

    /** @return array<string, mixed> */
    public function featureProduct(User $admin, string $uuid): array
    {
        $p = $this->findProduct($uuid);

        if ($p->status !== Product::STATUS_ACTIVE) {
            $this->tolak('product', 'Hanya produk yang sedang tayang yang dapat dijadikan unggulan.');
        }

        if ($p->is_featured) {
            $this->tolak('product', 'Produk ini sudah menjadi produk unggulan.');
        }

        $maks = max(1, (int) config('admin.max_featured', self::MAKS_UNGGULAN));

        if (Product::query()->where('is_featured', true)->count() >= $maks) {
            $this->tolak('product', "Batas produk unggulan ({$maks}) sudah tercapai. Lepas salah satu terlebih dahulu.");
        }

        DB::transaction(function () use ($admin, $p) {
            $p->forceFill(['is_featured' => true])->save();

            $this->audit->record($admin, 'admin.product.featured', $p, []);
        });

        return $this->presentProduct($p->fresh(), true);
    }

    /** @return array<string, mixed> */
    public function unfeatureProduct(User $admin, string $uuid): array
    {
        $p = $this->findProduct($uuid);

        if (! $p->is_featured) {
            $this->tolak('product', 'Produk ini bukan produk unggulan.');
        }

        DB::transaction(function () use ($admin, $p) {
            $p->forceFill(['is_featured' => false])->save();

            $this->audit->record($admin, 'admin.product.unfeatured', $p, []);
        });

        return $this->presentProduct($p->fresh(), true);
    }

    /** @return array<string, mixed> */
    public function suspendProduct(User $admin, string $uuid, string $alasan): array
    {
        $p = $this->findProduct($uuid);

        if ($p->status === 'suspended') {
            $this->tolak('product', 'Produk ini sudah ditangguhkan.');
        }

        DB::transaction(function () use ($admin, $p, $alasan) {
            $awal = $p->status;

            $p->forceFill(['status' => 'suspended', 'is_featured' => false])->save();

            $this->audit->record($admin, 'admin.product.suspended', $p, ['reason' => $alasan, 'previous_status' => $awal]);
        });

        $p->loadMissing('store.owner');

        $this->notifikasi->notify($p->store?->owner, 'system', 'product.suspended', 'Produk ditangguhkan', Str::limit($p->name, 60, '...') . " ditangguhkan oleh admin. Alasan: {$alasan}", ['type' => 'product', 'id' => $p->uuid]);

        return $this->presentProduct($p->fresh(), true);
    }

    /** @return array<string, mixed> */
    public function restoreProduct(User $admin, string $uuid): array
    {
        $p = $this->findProduct($uuid);

        if ($p->status !== 'suspended') {
            $this->tolak('product', 'Produk ini tidak sedang ditangguhkan.');
        }

        $log    = $this->logTerakhir($p, ['admin.product.suspended']);
        $awal   = (string) (($log?->properties ?? [])['previous_status'] ?? '');
        $status = in_array($awal, ['active', 'inactive', 'draft'], true) ? $awal : 'inactive';

        DB::transaction(function () use ($admin, $p, $status) {
            $p->forceFill(['status' => $status])->save();

            $this->audit->record($admin, 'admin.product.restored', $p, ['restored_status' => $status]);
        });

        $p->loadMissing('store.owner');

        $this->notifikasi->notify($p->store?->owner, 'system', 'product.restored', 'Produk dipulihkan', Str::limit($p->name, 60, '...') . ' sudah dipulihkan.', ['type' => 'product', 'id' => $p->uuid]);

        return $this->presentProduct($p->fresh(), true);
    }

    // ---------------------------------------------------------------- LOG AUDIT

    /**
     * @param  array<string, mixed>  $f
     * @return array{items: array<int, array<string, mixed>>, meta: array<string, int>}
     */
    public function logs(array $f): array
    {
        $q = ActivityLog::query()->with(['user', 'subject'])->orderByDesc('id');

        if (filled($f['action'] ?? null)) {
            $q->whereRaw("lower(action) like ? escape '!'", [str_replace(['!', '%', '_'], ['!!', '!%', '!_'], mb_strtolower(trim($f['action']))) . '%']);
        }

        if (filled($f['user'] ?? null)) {
            $q->whereHas('user', fn($w) => $w->where('uuid', strtolower($f['user'])));
        }

        $tz = (string) config('app.timezone');

        if (filled($f['from'] ?? null)) {
            $q->where('created_at', '>=', Carbon::parse($f['from'] . ' 00:00:00', $tz)->startOfDay());
        }

        if (filled($f['to'] ?? null)) {
            $q->where('created_at', '<=', Carbon::parse($f['to'] . ' 00:00:00', $tz)->endOfDay());
        }

        $hal = $q->paginate((int) ($f['per_page'] ?? 20), ['*'], 'page', (int) ($f['page'] ?? 1));

        return [
            'items' => $hal->getCollection()->map(fn(ActivityLog $l) => [
                'id'         => (int) $l->id,
                'action'     => $l->action,
                'actor'      => $l->user === null ? null : ['id' => $l->user->uuid, 'name' => $l->user->name],
                'subject'    => $l->subject_type === null ? null : [
                    'type' => strtolower(class_basename($l->subject_type)),
                    'id'   => $l->subject?->uuid,
                    'name' => $l->subject?->name,
                ],
                // Hanya aksi moderasi yang menampilkan rincian: catatan lain (misalnya login) bisa memuat data pribadi.
                'properties' => str_starts_with((string) $l->action, 'admin.') ? $l->properties : null,
                'ip_address' => $l->ip_address,
                'created_at' => $this->iso($l->created_at),
            ])->values()->all(),
            'meta'  => $this->meta($hal),
        ];
    }

    // ---------------------------------------------------------------- PRIVAT

    /** @throws ValidationException */
    private function periksaHak(User $admin, User $target): void
    {
        if ($admin->is($target)) {
            $this->tolak('user', self::PESAN_DIRI_SENDIRI);
        }

        if ($target->hasRole(['admin', 'super_admin']) && ! $admin->hasRole('super_admin')) {
            $this->tolak('user', self::PESAN_HANYA_SUPER);
        }
    }

    /** @return array<string, mixed> */
    private function ubahToko(User $admin, Store $toko, string $status, string $aksi, ?string $alasan, string $jenis, string $judul, string $isi): array
    {
        DB::transaction(function () use ($admin, $toko, $status, $aksi, $alasan) {
            $awal = $toko->status;

            $toko->forceFill(['status' => $status])->save();

            $this->audit->record($admin, $aksi, $toko, array_filter(['reason' => $alasan, 'previous_status' => $awal, 'via_user' => false], fn($v) => $v !== null));
        });

        $toko->loadMissing('owner');

        if ($toko->owner !== null) {
            $this->notifikasi->notify($toko->owner, 'system', $jenis, $judul, $isi, ['type' => 'store', 'id' => $toko->uuid]);
        }

        return $this->presentStore($toko->fresh(), true);
    }

    private function logTerakhir(Model $subjek, array $aksi): ?ActivityLog
    {
        return ActivityLog::query()
            ->where('subject_type', $subjek->getMorphClass())
            ->where('subject_id', $subjek->getKey())
            ->whereIn('action', $aksi)
            ->orderByDesc('id')
            ->first();
    }

    /** @return array<int, array<string, mixed>> lima tindakan moderasi terakhir terhadap subjek ini */
    private function riwayat(Model $subjek): array
    {
        return ActivityLog::query()
            ->with('user')
            ->where('subject_type', $subjek->getMorphClass())
            ->where('subject_id', $subjek->getKey())
            ->where('action', 'like', 'admin.%')
            ->orderByDesc('id')
            ->limit(5)
            ->get()
            ->map(fn(ActivityLog $l) => [
                'action' => $l->action,
                'reason' => ($l->properties ?? [])['reason'] ?? null,
                'by'     => $l->user?->name,
                'at'     => $this->iso($l->created_at),
            ])->values()->all();
    }

    private function findUser(string $uuid): User
    {
        return User::query()->with('roles')->where('uuid', strtolower($uuid))->firstOrFail();
    }

    private function findStore(string $uuid): Store
    {
        return Store::query()->with('owner')->where('uuid', strtolower($uuid))->firstOrFail();
    }

    private function findProduct(string $uuid): Product
    {
        return Product::query()->with('store')->where('uuid', strtolower($uuid))->firstOrFail();
    }

    /** @return array<string, mixed> */
    private function presentUser(User $u): array
    {
        return [
            'id'             => $u->uuid,
            'name'           => $u->name,
            'email'          => $u->email,
            'phone'          => $u->phone,
            'status'         => $u->status,
            'roles'          => $u->roles->pluck('name')->sort()->values()->all(),
            'email_verified' => $u->email_verified_at !== null,
            'last_login_at'  => $this->iso($u->last_login_at),
            'created_at'     => $this->iso($u->created_at),
        ];
    }

    /** @return array<string, mixed> */
    private function presentUserDetail(User $u): array
    {
        $toko = Store::query()->where('owner_id', $u->id)->first();

        return $this->presentUser($u->loadMissing('roles')) + [
            'orders_count' => Order::query()->where('user_id', $u->id)->count(),
            'store'        => $toko === null ? null : ['id' => $toko->uuid, 'name' => $toko->name, 'slug' => $toko->slug, 'status' => $toko->status],
            'moderation'   => $this->riwayat($u),
        ];
    }

    /** @return array<string, mixed> */
    private function presentStore(Store $s, bool $detail = false): array
    {
        $s->loadMissing('owner');

        $umum = (float) Setting::getValue('marketplace.commission_rate', 5);
        $data = [
            'id'                        => $s->uuid,
            'name'                      => $s->name,
            'slug'                      => $s->slug,
            'status'                    => $s->status,
            'city'                      => $s->city,
            'owner'                     => ['id' => $s->owner?->uuid, 'name' => $s->owner?->name, 'email' => $s->owner?->email],
            'commission_rate'           => $s->commission_rate === null ? null : (float) $s->commission_rate,
            'effective_commission_rate' => $s->commission_rate === null ? $umum : (float) $s->commission_rate,
            'products_count'            => (int) ($s->products_count ?? $s->products()->count()),
            'rating_avg'                => (float) $s->rating_avg,
            'rating_count'              => (int) $s->rating_count,
            'followers_count'           => (int) $s->followers_count,
            'created_at'                => $this->iso($s->created_at),
        ];

        if (! $detail) {
            return $data;
        }

        $w = Wallet::query()->where('store_id', $s->id)->first();

        $data['owner']['phone'] = $s->owner?->phone;
        $data['orders_count']   = Order::query()->where('store_id', $s->id)->count();
        $data['wallet']         = ['available' => (int) ($w?->balance ?? 0), 'pending' => (int) ($w?->pending_balance ?? 0)];
        $data['moderation']     = $this->riwayat($s);

        return $data;
    }

    /** @return array<string, mixed> */
    private function presentProduct(Product $p, bool $detail = false): array
    {
        $p->loadMissing('store');

        $data = [
            'id'           => $p->uuid,
            'name'         => $p->name,
            'slug'         => $p->slug,
            'status'       => $p->status,
            'is_featured'  => (bool) $p->is_featured,
            'price_min'    => (int) $p->price_min,
            'price_max'    => (int) $p->price_max,
            'sold_count'   => (int) $p->sold_count,
            'rating_avg'   => (float) $p->rating_avg,
            'rating_count' => (int) $p->rating_count,
            'store'        => ['id' => $p->store?->uuid, 'name' => $p->store?->name, 'slug' => $p->store?->slug],
            'created_at'   => $this->iso($p->created_at),
        ];

        if (! $detail) {
            return $data;
        }

        $data['description']    = $p->description;
        $data['variants_count'] = $p->variants()->count();
        $data['moderation']     = $this->riwayat($p);

        return $data;
    }

    private function like(string $teks): string
    {
        return '%' . str_replace(['!', '%', '_'], ['!!', '!%', '!_'], mb_strtolower(trim($teks))) . '%';
    }

    /** @return array<string, int> */
    private function meta(LengthAwarePaginator $hal): array
    {
        return [
            'current_page' => $hal->currentPage(),
            'per_page'     => $hal->perPage(),
            'total'        => $hal->total(),
            'last_page'    => $hal->lastPage(),
        ];
    }

    private function iso(mixed $nilai): ?string
    {
        return $nilai === null ? null : Carbon::parse($nilai)->toIso8601String();
    }

    /** @throws ValidationException */
    private function tolak(string $field, string $pesan): never
    {
        throw ValidationException::withMessages([$field => [$pesan]]);
    }
}
