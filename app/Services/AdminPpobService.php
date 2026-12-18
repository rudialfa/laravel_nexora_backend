<?php

namespace App\Services;

use App\Jobs\ProcessPpobOrder;
use App\Models\PpobOrder;
use App\Models\PpobProduct;
use App\Models\User;
use App\Services\Iak\CheckStatusService;
use App\Support\ReportRange;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Throwable;

/** Pengelolaan layanan digital (PPOB) untuk admin: ringkasan, pesanan, refund, dan produk. */
class AdminPpobService
{
    // ------------------------------------------------------------- RINGKASAN

    /** @return array<string, mixed> */
    public function summary(): array
    {
        $refund = PpobOrder::query()->where('refund_status', PpobOrder::REFUND_PENDING);
        $sukses = PpobOrder::query()->where('status', PpobOrder::STATUS_SUCCESS);
        $aktif  = PpobProduct::query()->where('status', 'active');

        return [
            'orders_by_status' => PpobOrder::query()->selectRaw('status, count(*) as c')->groupBy('status')->pluck('c', 'status')->map(fn ($c) => (int) $c)->all(),
            'refund_pending'   => ['count' => (clone $refund)->count(), 'amount' => (int) (clone $refund)->sum('refund_amount')],
            'iak_balance'      => $this->iakBalance(),
            'stuck_processing' => PpobOrder::query()->where('status', PpobOrder::STATUS_PROCESSING)->where('topup_attempted_at', '<=', now()->subMinutes(15))->count(),
            'success'          => [
                'count'  => (clone $sukses)->count(),
                'sales'  => (int) (clone $sukses)->sum('gross_amount'),
                'margin' => (int) (clone $sukses)->selectRaw('coalesce(sum(cast(price as signed) - cast(base_price as signed)), 0) as m')->value('m'),
            ],
            'products'         => [
                'sellable'           => PpobProduct::query()->sellable()->whereIn('type', (array) config('ppob.enabled_types', []))->count(),
                'active_without_price' => (clone $aktif)->whereNull('price')->count(),
                'price_not_above_cost' => (clone $aktif)->whereNotNull('price')->whereColumn('price', '<=', 'base_price')->count(),
            ],
        ];
    }

    // --------------------------------------------------------------- PESANAN

    /** @return array{items: array<int, array<string, mixed>>, meta: array<string, int>} */
    public function listOrders(array $f): array
    {
        $q = PpobOrder::query()->with('user')->orderByDesc('id');

        if (filled($f['status'] ?? null)) {
            $q->where('status', $f['status']);
        }

        if (filled($f['refund_status'] ?? null)) {
            $q->where('refund_status', $f['refund_status']);
        }

        if (isset($f['stuck']) && filter_var($f['stuck'], FILTER_VALIDATE_BOOLEAN)) {
            $q->where('status', PpobOrder::STATUS_PROCESSING)->where('topup_attempted_at', '<=', now()->subMinutes(15));
        }

        if (filled($f['q'] ?? null)) {
            $kata = '%' . addcslashes(trim((string) $f['q']), '%_\\') . '%';

            $q->where(function (Builder $w) use ($kata) {
                $w->where('number', 'like', $kata)
                    ->orWhere('ref_id', 'like', $kata)
                    ->orWhere('customer_id', 'like', $kata)
                    ->orWhereHas('user', fn ($u) => $u->where('email', 'like', $kata)->orWhere('name', 'like', $kata));
            });
        }

        [$dari, $sampai] = ReportRange::batas($f['from'] ?? null, $f['to'] ?? null);

        if ($dari) {
            $q->where('created_at', '>=', $dari);
        }

        if ($sampai) {
            $q->where('created_at', '<=', $sampai);
        }

        $h = $q->paginate(min(100, max(1, (int) ($f['per_page'] ?? 20))), ['*'], 'page', max(1, (int) ($f['page'] ?? 1)));

        return [
            'items' => collect($h->items())->map(fn (PpobOrder $o) => $this->ringkas($o))->values()->all(),
            'meta'  => ['current_page' => $h->currentPage(), 'per_page' => $h->perPage(), 'total' => $h->total(), 'last_page' => $h->lastPage()],
        ];
    }

    /** @return array<string, mixed> */
    public function detail(string $uuid): array
    {
        $o = PpobOrder::query()->with(['user', 'product'])->where('uuid', $uuid)->firstOrFail();

        $iak = (array) (is_array($o->iak_response['data'] ?? null) ? $o->iak_response['data'] : ($o->iak_response ?? []));
        $pemroses = $o->refund_processed_by ? User::query()->find($o->refund_processed_by) : null;

        return $this->ringkas($o) + [
            'ref_id'       => $o->ref_id,
            'sn'           => $o->sn,
            'failure_reason' => $o->failure_reason,
            'payment'      => [
                'method'            => $o->payment_type,
                'bank'              => $o->bank,
                'va_number'         => $o->va_number,
                'midtrans_order_id' => $o->midtrans_order_id,
                'expires_at'        => $o->payment_expires_at?->toIso8601String(),
            ],
            // Saldo deposit IAK ("balance") dan tanda tangan tidak pernah ditampilkan.
            'iak'          => Arr::only($iak, ['rc', 'status', 'message', 'tr_id', 'price']),
            'topup_attempted_at' => $o->topup_attempted_at?->toIso8601String(),
            'last_checked_at'    => $o->last_checked_at?->toIso8601String(),
            'refund_detail' => [
                'status'         => $o->refund_status,
                'amount'         => (int) $o->refund_amount,
                'reference'      => $o->refund_reference,
                'refunded_at'    => $o->refunded_at?->toIso8601String(),
                'processed_by'   => $pemroses?->name,
                'failure_reason' => $o->refund_failure_reason,
            ],
        ];
    }

