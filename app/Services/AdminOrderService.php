<?php

namespace App\Services;

use App\Models\CheckoutGroup;
use App\Models\Order;
use App\Models\Payment;
use App\Models\ProductVariant;
use App\Models\Refund;
use App\Models\User;
use App\Models\WebhookLog;
use App\Support\ReportRange;
use DateTimeInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/** Pesanan, pembayaran, dan log webhook untuk admin. */
class AdminOrderService
{
    /** Status yang masih boleh dibatalkan paksa. Yang sudah dikirim ditangani lewat komplain. */
    private const BISA_DIBATALKAN = [
        Order::STATUS_PAID,
        Order::STATUS_PROCESSING,
        Order::STATUS_PACKED,
    ];

    // ---------------------------------------------------------------- PESANAN

    /** @return array{items: array<int, array<string, mixed>>, meta: array<string, int>} */
    public function listOrders(array $f): array
    {
        $q = Order::query()->with(['store' => fn($s) => $s->withTrashed(), 'buyer']);

        if (! empty($f['status'])) {
            $q->where('status', $f['status']);
        }

        if (! empty($f['store'])) {
            $q->whereHas('store', fn($s) => $s->withTrashed()->where('uuid', $f['store']));
        }

        if (! empty($f['q'])) {
            $kata = $this->like((string) $f['q']);

            $q->where(function (Builder $w) use ($kata) {
                $w->where('number', 'like', $kata)
                    ->orWhereHas('buyer', fn($b) => $b->where('name', 'like', $kata)->orWhere('email', 'like', $kata))
                    ->orWhereHas('store', fn($s) => $s->withTrashed()->where('name', 'like', $kata));
            });
        }

        [$dari, $sampai] = ReportRange::batas($f['from'] ?? null, $f['to'] ?? null);

        if ($dari) {
            $q->where('created_at', '>=', $dari);
        }

        if ($sampai) {
            $q->where('created_at', '<=', $sampai);
        }

        $q->orderByDesc('id');

        return $this->halaman($q, $f, fn(Order $o) => $this->ringkasPesanan($o));
    }

    /** @return array<string, mixed> */
    public function detailPesanan(string $uuid): array
    {
        $o = Order::query()
            ->with([
                'store' => fn($s) => $s->withTrashed(),
                'buyer',
                'items',
                'statusHistories',
                'shipment',
                'refunds',
                'disputes',
                'checkoutGroup.payments',
            ])
            ->where('uuid', $uuid)
            ->firstOrFail();

        $disk = Storage::disk('public');
        $grup = $o->checkoutGroup;

        return $this->ringkasPesanan($o) + [
            'shipping_address'  => (array) $o->shipping_address,
            'courier_company'   => $o->courier_company,
            'courier_type'      => $o->courier_type,
            'shipping_etd'      => $o->shipping_etd,
            'total_weight_gram' => (int) $o->total_weight_gram,
            'buyer_note'        => $o->buyer_note,
            'delivered_at'      => $this->iso($o->delivered_at),
            'items'             => $o->items->map(fn($i) => [
                'product_name' => $i->product_name,
                'variant_name' => $i->variant_name,
                'options'      => $i->options,
                'image_url'    => $i->image_path ? $disk->url($i->image_path) : null,
                'price'        => (int) $i->price,
                'unit_price'   => (int) $i->unit_price,
                'quantity'     => (int) $i->quantity,
                'subtotal'     => (int) $i->subtotal,
            ])->values()->all(),
            'timeline'          => $o->statusHistories->map(fn($h) => [
                'from_status' => $h->from_status,
                'to_status'   => $h->to_status,
                'actor_type'  => $h->actor_type,
                'note'        => $h->note,
                'created_at'  => $this->iso($h->created_at),
            ])->values()->all(),
            'shipment'          => $o->shipment === null ? null : [
                'status'          => $o->shipment->status,
                'courier_company' => $o->shipment->courier_company,
                'courier_type'    => $o->shipment->courier_type,
                'waybill_id'      => $o->shipment->waybill_id,
                'tracking_id'     => $o->shipment->tracking_id,
            ],
            'checkout'          => $grup === null ? null : [
                'number'         => $grup->number,
                'status'         => $grup->status,
                'subtotal'       => (int) $grup->subtotal,
                'shipping_total' => (int) $grup->shipping_total,
                'discount_total' => (int) $grup->discount_total,
                'service_fee'    => (int) $grup->service_fee,
                'grand_total'    => (int) $grup->grand_total,
                'paid_at'        => $this->iso($grup->paid_at),
                'payments'       => $grup->payments->map(fn(Payment $p) => $this->ringkasPembayaran($p))->values()->all(),
            ],
            'refunds'           => $o->refunds->map(fn(Refund $r) => [
                'id'             => $r->uuid,
                'amount'         => (int) $r->amount,
                'status'         => $r->status,
                'method'         => $r->method,
                'reason'         => $r->reason,
                'reference'      => $r->reference,
                'failure_reason' => $r->failure_reason,
                'created_at'     => $this->iso($r->created_at),
                'processed_at'   => $this->iso($r->processed_at),
            ])->values()->all(),
            'disputes'          => $o->disputes->map(fn($d) => [
                'id'     => $d->uuid,
                'status' => $d->status,
            ])->values()->all(),
        ];
    }

