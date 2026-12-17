<?php

namespace App\Services;

use App\Exceptions\MidtransException;
use App\Jobs\ProcessPpobOrder;
use App\Models\Payment;
use App\Models\PpobInquiry;
use App\Models\PpobOrder;
use App\Models\PpobProduct;
use App\Models\Setting;
use App\Models\User;
use App\Models\WebhookLog;
use App\Services\Iak\CheckStatusService;
use App\Services\Iak\PostpaidService;
use App\Services\Iak\TopUpService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Layanan digital (pulsa, data, PLN, e-wallet): katalog, pesanan, pembayaran Midtrans,
 * top-up IAK, cek status, dan pencatatan refund. Dibayar per pesanan, tanpa dompet.
 */
class PpobService
{
    public function __construct(private readonly MidtransService $midtrans) {}

    // ------------------------------------------------------------- SAKLAR

    public function enabled(): bool
    {
        return (bool) config('ppob_orders.enabled');
    }

    public function ensureEnabled(): void
    {
        if (! $this->enabled()) {
            abort(503, 'Layanan digital belum tersedia.');
        }
    }

    /** @return array<int, string> */
    private function jenisAktif(): array
    {
        return (array) config('ppob.enabled_types', []);
    }

    // ------------------------------------------------------------- KATALOG

    /** @return array{items: array<int, array<string, mixed>>, meta: array<string, int>} */
    public function catalog(array $f): array
    {
        $q = PpobProduct::query()->sellable()->whereIn('type', $this->jenisAktif());

        if (filled($f['type'] ?? null)) {
            $q->where('type', $f['type']);
        }

        if (filled($f['brand'] ?? null)) {
            $q->where('brand', $f['brand']);
        }

        if (filled($f['category'] ?? null)) {
            $q->where('category', $f['category']);
        }

        if (filled($f['q'] ?? null)) {
            $like = '%' . addcslashes(trim((string) $f['q']), '%_\\') . '%';
            $q->where(fn ($w) => $w->where('name', 'like', $like)->orWhere('brand', 'like', $like));
        }

        $q->orderBy('type')->orderBy('brand')->orderBy('price');

        $h = $q->paginate(min(100, max(1, (int) ($f['per_page'] ?? 50))), ['*'], 'page', max(1, (int) ($f['page'] ?? 1)));

        return [
            'items' => collect($h->items())->map(fn (PpobProduct $p) => $this->presentProduct($p))->values()->all(),
            'meta'  => ['current_page' => $h->currentPage(), 'per_page' => $h->perPage(), 'total' => $h->total(), 'last_page' => $h->lastPage()],
        ];
    }

    /** @return array<int, array<string, mixed>> */
    public function brands(?string $type, ?string $category = null): array
    {
        return PpobProduct::query()->sellable()
            ->whereIn('type', $this->jenisAktif())
            ->when(filled($type), fn ($q) => $q->where('type', $type))
            ->when(filled($category), fn ($q) => $q->where('category', $category))
            ->selectRaw('type, brand, category, MAX(icon_url) as icon_url, COUNT(*) as total, MIN(price) as harga_terendah')
            ->groupBy('type', 'brand', 'category')
            ->orderBy('type')->orderBy('brand')->get()
            ->map(fn ($r) => [
                'type'      => $r->type,
                'brand'     => $r->brand,
                'category'  => $r->category,
                'icon'      => $r->icon_url,
                'total'     => (int) $r->total,
                'min_price' => (int) $r->harga_terendah,
            ])->values()->all();
    }

    /** @return array<string, mixed> */
    private function presentProduct(PpobProduct $p): array
    {
        return [
            'id'          => $p->uuid,
            'type'        => $p->type,
            'brand'       => $p->brand,
            'name'        => $p->name,
            'description' => $p->description,
            'price'       => (int) $p->price,
            'category'    => $p->category,
            'icon'        => $p->icon_url,
        ];
    }

    // ------------------------------------------------------------- PESANAN

