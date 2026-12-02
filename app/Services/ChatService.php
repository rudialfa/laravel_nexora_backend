<?php

namespace App\Services;

use App\Models\Conversation;
use App\Models\Message;
use App\Models\Store;
use App\Models\User;
use App\Support\MaskedName;
use DomainException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;
use App\Events\ChatMessagesRead;
use App\Events\ChatMessageSent;
use App\Models\StoreStaff;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Chat pembeli dan seller: percakapan, pesan, penanda dibaca, dan foto.
 * Aturan siapa boleh apa memakai Conversation::sideOf(), jadi staff toko otomatis ikut.
 */
class ChatService
{
    public const PESAN_TOKO_SENDIRI  = 'Anda tidak dapat mengobrol dengan toko Anda sendiri.';
    public const PESAN_TOKO_NONAKTIF = 'Toko sedang tidak aktif, pesan baru tidak dapat dikirim.';
    public const PESAN_FOTO_GAGAL    = 'Foto tidak dapat diproses.';
    public const PESAN_KOSONG        = 'Pesan atau foto wajib diisi.';

    /** Foto chat disimpan di disk privat, bukan disk publik. */
    private const DISK = 'local';

    // ------------------------------------------------------------ PERCAKAPAN

    /**
     * Memulai percakapan dengan toko aktif, atau membuka yang sudah ada.
     *
     * @return array{conversation: Conversation, created: bool}
     *
     * @throws ValidationException
     */
    public function start(User $user, string $slug): array
    {
        $toko = Store::query()->where('slug', $slug)->where('status', 'active')->firstOrFail();

        if ((int) $toko->owner_id === (int) $user->id) {
            $this->tolak('store', self::PESAN_TOKO_SENDIRI);
        }

        try {
            $c    = Conversation::query()->firstOrCreate(['user_id' => $user->id, 'store_id' => $toko->id]);
            $baru = $c->wasRecentlyCreated;
        } catch (UniqueConstraintViolationException) {
            $c    = Conversation::query()->where('user_id', $user->id)->where('store_id', $toko->id)->firstOrFail();
            $baru = false;
        }

        return ['conversation' => Conversation::query()->with(['store', 'buyer'])->findOrFail($c->id), 'created' => $baru];
    }

    /**
     * Percakapan yang boleh dibuka pengguna ini. Orang asing dan percakapan yang tidak ada: 404.
     *
     * @return array{0: Conversation, 1: string} percakapan dan sisi pengguna ("buyer" atau "store")
     */
    public function access(User $user, string $uuid): array
    {
        $c    = Conversation::query()->with(['store', 'buyer'])->where('uuid', strtolower($uuid))->first();
        $sisi = $c?->sideOf($user);

        if ($c === null || $sisi === null) {
            abort(404);
        }

        return [$c, $sisi];
    }

    /** @return array<string, mixed> */
    public function detail(User $user, string $uuid): array
    {
        [$c, $sisi] = $this->access($user, $uuid);

        return $this->presentConversation($c, $sisi, $this->terakhir($c));
    }

    /**
     * @param  array<string, mixed>  $filter
     * @return array{items: array<int, array<string, mixed>>, meta: array<string, int>}
     */
    public function listForBuyer(User $user, array $filter): array
    {
        return $this->daftar(Conversation::query()->where('user_id', $user->id), Conversation::SIDE_BUYER, $filter);
    }

    /**
     * @param  array<string, mixed>  $filter
     * @return array{items: array<int, array<string, mixed>>, meta: array<string, int>}
     */
    public function listForStore(Store $store, array $filter): array
    {
        return $this->daftar(Conversation::query()->where('store_id', $store->id), Conversation::SIDE_STORE, $filter);
    }

    /** @return array{as_buyer: int, as_seller: int, total: int} */
    public function unreadCount(User $user): array
    {
        $pembeli = (int) Conversation::query()->where('user_id', $user->id)->sum('buyer_unread_count');
        $penjual = (int) Conversation::query()
            ->whereIn('store_id', Store::query()->where('owner_id', $user->id)->select('id'))
            ->sum('store_unread_count');

        return ['as_buyer' => $pembeli, 'as_seller' => $penjual, 'total' => $pembeli + $penjual];
    }