    /** Periksa ulang pesanan macet ke IAK (atau kirim ulang pesanan terbayar yang belum diklaim). */
    public function recheck(string $uuid): array
    {
        $o = PpobOrder::query()->where('uuid', $uuid)->firstOrFail();

        if ($o->status === PpobOrder::STATUS_PAID && $o->topup_attempted_at === null) {
            ProcessPpobOrder::dispatch($o->id);

            return $this->detail($uuid);
        }

        if ($o->status !== PpobOrder::STATUS_PROCESSING) {
            $this->reject('order', 'Hanya pesanan yang sedang diproses yang bisa diperiksa ulang.');
        }

        try {
            $res = app(CheckStatusService::class)->check((string) $o->ref_id);
        } catch (Throwable $e) {
            report($e);

            $this->reject('order', 'Gagal menghubungi IAK. Coba lagi sebentar.');
        }

        app(PpobService::class)->applyIak($o->id, (array) $res);

        return $this->detail($uuid);
    }

    /** Admin sudah mengembalikan dana ke pembeli. Boleh dari pending atau (ulang) dari failed. */
    public function completeRefund(User $admin, string $uuid, string $referensi): array
    {
        DB::transaction(function () use ($admin, $uuid, $referensi) {
            $o = PpobOrder::query()->where('uuid', $uuid)->lockForUpdate()->firstOrFail();

            if (! in_array($o->refund_status, [PpobOrder::REFUND_PENDING, PpobOrder::REFUND_FAILED], true)) {
                $this->reject('refund', 'Pesanan ini tidak punya pengembalian dana yang menunggu.');
            }

            $o->forceFill([
                'refund_status'         => PpobOrder::REFUND_COMPLETED,
                'refund_reference'      => $referensi,
                'refunded_at'           => now(),
                'refund_processed_by'   => $admin->id,
                'refund_failure_reason' => null,
            ])->save();
        });

        return $this->detail($uuid);
    }

    /** Mencoba refund ulang ke Midtrans untuk satu pesanan. Hasilnya dibaca dari detail pesanan dan pesan retry_message. */
    public function retryRefund(string $uuid): array
    {
        $o = PpobOrder::query()->where('uuid', $uuid)->firstOrFail();

        if (! in_array($o->refund_status, [PpobOrder::REFUND_PENDING, PpobOrder::REFUND_FAILED], true)) {
            $this->reject('refund', 'Pesanan ini tidak punya pengembalian dana yang menunggu.');
        }

        \Illuminate\Support\Facades\Artisan::call('ppob:auto-refund', ['--uuid' => $uuid, '--force' => true]);
        $baris = collect(preg_split('/\R/', trim(\Illuminate\Support\Facades\Artisan::output())))->filter()->last();

        return $this->detail($uuid) + ['retry_message' => (string) $baris];
    }

    /** Saldo deposit IAK dari pemeriksaan terakhir (ppob:check-balance), atau null bila belum pernah diperiksa. */
    private function iakBalance(): ?array
    {
        $c = \Illuminate\Support\Facades\Cache::get('ppob.iak_balance');

        if (! is_array($c) || ! isset($c['balance'])) {
            return null;
        }

        $batas = (int) config('ppob_ops.low_balance', 100000);

        return [
            'balance'    => (int) $c['balance'],
            'checked_at' => $c['checked_at'] ?? null,
            'threshold'  => $batas,
            'low'        => (int) $c['balance'] < $batas,
        ];
    }

    /** Pengembalian dana gagal diproses. Alasan wajib diisi. */
    public function failRefund(User $admin, string $uuid, string $alasan): array
    {
        DB::transaction(function () use ($admin, $uuid, $alasan) {
            $o = PpobOrder::query()->where('uuid', $uuid)->lockForUpdate()->firstOrFail();

            if ($o->refund_status !== PpobOrder::REFUND_PENDING) {
                $this->reject('refund', 'Hanya pengembalian dana yang menunggu yang bisa ditandai gagal.');
            }

            $o->forceFill([
                'refund_status'         => PpobOrder::REFUND_FAILED,
                'refund_failure_reason' => $alasan,
                'refund_processed_by'   => $admin->id,
            ])->save();
        });

        return $this->detail($uuid);
    }

