<?php

namespace App\Services;

use App\Models\PpobInquiry;
use App\Models\PpobPascaProduct;
use App\Models\User;
use App\Services\Iak\PostpaidService;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

/** Layanan tagihan (PLN pascabayar, PDAM, BPJS, internet, cicilan, dan sejenisnya): katalog dan cek tagihan. */
class PascaService
{
    public function __construct(private readonly PostpaidService $iak) {}

    /** @return array{items: array<int, array<string, mixed>>, meta: array<string, int>} */
    public function products(array $f): array
    {
        $q = PpobPascaProduct::query()
            ->where('status', 'active')
            ->whereIn('category', (array) config('ppob.pasca.categories', []));

        if (filled($f['category'] ?? null)) {
            $q->where('category', $f['category']);
        }

        if (filled($f['q'] ?? null)) {
            $like = '%' . addcslashes(trim((string) $f['q']), '%_\\') . '%';
            $q->where(fn ($w) => $w->where('name', 'like', $like)->orWhere('code', 'like', $like));
        }

        $q->orderBy('name');

        $h = $q->paginate(min(100, max(1, (int) ($f['per_page'] ?? 50))), ['*'], 'page', max(1, (int) ($f['page'] ?? 1)));

        return [
            'items' => collect($h->items())->map(fn (PpobPascaProduct $p) => [
                'code' => $p->code,
                'name' => $p->name,
                'category' => $p->category,
            ])->values()->all(),
            'meta' => ['current_page' => $h->currentPage(), 'per_page' => $h->perPage(), 'total' => $h->total(), 'last_page' => $h->lastPage()],
        ];
    }

    /**
     * Cek tagihan ke IAK. Tidak ada uang yang bergerak di sini.
     *
     * @param  array<string, mixed>  $d  product (kode), customer_id, month, year
     * @return array<string, mixed>
     *
     * @throws ValidationException
     */
    public function inquire(User $user, array $d): array
    {
        $produk = PpobPascaProduct::query()
            ->where('status', 'active')
            ->whereIn('category', (array) config('ppob.pasca.categories', []))
            ->where('code', (string) $d['product'])
            ->first();

        if ($produk === null) {
            $this->reject('product', 'Layanan tidak tersedia.');
        }

        $nomor = preg_replace('/\s+/', '', trim((string) $d['customer_id']));

        if (preg_match('/^[A-Za-z0-9._\-\/]{3,40}$/', (string) $nomor) !== 1) {
            $this->reject('customer_id', 'Nomor pelanggan tidak valid.');
        }

        $extra = match ($produk->category) {
            'bpjs' => ['month' => max(1, min(12, (int) ($d['month'] ?? 1)))],
            'pbb'  => ['year' => (string) ((int) ($d['year'] ?? 0) ?: now()->year)],
            default => [],
        };

        $refId = 'NX-' . Str::upper(Str::random(20));

        try {
            $res = $this->iak->inquiry((string) $produk->code, (string) $nomor, $refId, $extra);
        } catch (Throwable $e) {
            report($e);

            $this->reject('customer_id', 'Cek tagihan sedang tidak tersedia. Coba lagi beberapa saat.');
        }

        $data = is_array($res['data'] ?? null) ? $res['data'] : $res;
        $rc = trim((string) ($data['response_code'] ?? $data['rc'] ?? ''));

        if ($rc !== '00') {
            Log::info('PPOB pasca cek tagihan ditolak IAK', ['code' => $produk->code, 'rc' => $rc, 'message' => (string) ($data['message'] ?? '')]);

            $this->reject('customer_id', $this->pesanGagal($data));
        }

        $nominal = max(0, (int) ($data['nominal'] ?? 0));
        $admin = max(0, (int) ($data['admin'] ?? 0));
        $price = (int) ($data['price'] ?? 0);

        if ($price <= 0) {
            $price = $nominal + $admin;
        }

        $cost = (int) ($data['selling_price'] ?? 0);

        if ($price <= 0 || $nominal <= 0) {
            $this->reject('customer_id', 'Tidak ada tagihan yang perlu dibayar.');
        }

        if ($cost <= 0) {
            $cost = $price;
        }

        $total = $this->hargaJual($price, $cost);
        $layanan = max(0, $total - $nominal - $admin);

        $desc = is_array($data['desc'] ?? null) ? $data['desc'] : [];
        $rincian = $desc['tagihan']['detail'] ?? $desc['bill']['detail'] ?? [];
        $bills = collect(is_array($rincian) ? $rincian : [])
            ->filter(fn ($b) => is_array($b))
            ->map(fn (array $b) => array_filter($b, 'is_scalar'))
            ->values()->all();
        $info = array_filter($desc, fn ($v) => is_scalar($v) && $v !== '');

        $detail = [
            'customer_name' => trim((string) ($data['tr_name'] ?? '')),
            'period'        => trim((string) ($data['period'] ?? '')),
            'bill'          => $nominal,
            'admin_fee'     => $admin,
            'service_fee'   => $layanan,
            'total'         => $total,
            'info'          => $info,
            'bills'         => $bills,
        ];

        $cek = new PpobInquiry;
        $cek->forceFill([
            'user_id'      => $user->id,
            'product_code' => (string) $produk->code,
            'product_name' => Str::limit((string) $produk->name, 200, ''),
            'category'     => (string) $produk->category,
            'customer_id'  => (string) $nomor,
            'ref_id'       => $refId,
            'tr_id'        => isset($data['tr_id']) ? Str::limit((string) $data['tr_id'], 30, '') : null,
            'nominal'      => $nominal,
            'admin'        => $admin,
            'price'        => $price,
            'cost'         => $cost,
            'total'        => $total,
            'detail'       => $detail,
            'expires_at'   => now()->addMinutes(max(1, (int) config('ppob.pasca.inquiry_ttl_minutes', 5))),
        ])->save();

        return $this->present($cek);
    }

