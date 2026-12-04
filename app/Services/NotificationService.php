<?php

namespace App\Services;

use App\Jobs\SendPushNotification;
use App\Models\Conversation;
use App\Models\DeviceToken;
use App\Models\Dispute;
use App\Models\NotificationSetting;
use App\Models\Order;
use App\Models\OrderStatusHistory;
use App\Models\Product;
use App\Models\ProductQuestion;
use App\Models\ProductReview;
use App\Models\Refund;
use App\Models\Store;
use App\Models\StoreReview;
use App\Models\StoreStaff;
use App\Models\User;
use App\Models\Withdrawal;
use App\Support\MaskedName;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

/**
 * Notifikasi dalam aplikasi (tabel notifications bawaan Laravel) dan push lewat antrean.
 * Pemicu dibungkus penangkap kesalahan di tempat pemanggilannya: notifikasi tidak pernah menjatuhkan alur utama.
 */
class NotificationService
{
    private const LABEL = [
        'order'    => 'Pesanan',
        'payment'  => 'Pembayaran dan dana',
        'shipping' => 'Pengiriman',
        'chat'     => 'Chat, ulasan, dan pertanyaan',
        'promo'    => 'Promosi',
        'system'   => 'Informasi sistem',
    ];

    // -------------------------------------------------------------- PEMBUATAN

    /**
     * Menyimpan satu notifikasi dalam aplikasi dan menjadwalkan push-nya.
     *
     * @param  array<string, mixed>|null  $target  contoh: ['type' => 'order', 'id' => uuid]
     * @param  array<string, mixed>  $extra
     */
    public function notify(?User $user, string $category, string $type, string $title, string $body, ?array $target = null, array $extra = []): ?DatabaseNotification
    {
        try {
            if ($user === null || ! in_array($category, NotificationSetting::CATEGORIES, true)) {
                return null;
            }

            $n = DatabaseNotification::query()->create([
                'id'              => (string) Str::uuid(),
                'type'            => $type,
                'notifiable_type' => $user->getMorphClass(),
                'notifiable_id'   => $user->id,
                'data'            => array_merge(['category' => $category, 'title' => $title, 'body' => $body, 'target' => $target, 'count' => 1], $extra),
            ]);

            SendPushNotification::dispatch($n->id);

            return $n;
        } catch (Throwable $e) {
            Log::warning('Notifikasi gagal dibuat', ['jenis' => $type, 'kelas' => class_basename($e)]);

            return null;
        }
    }

    // ----------------------------------------------------------------- PEMICU

