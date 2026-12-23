<?php

namespace App\Support;

use App\Models\Course;
use App\Models\Product;

/**
 * How VAT applies: prices that include it, VAT added at checkout, or no VAT.
 * The website setting is the default; a programme can choose its own.
 */
class Vat
{
    public const MODES = [
        'inclusive' => 'Prices include VAT',
        'exclusive' => 'VAT is added at checkout',
        'none' => 'No VAT',
    ];

    public static function global(): string
    {
        $mode = (string) setting('vat_mode', 'inclusive');

        return isset(self::MODES[$mode]) ? $mode : 'inclusive';
    }

    public static function forCourse(?Course $course): string
    {
        return $course && isset(self::MODES[(string) $course->vat_mode]) ? $course->vat_mode : self::global();
    }

    /** Programmes, bundles and seats follow their programme; tokens follow the website setting. */
    public static function forProduct(Product $product): string
    {
        return $product->type === 'tokens' ? self::global() : self::forCourse($product->course);
    }

    /** The rate as a fraction, such as 0.15. */
    public static function rate(): float
    {
        return max(0, (float) setting('vat_rate', 15)) / 100;
    }

    public static function percent(float|int|string|null $rate = null): string
    {
        $value = $rate === null ? self::rate() * 100 : (float) $rate;

        return rtrim(rtrim(number_format($value, 2, '.', ''), '0'), '.').'%';
    }

    /** Short words next to a price, only where they change what the buyer pays. */
    public static function priceSuffix(string $mode): ?string
    {
        return $mode === 'exclusive' ? '+ '.self::percent().' VAT' : null;
    }

    /** The line above the total in the cart, checkout, order and invoice. */
    public static function totalLabel(int $vatCents, int $addedCents, float|string|null $rate = null): ?string
    {
        if ($vatCents <= 0) {
            return null;
        }

        return ($addedCents > 0 ? 'VAT' : 'VAT included').' ('.self::percent($rate ?? self::rate() * 100).')';
    }
}
