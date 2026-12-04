<?php

namespace App\Services;

use App\Models\Setting;
use App\Models\User;
use App\Support\ColorContrast;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;

/** Pengaturan marketplace untuk admin. Tipe divalidasi oleh Setting::put, rentang aman oleh service ini. */
class AdminSettingService
{
    /** nama => [minimum, maksimum] */
    private const BATAS = [
        'marketplace.commission_rate'    => [0, 100],
        'marketplace.service_fee'        => [0, 100000],
        'payment.expiry_hours'           => [1, 72],
        'order.auto_complete_days'       => [1, 14],
        'withdrawal.min_amount'          => [10000, 100000000],
        'shipping.platform_absorb_limit' => [0, 100000],
    ];

    /** Metode pembayaran yang sudah ditangani alur pembayaran. */
    private const METODE_BAYAR = ['bank_transfer', 'qris'];

    /** Pengaturan warna => kontras minimum terhadap putih (null = tanpa syarat kontras). */
    private const WARNA = [
        'branding.primary_color'   => 3.0,
        'branding.secondary_color' => null,
        'branding.neutral_color'   => 4.5,
        'branding.border_color'    => null,
        'branding.error_color'     => 3.0,
    ];

    /** @return array{sections: array<string, array<int, array<string, mixed>>>} */
    public function list(): array
    {
        $bagian = [];

        foreach (Setting::query()->orderBy('section')->orderBy('name')->get() as $s) {
            $bagian[$s->section][] = $this->item($s);
        }

        return ['sections' => $bagian];
    }

    /**
     * @return array<string, mixed>
     *
     * @throws ValidationException
     */
    public function update(User $admin, string $name, mixed $value): array
    {
        $setting = Setting::query()->where('name', $name)->firstOrFail();
        $value   = $this->periksa($name, $value);

        try {
            Setting::put($name, $value, $admin->id);
        } catch (InvalidArgumentException $e) {
            $this->reject($e->getMessage());
        }

        return $this->item($setting->fresh());
    }

    private function periksa(string $name, mixed $value): mixed
    {
        if (isset(self::BATAS[$name])) {
            [$min, $maks] = self::BATAS[$name];

            if (! is_numeric($value) || $value < $min || $value > $maks) {
                $this->reject("Nilai harus berupa angka antara {$min} dan {$maks}.");
            }
        }

        if (array_key_exists($name, self::WARNA)) {
            $value = $this->periksaWarna($name, $value);
        }

        if ($name === 'branding.logo_path') {
            $this->reject('Logo diubah lewat unggahan: POST /admin/branding/logo.');
        }

        if ($name === 'app.min_version' && (! is_string($value) || ! preg_match('/^\d{1,3}\.\d{1,3}\.\d{1,3}$/', $value))) {
            $this->reject('Versi harus berformat 1.2.3.');
        }

        if ($name === 'payment.allowed_types') {
            $sah = is_array($value)
                && $value !== []
                && array_is_list($value)
                && collect($value)->every(fn($v) => is_string($v) && in_array($v, self::METODE_BAYAR, true));

            if (! $sah) {
                $this->reject('Pilih satu atau lebih metode: ' . implode(', ', self::METODE_BAYAR) . '.');
            }

            return array_values(array_unique($value));
        }

        return $value;
    }

    /** @return array<string, mixed> */
    private function item(Setting $s): array
    {
        return [
            'name'        => $s->name,
            'value'       => Setting::getValue($s->name),
            'type'        => $s->type,
            'section'     => $s->section,
            'description' => $s->description,
            'is_public'   => (bool) $s->is_public,
            'updated_at'  => $s->updated_at === null ? null : Carbon::parse($s->updated_at)->toIso8601String(),
        ];
    }

    private function periksaWarna(string $name, mixed $value): string
    {
        if (! is_string($value) || ! ColorContrast::valid($value)) {
            $this->reject('Warna harus berformat hex #RRGGBB.');
        }

        $hex = strtoupper($value);
        $min = self::WARNA[$name];

        if ($min !== null) {
            $rasio = ColorContrast::ratioToWhite($hex);

            if ($rasio < $min) {
                $this->reject('Warna terlalu terang: kontras terhadap putih ' . number_format($rasio, 1) . ':1, minimal ' . number_format($min, 1) . ':1.');
            }
        }

        return $hex;
    }

    private function reject(string $pesan): never
    {
        throw ValidationException::withMessages(['value' => [$pesan]]);
    }
}
