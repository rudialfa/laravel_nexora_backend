<?php

namespace App\Services;

use App\Models\PpobProduct;
use App\Models\User;
use App\Support\XlsxReader;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Pengaturan harga jual layanan digital secara massal:
 *  - aturan bertingkat (modal + untung, memperhitungkan biaya QRIS),
 *  - naik/turun dengan rupiah atau persen,
 *  - impor Excel (pricelist IAK atau file Nexora) dengan pratinjau,
 *  - riwayat dan pengembalian per batch.
 * Semua perubahan lewat pratinjau dulu; "terapkan" hanya jalan bila jumlahnya sama dengan pratinjau.
 */
class PpobPricingService
{
    private const FOLDER_IMPOR = 'app/ppob-import';

    // ----------------------------------------------------------------- ATURAN

    /** @return array{fee_percent: float, tiers: array<int, array<string, int|float>>} */
    public function aturan(?array $masuk = null): array
    {
        $fee = (float) ($masuk['fee_percent'] ?? config('ppob_pricing.fee_percent', 0.78));
        $tiers = $masuk['tiers'] ?? config('ppob_pricing.tiers', []);

        $tiers = collect($tiers)->map(fn ($t) => [
            'min_base' => max(0, (int) ($t['min_base'] ?? 0)),
            'flat'     => max(0, (int) ($t['flat'] ?? 0)),
            'percent'  => max(0.0, (float) ($t['percent'] ?? 0)),
            'step'     => max(0, (int) ($t['step'] ?? 0)),
        ])->sortBy('min_base')->values()->all();

        if ($tiers === [] || $tiers[0]['min_base'] !== 0) {
            $this->tolak('aturan', 'Tingkat pertama harus mulai dari modal 0.');
        }

        return ['fee_percent' => $fee, 'tiers' => $tiers];
    }

    /** Harga jual menurut aturan bertingkat. */
    public function hargaAturan(int $base, array $aturan): int
    {
        $tier = $aturan['tiers'][0];
        foreach ($aturan['tiers'] as $t) {
            if ($base >= $t['min_base']) {
                $tier = $t;
            }
        }

        $untung = max($tier['flat'], (int) round($base * $tier['percent'] / 100));
        $kotor = ($base + $untung) / (1 - $aturan['fee_percent'] / 100);

        return $this->bulatNaik((int) ceil($kotor), $tier['step']);
    }

    /** Harga terkecil yang untung bersihnya (setelah biaya QRIS) tidak negatif. */
    public function hargaMinimal(int $base, float $fee, int $step): int
    {
        $p = (int) ceil($base / (1 - $fee / 100));
        while ($this->untungBersih($p, $base, $fee) < 0) {
            $p++;
        }

        return $this->bulatNaik($p, $step);
    }

    public function untungBersih(int $harga, int $base, float $fee): int
    {
        return $harga - $base - (int) ceil($harga * $fee / 100);
    }

    private function bulatNaik(int $n, int $step): int
    {
        return $step > 0 ? (int) (ceil($n / $step) * $step) : $n;
    }

    // ---------------------------------------------------- PRATINJAU / TERAPKAN

