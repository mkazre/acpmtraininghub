<?php

namespace App\Support;

class Money
{
    public const VAT_RATE = 0.15;

    public static function format(?int $cents, bool $showZero = true): string
    {
        if ($cents === null) {
            return '';
        }
        if ($cents === 0 && ! $showZero) {
            return 'Free';
        }

        return 'R '.number_format($cents / 100, 2, '.', ' ');
    }

    /** VAT portion of a VAT-inclusive amount (SA prices are quoted incl. VAT). */
    public static function vatFromInclusive(int $inclusiveCents): int
    {
        return (int) round($inclusiveCents - ($inclusiveCents / (1 + self::rate())));
    }

    public static function rate(): float
    {
        return (float) setting('vat_rate', 15) / 100;
    }

    public static function toCents($rand): int
    {
        return (int) round(((float) str_replace([' ', ','], ['', '.'], (string) $rand)) * 100);
    }
}
