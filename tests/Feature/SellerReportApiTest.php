<?php

namespace Tests\Feature;

use App\Models\Shipment;
use App\Support\CsvSafe;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\SiapkanLaporan;
use Tests\TestCase;

/**
 * Menguji laporan seller lewat HTTP: penjualan, zona waktu toko, produk terlaris, tabel pesanan dan CSV, serta stok menipis.
 */
class SellerReportApiTest extends TestCase
{
    use RefreshDatabase;
    use SiapkanLaporan;

    protected function setUp(): void
    {
        parent::setUp();

        $this->aturLaporan();
    }

    /** Skenario penjualan toko A untuk tanggal 17 sampai 20 November 2026 (zona WIB). */
    private function skenario(): array
    {
        $toko  = $this->tokoLaporan();
        $token = $this->tokenToko($toko);
        $p     = $this->produk(['toko' => $toko, 'nama' => 'Sepatu']);

        $o1 = $this->jual($toko, '2026-11-18 09:00', ['produk' => $p, 'jumlah' => 2, 'harga' => 100000, 'status' => 'completed']);
        $o2 = $this->jual($toko, '2026-11-18 23:30', ['produk' => $p, 'jumlah' => 1, 'harga' => 50000, 'status' => 'delivered']);
        $o3 = $this->jual($toko, '2026-11-19 12:00', ['produk' => $p, 'jumlah' => 3, 'harga' => 20000, 'status' => 'shipped']);
        $o4 = $this->jual($toko, '2026-11-19 15:00', ['produk' => $p, 'harga' => 100000, 'status' => 'cancelled']);
        $o5 = $this->jual($toko, '2026-11-20 08:00', ['produk' => $p, 'harga' => 80000, 'status' => 'refunded']);

        $this->jual($toko, '2026-11-19 10:00', ['produk' => $p, 'belum_bayar' => true]);          // belum dibayar
        $this->jual($this->tokoLaporan(), '2026-11-19 10:00');                                    // toko lain
        $this->jual($toko, '2026-11-17 22:00', ['produk' => $p, 'harga' => 100000]);              // 17 November
        $this->jual($toko, '2026-10-31 20:00', ['produk' => $p, 'harga' => 100000]);              // bulan Oktober

        $this->voucherToko($o2, 5000);

        // Ongkir yang dibayar pembeli 10.000, aktual 30.000, platform menanggung 5.000: seller menanggung 15.000.
        (new Shipment(['order_id' => $o1->id, 'courier_price' => 30000]))->save();

        return compact('toko', 'token', 'p', 'o1', 'o2', 'o3', 'o4', 'o5');
    }

    public function test_endpoint_laporan_butuh_login_akun_aktif_dan_peran_seller(): void
    {
        $rute = ['/api/v1/seller/dashboard', '/api/v1/seller/reports/sales', '/api/v1/seller/reports/products', '/api/v1/seller/reports/orders', '/api/v1/seller/reports/low-stock'];

        foreach ($rute as $uri) {
            $this->kirim('GET', $uri)->assertStatus(401);
        }

        [, $nonaktif] = $this->pembeli('suspended');
        [, $biasa]    = $this->pembeli();

        foreach ($rute as $uri) {
            $this->kirim('GET', $uri, [], $nonaktif)->assertStatus(403);
            $this->kirim('GET', $uri, [], $biasa)->assertStatus(403);
        }
    }

    public function test_laporan_menolak_rentang_dan_masukan_tidak_valid(): void
    {
        $token = $this->tokenToko($this->tokoLaporan());

        $kasus = [
            ['sales', '?from=abc', 'from'],
            ['sales', '?to=2026-13-40', 'to'],
            ['sales', '?from=2026-11-20&to=2026-11-10', 'to'],
            ['sales', '?group=week', 'group'],
            ['sales', '?from=2026-01-01&to=2026-11-20&group=day', 'to'],
            ['sales', '?from=2020-01-01&to=2026-11-20&group=month', 'to'],
            ['products', '?limit=0', 'limit'],
            ['products', '?limit=51', 'limit'],
            ['products', '?sort=abc', 'sort'],
            ['orders', '?status=abc', 'status'],
            ['orders', '?per_page=0', 'per_page'],
            ['orders', '?format=xml', 'format'],
            ['low-stock', '?threshold=-1', 'threshold'],
            ['low-stock', '?threshold=1001', 'threshold'],
        ];

        foreach ($kasus as [$laporan, $query, $kolom]) {
            $this->kirim('GET', "/api/v1/seller/reports/{$laporan}{$query}", [], $token)
                ->assertStatus(422)->assertJson(['success' => false])->assertJsonValidationErrors([$kolom]);
        }

        // Rentang tepat 92 hari masih diterima.
        $this->kirim('GET', '/api/v1/seller/reports/sales?from=2026-08-21&to=2026-11-20', [], $token)->assertOk();
    }

