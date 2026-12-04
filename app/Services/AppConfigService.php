<?php

namespace App\Services;

use App\Models\Setting;
use App\Support\ColorContrast;
use Illuminate\Support\Facades\Storage;

/** Konfigurasi publik untuk aplikasi Flutter: merek, warna, dan susunan bagian beranda. */
class AppConfigService
{
    /** Warna bawaan; dipakai bila pengaturan kosong atau tidak sah. */
    public const WARNA_BAWAAN = [
        'primary'   => '#FF5F00',
        'secondary' => '#3C9AFB',
        'neutral'   => '#475569',
        'border'    => '#E2E8F0',
        'error'     => '#FF0000',
    ];

    public function __construct(private readonly PublicContentService $konten) {}

    /** @return array<string, mixed> */
    public function build(): array
    {
        $warna = [];

        foreach (self::WARNA_BAWAAN as $kunci => $bawaan) {
            $nilai = Setting::getValue("branding.{$kunci}_color", $bawaan);

            $warna[$kunci] = is_string($nilai) && ColorContrast::valid($nilai) ? strtoupper($nilai) : $bawaan;
        }

        $logo = Setting::getValue('branding.logo_path');

        $data = [
            'app' => [
                'name'             => (string) Setting::getValue('marketplace.name', 'Nexora'),
                'min_version'      => (string) Setting::getValue('app.min_version', '1.0.0'),
                'maintenance_mode' => (bool) Setting::getValue('marketplace.maintenance_mode', false),
            ],
            'branding' => [
                'logo_url' => is_string($logo) && $logo !== '' ? Storage::disk('public')->url($logo) : null,
                'colors'   => $warna,
            ],
            'home_sections' => $this->konten->sections(),
        ];

        // Penanda perubahan: aplikasi hanya perlu menerapkan ulang bila nilainya berbeda.
        return ['config_version' => substr(md5((string) json_encode($data)), 0, 12)] + $data;
    }
}