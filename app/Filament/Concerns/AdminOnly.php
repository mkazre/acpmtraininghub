<?php

namespace App\Filament\Concerns;

/** For screens with personal or commercial details of many people. */
trait AdminOnly
{
    public static function canAccess(): bool
    {
        return (bool) auth()->user()?->hasRole('admin');
    }
}