    public function test_laporan_penjualan_harian_dan_bulanan_menghitung_penghasilan_bersih(): void
    {
        $s = $this->skenario();

        $res = $this->kirim('GET', '/api/v1/seller/reports/sales?from=2026-11-18&to=2026-11-20', [], $s['token'])
            ->assertOk()
            ->assertJson(['success' => true])
            ->assertJsonPath('data.period', ['from' => '2026-11-18', 'to' => '2026-11-20', 'group' => 'day', 'timezone' => 'Asia/Jakarta'])
            ->assertJsonCount(3, 'data.series');

        $d = $res->json('data');

        // 18 November: dua pesanan (09.00 dan 23.30 WIB), voucher toko pada pesanan kedua, dan selisih ongkir pesanan pertama.
        $this->assertSame(
            ['period' => '2026-11-18', 'orders' => 2, 'units' => 3, 'gross_sales' => 250000, 'store_voucher_discount' => 5000, 'commission' => 12500, 'net_income' => 232500, 'shipping_charge' => 15000, 'cancelled' => 0, 'refunded' => 0],
            $d['series'][0]
        );

        // 19 November: satu pesanan aktif dan satu yang dibatalkan setelah dibayar. Pesanan belum dibayar tidak muncul.
        $this->assertSame(
            ['period' => '2026-11-19', 'orders' => 1, 'units' => 3, 'gross_sales' => 60000, 'store_voucher_discount' => 0, 'commission' => 3000, 'net_income' => 57000, 'shipping_charge' => 0, 'cancelled' => 1, 'refunded' => 0],
            $d['series'][1]
        );

        // 20 November: hanya pesanan yang dikembalikan dananya, dan tidak dihitung sebagai penjualan.
        $this->assertSame(
            ['period' => '2026-11-20', 'orders' => 0, 'units' => 0, 'gross_sales' => 0, 'store_voucher_discount' => 0, 'commission' => 0, 'net_income' => 0, 'shipping_charge' => 0, 'cancelled' => 0, 'refunded' => 1],
            $d['series'][2]
        );

        $this->assertSame(
            ['orders' => 3, 'units' => 6, 'gross_sales' => 310000, 'store_voucher_discount' => 5000, 'commission' => 15500, 'net_income' => 289500, 'shipping_charge' => 15000, 'cancelled' => 1, 'refunded' => 1, 'average_order_value' => 103333],
            $d['totals']
        );

        $this->assertSame(
            ['paid' => 0, 'processing' => 0, 'packed' => 0, 'shipped' => 1, 'in_transit' => 0, 'delivered' => 1, 'completed' => 1, 'cancelled' => 1, 'refunded' => 1],
            $d['status_breakdown']
        );

        // Per bulan: Oktober dan November, dengan pesanan tanggal 17 November dan 31 Oktober ikut terhitung.
        $b = $this->kirim('GET', '/api/v1/seller/reports/sales?from=2026-10-01&to=2026-11-20&group=month', [], $s['token'])
            ->assertOk()->assertJsonPath('data.period.group', 'month')->assertJsonCount(2, 'data.series')->json('data');

        $this->assertSame(['2026-10', 1, 100000, 95000], [$b['series'][0]['period'], $b['series'][0]['orders'], $b['series'][0]['gross_sales'], $b['series'][0]['net_income']]);
        $this->assertSame(['2026-11', 4, 410000, 384500, 1, 1], [
            $b['series'][1]['period'],
            $b['series'][1]['orders'],
            $b['series'][1]['gross_sales'],
            $b['series'][1]['net_income'],
            $b['series'][1]['cancelled'],
            $b['series'][1]['refunded'],
        ]);
        $this->assertSame([5, 510000, 479500, 25500, 102000], [
            $b['totals']['orders'],
            $b['totals']['gross_sales'],
            $b['totals']['net_income'],
            $b['totals']['commission'],
            $b['totals']['average_order_value'],
        ]);

        // Tanpa masukan: 30 hari terakhir (22 Oktober sampai 20 November), dan hari kosong tetap tampil.
        $bawaan = $this->kirim('GET', '/api/v1/seller/reports/sales', [], $s['token'])->assertOk();

        $this->assertSame(['2026-10-22', '2026-11-20'], [$bawaan->json('data.period.from'), $bawaan->json('data.period.to')]);
        $this->assertCount(30, $bawaan->json('data.series'));
    }

