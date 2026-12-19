<?php

namespace App\Services;

use App\Exceptions\BiteshipException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use RuntimeException;

/**
 * Pencarian alamat dan pengambilan alamat dari titik peta (Google Geocoding API).
 * Hasilnya dicocokkan ke area pengiriman Biteship agar ongkos kirim bisa dihitung.
 */
class MapsService
{
    private const URL = 'https://maps.googleapis.com/maps/api/geocode/json';

    public function __construct(private readonly BiteshipService $biteship) {}

    public function tersedia(): bool
    {
        return filled(config('maps.server_key'));
    }

    /** @return array{browser_key: ?string, aktif: bool} */
    public function konfigurasi(): array
    {
        return [
            'aktif'       => filled(config('maps.browser_key')) && $this->tersedia(),
            'browser_key' => config('maps.browser_key') ?: null,
        ];
    }

    /** Mencari tempat/alamat dari teks. @return list<array{label: string, lat: float, lng: float}> */
    public function cari(string $teks): array
    {
        $teks = trim((string) preg_replace('/\s+/', ' ', $teks));

        if (mb_strlen($teks) < 3) {
            return [];
        }

        $json = Cache::remember('maps:cari:' . sha1(mb_strtolower($teks)), now()->addHours(6), fn() => $this->panggil([
            'address'    => $teks,
            'components' => 'country:ID',
            'region'     => 'id',
            'language'   => 'id',
        ]));

        return collect($json['results'] ?? [])->take(5)->map(fn(array $r) => [
            'label' => (string) ($r['formatted_address'] ?? ''),
            'lat'   => (float) ($r['geometry']['location']['lat'] ?? 0),
            'lng'   => (float) ($r['geometry']['location']['lng'] ?? 0),
        ])->filter(fn(array $r) => $r['label'] !== '' && ($r['lat'] != 0 || $r['lng'] != 0))->values()->all();
    }

    /**
     * Mengubah titik peta menjadi alamat terstruktur.
     *
     * @return array<string, mixed>
     */
    public function dariTitik(float $lat, float $lng): array
    {
        $kunci = 'maps:titik:' . round($lat, 4) . ':' . round($lng, 4);

        $json = Cache::remember($kunci, now()->addDay(), fn() => $this->panggil([
            'latlng'   => $lat . ',' . $lng,
            'language' => 'id',
        ]));

        $hasil = $json['results'] ?? [];

        if ($hasil === []) {
            throw new RuntimeException('Lokasi ini tidak dikenali. Geser pin ke tempat lain.');
        }

        $p = ['provinsi' => '', 'kota' => '', 'kecamatan' => '', 'kelurahan' => '', 'kodepos' => '', 'jalan' => '', 'nomor' => ''];

        foreach ($hasil as $r) {
            foreach ($r['address_components'] ?? [] as $c) {
                $nilai = (string) ($c['long_name'] ?? '');
                $tipe = (array) ($c['types'] ?? []);
                $peta = [
                    'administrative_area_level_1' => 'provinsi',
                    'administrative_area_level_2' => 'kota',
                    'administrative_area_level_3' => 'kecamatan',
                    'administrative_area_level_4' => 'kelurahan',
                    'postal_code'                 => 'kodepos',
                    'route'                       => 'jalan',
                    'street_number'               => 'nomor',
                ];
                foreach ($peta as $t => $k) {
                    if (in_array($t, $tipe, true) && $p[$k] === '') {
                        $p[$k] = $nilai;
                    }
                }
            }
        }

        $p['kecamatan'] = trim((string) preg_replace('/^(Kecamatan|Kec\.?)\s+/iu', '', $p['kecamatan']));
        $p['kelurahan'] = trim((string) preg_replace('/^(Kelurahan|Desa|Kel\.?)\s+/iu', '', $p['kelurahan']));

        $jalan = trim($p['jalan'] . ($p['nomor'] !== '' && $p['jalan'] !== '' ? ' No. ' . $p['nomor'] : ''));

        return [
            'alamat'    => (string) ($hasil[0]['formatted_address'] ?? ''),
            'jalan'     => $jalan,
            'provinsi'  => $p['provinsi'],
            'kota'      => $p['kota'],
            'kecamatan' => $p['kecamatan'],
            'kelurahan' => $p['kelurahan'],
            'kodepos'   => preg_match('/^\d{5}$/', $p['kodepos']) ? $p['kodepos'] : '',
            'area'      => $this->cocokkanArea($p),
        ];
    }

    /**
     * Mencari area Biteship yang paling cocok. Null bila tidak ketemu (pengguna bisa mencari manual).
     *
     * @param  array<string, string>  $p
     * @return array<string, mixed>|null
     */
    private function cocokkanArea(array $p): ?array
    {
        $kota = trim((string) preg_replace('/^(Kota|Kabupaten|Kab\.?)\s+/iu', '', $p['kota']));
        $percobaan = array_values(array_unique(array_filter([
            trim($p['kecamatan'] . ' ' . $kota),
            $p['kecamatan'],
            $p['kodepos'],
        ], fn($s) => mb_strlen($s) >= 3)));

        foreach ($percobaan as $teks) {
            try {
                $daftar = $this->biteship->searchAreas($teks);
            } catch (BiteshipException) {
                return null;
            }

            if ($daftar === []) {
                continue;
            }

            $kec = mb_strtolower($p['kecamatan']);
            $kt = mb_strtolower($kota);
            $nilai = function (array $a) use ($kec, $kt, $p): int {
                $s = 0;
                if ($p['kodepos'] !== '' && (string) ($a['postal_code'] ?? '') === $p['kodepos']) {
                    $s += 4;
                }
                if ($kec !== '' && mb_strtolower((string) ($a['district'] ?? '')) === $kec) {
                    $s += 2;
                }
                if ($kt !== '' && str_contains(mb_strtolower((string) ($a['city'] ?? '')), $kt)) {
                    $s += 2;
                }

                return $s;
            };

            usort($daftar, fn($a, $b) => $nilai($b) <=> $nilai($a));

            if ($nilai($daftar[0]) >= 2) {
                return $daftar[0];
            }
        }

        return null;
    }

    /** @param  array<string, string>  $query @return array<string, mixed> */
    private function panggil(array $query): array
    {
        if (! $this->tersedia()) {
            throw new RuntimeException('Peta belum dikonfigurasi.');
        }

        try {
            $res = Http::timeout((int) config('maps.timeout'))->acceptJson()
                ->get(self::URL, $query + ['key' => config('maps.server_key')]);
        } catch (ConnectionException) {
            throw new RuntimeException('Layanan peta sedang tidak tersedia. Coba lagi sebentar.');
        }

        $json = $res->json();
        $json = is_array($json) ? $json : [];
        $status = (string) ($json['status'] ?? '');

        if ($status === 'OK' || $status === 'ZERO_RESULTS') {
            return $json;
        }

        Log::warning('Google Geocoding gagal', ['status' => $status, 'pesan' => $json['error_message'] ?? null]);

        throw new RuntimeException('Layanan peta sedang tidak tersedia. Coba lagi sebentar.');
    }
}
