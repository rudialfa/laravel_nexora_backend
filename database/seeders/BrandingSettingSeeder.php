<?php

namespace Database\Seeders;

use App\Models\Setting;
use App\Services\AppConfigService;
use Illuminate\Database\Seeder;

class BrandingSettingSeeder extends Seeder
{
    /** firstOrCreate: perubahan dari admin tidak pernah ditimpa walau seeder dijalankan ulang. */
    public function run(): void
    {
        $nama = [
            'primary'   => 'Warna utama (tombol, aksen)',
            'secondary' => 'Warna sekunder (tautan, informasi)',
            'neutral'   => 'Warna teks sekunder (abu-abu)',
            'border'    => 'Warna garis dan bingkai',
            'error'     => 'Warna galat',
        ];

        foreach (AppConfigService::WARNA_BAWAAN as $kunci => $hex) {
            Setting::firstOrCreate(
                ['name' => "branding.{$kunci}_color"],
                ['value' => $hex, 'type' => 'string', 'section' => 'branding', 'is_public' => true, 'description' => $nama[$kunci]]
            );
        }

        Setting::firstOrCreate(
            ['name' => 'branding.logo_path'],
            ['value' => null, 'type' => 'string', 'section' => 'branding', 'is_public' => false, 'description' => 'Berkas logo (diubah lewat unggahan, bukan lewat pengaturan)']
        );

        Setting::firstOrCreate(
            ['name' => 'app.min_version'],
            ['value' => '1.0.0', 'type' => 'string', 'section' => 'app', 'is_public' => true, 'description' => 'Versi minimum aplikasi yang boleh dipakai']
        );
    }
}