    // ---------------------------------------------------------------- PRODUK

    /** @return array{items: array<int, array<string, mixed>>, meta: array<string, int>} */
    public function listProducts(array $f): array
    {
        $q = PpobProduct::query()->orderBy('type')->orderBy('brand')->orderBy('base_price');

        foreach (['type', 'brand', 'status'] as $kolom) {
            if (filled($f[$kolom] ?? null)) {
                $q->where($kolom, $f[$kolom]);
            }
        }

        if (isset($f['visible']) && $f['visible'] !== '') {
            $q->where('is_visible', filter_var($f['visible'], FILTER_VALIDATE_BOOLEAN));
        }

        if (filled($f['price_state'] ?? null)) {
            match ($f['price_state']) {
                'none'  => $q->whereNull('price'),
                'below' => $q->whereNotNull('price')->whereColumn('price', '<=', 'base_price'),
                default => $q->whereNotNull('price')->whereColumn('price', '>', 'base_price'),
            };
        }

        if (filled($f['q'] ?? null)) {
            $kata = '%' . addcslashes(trim((string) $f['q']), '%_\\') . '%';
            $q->where(fn ($w) => $w->where('name', 'like', $kata)->orWhere('brand', 'like', $kata)->orWhere('product_code', 'like', $kata));
        }

        $h = $q->paginate(min(100, max(1, (int) ($f['per_page'] ?? 50))), ['*'], 'page', max(1, (int) ($f['page'] ?? 1)));

        return [
            'items' => collect($h->items())->map(fn (PpobProduct $p) => $this->ringkasProduk($p))->values()->all(),
            'meta'  => ['current_page' => $h->currentPage(), 'per_page' => $h->perPage(), 'total' => $h->total(), 'last_page' => $h->lastPage()],
        ];
    }

    /** @param  array<string, mixed>  $d  price (nullable) dan/atau is_visible */
    public function updateProduct(string $uuid, array $d): array
    {
        $p = PpobProduct::query()->where('uuid', $uuid)->firstOrFail();

        if (array_key_exists('price', $d)) {
            if ($d['price'] === null) {
                $p->price = null;
            } else {
                if ((int) $d['price'] <= (int) $p->base_price) {
                    $this->reject('price', 'Harga jual harus di atas harga modal (Rp' . number_format((int) $p->base_price, 0, ',', '.') . ').');
                }

                $p->price = (int) $d['price'];
            }
        }

        if (array_key_exists('is_visible', $d)) {
            $p->is_visible = (bool) $d['is_visible'];
        }

        $p->save();

        return $this->ringkasProduk($p->fresh());
    }

    // --------------------------------------------------------------- PRIVAT

    /** @return array<string, mixed> */
    private function ringkas(PpobOrder $o): array
    {
        return [
            'id'             => $o->uuid,
            'number'         => $o->number,
            'status'         => $o->status,
            'payment_status' => $o->payment_status,
            'product'        => ['code' => $o->product_code, 'name' => $o->product_name, 'type' => $o->type, 'brand' => $o->brand],
            'customer_id'    => $o->customer_id,
            'base_price'     => (int) $o->base_price,
            'price'          => (int) $o->price,
            'service_fee'    => (int) $o->service_fee,
            'gross_amount'   => (int) $o->gross_amount,
            'margin'         => (int) $o->price - (int) $o->base_price,
            'buyer'          => ['id' => $o->user?->uuid, 'name' => $o->user?->name, 'email' => $o->user?->email],
            'refund'         => $o->refund_status === PpobOrder::REFUND_NONE ? null : ['status' => $o->refund_status, 'amount' => (int) $o->refund_amount],
            'minutes_processing' => ($o->status === PpobOrder::STATUS_PROCESSING && $o->topup_attempted_at !== null) ? (int) $o->topup_attempted_at->diffInMinutes(now()) : null,
            'created_at'     => $o->created_at?->toIso8601String(),
            'paid_at'        => $o->paid_at?->toIso8601String(),
            'completed_at'   => $o->completed_at?->toIso8601String(),
        ];
    }

    /** @return array<string, mixed> */
    private function ringkasProduk(PpobProduct $p): array
    {
        $harga = $p->price === null ? null : (int) $p->price;

        return [
            'id'         => $p->uuid,
            'code'       => $p->product_code,
            'type'       => $p->type,
            'brand'      => $p->brand,
            'name'       => $p->name,
            'base_price' => (int) $p->base_price,
            'price'      => $harga,
            'margin'     => $harga === null ? null : $harga - (int) $p->base_price,
            'status'     => $p->status,
            'is_visible' => (bool) $p->is_visible,
            'sellable'   => $p->status === 'active' && (bool) $p->is_visible && $harga !== null && $harga > (int) $p->base_price,
            'synced_at'  => $p->synced_at?->toIso8601String(),
        ];
    }

    /** @throws ValidationException */
    private function reject(string $field, string $pesan): never
    {
        throw ValidationException::withMessages([$field => [$pesan]]);
    }
}