    /**
     * @param  array<string, mixed>  $d  product (uuid), customer_id
     *
     * @throws ValidationException
     * @throws MidtransException
     */
    public function createOrder(User $user, array $d): PpobOrder
    {
        $this->ensureEnabled();

        $produk = PpobProduct::query()->sellable()
            ->whereIn('type', $this->jenisAktif())
            ->where('uuid', (string) $d['product'])
            ->first();

        if ($produk === null) {
            $this->reject('product', 'Produk tidak tersedia.');
        }

        $tujuan = $this->normalizeCustomerId($produk, (string) $d['customer_id']);
        $harga  = (int) $produk->price;
        $modal  = (int) $produk->base_price;

        if ($harga <= $modal) {
            $this->reject('product', 'Harga produk sedang tidak valid. Coba lagi nanti.');
        }

        $menunggu = PpobOrder::query()
            ->where('user_id', $user->id)
            ->where('status', PpobOrder::STATUS_PENDING_PAYMENT)
            ->where('payment_expires_at', '>', now())
            ->count();

        if ($menunggu >= (int) config('ppob_orders.max_pending', 5)) {
            $this->reject('order', 'Masih ada beberapa pesanan yang belum dibayar. Selesaikan atau batalkan dulu.');
        }

        $biaya = max(0, (int) config('ppob_orders.service_fee', 0));
        $total = $harga + $biaya;
        $nomor = 'NXP-' . now()->format('ymdHis') . '-' . Str::upper(Str::random(5));
        $refId = 'NX-' . Str::upper(Str::random(20));
        $menit = (int) config('ppob_orders.payment_expiry_minutes', 30);

        $item = [['id' => Str::limit((string) $produk->product_code, 50, ''), 'price' => $harga, 'quantity' => 1, 'name' => Str::limit((string) $produk->name, 50, '')]];

        if ($biaya > 0) {
            $item[] = ['id' => 'SERVICE_FEE', 'price' => $biaya, 'quantity' => 1, 'name' => 'Biaya layanan'];
        }

        // Pembayaran: Core API (QRIS atau virtual account tampil di aplikasi) atau halaman Snap Midtrans.
        $bayar = config('ppob_orders.payment_mode') === 'core'
            ? $this->bayarCore($user, $d, $nomor, $total, $item, $menit)
            : $this->bayarSnap($user, $nomor, $total, $item, $menit);

        try {
            $order = new PpobOrder;
            $order->forceFill([
                'number'                  => $nomor,
                'ref_id'                  => $refId,
                'user_id'                 => $user->id,
                'ppob_product_id'         => $produk->id,
                'product_code'            => (string) $produk->product_code,
                'product_name'            => Str::limit((string) $produk->name, 200, ''),
                'type'                    => (string) $produk->type,
                'brand'                   => $produk->brand,
                'customer_id'             => $tujuan,
                'base_price'              => $modal,
                'price'                   => $harga,
                'service_fee'             => $biaya,
                'gross_amount'            => $total,
                'status'                  => PpobOrder::STATUS_PENDING_PAYMENT,
                'payment_status'          => Payment::STATUS_PENDING,
                'midtrans_order_id'       => $nomor,
                'midtrans_transaction_id' => $bayar['transaction_id'],
                'payment_type'            => $bayar['payment_type'],
                'bank'                    => $bayar['bank'],
                'va_number'               => $bayar['va_number'],
                'payment_details'         => $bayar['details'],
                'payment_expires_at'      => now()->addMinutes($menit),
            ])->save();
        } catch (Throwable $e) {
            $this->midtrans->expire($nomor);

            throw $e;
        }

        return $order->fresh();
    }