    /** Setiap perubahan status pesanan: siapa yang perlu tahu dan apa yang perlu mereka lakukan. */
    public function orderStatusChanged(OrderStatusHistory $h): void
    {
        $order = Order::query()->with(['store.owner', 'buyer', 'checkoutGroup'])->find($h->order_id);

        if ($order === null) {
            return;
        }

        $buyer  = $order->buyer;
        $owner  = $order->store?->owner;
        $nomor  = $order->number;
        $target = ['type' => 'order', 'id' => $order->uuid];

        switch ($h->to_status) {
            case Order::STATUS_PAID:
                $this->kirimKe($owner, 'order', 'order.new', 'Pesanan baru', "Pesanan {$nomor} sudah dibayar. Segera proses pesanan.", $target);

                // Satu pembayaran bisa mencakup beberapa pesanan: pembeli cukup diberi tahu sekali.
                if ($this->pertamaDalamGrup($order)) {
                    $grup = $order->checkoutGroup;

                    $this->kirimKe($buyer, 'payment', 'payment.received', 'Pembayaran diterima', "Pembayaran checkout {$grup?->number} berhasil.", ['type' => 'checkout', 'id' => $grup?->uuid]);
                }

                break;

            case Order::STATUS_PROCESSING:
                $this->kirimKe($buyer, 'order', 'order.processing', 'Pesanan diproses', "Penjual sedang memproses pesanan {$nomor}.", $target);

                break;

            case Order::STATUS_PACKED:
                $this->kirimKe($buyer, 'order', 'order.packed', 'Pesanan dikemas', "Pesanan {$nomor} sudah dikemas dan menunggu kurir.", $target);

                break;

            case Order::STATUS_SHIPPED:
                $this->kirimKe($buyer, 'shipping', 'shipping.shipped', 'Pesanan dikirim', "Pesanan {$nomor} sudah diserahkan ke kurir.", $target);

                break;

            case Order::STATUS_IN_TRANSIT:
                $this->kirimKe($buyer, 'shipping', 'shipping.in_transit', 'Pesanan dalam perjalanan', "Pesanan {$nomor} sedang dalam perjalanan.", $target);

                break;

            case Order::STATUS_DELIVERED:
                $this->kirimKe($buyer, 'shipping', 'shipping.delivered', 'Pesanan sudah sampai', "Pesanan {$nomor} sudah sampai. Konfirmasi penerimaan atau ajukan komplain dalam 7 hari.", $target);

                break;

            case Order::STATUS_COMPLETED:
                $this->kirimKe($owner, 'payment', 'finance.released', 'Dana pesanan bisa ditarik', "Dana pesanan {$nomor} sudah masuk ke saldo yang bisa ditarik.", $target);

                break;

            case Order::STATUS_CANCELLED:
                if ($h->actor_type === Order::ACTOR_ADMIN) {
                    $alasan   = trim(Str::after((string) $h->note, 'Dibatalkan admin:'));
                    $tambahan = $alasan !== '' ? " Alasan: {$alasan}." : '';
                    $dana     = $h->from_status !== Order::STATUS_PENDING_PAYMENT ? ' Dana Anda akan dikembalikan.' : '';

                    $this->kirimKe($buyer, 'order', 'order.cancelled_admin', 'Pesanan dibatalkan admin', "Pesanan {$nomor} dibatalkan oleh admin Nexora.{$tambahan}{$dana}", $target);
                    $this->kirimKe($owner, 'order', 'order.cancelled_admin', 'Pesanan dibatalkan admin', "Pesanan {$nomor} dibatalkan oleh admin Nexora.{$tambahan}", $target);

                    break;
                }
                if ($h->actor_type === Order::ACTOR_SELLER) {
                    $this->kirimKe($buyer, 'order', 'order.cancelled', 'Pesanan dibatalkan penjual', "Pesanan {$nomor} dibatalkan oleh penjual. Dana Anda akan dikembalikan.", $target);
                } elseif (
                    $h->actor_type === Order::ACTOR_SYSTEM
                    && $h->from_status === Order::STATUS_PENDING_PAYMENT
                    && $h->note === 'Batas waktu pembayaran habis'
                    && $this->pertamaDalamGrup($order)
                ) {
                    $grup = $order->checkoutGroup;

                    $this->kirimKe($buyer, 'payment', 'payment.expired', 'Pembayaran kedaluwarsa', "Checkout {$grup?->number} dibatalkan karena batas waktu pembayaran habis.", ['type' => 'checkout', 'id' => $grup?->uuid]);
                }

                break;
        }
    }

    /** Pesan chat baru: ke sisi lawan, dikelompokkan per percakapan selama belum dibaca. */
    public function chatMessage(Conversation $c, array $pesan, string $sisi): void
    {
        $c->loadMissing(['store.owner', 'buyer']);

        $teks      = trim((string) ($pesan['body'] ?? ''));
        $pratinjau = $teks !== '' ? Str::limit($teks, 60, '...') : 'Mengirim foto';

        if ($sisi === Conversation::SIDE_BUYER) {
            $judul    = MaskedName::of($c->buyer?->name);
            $penerima = $c->store === null ? collect() : $this->penerimaToko($c->store, Conversation::STAFF_PERMISSION);
        } else {
            $judul    = (string) ($c->store?->name ?? 'Toko');
            $penerima = collect([$c->buyer])->filter();
        }

        foreach ($penerima as $user) {
            $this->kumpulkanChat($user, $c, $judul, $pratinjau);
        }
    }

