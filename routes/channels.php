<?php

use App\Models\User;
use App\Support\ChatChannels;
use Illuminate\Support\Facades\Broadcast;

/*
| Kanal privat chat. Aturan akses ada di ChatChannels supaya bisa diuji tanpa server WebSocket.
|   conversation.{uuid} : peserta percakapan (pembeli, pemilik toko, atau staff berizin chat.reply)
|   user.{uuid}         : kotak masuk pembeli (hanya pemilik akun)
|   store.{uuid}        : kotak masuk toko (pemilik atau staff berizin chat.reply)
*/
Broadcast::channel('conversation.{uuid}', fn (User $user, string $uuid) => ChatChannels::conversation($user, $uuid));
Broadcast::channel('user.{uuid}', fn (User $user, string $uuid) => ChatChannels::user($user, $uuid));
Broadcast::channel('store.{uuid}', fn (User $user, string $uuid) => ChatChannels::store($user, $uuid));