    /**
     * Pesanan tagihan (pascabayar) dari hasil cek tagihan yang masih berlaku.
     * Nominal ikut hasil cek yang tersimpan di server, bukan input pengguna.
     *
     * @param  array<string, mixed>  $d  method, bank
     *
     * @throws ValidationException
     * @throws MidtransException
     */
    public function createPascaOrder(User $user, PpobInquiry $cek, array $d): PpobOrder
    {
        $this->ensureEnabled();

        if ((int) $cek->user_id !== (int) $user->id || $cek->used_at !== null || $cek->expires_at === null || $cek->expires_at->isPast()) {
            $this->reject('inquiry', 'Tagihan sudah kedaluwarsa. Cek tagihan sekali lagi.');
        }

        $harga = (int) $cek->total;
        $modal = (int) $cek->cost;

        if ($harga <= $modal) {
            $this->reject('inquiry', 'Harga tagihan sedang tidak valid. Coba lagi nanti.');
        }

        $menunggu = PpobOrder::query()
            ->where('user_id', $user->id)
            ->where('status', PpobOrder::STATUS_PENDING_PAYMENT)
            ->where('payment_expires_at', '>', now())
            ->count();

        if ($menunggu >= (int) config('ppob_orders.max_pending', 5)) {
            $this->reject('order', 'Masih ada beberapa pesanan yang belum dibayar. Selesaikan atau batalkan dulu.');
        }

        $biaya = max(0, (int) config('ppob_orders.service_fee', 0));
        $total = $harga + $biaya;
        $nomor = 'NXP-' . now()->format('ymdHis') . '-' . Str::upper(Str::random(5));
        $menit = max(1, (int) config('ppob.pasca.payment_expiry_minutes', 10));

        $item = [['id' => Str::limit((string) $cek->product_code, 50, ''), 'price' => $harga, 'quantity' => 1, 'name' => Str::limit((string) $cek->product_name, 50, '')]];

        if ($biaya > 0) {
            $item[] = ['id' => 'SERVICE_FEE', 'price' => $biaya, 'quantity' => 1, 'name' => 'Biaya layanan'];
        }

        // Satu hasil cek tagihan hanya boleh menjadi satu pesanan.
        $klaim = PpobInquiry::query()->whereKey($cek->id)->whereNull('used_at')->update(['used_at' => now()]);

        if ($klaim !== 1) {
            $this->reject('inquiry', 'Tagihan ini sudah dipakai untuk pesanan lain. Cek tagihan sekali lagi.');
        }

        try {
            $bayar = config('ppob_orders.payment_mode') === 'core'
                ? $this->bayarCore($user, $d, $nomor, $total, $item, $menit)
                : $this->bayarSnap($user, $nomor, $total, $item, $menit);
        } catch (Throwable $e) {
            PpobInquiry::query()->whereKey($cek->id)->update(['used_at' => null]);

            throw $e;
        }

        try {
            $order = new PpobOrder;
            $order->forceFill([
                'number'                  => $nomor,
                'ref_id'                  => (string) $cek->ref_id,
                'user_id'                 => $user->id,
                'product_code'            => (string) $cek->product_code,
                'product_name'            => Str::limit((string) $cek->product_name, 200, ''),
                'type'                    => 'pasca',
                'brand'                   => (string) $cek->category,
                'customer_id'             => (string) $cek->customer_id,
                'base_price'              => $modal,
                'price'                   => $harga,
                'service_fee'             => $biaya,
                'gross_amount'            => $total,
                'status'                  => PpobOrder::STATUS_PENDING_PAYMENT,
                'payment_status'          => Payment::STATUS_PENDING,
                'midtrans_order_id'       => $nomor,
                'midtrans_transaction_id' => $bayar['transaction_id'],
                'payment_type'            => $bayar['payment_type'],
                'bank'                    => $bayar['bank'],
                'va_number'               => $bayar['va_number'],
                'payment_details'         => $bayar['details'],
                'payment_expires_at'      => now()->addMinutes($menit),
                'iak_tr_id'               => $cek->tr_id,
                'bill_detail'             => $cek->detail,
            ])->save();
        } catch (Throwable $e) {
            $this->midtrans->expire($nomor);
            PpobInquiry::query()->whereKey($cek->id)->update(['used_at' => null]);

            throw $e;
        }

        return $order->fresh();
    }

    /** @return array{items: array<int, array<string, mixed>>, meta: array<string, int>} */
    public function listForUser(User $user, array $f): array
    {
        $q = PpobOrder::query()->where('user_id', $user->id)->orderByDesc('id');

        if (filled($f['status'] ?? null)) {
            $q->where('status', $f['status']);
        }

        $h = $q->paginate(min(50, max(1, (int) ($f['per_page'] ?? 15))), ['*'], 'page', max(1, (int) ($f['page'] ?? 1)));

        return [
            'items' => collect($h->items())->map(fn (PpobOrder $o) => $this->present($o))->values()->all(),
            'meta'  => ['current_page' => $h->currentPage(), 'per_page' => $h->perPage(), 'total' => $h->total(), 'last_page' => $h->lastPage()],
        ];
    }

    public function findForUser(User $user, string $uuid): PpobOrder
    {
        return PpobOrder::query()->where('user_id', $user->id)->where('uuid', $uuid)->firstOrFail();
    }

    /** Pembeli membatalkan pesanan yang belum dibayar. */
    public function cancel(User $user, string $uuid): PpobOrder
    {
        $midtransId = null;

        $order = DB::transaction(function () use ($user, $uuid, &$midtransId) {
            $o = PpobOrder::query()->where('user_id', $user->id)->where('uuid', $uuid)->lockForUpdate()->firstOrFail();

            if ($o->status !== PpobOrder::STATUS_PENDING_PAYMENT) {
                $this->reject('order', 'Pesanan ini sudah tidak menunggu pembayaran.');
            }

            $o->forceFill(['status' => PpobOrder::STATUS_CANCELLED, 'payment_status' => Payment::STATUS_CANCELLED])->save();
            $midtransId = $o->midtrans_order_id;

            return $o;
        });

        $this->midtrans->expire((string) $midtransId);

        return $order->fresh();
    }