    /**
     * @param  array<string, mixed>  $p  mode (aturan|naik_turun), filter, arah/satuan/nilai/bulatkan, aturan
     * @return array<string, mixed>
     */
    public function hitung(array $p, bool $simpan, ?User $admin = null, ?int $diharapkan = null): array
    {
        $aturan = $this->aturan($p['aturan'] ?? null);
        $fee = $aturan['fee_percent'];
        $mode = $p['mode'];
        $step = (int) ($p['bulatkan'] ?? 100);

        $q = $this->kueriProduk($p);
        $baris = [];

        foreach ($q->orderBy('id')->cursor() as $prod) {
            $base = (int) $prod->base_price;
            $lama = $prod->price === null ? null : (int) $prod->price;

            if (($p['scope'] ?? 'semua') === 'perlu_perhatian' && ! $this->perluPerhatian($lama, $base, $fee)) {
                continue;
            }

            $baru = null;
            $dibatasi = false;

            if ($mode === 'aturan') {
                $baru = $this->hargaAturan($base, $aturan);
            } elseif ($lama !== null) {
                $nilai = (float) $p['nilai'];
                $delta = ($p['satuan'] ?? 'rupiah') === 'persen' ? $lama * $nilai / 100 : $nilai;
                $delta = ($p['arah'] ?? 'naik') === 'turun' ? -$delta : $delta;
                $baru = (int) round($lama + $delta);

                if ($step > 0) {
                    $baru = (int) (round($baru / $step) * $step);
                }

                if (empty($p['izinkan_rugi'])) {
                    $min = $this->hargaMinimal($base, $fee, $step);
                    if ($baru < $min) {
                        $baru = $min;
                        $dibatasi = true;
                    }
                }
            }

            if ($baru === null || $baru === $lama) {
                continue;
            }

            $baris[] = [
                'prod' => $prod, 'base' => $base, 'lama' => $lama, 'baru' => $baru, 'dibatasi' => $dibatasi,
            ];
        }

        return $this->selesaikan($baris, $fee, $simpan, $admin, $diharapkan, $mode === 'aturan' ? 'aturan' : 'naik_turun');
    }

    private function perluPerhatian(?int $harga, int $base, float $fee): bool
    {
        return $harga === null || $harga <= $base || $this->untungBersih($harga, $base, $fee) < 0;
    }

    private function kueriProduk(array $p)
    {
        $q = PpobProduct::query()->where('base_price', '>', 0);

        $jenis = (array) config('ppob.enabled_types', []);
        if ($jenis !== []) {
            $q->whereIn('type', $jenis);
        }

        foreach (['type', 'brand'] as $k) {
            if (filled($p[$k] ?? null)) {
                $q->where($k, $p[$k]);
            }
        }

        $status = $p['status'] ?? 'active';
        if (in_array($status, ['active', 'inactive'], true)) {
            $q->where('status', $status);
        }

        if (filled($p['q'] ?? null)) {
            $kata = '%' . addcslashes(trim((string) $p['q']), '%_\\') . '%';
            $q->where(fn ($w) => $w->where('name', 'like', $kata)->orWhere('brand', 'like', $kata)->orWhere('product_code', 'like', $kata));
        }

        return $q;
    }

    /**
     * @param  array<int, array<string, mixed>>  $baris
     * @return array<string, mixed>
     */
    private function selesaikan(array $baris, float $fee, bool $simpan, ?User $admin, ?int $diharapkan, string $sumber, array $ekstra = []): array
    {
        $jumlah = count($baris);

        $rugiSesudah = 0;
        $contoh = [];
        foreach ($baris as $b) {
            $baseBaru = $b['base_baru'] ?? $b['base'];
            $net = $this->untungBersih($b['baru'], $baseBaru, $fee);
            if ($net < 0) {
                $rugiSesudah++;
            }
            if (count($contoh) < 100) {
                /** @var PpobProduct $pr */
                $pr = $b['prod'];
                $contoh[] = [
                    'code' => $pr->product_code, 'name' => $pr->name, 'brand' => $pr->brand, 'type' => $pr->type,
                    'base_price' => $baseBaru, 'old_price' => $b['lama'], 'new_price' => $b['baru'],
                    'net_old' => $b['lama'] === null ? null : $this->untungBersih($b['lama'], $b['base'], $fee),
                    'net_new' => $net,
                    'limited' => (bool) ($b['dibatasi'] ?? false),
                ];
            }
        }

        $hasil = ['changed' => $jumlah, 'loss_after' => $rugiSesudah, 'sample' => $contoh, 'applied' => false, 'batch' => null] + $ekstra;

        if (! $simpan) {
            return $hasil;
        }

        if ($diharapkan === null || $diharapkan !== $jumlah) {
            $this->tolak('expected_count', "Jumlah produk berubah sejak pratinjau (sekarang {$jumlah}). Buat pratinjau ulang.");
        }

        if ($jumlah === 0) {
            return $hasil;
        }

        $batch = (string) Str::uuid();
        $now = now();

        DB::transaction(function () use ($baris, $batch, $sumber, $admin, $now) {
            foreach (array_chunk($baris, 200) as $kelompok) {
                $log = [];
                foreach ($kelompok as $b) {
                    /** @var PpobProduct $pr */
                    $pr = $b['prod'];
                    $update = ['price' => $b['baru']];
                    if (array_key_exists('base_baru', $b)) {
                        $update['base_price'] = $b['base_baru'];
                    }
                    if (array_key_exists('status_baru', $b)) {
                        $update['status'] = $b['status_baru'];
                    }
                    PpobProduct::query()->whereKey($pr->id)->update($update + ['updated_at' => $now]);

                    $log[] = [
                        'batch' => $batch, 'source' => $sumber, 'ppob_product_id' => $pr->id, 'product_code' => $pr->product_code,
                        'old_base_price' => (int) $pr->base_price, 'new_base_price' => $b['base_baru'] ?? (int) $pr->base_price,
                        'old_price' => $b['lama'], 'new_price' => $b['baru'],
                        'old_status' => $pr->status, 'new_status' => $b['status_baru'] ?? $pr->status,
                        'admin_id' => $admin?->id, 'note' => $b['dibatasi'] ?? false ? 'dibatasi minimal' : null, 'created_at' => $now,
                    ];
                }
                DB::table('ppob_price_logs')->insert($log);
            }
        });

        $hasil['applied'] = true;
        $hasil['batch'] = $batch;

        return $hasil;
    }

