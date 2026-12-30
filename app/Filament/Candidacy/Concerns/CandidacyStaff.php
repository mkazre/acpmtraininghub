<?php

namespace App\Filament\Candidacy\Concerns;

use App\Services\Candidacy\Access;
use Illuminate\Database\Eloquent\Model;

/**
 * Structured Candidacy screens: coordinators and administrators run them; programme leadership may look but changes nothing.
 * Candidates' personal details never show to editors or facilitators.
 */
trait CandidacyStaff
{
    public static function canAccess(): bool
    {
        return Access::isStaff(auth()->user());
    }

    public static function canViewAny(): bool
    {
        return Access::isStaff(auth()->user());
    }

    public static function canCreate(): bool
    {
        return Access::canManage(auth()->user());
    }

    public static function canEdit(Model $record): bool
    {
        return Access::canManage(auth()->user());
    }

    public static function canDelete(Model $record): bool
    {
        return Access::canManage(auth()->user());
    }

    public static function canDeleteAny(): bool
    {
        return Access::canManage(auth()->user());
    }

    public static function canReorder(): bool
    {
        return Access::canManage(auth()->user());
    }
}