    public function test_hari_laporan_mengikuti_zona_waktu_toko_dan_zona_tidak_sah_jatuh_ke_jakarta(): void
    {
        $wit = $this->tokoLaporan(['zona' => 'Asia/Jayapura']);
        $wib = $this->tokoLaporan();

        $tokenWit = $this->tokenToko($wit);
        $tokenWib = $this->tokenToko($wib);

        // Dua pesanan toko WIT: 23.00 tanggal 10 dan 01.30 tanggal 11 (waktu setempat). Toko WIB: saat yang sama dengan pesanan kedua.
        $this->jual($wit, '2026-11-10 23:00');
        $this->jual($wit, '2026-11-11 01:30');
        $this->jual($wib, '2026-11-10 23:30');

        $harian = fn(string $token, string $query) => $this->kirim('GET', "/api/v1/seller/reports/sales{$query}", [], $token)->assertOk();

        $a = $harian($tokenWit, '?from=2026-11-10&to=2026-11-11');

        $this->assertSame('Asia/Jayapura', $a->json('data.period.timezone'));
        $this->assertSame([1, 1], [$a->json('data.series.0.orders'), $a->json('data.series.1.orders')]);

        // Toko WIB: saat yang sama dengan pesanan WIT tanggal 11 tercatat sebagai tanggal 10.
        $b = $harian($tokenWib, '?from=2026-11-10&to=2026-11-11');

        $this->assertSame([1, 0], [$b->json('data.series.0.orders'), $b->json('data.series.1.orders')]);

        // Batas tanggal mengikuti zona toko: 11 November WIT hanya memuat pesanan 01.30.
        $this->assertSame(1, $harian($tokenWit, '?from=2026-11-11&to=2026-11-11')->json('data.totals.orders'));

        // Nilai zona waktu yang tidak sah dibaca sebagai Asia/Jakarta.
        $rusak = $this->tokoLaporan(['zona' => 'Mars/Olympus']);

        $this->assertSame('Asia/Jakarta', $harian($this->tokenToko($rusak), '')->json('data.period.timezone'));
    }

    public function test_produk_terlaris_diurutkan_menurut_jumlah_atau_pendapatan_dan_hanya_pesanan_aktif(): void
    {
        $toko  = $this->tokoLaporan();
        $token = $this->tokenToko($toko);

        $a = $this->produk(['toko' => $toko, 'nama' => 'Sepatu']);
        $b = $this->produk(['toko' => $toko, 'nama' => 'Tas']);
        $c = $this->produk(['toko' => $toko, 'nama' => 'Topi']);

        $this->jual($toko, '2026-11-18 10:00', ['produk' => $a, 'jumlah' => 2, 'harga' => 100000]);
        $this->jual($toko, '2026-11-19 10:00', ['produk' => $a, 'jumlah' => 1, 'harga' => 100000, 'status' => 'delivered']);
        $this->jual($toko, '2026-11-19 11:00', ['produk' => $b, 'jumlah' => 5, 'harga' => 20000, 'status' => 'shipped']);
        $this->jual($toko, '2026-11-19 12:00', ['produk' => $c, 'status' => 'cancelled']);
        $this->jual($toko, '2026-11-19 13:00', ['produk' => $c, 'belum_bayar' => true]);
        $this->jual($toko, '2026-09-01 10:00', ['produk' => $a, 'jumlah' => 9]);   // di luar rentang
        $this->jual($this->tokoLaporan(), '2026-11-19 10:00');                    // toko lain

        $url = '/api/v1/seller/reports/products?from=2026-11-01&to=2026-11-20';

        $res = $this->kirim('GET', $url, [], $token)->assertOk()->assertJson(['success' => true]);

        // Menurut jumlah: Tas (5), lalu Sepatu (3).
        $this->assertSame(['Tas', 'Sepatu'], collect($res->json('data'))->pluck('product.name')->all());
        $this->assertSame([5, 100000, 1], [$res->json('data.0.units'), $res->json('data.0.revenue'), $res->json('data.0.orders')]);
        $this->assertSame([3, 300000, 2], [$res->json('data.1.units'), $res->json('data.1.revenue'), $res->json('data.1.orders')]);
        $this->assertSame([$b->uuid, $b->slug], [$res->json('data.0.product.id'), $res->json('data.0.product.slug')]);
        $this->assertSame(['from' => '2026-11-01', 'to' => '2026-11-20', 'timezone' => 'Asia/Jakarta'], $res->json('meta.period'));

        // Menurut pendapatan: Sepatu lebih dulu.
        $this->assertSame(['Sepatu', 'Tas'], collect($this->kirim('GET', $url . '&sort=revenue', [], $token)->json('data'))->pluck('product.name')->all());

        // Batas jumlah.
        $this->assertSame(['Sepatu'], collect($this->kirim('GET', $url . '&sort=revenue&limit=1', [], $token)->json('data'))->pluck('product.name')->all());
    }