    /** @return array<string, mixed> */
    public function present(PpobInquiry $c): array
    {
        return [
            'id'          => $c->uuid,
            'product'     => ['code' => $c->product_code, 'name' => $c->product_name, 'category' => $c->category],
            'customer_id' => $c->customer_id,
            'detail'      => $c->detail,
            'total'       => (int) $c->total,
            'expires_at'  => $c->expires_at?->toIso8601String(),
            'expires_in_seconds' => max(0, (int) floor(now()->diffInSeconds($c->expires_at, false))),
        ];
    }

    /**
     * Harga yang dibayar pelanggan: tidak di bawah harga IAK, dan setelah biaya QRIS
     * masih menyisakan margin minimal di atas modal (selling_price). Dibulatkan ke atas.
     */
    public function hargaJual(int $price, int $cost): int
    {
        $cfg = (array) config('ppob.pasca', []);
        $fee = max(0.0, (float) ($cfg['gateway_fee_percent'] ?? 0.78)) / 100;
        $minimal = (int) ceil(($cost + max(0, (int) ($cfg['margin'] ?? 700))) / (1 - $fee));
        $bulat = max(1, (int) ($cfg['round'] ?? 100));

        return (int) (ceil(max($price, $minimal) / $bulat) * $bulat);
    }

    private function pesanGagal(array $data): string
    {
        $pesan = strtoupper(trim((string) ($data['message'] ?? '')));

        if (str_contains($pesan, 'PAID') || str_contains($pesan, 'LUNAS') || str_contains($pesan, 'NO BILL') || str_contains($pesan, 'TIDAK ADA TAGIHAN')) {
            return 'Tagihan belum tersedia atau sudah dibayar.';
        }

        if (str_contains($pesan, 'NOT FOUND') || str_contains($pesan, 'INVALID') || str_contains($pesan, 'WRONG') || str_contains($pesan, 'SALAH')) {
            return 'Nomor pelanggan tidak ditemukan. Periksa kembali nomornya.';
        }

        $asli = trim((string) ($data['message'] ?? ''));

        return $asli === '' ? 'Tagihan tidak dapat dicek saat ini.' : 'Tagihan tidak dapat dicek: ' . Str::limit($asli, 100, '');
    }

    /** @throws ValidationException */
    private function reject(string $field, string $pesan): never
    {
        throw ValidationException::withMessages([$field => [$pesan]]);
    }
}