    /** Percakapan dibaca: notifikasi chat-nya ikut ditandai sudah dibaca. */
    public function chatRead(User $user, Conversation $c): void
    {
        $this->milik($user)
            ->where('type', 'chat.message')
            ->whereNull('read_at')
            ->where('data', 'like', '%"conversation_id":"' . $c->uuid . '"%')
            ->update(['read_at' => now()]);
    }

    public function disputeCreated(Dispute $d): void
    {
        $d->loadMissing(['order', 'store.owner']);

        $this->kirimKe($d->store?->owner, 'order', 'dispute.new', 'Komplain baru', "Pembeli mengajukan komplain untuk pesanan {$d->order?->number}. Tanggapi dalam 3 hari.", ['type' => 'dispute', 'id' => $d->uuid]);
    }

    public function disputeUpdated(Dispute $d): void
    {
        $d->loadMissing(['order', 'buyer', 'store.owner']);

        $nomor  = $d->order?->number;
        $target = ['type' => 'dispute', 'id' => $d->uuid];

        if ($d->wasChanged('seller_decision') && $d->seller_decision !== null) {
            $this->kirimKe($d->buyer, 'order', 'dispute.response', 'Tanggapan penjual', "Penjual menanggapi komplain pesanan {$nomor}.", $target);
        }

        if (! $d->wasChanged('status')) {
            return;
        }

        switch ($d->status) {
            case Dispute::STATUS_UNDER_REVIEW:
                $this->kirimKe($d->buyer, 'order', 'dispute.review', 'Komplain ditinjau', "Komplain pesanan {$nomor} sedang ditinjau admin.", $target);

                break;

            case Dispute::STATUS_APPROVED:
                $this->kirimKe($d->buyer, 'order', 'dispute.approved', 'Komplain disetujui', "Komplain pesanan {$nomor} disetujui. Dana Anda akan dikembalikan.", $target);
                $this->kirimKe($d->store?->owner, 'order', 'dispute.approved', 'Komplain disetujui admin', "Komplain pesanan {$nomor} disetujui admin.", $target);

                break;

            case Dispute::STATUS_REJECTED:
                $this->kirimKe($d->buyer, 'order', 'dispute.rejected', 'Komplain ditolak', "Komplain pesanan {$nomor} ditolak. Lihat alasannya di aplikasi.", $target);
                $this->kirimKe($d->store?->owner, 'order', 'dispute.rejected', 'Komplain ditolak admin', "Komplain pesanan {$nomor} ditolak admin.", $target);

                break;
        }
    }

    public function refundUpdated(Refund $r): void
    {
        if (! $r->wasChanged('status') || $r->status !== Refund::STATUS_COMPLETED) {
            return;
        }

        $r->loadMissing('order.buyer');

        $this->kirimKe($r->order?->buyer, 'payment', 'refund.completed', 'Dana dikembalikan', "Pengembalian dana untuk pesanan {$r->order?->number} sudah diproses.", ['type' => 'order', 'id' => $r->order?->uuid]);
    }

    public function withdrawalUpdated(Withdrawal $w): void
    {
        if (! $w->wasChanged('status')) {
            return;
        }

        $w->loadMissing(['requester', 'store.owner']);

        $penerima = $w->requester ?? $w->store?->owner;
        $target   = ['type' => 'withdrawal', 'id' => $w->uuid];

        match ($w->status) {
            Withdrawal::STATUS_APPROVED => $this->kirimKe($penerima, 'payment', 'withdrawal.approved', 'Penarikan disetujui', 'Pengajuan penarikan dana Anda disetujui.', $target),
            Withdrawal::STATUS_PAID     => $this->kirimKe($penerima, 'payment', 'withdrawal.paid', 'Penarikan dibayar', 'Dana penarikan sudah ditransfer ke rekening Anda.', $target),
            Withdrawal::STATUS_REJECTED => $this->kirimKe($penerima, 'payment', 'withdrawal.rejected', 'Penarikan ditolak', 'Pengajuan penarikan ditolak dan dana dikembalikan ke saldo Anda.', $target),
            default                     => null,
        };
    }

