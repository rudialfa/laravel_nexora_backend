<?php

namespace App\Support;

use Illuminate\Support\Carbon;

/** Mengubah tanggal (Y-m-d) menurut zona laporan menjadi batas waktu sesuai zona basis data. */
final class ReportRange
{
    public static function zona(): string
    {
        return (string) config('reports.timezone', 'Asia/Jakarta');
    }

    /**
     * Batas awal (00:00:00) dan akhir (23:59:59) dalam zona basis data.
     * Bagian yang tidak diisi bernilai null.
     *
     * @return array{0: ?Carbon, 1: ?Carbon}
     */
    public static function batas(?string $dari, ?string $sampai): array
    {
        $zona  = self::zona();
        $basis = (string) config('app.timezone');

        $awal  = $dari ? Carbon::createFromFormat('!Y-m-d', $dari, $zona)->startOfDay()->setTimezone($basis) : null;
        $akhir = $sampai ? Carbon::createFromFormat('!Y-m-d', $sampai, $zona)->endOfDay()->setTimezone($basis) : null;

        return [$awal, $akhir];
    }
}
