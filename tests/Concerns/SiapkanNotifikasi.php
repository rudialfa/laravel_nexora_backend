<?php

namespace Tests\Concerns;

use App\Models\Conversation;
use App\Models\Store;
use App\Models\User;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/** Bantuan bersama untuk tes notifikasi: notifikasi langsung di database dan helper chat. */
trait SiapkanNotifikasi
{
    use SiapkanSengketa;

    protected function aturNotifikasi(): void
    {
        $this->aturSengketa();

        Storage::fake('local');
        config(['queue.default' => 'sync', 'push.driver' => 'null']);
    }

    /** Jenis notifikasi milik pengguna ini, urut menurut nama. Opsi: hanya satu kategori. */
    protected function jenis(User $user, ?string $kategori = null): array
    {
        $q = DatabaseNotification::query()->where('notifiable_type', $user->getMorphClass())->where('notifiable_id', $user->id);

        if ($kategori !== null) {
            $q->where('data', 'like', '%"category":"' . $kategori . '"%');
        }

        return $q->pluck('type')->sort()->values()->all();
    }

    protected function notif(User $user, string $type): ?DatabaseNotification
    {
        return DatabaseNotification::query()
            ->where('notifiable_type', $user->getMorphClass())
            ->where('notifiable_id', $user->id)
            ->where('type', $type)
            ->first();
    }

    /** Notifikasi langsung di database. Opsi: type, judul, isi, target, dibaca, waktu. */
    protected function buatNotif(User $user, string $kategori, array $o = []): DatabaseNotification
    {
        $n = DatabaseNotification::query()->create([
            'id'              => (string) Str::uuid(),
            'type'            => $o['type'] ?? "{$kategori}.uji",
            'notifiable_type' => $user->getMorphClass(),
            'notifiable_id'   => $user->id,
            'data'            => ['category' => $kategori, 'title' => $o['judul'] ?? 'Judul uji', 'body' => $o['isi'] ?? 'Isi uji', 'target' => $o['target'] ?? null, 'count' => 1],
            'read_at'         => $o['dibaca'] ?? null,
        ]);

        if (isset($o['waktu'])) {
            $n->forceFill(['created_at' => $o['waktu'], 'updated_at' => $o['waktu']])->save();
        }

        return $n->fresh();
    }

    protected function mulaiPercakapan(User $pembeli, Store $toko): Conversation
    {
        return Conversation::create(['user_id' => $pembeli->id, 'store_id' => $toko->id])->fresh();
    }

    /** Kirim pesan chat lewat API (multipart). Penghitung laju dibersihkan. */
    protected function kirimChat(string $token, string $conversationUuid, array $data)
    {
        Cache::flush();

        $this->app['auth']->forgetGuards();
        $this->flushHeaders();
        $this->withToken($token);

        return $this->post("/api/v1/conversations/{$conversationUuid}/messages", $data, ['Accept' => 'application/json']);
    }
}
