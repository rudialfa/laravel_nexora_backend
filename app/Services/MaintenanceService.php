<?php

namespace App\Services;

use App\Models\Dispute;
use App\Models\Order;
use App\Models\Refund;
use App\Models\User;
use App\Models\WebhookLog;
use Illuminate\Support\Facades\DB;
use Throwable;

class MaintenanceService
{
    public function __construct(private readonly NotificationService $notifications)
    {
    }

    /**
     * Menyelesaikan otomatis pesanan delivered yang lewat batas konfirmasi pembeli.
     * Pesanan dengan sengketa aktif dilewati. Mengembalikan jumlah pesanan (atau calon, bila dry-run).
     */
    public function completeDelivered(bool $dryRun = false): int
    {
        $jumlah = 0;

        Order::query()
            ->where('status', Order::STATUS_DELIVERED)
            ->whereNotNull('auto_complete_at')
            ->where('auto_complete_at', '<=', now())
            ->chunkById(100, function ($pesanan) use (&$jumlah, $dryRun) {
                foreach ($pesanan as $order) {
                    if ($this->adaSengketaAktif($order)) {
                        continue;
                    }

                    if ($dryRun) {
                        $jumlah++;

                        continue;
                    }

                    try {
                        $order->transitionTo(
                            Order::STATUS_COMPLETED,
                            Order::ACTOR_SYSTEM,
                            null,
                            'Selesai otomatis setelah batas konfirmasi pembeli.'
                        );
                        $jumlah++;
                    } catch (Throwable $e) {
                        report($e);
                    }
                }
            });

        return $jumlah;
    }

    private function adaSengketaAktif(Order $order): bool
    {
        return Dispute::query()
            ->where('order_id', $order->id)
            ->whereIn('status', [Dispute::STATUS_OPEN, Dispute::STATUS_UNDER_REVIEW, Dispute::STATUS_APPROVED])
            ->exists();
    }

    /** Hanya notifikasi yang sudah dibaca dan lewat masa simpan. */
    public function pruneNotifications(): int
    {
        return (int) DB::table('notifications')
            ->whereNotNull('read_at')
            ->where('created_at', '<', now()->subDays((int) config('housekeeping.notification_read_days')))
            ->delete();
    }

    /** Log webhook yang sukses dan lewat masa simpan. Yang gagal atau tidak valid dipertahankan. */
    public function pruneWebhookLogs(): int
    {
        return (int) WebhookLog::query()
            ->where('created_at', '<', now()->subDays((int) config('housekeeping.webhook_log_days')))
            ->where('is_valid', true)
            ->where(function ($q) {
                $q->whereNull('processing_status')->orWhereNotIn('processing_status', ['failed', 'error']);
            })
            ->delete();
    }

    /** Mengirim ringkasan kemarin (zona laporan) ke semua admin aktif. Mengembalikan jumlah admin yang dikirimi. */
    public function adminSummary(): int
    {
        $zona  = (string) config('reports.timezone', 'Asia/Jakarta');
        $mulai = now($zona)->subDay()->startOfDay()->utc();
        $akhir = $mulai->copy()->setTimezone($zona)->endOfDay()->utc();

        $pesanan = Order::query()->whereBetween('created_at', [$mulai, $akhir])->count();
        $gmv     = (int) Order::query()
            ->whereBetween('paid_at', [$mulai, $akhir])
            ->whereNotIn('status', [Order::STATUS_CANCELLED, 'refunded'])
            ->sum('grand_total');
        $baru    = User::query()->whereBetween('created_at', [$mulai, $akhir])->count();
        $refund  = Refund::query()->where('status', 'pending')->count();
        $webhook = WebhookLog::query()
            ->whereBetween('created_at', [$mulai, $akhir])
            ->where(function ($q) {
                $q->where('is_valid', false)->orWhereIn('processing_status', ['failed', 'error']);
            })
            ->count();

        $isi = sprintf(
            'Kemarin: %d pesanan, GMV Rp%s, %d pengguna baru. Refund menunggu: %d. Webhook gagal: %d.',
            $pesanan,
            number_format($gmv, 0, ',', '.'),
            $baru,
            $refund,
            $webhook
        );

        $admin = User::query()->role(['admin', 'super_admin'])->where('status', 'active')->get();

        foreach ($admin as $a) {
            $this->notifications->notify($a, 'system', 'admin.daily_summary', 'Ringkasan harian Nexora', $isi, null);
        }

        return $admin->count();
    }
}