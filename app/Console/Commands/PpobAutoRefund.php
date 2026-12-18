<?php

namespace App\Console\Commands;

use App\Models\PpobOrder;
use App\Services\MidtransService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Mengembalikan dana pesanan digital yang gagal ke pembeli lewat Midtrans.
 * Hanya bekerja bila PPOB_AUTO_REFUND=true. Yang gagal tetap di antrean refund untuk ditangani admin.
 */
class PpobAutoRefund extends Command
{
    protected $signature = 'ppob:auto-refund {--dry : Hanya memeriksa status ke Midtrans, tanpa mengirim refund} {--limit=20} {--uuid= : Hanya satu pesanan (dipakai tombol admin)} {--force : Abaikan saklar dan batas percobaan}';

    protected $description = 'Refund otomatis ke Midtrans untuk pesanan digital yang gagal (butuh PPOB_AUTO_REFUND=true).';

    public function handle(MidtransService $midtrans): int
    {
        $dry   = (bool) $this->option('dry');
        $force = (bool) $this->option('force');
        $uuid  = trim((string) $this->option('uuid'));

        if (! $dry && ! $force && ! config('ppob_ops.auto_refund')) {
            $this->line('Refund otomatis nonaktif (PPOB_AUTO_REFUND=false).');

            return self::SUCCESS;
        }

        $maks   = (int) config('ppob_ops.refund_max_tries', 5);
        $q      = PpobOrder::query()->where('refund_amount', '>', 0);

        if ($uuid !== '') {
            $q->where('uuid', $uuid)->whereIn('refund_status', [PpobOrder::REFUND_PENDING, PpobOrder::REFUND_FAILED]);
        } else {
            $q->where('refund_status', PpobOrder::REFUND_PENDING)->where('updated_at', '<=', now()->subMinutes(2));
        }

        $daftar = $q->orderBy('id')->limit(max(1, (int) $this->option('limit')))->get();

        if ($daftar->isEmpty() && $uuid !== '') {
            $this->warn('Pesanan tidak punya pengembalian dana yang bisa dicoba.');
        }

        foreach ($daftar as $o) {
            $cacheKey = 'ppob.autorefund.' . $o->id;

            if (! $dry && ! $force && (int) Cache::get($cacheKey, 0) >= $maks) {
                continue;
            }

            $orderId = $this->midtransOrderId($o);
            if ($orderId === null) {
                $this->gagal($o, $cacheKey, 'ID pesanan Midtrans tidak ditemukan.', $dry);
                continue;
            }

            try {
                $st = $midtrans->status($orderId);
            } catch (Throwable $e) {
                $this->gagal($o, $cacheKey, 'Cek status Midtrans gagal.', $dry);
                continue;
            }

            $ts    = (string) ($st['transaction_status'] ?? '');
            $gross = (int) round((float) ($st['gross_amount'] ?? 0));

            if ($ts === 'refund') {
                $this->line("{$o->ref_id}: sudah direfund di Midtrans.");
                if (! $dry) {
                    $this->selesai($o, 'midtrans-refund-sudah');
                }
                continue;
            }

            if (! in_array($ts, ['settlement', 'capture'], true)) {
                $this->gagal($o, $cacheKey, "Status Midtrans '{$ts}' belum bisa direfund.", $dry);
                continue;
            }

            $jumlah = (int) $o->refund_amount;
            if ($jumlah <= 0 || $jumlah > $gross) {
                $this->gagal($o, $cacheKey, "Jumlah refund {$jumlah} tidak cocok dengan pembayaran {$gross}.", $dry);
                continue;
            }

            if ($dry) {
                $this->line("{$o->ref_id}: SIAP direfund Rp" . number_format($jumlah, 0, ',', '.') . " (status Midtrans {$ts}).");
                continue;
            }

            try {
                $res = $midtrans->refund($orderId, [
                    'refund_key' => 'nexora-refund-' . $o->uuid,
                    'amount'     => $jumlah,
                    'reason'     => 'Pesanan digital gagal diproses',
                ]);
            } catch (Throwable $e) {
                $this->gagal($o, $cacheKey, 'Permintaan refund ke Midtrans gagal.', false);
                continue;
            }

            if ((string) ($res['status_code'] ?? '') === '200') {
                $this->selesai($o, 'midtrans:' . substr((string) ($res['refund_chargeback_id'] ?? $res['refund_key'] ?? 'ok'), 0, 40));
                $this->info("{$o->ref_id}: refund Rp" . number_format($jumlah, 0, ',', '.') . ' berhasil.');
            } else {
                $this->gagal($o, $cacheKey, 'Midtrans menolak: ' . substr((string) ($res['status_message'] ?? 'tanpa pesan'), 0, 120), false);
            }
        }

        return self::SUCCESS;
    }

    private function midtransOrderId(PpobOrder $o): ?string
    {
        $attr = $o->getAttributes();
        foreach (['midtrans_order_id', 'payment_order_id', 'order_id', 'ref_id'] as $k) {
            if (! empty($attr[$k])) {
                return (string) $attr[$k];
            }
        }

        return null;
    }

    private function selesai(PpobOrder $o, string $referensi): void
    {
        DB::transaction(function () use ($o, $referensi) {
            $l = PpobOrder::query()->lockForUpdate()->find($o->id);

            if (! $l || ! in_array($l->refund_status, [PpobOrder::REFUND_PENDING, PpobOrder::REFUND_FAILED], true)) {
                return;
            }

            $l->forceFill([
                'refund_status'         => PpobOrder::REFUND_COMPLETED,
                'refund_reference'      => $referensi,
                'refunded_at'           => now(),
                'refund_failure_reason' => null,
            ])->save();
        });

        Log::warning('PPOB refund otomatis berhasil', ['ref_id' => $o->ref_id, 'jumlah' => (int) $o->refund_amount]);
    }

    private function gagal(PpobOrder $o, string $cacheKey, string $alasan, bool $dry): void
    {
        $this->warn("{$o->ref_id}: {$alasan}");

        if ($dry) {
            return;
        }

        $tries = (int) Cache::get($cacheKey, 0) + 1;
        Cache::put($cacheKey, $tries, now()->addDays(3));

        PpobOrder::query()->where('id', $o->id)->whereIn('refund_status', [PpobOrder::REFUND_PENDING, PpobOrder::REFUND_FAILED])
            ->update(['refund_failure_reason' => substr('Otomatis: ' . $alasan, 0, 200)]);

        if ($tries >= (int) config('ppob_ops.refund_max_tries', 5)) {
            Log::error('PPOB refund otomatis berhenti, perlu ditangani admin', ['ref_id' => $o->ref_id, 'alasan' => $alasan]);
        }
    }
}