    // ------------------------------------------------------------------ EXCEL

    /** Simpan file unggahan dan tampilkan pratinjau. */
    public function excelPratinjau(UploadedFile $file, array $p): array
    {
        $dir = storage_path(self::FOLDER_IMPOR);
        if (! is_dir($dir)) {
            mkdir($dir, 0750, true);
        }

        foreach (glob($dir . '/*.xlsx') ?: [] as $lama) {
            if (filemtime($lama) < time() - 86400) {
                @unlink($lama);
            }
        }

        $token = bin2hex(random_bytes(20));
        $path = $dir . '/' . $token . '.xlsx';
        $file->move($dir, $token . '.xlsx');

        try {
            return ['token' => $token] + $this->excelHitung($path, $p, false, null, null);
        } catch (ValidationException $e) {
            @unlink($path);
            throw $e;
        } catch (Throwable $e) {
            @unlink($path);
            report($e);
            $this->tolak('file', 'File Excel tidak bisa dibaca. Pastikan formatnya .xlsx dan berisi kolom kode produk.');
        }
    }

    public function excelTerapkan(string $token, array $p, User $admin, int $diharapkan): array
    {
        $path = storage_path(self::FOLDER_IMPOR . '/' . preg_replace('/[^a-f0-9]/', '', $token) . '.xlsx');
        if (! is_file($path)) {
            $this->tolak('token', 'Unggahan sudah kedaluwarsa. Unggah ulang file Excel.');
        }

        $hasil = $this->excelHitung($path, $p, true, $admin, $diharapkan);
        @unlink($path);

        return $hasil;
    }

