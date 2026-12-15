<?php

namespace App\Filament\Support;

use App\Models\AccessGrant;
use App\Services\AccessService;
use Filament\Actions\Action;
use Filament\Tables\Columns\TextColumn;

/** Columns and actions for lists of access grants. */
class GrantTable
{
    public static function columns(bool $person = true): array
    {
        return [
            ...($person ? [TextColumn::make('user.name')->label('Person')->searchable()->description(fn (AccessGrant $r) => $r->user?->email)] : []),
            TextColumn::make('scope')->label('Access')->state(fn (AccessGrant $r) => ucfirst($r->summary))->wrap()->weight('semibold'),
            TextColumn::make('uses_count')->label('Chosen')->state(fn (AccessGrant $r) => $r->uses_count.($r->quantity === null ? '' : ' of '.$r->quantity))
                ->tooltip(fn (AccessGrant $r) => $r->uses->pluck('course.title')->implode(', ') ?: null),
            TextColumn::make('company.name')->label('From')->placeholder('ACPM'),
            TextColumn::make('state')->label('Status')->badge()
                ->state(fn (AccessGrant $r) => $r->revoked_at ? 'Taken back' : (($r->use_by?->isPast() || $r->access_until?->isPast()) ? 'Ended' : ($r->remaining() === 0 ? 'Used' : 'Active')))
                ->color(fn ($state) => ['Active' => 'success', 'Used' => 'gray', 'Ended' => 'warning'][$state] ?? 'danger'),
            TextColumn::make('created_at')->label('Given')->date('j M Y')->sortable(),
        ];
    }

    public static function revoke(): Action
    {
        return Action::make('revoke')->label('Take back')->color('danger')->requiresConfirmation()
            ->modalDescription('The person can no longer choose programmes with this. Programmes they already began stay open; ones chosen in the last 14 days but not begun are closed.')
            ->visible(fn (AccessGrant $r) => ! $r->revoked_at)
            ->action(fn (AccessGrant $r, AccessService $svc) => $svc->revoke($r));
    }
}