    // ----------------------------------------------------------------- PESAN

    /**
     * Pesan dalam satu percakapan, urut dari lama ke baru.
     * "after": pesan yang lebih baru dari acuan. "before": riwayat yang lebih lama. Tanpa keduanya: yang terbaru.
     *
     * @param  array<string, mixed>  $filter
     * @return array{items: array<int, array<string, mixed>>, meta: array<string, mixed>}
     *
     * @throws ValidationException
     */
    public function messages(User $user, string $uuid, array $filter): array
    {
        [$c, $sisi] = $this->access($user, $uuid);

        $batas = (int) ($filter['limit'] ?? 30);
        $q     = Message::query()->where('conversation_id', $c->id)->with('attachments');

        if (filled($filter['after'] ?? null)) {
            $acuan = $this->idAcuan($c, (string) $filter['after'], 'after');

            $baris   = $q->where('id', '>', $acuan)->orderBy('id')->limit($batas + 1)->get();
            $lanjut  = $baris->count() > $batas;
            $baris   = $baris->take($batas);
        } else {
            if (filled($filter['before'] ?? null)) {
                $q->where('id', '<', $this->idAcuan($c, (string) $filter['before'], 'before'));
            }

            $baris   = $q->orderByDesc('id')->limit($batas + 1)->get();
            $lanjut  = $baris->count() > $batas;
            $baris   = $baris->take($batas)->reverse()->values();
        }

        $segar = Conversation::query()->whereKey($c->id)->first();

        return [
            'items' => $baris->map(fn(Message $m) => $this->presentMessage($m, $c, $sisi))->values()->all(),
            'meta'  => [
                'has_more'     => $lanjut,
                'unread_count' => (int) ($sisi === Conversation::SIDE_BUYER ? $segar->buyer_unread_count : $segar->store_unread_count),
            ],
        ];
    }

    /**
     * Mengirim pesan teks, foto, atau keduanya.
     *
     * @return array<string, mixed> pesan yang terkirim
     *
     * @throws ValidationException
     */
    public function send(User $user, string $uuid, ?string $isi, ?UploadedFile $foto): array
    {
        [$c, $sisi] = $this->access($user, $uuid);

        if ($c->store === null || $c->store->status !== 'active') {
            $this->tolak('conversation', self::PESAN_TOKO_NONAKTIF);
        }

        $teks     = $this->bersihkan($isi);
        $lampiran = [];
        $biner    = null;
        $path     = null;

        if ($foto !== null) {
            $biner      = $this->prosesFoto($foto);
            $path       = "chat/{$c->uuid}/" . Str::random(40) . '.jpg';
            $lampiran[] = ['path' => $path, 'mime_type' => 'image/jpeg', 'size_bytes' => strlen($biner)];
        }

        if ($teks === null && $lampiran === []) {
            $this->tolak('body', self::PESAN_KOSONG);
        }

        try {
            if ($path !== null) {
                Storage::disk(self::DISK)->put($path, $biner);
            }

            $pesan = DB::transaction(function () use ($c, $user, $teks, $lampiran) {
                $p = $c->postMessage($user, $teks, $lampiran);

                $this->segarkan((int) $c->id);

                return $p;
            });
        } catch (DomainException $e) {
            $this->hapus($path);

            $this->tolak('conversation', $e->getMessage());
        } catch (Throwable $e) {
            $this->hapus($path);

            throw $e;
        }

        $hasil = $this->presentMessage($pesan->fresh('attachments'), $c, $sisi);

        $this->siarkanPesan($c, $hasil, $sisi);

        try {
            app(\App\Services\NotificationService::class)->chatMessage($c, $hasil, $sisi);
        } catch (Throwable $e) {
            Log::warning('Notifikasi chat gagal', ['kelas' => class_basename($e)]);
        }

        return $hasil;
    }