    /** @return array<string, mixed> */
    private function excelHitung(string $path, array $p, bool $simpan, ?User $admin, ?int $diharapkan): array
    {
        $aturan = $this->aturan($p['aturan'] ?? null);
        $fee = $aturan['fee_percent'];
        $data = $this->bacaExcel($path);

        if ($data['map'] === []) {
            $this->tolak('file', 'Tidak ada baris produk yang terbaca. Kolom yang dikenali: Product Code / Kode Produk, Price / Modal IAK (Rp), Harga Jual (Rp), Status.');
        }

        $perbaruiModal = (bool) ($p['perbarui_modal'] ?? true);
        $perbaruiStatus = (bool) ($p['perbarui_status'] ?? true);
        $kebijakan = $p['harga'] ?? ($data['ada_harga_jual'] ? 'dari_file' : 'perlu');

        if ($kebijakan === 'dari_file' && ! $data['ada_harga_jual']) {
            $this->tolak('harga', 'File ini tidak punya kolom Harga Jual. Pilih "Hitung dengan aturan".');
        }

        $baris = [];
        $cocok = 0;
        $modalBerubah = 0;
        $statusBerubah = 0;

        $jenis = (array) config('ppob.enabled_types', []);
        $kode = array_keys($data['map']);

        foreach (array_chunk($kode, 500) as $kelompok) {
            $q = PpobProduct::query()->whereIn('product_code', $kelompok);
            if ($jenis !== []) {
                $q->whereIn('type', $jenis);
            }

            foreach ($q->get() as $prod) {
                $cocok++;
                $f = $data['map'][$prod->product_code];
                $baseLama = (int) $prod->base_price;
                $lama = $prod->price === null ? null : (int) $prod->price;

                $baseBaru = ($perbaruiModal && ($f['base'] ?? 0) > 0) ? (int) $f['base'] : $baseLama;
                $statusBaru = ($perbaruiStatus && ($f['status'] ?? null) !== null) ? $f['status'] : $prod->status;

                $baru = $lama;
                if ($kebijakan === 'aturan') {
                    $baru = $this->hargaAturan($baseBaru, $aturan);
                } elseif ($kebijakan === 'perlu') {
                    if ($this->perluPerhatian($lama, $baseBaru, $fee)) {
                        $baru = $this->hargaAturan($baseBaru, $aturan);
                    }
                } elseif ($kebijakan === 'dari_file' && ($f['price'] ?? 0) > 0) {
                    $baru = (int) $f['price'];
                }

                $ubahModal = $baseBaru !== $baseLama;
                $ubahStatus = $statusBaru !== $prod->status;
                $ubahHarga = $baru !== $lama;

                if (! $ubahModal && ! $ubahStatus && ! $ubahHarga) {
                    continue;
                }

                $modalBerubah += $ubahModal ? 1 : 0;
                $statusBerubah += $ubahStatus ? 1 : 0;

                $baris[] = [
                    'prod' => $prod, 'base' => $baseLama, 'base_baru' => $baseBaru, 'status_baru' => $statusBaru,
                    'lama' => $lama, 'baru' => $baru ?? $lama, 'dibatasi' => false,
                ];
            }
        }

        return $this->selesaikanExcel($baris, $fee, $simpan, $admin, $diharapkan, [
            'rows_read' => $data['jumlah'], 'matched' => $cocok, 'not_in_nexora' => count($kode) - $cocok,
            'base_changed' => $modalBerubah, 'status_changed' => $statusBerubah,
            'has_sell_price' => $data['ada_harga_jual'], 'price_policy' => $kebijakan, 'sheets' => $data['lembar'],
        ]);
    }