    /** @return array<string, mixed> */
    public function present(PpobOrder $o): array
    {
        $d        = (array) $o->payment_details;
        $menunggu = $o->status === PpobOrder::STATUS_PENDING_PAYMENT && $o->payment_expires_at !== null;

        return [
            'id'             => $o->uuid,
            'number'         => $o->number,
            'status'         => $o->status,
            'payment_status' => $o->payment_status,
            'message'        => $this->pesanStatus($o),
            'product'        => ['name' => $o->product_name, 'type' => $o->type, 'brand' => $o->brand],
            'customer_id'    => $o->customer_id,
            'bill'           => $o->bill_detail,
            'price'          => (int) $o->price,
            'service_fee'    => (int) $o->service_fee,
            'gross_amount'   => (int) $o->gross_amount,
            'payment'        => [
                'method'             => $o->payment_type === 'snap' ? null : $o->payment_type,
                'bank'               => $o->bank,
                'va_number'          => $o->va_number,
                'qr_string'          => $d['qr_string'] ?? null,
                'qr_url'             => $d['qr_url'] ?? null,
                'biller_code'        => $d['biller_code'] ?? null,
                'redirect_url'        => $menunggu ? ($d['redirect_url'] ?? null) : null,
                'expires_at'         => $o->payment_expires_at?->toIso8601String(),
                'expires_in_seconds' => $menunggu ? max(0, (int) floor(now()->diffInSeconds($o->payment_expires_at, false))) : 0,
            ],
            'sn'             => $o->status === PpobOrder::STATUS_SUCCESS ? $o->sn : null,
            'refund'         => $o->refund_status === PpobOrder::REFUND_NONE ? null : ['status' => $o->refund_status, 'amount' => (int) $o->refund_amount],
            'actions'        => ['cancel' => $menunggu],
            'created_at'     => $o->created_at?->toIso8601String(),
            'paid_at'        => $o->paid_at?->toIso8601String(),
            'completed_at'   => $o->completed_at?->toIso8601String(),
        ];
    }

    private function pesanStatus(PpobOrder $o): string
    {
        return match ($o->status) {
            PpobOrder::STATUS_PENDING_PAYMENT => 'Menunggu pembayaran.',
            PpobOrder::STATUS_PAID, PpobOrder::STATUS_PROCESSING => 'Pembayaran diterima. Transaksi sedang diproses.',
            PpobOrder::STATUS_SUCCESS => 'Transaksi berhasil.',
            PpobOrder::STATUS_FAILED => $o->refund_status === PpobOrder::REFUND_COMPLETED
                ? 'Transaksi gagal. Dana sudah dikembalikan.'
                : 'Transaksi gagal. Dana Anda akan dikembalikan.',
            PpobOrder::STATUS_EXPIRED => 'Batas waktu pembayaran habis.',
            default => 'Pesanan dibatalkan.',
        };
    }
    // ------------------------------------------------------- CARA PEMBAYARAN

    /**
     * Halaman Snap Midtrans: pembeli memilih metode di sana.
     *
     * @param  array<int, array<string, mixed>>  $item
     * @return array<string, mixed>
     */
    private function bayarSnap(User $user, string $nomor, int $total, array $item, int $menit): array
    {
        $res = $this->midtrans->snap([
            'transaction_details' => ['order_id' => $nomor, 'gross_amount' => $total],
            'item_details'        => $item,
            'customer_details'    => ['first_name' => Str::limit((string) $user->name, 100, ''), 'email' => $user->email],
            'expiry'              => ['start_time' => now()->format('Y-m-d H:i:s O'), 'unit' => 'minutes', 'duration' => $menit],
        ]);

        $token = $res['token'] ?? null;
        $url   = $res['redirect_url'] ?? null;

        if (blank($token) || blank($url)) {
            throw new MidtransException('Layanan pembayaran sedang tidak tersedia. Coba lagi beberapa saat.', 503, 'unavailable');
        }

        return [
            'payment_type'   => 'snap',
            'bank'           => null,
            'va_number'      => null,
            'transaction_id' => null,
            'details'        => ['snap_token' => $token, 'redirect_url' => $url],
        ];
    }

