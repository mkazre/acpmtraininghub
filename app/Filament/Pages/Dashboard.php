<?php

namespace App\Filament\Pages;

use Filament\Pages\Dashboard as BaseDashboard;
use Illuminate\Contracts\Support\Htmlable;

class Dashboard extends BaseDashboard
{
    public function getTitle(): string|Htmlable
    {
        $h = (int) now()->format('G');

        return ($h < 12 ? 'Good morning' : ($h < 17 ? 'Good afternoon' : 'Good evening')).', '.(auth()->user()->first_name ?: auth()->user()->name);
    }

    public function getSubheading(): ?string
    {
        return 'Here is what is happening on the Training Hub today, '.now()->format('l j F Y').'.';
    }

    public function getColumns(): int|array
    {
        return ['md' => 2, 'xl' => 3];
    }
}
