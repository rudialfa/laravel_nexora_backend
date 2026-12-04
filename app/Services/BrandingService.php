<?php

namespace App\Services;

use App\Models\Setting;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/** Logo aplikasi. Gambar diproses ulang menjadi PNG; berkas lama dihapus saat diganti. */
class BrandingService
{
    private const PENGATURAN = 'branding.logo_path';

    /** @return array{logo_url: string} */
    public function updateLogo(User $admin, UploadedFile $file): array
    {
        // Gagal lebih dulu bila baris pengaturan belum ada (seeder belum dijalankan).
        Setting::query()->where('name', self::PENGATURAN)->firstOrFail();

        if (! function_exists('imagecreatefromstring')) {
            throw ValidationException::withMessages(['logo' => ['Ekstensi GD belum aktif di server.']]);
        }

        $isi    = @file_get_contents($file->getRealPath());
        $gambar = $isi === false ? false : @imagecreatefromstring($isi);

        if ($gambar === false) {
            throw ValidationException::withMessages(['logo' => ['Berkas bukan gambar yang valid.']]);
        }

        imagealphablending($gambar, false);
        imagesavealpha($gambar, true);

        ob_start();
        imagepng($gambar);
        $png = (string) ob_get_clean();
        imagedestroy($gambar);

        $disk = Storage::disk('public');
        $path = 'branding/logo-' . Str::lower(Str::random(16)) . '.png';
        $lama = Setting::getValue(self::PENGATURAN);

        $disk->put($path, $png);
        Setting::put(self::PENGATURAN, $path, $admin->id);

        if (is_string($lama) && $lama !== '') {
            $disk->delete($lama);
        }

        return ['logo_url' => $disk->url($path)];
    }

    public function removeLogo(User $admin): void
    {
        $lama = Setting::getValue(self::PENGATURAN);

        Setting::put(self::PENGATURAN, null, $admin->id);

        if (is_string($lama) && $lama !== '') {
            Storage::disk('public')->delete($lama);
        }
    }
}