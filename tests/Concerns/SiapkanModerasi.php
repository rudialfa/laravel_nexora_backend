<?php

namespace Tests\Concerns;

use App\Models\User;

/** Bantuan bersama untuk tes moderasi admin: akun berperan tertentu dan daftar ID dari respons. */
trait SiapkanModerasi
{
    use SiapkanSosial;

    protected function aturModerasi(): void
    {
        $this->aturSosial();

        config(['queue.default' => 'sync', 'push.driver' => 'null']);
    }

    /**
     * Akun dengan peran tertentu. Opsi: nama, telepon.
     *
     * @return array{0: User, 1: string} pengguna dan token
     */
    protected function akunPeran(string $peran, array $o = []): array
    {
        $this->urut++;

        $u = User::create(['name' => $o['nama'] ?? "Akun {$this->urut}", 'email' => "akun{$this->urut}@nexora.test", 'password' => 'Rahasia123']);

        if (isset($o['telepon'])) {
            $u->forceFill(['phone' => $o['telepon']])->save();
        }

        $u->assignRole($peran);

        return [$u->fresh(), $u->createToken('test', ['*'], now()->addDay())->plainTextToken];
    }

    protected function ids($res): array
    {
        return collect($res->json('data'))->pluck('id')->all();
    }
}
