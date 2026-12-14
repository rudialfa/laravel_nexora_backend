<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\AuthService;
use Illuminate\Http\Request;

/** Halaman web untuk tautan verifikasi email (tautan bertanda tangan digital). */
class EmailVerificationPageController extends Controller
{
    public function __construct(private readonly AuthService $auth) {}

    public function __invoke(Request $request, string $id, string $hash)
    {
        $user = User::query()->where('uuid', $id)->first();

        if ($user === null || ! hash_equals(sha1($user->getEmailForVerification()), $hash)) {
            return response()->view('auth.email-verified', [
                'ok' => false,
                'pesan' => 'Tautan verifikasi tidak valid.',
            ], 403);
        }

        if (! $user->hasVerifiedEmail()) {
            $user->markEmailAsVerified();
            $this->auth->record($user->id, 'auth.email_verified', $request);
        }

        return view('auth.email-verified', [
            'ok' => true,
            'pesan' => 'Email Anda berhasil diverifikasi. Silakan kembali ke aplikasi Nexora.',
        ]);
    }
}