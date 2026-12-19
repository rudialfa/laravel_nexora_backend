<?php

namespace App\Console\Commands;

use App\Models\Brand;
use App\Models\Category;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;

/**
 * Mengisi kategori, subkategori, dan brand beserta ikon/gambarnya dari database/data/katalog.
 * Aman dijalankan berulang: data yang sudah ada tidak diubah, hanya yang belum ada yang ditambahkan.
 * Logo brand yang dibuat di sini berupa monogram (inisial) sebagai pengganti; logo asli bisa diunggah dari panel admin.
 */
class IsiKatalog extends Command
{
    protected $signature = 'nexora:isi-katalog
        {--coba : Hanya menampilkan ringkasan, tidak menulis apa pun}
        {--tanpa-gambar : Isi data saja, tanpa ikon dan gambar}
        {--timpa : Ganti juga ikon/gambar yang sudah ada}';

    protected $description = 'Isi kategori, subkategori, brand, beserta ikon dan gambarnya';

    private int $kategoriBaru = 0;
    private int $subBaru = 0;
    private int $brandBaru = 0;
    private int $gambar = 0;
    private int $dilewati = 0;

    public function handle(): int
    {
        $dasar = database_path('data/katalog');
        $berkas = $dasar . '/katalog.json';

        if (! is_file($berkas)) {
            $this->error('Berkas data tidak ditemukan: ' . $berkas);

            return self::FAILURE;
        }

        $data = json_decode((string) file_get_contents($berkas), true);

        if (! is_array($data) || ! isset($data['kategori'], $data['brand'])) {
            $this->error('Isi katalog.json tidak valid.');

            return self::FAILURE;
        }

        $coba = (bool) $this->option('coba');

        foreach ($data['kategori'] as $k) {
            $induk = Category::withTrashed()->where('slug', $k['slug'])->first();

            if ($induk === null) {
                $induk = $this->buatKategori(null, $k['slug'], $k['name'], (int) $k['sort'], $coba);
            } elseif ($induk->trashed()) {
                $this->warn('Kategori "' . $k['name'] . '" sudah dihapus sebelumnya, dilewati.');
                $this->dilewati++;

                continue;
            }

            $this->isiGambarKategori($induk, $dasar . '/kategori/' . $k['slug'] . '.png', 'icon_path', 'categories/icons/seed-' . $k['slug'] . '.png', $coba);
            $this->isiGambarKategori($induk, $dasar . '/banner/' . $k['slug'] . '.png', 'image_path', 'categories/images/seed-' . $k['slug'] . '.png', $coba);

            foreach ($k['subs'] as $s) {
                $sub = Category::withTrashed()->where('slug', $s['slug'])->first();

                if ($sub === null) {
                    $sub = $this->buatKategori($induk?->id, $s['slug'], $s['name'], (int) $s['sort'], $coba, true);
                } elseif ($sub->trashed()) {
                    $this->dilewati++;

                    continue;
                }

                $this->isiGambarKategori($sub, $dasar . '/subkategori/' . $s['slug'] . '.png', 'icon_path', 'categories/icons/seed-' . $s['slug'] . '.png', $coba);
            }
        }

        foreach ($data['brand'] as $b) {
            $brand = Brand::query()->where('slug', $b['slug'])->orWhere('name', $b['name'])->first();

            if ($brand === null) {
                $this->brandBaru++;

                if (! $coba) {
                    $brand = Brand::query()->create(['name' => $b['name'], 'slug' => $b['slug'], 'is_active' => true]);
                }
            }

            if ($brand !== null) {
                $this->isiGambarBrand($brand, $dasar . '/brand/' . $b['slug'] . '.png', 'brands/logos/seed-' . $b['slug'] . '.png', $coba);
            }
        }

        $this->info(($coba ? '[COBA] ' : '') . 'Kategori baru: ' . $this->kategoriBaru . ', subkategori baru: ' . $this->subBaru
            . ', brand baru: ' . $this->brandBaru . ', gambar terpasang: ' . $this->gambar . ', dilewati: ' . $this->dilewati);

        return self::SUCCESS;
    }

    private function buatKategori(?string $indukId, string $slug, string $nama, int $urut, bool $coba, bool $sub = false): ?Category
    {
        $sub ? $this->subBaru++ : $this->kategoriBaru++;

        if ($coba) {
            return null;
        }

        return Category::query()->create([
            'parent_id'  => $indukId,
            'name'       => $nama,
            'slug'       => $slug,
            'sort_order' => $urut,
            'is_active'  => true,
        ]);
    }

    private function isiGambarKategori(?Category $c, string $sumber, string $kolom, string $tujuan, bool $coba): void
    {
        if ($c === null || $this->option('tanpa-gambar') || ! is_file($sumber)) {
            return;
        }

        if ($c->{$kolom} !== null && ! $this->option('timpa')) {
            return;
        }

        $this->gambar++;

        if ($coba) {
            return;
        }

        Storage::disk('public')->put($tujuan, (string) file_get_contents($sumber));
        $c->forceFill([$kolom => $tujuan])->save();
    }

    private function isiGambarBrand(Brand $b, string $sumber, string $tujuan, bool $coba): void
    {
        if ($this->option('tanpa-gambar') || ! is_file($sumber)) {
            return;
        }

        if ($b->logo_path !== null && ! $this->option('timpa')) {
            return;
        }

        $this->gambar++;

        if ($coba) {
            return;
        }

        Storage::disk('public')->put($tujuan, (string) file_get_contents($sumber));
        $b->forceFill(['logo_path' => $tujuan])->save();
    }
}