    public function reviewCreated(ProductReview $r): void
    {
        $produk = Product::withTrashed()->with('store.owner')->find($r->product_id);

        if ($produk === null) {
            return;
        }

        $this->kirimKe($produk->store?->owner, 'chat', 'review.new', 'Ulasan baru', "{$r->rating} bintang untuk " . Str::limit($produk->name, 60, '...') . '.', ['type' => 'product', 'id' => $produk->uuid]);
    }

    public function reviewUpdated(ProductReview $r): void
    {
        if (! $r->wasChanged('seller_reply') || $r->seller_reply === null) {
            return;
        }

        $produk = Product::withTrashed()->find($r->product_id);

        $this->kirimKe(User::query()->find($r->user_id), 'chat', 'review.reply', 'Penjual membalas ulasan Anda', Str::limit((string) $produk?->name, 60, '...'), ['type' => 'product', 'id' => $produk?->uuid]);
    }

    public function storeReviewCreated(StoreReview $r): void
    {
        $toko = Store::query()->with('owner')->find($r->store_id);

        $this->kirimKe($toko?->owner, 'chat', 'review.store', 'Ulasan toko baru', "{$r->rating} bintang untuk toko Anda.", ['type' => 'store', 'id' => $toko?->uuid]);
    }

    public function questionCreated(ProductQuestion $q): void
    {
        $produk = Product::withTrashed()->with('store.owner')->find($q->product_id);

        if ($produk === null) {
            return;
        }

        $this->kirimKe($produk->store?->owner, 'chat', 'question.new', 'Pertanyaan baru', Str::limit($q->question, 60, '...'), ['type' => 'product', 'id' => $produk->uuid]);
    }

    public function questionUpdated(ProductQuestion $q): void
    {
        if (! $q->wasChanged('answer') || $q->answer === null) {
            return;
        }

        $produk = Product::withTrashed()->find($q->product_id);

        $this->kirimKe(User::query()->find($q->user_id), 'chat', 'question.answered', 'Pertanyaan Anda dijawab', Str::limit((string) $produk?->name, 60, '...'), ['type' => 'product', 'id' => $produk?->uuid]);
    }

    // -------------------------------------------------------------------- API

    /**
     * @param  array<string, mixed>  $filter
     * @return array{items: array<int, array<string, mixed>>, meta: array<string, int>}
     */
    public function list(User $user, array $filter): array
    {
        $q = $this->milik($user)->orderByDesc('created_at')->orderByDesc('updated_at')->orderByDesc('id');

        if (filled($filter['category'] ?? null)) {
            $q->where('data', 'like', '%"category":"' . $filter['category'] . '"%');
        }

        if (filter_var($filter['unread'] ?? false, FILTER_VALIDATE_BOOLEAN)) {
            $q->whereNull('read_at');
        }

        $hal = $q->paginate((int) ($filter['per_page'] ?? 15), ['*'], 'page', (int) ($filter['page'] ?? 1));

        return [
            'items' => $hal->getCollection()->map(fn(DatabaseNotification $n) => $this->present($n))->values()->all(),
            'meta'  => [
                'current_page' => $hal->currentPage(),
                'per_page'     => $hal->perPage(),
                'total'        => $hal->total(),
                'last_page'    => $hal->lastPage(),
            ],
        ];
    }

    /** @return array{total: int, by_category: array<string, int>} */
    public function unreadCount(User $user): array
    {
        $per = [];

        foreach (NotificationSetting::CATEGORIES as $kategori) {
            $per[$kategori] = $this->milik($user)->whereNull('read_at')->where('data', 'like', '%"category":"' . $kategori . '"%')->count();
        }

        return ['total' => $this->milik($user)->whereNull('read_at')->count(), 'by_category' => $per];
    }

