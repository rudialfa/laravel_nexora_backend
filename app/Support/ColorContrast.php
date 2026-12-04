<?php

namespace App\Support;

/** Pemeriksaan warna hex untuk tema aplikasi. */
final class ColorContrast
{
    public static function valid(string $hex): bool
    {
        return (bool) preg_match('/^#[0-9A-Fa-f]{6}$/', $hex);
    }

    /** Rasio kontras warna terhadap putih (1 sampai 21), rumus WCAG. */
    public static function ratioToWhite(string $hex): float
    {
        $saluran = [hexdec(substr($hex, 1, 2)), hexdec(substr($hex, 3, 2)), hexdec(substr($hex, 5, 2))];

        $linear = array_map(function ($c) {
            $c /= 255;

            return $c <= 0.03928 ? $c / 12.92 : (($c + 0.055) / 1.055) ** 2.4;
        }, $saluran);

        $terang = 0.2126 * $linear[0] + 0.7152 * $linear[1] + 0.0722 * $linear[2];

        return 1.05 / ($terang + 0.05);
    }
}