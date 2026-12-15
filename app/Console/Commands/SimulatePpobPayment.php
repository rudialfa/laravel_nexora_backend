<?php

namespace App\Console\Commands;

use App\Models\PpobOrder;
use App\Services\PaymentService;
use Illuminate\Console\Command;

class SimulatePpobPayment extends Command
{
    protected $signature = 'ppob:simulate-payment {number : Nomor pesanan PPOB (NXP-...)} {status=settlement : settlement, pending, expire, cancel, deny}';

    protected $description = 'Mensimulasikan notifikasi Midtrans bertanda tangan untuk pesanan PPOB. Hanya untuk lingkungan lokal.';

    private const KODE = ['settlement' => '200', 'pending' => '201', 'deny' => '202', 'cancel' => '200', 'expire' => '407'];

    public function handle(PaymentService $payments): int
    {
        if ($this->laravel->environment('production')) {
            $this->error('Perintah ini menolak berjalan di production.');

            return self::FAILURE;
        }

        $kunci  = (string) config('midtrans.server_key');
        $status = strtolower((string) $this->argument('status'));

        if ($kunci === '' || ! isset(self::KODE[$status])) {
            $this->error('MIDTRANS_SERVER_KEY kosong atau status tidak dikenal.');

            return self::FAILURE;
        }

        $o = PpobOrder::query()->where('number', (string) $this->argument('number'))->first();

        if ($o === null) {
            $this->error('Pesanan tidak ditemukan.');

            return self::FAILURE;
        }

        $kode  = self::KODE[$status];
        $total = number_format((int) $o->gross_amount, 2, '.', '');

        $hasil = $payments->handleNotification([
            'order_id'           => $o->midtrans_order_id,
            'status_code'        => $kode,
            'gross_amount'       => $total,
            'transaction_status' => $status,
            'fraud_status'       => 'accept',
            'payment_type'       => $o->payment_type,
            'transaction_id'     => (string) ($o->midtrans_transaction_id ?? ''),
            'signature_key'      => hash('sha512', $o->midtrans_order_id . $kode . $total . $kunci),
        ], '127.0.0.1');

        $this->info("Hasil: {$hasil['status']} (HTTP {$hasil['http']}) - {$hasil['message']}");

        return $hasil['http'] < 400 ? self::SUCCESS : self::FAILURE;
    }
}