    public function test_tabel_pesanan_dengan_filter_paginasi_dan_unduhan_csv_yang_aman(): void
    {
        $s = $this->skenario();

        $url = '/api/v1/seller/reports/orders?from=2026-11-18&to=2026-11-20';

        $hal1 = $this->kirim('GET', $url . '&per_page=2', [], $s['token'])->assertOk()->assertJson(['success' => true]);

        // Terbaru lebih dulu. Pesanan belum dibayar dan milik toko lain tidak muncul, tetapi yang dibatalkan dan dikembalikan muncul.
        $this->assertSame([$s['o5']->uuid, $s['o4']->uuid], collect($hal1->json('data'))->pluck('id')->all());
        $this->assertSame([5, 3, 2], [$hal1->json('meta.total'), $hal1->json('meta.last_page'), $hal1->json('meta.per_page')]);

        $hal2 = $this->kirim('GET', $url . '&per_page=2&page=2', [], $s['token'])->assertOk();

        $this->assertSame([$s['o3']->uuid, $s['o2']->uuid], collect($hal2->json('data'))->pluck('id')->all());

        // Rincian per pesanan.
        $semua = collect($this->kirim('GET', $url . '&per_page=50', [], $s['token'])->json('data'))->keyBy('id');
        $o1    = $semua[$s['o1']->uuid];

        $this->assertSame([$s['o1']->number, 'completed', 2, 200000, 0, 10000, 190000, 15000], [
            $o1['number'],
            $o1['status'],
            $o1['units'],
            $o1['subtotal'],
            $o1['store_voucher_discount'],
            $o1['commission'],
            $o1['net_income'],
            $o1['shipping_charge'],
        ]);
        $this->assertStringStartsWith('2026-11-18T09:00:00+07:00', $o1['paid_at']);

        $o2 = $semua[$s['o2']->uuid];

        $this->assertSame([5000, 2500, 42500, 0], [$o2['store_voucher_discount'], $o2['commission'], $o2['net_income'], $o2['shipping_charge']]);

        // Filter status.
        $this->assertSame([$s['o1']->uuid], collect($this->kirim('GET', $url . '&status=completed', [], $s['token'])->json('data'))->pluck('id')->all());
        $this->assertSame([$s['o4']->uuid], collect($this->kirim('GET', $url . '&status=cancelled', [], $s['token'])->json('data'))->pluck('id')->all());

        // Unduhan CSV: urut dari yang terlama, dengan penanda UTF-8 dan nama berkas dari rentang.
        $csv = $this->kirim('GET', $url . '&format=csv', [], $s['token'])->assertOk();

        $this->assertStringContainsString('text/csv', (string) $csv->headers->get('Content-Type'));
        $this->assertStringContainsString('penjualan-20261118-20261120.csv', (string) $csv->headers->get('Content-Disposition'));

        $isi = $csv->streamedContent();

        $this->assertStringStartsWith("\xEF\xBB\xBF", $isi);

        $baris = array_map('str_getcsv', explode("\n", trim(substr($isi, 3))));

        $this->assertCount(6, $baris);   // judul + lima pesanan
        $this->assertSame(['Nomor Pesanan', 'Tanggal Bayar', 'Status', 'Jumlah Barang', 'Subtotal', 'Diskon Voucher Toko', 'Komisi', 'Penghasilan Bersih', 'Selisih Ongkir Ditanggung'], $baris[0]);
        $this->assertSame([$s['o1']->number, '2026-11-18 09:00:00', 'completed', '2', '200000', '0', '10000', '190000', '15000'], $baris[1]);
        $this->assertSame($s['o5']->number, $baris[5][0]);

        // Penyaring status juga berlaku pada CSV, dan batas baris dijaga.
        $this->assertCount(2, array_map('str_getcsv', explode("\n", trim(substr($this->kirim('GET', $url . '&format=csv&status=completed', [], $s['token'])->streamedContent(), 3)))));

        // Daftar pesanan berhalaman tidak butuh batas baris: setiap halaman paling banyak 50 baris.

        // Sel yang diawali karakter rumus diberi awalan apostrof.
        foreach (['=SUM(A1)', '+1', '-1', '@x', "\tabc", "\rabc"] as $berbahaya) {
            $this->assertSame("'" . $berbahaya, CsvSafe::cell($berbahaya));
        }

        $this->assertSame('biasa', CsvSafe::cell('biasa'));
        $this->assertSame(-5, CsvSafe::cell(-5));
        $this->assertSame(12.5, CsvSafe::cell(12.5));
    }

