<?php

namespace App\Console\Commands;

use App\Services\Iak\CheckBalanceService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Throwable;

class PpobCheckBalance extends Command
{
    protected $signature = 'ppob:check-balance';

    protected $description = 'Memeriksa saldo deposit IAK dan mencatat peringatan di log bila menipis.';

    public function handle(CheckBalanceService $iak): int
    {
        try {
            $res = (array) $iak->check();
        } catch (Throwable $e) {
            Log::error('Cek saldo IAK gagal', ['error' => class_basename($e)]);
            $this->error('Cek saldo IAK gagal.');

            return self::FAILURE;
        }

        $d       = is_array($res['data'] ?? null) ? $res['data'] : $res;
        $balance = isset($d['balance']) ? (int) $d['balance'] : null;

        if ($balance === null) {
            Log::error('Cek saldo IAK: jawaban tidak berisi saldo', ['rc' => $d['rc'] ?? null]);
            $this->error('Jawaban IAK tidak berisi saldo.');

            return self::FAILURE;
        }

        Cache::put('ppob.iak_balance', ['balance' => $balance, 'checked_at' => now()->toIso8601String()], now()->addHours(12));

        $batas = (int) config('ppob_ops.low_balance', 100000);
        if ($balance < $batas) {
            Log::error('Saldo deposit IAK menipis', ['saldo' => $balance, 'batas' => $batas]);
        }

        $this->info('Saldo IAK: Rp' . number_format($balance, 0, ',', '.') . ($balance < $batas ? ' (MENIPIS)' : ''));

        return self::SUCCESS;
    }
}