    /** Milik pengguna ini. Milik orang lain atau tidak ada: 404. */
    public function markRead(User $user, string $id): array
    {
        $n = $this->milik($user)->where('id', strtolower($id))->firstOrFail();

        if ($n->read_at === null) {
            $n->forceFill(['read_at' => now()])->save();
        }

        return $this->present($n->fresh());
    }

    /** @return array{marked: int} */
    public function markAllRead(User $user, ?string $category): array
    {
        $q = $this->milik($user)->whereNull('read_at');

        if ($category !== null && $category !== '') {
            $q->where('data', 'like', '%"category":"' . $category . '"%');
        }

        return ['marked' => (int) $q->update(['read_at' => now()])];
    }

    public function delete(User $user, string $id): void
    {
        $this->milik($user)->where('id', strtolower($id))->firstOrFail()->delete();
    }

    /** @return array<int, array<string, mixed>> */
    public function settings(User $user): array
    {
        return array_map(fn(string $kategori) => [
            'category'      => $kategori,
            'label'         => self::LABEL[$kategori],
            'push_enabled'  => NotificationSetting::channelEnabled($user->id, $kategori, NotificationSetting::CHANNEL_PUSH),
            'email_enabled' => NotificationSetting::channelEnabled($user->id, $kategori, NotificationSetting::CHANNEL_EMAIL),
        ], NotificationSetting::CATEGORIES);
    }

    /**
     * Mengubah pengaturan per kategori. Saluran yang tidak disebut tetap seperti semula,
     * dan baris baru dimulai dari nilai bawaan kategorinya.
     *
     * @param  array<int, array<string, mixed>>  $items
     * @return array<int, array<string, mixed>>
     */
    public function updateSettings(User $user, array $items): array
    {
        DB::transaction(function () use ($user, $items) {
            foreach ($items as $item) {
                $kategori = (string) $item['category'];

                $baris = NotificationSetting::query()->firstOrNew(['user_id' => $user->id, 'category' => $kategori]);

                if (! $baris->exists) {
                    $baris->push_enabled  = NotificationSetting::channelEnabled($user->id, $kategori, NotificationSetting::CHANNEL_PUSH);
                    $baris->email_enabled = NotificationSetting::channelEnabled($user->id, $kategori, NotificationSetting::CHANNEL_EMAIL);
                }

                if (array_key_exists('push_enabled', $item)) {
                    $baris->push_enabled = filter_var($item['push_enabled'], FILTER_VALIDATE_BOOLEAN);
                }

                if (array_key_exists('email_enabled', $item)) {
                    $baris->email_enabled = filter_var($item['email_enabled'], FILTER_VALIDATE_BOOLEAN);
                }

                $baris->save();
            }
        });

        return $this->settings($user);
    }

    /**
     * Mendaftarkan token perangkat. Token yang sebelumnya milik akun lain dipindahkan ke pengguna ini
     * (perangkat dipakai bergantian). Perangkat terlama dihapus bila melebihi batas.
     *
     * @param  array<string, mixed>  $data
     * @return array{created: bool, devices: int}
     */
    public function registerDevice(User $user, array $data): array
    {
        $isi = [
            'user_id'      => $user->id,
            'platform'     => $data['platform'],
            'device_name'  => $data['device_name'] ?? null,
            'last_used_at' => now(),
        ];

        $baru = false;

        try {
            $baru = $this->simpanPerangkat((string) $data['token'], $isi);
        } catch (UniqueConstraintViolationException) {
            $this->simpanPerangkat((string) $data['token'], $isi);
        }

        $maks = max(1, (int) config('push.max_devices', 10));
        $ids  = DeviceToken::query()->where('user_id', $user->id)->orderByDesc('last_used_at')->orderByDesc('id')->pluck('id');

        if ($ids->count() > $maks) {
            DeviceToken::query()->whereIn('id', $ids->slice($maks)->values())->delete();
        }

        return ['created' => $baru, 'devices' => DeviceToken::query()->where('user_id', $user->id)->count()];
    }

