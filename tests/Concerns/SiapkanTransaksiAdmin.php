<?php

namespace Tests\Concerns;

use App\Models\Order;
use App\Models\User;
use App\Models\Wallet;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Role;

/** Bantuan bersama untuk tes transaksi admin: pengguna berperan, pesanan dibayar, dan salinan pesanan. */
trait SiapkanTransaksiAdmin
{
    use SiapkanSengketa;

    /** Permintaan JSON. Untuk GET, data dikirim sebagai query string. */
    protected function panggil(string $method, string $uri, array $data = [], ?string $token = null)
    {
        $this->app['auth']->forgetGuards();
        $this->flushHeaders();

        if ($token !== null) {
            $this->withToken($token);
        }

        if ($method === 'GET' && $data !== []) {
            $uri .= '?' . http_build_query($data);
            $data = [];
        }

        return $this->json($method, $uri, $data);
    }

    /** @return array{0: User, 1: string} */
    protected function penggunaPeran(string $peran): array
    {
        Role::findOrCreate($peran);

        $user = User::factory()->create();
        $user->assignRole($peran);

        return [$user, $user->createToken('uji')->plainTextToken];
    }

    /** @return array{0: User, 1: string} */
    protected function adminBaru(): array
    {
        return $this->penggunaPeran('admin');
    }

    /** Pesanan milik pembeli yang sudah dibayar (komisi 5% = Rp10.000, biaya layanan checkout Rp1.000). */
    protected function pesananDibayar(User $pembeli): Order
    {
        $grup  = $this->checkout($pembeli);
        $order = Order::where('checkout_group_id', $grup->id)->firstOrFail();

        $order->forceFill(['commission_rate' => 5, 'commission_amount' => 10000])->save();
        Wallet::firstOrCreate(['store_id' => $order->store_id]);

        $this->lunas($grup);

        $g = $grup->fresh();

        if ($g->paid_at === null) {
            $g->forceFill(['paid_at' => now()])->save();
        }

        return $order->fresh();
    }

    /** Salinan pesanan dalam checkout yang sama, dengan status tertentu. */
    protected function salinPesanan(Order $o, string $status): Order
    {
        $salin = $o->replicate(['uuid', 'number']);
        $salin->number = $o->number . '-X' . Str::upper(Str::random(3));
        $salin->forceFill([
            'status'       => $status,
            'cancelled_at' => $status === Order::STATUS_CANCELLED ? now() : null,
        ]);
        $salin->save();

        return $salin->fresh();
    }
}
