<?php

namespace Tests\Concerns;

use App\Models\Conversation;
use App\Models\Message;
use App\Models\Store;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;

/** Bantuan bersama untuk tes chat: toko, pembeli, percakapan, dan pesan. */
trait SiapkanChat
{
    use SiapkanSosial;

    protected function aturChat(): void
    {
        $this->aturSosial();
        Storage::fake('local');
    }

    protected function mulaiChat(string $token, Store $toko)
    {
        return $this->kirim('POST', "/api/v1/stores/{$toko->slug}/conversation", [], $token);
    }

    /** Percakapan langsung di database (kosong). */
    protected function percakapan(User $pembeli, Store $toko): Conversation
    {
        return Conversation::create(['user_id' => $pembeli->id, 'store_id' => $toko->id])->fresh();
    }

    /** Pesan teks langsung lewat model (pengirim harus peserta percakapan). */
    protected function pesan(Conversation $c, User $pengirim, string $isi): Message
    {
        return $c->fresh()->postMessage($pengirim, $isi);
    }

    /** Permintaan multipart (untuk unggah foto). */
    protected function kirimMultipart(string $uri, array $data, ?string $token)
    {
        $this->app['auth']->forgetGuards();
        $this->flushHeaders();

        if ($token !== null) {
            $this->withToken($token);
        }

        return $this->post($uri, $data, ['Accept' => 'application/json']);
    }

    /** Kirim pesan lewat API. Penghitung laju dibersihkan karena banyak tes mengirim lebih dari 30 permintaan. */
    protected function kirimPesan(string $token, Conversation|string $c, array $data = [])
    {
        Cache::flush();

        $uuid = $c instanceof Conversation ? $c->uuid : $c;

        return $this->kirimMultipart("/api/v1/conversations/{$uuid}/messages", $data, $token);
    }

    /** @return array<int, string> isi pesan dari respons daftar pesan */
    protected function isiPesan($res): array
    {
        return collect($res->json('data'))->pluck('body')->all();
    }
}
