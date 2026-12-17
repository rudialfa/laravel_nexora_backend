<?php

namespace App\Console\Commands;

use App\Models\PpobPascaProduct;
use App\Services\Iak\PostpaidService;
use Illuminate\Console\Command;

class SyncPascaProducts extends Command
{
    protected $signature = 'ppob:sync-pasca {--dry-run : Hanya menampilkan ringkasan, tidak menulis ke database}';

    protected $description = 'Sinkronkan daftar layanan tagihan (pascabayar) dari IAK';

    public function handle(PostpaidService $iak): int
    {
        $boleh = (array) config('ppob.pasca.categories', []);
        $list = $iak->pricelist();

        if ($list === []) {
            $this->error('Daftar dari IAK kosong. Tidak ada yang diubah.');

            return self::FAILURE;
        }

        $dry = (bool) $this->option('dry-run');
        $lihat = [];
        $baru = 0;
        $ubah = 0;
        $lewat = 0;
        $per = [];

        foreach ($list as $i) {
            $code = trim((string) ($i['code'] ?? ''));
            $tipe = trim((string) ($i['type'] ?? ''));
            $kat = strtolower($tipe);
            $nama = trim((string) ($i['name'] ?? ''));

            if ($code === '' || $nama === '' || $tipe !== $kat || ! in_array($kat, $boleh, true) || str_contains(strtoupper($code), 'TEST')) {
                $lewat++;

                continue;
            }

            $lihat[] = $code;
            $per[$kat] = ($per[$kat] ?? 0) + 1;

            $data = [
                'name'       => mb_substr($nama, 0, 200),
                'category'   => $kat,
                'admin_fee'  => max(0, (int) ($i['fee'] ?? 0)),
                'commission' => max(0, (int) ($i['komisi'] ?? 0)),
                'status'     => 'active',
                'synced_at'  => now(),
            ];

            $ada = PpobPascaProduct::query()->where('code', $code)->first();

            if ($ada === null) {
                $baru++;

                if (! $dry) {
                    PpobPascaProduct::query()->create(['code' => mb_substr($code, 0, 60)] + $data);
                }
            } else {
                $ubah++;

                if (! $dry) {
                    $ada->forceFill($data)->save();
                }
            }
        }

        $nonaktif = 0;

        if (! $dry && count($lihat) > 50) {
            $nonaktif = PpobPascaProduct::query()
                ->where('status', 'active')
                ->whereNotIn('code', $lihat)
                ->update(['status' => 'inactive']);
        }

        ksort($per);
        foreach ($per as $k => $n) {
            $this->line(str_pad($k, 12) . $n);
        }

        $this->info(($dry ? '[uji coba] ' : '') . "Baru: $baru, diperbarui: $ubah, dilewati: $lewat, dinonaktifkan: $nonaktif");

        return self::SUCCESS;
    }
}