    /**
     * Core API: QRIS atau virtual account dibuat langsung dan ditampilkan di aplikasi.
     * method = qris atau bank_transfer; bank (untuk bank_transfer) = bni, bri, permata, mandiri.
     *
     * @param  array<string, mixed>  $d
     * @param  array<int, array<string, mixed>>  $item
     * @return array<string, mixed>
     *
     * @throws ValidationException
     * @throws MidtransException
     */
    private function bayarCore(User $user, array $d, string $nomor, int $total, array $item, int $menit): array
    {
        $metode = strtolower(trim((string) ($d['method'] ?? '')));
        $bank   = strtolower(trim((string) ($d['bank'] ?? '')));

        if ($metode === 'qris' && (bool) config('ppob_orders.core_qris', true)) {
            $bank = '';
        } elseif (! ($metode === 'bank_transfer' && in_array($bank, (array) config('ppob_orders.core_banks', []), true))) {
            $this->reject('method', 'Pilih metode pembayaran yang tersedia.');
        }

        $jenis = $metode === 'qris' ? 'qris' : ($bank === 'mandiri' ? 'echannel' : 'bank_transfer');

        $payload = [
            'payment_type'        => $jenis,
            'transaction_details' => ['order_id' => $nomor, 'gross_amount' => $total],
            'item_details'        => $item,
            'customer_details'    => ['first_name' => Str::limit((string) $user->name, 100, ''), 'email' => $user->email],
            'custom_expiry'       => ['order_time' => now()->format('Y-m-d H:i:s O'), 'expiry_duration' => $menit, 'unit' => 'minute'],
        ];

        if ($jenis === 'qris') {
            $payload['qris'] = ['acquirer' => (string) config('midtrans.qris_acquirer', 'gopay')];
        } elseif ($jenis === 'echannel') {
            $payload['echannel'] = ['bill_info1' => 'Pembayaran', 'bill_info2' => 'Layanan digital'];
        } else {
            $payload['bank_transfer'] = ['bank' => $bank];
        }

        $res = $this->midtrans->charge($payload);
        $trx = $res['transaction_id'] ?? null;

        if ($jenis === 'qris') {
            $qrUrl    = collect($res['actions'] ?? [])->firstWhere('name', 'generate-qr-code')['url'] ?? null;
            $qrString = $res['qr_string'] ?? null;

            if (blank($qrUrl) && blank($qrString)) {
                throw new MidtransException('Layanan pembayaran sedang tidak tersedia. Coba lagi beberapa saat.', 503, 'unavailable');
            }

            return [
                'payment_type'   => 'qris',
                'bank'           => null,
                'va_number'      => null,
                'transaction_id' => $trx,
                'details'        => ['qr_string' => $qrString, 'qr_url' => $qrUrl, 'acquirer' => $res['acquirer'] ?? config('midtrans.qris_acquirer')],
            ];
        }

        if ($jenis === 'echannel') {
            $kunci = $res['bill_key'] ?? null;

            if (blank($kunci)) {
                throw new MidtransException('Layanan pembayaran sedang tidak tersedia. Coba lagi beberapa saat.', 503, 'unavailable');
            }

            return [
                'payment_type'   => 'echannel',
                'bank'           => 'mandiri',
                'va_number'      => (string) $kunci,
                'transaction_id' => $trx,
                'details'        => ['biller_code' => $res['biller_code'] ?? null, 'expiry_time' => $res['expiry_time'] ?? null],
            ];
        }

        $va = $bank === 'permata'
            ? ($res['permata_va_number'] ?? null)
            : ($res['va_numbers'][0]['va_number'] ?? null);

        if (blank($va)) {
            throw new MidtransException('Layanan pembayaran sedang tidak tersedia. Coba lagi beberapa saat.', 503, 'unavailable');
        }

        return [
            'payment_type'   => 'bank_transfer',
            'bank'           => $bank,
            'va_number'      => (string) $va,
            'transaction_id' => $trx,
            'details'        => ['expiry_time' => $res['expiry_time'] ?? null],
        ];
    }
    // --------------------------------------------------- NOTIFIKASI MIDTRANS

