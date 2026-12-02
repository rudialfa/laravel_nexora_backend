<?php

namespace App\Console\Commands;

use App\Models\DeviceToken;
use App\Models\User;
use App\Services\Push\PushManager;
use App\Services\Push\PushSender;
use Illuminate\Console\Command;

class PushTestCommand extends Command
{
    protected $signature = 'nexora:push-test {email : Email pengguna yang perangkatnya akan dites}';

    protected $description = 'Mengirim satu push uji ke semua perangkat pengguna. Hanya untuk lingkungan lokal.';

    public function handle(PushManager $manager): int
    {
        if ($this->laravel->environment('production')) {
            $this->error('Perintah ini hanya untuk lingkungan pengembangan dan menolak berjalan di production.');

            return self::FAILURE;
        }

        $user = User::query()->where('email', strtolower(trim((string) $this->argument('email'))))->first();

        if ($user === null) {
            $this->error('Pengguna tidak ditemukan.');

            return self::FAILURE;
        }

        $perangkat = DeviceToken::query()->where('user_id', $user->id)->orderBy('id')->get();

        if ($perangkat->isEmpty()) {
            $this->warn('Pengguna ini belum punya perangkat terdaftar.');

            return self::SUCCESS;
        }

        $pengirim = $manager->driver();
        $hasil    = [PushSender::SENT => 0, PushSender::INVALID => 0, PushSender::FAILED => 0];

        foreach ($perangkat as $d) {
            $r = $pengirim->send($d->token, $d->platform, [
                'title' => 'Tes notifikasi Nexora',
                'body'  => 'Jika Anda melihat ini, push sudah berfungsi.',
                'data'  => ['type' => 'test', 'category' => 'system'],
                'tag'   => 'push-test',
            ]);

            $hasil[$r]++;

            if ($r === PushSender::INVALID) {
                $d->delete();
            }
        }

        $this->info('Penyiar: ' . class_basename($pengirim) . " | terkirim: {$hasil[PushSender::SENT]}, token mati dihapus: {$hasil[PushSender::INVALID]}, gagal: {$hasil[PushSender::FAILED]}");

        return $hasil[PushSender::FAILED] > 0 ? self::FAILURE : self::SUCCESS;
    }
}
