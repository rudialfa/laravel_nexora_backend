<?php

namespace App\Support;

/** Sel CSV yang aman dari injeksi rumus spreadsheet. */
final class CsvSafe
{
    /** Teks yang diawali =, +, -, @, tab, atau enter diberi awalan apostrof. Angka dibiarkan apa adanya. */
    public static function cell(mixed $nilai): string|int|float
    {
        if (is_int($nilai) || is_float($nilai)) {
            return $nilai;
        }

        $teks = (string) $nilai;

        return $teks !== '' && in_array($teks[0], ['=', '+', '-', '@', "\t", "\r"], true) ? "'" . $teks : $teks;
    }
}