    /**
     * Menandai pesan dari lawan bicara sudah dibaca.
     *
     * @return array{marked: int, unread_count: int}
     */
    public function markRead(User $user, string $uuid): array
    {
        [$c] = $this->access($user, $uuid);

        $jumlah = DB::transaction(function () use ($c, $user) {
            $n = $c->markReadBy($user);

            $this->segarkan((int) $c->id);

            return $n;
        });

        $this->siarkanDibaca($c, (string) $c->sideOf($user), (int) $jumlah);

        try {
            app(\App\Services\NotificationService::class)->chatRead($user, $c);
        } catch (Throwable $e) {
            Log::warning('Notifikasi chat gagal', ['kelas' => class_basename($e)]);
        }

        return ['marked' => (int) $jumlah, 'unread_count' => 0];
    }

    /**
     * Informasi koneksi WebSocket untuk aplikasi: kunci publik, alamat, dan kanal kotak masuk milik pengguna.
     * Rahasia aplikasi tidak pernah dikirim.
     *
     * @return array<string, mixed>
     */
    public function realtime(User $user): array
    {
        $kunci = config('broadcasting.connections.reverb.key');

        if (config('broadcasting.default') !== 'reverb' || blank($kunci)) {
            return ['enabled' => false];
        }

        $opsi = (array) config('broadcasting.connections.reverb.options', []);

        $staf = StoreStaff::query()->where('user_id', $user->id)->where('status', 'active')->get()
            ->filter(fn ($s) => in_array(Conversation::STAFF_PERMISSION, $s->permissions ?? [], true))
            ->pluck('store_id');

        $toko = Store::query()
            ->where(fn ($q) => $q->where('owner_id', $user->id)->orWhereIn('id', $staf))
            ->orderBy('id')
            ->pluck('uuid')
            ->all();

        return [
            'enabled'       => true,
            'key'           => (string) $kunci,
            'host'          => $opsi['host'] ?? null,
            'port'          => (int) ($opsi['port'] ?? 443),
            'scheme'        => $opsi['scheme'] ?? 'https',
            'auth_endpoint' => url('/api/v1/broadcasting/auth'),
            'channels'      => [
                'inbox'        => array_merge(['user.'.$user->uuid], array_map(fn (string $u) => 'store.'.$u, $toko)),
                'conversation' => 'conversation.{id}',
            ],
            'events'        => ['message.sent', 'messages.read'],
        ];
    }

    /**
     * Menyiarkan pesan baru ke kanal percakapan dan kotak masuk pihak lawan.
     * Kegagalan siaran hanya dicatat: pengiriman pesan tidak boleh ikut gagal.
     *
     * @param  array<string, mixed>  $pesan
     */
    private function siarkanPesan(Conversation $c, array $pesan, string $sisi): void
    {
        try {
            $segar = Conversation::query()->with(['store', 'buyer'])->findOrFail($c->id);
            $inbox = $sisi === Conversation::SIDE_BUYER ? 'store.'.$segar->store?->uuid : 'user.'.$segar->buyer?->uuid;

            // "mine" bergantung pada penerima, jadi klien menghitungnya sendiri dari "side".
            unset($pesan['mine']);

            broadcast(new ChatMessageSent(
                [
                    'conversation_id' => $segar->uuid,
                    'message'         => $pesan,
                    'unread'          => ['buyer' => (int) $segar->buyer_unread_count, 'store' => (int) $segar->store_unread_count],
                ],
                ['conversation.'.$segar->uuid, $inbox]
            ))->toOthers();
        } catch (Throwable $e) {
            Log::warning('Siaran chat gagal', ['jenis' => 'message.sent', 'kelas' => class_basename($e)]);
        }
    }

    /** Menyiarkan penanda dibaca ke percakapan dan kotak masuk pembaca (untuk sinkron di perangkat lain). */
    private function siarkanDibaca(Conversation $c, string $sisi, int $jumlah): void
    {
        if ($jumlah <= 0 || $sisi === '') {
            return;
        }

        try {
            $segar = Conversation::query()->with(['store', 'buyer'])->findOrFail($c->id);
            $inbox = $sisi === Conversation::SIDE_BUYER ? 'user.'.$segar->buyer?->uuid : 'store.'.$segar->store?->uuid;

            broadcast(new ChatMessagesRead(
                [
                    'conversation_id' => $segar->uuid,
                    'reader_side'     => $sisi,
                    'marked'          => $jumlah,
                    'read_at'         => now()->toIso8601String(),
                    'unread'          => ['buyer' => (int) $segar->buyer_unread_count, 'store' => (int) $segar->store_unread_count],
                ],
                ['conversation.'.$segar->uuid, $inbox]
            ))->toOthers();
        } catch (Throwable $e) {
            Log::warning('Siaran chat gagal', ['jenis' => 'messages.read', 'kelas' => class_basename($e)]);
        }
    }