    /**
     * Dipanggil PaymentService setelah signature notifikasi terverifikasi, untuk order_id berawalan NXP-.
     *
     * @param  array<string, mixed>  $payload
     * @return array{http: int, status: string, message: string}
     */
    public function handleNotification(array $payload): array
    {
        $order = PpobOrder::query()->where('midtrans_order_id', (string) $payload['order_id'])->first();

        if ($order === null) {
            return ['http' => 200, 'status' => WebhookLog::STATUS_IGNORED, 'message' => 'Pesanan digital tidak dikenal.'];
        }

        if ((int) round((float) ($payload['gross_amount'] ?? 0)) !== (int) $order->gross_amount) {
            return ['http' => 200, 'status' => WebhookLog::STATUS_FAILED, 'message' => 'Nominal notifikasi tidak cocok dengan tagihan.'];
        }

        $baru = Payment::mapMidtransStatus((string) $payload['transaction_status'], $payload['fraud_status'] ?? null);

        if ($baru === null) {
            return ['http' => 200, 'status' => WebhookLog::STATUS_IGNORED, 'message' => 'Status notifikasi tidak memerlukan tindakan.'];
        }

        $proses = false;

        $hasil = DB::transaction(function () use ($order, $payload, $baru, &$proses) {
            $o = PpobOrder::query()->lockForUpdate()->findOrFail($order->id);

            $this->catatPembayaran($o, $payload);

            if ($o->payment_status === Payment::STATUS_PAID || $o->payment_status === $baru) {
                return ['status' => WebhookLog::STATUS_IGNORED, 'message' => 'Notifikasi sudah pernah diproses.'];
            }

            $trx = $payload['transaction_id'] ?? $o->midtrans_transaction_id;

            if ($baru === Payment::STATUS_PAID) {
                if ($o->status === PpobOrder::STATUS_PENDING_PAYMENT) {
                    $o->forceFill([
                        'midtrans_transaction_id' => $trx,
                        'payment_status'          => Payment::STATUS_PAID,
                        'status'                  => PpobOrder::STATUS_PAID,
                        'paid_at'                 => now(),
                    ])->save();

                    $proses = true;

                    return ['status' => WebhookLog::STATUS_PROCESSED, 'message' => 'Pembayaran berhasil.'];
                }

                // Dana masuk setelah pesanan ditutup (kedaluwarsa atau dibatalkan): wajib dikembalikan.
                $o->forceFill([
                    'midtrans_transaction_id' => $trx,
                    'payment_status'          => Payment::STATUS_PAID,
                    'paid_at'                 => now(),
                    'refund_status'           => PpobOrder::REFUND_PENDING,
                    'refund_amount'           => (int) $o->gross_amount,
                    'failure_reason'          => 'Dana diterima setelah pesanan ditutup.',
                ])->save();

                return ['status' => WebhookLog::STATUS_FAILED, 'message' => 'Dana diterima setelah pesanan digital ditutup. Perlu pengembalian dana manual.'];
            }

            if ($o->status !== PpobOrder::STATUS_PENDING_PAYMENT) {
                return ['status' => WebhookLog::STATUS_IGNORED, 'message' => 'Notifikasi sudah pernah diproses.'];
            }

            $o->forceFill([
                'payment_status' => $baru,
                'status'         => $baru === Payment::STATUS_EXPIRED ? PpobOrder::STATUS_EXPIRED : PpobOrder::STATUS_CANCELLED,
            ])->save();

            return ['status' => WebhookLog::STATUS_PROCESSED, 'message' => 'Status pembayaran diperbarui.'];
        });

        if ($proses) {
            ProcessPpobOrder::dispatch($order->id);
        }

        return ['http' => 200] + $hasil;
    }

    // ------------------------------------------------------------------ IAK

    /** Klaim pesanan yang sudah dibayar (sekali saja), lalu top-up ke IAK di luar kunci database. */
    public function processPaid(int $id): void
    {
        if (! $this->enabled()) {
            Log::warning('PPOB nonaktif: pesanan terbayar belum diproses', ['order' => $id]);

            return;
        }

        $o = DB::transaction(function () use ($id) {
            $o = PpobOrder::query()->lockForUpdate()->findOrFail($id);

            if ($o->status !== PpobOrder::STATUS_PAID || $o->topup_attempted_at !== null) {
                return null;
            }

            $o->forceFill(['status' => PpobOrder::STATUS_PROCESSING, 'topup_attempted_at' => now()])->save();

            return $o;
        });

        if ($o === null) {
            return;
        }

        try {
            $res = $o->type === 'pasca'
                ? app(PostpaidService::class)->pay((string) $o->iak_tr_id)
                : app(TopUpService::class)->topUp((string) $o->customer_id, (string) $o->product_code, (string) $o->ref_id);
        } catch (Throwable $e) {
            // Jangan dianggap gagal: IAK mungkin sudah menerima. Status ditentukan lewat cek status.
            report($e);
            Log::warning('PPOB top up error, menunggu cek status', ['order' => $o->id, 'ref_id' => $o->ref_id, 'error' => class_basename($e)]);

            return;
        }

        $this->applyIak($o->id, (array) $res);
    }

    /**
     * Menerapkan jawaban IAK (top-up, cek status, atau callback). Satu pintu, aman dari proses ganda.
     * Hanya jawaban IAK yang jelas gagal yang menggagalkan pesanan dan memicu refund.
     *
     * @param  array<string, mixed>  $response
     */
    public function applyIak(int $id, array $response): PpobOrder
    {
        return DB::transaction(function () use ($id, $response) {
            $o = PpobOrder::query()->lockForUpdate()->findOrFail($id);

            if ($o->status !== PpobOrder::STATUS_PROCESSING) {
                return $o;
            }

            $data   = is_array($response['data'] ?? null) ? $response['data'] : $response;
            $status = $o->type === 'pasca' ? $this->normalizePascaStatus($data) : $this->normalizeIakStatus($data);
            $dasar  = ['iak_response' => $this->bersihkan($response), 'last_checked_at' => now()];

            if ($status === 'success') {
                $o->forceFill($dasar + [
                    'status'         => PpobOrder::STATUS_SUCCESS,
                    'sn'             => $this->extractSn($data),
                    'failure_reason' => null,
                    'completed_at'   => now(),
                ])->save();
            } elseif ($status === 'failed') {
                $o->forceFill($dasar + [
                    'status'         => PpobOrder::STATUS_FAILED,
                    'failure_reason' => $this->extractFailureReason($data),
                    'completed_at'   => now(),
                    'refund_status'  => PpobOrder::REFUND_PENDING,
                    'refund_amount'  => (int) $o->gross_amount,
                ])->save();
            } else {
                $o->forceFill($dasar)->save();
            }

            return $o;
        });
    }

