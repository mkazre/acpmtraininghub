<?php

namespace App\Support;

use Illuminate\Database\Eloquent\Model;

/** ID and passport numbers: stored encrypted, shown to their owner and to admins only, and every look by an admin is recorded. */
class IdNumber
{
    public static function clean(mixed $value): ?string
    {
        $value = strtoupper(preg_replace('/[^A-Za-z0-9]+/', '', (string) $value));

        return $value === '' || in_array($value, ['NA', 'NONE', 'TBC']) ? null : mb_substr($value, 0, 30);
    }

    /** Null as well when the number cannot be read, for example after the application key changed. */
    public static function read(Model $record): ?string
    {
        return rescue(fn () => $record->id_number, null, false) ?: null;
    }

    public static function mask(?string $number): ?string
    {
        return $number ? str_repeat('•', max(0, mb_strlen($number) - 4)).mb_substr($number, -4) : null;
    }

    /** Has the length of a South African ID number but is not a valid one (the last digit is a check digit). */
    public static function suspicious(string $number): bool
    {
        if (! ctype_digit($number)) {
            return false;
        }
        if (strlen($number) !== 13) {
            return true;
        }
        $sum = 0;
        foreach (array_reverse(str_split($number)) as $i => $digit) {
            $digit = $i % 2 ? $digit * 2 : (int) $digit;
            $sum += $digit > 9 ? $digit - 9 : $digit;
        }

        return $sum % 10 !== 0;
    }

    /** Leaves a trace of who looked, never of the number. */
    public static function log(Model $record, string $what = 'ID number viewed'): void
    {
        activity()->performedOn($record)->causedBy(auth()->user())->log($what);
    }
}
