<?php

namespace App\Core;

class Pricing
{
    /**
     * Subtotal sewa. Tarif 12 jam kosong -> proporsional dari tarif 24 jam.
     * Tarif 12 jam terisi -> per blok 24 jam; sisa <= 12 jam = tarif 12 jam, sisa > 12 jam = 1 hari penuh.
     */
    public static function subtotal(int $hours, int $rate24, ?int $rate12): int
    {
        $hours = max(1, $hours);

        if (! $rate12) {
            return (int) (round((($rate24 / 24) * $hours) / 500) * 500);
        }

        $days = intdiv($hours, 24);
        $rest = $hours % 24;
        $total = $days * $rate24;

        if ($rest > 0) {
            $total += $rest <= 12 ? $rate12 : $rate24;
        }

        return $total;
    }
}