    public function test_stok_menipis_hanya_varian_aktif_dari_produk_tayang_milik_toko_sendiri(): void
    {
        $toko  = $this->tokoLaporan();
        $token = $this->tokenToko($toko);

        $kritis = $this->produk(['toko' => $toko, 'nama' => 'Kritis']);
        $batas  = $this->produk(['toko' => $toko, 'nama' => 'Batas']);
        $aman   = $this->produk(['toko' => $toko, 'nama' => 'Aman']);
        $nonaktif = $this->produk(['toko' => $toko, 'nama' => 'Varian nonaktif']);
        $draf   = $this->produk(['toko' => $toko, 'nama' => 'Draf', 'status' => 'draft']);
        $hapus  = $this->produk(['toko' => $toko, 'nama' => 'Dihapus']);
        $lain   = $this->produk(['nama' => 'Toko lain']);

        $this->stok($kritis, 2);
        $this->stok($batas, 5);
        $this->stok($aman, 6);
        $this->stok($draf, 1);
        $this->stok($hapus, 1);

        $nonaktif->variants()->first()->forceFill(['is_active' => false])->save();
        $hapus->delete();

        $res = $this->kirim('GET', '/api/v1/seller/reports/low-stock', [], $token)->assertOk()->assertJson(['success' => true]);

        $this->assertSame(['Kritis', 'Batas'], collect($res->json('data'))->pluck('product.name')->all());
        $this->assertSame([2, 5], collect($res->json('data'))->pluck('stock')->all());
        $this->assertSame(['Default', $kritis->slug, $kritis->uuid], [$res->json('data.0.name'), $res->json('data.0.product.slug'), $res->json('data.0.product.id')]);
        $this->assertSame([2, 5], [$res->json('meta.total'), $res->json('meta.threshold')]);

        $this->assertSame(['Kritis'], collect($this->kirim('GET', '/api/v1/seller/reports/low-stock?threshold=2', [], $token)->json('data'))->pluck('product.name')->all());
        $this->assertSame(['Kritis', 'Batas', 'Aman'], collect($this->kirim('GET', '/api/v1/seller/reports/low-stock?threshold=6', [], $token)->json('data'))->pluck('product.name')->all());
        $this->assertSame([], $this->kirim('GET', '/api/v1/seller/reports/low-stock?threshold=0', [], $token)->json('data'));
        $this->assertSame(['Batas'], collect($this->kirim('GET', '/api/v1/seller/reports/low-stock?per_page=1&page=2', [], $token)->json('data'))->pluck('product.name')->all());
    }

    public function test_laporan_dibatasi_jumlah_baris_agar_tetap_aman(): void
    {
        $toko  = $this->tokoLaporan();
        $token = $this->tokenToko($toko);
        $p     = $this->produk(['toko' => $toko]);

        foreach (['2026-11-18 09:00', '2026-11-18 10:00', '2026-11-18 11:00'] as $waktu) {
            $this->jual($toko, $waktu, ['produk' => $p]);
        }

        config(['reports.max_rows' => 3]);
        $this->kirim('GET', '/api/v1/seller/reports/sales?from=2026-11-18&to=2026-11-18', [], $token)->assertOk()->assertJsonPath('data.totals.orders', 3);

        config(['reports.max_rows' => 2]);
        $this->kirim('GET', '/api/v1/seller/reports/sales?from=2026-11-18&to=2026-11-18', [], $token)->assertStatus(422)->assertJsonValidationErrors(['from']);
        $this->kirim('GET', '/api/v1/seller/reports/products?from=2026-11-18&to=2026-11-18', [], $token)->assertStatus(422);
    }
}