    /** Memeriksa pesanan yang masih diproses ke IAK dan mengirim ulang pesanan terbayar yang belum diklaim. */
    public function checkPending(int $limit = 100): array
    {
        if (! $this->enabled()) {
            return ['diperiksa' => 0, 'selesai' => 0];
        }

        PpobOrder::query()
            ->where('status', PpobOrder::STATUS_PAID)
            ->whereNull('topup_attempted_at')
            ->where('paid_at', '<=', now()->subMinutes(2))
            ->limit(50)->pluck('id')
            ->each(fn ($id) => ProcessPpobOrder::dispatch((int) $id));

        $periksa = PpobOrder::query()
            ->where('status', PpobOrder::STATUS_PROCESSING)
            ->where('topup_attempted_at', '<=', now()->subSeconds(10))
            ->where(fn ($w) => $w->whereNull('last_checked_at')->orWhere('last_checked_at', '<=', now()->subSeconds(15)))
            ->orderBy('id')->limit($limit)->get();

        $diperiksa = 0;
        $selesai   = 0;

        foreach ($periksa as $o) {
            // Pesanan yang sudah lama diproses diperiksa lebih jarang.
            if ($o->topup_attempted_at->lte(now()->subHour()) && $o->last_checked_at !== null && $o->last_checked_at->gt(now()->subMinutes(10))) {
                continue;
            }

            if ($o->topup_attempted_at->lte(now()->subMinutes(30))) {
                Log::warning('PPOB pesanan diproses terlalu lama', ['order' => $o->id, 'ref_id' => $o->ref_id]);
            }

            $diperiksa++;

            try {
                $res   = $o->type === 'pasca'
                    ? app(PostpaidService::class)->checkStatus((string) $o->ref_id)
                    : app(CheckStatusService::class)->check((string) $o->ref_id);
                $hasil = $this->applyIak($o->id, (array) $res);

                if ($hasil->status !== PpobOrder::STATUS_PROCESSING) {
                    $selesai++;
                }
            } catch (Throwable $e) {
                Log::warning('PPOB cek status gagal', ['order' => $o->id, 'error' => class_basename($e)]);
                $o->forceFill(['last_checked_at' => now()])->save();
            }
        }

        return ['diperiksa' => $diperiksa, 'selesai' => $selesai];
    }

    /** Menutup pesanan yang melewati batas bayar (dengan toleransi 2 menit untuk notifikasi yang terlambat). */
    public function expireOverdue(): int
    {
        $jumlah = 0;

        PpobOrder::query()
            ->where('status', PpobOrder::STATUS_PENDING_PAYMENT)
            ->whereNotNull('payment_expires_at')
            ->where('payment_expires_at', '<=', now()->subMinutes(2))
            ->orderBy('id')
            ->chunkById(100, function ($rows) use (&$jumlah) {
                foreach ($rows as $row) {
                    $ditutup = DB::transaction(function () use ($row) {
                        $o = PpobOrder::query()->lockForUpdate()->findOrFail($row->id);

                        if ($o->status !== PpobOrder::STATUS_PENDING_PAYMENT) {
                            return false;
                        }

                        $o->forceFill(['status' => PpobOrder::STATUS_EXPIRED, 'payment_status' => Payment::STATUS_EXPIRED])->save();

                        return true;
                    });

                    if ($ditutup) {
                        $jumlah++;
                        $this->midtrans->expire((string) $row->midtrans_order_id);
                    }
                }
            });

        return $jumlah;
    }

    /** Mencatat metode yang dipilih pembeli di halaman Snap (dari notifikasi Midtrans). */
    private function catatPembayaran(PpobOrder $o, array $p): void
    {
        $va   = $p['va_numbers'][0] ?? [];
        $bank = $va['bank'] ?? (isset($p['permata_va_number']) ? 'permata' : ($p['bank'] ?? null));

        $perubahan = array_filter([
            'payment_type'            => $p['payment_type'] ?? null,
            'bank'                    => filled($bank) ? strtolower((string) $bank) : null,
            'va_number'               => $va['va_number'] ?? ($p['permata_va_number'] ?? null),
            'midtrans_transaction_id' => $p['transaction_id'] ?? null,
        ], fn ($v) => filled($v));

        if ($perubahan !== []) {
            $o->forceFill($perubahan)->save();
        }
    }

    // -------------------------------------------------------------- PRIVAT