    /**
     * Pembatalan paksa oleh admin: stok kembali, dana seller dibalik oleh hook keuangan,
     * dan pengembalian dana dicatat. Biaya layanan ikut dikembalikan jika setelah ini
     * seluruh pesanan dalam checkout menjadi batal.
     *
     * @return array<string, mixed>
     *
     * @throws ValidationException
     */
    public function cancel(User $admin, string $uuid, string $alasan): array
    {
        $uuidPesanan = DB::transaction(function () use ($admin, $uuid, $alasan) {
            $o = Order::query()->where('uuid', $uuid)->lockForUpdate()->firstOrFail();

            if (! in_array($o->status, self::BISA_DIBATALKAN, true)) {
                $this->reject('order', $this->alasanTidakBisa($o));
            }

            $o->transitionTo(
                Order::STATUS_CANCELLED,
                Order::ACTOR_ADMIN,
                $admin->id,
                Str::limit('Dibatalkan admin: ' . $alasan, 500, '')
            );

            foreach ($o->items()->get() as $item) {
                ProductVariant::query()->find($item->variant_id)?->adjustStock((int) $item->quantity, 'order_cancel', $o, $admin->id, 'Dibatalkan admin');
            }

            $semuaBatal = ! Order::query()
                ->where('checkout_group_id', $o->checkout_group_id)
                ->where('status', '!=', Order::STATUS_CANCELLED)
                ->exists();

            $biaya = $semuaBatal
                ? (int) CheckoutGroup::query()->whereKey($o->checkout_group_id)->value('service_fee')
                : 0;

            $refund = new Refund([
                'order_id' => $o->id,
                'amount'   => (int) $o->grand_total + $biaya,
                'method'   => Refund::METHOD_MANUAL,
                'reason'   => Str::limit('Dibatalkan admin: ' . $alasan, 250, ''),
            ]);
            $refund->save();

            return $o->uuid;
        });

        return $this->detailPesanan($uuidPesanan);
    }

    // ------------------------------------------------------------- PEMBAYARAN

    /** @return array{items: array<int, array<string, mixed>>, meta: array<string, int>} */
    public function listPayments(array $f): array
    {
        $q = Payment::query()->with('checkoutGroup.user');

        if (! empty($f['status'])) {
            $q->where('status', $f['status']);
        }

        if (! empty($f['method'])) {
            $q->where('payment_type', $f['method']);
        }

        if (! empty($f['q'])) {
            $kata = $this->like((string) $f['q']);

            $q->where(function (Builder $w) use ($kata) {
                $w->where('midtrans_order_id', 'like', $kata)
                    ->orWhereHas('checkoutGroup', fn($g) => $g->where('number', 'like', $kata));
            });
        }

        [$dari, $sampai] = ReportRange::batas($f['from'] ?? null, $f['to'] ?? null);

        if ($dari) {
            $q->where('created_at', '>=', $dari);
        }

        if ($sampai) {
            $q->where('created_at', '<=', $sampai);
        }

        $q->orderByDesc('id');

        return $this->halaman($q, $f, function (Payment $p) {
            $g = $p->checkoutGroup;

            return $this->ringkasPembayaran($p) + [
                'checkout' => $g === null ? null : [
                    'number'      => $g->number,
                    'status'      => $g->status,
                    'service_fee' => (int) $g->service_fee,
                    'grand_total' => (int) $g->grand_total,
                    'buyer'       => ['id' => $g->user?->uuid, 'name' => $g->user?->name, 'email' => $g->user?->email],
                ],
            ];
        });
    }

    // ---------------------------------------------------------------- WEBHOOK

    /** @return array{items: array<int, array<string, mixed>>, meta: array<string, int>} */
    public function listWebhookLogs(array $f): array
    {
        $q = WebhookLog::query();

        if (! empty($f['provider'])) {
            $q->where('provider', $f['provider']);
        }

        if (! empty($f['status'])) {
            $q->where('processing_status', $f['status']);
        }

        if (isset($f['valid']) && $f['valid'] !== '') {
            $q->where('is_valid', filter_var($f['valid'], FILTER_VALIDATE_BOOLEAN));
        }

        if (isset($f['needs_attention']) && filter_var($f['needs_attention'], FILTER_VALIDATE_BOOLEAN)) {
            $q->where(function (Builder $w) {
                $w->where('processing_status', WebhookLog::STATUS_FAILED)->orWhere('is_valid', false);
            });
        }

        if (! empty($f['q'])) {
            $q->where('external_id', 'like', $this->like((string) $f['q']));
        }

        [$dari, $sampai] = ReportRange::batas($f['from'] ?? null, $f['to'] ?? null);

        if ($dari) {
            $q->where('created_at', '>=', $dari);
        }

        if ($sampai) {
            $q->where('created_at', '<=', $sampai);
        }

        $q->orderByDesc('id');

        return $this->halaman($q, $f, fn(WebhookLog $l) => $this->ringkasLog($l));
    }