    /** Mencabut token milik pengguna ini. Selalu berhasil, termasuk bila token tidak ada atau milik orang lain. */
    public function removeDevice(User $user, string $token): void
    {
        DeviceToken::query()->where('user_id', $user->id)->where('token', $token)->delete();
    }

    /** @return array<string, mixed> */
    public function present(DatabaseNotification $n): array
    {
        $d = (array) $n->data;

        return [
            'id'         => $n->id,
            'type'       => $n->type,
            'category'   => $d['category'] ?? null,
            'title'      => $d['title'] ?? null,
            'body'       => $d['body'] ?? null,
            'target'     => $d['target'] ?? null,
            'count'      => (int) ($d['count'] ?? 1),
            'read_at'    => $this->iso($n->read_at),
            'created_at' => $this->iso($n->created_at),
        ];
    }

    // ---------------------------------------------------------------- PRIVAT

    /** @param  array<string, mixed>  $isi */
    private function simpanPerangkat(string $token, array $isi): bool
    {
        $d = DeviceToken::query()->where('token', $token)->first() ?? new DeviceToken(['token' => $token]);

        $baru = ! $d->exists;

        $d->forceFill($isi)->save();

        return $baru;
    }

    private function kumpulkanChat(User $user, Conversation $c, string $judul, string $pratinjau): void
    {
        $ada = $this->milik($user)
            ->where('type', 'chat.message')
            ->whereNull('read_at')
            ->where('data', 'like', '%"conversation_id":"' . $c->uuid . '"%')
            ->first();

        if ($ada === null) {
            $this->notify($user, 'chat', 'chat.message', $judul, $pratinjau, ['type' => 'conversation', 'id' => $c->uuid], ['conversation_id' => $c->uuid]);

            return;
        }

        $d          = (array) $ada->data;
        $d['title'] = $judul;
        $d['body']  = $pratinjau;
        $d['count'] = (int) ($d['count'] ?? 1) + 1;

        $ada->forceFill(['data' => $d, 'created_at' => now(), 'updated_at' => now()])->save();

        try {
            SendPushNotification::dispatch($ada->id);
        } catch (Throwable $e) {
            Log::warning('Push chat gagal dijadwalkan', ['kelas' => class_basename($e)]);
        }
    }

    /** Pemilik toko, ditambah staff aktif yang punya izin tertentu. */
    private function penerimaToko(Store $toko, ?string $izin): Collection
    {
        $users = collect([$toko->owner]);

        if ($izin !== null) {
            $ids = StoreStaff::query()
                ->where('store_id', $toko->id)
                ->where('status', 'active')
                ->get()
                ->filter(fn($s) => in_array($izin, $s->permissions ?? [], true))
                ->pluck('user_id');

            if ($ids->isNotEmpty()) {
                $users = $users->concat(User::query()->whereIn('id', $ids)->get());
            }
        }

        return $users->filter()->unique('id')->values();
    }

    private function pertamaDalamGrup(Order $o): bool
    {
        return (int) Order::query()->where('checkout_group_id', $o->checkout_group_id)->min('id') === (int) $o->id;
    }

    /** @param  array<string, mixed>|null  $target */
    private function kirimKe(?User $user, string $kategori, string $type, string $judul, string $isi, ?array $target = null): void
    {
        if ($user !== null) {
            $this->notify($user, $kategori, $type, $judul, $isi, $target);
        }
    }

    private function milik(User $user): Builder
    {
        return DatabaseNotification::query()->where('notifiable_type', $user->getMorphClass())->where('notifiable_id', $user->id);
    }

    private function iso(mixed $nilai): ?string
    {
        return $nilai === null ? null : Carbon::parse($nilai)->toIso8601String();
    }
}
