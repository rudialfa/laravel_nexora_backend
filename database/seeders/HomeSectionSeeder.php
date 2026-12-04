<?php

namespace Database\Seeders;

use App\Models\HomeSection;
use Illuminate\Database\Seeder;

class HomeSectionSeeder extends Seeder
{
    /** [kode, judul, jenis, config]. Kode sama dengan nama bagian pada GET /home. */
    private const DEFAULTS = [
        ['banners',      'Banner',          'banner_slider',     null],
        ['categories',   'Kategori',        'category_grid',     null],
        ['featured',     'Produk Unggulan', 'featured_products', ['limit' => 10]],
        ['new_arrivals', 'Produk Terbaru',  'new_products',      ['limit' => 10]],
        ['best_sellers', 'Terlaris',        'best_sellers',      ['limit' => 10]],
    ];

    /** firstOrCreate: urutan dan judul yang sudah diubah admin tidak ditimpa. */
    public function run(): void
    {
        foreach (self::DEFAULTS as $urutan => [$kode, $judul, $jenis, $config]) {
            HomeSection::firstOrCreate(
                ['code' => $kode],
                ['title' => $judul, 'type' => $jenis, 'config' => $config, 'sort_order' => $urutan + 1, 'is_active' => true]
            );
        }
    }
}