    /** @return array<string, mixed> */
    public function webhookLog(int $id): array
    {
        $l = WebhookLog::query()->findOrFail($id);

        return $this->ringkasLog($l) + [
            'payload' => Arr::except((array) $l->payload, ['signature_key']),
        ];
    }

    // ----------------------------------------------------------------- PRIVAT

    /** @return array<string, mixed> */
    private function ringkasPesanan(Order $o): array
    {
        return [
            'id'                => $o->uuid,
            'number'            => $o->number,
            'status'            => $o->status,
            'store'             => ['id' => $o->store?->uuid, 'name' => $o->store?->name, 'slug' => $o->store?->slug],
            'buyer'             => ['id' => $o->buyer?->uuid, 'name' => $o->buyer?->name, 'email' => $o->buyer?->email],
            'subtotal'          => (int) $o->subtotal,
            'shipping_cost'     => (int) $o->shipping_cost,
            'discount_total'    => (int) $o->discount_total,
            'grand_total'       => (int) $o->grand_total,
            'commission_rate'   => (float) $o->commission_rate,
            'commission_amount' => (int) $o->commission_amount,
            'created_at'        => $this->iso($o->created_at),
            'paid_at'           => $this->iso($o->paid_at),
            'completed_at'      => $this->iso($o->completed_at),
            'cancelled_at'      => $this->iso($o->cancelled_at),
            'can_cancel'        => in_array($o->status, self::BISA_DIBATALKAN, true),
        ];
    }

    /** @return array<string, mixed> */
    private function ringkasPembayaran(Payment $p): array
    {
        return [
            'id'                 => $p->uuid,
            'midtrans_order_id'  => $p->midtrans_order_id,
            'attempt'            => (int) $p->attempt,
            'status'             => $p->status,
            'transaction_status' => $p->transaction_status,
            'payment_type'       => $p->payment_type,
            'bank'               => $p->bank,
            'gross_amount'       => (int) $p->gross_amount,
            'expires_at'         => $this->iso($p->expires_at),
            'paid_at'            => $this->iso($p->paid_at),
            'created_at'         => $this->iso($p->created_at),
        ];
    }

    /** @return array<string, mixed> */
    private function ringkasLog(WebhookLog $l): array
    {
        return [
            'id'                => (int) $l->id,
            'provider'          => $l->provider,
            'event'             => $l->event,
            'external_id'       => $l->external_id,
            'is_valid'          => $l->is_valid,
            'processing_status' => $l->processing_status,
            'error'             => $l->error,
            'ip_address'        => $l->ip_address,
            'processed_at'      => $this->iso($l->processed_at),
            'created_at'        => $this->iso($l->created_at),
        ];
    }

    private function alasanTidakBisa(Order $o): string
    {
        return match (true) {
            $o->status === Order::STATUS_PENDING_PAYMENT => 'Pesanan belum dibayar. Pesanan seperti ini batal otomatis saat batas bayar habis atau saat pembeli menutup checkout.',
            in_array($o->status, [Order::STATUS_CANCELLED, Order::STATUS_REFUNDED], true) => "Pesanan sudah berstatus {$o->status}.",
            default => "Pesanan berstatus {$o->status} sudah dikirim atau selesai. Tangani lewat komplain dan refund.",
        };
    }

    /** @return array{items: array<int, array<string, mixed>>, meta: array<string, int>} */
    private function halaman(Builder $q, array $f, callable $peta): array
    {
        $per = min(100, max(1, (int) ($f['per_page'] ?? 20)));
        $p   = $q->paginate($per, ['*'], 'page', max(1, (int) ($f['page'] ?? 1)));

        return [
            'items' => collect($p->items())->map($peta)->values()->all(),
            'meta'  => [
                'page'      => $p->currentPage(),
                'per_page'  => $p->perPage(),
                'total'     => $p->total(),
                'last_page' => $p->lastPage(),
            ],
        ];
    }

    private function like(string $kata): string
    {
        return '%' . addcslashes(trim($kata), '%_\\') . '%';
    }

    private function iso(mixed $nilai): ?string
    {
        return $nilai instanceof DateTimeInterface ? Carbon::instance($nilai)->toIso8601String() : null;
    }

    private function reject(string $field, string $pesan): never
    {
        throw ValidationException::withMessages([$field => [$pesan]]);
    }
}