    /** IAK: status 1 atau rc 00 = sukses, status 2 = gagal, selain itu masih diproses. */
    private function normalizeIakStatus(array $data): string
    {
        $status = trim((string) ($data['status'] ?? ''));
        $rc     = strtolower(trim((string) ($data['rc'] ?? $data['response_code'] ?? '')));

        if ($status === '1' || $rc === '00') {
            return 'success';
        }

        if ($status === '2') {
            return 'failed';
        }

        $teks = strtolower($status);

        if (in_array($teks, ['success', 'successful', 'sukses', 'completed', 'complete', 'settlement'], true)) {
            return 'success';
        }

        if (in_array($teks, ['failed', 'failure', 'fail', 'gagal', 'error', 'cancelled', 'canceled'], true)) {
            return 'failed';
        }

        return 'pending';
    }

    /** IAK pascabayar: response_code 00 = sukses, 39 atau kosong = masih diproses, kode lain = gagal. */
    private function normalizePascaStatus(array $data): string
    {
        $rc    = trim((string) ($data['response_code'] ?? $data['rc'] ?? ''));
        $pesan = strtolower(trim((string) ($data['message'] ?? '')));

        if ($rc === '00') {
            // Jawaban "inquiry" berarti pembayaran belum tercatat di IAK.
            return str_contains($pesan, 'inquiry') ? 'pending' : 'success';
        }

        if ($rc === '' || $rc === '39' || str_contains($pesan, 'pending') || str_contains($pesan, 'process')) {
            return 'pending';
        }

        return 'failed';
    }

    private function extractSn(array $data): ?string
    {
        $sn = $data['sn'] ?? $data['noref'] ?? null;

        return ($sn === null || $sn === '') ? null : (string) $sn;
    }

    private function extractFailureReason(array $data): ?string
    {
        $alasan = $data['message'] ?? $data['msg'] ?? $data['error'] ?? null;

        if ($alasan === null || $alasan === '') {
            return null;
        }

        return Str::limit(is_array($alasan) ? json_encode($alasan, JSON_UNESCAPED_UNICODE) : (string) $alasan, 500, '');
    }

    /** Tanda tangan IAK tidak perlu disimpan. */
    private function bersihkan(array $r): array
    {
        unset($r['sign']);

        if (isset($r['data']) && is_array($r['data'])) {
            unset($r['data']['sign']);
        }

        return $r;
    }

    private function normalizeCustomerId(PpobProduct $p, string $mentah): string
    {
        // Game, voucher, streaming, PGN, dan e-meterai: ID akun, email, atau nomor, apa adanya (tanpa membuang titik atau strip).
        if (in_array($p->type, ['game', 'voucher', 'pgn', 'emeterai'], true)) {
            $akun = preg_replace('/\s+/', '', trim($mentah));

            if ($akun === '' || preg_match('/^[A-Za-z0-9|._@:+\-]{3,50}$/', $akun) !== 1) {
                $this->reject('customer_id', 'ID akun atau nomor tujuan tidak valid.');
            }

            return $akun;
        }

        $v = preg_replace('/[\s\-.]/', '', trim($mentah));

        if ($v === '') {
            $this->reject('customer_id', 'Nomor tujuan wajib diisi.');
        }

        return match ($p->type) {
            'pln'   => preg_match('/^[0-9]{11,12}$/', $v) === 1
                ? $v
                : $this->reject('customer_id', 'Nomor meter atau ID pelanggan PLN harus 11 atau 12 digit angka.'),
            'etoll' => $this->normalizeEtoll($v),
            default => $this->normalizePhone($v),
        };
    }

    private function normalizePhone(string $v): string
    {
        if (str_starts_with($v, '+62')) {
            $v = '0' . substr($v, 3);
        } elseif (str_starts_with($v, '62')) {
            $v = '0' . substr($v, 2);
        }

        if (preg_match('/^08[0-9]{8,11}$/', $v) !== 1) {
            $this->reject('customer_id', 'Nomor HP tidak valid (harus diawali 08, 10-13 digit).');
        }

        return $v;
    }

    private function normalizeEtoll(string $v): string
    {
        if (str_starts_with($v, '+62')) {
            $v = '0' . substr($v, 3);
        } elseif (preg_match('/^62[0-9]{9,12}$/', $v) === 1) {
            $v = '0' . substr($v, 2);
        }

        if (preg_match('/^[0-9]{8,20}$/', $v) !== 1) {
            $this->reject('customer_id', 'Nomor tujuan tidak valid (angka saja, 8-20 digit).');
        }

        return $v;
    }

    /** @throws ValidationException */
    private function reject(string $field, string $pesan): never
    {
        throw ValidationException::withMessages([$field => [$pesan]]);
    }
}