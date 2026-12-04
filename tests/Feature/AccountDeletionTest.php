<?php

namespace Tests\Feature;

use App\Console\Commands\DemoDataCommand;
use App\Models\Address;
use App\Models\Order;
use App\Models\Store;
use App\Models\StoreStaff;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\SiapkanTransaksiAdmin;
use Tests\TestCase;

class AccountDeletionTest extends TestCase
{
    use RefreshDatabase, SiapkanTransaksiAdmin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->artisan('nexora:demo-data')->assertExitCode(0);
    }

    private function api(string $method, string $uri, string $token, array $data = [])
    {
        $this->app['auth']->forgetGuards();

        return $this->withToken($token)->json($method, '/api/v1' . $uri, $data);
    }

    /** @return array{0: User, 1: string} */
    private function demo(string $email): array
    {
        $u = User::query()->where('email', $email)->firstOrFail();

        return [$u, $u->createToken('uji')->plainTextToken];
    }

    public function test_pembeli_menghapus_akun_dan_data_pribadi_dianonimkan(): void
    {
        [$u, $token] = $this->demo(DemoDataCommand::BUYER_EMAIL);

        $this->assertGreaterThan(0, Address::query()->where('user_id', $u->id)->count());

        $this->api('DELETE', '/me', $token, ['password' => DemoDataCommand::PASSWORD])->assertOk();

        $segar = User::withTrashed()->findOrFail($u->id);
        $this->assertTrue($segar->trashed());
        $this->assertSame('Pengguna Terhapus', $segar->name);
        $this->assertSame('terhapus-' . $u->uuid . '@nexora.invalid', $segar->email);
        $this->assertNull($segar->phone);
        $this->assertSame(0, Address::withTrashed()->where('user_id', $u->id)->count());
        $this->assertSame(0, $segar->tokens()->count());
        $this->assertFalse($segar->hasAnyRole(['customer', 'seller']));

        $this->api('GET', '/me', $token)->assertUnauthorized();

        $login = $this->postJson('/api/v1/auth/login', ['email' => DemoDataCommand::BUYER_EMAIL, 'password' => DemoDataCommand::PASSWORD]);
        $this->assertNotSame(200, $login->status());
    }

    public function test_password_salah_dan_akun_admin_ditolak(): void
    {
        [$u, $token] = $this->demo(DemoDataCommand::BUYER_EMAIL);

        $this->api('DELETE', '/me', $token, ['password' => 'salah-sekali'])->assertStatus(422)->assertJsonValidationErrors(['password']);
        $this->api('DELETE', '/me', $token, [])->assertStatus(422)->assertJsonValidationErrors(['password']);
        $this->assertFalse(User::withTrashed()->findOrFail($u->id)->trashed());

        $admin = User::factory()->create();
        $admin->forceFill(['password' => 'Sandi12345'])->save();
        $admin->assignRole('admin');

        $this->api('DELETE', '/me', $admin->createToken('uji')->plainTextToken, ['password' => 'Sandi12345'])
            ->assertStatus(422)->assertJsonValidationErrors(['account']);
        $this->assertFalse(User::withTrashed()->findOrFail($admin->id)->trashed());
    }

    public function test_pesanan_berjalan_menghalangi_dan_pesanan_selesai_tetap_tersimpan(): void
    {
        [$pembeli, $token] = $this->pembeli();
        $pembeli->forceFill(['password' => 'Sandi12345'])->save();

        $order = $this->pesananDibayar($pembeli);

        $this->api('DELETE', '/me', $token, ['password' => 'Sandi12345'])->assertStatus(422)->assertJsonValidationErrors(['account']);
        $this->assertFalse(User::withTrashed()->findOrFail($pembeli->id)->trashed());

        $order->forceFill(['status' => Order::STATUS_COMPLETED])->save();

        $this->api('DELETE', '/me', $token, ['password' => 'Sandi12345'])->assertOk();

        $this->assertTrue(User::withTrashed()->findOrFail($pembeli->id)->trashed());
        $this->assertSame($pembeli->id, (int) Order::query()->findOrFail($order->id)->user_id);
    }

    public function test_pemilik_toko_menghapus_akun_toko_ditutup_dan_staf_dicabut(): void
    {
        [$pemilik, $token] = $this->demo(DemoDataCommand::SELLER_EMAIL);
        $toko              = Store::query()->where('owner_id', $pemilik->id)->firstOrFail();

        $staf      = User::factory()->create();
        $tokenStaf = $staf->createToken('uji')->plainTextToken;
        $this->api('POST', '/seller/staff', $token, ['email' => $staf->email, 'permissions' => ['orders.manage']])->assertCreated();
        $this->api('GET', '/seller/orders', $tokenStaf)->assertOk();

        $this->api('DELETE', '/me', $token, ['password' => DemoDataCommand::PASSWORD])->assertOk();

        $this->assertSame('closed', $toko->fresh()->status);
        $this->assertSame('revoked', StoreStaff::query()->where('user_id', $staf->id)->value('status'));
        $this->api('GET', '/seller/orders', $tokenStaf)->assertForbidden();
        $this->getJson('/api/v1/stores/' . $toko->slug)->assertNotFound();
    }

    public function test_staf_menghapus_akun_keanggotaannya_dicabut(): void
    {
        [, $tokenPemilik] = $this->demo(DemoDataCommand::SELLER_EMAIL);

        $staf = User::factory()->create();
        $staf->forceFill(['password' => 'Sandi12345'])->save();
        $this->api('POST', '/seller/staff', $tokenPemilik, ['email' => $staf->email, 'permissions' => ['chat.reply']])->assertCreated();

        $this->api('DELETE', '/me', $staf->createToken('uji')->plainTextToken, ['password' => 'Sandi12345'])->assertOk();

        $this->assertSame('revoked', StoreStaff::query()->where('user_id', $staf->id)->value('status'));
        $this->assertSame([], $this->api('GET', '/seller/staff', $tokenPemilik)->json('data'));
    }
}