    /** Sama dengan selesaikan(), tetapi harga jual boleh tetap (null) bila hanya modal/status yang berubah. */
    private function selesaikanExcel(array $baris, float $fee, bool $simpan, ?User $admin, ?int $diharapkan, array $ekstra): array
    {
        $jumlah = count($baris);
        $rugi = 0;
        $contoh = [];

        foreach ($baris as $b) {
            $net = $b['baru'] === null ? null : $this->untungBersih($b['baru'], $b['base_baru'], $fee);
            if ($net !== null && $net < 0) {
                $rugi++;
            }
            if (count($contoh) < 100) {
                /** @var PpobProduct $pr */
                $pr = $b['prod'];
                $contoh[] = [
                    'code' => $pr->product_code, 'name' => $pr->name, 'brand' => $pr->brand, 'type' => $pr->type,
                    'old_base_price' => $b['base'], 'base_price' => $b['base_baru'],
                    'old_price' => $b['lama'], 'new_price' => $b['baru'],
                    'net_new' => $net, 'status' => $b['status_baru'],
                ];
            }
        }

        $hasil = ['changed' => $jumlah, 'loss_after' => $rugi, 'sample' => $contoh, 'applied' => false, 'batch' => null] + $ekstra;

        if (! $simpan) {
            return $hasil;
        }

        if ($diharapkan !== $jumlah) {
            $this->tolak('expected_count', "Jumlah produk berubah sejak pratinjau (sekarang {$jumlah}). Buat pratinjau ulang.");
        }

        $batch = (string) Str::uuid();
        $now = now();

        DB::transaction(function () use ($baris, $batch, $admin, $now) {
            foreach (array_chunk($baris, 200) as $kelompok) {
                $log = [];
                foreach ($kelompok as $b) {
                    /** @var PpobProduct $pr */
                    $pr = $b['prod'];
                    PpobProduct::query()->whereKey($pr->id)->update([
                        'base_price' => $b['base_baru'], 'price' => $b['baru'], 'status' => $b['status_baru'], 'updated_at' => $now,
                    ]);
                    $log[] = [
                        'batch' => $batch, 'source' => 'excel', 'ppob_product_id' => $pr->id, 'product_code' => $pr->product_code,
                        'old_base_price' => (int) $pr->base_price, 'new_base_price' => $b['base_baru'],
                        'old_price' => $b['lama'], 'new_price' => $b['baru'],
                        'old_status' => $pr->status, 'new_status' => $b['status_baru'],
                        'admin_id' => $admin?->id, 'note' => null, 'created_at' => $now,
                    ];
                }
                DB::table('ppob_price_logs')->insert($log);
            }
        });

        $hasil['applied'] = true;
        $hasil['batch'] = $batch;

        return $hasil;
    }

    /**
     * Baca semua lembar yang punya kolom kode produk.
     *
     * @return array{map: array<string, array<string, mixed>>, jumlah: int, ada_harga_jual: bool, lembar: array<int, string>}
     */
    private function bacaExcel(string $path): array
    {
        $kolom = [];   // lembar => peta kolom
        $map = [];
        $jumlah = 0;
        $adaJual = false;
        $lembar = [];

        $alias = [
            'code'   => ['product code', 'kode produk', 'product_code', 'kode'],
            'base'   => ['price', 'modal iak (rp)', 'modal iak', 'modal', 'harga modal'],
            'sell'   => ['harga jual (rp)', 'harga jual', 'harga_jual'],
            'status' => ['status', 'status iak'],
        ];

        foreach (XlsxReader::rows($path) as [$nama, $no, $sel]) {
            if (! isset($kolom[$nama])) {
                if ($no > 6) {
                    $kolom[$nama] = false;

                    continue;
                }

                $peta = [];
                foreach ($sel as $i => $teks) {
                    $k = mb_strtolower(trim($teks));
                    foreach ($alias as $nm => $daftar) {
                        if (! isset($peta[$nm]) && in_array($k, $daftar, true)) {
                            $peta[$nm] = $i;
                        }
                    }
                }

                if (isset($peta['code'])) {
                    $kolom[$nama] = $peta;
                    $lembar[] = $nama;
                    $adaJual = $adaJual || isset($peta['sell']);
                }

                continue;
            }

            if ($kolom[$nama] === false) {
                continue;
            }

            $peta = $kolom[$nama];
            $kode = trim((string) ($sel[$peta['code']] ?? ''));
            if ($kode === '') {
                continue;
            }

            $jumlah++;
            $item = [];
            if (isset($peta['base'])) {
                $item['base'] = $this->angka($sel[$peta['base']] ?? '');
            }
            if (isset($peta['sell'])) {
                $item['price'] = $this->angka($sel[$peta['sell']] ?? '');
            }
            if (isset($peta['status'])) {
                $s = mb_strtolower(trim((string) ($sel[$peta['status']] ?? '')));
                $item['status'] = $s === '' ? null : ($s === 'active' || $s === 'aktif' ? 'active' : 'inactive');
            }
            $map[$kode] = $item;
        }

        return ['map' => $map, 'jumlah' => $jumlah, 'ada_harga_jual' => $adaJual, 'lembar' => $lembar];
    }

