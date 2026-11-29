<?php

namespace App\Support;

use App\Models\Conversation;
use App\Models\Store;
use App\Models\StoreStaff;
use App\Models\User;

/** Aturan akses kanal siaran chat. Dipisah dari routes/channels.php agar teruji tanpa server WebSocket. */
final class ChatChannels
{
    /** Peserta percakapan: pembeli, pemilik toko, atau staff berizin chat.reply (aturan yang sama dengan API). */
    public static function conversation(User $user, string $uuid): bool
    {
        $c = Conversation::query()->with('store')->where('uuid', strtolower($uuid))->first();

        return $c !== null && $c->sideOf($user) !== null;
    }

    /** Kotak masuk pembeli: hanya pemilik akunnya. */
    public static function user(User $user, string $uuid): bool
    {
        return $user->uuid !== null && hash_equals(strtolower((string) $user->uuid), strtolower($uuid));
    }

    /** Kotak masuk toko: pemilik toko, atau staff aktif berizin chat.reply. */
    public static function store(User $user, string $uuid): bool
    {
        $toko = Store::query()->where('uuid', strtolower($uuid))->first();

        if ($toko === null) {
            return false;
        }

        if ((int) $toko->owner_id === (int) $user->id) {
            return true;
        }

        $staff = StoreStaff::query()
            ->where('store_id', $toko->id)
            ->where('user_id', $user->id)
            ->where('status', 'active')
            ->first();

        return $staff !== null && in_array(Conversation::STAFF_PERMISSION, $staff->permissions ?? [], true);
    }
}