    /** Foto pesan, hanya untuk peserta percakapan. */
    public function imageResponse(User $user, string $conversationUuid, string $messageUuid): StreamedResponse
    {
        [$c] = $this->access($user, $conversationUuid);

        $m = Message::query()
            ->where('conversation_id', $c->id)
            ->where('uuid', strtolower($messageUuid))
            ->with('attachments')
            ->first();

        $a = $m?->attachments->first();

        if ($a === null || ! Storage::disk(self::DISK)->exists($a->path)) {
            abort(404);
        }

        return Storage::disk(self::DISK)->response($a->path, null, [
            'Content-Type'           => 'image/jpeg',
            'Cache-Control'          => 'private, max-age=3600',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    // ------------------------------------------------------------- TAMPILAN

    /** @return array<string, mixed> */
    public function presentConversation(Conversation $c, string $sisi, ?Message $terakhir = null): array
    {
        $c->loadMissing(['store', 'buyer']);

        $lawan = $sisi === Conversation::SIDE_BUYER
            ? [
                'type'     => 'store',
                'id'       => $c->store?->uuid,
                'name'     => $c->store?->name,
                'slug'     => $c->store?->slug,
                'logo_url' => $c->store?->logo_path ? Storage::disk('public')->url($c->store->logo_path) : null,
                'is_open'  => (bool) $c->store?->is_open,
            ]
            : ['type' => 'buyer', 'name' => MaskedName::of($c->buyer?->name)];

        $belum = $sisi === Conversation::SIDE_BUYER ? $c->buyer_unread_count : $c->store_unread_count;

        return [
            'id'              => $c->uuid,
            'side'            => $sisi,
            'counterpart'     => $lawan,
            'unread_count'    => (int) $belum,
            'last_message'    => $terakhir === null ? null : [
                'mine'      => $terakhir->sender_side === $sisi,
                'type'      => $terakhir->type,
                'preview'   => $terakhir->body === null ? null : Str::limit($terakhir->body, 100),
                'has_image' => $terakhir->attachments->isNotEmpty(),
                'sent_at'   => $this->iso($terakhir->created_at),
            ],
            'last_message_at' => $this->iso($c->last_message_at),
            'can_send'        => $c->store?->status === 'active',
        ];
    }

    /** @return array<string, mixed> */
    public function presentMessage(Message $m, Conversation $c, string $sisi): array
    {
        $m->loadMissing('attachments');

        $lampiran = $m->attachments->first();

        return [
            'id'      => $m->uuid,
            'side'    => $m->sender_side,
            'mine'    => $m->sender_side === $sisi,
            'type'    => $m->type,
            'body'    => $m->body,
            'image'   => $lampiran === null ? null : [
                'url'        => url("/api/v1/conversations/{$c->uuid}/messages/{$m->uuid}/image"),
                'size_bytes' => (int) $lampiran->size_bytes,
            ],
            'sent_at' => $this->iso($m->created_at),
            'read_at' => $this->iso($m->read_at),
        ];
    }

    // ---------------------------------------------------------------- PRIVAT

    /** @return array{items: array<int, array<string, mixed>>, meta: array<string, int>} */
    private function daftar(Builder $q, string $sisi, array $filter): array
    {
        $q->whereNotNull('last_message_at')->with(['store', 'buyer'])->orderByDesc('last_message_at')->orderByDesc('id');

        if (filter_var($filter['unread'] ?? false, FILTER_VALIDATE_BOOLEAN)) {
            $q->where($sisi === Conversation::SIDE_BUYER ? 'buyer_unread_count' : 'store_unread_count', '>', 0);
        }

        $hal   = $q->paginate((int) ($filter['per_page'] ?? 15), ['*'], 'page', (int) ($filter['page'] ?? 1));
        $ids   = $hal->getCollection()->pluck('id');
        $akhir = Message::query()->whereIn('conversation_id', $ids)->selectRaw('max(id) as mid')->groupBy('conversation_id')->pluck('mid');
        $pesan = Message::query()->with('attachments')->whereIn('id', $akhir)->get()->keyBy('conversation_id');

        return [
            'items' => $hal->getCollection()->map(fn(Conversation $c) => $this->presentConversation($c, $sisi, $pesan->get($c->id)))->values()->all(),
            'meta'  => [
                'current_page' => $hal->currentPage(),
                'per_page'     => $hal->perPage(),
                'total'        => $hal->total(),
                'last_page'    => $hal->lastPage(),
            ],
        ];
    }

    private function terakhir(Conversation $c): ?Message
    {
        return Message::query()->where('conversation_id', $c->id)->with('attachments')->orderByDesc('id')->first();
    }

    /** Jumlah belum dibaca selalu dihitung ulang dari data pesan, bukan ditambah atau dikurangi. */
    private function segarkan(int $conversationId): void
    {
        $belumUntukPembeli = Message::query()->where('conversation_id', $conversationId)->where('sender_side', Conversation::SIDE_STORE)->whereNull('read_at')->count();
        $belumUntukToko    = Message::query()->where('conversation_id', $conversationId)->where('sender_side', Conversation::SIDE_BUYER)->whereNull('read_at')->count();

        Conversation::query()->whereKey($conversationId)->update([
            'buyer_unread_count' => $belumUntukPembeli,
            'store_unread_count' => $belumUntukToko,
        ]);
    }

    /** @throws ValidationException */
    private function idAcuan(Conversation $c, string $uuid, string $kolom): int
    {
        $id = Message::query()->where('conversation_id', $c->id)->where('uuid', strtolower($uuid))->value('id');

        if ($id === null) {
            $this->tolak($kolom, 'Pesan acuan tidak ditemukan.');
        }

        return (int) $id;
    }

    /** Membuang karakter kontrol (kecuali baris baru dan tab). Hasil kosong menjadi null. */
    private function bersihkan(?string $teks): ?string
    {
        if ($teks === null) {
            return null;
        }

        $teks = trim((string) preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', $teks));

        return $teks === '' ? null : $teks;
    }

    /**
     * Foto diubah menjadi JPEG baru (maksimal 1600 px). Metadata dan muatan tersembunyi tidak ikut terbawa.
     *
     * @throws ValidationException
     */
    private function prosesFoto(UploadedFile $f): string
    {
        $isi    = @file_get_contents((string) $f->getRealPath());
        $gambar = $isi === false ? false : @imagecreatefromstring($isi);

        if ($gambar === false) {
            $this->tolak('photo', self::PESAN_FOTO_GAGAL);
        }

        $w     = imagesx($gambar);
        $h     = imagesy($gambar);
        $skala = min(1, 1600 / max($w, $h));
        $lw    = max(1, (int) round($w * $skala));
        $lh    = max(1, (int) round($h * $skala));

        $kanvas = imagecreatetruecolor($lw, $lh);
        imagefill($kanvas, 0, 0, imagecolorallocate($kanvas, 255, 255, 255));
        imagecopyresampled($kanvas, $gambar, 0, 0, 0, 0, $lw, $lh, $w, $h);

        ob_start();
        imagejpeg($kanvas, null, 85);

        return (string) ob_get_clean();
    }

    private function hapus(?string $path): void
    {
        if ($path !== null) {
            Storage::disk(self::DISK)->delete($path);
        }
    }

    private function iso(mixed $nilai): ?string
    {
        return $nilai === null ? null : Carbon::parse($nilai)->toIso8601String();
    }

    /** @throws ValidationException */
    private function tolak(string $field, string $pesan): never
    {
        throw ValidationException::withMessages([$field => [$pesan]]);
    }
}