    /** "Rp 6.010" -> 6010, "6400" -> 6400, "6400.0" -> 6400. */
    private function angka(string $v): int
    {
        $v = trim($v);
        if ($v === '') {
            return 0;
        }

        if (is_numeric($v) && ! preg_match('/^\d{1,3}(\.\d{3})+$/', $v)) {
            return (int) round((float) $v);
        }

        return (int) preg_replace('/\D/', '', $v);
    }

    // ---------------------------------------------------------------- RIWAYAT

    /** @return array{items: array<int, array<string, mixed>>, meta: array<string, int>} */
    public function riwayat(int $halaman): array
    {
        $h = DB::table('ppob_price_logs')
            ->selectRaw('batch, max(source) as source, max(admin_id) as admin_id, min(created_at) as at, count(*) as n, max(id) as last_id')
            ->groupBy('batch')
            ->orderByDesc('last_id')
            ->paginate(20, ['*'], 'page', max(1, $halaman));

        $admin = User::query()->whereIn('id', collect($h->items())->pluck('admin_id')->filter()->all())->pluck('name', 'id');
        $dikembalikan = DB::table('ppob_price_logs')->where('source', 'kembali')->pluck('note')->map(fn ($n) => str_replace('kembali:', '', (string) $n))->all();

        return [
            'items' => collect($h->items())->map(fn ($r) => [
                'batch' => $r->batch, 'source' => $r->source, 'count' => (int) $r->n, 'at' => $r->at,
                'admin' => $r->admin_id ? ($admin[$r->admin_id] ?? null) : null,
                'reverted' => in_array($r->batch, $dikembalikan, true),
            ])->values()->all(),
            'meta' => ['current_page' => $h->currentPage(), 'per_page' => $h->perPage(), 'total' => $h->total(), 'last_page' => $h->lastPage()],
        ];
    }

    /** Kembalikan perubahan satu batch, hanya untuk produk yang belum diubah lagi sesudahnya. */
    public function kembalikan(string $batch, User $admin): array
    {
        $log = DB::table('ppob_price_logs')->where('batch', $batch)->get();
        if ($log->isEmpty() || $log->first()->source === 'kembali') {
            $this->tolak('batch', 'Batch tidak ditemukan atau tidak bisa dikembalikan.');
        }
        if (DB::table('ppob_price_logs')->where('source', 'kembali')->where('note', 'kembali:' . $batch)->exists()) {
            $this->tolak('batch', 'Batch ini sudah pernah dikembalikan.');
        }

        $baru = (string) Str::uuid();
        $now = now();
        $pulih = 0;
        $lewat = 0;

        DB::transaction(function () use ($log, $baru, $now, $admin, $batch, &$pulih, &$lewat) {
            foreach ($log as $l) {
                $pr = PpobProduct::query()->lockForUpdate()->find($l->ppob_product_id);
                if (! $pr) {
                    $lewat++;

                    continue;
                }

                $sama = ($pr->price === null ? null : (int) $pr->price) === ($l->new_price === null ? null : (int) $l->new_price)
                    && (int) $pr->base_price === (int) $l->new_base_price
                    && $pr->status === $l->new_status;

                if (! $sama) {
                    $lewat++;

                    continue;
                }

                $pr->forceFill([
                    'price' => $l->old_price, 'base_price' => $l->old_base_price, 'status' => $l->old_status ?? $pr->status,
                ])->save();

                DB::table('ppob_price_logs')->insert([
                    'batch' => $baru, 'source' => 'kembali', 'ppob_product_id' => $pr->id, 'product_code' => $pr->product_code,
                    'old_base_price' => $l->new_base_price, 'new_base_price' => $l->old_base_price,
                    'old_price' => $l->new_price, 'new_price' => $l->old_price,
                    'old_status' => $l->new_status, 'new_status' => $l->old_status,
                    'admin_id' => $admin->id, 'note' => 'kembali:' . $batch, 'created_at' => $now,
                ]);
                $pulih++;
            }
        });

        return ['restored' => $pulih, 'skipped' => $lewat];
    }

    /** @throws ValidationException */
    private function tolak(string $field, string $pesan): never
    {
        throw ValidationException::withMessages([$field => [$pesan]]);
    }
}
