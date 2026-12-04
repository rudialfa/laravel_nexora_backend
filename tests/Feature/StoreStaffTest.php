<?php

namespace Tests\Feature;

use App\Console\Commands\DemoDataCommand;
use App\Models\Store;
use App\Models\StoreStaff;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class StoreStaffTest extends TestCase
{
    use RefreshDatabase;

    private User $pemilik;
    private Store $toko;
    private string $tokenPemilik;

    protected function setUp(): void
    {
        parent::setUp();

        $this->artisan('nexora:demo-data')->assertExitCode(0);

        $this->pemilik      = User::query()->where('email', DemoDataCommand::SELLER_EMAIL)->firstOrFail();
        $this->toko         = Store::query()->where('owner_id', $this->pemilik->id)->firstOrFail();
        $this->tokenPemilik = $this->pemilik->createToken('uji')->plainTextToken;
    }

    private function api(string $method, string $uri, string $token, array $data = [])
    {
        // Penjaga autentikasi menyimpan pengguna dari permintaan sebelumnya; lupakan agar token ini yang dibaca.
        $this->app['auth']->forgetGuards();

        return $this->withToken($token)->json($method, '/api/v1' . $uri, $data);
    }

    /** @return array{0: User, 1: string} */
    private function tambah(array $izin): array
    {
        $u = User::factory()->create();

        $this->api('POST', '/seller/staff', $this->tokenPemilik, ['email' => $u->email, 'permissions' => $izin])->assertCreated();

        return [$u, $u->createToken('uji')->plainTextToken];
    }

    public function test_pemilik_menambah_staf_dan_staf_mengenali_dirinya(): void
    {
        [$staf, $token] = $this->tambah(['orders.manage', 'chat.reply']);

        $this->assertSame(1, $staf->notifications()->count());

        $daftar = $this->api('GET', '/seller/staff', $this->tokenPemilik)->assertOk()->json('data');
        $this->assertCount(1, $daftar);
        $this->assertSame($staf->email, $daftar[0]['email']);
        $this->assertSame($staf->uuid, $daftar[0]['user_id']);
        $this->assertSame(['orders.manage', 'chat.reply'], $daftar[0]['permissions']);
        $this->assertArrayNotHasKey('id', $daftar[0]);

        $saya = $this->api('GET', '/seller/me', $token)->assertOk()->json('data');
        $this->assertSame('staff', $saya['role']);
        $this->assertSame(['orders.manage', 'chat.reply'], $saya['permissions']);
        $this->assertSame($this->toko->uuid, $saya['store']['uuid']);

        $pemilik = $this->api('GET', '/seller/me', $this->tokenPemilik)->assertOk()->json('data');
        $this->assertSame('owner', $pemilik['role']);
        $this->assertSame(StoreStaff::PERMISSIONS, $pemilik['permissions']);
    }

    public function test_aturan_penambahan_staf(): void
    {
        $t = $this->tokenPemilik;
        $u = User::factory()->create();

        $this->api('POST', '/seller/staff', $t, ['email' => 'tidak-ada@nexora.test', 'permissions' => ['chat.reply']])->assertStatus(422)->assertJsonValidationErrors(['email']);
        $this->api('POST', '/seller/staff', $t, ['email' => $this->pemilik->email, 'permissions' => ['chat.reply']])->assertStatus(422)->assertJsonValidationErrors(['email']);

        $admin = User::factory()->create();
        $admin->assignRole('admin');
        $this->api('POST', '/seller/staff', $t, ['email' => $admin->email, 'permissions' => ['chat.reply']])->assertStatus(422)->assertJsonValidationErrors(['email']);

        $this->api('POST', '/seller/staff', $t, ['email' => $u->email, 'permissions' => []])->assertStatus(422)->assertJsonValidationErrors(['permissions']);
        $this->api('POST', '/seller/staff', $t, ['email' => $u->email, 'permissions' => ['finance.all']])->assertStatus(422)->assertJsonValidationErrors(['permissions.0']);
        $this->api('POST', '/seller/staff', $t, ['email' => $u->email, 'permissions' => ['chat.reply', 'chat.reply']])->assertStatus(422);
        $this->assertSame(0, StoreStaff::query()->count());

        $this->api('POST', '/seller/staff', $t, ['email' => $u->email, 'permissions' => ['chat.reply']])->assertCreated();
        $this->api('POST', '/seller/staff', $t, ['email' => $u->email, 'permissions' => ['chat.reply']])->assertStatus(422)->assertJsonValidationErrors(['email']);

        for ($i = 1; $i < StoreStaffServiceBatas::MAKS; $i++) {
            StoreStaff::query()->create(['store_id' => $this->toko->id, 'user_id' => User::factory()->create()->id, 'permissions' => ['chat.reply'], 'status' => 'active']);
        }

        $baru = User::factory()->create();
        $this->api('POST', '/seller/staff', $t, ['email' => $baru->email, 'permissions' => ['chat.reply']])->assertStatus(422)->assertJsonValidationErrors(['email']);
    }

    public function test_izin_menentukan_akses(): void
    {
        [$staf, $token] = $this->tambah(['orders.manage']);

        foreach (['/seller/orders', '/seller/disputes'] as $uri) {
            $this->api('GET', $uri, $token)->assertOk();
        }

        foreach (['/seller/products', '/seller/vouchers', '/seller/dashboard', '/seller/conversations', '/seller/followers', '/seller/reviews', '/seller/wallet', '/seller/withdrawals', '/seller/store', '/seller/staff'] as $uri) {
            $this->api('GET', $uri, $token)->assertForbidden();
        }

        $this->api('PATCH', '/seller/staff/' . $staf->uuid, $this->tokenPemilik, [
            'permissions' => ['products.manage', 'vouchers.manage', 'reports.view', 'chat.reply', 'orders.manage'],
        ])->assertOk();

        foreach (['/seller/products', '/seller/vouchers', '/seller/dashboard', '/seller/conversations', '/seller/followers', '/seller/reviews', '/seller/orders'] as $uri) {
            $this->api('GET', $uri, $token)->assertOk();
        }

        // Keuangan, profil toko dan kelola staf tetap hanya untuk pemilik, apa pun izinnya.
        foreach (['/seller/wallet', '/seller/withdrawals', '/seller/store', '/seller/store/bank-accounts', '/seller/staff'] as $uri) {
            $this->api('GET', $uri, $token)->assertForbidden();
        }

        $this->api('POST', '/seller/staff', $token, ['email' => 'x@nexora.test', 'permissions' => ['chat.reply']])->assertForbidden();
        $this->api('PATCH', '/seller/store', $token, ['name' => 'Diganti Staf'])->assertForbidden();

        $pembeli = User::factory()->create();
        $this->api('GET', '/seller/orders', $pembeli->createToken('uji')->plainTextToken)->assertForbidden();
    }

    public function test_izin_dikurangi_dan_dicabut_berlaku_seketika_lalu_bisa_ditambah_ulang(): void
    {
        [$staf, $token] = $this->tambah(['orders.manage', 'products.manage']);

        $this->api('GET', '/seller/products', $token)->assertOk();

        $this->api('PATCH', '/seller/staff/' . $staf->uuid, $this->tokenPemilik, ['permissions' => ['orders.manage']])->assertOk();
        $this->api('GET', '/seller/products', $token)->assertForbidden();
        $this->api('GET', '/seller/orders', $token)->assertOk();

        $this->api('DELETE', '/seller/staff/' . $staf->uuid, $this->tokenPemilik)->assertOk();
        $this->api('GET', '/seller/orders', $token)->assertForbidden();
        $this->assertSame([], $this->api('GET', '/seller/staff', $this->tokenPemilik)->json('data'));
        $this->assertSame(2 + 1, $staf->notifications()->count() + 0);

        $this->api('DELETE', '/seller/staff/' . $staf->uuid, $this->tokenPemilik)->assertNotFound();
        $this->api('PATCH', '/seller/staff/' . $staf->uuid, $this->tokenPemilik, ['permissions' => ['chat.reply']])->assertNotFound();

        $this->api('POST', '/seller/staff', $this->tokenPemilik, ['email' => $staf->email, 'permissions' => ['chat.reply']])->assertCreated();
        $this->api('GET', '/seller/conversations', $token)->assertOk();
        $this->api('GET', '/seller/orders', $token)->assertForbidden();
        $this->assertSame(1, StoreStaff::query()->where('user_id', $staf->id)->count());
    }

    public function test_pemilik_tetap_punya_semua_akses(): void
    {
        foreach (['/seller/orders', '/seller/products', '/seller/vouchers', '/seller/dashboard', '/seller/conversations', '/seller/followers', '/seller/wallet', '/seller/store', '/seller/staff'] as $uri) {
            $this->api('GET', $uri, $this->tokenPemilik)->assertOk();
        }
    }
}

final class StoreStaffServiceBatas
{
    public const MAKS = \App\Services\StoreStaffService::MAKS_STAF;
}